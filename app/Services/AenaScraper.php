<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Symfony\Component\DomCrawler\Crawler;
use GuzzleHttp\Cookie\CookieJar;

class AenaScraper
{
    private string $tz = 'Europe/Madrid';

    public function fetchFlights(string $airportIata = 'FUE', string $type = 'arrivals'): array
    {
        $airportIata = strtoupper($airportIata);
        $type        = $type === 'departures' ? 'departures' : 'arrivals';
        $this->tz    = $this->tzForAirport($airportIata);

        $flightType  = $type === 'departures' ? 'S' : 'L';
        $verify      = filter_var(env('AENA_SSL_VERIFY', 'false'), FILTER_VALIDATE_BOOLEAN);
        $debugDump   = filter_var(env('AENA_DEBUG_DUMP', 'true'),  FILTER_VALIDATE_BOOLEAN);

        $jar = new CookieJar();
        $client = Http::withHeaders([
                'User-Agent'      => config('app.user_agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124 Safari/537.36'),
                'Accept'          => 'application/json, text/html;q=0.8,*/*;q=0.5',
                'Accept-Language' => 'es-ES,es;q=0.9',
                'Cache-Control'   => 'no-cache',
                'Pragma'          => 'no-cache',
                'Referer'         => 'https://www.aena.es/es/infovuelos.html',
            ])
            ->timeout(30)
            ->withOptions([
                'verify'          => $verify,
                'cookies'         => $jar,
                'allow_redirects' => true,
            ]);

        try { $client->get('https://www.aena.es/es/infovuelos.html'); } catch (\Throwable $e) { info('AENA seed: '.$e->getMessage()); }

        // 1️⃣ REST
        try {
            $restUrl = $this->restEndpoint($airportIata, $type);
            $rest    = $client->get($restUrl);
            if ($rest->ok() && $this->looksLikeJson($rest->body())) {
                if ($debugDump) @file_put_contents(storage_path('app/aena-rest.json'), (string)$rest->body());
                $json  = json_decode((string)$rest->body(), true);
                $items = $this->fromJson($json, $airportIata, $type);
                return $this->filter12h($items);
            }
        } catch (\Throwable $e) {
            info('AENA REST failed: '.$e->getMessage());
        }

        // 2️⃣ HTML Fallback
        $sat = $client->get('https://www.aena.es/sites/Satellite', [
            'pagename'   => 'AENA_ConsultarVuelos',
            'airport'    => $airportIata,
            'flightType' => $flightType,
            'dosDias'    => 'si',
        ]);

        if (!$sat->ok()) {
            info('AENA Satellite HTTP error: '.$sat->status());
            return [];
        }

        $body = (string) $sat->body();
        if ($debugDump) @file_put_contents(storage_path('app/aena-last.html'), $body);

        if ($this->looksLikeJson($body)) {
            $json  = json_decode($body, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $items = $this->fromJson($json, $airportIata, $type);
                return $this->filter12h($items);
            }
        }

        return $this->filter12h($this->fromHtml($body, $airportIata, $type));
    }

    public function fetch(string $airportIata = 'FUE', string $type = 'arrivals'): array
    {
        return $this->fetchFlights($airportIata, $type);
    }

    private function restEndpoint(string $airportIata, string $type): string
    {
        return $type === 'departures'
            ? "https://www.aena.es/sites/REST/controller/AENAInfovuelosCO/buscarAeropuertosOrigen/{$airportIata}"
            : "https://www.aena.es/sites/REST/controller/AENAInfovuelosCO/buscarAeropuertosDestino/{$airportIata}";
    }

    private function looksLikeJson(?string $s): bool
    {
        if ($s === null) return false;
        $t = ltrim($s);
        return $t !== '' && ($t[0] === '{' || $t[0] === '[');
    }

