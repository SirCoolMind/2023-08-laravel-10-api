<?php

namespace HafizRuslan\KpopCollection\Http\Controllers;

use App\Http\Controllers\Controller;
use HafizRuslan\KpopCollection\Http\Resources\KpopEraResource;
use HafizRuslan\KpopCollection\Models\KpopEra;
use HafizRuslan\KpopCollection\Models\KpopEraVersion;
use HafizRuslan\KpopCollection\Models\KpopItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class KpopEraController extends Controller
{
    public function index()
    {
        $search = request()->input('q');
        $sortBy = request()->input('sort_by') === 'era' ? 'name' : 'id';

        $records = KpopEra::query()
            ->with('versions')
            ->withCount(['versions', 'items' => fn ($query) => $query->ownedBy()])
            ->when($search, fn ($query) => $query->where('kpop_eras.name', 'like', "%{$search}%"))
            ->orderBy($sortBy, $this->sortDirection())
            ->paginate($this->perPage());

        return KpopEraResource::collection($records);
    }

    public function show($id)
    {
        $record = $this->orNotFound(KpopEra::with('versions')->find($id));

        return new KpopEraResource($record);
    }

    public function store(Request $request)
    {
        return $this->save($request, new KpopEra(), __('Record successfully created.'));
    }

    public function update(Request $request, $id)
    {
        $record = $this->orNotFound(KpopEra::find($id));

        return $this->save($request, $record, __('Record successfully updated.'));
    }

    public function destroy($id)
    {
        $record = $this->orNotFound(KpopEra::find($id));

        if (KpopItem::where('kpop_era_id', $record->id)->exists()) {
            return response()->json([
                'message' => __('This era still has photocards. Remove them first.'),
            ], 422);
        }

        DB::transaction(function () use ($record) {
            $record->versions()->delete();
            $record->delete();
        });

        return $this->deleted();
    }

    private function save(Request $request, KpopEra $record, string $message)
    {
        $this->validateOrFail($request->all(), [
            'name'            => ['required', 'string', 'max:255', Rule::unique('kpop_eras', 'name')->ignore($record->id)],
            'versions'        => ['array'],
            'versions.*.name' => ['required', 'string', 'max:255', 'distinct'],
        ], [], [
            'versions.*.name' => 'version name',
        ]);

        $this->attemptOrFail(function () use ($request, $record) {
            DB::transaction(function () use ($request, $record) {
                $record->name = $request->input('name');
                $record->project_id = KpopEra::DEFAULT_PROJECT_ID;
                $record->save();

                $this->syncVersions($request->input('versions', []), $record);
            });
        });

        return $this->saved($message, new KpopEraResource($record->load('versions')));
    }

    private function syncVersions(array $incoming, KpopEra $record): void
    {
        $existing = $record->versions()->get()->keyBy('id');
        $keptIds = [];

        foreach ($incoming as $item) {
            $version = $existing->get(data_get($item, 'id')) ?? new KpopEraVersion();

            $version->name = data_get($item, 'name');
            $version->kpop_era_id = $record->id;
            $version->project_id = KpopEra::DEFAULT_PROJECT_ID;
            $version->save();

            $keptIds[] = $version->id;
        }

        $usedIds = KpopItem::withTrashed()
            ->where('kpop_era_id', $record->id)
            ->whereNotNull('kpop_era_version_id')
            ->pluck('kpop_era_version_id')
            ->all();

        $record->versions()
            ->whereNotIn('id', $keptIds)
            ->whereNotIn('id', $usedIds)
            ->delete();
    }
}
