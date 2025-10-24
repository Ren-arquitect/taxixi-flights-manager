<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8" />
  <title>Taxixi Flights Manager API</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <style>
    html,body {height:100%;margin:0;background:#0b0f14;color:#e6edf3;font-family:ui-sans-serif,system-ui,-apple-system;}
    #scalar {height:100vh}
    pre.err {background:#1a1f2a;color:#ffb4b4;padding:10px;border-radius:8px;overflow:auto}
  </style>
</head>
<body>
  <div id="scalar"></div>
  <div id="fallback" style="display:none;padding:16px">
    <h3>⚠️ No se pudo cargar la UI</h3>
    <pre class="err" id="errorBox"></pre>
  </div>
  <script src="{{ asset('vendor/scalar/scalar-standalone.min.js') }}"></script>
  <script>
    (function () {
      const el=document.getElementById('scalar'), fb=document.getElementById('fallback'), box=document.getElementById('errorBox');
      const spec='{{ url('/api/v1/openapi.json') }}';
      try {
        if(!window.ScalarAPIReference) throw new Error('ScalarAPIReference no disponible (local)');
        window.ScalarAPIReference.render(el, { spec:{ url: spec }, theme:'alternate', layout:'modern' });
      } catch(e) { fb.style.display='block'; box.textContent=e.stack||String(e); }
    })();
  </script>
</body>
</html>
