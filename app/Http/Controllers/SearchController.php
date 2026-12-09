<?php

namespace App\Http\Controllers;

use App\Models\StoreSale;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Global search (topbar). One box finds, across every day:
 *
 *   - transactions by reference (voided ones too), customer number or amount
 *   - store sales by reference or note
 *   - user accounts by name or email — owner only
 *
 * The usual question at the counter is "did 0917… cash in yesterday?" or
 * "is this reference already in?", so numbers are normalised the same way the
 * record form does (+63 917…, 917…, 0917… all match).
 */
class SearchController extends Controller
{
    /** Rows per group. The page links on to History for the full list. */
    private const LIMIT = 20;

    public function index(Request $request): View
    {
        $q = trim((string) ($request->validate([
            'q' => ['nullable', 'string', 'max:50'],
        ])['q'] ?? ''));

        $results = null;

        if ($q !== '') {
            $isOwner = $request->user()->isSuperAdmin();
            $transactions = $this->transactions($q);

            $results = [
                'transactions' => (clone $transactions)
                    ->with(['user', 'session', 'voidedBy'])
                    ->latest('created_at')->latest('id')
                    ->limit(self::LIMIT)->get(),
                'transactionCount' => (clone $transactions)->count(),
                'storeSales' => $this->storeSales($q)->with('user')->latest('created_at')->limit(self::LIMIT)->get(),
                'users' => $isOwner ? $this->users($q)->orderBy('name')->limit(self::LIMIT)->get() : collect(),
                // History can filter by reference / number, not by amount.
                'historyLink' => $this->amount($q) === null
                    ? route('history', ['range' => 'all', 'search' => $q])
                    : null,
            ];
        }

        return view('search', ['q' => $q, 'results' => $results]);
    }

    private function transactions(string $q): Builder
    {
        $like = '%'.$this->escapeLike($q).'%';
        $mobile = $this->mobile($q);
        $amount = $this->amount($q);

        return Transaction::query()->where(function (Builder $where) use ($like, $mobile, $amount) {
            $where->where('reference_number', 'like', $like)
                ->orWhere('voided_reference', 'like', $like)
                ->orWhere('mobile_number', 'like', $like);

            if ($mobile !== null) {
                $where->orWhere('mobile_number', 'like', '%'.$mobile.'%');
            }

            if ($amount !== null) {
                $where->orWhere('amount', $amount);
            }
        });
    }

    private function storeSales(string $q): Builder
    {
        $like = '%'.$this->escapeLike($q).'%';
        $amount = $this->amount($q);

        return StoreSale::query()->where(function (Builder $where) use ($like, $amount) {
            $where->where('reference_number', 'like', $like)->orWhere('note', 'like', $like);

            if ($amount !== null) {
                $where->orWhere('amount', $amount);
            }
        });
    }

    private function users(string $q): Builder
    {
        $like = '%'.$this->escapeLike($q).'%';

        return User::query()->where(fn (Builder $where) => $where
            ->where('name', 'like', $like)
            ->orWhere('email', 'like', $like));
    }

    /**
     * The query as a stored mobile number fragment (09…), if it looks like one.
     * Mirrors NormalisesTransactionInput: +63 917 123 4567 → 09171234567.
     */
    private function mobile(string $q): ?string
    {
        $digits = preg_replace('/\D/', '', $q);

        if (strlen($digits) < 4 || preg_match('/[^\d\s+\-()]/', $q)) {
            return null;
        }

        if (str_starts_with($digits, '63') && strlen($digits) >= 5) {
            return '0'.substr($digits, 2);
        }

        if (str_starts_with($digits, '9')) {
            return '0'.$digits;
        }

        return $digits;
    }

    /** The query as a peso amount ("1500", "₱1,500.00"), if it is one. */
    private function amount(string $q): ?float
    {
        $clean = str_replace(['₱', ',', ' '], '', $q);

        return preg_match('/^\d+(\.\d{1,2})?$/', $clean) && (float) $clean > 0
            ? round((float) $clean, 2)
            : null;
    }

    /** Typed % and _ are literal characters, not LIKE wildcards. */
    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
