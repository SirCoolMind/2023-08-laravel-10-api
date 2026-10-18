<?php

namespace HafizRuslan\KpopCollection\app\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\Money;
use HafizRuslan\KpopCollection\app\Http\Resources\KpopItemResource;
use HafizRuslan\KpopCollection\app\Models\KpopItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use SirCoolMind\UploadedFiles\app\Models\UploadedFile;

class KpopItemController extends Controller
{
    public function index()
    {
        $direction = $this->sortDirection();
        $search = request()->input('q');
        $eraId = request()->input('kpop_era_id');

        $query = KpopItem::ownedBy()
            ->with($this->withRelations())
            ->select('kpop_items.*')
            ->when($eraId, fn ($query) => $query->where('kpop_items.kpop_era_id', $eraId))
            ->when($search, function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('kpop_items.artist_name', 'like', "%{$search}%")
                        ->orWhere('kpop_items.bought_place', 'like', "%{$search}%")
                        ->orWhereHas('era', fn ($era) => $era->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('version', fn ($version) => $version->where('name', 'like', "%{$search}%"));
                });
            });

        match (request()->input('sort_by')) {
            'era' => $query->leftJoin('kpop_eras', 'kpop_eras.id', '=', 'kpop_items.kpop_era_id')
                ->orderBy('kpop_eras.name', $direction),
            'version' => $query->leftJoin('kpop_eras_versions', 'kpop_eras_versions.id', '=', 'kpop_items.kpop_era_version_id')
                ->orderBy('kpop_eras_versions.name', $direction),
            'artist_name', 'bought_price', 'bought_place', 'created_at' => $query->orderBy('kpop_items.'.request()->input('sort_by'), $direction),
            default                                                     => $query->orderBy('kpop_items.id', $direction),
        };

        return KpopItemResource::collection($query->paginate($this->perPage()));
    }

    /**
     * Collection stats for the gallery header and the home dashboard.
     */
    public function summary()
    {
        $items = KpopItem::ownedBy();

        $byArtist = KpopItem::ownedBy()
            ->whereNotNull('artist_name')
            ->groupBy('artist_name')
            ->selectRaw('artist_name as name, COUNT(*) as total')
            ->orderByDesc('total')
            ->orderBy('artist_name')
            ->get();

        $byEra = KpopItem::ownedBy()
            ->join('kpop_eras', 'kpop_eras.id', '=', 'kpop_items.kpop_era_id')
            ->groupBy('kpop_eras.id', 'kpop_eras.name')
            ->selectRaw('kpop_eras.id, kpop_eras.name, COUNT(*) as total')
            ->orderByDesc('total')
            ->orderBy('kpop_eras.name')
            ->get();

        $latest = KpopItem::ownedBy()
            ->with($this->withRelations())
            ->latest('id')
            ->limit(6)
            ->get();

        return response()->json([
            'data' => [
                'total_items'   => (clone $items)->count(),
                'total_spent'   => Money::fromCents((int) (clone $items)->sum('bought_price')),
                'average_price' => Money::fromCents((int) round((clone $items)->whereNotNull('bought_price')->avg('bought_price') ?? 0)),
                'artists_count' => $byArtist->count(),
                'eras_count'    => $byEra->count(),
                'by_artist'     => $byArtist->map(fn ($row) => ['name' => $row->name, 'total' => (int) $row->total]),
                'by_era'        => $byEra->map(fn ($row) => ['id' => $row->id, 'name' => $row->name, 'total' => (int) $row->total]),
                'latest'        => KpopItemResource::collection($latest),
            ],
        ]);
    }

    public function show($id)
    {
        $record = KpopItem::ownedBy()->with($this->withRelations())->find($id);

        if (!$record) {
            return $this->notFound();
        }

        return new KpopItemResource($record);
    }

    public function store(Request $request)
    {
        return $this->save($request, new KpopItem(), __('Record successfully created.'));
    }

    public function update(Request $request, $id)
    {
        $record = KpopItem::ownedBy()->find($id);

        if (!$record) {
            return $this->notFound();
        }

        return $this->save($request, $record, __('Record successfully updated.'));
    }

    public function destroy($id)
    {
        $record = KpopItem::ownedBy()->find($id);

        if (!$record) {
            return $this->notFound();
        }

        $record->delete();

        return response()->json(['message' => __('Record successfully deleted.')]);
    }

    private function save(Request $request, KpopItem $record, string $message)
    {
        $validator = Validator::make($request->all(), [
            'artist_name'            => ['required', 'string', 'max:255'],
            'kpop_era_id.id'         => ['required', Rule::exists('kpop_eras', 'id')],
            'kpop_era_version_id.id' => [
                'required',
                Rule::exists('kpop_eras_versions', 'id')->where('kpop_era_id', $request->input('kpop_era_id.id')),
            ],
            'bought_price'           => ['nullable', 'regex:/^\d{1,3}(,?\d{3})*(\.\d{1,2})?$/'],
            'bought_place'           => ['nullable', 'string', 'max:255'],
            'comment'                => ['nullable', 'string', 'max:5000'],
            'bought_comment'         => ['nullable', 'string', 'max:5000'],
            'photocard_image_upload' => ['nullable', 'file', 'image', 'max:4096'],
        ], [
            'bought_price.regex'            => __('The bought price must be an amount like 12.50.'),
            'kpop_era_version_id.id.exists' => __('The selected version does not belong to the selected era.'),
        ], [
            'kpop_era_id.id'         => 'era',
            'kpop_era_version_id.id' => 'version',
        ]);

        if ($validator->fails()) {
            // The form binds errors to the object keys (kpop_era_id), not the nested ".id".
            $errors = collect($validator->errors()->toArray())
                ->mapWithKeys(fn ($messages, $key) => [str_replace('.id', '', $key) => $messages]);

            return response()->json(['message' => __('Error saving record.'), 'errors' => $errors], 422);
        }

        try {
            $record = DB::transaction(function () use ($request, $record) {
                $record->artist_name = $request->input('artist_name');
                $record->kpop_era_id = $request->input('kpop_era_id.id');
                $record->kpop_era_version_id = $request->input('kpop_era_version_id.id');
                $record->comment = $request->input('comment');
                $record->bought_price = $request->filled('bought_price') ? Money::toCents($request->input('bought_price')) : null;
                $record->bought_place = $request->input('bought_place');
                $record->bought_comment = $request->input('bought_comment');
                $record->user_id ??= Auth::id();
                $record->project_id ??= KpopItem::DEFAULT_PROJECT_ID;
                $record->save();

                UploadedFile::syncFiles($record->photocardImages, $request->input('photocard_image'));

                if ($request->hasFile('photocard_image_upload')) {
                    UploadedFile::store($record, KpopItem::FileTypePhotocardImage, $request->file('photocard_image_upload'), null, 40);
                }

                return $record;
            });
        } catch (\Throwable $th) {
            return $this->serverError($th);
        }

        return response()->json([
            'message' => $message,
            'data'    => new KpopItemResource($record->load($this->withRelations())),
        ]);
    }

    private function withRelations(): array
    {
        return ['version', 'era', 'photocardImages'];
    }
}
