<?php

namespace HafizRuslan\Vehicles\Http\Controllers;

use App\Http\Controllers\Controller;
use HafizRuslan\Vehicles\Models\Vehicle;
use HafizRuslan\Vehicles\Models\VehiclePartChange;
use HafizRuslan\Vehicles\Support\Lc135v2Parts;
use HafizRuslan\Vehicles\Support\PartStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VehicleController extends Controller
{
    public function index()
    {
        $vehicles = Vehicle::ownedBy()->with('parts.changes')->orderBy('name')->get()
            ->map(function (Vehicle $vehicle) {
                $statuses = $vehicle->parts->map(fn ($part) => PartStatus::for($part, $vehicle->current_mileage)['status']);

                return [
                    ...$vehicle->makeHidden('parts')->toArray(),
                    'parts_count'   => $statuses->count(),
                    'overdue_count' => $statuses->filter(fn ($s) => $s === 'overdue')->count(),
                    'soon_count'    => $statuses->filter(fn ($s) => $s === 'soon')->count(),
                ];
            });

        return response()->json(['data' => $vehicles]);
    }

    public function show($id)
    {
        $vehicle = $this->orNotFound(Vehicle::findOwned($id, ['parts.changes']));

        return response()->json(['data' => $this->present($vehicle)]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $vehicle = DB::transaction(function () use ($data, $request) {
            $vehicle = Vehicle::create([...$data, 'user_id' => $request->user()->id, 'current_mileage' => $data['current_mileage'] ?? 0]);

            if ($vehicle->model_key === Vehicle::MODEL_LC135_V2) {
                Lc135v2Parts::seed($vehicle);
            }

            return $vehicle;
        });

        return response()->json([
            'message' => __('Record successfully created.'),
            'data'    => $this->present($vehicle->load('parts.changes')),
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $vehicle = $this->orNotFound(Vehicle::findOwned($id));

        $vehicle->update($this->validated($request));

        return $this->saved(__('Record successfully updated.'), $this->present($vehicle->load('parts.changes')));
    }

    public function destroy($id)
    {
        $vehicle = $this->orNotFound(Vehicle::findOwned($id));

        DB::transaction(function () use ($vehicle) {
            // Row deletes cascade in the database, so receipt files are removed here.
            VehiclePartChange::whereIn('vehicle_part_id', $vehicle->parts()->select('id'))->with('receipts')->get()
                ->each(fn (VehiclePartChange $change) => $change->deleteWithReceipts());

            $vehicle->delete();
        });

        return $this->deleted();
    }

    public function mileage(Request $request, $id)
    {
        $vehicle = $this->orNotFound(Vehicle::findOwned($id));

        $this->validateOrFail($request->all(), ['current_mileage' => ['required', 'integer', 'min:0', 'max:9999999']]);

        $vehicle->update(['current_mileage' => (int) $request->input('current_mileage')]);

        return $this->saved(__('Record successfully updated.'), $this->present($vehicle->load('parts.changes')));
    }

    public function suggestions($id)
    {
        $vehicle = $this->orNotFound(Vehicle::findOwned($id));

        $changes = VehiclePartChange::ownedBy()
            ->whereIn('vehicle_part_id', $vehicle->parts()->select('id'))
            ->orderByDesc('changed_at')->orderByDesc('id');

        $distinct = fn (string $column) => (clone $changes)->whereNotNull($column)->where($column, '!=', '')
            ->pluck($column)->unique()->values()->all();

        return response()->json(['brands' => $distinct('brand'), 'stores' => $distinct('store')]);
    }

    private function present(Vehicle $vehicle): array
    {
        return [
            ...$vehicle->makeHidden('parts')->toArray(),
            'parts' => $vehicle->parts->map(fn ($part) => $part->present($vehicle))->all(),
        ];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name'            => ['required', 'string', 'max:120'],
            'make'            => ['nullable', 'string', 'max:80'],
            'model'           => ['nullable', 'string', 'max:80'],
            'year'            => ['nullable', 'integer', 'between:1900,2100'],
            'plate_no'        => ['nullable', 'string', 'max:30'],
            'current_mileage' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'model_key'       => ['nullable', 'in:'.Vehicle::MODEL_LC135_V2],
            'notes'           => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
