<?php

namespace HafizRuslan\KpopCollection\app\Models;

use Illuminate\Database\Eloquent\Model;

class KpopEra extends Model
{
    protected $table = 'kpop_eras';

    // Eras and versions were created under this project id; the lookups filter on it.
    const DEFAULT_PROJECT_ID = 111111;

    public function versions()
    {
        return $this->hasMany(KpopEraVersion::class, 'kpop_era_id', 'id');
    }

    public function items()
    {
        return $this->hasMany(KpopItem::class, 'kpop_era_id', 'id');
    }
}
