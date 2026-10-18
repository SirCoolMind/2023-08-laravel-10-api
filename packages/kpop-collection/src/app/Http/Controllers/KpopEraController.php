<?php

namespace HafizRuslan\KpopCollection\app\Http\Controllers;

use App\Http\Controllers\Controller;
use HafizRuslan\KpopCollection\app\Http\Resources\KpopEraResource;
use HafizRuslan\KpopCollection\app\Models\KpopEra;
use HafizRuslan\KpopCollection\app\Models\KpopEraVersion;
use HafizRuslan\KpopCollection\app\Models\KpopItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Eras and their versions are a shared catalog that photocards (KpopItem) point to.
 */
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
        $record = KpopEra::with('versions')->find($id);

        if (!$record) {
            return $this->notFound();
        }

        return new KpopEraResource($record);
    }

    public function store(Request $request)
    {
        return $this->save($request, new KpopEra(), __('Record successfully created.'));
    }

    public function update(Request $request, $id)
    {
        $record = KpopEra::find($id);

        if (!$record) {
            return $this->notFound();
        }

        return $this->save($request, $record, __('Record successfully updated.'));
    }

    public function destroy($id)
    {
        $record = KpopEra::find($id);

        if (!$record) {
            return $this->notFound();
        }

        if (KpopItem::where('kpop_era_id', $record->id)->exists()) {
            return response()->json([
                'message' => __('This era still has photocards. Remove them first.'),
            ], 422);
        }

        DB::transaction(function () use ($record) {
            $record->versions()->delete();
            $record->delete();
        });

        return response()->json(['message' => __('Record successfully deleted.')]);
    }

    private function save(Request $request, KpopEra $record, string $message)
    {
        $validator = Validator::make($request->all(), [
            'name'            => ['required', 'string', 'max:255', Rule::unique('kpop_eras', 'name')->ignore($record->id)],
            'versions'        => ['array'],
            'versions.*.name' => ['required', 'string', 'max:255', 'distinct'],
        ], [], [
            'versions.*.name' => 'version name',
        ]);

        if ($validator->fails()) {
            return $this->validationFailed($validator);
        }

        try {
            $record = DB::transaction(function () use ($request, $record) {
                $record->name = $request->input('name');
                $record->project_id = KpopEra::DEFAULT_PROJECT_ID;
                $record->save();

                $this->syncVersions($request->input('versions', []), $record);

                return $record;
            });
        } catch (\Throwable $th) {
            return $this->serverError($th);
        }

        return response()->json([
            'message' => $message,
            'data'    => new KpopEraResource($record->load('versions')),
        ]);
    }

    /**
     * Create, update and delete versions so they match the incoming list.
     * Versions still used by a photocard are kept.
     */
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
