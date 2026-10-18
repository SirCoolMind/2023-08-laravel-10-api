<?php

namespace HafizRuslan\KpopCollection\app\Http\Controllers;

use App\Http\Controllers\Controller;
use HafizRuslan\KpopCollection\app\Http\Resources\KpopEraVersionResource;
use HafizRuslan\KpopCollection\app\Models\KpopEra;
use HafizRuslan\KpopCollection\app\Models\KpopEraVersion;
use HafizRuslan\KpopCollection\app\Models\KpopItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class KpopEraVersionController extends Controller
{
    public function index()
    {
        $eraId = request()->input('filter.kpop_era_id');

        $records = KpopEraVersion::query()
            ->with('era')
            ->when($eraId, fn ($query) => $query->where('kpop_era_id', $eraId))
            ->orderBy('name', $this->sortDirection())
            ->paginate($this->perPage());

        return KpopEraVersionResource::collection($records);
    }

    public function show($id)
    {
        $record = KpopEraVersion::with('era')->find($id);

        if (!$record) {
            return $this->notFound();
        }

        return new KpopEraVersionResource($record);
    }

    public function store(Request $request)
    {
        return $this->save($request, new KpopEraVersion(), __('Record successfully created.'));
    }

    public function update(Request $request, $id)
    {
        $record = KpopEraVersion::find($id);

        if (!$record) {
            return $this->notFound();
        }

        return $this->save($request, $record, __('Record successfully updated.'));
    }

    public function destroy($id)
    {
        $record = KpopEraVersion::find($id);

        if (!$record) {
            return $this->notFound();
        }

        if (KpopItem::where('kpop_era_version_id', $record->id)->exists()) {
            return response()->json([
                'message' => __('This version still has photocards. Remove them first.'),
            ], 422);
        }

        $record->delete();

        return response()->json(['message' => __('Record successfully deleted.')]);
    }

    private function save(Request $request, KpopEraVersion $record, string $message)
    {
        $validator = Validator::make($request->all(), [
            'name'        => ['required', 'string', 'max:255'],
            'kpop_era_id' => ['required', Rule::exists('kpop_eras', 'id')],
        ]);

        if ($validator->fails()) {
            return $this->validationFailed($validator);
        }

        try {
            $record->name = $request->input('name');
            $record->kpop_era_id = $request->input('kpop_era_id');
            $record->project_id = KpopEra::DEFAULT_PROJECT_ID;
            $record->save();
        } catch (\Throwable $th) {
            return $this->serverError($th);
        }

        return response()->json([
            'message' => $message,
            'data'    => new KpopEraVersionResource($record->load('era')),
        ]);
    }
}
