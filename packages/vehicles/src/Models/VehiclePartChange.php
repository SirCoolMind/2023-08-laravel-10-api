<?php

namespace HafizRuslan\Vehicles\Models;

use App\Models\Concerns\BelongsToUser;
use HafizRuslan\UploadedFiles\Models\Concerns\HasAttachments;
use HafizRuslan\UploadedFiles\Models\UploadedFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehiclePartChange extends Model
{
    use BelongsToUser;
    use HasAttachments;

    public const FileTypeReceipt = 'vehicle_receipt';

    protected $fillable = ['user_id', 'vehicle_part_id', 'changed_at', 'mileage', 'brand', 'part_number', 'store', 'cost', 'notes'];

    protected function casts(): array
    {
        return ['changed_at' => 'date:Y-m-d', 'mileage' => 'integer', 'cost' => 'float'];
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(VehiclePart::class, 'vehicle_part_id');
    }

    public function receipts()
    {
        return $this->attachmentsOfType(self::FileTypeReceipt);
    }

    public function deleteWithReceipts(): void
    {
        foreach ($this->receipts as $file) {
            UploadedFile::deleteFile($file);
        }

        $this->delete();
    }

    public function present(): array
    {
        return [
            ...$this->toArray(),
            'attachments' => $this->receipts->map(fn ($file) => [
                'id'           => $file->id,
                'source'       => $file->retrievePath(),
                'filename'     => $file->original_filename,
                'is_available' => true,
            ])->all(),
        ];
    }
}
