<?php

namespace App\Models\Concerns;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Day filters on created_at, written as ranges.
 *
 * whereDate('created_at', …) wraps the column in DATE(), which stops the
 * database from using the created_at index: every History page would scan
 * the whole table. ">= start of day and < start of next day" picks the same
 * rows and uses the index.
 */
trait FiltersByDay
{
    /** @param  Builder<static>  $query */
    public function scopeCreatedOnDay(Builder $query, CarbonInterface|string $day): void
    {
        $query->createdFromDay($day)->createdUpToDay($day);
    }

    /** @param  Builder<static>  $query */
    public function scopeCreatedFromDay(Builder $query, CarbonInterface|string $day): void
    {
        $query->where($this->qualifyColumn('created_at'), '>=', Carbon::parse($day)->startOfDay());
    }

    /** Up to and including that whole day. @param  Builder<static>  $query */
    public function scopeCreatedUpToDay(Builder $query, CarbonInterface|string $day): void
    {
        $query->where($this->qualifyColumn('created_at'), '<', Carbon::parse($day)->addDay()->startOfDay());
    }
}
