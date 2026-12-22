<?php

namespace HafizRuslan\Vehicles\Models;

use App\Models\Concerns\BelongsToUser;
use HafizRuslan\Vehicles\Support\PartStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VehiclePart extends Model
{
    use BelongsToUser;

    protected $fillable = ['user_id', 'vehicle_id', 'name', 'category', 'slot_key', 'interval_km', 'interval_months', 'notes'];

    protected function casts(): array
    {
        return ['interval_km' => 'integer', 'interval_months' => 'integer'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function changes(): HasMany
    {
        return $this->hasMany(VehiclePartChange::class)->orderByDesc('changed_at')->orderByDesc('id');
    }

    public function present(Vehicle $vehicle): array
    {
        return [...$this->toArray(), ...PartStatus::for($this, $vehicle->current_mileage)];
    }
}
