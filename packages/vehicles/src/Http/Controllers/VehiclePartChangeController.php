<?php

namespace HafizRuslan\Vehicles\Http\Controllers;

use App\Http\Controllers\Controller;
use HafizRuslan\UploadedFiles\Models\UploadedFile;
use HafizRuslan\Vehicles\Models\VehiclePart;
use HafizRuslan\Vehicles\Models\VehiclePartChange;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VehiclePartChangeController extends Controller
{
    public function index($partId)
    {
        $part = $this->orNotFound(VehiclePart::findOwned($partId, ['changes.receipts']));

        return response()->json(['data' => $part->changes->map->present()->all()]);
    }

    public function store(Request $request, $partId)
    {
        $part = $this->orNotFound(VehiclePart::findOwned($partId, ['vehicle']));

        $data = $this->validated($request);

        $change = $this->attemptOrFail(fn () => DB::transaction(function () use ($request, $part, $data) {
            $change = $part->changes()->create([...$data, 'user_id' => $request->user()->id]);
            $this->storeReceipts($request, $change);
            $part->vehicle->raiseMileage($change->mileage);

            return $change;
        }));

        return response()->json([
            'message' => __('Record successfully created.'),
            'data'    => $change->load('receipts')->present(),
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $change = $this->orNotFound(VehiclePartChange::findOwned($id, ['part.vehicle']));

        $data = $this->validated($request);

        $this->attemptOrFail(fn () => DB::transaction(function () use ($request, $change, $data) {
            $change->update($data);
            $this->storeReceipts($request, $change);
            $change->part->vehicle->raiseMileage($change->mileage);
        }));

        return $this->saved(__('Record successfully updated.'), $change->load('receipts')->present());
    }

    public function destroy($id)
    {
        $change = $this->orNotFound(VehiclePartChange::findOwned($id, ['receipts']));

        $change->deleteWithReceipts();

        return $this->deleted();
    }

    private function storeReceipts(Request $request, VehiclePartChange $change): void
    {
        if ($request->hasFile('receipts')) {
            UploadedFile::store($change, VehiclePartChange::FileTypeReceipt, $request->file('receipts'), null, 60);
        }
    }

    private function validated(Request $request): array
    {
        return collect($request->validate([
            'changed_at'  => ['required', 'date'],
            'mileage'     => ['required', 'integer', 'min:0', 'max:9999999'],
            'brand'       => ['nullable', 'string', 'max:120'],
            'part_number' => ['nullable', 'string', 'max:120'],
            'store'       => ['nullable', 'string', 'max:120'],
            'cost'        => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'notes'       => ['nullable', 'string', 'max:2000'],
            'receipts'    => ['nullable', 'array', 'max:10'],
            'receipts.*'  => ['image', 'max:5000'],
        ]))->except('receipts')->all();
    }
}
