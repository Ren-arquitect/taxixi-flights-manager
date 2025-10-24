<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AenaIngestion extends Model
{
    protected $fillable = ['source','airport','fetched_at','count','hash'];
    protected $casts = ['fetched_at' => 'datetime'];

    public function payloads() { return $this->hasMany(AenaPayload::class, 'ingestion_id'); }
}
