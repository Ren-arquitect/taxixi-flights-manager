<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\File;

class DocsController extends Controller
{
    public function openapiJson()
    {
        $path = resource_path('docs/openapi.json');
        abort_unless(File::exists($path), 404, 'openapi.json not found');

        $json = File::get($path);
        $json = str_replace('__DOCS_SERVER_URL__', config('app.url', 'http://localhost:8000'), $json);

        return response($json, 200, ['Content-Type' => 'application/json']);
    }

    // UI principal: Redoc (estable)
    public function ui()
{
    // 1) Lee el spec desde resources y reemplaza el server
    $path = resource_path('docs/openapi.json');
    abort_unless(\Illuminate\Support\Facades\File::exists($path), 404, 'openapi.json not found');

    $json = \Illuminate\Support\Facades\File::get($path);
    // Asegúrate de que el spec es 3.0.3 (Redoc 2.x no soporta 3.1)
    $json = preg_replace('/"openapi"\s*:\s*"3\.\d+\.\d+"/', '"openapi":"3.0.3"', $json);

    // Reemplaza el server por la URL de la app (http://localhost:8000 en local)
    $json = str_replace('__DOCS_SERVER_URL__', config('app.url', 'http://localhost:8000'), $json);

    // 2) Parseamos a array y lo re-serializamos limpio (sin BOM/espacios raros)
    $specArray = json_decode($json, true);
    if (!is_array($specArray)) {
        return response('<pre style="color:#b00">Spec no es JSON válido</pre>', 500);
    }
    $specEscaped = json_encode($specArray, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);

    // 3) HTML con Redoc.init(specObject) y bundle local
    $html = <<<HTML
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <title>Taxixi Flights Manager API — Docs</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <style>
    html,body{margin:0;height:100%}
    #redoc{height:100vh}
    .err{position:fixed;bottom:0;left:0;right:0;background:#1a1f2a;color:#ffb4b4;padding:8px;font:12px ui-monospace,monospace}
  </style>
  <script src="/vendor/redoc/redoc.standalone.js"></script>
</head>
<body>
  <div id="redoc"></div>
  <script>
    (function() {
      try {
        if (!window.Redoc || !window.Redoc.init) throw new Error('Redoc no disponible');
        var spec = {$specEscaped}; // ← objeto JS listo
        Redoc.init(spec, {
          scrollYOffset: 0,
          hideDownloadButton: false,
          expandResponses: "200,201"
        }, document.getElementById('redoc'));
      } catch (e) {
        var box = document.createElement('pre');
        box.className = 'err';
        box.textContent = e && e.stack ? e.stack : String(e);
        document.body.appendChild(box);
      }
    })();
  </script>
</body>
</html>
HTML;

    return response($html, 200)->header('Content-Type','text/html');
}


// ayudante para escapar JSON seguro
private function json(string $value): string
{
    return json_encode($value, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
}

    // UI alternativa: Scalar (opcional)
    public function scalar()
    {
        return response()->view('docs');
    }
}
