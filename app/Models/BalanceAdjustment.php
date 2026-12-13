<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A correction to one balance that isn't a transaction: money found or lost,
 * a fee GCash itself charged, a miscount. Owner only, always with a reason,
 * and never counted as earnings.
 *
 * Not for money coming into the business (mama's top-up, a loan) — that is a
 * capital entry, or puhunan / utang would stop adding up.
 */
class BalanceAdjustment extends Model
{
    public const ACCOUNT_CASH = 'cash';

    public const ACCOUNT_GCASH = 'gcash';

    public const ADD = 'add';

    public const SUBTRACT = 'subtract';

    protected $fillable = [
        'daily_session_id',
        'user_id',
        'account',
        'direction',
        'amount',
        'reason',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    /**
     * How an adjustment moves the two balances: only the named account changes.
     *
     * @return array{gcash: float, cash: float}
     */
    public static function deltasFor(string $account, string $direction, float $amount): array
    {
        $signed = round($direction === self::SUBTRACT ? -$amount : $amount, 2);

        return [
            'gcash' => $account === self::ACCOUNT_GCASH ? $signed : 0.0,
            'cash' => $account === self::ACCOUNT_CASH ? $signed : 0.0,
        ];
    }

    /** The signed change this adjustment made to its account. */
    public function signedAmount(): float
    {
        return round($this->direction === self::SUBTRACT ? -(float) $this->amount : (float) $this->amount, 2);
    }

    /** @return BelongsTo<DailySession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(DailySession::class, 'daily_session_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
