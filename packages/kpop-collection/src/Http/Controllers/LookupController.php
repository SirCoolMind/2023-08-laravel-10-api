<?php

namespace HafizRuslan\KpopCollection\Http\Controllers;

use App\Http\Controllers\Controller;
use HafizRuslan\KpopCollection\Http\Resources\KpopEraResource;
use HafizRuslan\KpopCollection\Http\Resources\KpopEraVersionResource;
use HafizRuslan\KpopCollection\Models\KpopEra;
use HafizRuslan\KpopCollection\Models\KpopEraVersion;
use Illuminate\Http\Request;

class LookupController extends Controller
{
    public function kpopEras()
    {
        $records = KpopEra::query()
            ->where('project_id', KpopEra::DEFAULT_PROJECT_ID)
            ->orderBy('name')
            ->get();

        return KpopEraResource::collection($records);
    }

    public function kpopVersions(Request $request)
    {
        $eraId = $request->input('kpop_era_id');

        $records = KpopEraVersion::query()
            ->where('project_id', KpopEra::DEFAULT_PROJECT_ID)
            ->when($eraId, fn ($query) => $query->where('kpop_era_id', $eraId))
            ->orderBy('name')
            ->get();

        return KpopEraVersionResource::collection($records);
    }
}
