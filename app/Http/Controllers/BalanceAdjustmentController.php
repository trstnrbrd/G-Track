<?php

namespace App\Http\Controllers;

use App\Models\Balance;
use App\Models\BalanceAdjustment;
use App\Models\DailySession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Correct one balance outside a transaction (docs/implementation.md 2.3).
 * Owner only (route middleware), needs an open day, can't take a balance below
 * zero — the same guards as recording, inside the same locks.
 */
class BalanceAdjustmentController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('adjustBalance', [
            'account' => ['required', Rule::in([BalanceAdjustment::ACCOUNT_CASH, BalanceAdjustment::ACCOUNT_GCASH])],
            'direction' => ['required', Rule::in([BalanceAdjustment::ADD, BalanceAdjustment::SUBTRACT])],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:10000000'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ], [
            'reason.required' => 'Say why the balance is being changed.',
            'reason.min' => 'Say why the balance is being changed.',
        ]);

        $amount = round((float) $data['amount'], 2);
        $deltas = BalanceAdjustment::deltasFor($data['account'], $data['direction'], $amount);

        try {
            $balance = DB::transaction(function () use ($request, $data, $amount, $deltas) {
                $session = DailySession::activeLocked();

                if (! $session) {
                    throw new \DomainException('Start the day first. An adjustment belongs to the day it was made.');
                }

                $balance = Balance::locked();

                if (! $balance->canAbsorb($deltas)) {
                    $label = $data['account'] === BalanceAdjustment::ACCOUNT_CASH ? 'cash' : 'GCash';

                    throw new \DomainException(sprintf(
                        'That would take %s below zero. It only has ₱%s.',
                        $label,
                        number_format((float) $balance->{$data['account'].'_balance'}, 2),
                    ));
                }

                BalanceAdjustment::create([
                    'daily_session_id' => $session->id,
                    'user_id' => $request->user()->id,
                    'account' => $data['account'],
                    'direction' => $data['direction'],
                    'amount' => $amount,
                    'reason' => trim($data['reason']),
                ]);

                $balance->applyDeltas($deltas);

                return $balance;
            });
        } catch (\DomainException $e) {
            return back()->withInput()->with('swal', [
                'icon' => 'error',
                'title' => 'Balance not changed',
                'text' => $e->getMessage(),
            ]);
        }

        $label = $data['account'] === BalanceAdjustment::ACCOUNT_CASH ? 'Cash' : 'GCash';

        return back()->with('swal', [
            'icon' => 'success',
            'title' => 'Balance adjusted',
            'text' => sprintf(
                '%s %s ₱%s. It is now ₱%s.',
                $label,
                $data['direction'] === BalanceAdjustment::ADD ? '+' : '−',
                number_format($amount, 2),
                number_format((float) $balance->{$data['account'].'_balance'}, 2),
            ),
        ]);
    }
}
