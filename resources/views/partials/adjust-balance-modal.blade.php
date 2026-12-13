{{-- Adjust a balance (owner only): a correction that isn't a transaction.

     Posts to balance.adjustments.store. The preview mirrors
     BalanceAdjustment::deltasFor() and Balance::canAbsorb(); the server
     re-checks everything inside a locked transaction.

     Opened with gtrackAdjustBalance(). Expects: $balance, $activeSession --}}

<div x-data="adjustBalanceModal({
        cash: {{ (float) $balance->cash_balance }},
        gcash: {{ (float) $balance->gcash_balance }},
        dayOpen: @js((bool) $activeSession),
        reopen: @js($errors->adjustBalance->any()),
        old: @js([
            'account' => old('account'),
            'direction' => old('direction'),
            'amount' => old('amount'),
            'reason' => old('reason'),
        ]),
        serverError: @js($errors->adjustBalance->first()),
     })"
     x-show="open"
     x-cloak
     @adjust-balance.window="openFresh()"
     @keydown.escape.window="open = false"
     class="fixed inset-0 z-[60] flex items-center justify-center p-4">

    <div x-show="open" x-transition.opacity @click="open = false" class="absolute inset-0 bg-black/50 backdrop-blur-sm"></div>

    <div x-show="open"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 scale-95 translate-y-3"
         x-transition:enter-end="opacity-100 scale-100 translate-y-0"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100 scale-100"
         x-transition:leave-end="opacity-0 scale-95"
         class="relative bg-surface rounded-2xl shadow-2xl w-full max-w-md max-h-[92vh] overflow-y-auto p-6">

        <div class="flex items-center justify-between mb-1">
            <h3 class="text-xl font-bold text-gray-900">Adjust a balance</h3>
            <button type="button" @click="open = false" aria-label="Close" class="text-gray-400 hover:text-gray-600 transition">
                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
        <p class="text-sm text-gray-500 mb-4">
            For corrections only: money found or missing, a fee GCash charged, a miscount.
            Money from mama or a loan goes in <a href="{{ route('capital') }}" class="font-medium text-gcash-600 hover:text-gcash-700">Capital</a>.
        </p>

        <form method="POST" action="{{ route('balance.adjustments.store') }}" class="space-y-4" @submit="submitting = true">
            @csrf
            <input type="hidden" name="account" :value="account">
            <input type="hidden" name="direction" :value="direction">

            {{-- Which balance: colored by what it means (green cash, blue GCash). --}}
            <div>
                <p class="block text-sm font-medium text-gray-700 mb-1">Balance</p>
                <div class="grid grid-cols-2 gap-2">
                    <button type="button" @click="account = 'cash'"
                            class="rounded-xl border px-3 py-2.5 text-sm font-semibold transition"
                            :class="account === 'cash' ? 'border-cash-600 bg-cash-50 text-cash-700' : 'border-gray-300 text-gray-600 hover:bg-gray-50'">
                        Cash on hand
                    </button>
                    <button type="button" @click="account = 'gcash'"
                            class="rounded-xl border px-3 py-2.5 text-sm font-semibold transition"
                            :class="account === 'gcash' ? 'border-gcash-600 bg-gcash-50 text-gcash-700' : 'border-gray-300 text-gray-600 hover:bg-gray-50'">
                        GCash
                    </button>
                </div>
            </div>

            <div>
                <p class="block text-sm font-medium text-gray-700 mb-1">Change</p>
                <div class="grid grid-cols-2 gap-2">
                    <button type="button" @click="direction = 'add'"
                            class="rounded-xl border px-3 py-2.5 text-sm font-semibold transition"
                            :class="direction === 'add' ? 'border-gray-900 bg-gray-900 text-white' : 'border-gray-300 text-gray-600 hover:bg-gray-50'">
                        Add
                    </button>
                    <button type="button" @click="direction = 'subtract'"
                            class="rounded-xl border px-3 py-2.5 text-sm font-semibold transition"
                            :class="direction === 'subtract' ? 'border-gray-900 bg-gray-900 text-white' : 'border-gray-300 text-gray-600 hover:bg-gray-50'">
                        Subtract
                    </button>
                </div>
            </div>

            <div>
                <label for="adjust_amount" class="block text-sm font-medium text-gray-700 mb-1">Amount <span class="text-red-500">*</span></label>
                <div class="relative">
                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-500 font-medium">₱</span>
                    <input id="adjust_amount" type="number" name="amount" x-model="amount" @blur="touched.amount = true"
                           step="0.01" min="0.01" inputmode="decimal" placeholder="0.00"
                           class="w-full pl-8 pr-3 py-2 border rounded-lg tabular-nums focus:ring-2 transition"
                           :class="amountError || shortfall ? 'border-red-400 focus:ring-red-400 focus:border-red-400' : 'border-gray-300 focus:ring-gcash-500 focus:border-gcash-500'">
                </div>
                <p x-show="amountError" x-cloak class="mt-1 text-xs text-red-600" x-text="amountError"></p>

                {{-- Live preview of the one balance that moves. --}}
                <p x-show="amountValue > 0" x-cloak class="mt-1.5 text-sm tabular-nums"
                   :class="shortfall ? 'text-red-600' : 'text-gray-600'">
                    <span x-text="account === 'cash' ? 'Cash' : 'GCash'"></span>:
                    <span x-text="peso(current)"></span> → <span class="font-semibold" x-text="peso(after)"></span>
                    <span x-show="shortfall"> (below zero)</span>
                </p>
            </div>

            <div>
                <label for="adjust_reason" class="block text-sm font-medium text-gray-700 mb-1">Reason <span class="text-red-500">*</span></label>
                <input id="adjust_reason" type="text" name="reason" x-model="reason" @blur="touched.reason = true" @input="serverError = ''"
                       maxlength="255" autocomplete="off" placeholder="e.g. ₱100 found under the drawer"
                       class="w-full px-3 py-2 border rounded-lg focus:ring-2 transition"
                       :class="reasonError ? 'border-red-400 focus:ring-red-400 focus:border-red-400' : 'border-gray-300 focus:ring-gcash-500 focus:border-gcash-500'">
                <p x-show="reasonError" x-cloak class="mt-1 text-xs text-red-600" x-text="reasonError"></p>
            </div>

            <div class="flex gap-3 pt-1">
                <button type="button" @click="open = false"
                        class="flex-1 py-2.5 rounded-xl font-semibold text-gray-700 bg-gray-100 hover:bg-gray-200 transition">
                    Cancel
                </button>
                <button type="submit" :disabled="!! blockedReason || submitting"
                        class="flex-1 py-2.5 rounded-xl font-semibold text-white bg-gcash-600 hover:bg-gcash-700 transition disabled:opacity-40 disabled:cursor-not-allowed">
                    <span x-text="submitting ? 'Saving…' : 'Adjust balance'"></span>
                </button>
            </div>

            {{-- A disabled button says why. --}}
            <p x-show="blockedReason" x-cloak class="text-xs text-gray-500 text-center" x-text="blockedReason"></p>
        </form>
    </div>
