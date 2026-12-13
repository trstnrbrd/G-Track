<?php

namespace App\Models;

use App\Models\Concerns\FiltersByDay;
use App\Support\ShopSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    use FiltersByDay;

    public const TYPE_CASH_IN = 'cash_in';

    public const TYPE_CASH_OUT = 'cash_out';

    public const PAID_IN_CASH = 'cash';

    public const PAID_IN_GCASH = 'gcash';

    protected $fillable = [
        'daily_session_id',
        'user_id',
        'type',
        'reference_number',
        'mobile_number',
        'amount',
        'service_charge',
        'charge_paid_in',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'service_charge' => 'decimal:2',
        'voided_at' => 'datetime',
    ];

    /**
     * Only transactions that count: not voided.
     *
     * EVERY total, count and earnings figure must go through this. A voided
     * transaction stays visible in lists (struck through) but its money no
     * longer exists. Lists don't use it; sums and counts always do.
     */
    public function scopeCounted(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    /**
     * The History filters (range, type, search, custom from/to), shared by the
     * History page and its PDF export so the two can never disagree.
     *
     * @param  Builder<Transaction>  $query
     * @param  array{range?: ?string, type?: ?string, search?: ?string, from?: ?string, to?: ?string}  $filters
     */
    public function scopeMatchingFilters(Builder $query, array $filters): void
    {
        match ($filters['range'] ?? 'all') {
            'today' => $query->createdOnDay(today()),
            // A rolling 7 days, not Monday-to-now: on a Monday morning "this
            // week" would be empty even though yesterday's rows exist.
            'week' => $query->createdFromDay(today()->subDays(6)),
            'month' => $query->createdFromDay(now()->startOfMonth()),
            'last30' => $query->createdFromDay(today()->subDays(29)),
            'custom' => $query
                ->when($filters['from'] ?? null, fn (Builder $q, string $from) => $q->createdFromDay($from))
                ->when($filters['to'] ?? null, fn (Builder $q, string $to) => $q->createdUpToDay($to)),
            default => null,
        };

        if (($filters['type'] ?? 'all') !== 'all') {
            $query->where('type', $filters['type']);
        }

        if ($search = $filters['search'] ?? null) {
            $query->where(function (Builder $q) use ($search) {
                $q->where('reference_number', 'like', "%{$search}%")
                    ->orWhere('voided_reference', 'like', "%{$search}%")
                    ->orWhere('mobile_number', 'like', "%{$search}%");
            });
        }
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /** The reference to show: a voided row's reference moved to voided_reference. */
    public function displayReference(): ?string
    {
        return $this->reference_number ?? $this->voided_reference;
    }

    /**
     * Whether $user may void this right now: the owner only, and only while
     * its own day is still open. A closed day's cash was already counted out
     * at End Day, so reversing it would put cash back that isn't there.
     */
    public function canBeVoidedBy(?User $user): bool
    {
        // Lists eager-load `session`, so this is no extra query per row there.
        return (bool) $user?->isSuperAdmin()
            && ! $this->isVoided()
            && (bool) $this->session?->isActive();
    }

    /**
     * The service charge for a given amount, from config/gtrack.php.
     *
     * This is the only place the rates are computed. Never accept a charge
     * sent by the browser — the modal's preview is a convenience, not a source
     * of truth.
     */
    public static function serviceChargeFor(float $amount): float
    {
        // Owner-editable in Settings; config/gtrack.php holds the defaults.
        foreach (ShopSettings::serviceChargeBrackets() as $bracket) {
            if ($bracket['up_to'] === null || $amount <= $bracket['up_to']) {
                return (float) $bracket['fee'];
            }
        }

        // Unreachable with a well-formed config (the last bracket is the
        // catch-all), but a missing charge is safer than a silent zero.
        throw new \RuntimeException('No service charge bracket matched amount '.$amount);
    }

    /**
     * How this transaction moves the two balances.
     *
     * The amount always leaves one balance and enters the other; the service
     * charge is then added to whichever balance the customer settled it in.
     * That single rule covers all four real-world cases:
     *
     *   Cash In ₱500, fee ₱15 paid in cash   → cash +515, gcash -500
     *   Cash In ₱500, fee ₱15 deducted       → cash +500, gcash -485
     *   Cash Out ₱500, fee ₱15 paid in cash  → gcash +500, cash -485
     *   Cash Out ₱500, fee ₱15 sent in GCash → gcash +515, cash -500
     *
     * In every case the shop nets the ₱15 charge.
     *
     * @return array{gcash: float, cash: float}
     */
    public static function deltasFor(string $type, float $amount, float $serviceCharge, string $chargePaidIn): array
    {
        // Cash In sends GCash out of the wallet; Cash Out receives it.
        $gcashSign = $type === self::TYPE_CASH_IN ? -1 : 1;

        $deltas = [
            'gcash' => $gcashSign * $amount,
            'cash' => -$gcashSign * $amount,
        ];

        $deltas[$chargePaidIn === self::PAID_IN_GCASH ? 'gcash' : 'cash'] += $serviceCharge;

        return [
            'gcash' => round($deltas['gcash'], 2),
            'cash' => round($deltas['cash'], 2),
        ];
    }

    /**
     * How this saved transaction moves the two balances.
     *
     * @return array{gcash: float, cash: float}
     */
    public function balanceDeltas(): array
    {
        return static::deltasFor(
            $this->type,
            (float) $this->amount,
            (float) $this->service_charge,
            $this->charge_paid_in,
        );
    }

    /**
     * What the edit modal needs to describe this row and post the change.
     * The amount is here for display only — it can't be edited.
     *
     * The URL is relative so it works whether the app is opened as localhost,
     * 127.0.0.1 or the PC's address on the shop Wi-Fi.
     *
     * voidUrl is set only when the signed-in user may void this row now.
     *
     * @return array{id: int, url: string, voidUrl: ?string, type: string, amount: string, mobile: ?string, reference: ?string}
     */
    public function editPayload(): array
    {
        return [
            'id' => $this->id,
            'url' => route('transactions.update', $this, absolute: false),
            'voidUrl' => $this->canBeVoidedBy(auth()->user())
                ? route('transactions.void', $this, absolute: false)
                : null,
            'type' => $this->type,
            'amount' => '₱'.number_format((float) $this->amount, 2),
            'mobile' => $this->mobile_number,
            'reference' => $this->reference_number,
        ];
    }

    public function isCashIn(): bool
    {
        return $this->type === self::TYPE_CASH_IN;
    }

    public function isCashOut(): bool
    {
        return $this->type === self::TYPE_CASH_OUT;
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

    /** @return BelongsTo<User, $this> */
    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
