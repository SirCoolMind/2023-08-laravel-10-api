<?php

namespace HafizRuslan\Vehicles\Support;

use HafizRuslan\Vehicles\Models\Vehicle;

class Lc135v2Parts
{
    // slot_key => [name, category, interval_km, interval_months]
    public const PARTS = [
        'engine_oil'     => ['Engine oil', 'Engine', 3000, 3],
        'oil_filter'     => ['Oil filter', 'Engine', 6000, 6],
        'air_filter'     => ['Air filter', 'Engine', 10000, 12],
        'spark_plug'     => ['Spark plug', 'Engine', 8000, 12],
        'coolant'        => ['Coolant', 'Engine', 20000, 24],
        'clutch'         => ['Clutch plates', 'Engine', 20000, null],
        'drive_chain'    => ['Drive chain', 'Drivetrain', 15000, null],
        'front_sprocket' => ['Front sprocket', 'Drivetrain', 15000, null],
        'rear_sprocket'  => ['Rear sprocket', 'Drivetrain', 15000, null],
        'front_brake'    => ['Front brake pads', 'Brakes', 10000, null],
        'rear_brake'     => ['Rear brake shoes', 'Brakes', 12000, null],
        'front_tyre'     => ['Front tyre', 'Wheels', 15000, 36],
        'rear_tyre'      => ['Rear tyre', 'Wheels', 12000, 36],
        'battery'        => ['Battery', 'Electrical', null, 24],
        'headlight'      => ['Headlight bulb', 'Electrical', null, null],
        'fork_oil'       => ['Fork oil', 'Suspension', 20000, 24],
        'throttle_cable' => ['Throttle cable', 'Controls', 20000, null],
    ];

    public static function seed(Vehicle $vehicle): void
    {
        foreach (self::PARTS as $slot => [$name, $category, $km, $months]) {
            $vehicle->parts()->create([
                'user_id'         => $vehicle->user_id,
                'name'            => $name,
                'category'        => $category,
                'slot_key'        => $slot,
                'interval_km'     => $km,
                'interval_months' => $months,
            ]);
        }
    }
}