</div>

<script>
    function gtrackAdjustBalance() {
        window.dispatchEvent(new CustomEvent('adjust-balance'));
    }

    function adjustBalanceModal(config) {
        return {
            open: false,
            submitting: false,
            account: 'cash',
            direction: 'add',
            amount: '',
            reason: '',
            touched: { amount: false, reason: false },
            serverError: config.serverError || '',

            init() {
                // The server rejected the last attempt: reopen with what was typed.
                if (config.reopen) {
                    this.account = config.old.account || 'cash';
                    this.direction = config.old.direction || 'add';
                    this.amount = config.old.amount || '';
                    this.reason = config.old.reason || '';
                    this.touched = { amount: true, reason: true };
                    this.open = true;
                }
            },

            openFresh() {
                this.account = 'cash';
                this.direction = 'add';
                this.amount = '';
                this.reason = '';
                this.touched = { amount: false, reason: false };
                this.serverError = '';
                this.submitting = false;
                this.open = true;
            },

            peso(value) {
                return '₱' + Number(value).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            },

            // ---- Mirrors BalanceAdjustment::deltasFor() / Balance::canAbsorb() ----

            get amountValue() {
                const value = parseFloat(this.amount);
                return isNaN(value) ? 0 : Math.round(value * 100) / 100;
            },

            get current() {
                return this.account === 'cash' ? config.cash : config.gcash;
            },

            get after() {
                const signed = this.direction === 'subtract' ? -this.amountValue : this.amountValue;
                return Math.round((this.current + signed) * 100) / 100;
            },

            get shortfall() {
                return this.amountValue > 0 && this.after < 0;
            },

            // ---- Live messages ----

            get amountError() {
                if (! this.touched.amount && this.amount === '') return null;
                if (this.amount === '') return 'Enter an amount.';
                // Mirrors 'decimal:0,2' on the server.
                if (! /^\d+(\.\d{1,2})?$/.test(String(this.amount).trim())) return 'Use at most 2 decimal places (centavos).';
                if (this.amountValue <= 0) return 'The amount must be more than ₱0.';
                if (this.amountValue > 10000000) return 'That amount is too large.';
                return null;
            },

            get reasonError() {
                if (this.serverError) return this.serverError;
                if (! this.touched.reason || this.reason.trim().length >= 3) return null;
                return 'Say why the balance is being changed.';
            },

            get blockedReason() {
                if (! config.dayOpen) return 'Start the day first.';
                if (this.amountValue <= 0) return 'Enter an amount.';
                if (this.amountError) return this.amountError;
                if (this.amountValue > 10000000) return 'That amount is too large.';
                if (this.shortfall) return 'That would take ' + (this.account === 'cash' ? 'cash' : 'GCash') + ' below zero.';
                if (this.reason.trim().length < 3) return 'Type a reason.';
                return '';
            },
        };
    }
</script>
