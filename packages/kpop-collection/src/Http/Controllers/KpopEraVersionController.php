<?php

namespace HafizRuslan\KpopCollection\Http\Controllers;

use App\Http\Controllers\Controller;
use HafizRuslan\KpopCollection\Http\Resources\KpopEraVersionResource;
use HafizRuslan\KpopCollection\Models\KpopEra;
use HafizRuslan\KpopCollection\Models\KpopEraVersion;
use HafizRuslan\KpopCollection\Models\KpopItem;
use Illuminate\Http\Request;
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
        $record = $this->orNotFound(KpopEraVersion::with('era')->find($id));

        return new KpopEraVersionResource($record);
    }

    public function store(Request $request)
    {
        return $this->save($request, new KpopEraVersion(), __('Record successfully created.'));
    }

    public function update(Request $request, $id)
    {
        $record = $this->orNotFound(KpopEraVersion::find($id));

        return $this->save($request, $record, __('Record successfully updated.'));
    }

    public function destroy($id)
    {
        $record = $this->orNotFound(KpopEraVersion::find($id));

        if (KpopItem::where('kpop_era_version_id', $record->id)->exists()) {
            return response()->json([
                'message' => __('This version still has photocards. Remove them first.'),
            ], 422);
        }

        $record->delete();

        return $this->deleted();
    }

    private function save(Request $request, KpopEraVersion $record, string $message)
    {
        $this->validateOrFail($request->all(), [
            'name'        => ['required', 'string', 'max:255'],
            'kpop_era_id' => ['required', Rule::exists('kpop_eras', 'id')],
        ]);

        $this->attemptOrFail(function () use ($request, $record) {
            $record->name = $request->input('name');
            $record->kpop_era_id = $request->input('kpop_era_id');
            $record->project_id = KpopEra::DEFAULT_PROJECT_ID;
            $record->save();
        });

        return $this->saved($message, new KpopEraVersionResource($record->load('era')));
    }
}
