<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FlightUpdate extends Model
{
    protected $fillable = ['flight_id','changed_fields','prev','next','source_at'];
    protected $casts = [
        'changed_fields' => 'array',
        'prev' => 'array',
        'next' => 'array',
        'source_at' => 'datetime',
    ];

    public function flight()
{
    return $this->belongsTo(Flight::class);
}
}
