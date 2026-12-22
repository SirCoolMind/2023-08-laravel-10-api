<?php

namespace HafizRuslan\Vehicles\Support;

use HafizRuslan\Vehicles\Models\VehiclePart;
use Illuminate\Support\Carbon;

class PartStatus
{
    public const SOON_KM_RATIO = 0.10;

    public const SOON_DAYS = 14;

    public static function for(VehiclePart $part, int $currentMileage, ?Carbon $today = null): array
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $changes = $part->relationLoaded('changes') ? $part->changes : $part->changes()->get();
        $last = $changes->first();

        $result = [
            'last_change' => $last ? [
                'id'         => $last->id,
                'changed_at' => $last->changed_at->toDateString(),
                'mileage'    => $last->mileage,
                'brand'      => $last->brand,
                'store'      => $last->store,
                'cost'       => $last->cost,
            ] : null,
            'changes_count' => $changes->count(),
            'next_due_km'   => null,
            'next_due_date' => null,
            'km_left'       => null,
            'days_left'     => null,
            'status'        => 'never',
        ];

        if (!$last) {
            return $result;
        }

        $status = 'ok';

        if ($part->interval_km) {
            $result['next_due_km'] = $last->mileage + $part->interval_km;
            $result['km_left'] = $result['next_due_km'] - $currentMileage;

            if ($result['km_left'] < 0) {
                $status = 'overdue';
            } elseif ($result['km_left'] <= $part->interval_km * self::SOON_KM_RATIO) {
                $status = 'soon';
            }
        }

        if ($part->interval_months) {
            $due = $last->changed_at->copy()->startOfDay()->addMonthsNoOverflow($part->interval_months);
            $result['next_due_date'] = $due->toDateString();
            $result['days_left'] = (int) $today->diffInDays($due, false);

            if ($result['days_left'] < 0) {
                $status = 'overdue';
            } elseif ($result['days_left'] <= self::SOON_DAYS && $status !== 'overdue') {
                $status = 'soon';
            }
        }

        $result['status'] = $status;

        return $result;
    }
}
