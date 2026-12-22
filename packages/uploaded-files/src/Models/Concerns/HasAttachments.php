<?php

namespace HafizRuslan\UploadedFiles\Models\Concerns;

use HafizRuslan\UploadedFiles\Models\UploadedFile;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\Request;

trait HasAttachments
{
    public function attachmentsOfType(string $type): MorphMany
    {
        return $this->morphMany(UploadedFile::class, 'model')->where('type', $type);
    }

    public function syncAttachments(
        Request $request,
        string $relation,
        string $type,
        string $keptKey,
        string $uploadKey,
        ?array $resizeTarget = null,
        int $imageQuality = 75,
    ): void {
        UploadedFile::syncFiles($this->$relation, $request->input($keptKey));

        if ($request->hasFile($uploadKey)) {
            UploadedFile::store($this, $type, $request->file($uploadKey), $resizeTarget, $imageQuality);
        }
    }
}
