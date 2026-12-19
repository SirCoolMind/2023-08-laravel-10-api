<?php

namespace HafizRuslan\Vehicles\Http\Controllers;

use App\Http\Controllers\Controller;
use HafizRuslan\Vehicles\Models\Vehicle;
use HafizRuslan\Vehicles\Models\VehiclePart;
use HafizRuslan\Vehicles\Models\VehiclePartChange;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VehiclePartController extends Controller
{
    public function store(Request $request, $vehicleId)
    {
        $vehicle = $this->orNotFound(Vehicle::findOwned($vehicleId));

        $part = $vehicle->parts()->create([...$this->validated($request), 'user_id' => $request->user()->id]);

        return response()->json([
            'message' => __('Record successfully created.'),
            'data'    => $part->load('changes')->present($vehicle),
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $part = $this->orNotFound(VehiclePart::findOwned($id, ['vehicle', 'changes']));

        $part->update($this->validated($request));

        return $this->saved(__('Record successfully updated.'), $part->present($part->vehicle));
    }

    public function destroy($id)
    {
        $part = $this->orNotFound(VehiclePart::findOwned($id));

        DB::transaction(function () use ($part) {
            VehiclePartChange::where('vehicle_part_id', $part->id)->with('receipts')->get()
                ->each(fn (VehiclePartChange $change) => $change->deleteWithReceipts());

            $part->delete();
        });

        return $this->deleted();
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name'            => ['required', 'string', 'max:120'],
            'category'        => ['nullable', 'string', 'max:80'],
            'slot_key'        => ['nullable', 'string', 'max:40'],
            'interval_km'     => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'interval_months' => ['nullable', 'integer', 'min:1', 'max:600'],
            'notes'           => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
