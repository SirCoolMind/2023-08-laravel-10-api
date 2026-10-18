<?php

namespace HafizRuslan\KpopCollection\app\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class KpopEraResource extends JsonResource
{
    public function toArray($request)
    {
        if (Str::contains($request->path(), 'lookup/')) {
            return $this->lookup($request);
        }

        return [
            'id'             => $this->id,
            'name'           => $this->name,
            'versions'       => KpopEraVersionResource::collection($this->whenLoaded('versions')),
            'versions_count' => $this->whenCounted('versions'),
            'items_count'    => $this->whenCounted('items'),
            'project_id'     => $this->project_id,
            'created_at'     => $this->created_at,
            'updated_at'     => $this->updated_at,
        ];
    }

    public function lookup($request)
    {
        return [
            'id'   => $this->id,
            'name' => $this->name,
        ];
    }
}
