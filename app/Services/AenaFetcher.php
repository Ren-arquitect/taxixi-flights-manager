<?php

namespace App\Services;

interface AenaFetcher
{
    /**
     * Devuelve vuelos crudos tal y como venga de AENA/scraper.
     * Debe retornar un array de items (uno por vuelo) y un timestamp de referencia.
     *
     * @return array{items: array<int, array>, fetched_at: \Illuminate\Support\Carbon}
     */
    public function fetch(string $airport, ?string $type = null): array;
}
