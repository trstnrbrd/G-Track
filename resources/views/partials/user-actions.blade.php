{{-- Per-account actions on User Management, shared by the desktop table and
     the mobile cards. Expects: $user. Nothing for your own row: you change
     your own password in Settings, and another owner has to remove your
     access (so the shop always keeps one). --}}

@unless ($user->is(auth()->user()))
    <div class="flex flex-wrap items-center justify-end gap-1">
        @unless ($user->isDeactivated())
            <button type="button"
                    @click="openReset(@js(['id' => $user->id, 'name' => $user->name, 'url' => route('user-management.password', $user, false)]))"
                    class="px-3 py-1.5 text-xs font-semibold text-gcash-600 rounded-lg hover:bg-gcash-50 transition">Reset password</button>

            @php($toOwner = ! $user->isSuperAdmin())
            <form method="POST" action="{{ route('user-management.role', $user) }}"
                  onsubmit="return confirmUserAction(event, {
                      title: @js($toOwner ? "Make {$user->name} an owner?" : "Make {$user->name} staff?"),
                      text: @js($toOwner
                          ? 'Owners also see Capital, User Management and the shop settings, and can manage every account.'
                          : 'They keep their login but lose Capital, User Management and the shop settings.'),
                      confirm: @js($toOwner ? 'Make owner' : 'Make staff'),
                  })">
                @csrf
                @method('PATCH')
                <input type="hidden" name="role" value="{{ $toOwner ? 'super_admin' : 'admin' }}">
                <button type="submit" class="px-3 py-1.5 text-xs font-semibold text-gray-700 rounded-lg hover:bg-gray-100 transition">
                    {{ $toOwner ? 'Make owner' : 'Make staff' }}
                </button>
            </form>

            <form method="POST" action="{{ route('user-management.deactivate', $user) }}"
                  onsubmit="return confirmUserAction(event, {
                      title: @js("Deactivate {$user->name}?"),
                      text: 'They can no longer log in and are signed out right away. Their name stays on everything they recorded. You can reactivate them later.',
                      confirm: 'Deactivate',
                      danger: true,
                  })">
                @csrf
                <button type="submit" class="px-3 py-1.5 text-xs font-semibold text-red-600 rounded-lg hover:bg-red-50 transition">Deactivate</button>
            </form>
        @else
            <form method="POST" action="{{ route('user-management.reactivate', $user) }}"
                  onsubmit="return confirmUserAction(event, {
                      title: @js("Reactivate {$user->name}?"),
                      text: 'They can log in again with their old password.',
                      confirm: 'Reactivate',
                  })">
                @csrf
                <button type="submit" class="px-3 py-1.5 text-xs font-semibold text-gcash-600 rounded-lg hover:bg-gcash-50 transition">Reactivate</button>
            </form>
        @endunless
    </div>
@endunless
