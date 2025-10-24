<?php

namespace App\Services;

use App\Models\Flight;
use App\Models\FlightUpdate;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class UpsertFlightService
{
    /**
     * Campos "materiales" que, si cambian, consideramos actualización real.
     * Ajusta esta lista a lo que te devuelve AENA.
     */
    private array $materialFields = [
        'airport','type','flight_no','airline','origin','destination',
        'scheduled_at','estimated_at','actual_at','status','phase',
        'belt_or_gate','terminal','aena_id',
    ];

    /**
     * Upsert de un vuelo a partir de datos normalizados (ya en nuestro naming).
     * - Guarda solo cambios (update parcial)
     * - Registra diffs en flight_updates
     * - Calcula service_date en TZ del aeropuerto
     */
    public function upsert(array $data): array
{
    // Normaliza zona horaria
    $airportTz = $data['airport_tz'] ?? $this->guessAirportTz($data['airport'] ?? 'FUE');

    // Normaliza fechas a UTC
    foreach (['scheduled_at', 'estimated_at', 'actual_at', 'scraped_at'] as $key) {
        if (!empty($data[$key])) {
            $data[$key] = Carbon::parse($data[$key])->utc();
        } else {
            $data[$key] = null;
        }
    }

    // Deriva fecha operativa local (service_date)
    $data['airport_tz'] = $airportTz;
    $data['service_date'] = $this->deriveServiceDate($data['scheduled_at'], $airportTz);

    // Si no se puede derivar, usamos la fecha actual local del aeropuerto
    if (!$data['service_date']) {
        $data['service_date'] = Carbon::now($airportTz)->toDateString();
    }

    // Limpieza de flight_no
    $data['flight_no'] = trim(strtoupper($data['flight_no'] ?? ''));

    // Hash de campos materiales
    $material = Arr::only($data, $this->materialFields);
    $sourceHash = hash('sha256', json_encode($material, JSON_UNESCAPED_UNICODE));
    $data['source_hash'] = $sourceHash;

    // 🔎 Buscar vuelo existente
    $existing = Flight::query()
        ->where('airport', $data['airport'])
        ->where('type', $data['type'])
        ->whereRaw('LOWER(TRIM(flight_no)) = ?', [strtolower($data['flight_no'])])
        ->whereDate('service_date', $data['service_date'])
        ->first();

    // Si no existe, lo creamos
    if (!$existing) {
        $flight = Flight::create($data);
        $this->logUpdate($flight, [], Arr::only($flight->toArray(), $this->materialFields), $data['scraped_at'] ?? null);
        return ['flight' => $flight, 'action' => 'created'];
    }

    // Si no cambió el hash → no actualizar
    if ($existing->source_hash === $sourceHash) {
        return ['flight' => $existing, 'action' => 'skipped'];
    }

    // Detectar campos cambiados
    $prev = Arr::only($existing->toArray(), $this->materialFields);
    $next = Arr::only(array_merge($existing->toArray(), $data), $this->materialFields);

    $changed = [];
    foreach ($this->materialFields as $f) {
        $a = $prev[$f] ?? null;
        $b = $next[$f] ?? null;
        if ($a instanceof \DateTimeInterface) $a = Carbon::parse($a)->utc()->toIso8601String();
        if ($b instanceof \DateTimeInterface) $b = Carbon::parse($b)->utc()->toIso8601String();
        if ($a !== $b) $changed[] = $f;
    }

    if (empty($changed)) {
        $existing->update(['source_hash' => $sourceHash]);
        return ['flight' => $existing->refresh(), 'action' => 'skipped'];
    }

    // Actualizar solo campos cambiados
    $updateData = Arr::only($data, array_merge($changed, ['source_hash', 'airport_tz', 'service_date']));
    $existing->fill($updateData)->save();

    $this->logUpdate($existing, Arr::only($prev, $changed), Arr::only($next, $changed), $data['scraped_at'] ?? null);

    return ['flight' => $existing->refresh(), 'action' => 'updated', 'changed' => $changed];
}



    private function deriveServiceDate(?Carbon $scheduledAt, string $tz): ?string
{
    try {
        if ($scheduledAt instanceof Carbon) {
            return $scheduledAt->copy()->setTimezone($tz)->toDateString();
        }
        if (is_string($scheduledAt) && !empty($scheduledAt)) {
            return Carbon::parse($scheduledAt)->setTimezone($tz)->toDateString();
        }
    } catch (\Throwable $e) {
        // Ignorar errores de parseo
    }

    // Si no hay hora programada válida, devolvemos la fecha local actual
    return Carbon::now($tz)->toDateString();
}


    private function guessAirportTz(string $airport): string
    {
        // Extiende esta tabla según vayas añadiendo aeropuertos
        return [
            'FUE' => 'Atlantic/Canary',
            'LPA' => 'Atlantic/Canary',
            'TFN' => 'Atlantic/Canary',
            'TFS' => 'Atlantic/Canary',
            'MAD' => 'Europe/Madrid',
            'BCN' => 'Europe/Madrid',
        ][$airport] ?? 'UTC';
    }

    private function logUpdate(Flight $flight, array $prev, array $next, $sourceAt = null): void
    {
        FlightUpdate::create([
            'flight_id'      => $flight->id,
            'changed_fields' => array_keys($next),
            'prev'           => $prev,
            'next'           => $next,
            'source_at'      => $sourceAt ? Carbon::parse($sourceAt)->utc() : null,
        ]);
    }
}
