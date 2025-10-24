<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AenaPayload extends Model
{
    protected $fillable = ['ingestion_id','flight_key','raw','raw_hash','material_hash'];
    protected $casts = ['raw' => 'array'];

    public function ingestion() { return $this->belongsTo(AenaIngestion::class, 'ingestion_id'); }
}
