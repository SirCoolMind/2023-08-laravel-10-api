<?php

namespace HafizRuslan\Vehicles\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehicle extends Model
{
    use BelongsToUser;

    public const MODEL_LC135_V2 = 'lc135-v2';

    protected $fillable = ['user_id', 'name', 'make', 'model', 'year', 'plate_no', 'current_mileage', 'model_key', 'notes'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'current_mileage' => 'integer'];
    }

    public function parts(): HasMany
    {
        return $this->hasMany(VehiclePart::class);
    }

    public function raiseMileage(int $mileage): void
    {
        if ($mileage > $this->current_mileage) {
            $this->update(['current_mileage' => $mileage]);
        }
    }
}