    private function fromJson(array $json, string $airportIata, string $type): array
    {
        $list = isset($json[0]) || empty($json)
            ? $json
            : ($json['vuelos'] ?? []);

        $now   = Carbon::now($this->tz);
        $items = [];

        foreach ($list as $v) {
            $estado = $v['estado'] ?? null;

            $items[] = [
                'airport'       => strtoupper($airportIata),
                'type'          => $type,
                'flight_no'     => $this->composeFlight($v),
                'airline'       => $v['nombreCompania'] ?? ($v['compania'] ?? null),
                'airline_logo'  => $this->normalizeLogoUrl(
                    $v['urlLogoCompaniaDesktopMin1600'] ??
                    $v['urlLogoCompaniaDesktopMax1600'] ??
                    $v['urlLogoCompaniaTablet'] ??
                    $v['urlLogoCompaniaMobile'] ?? null
                ),
                'origin'        => $v['ciudadIataOtro'] ?? ($v['iataOtro'] ?? null),
                'scheduled_at'  => $this->composeDateTime($v['fecha'] ?? null, $v['horaProgramada'] ?? null, $now),
                'estimated_at'  => $this->composeDateTime($v['fechaEstimada'] ?? null, $v['horaEstimada'] ?? null, $now),
                'actual_at'     => $this->composeDateTime($v['fechaReal'] ?? $v['fechaRealLlegada'] ?? null, $v['horaReal'] ?? $v['horaRealLlegada'] ?? null, $now),
                'status'        => $estado,
                'phase'         => $this->mapPhase($estado, $type), // 👈 correcto
                'belt_or_gate'  => $type === 'arrivals'
                    ? ($v['cintaPrimera'] ?? $v['salaPrimera'] ?? null)
                    : ($v['salaPrimera'] ?? $v['cintaPrimera'] ?? null),
            ];
        }

        return $items;
    }

    private function mapPhase(?string $status, string $type): string
    {
        $s = strtoupper(trim((string)$status));
        if ($s === '' || $s === '-') return 'DESCONOCIDA';

        return match ($s) {
            'FLY' => 'EN_RUTA',
            'LND' => 'ATERRIZANDO',
            'IBK', 'FNL' => 'EN_TIERRA',
            'INI' => 'EN_RUTA',
            'BOR' => $type === 'departures' ? 'EN_TIERRA' : 'EN_RUTA',
            'SCH' => 'PROGRAMADO',
            default => (str_contains($s, 'ATERR') ? 'ATERRIZANDO'
                : (str_contains($s, 'VUELO') ? 'EN_RUTA'
                : (str_contains($s, 'PROGRAM') ? 'PROGRAMADO' : 'DESCONOCIDA'))),
        };
    }

    private function normalizeLogoUrl(?string $url): ?string
    {
        if (!$url) return null;
        $url = trim($url);
        if ($url === '' || strtolower($url) === 'null') return null;
        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) return $url;
        return 'https://www.aena.es' . ($url[0] === '/' ? $url : '/' . $url);
    }

    private function filter12h(array $items): array
    {
        $now = Carbon::now($this->tz);
        return array_values(array_filter($items, fn($r) =>
            ($t = $r['actual_at'] ?? $r['estimated_at'] ?? $r['scheduled_at'] ?? null)
            && Carbon::parse($t, $this->tz)->betweenIncluded($now->copy()->subHours(12), $now->copy()->addHours(12))
        ));
    }

    private function tzForAirport(string $iata): string
    {
        $canary = ['FUE','LPA','TFN','TFS','ACE','SPC','GMZ','VDE'];
        return in_array(strtoupper($iata), $canary, true) ? 'Atlantic/Canary' : 'Europe/Madrid';
    }

    private function composeDateTime(?string $d, ?string $t, Carbon $baseNow): ?string
    {
        if (!$d && !$t) return null;
        try {
            return $d && $t
                ? (Carbon::createFromFormat('d/m/Y H:i:s', "$d $t", $this->tz)
                    ?: Carbon::createFromFormat('d/m/Y H:i', "$d $t", $this->tz))
                    ->toDateTimeString()
                : ($t ? $this->toTodayFromHHMM($t, $baseNow)?->toDateTimeString() : Carbon::createFromFormat('d/m/Y', $d, $this->tz)->startOfDay()->toDateTimeString());
        } catch (\Throwable) {
            return null;
        }
    }

    private function toTodayFromHHMM(string $hhmmss, Carbon $baseNow): ?Carbon
    {
        if (!preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $hhmmss, $m)) return null;
        $dt = $baseNow->copy()->setTime((int)$m[1], (int)$m[2], 0);
        $diff = $dt->diffInHours($baseNow, false);
        if ($diff < -12) $dt->subDay();
        elseif ($diff > 12) $dt->addDay();
        return $dt;
    }

    private function composeFlight(array $v): ?string
    {
        $num = trim((string)($v['numVuelo'] ?? ''));
        if ($num === '') return null;
        $iata = trim((string)($v['iataCompania'] ?? ''));
        if ($iata !== '') {
            $clean = preg_replace('/\s+/', '', $num);
            if (stripos($clean, $iata) === 0) return strtoupper($clean);
            return strtoupper($iata . $clean);
        }
        return strtoupper($num);
    }
}
