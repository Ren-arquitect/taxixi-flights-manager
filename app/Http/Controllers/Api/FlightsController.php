<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Flight;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class FlightsController extends Controller
{
    /**
     * GET /api/v1/flights/live
     * → vuelos actuales (no archivados, hoy ±12h)
     */
    public function live(Request $request)
    {
        $airport = strtoupper($request->query('airport'));
        $type    = $request->query('type', 'arrivals');
        $limit   = min((int)$request->query('limit', 50), 200);
        $cursor  = $request->query('cursor');

        if (!$airport) {
            return response()->json(['error' => 'airport required'], 400);
        }

        $now  = Carbon::now('UTC');
        $from = $now->copy()->subHours(12);
        $to   = $now->copy()->addHours(12);

        $query = Flight::query()
            ->where('airport', $airport)
            ->where('type', $type)
            ->whereNull('archived_at')
            ->whereBetween('scheduled_at', [$from, $to])
            ->orderBy('scheduled_at', 'asc')
            ->limit($limit + 1); // +1 para saber si hay más

        if ($cursor) {
            $query->where('id', '>', $cursor);
        }

        $rows = $query->get();

        $nextCursor = null;
        if ($rows->count() > $limit) {
            $nextCursor = $rows->pop()->id; // extrae el último y guarda su ID
        }

        return response()->json([
            'data' => $rows->values(),
            'meta' => [
                'pagination' => [
                    'cursor' => $cursor,
                    'next'   => $nextCursor,
                    'count'  => $rows->count(),
                ],
            ],
        ]);
    }

    /**
     * GET /api/v1/flights/day
     * → vuelos del día indicado (archivados + activos)
     */
    public function day(Request $request)
    {
        $airport = strtoupper($request->query('airport'));
        $type    = $request->query('type', 'arrivals');
        $date    = $request->query('date');

        if (!$airport || !$date) {
            return response()->json(['error' => 'airport and date required'], 400);
        }

        $limit  = min((int)$request->query('limit', 200), 500);
        $cursor = $request->query('cursor');

        $query = Flight::query()
            ->where('airport', $airport)
            ->where('type', $type)
            ->whereDate('service_date', $date)
            ->orderBy('scheduled_at', 'asc')
            ->limit($limit + 1);

        if ($cursor) {
            $query->where('id', '>', $cursor);
        }

        $rows = $query->get();

        $nextCursor = null;
        if ($rows->count() > $limit) {
            $nextCursor = $rows->pop()->id;
        }

        return response()->json([
            'data' => $rows->values(),
            'meta' => [
                'pagination' => [
                    'cursor' => $cursor,
                    'next'   => $nextCursor,
                    'count'  => $rows->count(),
                ],
            ],
        ]);
    }

    /**
     * LEGACY fallback (mantener temporalmente)
     */
    public function legacy(string $type, string $airport)
    {
        return $this->live(new Request([
            'type'    => $type,
            'airport' => $airport,
        ]));
    }
}
