<x-guest-layout>

    <div class="text-center mb-8">
        <h2 class="text-2xl font-semibold tracking-tight text-gray-900">Welcome back</h2>
        <p class="mt-1.5 text-sm text-gray-500">Sign in to start recording.</p>
    </div>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    {{-- Validation reacts live: a field's message appears once the field has been
         left (or on submit) and disappears the moment the input is fixed. A
         server error (wrong password) clears as soon as the user edits either field. --}}
    <form method="POST" action="{{ route('login') }}" x-data="loginForm()" @submit="onSubmit($event)" novalidate>
        @csrf

        {{-- Email --}}
        <div class="mb-4">
            <label for="email" class="block text-sm font-medium text-gray-700 mb-1.5">Email</label>
            <input
                id="email"
                type="email"
                name="email"
                x-model="email"
                @blur="touched.email = true"
                @input="serverError = ''"
                placeholder="you@example.com"
                autofocus
                autocomplete="username"
                inputmode="email"
                class="w-full h-12 px-4 rounded-xl border bg-gray-50 text-gray-900 text-sm placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-gcash-600 focus:border-transparent transition"
                :class="(emailError || serverError) ? 'border-red-400' : 'border-gray-200'"
                :aria-invalid="!! (emailError || serverError)"
                aria-describedby="email-error"
            />
            <p id="email-error" x-show="emailError || serverError" x-cloak x-text="emailError || serverError"
               class="text-red-600 text-xs mt-1.5 font-medium"></p>
        </div>

        {{-- Password --}}
        <div class="mb-4">
            <label for="password" class="block text-sm font-medium text-gray-700 mb-1.5">Password</label>
            <div class="relative">
                <input
                    id="password"
                    :type="show ? 'text' : 'password'"
                    name="password"
                    x-model="password"
                    @blur="touched.password = true"
                    @input="serverError = ''"
                    placeholder="Enter your password"
                    autocomplete="current-password"
                    class="w-full h-12 px-4 pr-12 rounded-xl border bg-gray-50 text-gray-900 text-sm placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-gcash-600 focus:border-transparent transition"
                    :class="passwordError ? 'border-red-400' : 'border-gray-200'"
                    :aria-invalid="!! passwordError"
                    aria-describedby="password-error"
                />
                <button
                    type="button"
                    @click="show = !show"
                    :aria-label="show ? 'Hide password' : 'Show password'"
                    class="absolute inset-y-0 right-0 flex items-center px-4 text-gray-400 hover:text-gray-600 transition focus:outline-none"
                >
                    <svg x-show="!show" xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.75-7.5 9.75-7.5 9.75 7.5 9.75 7.5-3.75 7.5-9.75 7.5S2.25 12 2.25 12z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                    <svg x-show="show" x-cloak xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 002.25 12s3.75 7.5 9.75 7.5c1.32 0 2.57-.26 3.72-.72M6.53 6.53A9.96 9.96 0 0112 4.5c6 0 9.75 7.5 9.75 7.5a13.46 13.46 0 01-2.51 3.47M6.53 6.53L3 3m3.53 3.53l3.94 3.94m0 0a3 3 0 104.24 4.24m-4.24-4.24l4.24 4.24m0 0L21 21" />
                    </svg>
                </button>
            </div>
            <p id="password-error" x-show="passwordError" x-cloak x-text="passwordError"
               class="text-red-600 text-xs mt-1.5 font-medium"></p>
            <x-input-error :messages="$errors->get('password')" class="mt-1.5" />
        </div>

        {{-- Remember me + Forgot password --}}
        <div class="flex items-center justify-between mb-6">
            <label for="remember_me" class="inline-flex min-h-11 items-center gap-2 cursor-pointer">
                <input id="remember_me" type="checkbox" name="remember"
                       class="rounded border-gray-300 text-gcash-600 focus:ring-gcash-600" />
                <span class="text-sm text-gray-600">Remember me</span>
            </label>
            @if (Route::has('password.request'))
                <a href="{{ route('password.request') }}" class="inline-flex min-h-11 items-center text-sm font-medium text-gcash-600 hover:text-gcash-700 transition">
                    Forgot password?
                </a>
            @endif
        </div>

        <button type="submit"
                class="w-full h-12 rounded-xl bg-gcash-600 hover:bg-gcash-700 text-white text-sm font-semibold transition active:scale-[0.99] focus:outline-none focus-visible:ring-2 focus-visible:ring-gcash-600 focus-visible:ring-offset-2">
            Sign in
        </button>

        <p class="mt-6 text-center text-sm text-gray-500">
            No account? Ask the shop owner to create one.
        </p>
    </form>

    <script>
        function loginForm() {
            return {
                email: @js(old('email', '')),
                password: '',
                show: false,
                touched: { email: false, password: false },
                // "These credentials do not match…" and the too-many-attempts message.
                serverError: @js($errors->first('email')),

                get emailError() {
                    if (! this.touched.email) return '';
                    const value = this.email.trim();
                    if (! value) return 'Enter your email address.';
                    if (! /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(value)) return 'That email doesn\'t look right.';
                    return '';
                },

                get passwordError() {
                    if (! this.touched.password) return '';
                    return this.password ? '' : 'Enter your password.';
                },

                onSubmit(e) {
                    this.touched.email = true;
                    this.touched.password = true;

                    if (this.emailError || this.passwordError) {
                        e.preventDefault();
                        e.stopPropagation();   // keep the global loader/spinner from firing
                    }
                },
            };
        }
    </script>

</x-guest-layout>
