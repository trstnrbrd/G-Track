<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\AccountCreated;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password as PasswordFacade;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Throwable;

/**
 * The owner creates accounts and resets passwords here. There is no public
 * registration, and staff may not have a real inbox, so this is how someone
 * who forgot their password gets back in. Routes are behind the `owner`
 * middleware.
 */
class UserManagementController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:50'],
            'role' => ['nullable', Rule::in(['all', User::ROLE_OWNER, User::ROLE_STAFF])],
            'status' => ['nullable', Rule::in(['all', 'active', 'deactivated'])],
        ]);

        $search = $filters['search'] ?? null;
        $role = $filters['role'] ?? 'all';
        $status = $filters['status'] ?? 'all';

        $users = User::query()
            ->when($search, fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->when($role !== 'all', fn ($q) => $q->where('role', $role))
            ->when($status === 'active', fn ($q) => $q->active())
            ->when($status === 'deactivated', fn ($q) => $q->whereNotNull('deactivated_at'))
            // Active accounts first, then owners first, then by name.
            ->orderByRaw('deactivated_at is null desc')
            ->orderByRaw('role = ? desc', [User::ROLE_OWNER])
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('user-management', [
            'users' => $users,
            'filters' => ['search' => $search, 'role' => $role, 'status' => $status],
            'total' => User::count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // Own error bag so the page reopens the right modal.
        $data = $request->validateWithBag('createUser', [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'role' => ['required', Rule::in([User::ROLE_OWNER, User::ROLE_STAFF])],
            'password' => ['required', 'string', Password::defaults()],
            'send_email' => ['nullable', 'boolean'],
        ]);

        $user = User::create([
            'name' => trim($data['name']),
            'email' => Str::lower(trim($data['email'])),
            'role' => $data['role'],
            'password' => $data['password'], // hashed by the model cast
        ]);

        if (! $request->boolean('send_email')) {
            return back()->with('swal', [
                'icon' => 'success',
                'title' => 'Account created',
                'text' => "{$user->name} can now log in with {$user->email}. Give them the password you set.",
            ]);
        }

        // The account exists whether or not the email goes out: a mail problem
        // must never lose the account the owner just typed in.
        try {
            $token = PasswordFacade::broker()->createToken($user);
            $user->notify(new AccountCreated($token, $request->user()->name));
        } catch (Throwable $e) {
            report($e);

            return back()->with('swal', [
                'icon' => 'warning',
                'title' => 'Account created — email not sent',
                'text' => "{$user->name} can log in with {$user->email} and the password you set. "
                    .'The email could not be sent; check the mail settings.',
            ]);
        }

        return back()->with('swal', [
            'icon' => 'success',
            'title' => 'Account created',
            'text' => "A setup email was sent to {$user->email} (check Spam if it isn't in the inbox). "
                .'The password you set also works until they choose their own.',
        ]);
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->with('swal', [
                'icon' => 'info',
                'title' => 'Use your profile',
                'text' => 'Change your own password from Settings → Profile.',
            ]);
        }

        $data = $request->validateWithBag('resetPassword', [
            'password' => ['required', 'string', Password::defaults()],
        ]);

        $user->forceFill([
            'password' => $data['password'], // hashed by the model cast
            'remember_token' => Str::random(60),
        ])->save();

        // Anyone already logged in as them (a phone left signed in) is out.
        DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();

        return back()->with('swal', [
            'icon' => 'success',
            'title' => 'Password reset',
            'text' => "{$user->name} was signed out everywhere. Give them the new password.",
        ]);
    }

    /**
     * A leaving staff member is deactivated, never deleted (D3): their name
     * stays on everything they recorded, and they're signed out everywhere.
     */
    public function deactivate(Request $request, User $user): RedirectResponse
    {
        if ($user->isDeactivated()) {
            return back();
        }

        $refusal = $this->changeOwnerSafely($request, $user, 'deactivate', function () use ($user) {
            $user->forceFill([
                'deactivated_at' => now(),
                'remember_token' => Str::random(60), // a "remember me" cookie stops working too
            ])->save();

            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        });

        return $refusal ?? back()->with('swal', [
            'icon' => 'success',
            'title' => 'Account deactivated',
            'text' => "{$user->name} can no longer log in and was signed out everywhere. Their name stays on everything they recorded.",
        ]);
    }

    public function reactivate(User $user): RedirectResponse
    {
        if (! $user->isDeactivated()) {
            return back();
        }

        $user->forceFill(['deactivated_at' => null])->save();

        return back()->with('swal', [
            'icon' => 'success',
            'title' => 'Account reactivated',
            'text' => "{$user->name} can log in again with their old password. Reset it if they've forgotten.",
        ]);
    }

    public function updateRole(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in([User::ROLE_OWNER, User::ROLE_STAFF])],
        ]);

        if ($data['role'] === $user->role) {
            return back();
        }

        $save = fn () => $user->forceFill(['role' => $data['role']])->save();

        if ($data['role'] === User::ROLE_STAFF) {
            $refusal = $this->changeOwnerSafely($request, $user, 'demote', $save);
        } else {
            $save(); // promoting never removes an owner
            $refusal = null;
        }

        return $refusal ?? back()->with('swal', [
            'icon' => 'success',
            'title' => 'Role changed',
            'text' => $data['role'] === User::ROLE_OWNER
                ? "{$user->name} is now an owner: they can see Capital, User Management and the shop settings."
                : "{$user->name} is now staff: counter pages only.",
        ]);
    }

    /**
     * Run a change that takes away someone's owner access (deactivate,
     * demote), refusing it if it would leave the shop with no active owner —
     * nobody could manage accounts again.
     *
     * An owner can't do it to themselves: another owner has to. The count is
     * checked and the change written inside one transaction, with the owner
     * rows locked, so two owners removing each other at the same moment can't
     * both succeed.
     *
     * @return RedirectResponse|null the refusal, or null when the change was made
     */
    private function changeOwnerSafely(Request $request, User $user, string $action, callable $change): ?RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->with('swal', [
                'icon' => 'info',
                'title' => "You can't {$action} yourself",
                'text' => 'Another owner has to do it, so the shop always keeps someone who can manage accounts.',
            ]);
        }

        $refused = DB::transaction(function () use ($user, $change) {
            if ($user->isSuperAdmin() && ! $user->isDeactivated()) {
                $otherActiveOwners = User::query()
                    ->active()
                    ->where('role', User::ROLE_OWNER)
                    ->whereKeyNot($user->id)
                    ->lockForUpdate()
                    ->count();

                if ($otherActiveOwners === 0) {
                    return true;
                }
            }

            $change();

            return false;
        });

        if (! $refused) {
            return null;
        }

        return back()->with('swal', [
            'icon' => 'error',
            'title' => 'At least one owner is needed',
            'text' => "{$user->name} is the only active owner. Make someone else an owner first.",
        ]);
    }
}
