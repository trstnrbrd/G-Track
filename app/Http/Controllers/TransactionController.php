<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTransactionRequest;
use App\Http\Requests\UpdateTransactionRequest;
use App\Models\Balance;
use App\Models\DailySession;
use App\Models\Transaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TransactionController extends Controller
{
    /**
     * Record a cash in / cash out and move the balances to match.
     *
     * Everything that touches money happens inside one database transaction
     * with the balances row locked, so a double-submit or two staff working at
     * once can't interleave and corrupt the figures.
     */
    public function store(StoreTransactionRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $amount = round((float) $data['amount'], 2);

        // Recomputed server-side; whatever the browser previewed is irrelevant.
        $serviceCharge = Transaction::serviceChargeFor($amount);

        $deltas = Transaction::deltasFor(
            $data['type'],
            $amount,
            $serviceCharge,
            $data['charge_paid_in'],
        );

        try {
            $transaction = DB::transaction(function () use ($request, $data, $amount, $serviceCharge, $deltas) {
                $session = DailySession::activeLocked();

                if (! $session) {
                    throw new \DomainException('You need to start the day before you can record a transaction.');
                }

                $balance = Balance::locked();

                if (! $balance->canAbsorb($deltas)) {
                    throw new \DomainException($this->insufficientFundsMessage($balance, $deltas));
                }

                $transaction = Transaction::create([
                    'daily_session_id' => $session->id,
                    'user_id' => $request->user()->id,
                    'type' => $data['type'],
                    'reference_number' => $data['reference_number'] ?? null,
                    'mobile_number' => $data['mobile_number'] ?? null,
                    'amount' => $amount,
                    'service_charge' => $serviceCharge,
                    'charge_paid_in' => $data['charge_paid_in'],
                ]);

                $balance->applyDeltas($deltas);

                return $transaction;
            });
        } catch (\DomainException $e) {
            return back()
                ->withInput()
                ->with('swal', [
                    'icon' => 'error',
                    'title' => 'Transaction not recorded',
                    'text' => $e->getMessage(),
                ]);
        } catch (UniqueConstraintViolationException) {
            // The form already rejects a duplicate reference, but two submits
            // landing at once can both pass that check. The unique index is the
            // real guard — this just turns its error into plain language.
            return back()
                ->withInput()
                ->with('swal', [
                    'icon' => 'warning',
                    'title' => 'Already recorded',
                    'text' => 'That reference number is already in the books. Nothing was recorded twice.',
                ]);
        }

        return back()->with('swal', [
            'icon' => 'success',
            'title' => $transaction->isCashIn() ? 'Cash In recorded' : 'Cash Out recorded',
            'text' => $this->receiptLine($transaction, $deltas),
        ]);
    }

    /**
     * Fill in or correct the customer's number and the reference on a
     * transaction that is already recorded.
     *
     * This never touches money: the request only accepts those two fields, so
     * the balances and the day's totals are exactly as they were.
     */
    public function update(UpdateTransactionRequest $request, Transaction $transaction): RedirectResponse
    {
        // A voided row is a record of a mistake; its details stay as they were.
        abort_if($transaction->isVoided(), 403, 'A voided transaction can\'t be edited.');

        try {
            $transaction->update($request->validated());
        } catch (UniqueConstraintViolationException) {
            // Same race as store(): the form check passed, the index didn't.
            return back()
                ->withInput()
                ->withErrors(
                    ['reference_number' => 'This reference number is already recorded — that transaction has been logged before.'],
                    'editTransaction',
                );
        }

        return back()->with('swal', [
            'toast' => true,
            'position' => 'top',
            'icon' => 'success',
            'title' => 'Details saved',
            'showConfirmButton' => false,
            'timer' => 2200,
            'timerProgressBar' => true,
        ]);
    }

    /**
     * Void a wrong transaction: reverse exactly what it did to the balances and
     * stop counting it. The owner only (route middleware), and only while its
     * day is still open — see Transaction::canBeVoidedBy().
     *
     * The row stays, struck through, with who voided it, when and why. Its
     * reference moves to voided_reference so the corrected transaction — the
     * same real GCash transfer — can be recorded with it.
     */
    public function void(Request $request, Transaction $transaction): RedirectResponse
    {
        $data = $request->validateWithBag('voidTransaction', [
            'void_reason' => ['required', 'string', 'min:3', 'max:150'],
        ], [
            'void_reason.required' => 'Say why it\'s being voided.',
            'void_reason.min' => 'Say why it\'s being voided.',
        ]);

        try {
            $deltas = DB::transaction(function () use ($request, $transaction, $data) {
                // The day first, then the row, then the balance: the same order
                // as recording, so the two can't deadlock each other.
                $session = DailySession::activeLocked();
                $transaction = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);

                if ($transaction->isVoided()) {
                    throw new \DomainException('This transaction was already voided.');
                }

                if (! $session || $transaction->daily_session_id !== $session->id) {
                    throw new \DomainException(
                        'Only transactions from the day that is open now can be voided. '
                        .'A closed day\'s cash was already counted out at End Day.'
                    );
                }

                $original = $transaction->balanceDeltas();
                $reverse = ['gcash' => -$original['gcash'], 'cash' => -$original['cash']];

                $balance = Balance::locked();

                if (! $balance->canAbsorb($reverse)) {
                    throw new \DomainException(
                        'Voiding this would take a balance below zero. '
                        .$this->insufficientFundsMessage($balance, $reverse)
                    );
                }

                $balance->applyDeltas($reverse);

                $transaction->forceFill([
                    'voided_at' => now(),
                    'voided_by' => $request->user()->id,
                    'void_reason' => trim($data['void_reason']),
                    'voided_reference' => $transaction->reference_number,
                    'reference_number' => null,
                ])->save();

                return $reverse;
            });
        } catch (\DomainException $e) {
            return back()->with('swal', [
                'icon' => 'error',
                'title' => 'Not voided',
                'text' => $e->getMessage(),
            ]);
        }

        $describe = fn (float $delta, string $label): string => sprintf(
            '%s %s ₱%s', $label, $delta >= 0 ? '+' : '−', number_format(abs($delta), 2),
        );

        return back()->with('swal', [
            'icon' => 'success',
            'title' => 'Transaction voided',
            'text' => 'Balances moved back: '.$describe($deltas['cash'], 'Cash').', '
                .$describe($deltas['gcash'], 'GCash').'. Record the correct one if needed.',
        ]);
    }

    /**
     * Spell out which balance fell short and by how much — "insufficient
     * balance" alone leaves the operator guessing at the counter.
     */
    private function insufficientFundsMessage(Balance $balance, array $deltas): string
    {
        if (round((float) $balance->gcash_balance + $deltas['gcash'], 2) < 0) {
            return sprintf(
                'Not enough GCash. You need ₱%s but the wallet only has ₱%s.',
                number_format(abs($deltas['gcash']), 2),
                number_format((float) $balance->gcash_balance, 2),
            );
        }

        return sprintf(
            'Not enough cash on hand. You need ₱%s but the drawer only has ₱%s.',
            number_format(abs($deltas['cash']), 2),
            number_format((float) $balance->cash_balance, 2),
        );
    }

    /**
     * A plain-language confirmation of what actually moved, so the operator can
     * catch a wrong entry immediately rather than at closing time.
     */
    private function receiptLine(Transaction $transaction, array $deltas): string
    {
        $describe = fn (float $delta, string $label): string => sprintf(
            '%s %s ₱%s',
            $label,
            $delta >= 0 ? '+' : '−',
            number_format(abs($delta), 2),
        );

        return sprintf(
            '%s · charge ₱%s · %s, %s',
            '₱'.number_format((float) $transaction->amount, 2),
            number_format((float) $transaction->service_charge, 2),
            $describe($deltas['cash'], 'Cash'),
            $describe($deltas['gcash'], 'GCash'),
        );
    }
}
