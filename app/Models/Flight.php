<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Flight extends Model
{
    // Opción A (recomendada en proyectos internos):
    protected $guarded = []; // permite asignación masiva de todos los campos

    // Opción B (si prefieres controlar campos):
    // protected $fillable = [
    //     'airport','type','flight_no','airline','origin','destination',
    //     'scheduled_at','estimated_at','actual_at','status','phase',
    //     'belt_or_gate','terminal','aena_id',
    //     'airport_tz','service_date','source_hash','archived_at',
    // ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'estimated_at' => 'datetime',
        'actual_at'    => 'datetime',
        'scraped_at'   => 'datetime',
        'archived_at'  => 'datetime',
        'service_date' => 'date',
    ];
    public function updates()
{
    return $this->hasMany(FlightUpdate::class);
}
}
