@php
use Carbon\Carbon;

$displayTz = 'Atlantic/Canary';
$originTz  = $sourceTz ?? env('FLIGHTS_SOURCE_TZ', 'Europe/Madrid');

$toDisplay = function ($dt) use ($displayTz, $originTz): ?Carbon {
    if (!$dt) return null;
    if ($dt instanceof \Carbon\Carbon) {
        $local = \Carbon\Carbon::createFromFormat('Y-m-d H:i:s', $dt->format('Y-m-d H:i:s'), $originTz);
        return $local->setTimezone($displayTz);
    }
    $str = (string)$dt;
    $hasOffset = preg_match('/(Z|[+\-]\d{2}:?\d{2})$/', $str);
    $c = $hasOffset ? \Carbon\Carbon::parse($str) : \Carbon\Carbon::parse($str, $originTz);
    return $c->setTimezone($displayTz);
};

$fmt = function ($dt) use ($toDisplay) {
    $c = $toDisplay($dt);
    return $c ? $c->format('H:i') : '';
};

$punctuality = function ($scheduledAt, $estimatedAt, $actualAt) use ($toDisplay) : array {
    $s = $toDisplay($scheduledAt);
    $best = $actualAt ?: $estimatedAt ?: null;
    $e = $best ? $toDisplay($best) : null;
    if (!$s || !$e) return ['EN HORA','state-on', null];
    $diff = $s->diffInMinutes($e, false);
    $thr  = 5;
    if     ($diff >=  $thr) return ['RETRASADO','state-late',  $diff];
    elseif ($diff <= -$thr) return ['ADELANTADO','state-early',$diff];
    return ['EN HORA','state-on', 0];
};

$get = fn($row,$key,$default=null) => data_get($row,$key,$default);
@endphp

<!doctype html>
<html lang="es">
<head>
  <script>
  (function(){
    var r = new URLSearchParams(location.search).get('rotate');
    if (r === '90')  document.documentElement.classList.add('pre-rotate-90');
    if (r === '270') document.documentElement.classList.add('pre-rotate-270');
  })();
  </script>

  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, height=device-height, initial-scale=1, viewport-fit=cover">
  <title>Taxixi — Panel {{ ($type ?? 'arrivals') === 'departures' ? 'Salidas' : 'Llegadas' }}</title>

  <style>
  /* ====== ROTACIÓN TEMPRANA ====== */
  html.pre-rotate-90 body{
    position:fixed; top:0; left:0; width:100vh; height:100vw;
    transform:rotate(90deg) translateY(-100vh);
    transform-origin:top left; overflow:hidden;
  }
  html.pre-rotate-270 body{
    position:fixed; top:0; left:0; width:100vh; height:100vw;
    transform:rotate(-90deg) translateX(-100vh);
    transform-origin:top left; overflow:hidden;
  }

  /* ====== VARIABLES ====== */
  :root{
    --tx-orange:#f59e0b; --tx-amber:#fbbf24;
    --bg:#0b0b0c; --text:#fff;

    --on:#10b981;     /* EN HORA */
    --late:#eb2f93;   /* RETRASADO */
    --early:#1fa6ff;  /* ADELANTADO */

    /* NEW: reducimos fijos para dar más aire a ORIGEN */
    --col1:200px;     /* antes 230 */
    --col3:100px;     /* antes 110, lo movemos un poco para compensar fonts */
    --row-h:80px;
    --colP: 60px;     /* antes 100 → más estrecha la FASE */
    --gapPS: 0px;     /* gap lateral FASE/ESTADO */
    --phaseSize:16px; /* antes 18 */
    --stateSize:17px; /* ligeramente menor */
  }

  *{box-sizing:border-box}
  html,body{
    height:100%; margin:0; background:var(--bg); color:var(--text);
    font-family:system-ui,-apple-system,Segoe UI,Roboto,Ubuntu,"Noto Sans",Arial;
    overflow:hidden;
  }

/* ===== HEADER ===== */
.header-bar{
  width:100%;
  background:linear-gradient(180deg,var(--tx-amber),var(--tx-orange));
  padding-bottom: 10px; /* 👈 añade aire visual entre logo y tabla */
}
.header-inner{
  width:100%;
  padding:6px 16px;                 /* (↓) menos alto */
  display:grid;
  grid-template-columns: var(--col1) 1fr var(--colP) var(--col3);
  align-items:center;
  column-gap:12px;
}

.logo-wrap-header{
  display:flex;
  align-items:center;
  height:36px;                     /* 👈 antes 44px → más pequeño */
  margin-top:4px;
}
.logo-wrap-header .logo-img{
  height:100%;
  width:auto;
  object-fit:contain;
  filter:drop-shadow(0 2px 4px rgba(0,0,0,.25));
}

  .header-center{ display:flex; justify-content:center; align-items:center; grid-column: 2 / 4; } /* NEW: ocupa columnas 2–3 */
  .plane-landing{
    width:60px; height:auto; display:block; fill:#fff; /* NEW: un poco menor */
    animation:plane-float 4s ease-in-out infinite; transform-origin:center center;
    filter:drop-shadow(0 2px 4px rgba(0,0,0,.25));
  }
  @keyframes plane-float{
    0%{ transform:translateY(0) rotate(-4deg) }
    25%{ transform:translateY(-4px) rotate(-6deg) }
    50%{ transform:translateY(0) rotate(-4deg) }
    75%{ transform:translateY(3px) rotate(-2deg) }
    100%{ transform:translateY(0) rotate(-4deg) }
  }
  .clock{ grid-column:4; justify-self:end; font-weight:900; font-size:36px; letter-spacing:1px } /* NEW: fuerza alineación columna 4 */

  /* ===== TABLA ===== */
  .board{ width:100%; padding:0 0 12px }
  .table{ width:100%; border-collapse:collapse; table-layout:fixed }
  col.col1{ width:var(--col1) }
  col.col2{ width:auto }
  col.col3{ width:var(--col3) }

  thead tr{ background:var(--tx-orange) }
  thead th{
    text-align:left; padding:8px 10px; color:#fff;     /* NEW: menos padding */
    font-weight:1000; font-size:20px; text-transform:uppercase; letter-spacing:.8px; /* NEW: -2px */
  }
  thead th:last-child{ text-align:right }

  tbody tr{ height:var(--row-h) }
  tbody tr.state-on{ background:var(--on) }
  tbody tr.state-late{ background:var(--late) }
  tbody tr.state-early{ background:var(--early) }
  tbody td{ padding:10px 12px; vertical-align:middle } /* NEW: menos padding */

  /* Col 1: Hora+logo */
  .time-wrap{ display:flex; align-items:center; gap:10px; white-space:nowrap } /* NEW: gap menor */
  .time-stack{ display:flex; flex-direction:column; line-height:1 }
  .time-prev{ font-size:16px; text-decoration:line-through; font-weight:800; opacity:.95 } /* NEW: -2px */
  .time-main{ font-size:36px; font-weight:1000; letter-spacing:.5px } /* NEW: -2px */
  .logo-wrap{
    width:68px; height:44px; border-radius:10px; background:#fff; /* NEW: más pequeño */
    display:flex; align-items:center; justify-content:center; padding:6px; flex-shrink:0
  }
  .logo-wrap img{ max-width:100%; max-height:100%; object-fit:contain; display:block }

  /* Col 2: Vuelo */
  .flight{ display:flex; align-items:center; gap:10px; overflow:hidden } /* NEW: gap menor */
  .flight-code{ font-size:26px; font-weight:1000; white-space:nowrap; min-width:85px } /* NEW: -2px */
  .origin-viewport{ position:relative; flex:1; overflow:hidden }
  .origin-marquee{ display:inline-block; white-space:nowrap; font-size:25px; font-weight:900; text-transform:uppercase }
  .origin-viewport.overflow .origin-marquee{ display:inline-block; will-change:transform; animation:marq var(--dur,12s) linear infinite } /* NEW */

  /* NEW: animación “distancia exacta” (sin saltos) */
  @keyframes marq{
    0%{ transform: translateX(0); }
    100%{ transform: translateX(calc(-1 * (var(--w, 0px) + var(--gap, 48px)))); }
  }

  /* Col 3: FASE / Col 4: ESTADO (más compactas) */
  .state{ text-align:right; white-space:nowrap; font-weight:1000; text-transform:uppercase; letter-spacing:.3px; font-size:17px } /* NEW */
  thead th.phase-h{ text-align:center; }
  td.phase{
    text-align:center; white-space:nowrap; font-weight:1000;
    text-transform:uppercase; letter-spacing:.3px; font-size:15px);
    padding-left: 2px; padding-right: 2px;           /* NEW */
  }
  td.state{ padding-left:2px; padding-right:2px; } /* NEW */

  tfoot td{ padding:0 }
  .band{ height:var(--row-h) }
  .band:nth-child(odd){ background:var(--tx-amber) }
  .band:nth-child(even){ background:var(--tx-orange) }

  @media (orientation: landscape){
    :root{ --col1:210px; --col3:120px } /* NEW: en apaisado, aún más hueco a ORIGEN */
    .clock{ font-size:34px }
    .time-main{ font-size:34px }
    .flight-code{ font-size:24px }
    .origin-marquee{ font-size:22px }
  }

  /* (tus hacks anti-hairline intactos) */
  .board { box-shadow: 0 0 0 1px var(--bg) inset; backface-visibility: hidden; transform: translateZ(0); }
  html, body { outline: none; -webkit-font-smoothing: antialiased; }
  body { box-shadow: 0 0 0 1px var(--bg) inset; }
  html, body { background-color: #0b0b0c; margin: 0; padding: 0; border: none; outline: none; overflow: hidden; -webkit-font-smoothing: antialiased; }
  table { border-collapse: collapse; border-spacing: 0; background-color: #0b0b0c; box-shadow: 0 0 0 1px #0b0b0c inset; }
  thead, tbody, tr, td, th { border: none; outline: none; background-clip: padding-box; }
  header, .header, .board-header { position: relative; z-index: 2; }
  .board { position: relative; z-index: 1; }
  @media (orientation: portrait){ body.rotate-90, body.rotate-270 { box-shadow: 0 0 0 2px #0b0b0c inset; } }

  /* Ajustes de “sellado” entre columnas para TVs guerreras */
  tbody tr > td { background-color: inherit; position: relative; }
  tbody tr > td:nth-child(2)::after, tbody tr > td.state::before{
    content:""; position:absolute; top:0; bottom:0; width:6px; background-color: inherit; pointer-events:none; will-change: transform;
  }
  tbody tr > td:nth-child(2)::after{ right:-3px; }
  tbody tr > td.state::before{ left:-3px; }

  tbody tr.state-on   { --rowbg: var(--on); }
  tbody tr.state-late { --rowbg: var(--late); }
  tbody tr.state-early{ --rowbg: var(--early); }
  tbody tr > td { background-color: var(--rowbg, transparent); }
  tbody tr > td:nth-child(2)::after{ right:-3px; width:8px; background: var(--rowbg); }
  tbody tr > td.state::before{ left:-3px; width:8px; background: var(--rowbg); }
  tbody td:nth-child(2) { transform: scaleX(1.002); transform-origin: right center; }

  *, *::before, *::after { box-shadow: none !important; }
  .board, table, body { box-shadow: none !important; }
  tbody td { border-left: 0 !important; border-right: 0 !important; }
  .header-bar{ margin-bottom: -3px !important; }
  .header-bar::after{ content:""; position:absolute; left:0; right:0; bottom:-3px; height:3px; background: var(--tx-orange); pointer-events:none; }
  thead th:nth-child(2){ border-right: 6px solid var(--tx-orange); }
  thead tr { border-bottom: 6px solid var(--tx-orange); }

  col.colP{ width:var(--colP) }
  </style>
</head>
<body>
@if(request('debug')==='1')
  <div style="position:fixed;z-index:99999;left:0;top:0;background:#111;color:#0f0;font:12px/1.4 monospace;padding:8px 10px;opacity:.95">
    ORIGIN_TZ={{ $originTz }} | DISPLAY_TZ=Atlantic/Canary<br>
    @php
      $row = ($flights ?? [])[0] ?? null;
      $get = fn($r,$k,$d=null)=>data_get($r,$k,$d);
      $s=$get($row,'scheduled_at'); $e=$get($row,'estimated_at'); $a=$get($row,'actual_at');
    @endphp
    S={{ (string)$s }} → {{ $fmt($s) }}<br>
    E={{ (string)$e }} → {{ $fmt($e) }}<br>
    A={{ (string)$a }} → {{ $fmt($a) }}<br>
  </div>
@endif

  <!-- Header -->
  <div class="header-bar">
    <div class="header-inner">
      <div class="logo-wrap-header">
        @include('partials.taxixi_logo')
      </div>
      <div class="header-center" aria-hidden="true">
        <svg class="plane-landing" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640">
          <path fill="#ffffff" d="M418.6 257.1L297.9 67.7C293.1 60.1 285.3 54.9 276.5 53.4L233.4 45.8C222.6 43.9 213.2 53.1 214.8 63.9L238.8 225.5L133.8 207L100 145.2C96.5 138.7 90.2 134.2 83.1 133L66 130C56.2 128.3 47.2 135.9 47.2 145.8L47.8 252.1C48 283 70.2 309.4 100.7 314.8L114.2 317.2L531.8 390.8C562.3 396.2 591.3 375.8 596.7 345.4C602.1 315 581.7 285.9 551.3 280.5L418.6 257.1zM256 448C273.7 448 288 433.7 288 416C288 398.3 273.7 384 256 384C238.3 384 224 398.3 224 416C224 433.7 238.3 448 256 448zM387.2 432.7C387.2 415 372.9 400.7 355.2 400.7C337.5 400.7 323.2 415 323.2 432.7C323.2 450.4 337.5 464.7 355.2 464.7C372.9 464.7 387.2 450.4 387.2 432.7z"/>
        </svg>
      </div>
      <div id="clock" class="clock">—:—</div>
    </div>
  </div>

  <!-- Tabla -->
  <div class="board">
    <table class="table" role="table" aria-label="Panel de vuelos">
      <colgroup>
        <col class="col1"><col class="col2"><col class="colP"><col class="col3">
      </colgroup>
      <thead>
        <tr>
          <th scope="col">Hora</th>
          <th scope="col">Vuelo</th>
          <th scope="col" class="phase-h">Fase</th>
          <th scope="col">Estado</th>
        </tr>
      </thead>
      <tbody id="tbody">
      @forelse(($flights ?? []) as $row)
        @php
          $phaseLabel = strtoupper(str_replace('_',' ', (string)$get($row, 'phase', '')));
          $scheduled = $get($row,'scheduled_at');
          $estimated = $get($row,'estimated_at');
          $actual    = $get($row,'actual_at') ?? $get($row,'real_at');

          [$label, $stateClass] = $punctuality($scheduled, $estimated, $actual);
          $mainTime = $fmt($actual ?: ($estimated ?: $scheduled));
          $showPrev = ($label !== 'EN HORA') && !empty($scheduled);

          $logo = trim((string)$get($row,'airline_logo',''));
          $logoOk = $logo && (str_starts_with($logo,'http://')||str_starts_with($logo,'https://'));

          $iata = $get($row,'airline_iata') ?: $get($row,'airline_code');
          $num  = preg_replace('/\s+/', '', (string) $get($row,'flight_no',''));
          $code = $num !== '' ? $num : (($iata?mb_strtoupper($iata).'—':'—'));
          $originText = mb_strtoupper((string)$get($row,'origin','—'));
        @endphp

        <tr class="{{ $stateClass }}">
          <td>
            <div class="time-wrap">
              <div class="time-stack">
                @if($showPrev)
                  <div class="time-prev">{{ $fmt($scheduled) }}</div>
                @else
                  <div class="time-prev" style="visibility:hidden">00:00</div>
                @endif
                <div class="time-main">{{ $mainTime }}</div>
              </div>
              <div class="logo-wrap" aria-hidden="true">
                @if($logoOk)
                  <img src="{{ $logo }}" alt="Logo {{ $get($row,'airline','') }}">
                @else
                  <span style="color:#000;font-weight:900">—</span>
                @endif
              </div>
            </div>
          </td>

          <td>
            <div class="flight">
              <div class="flight-code">{{ $code }}</div>
              <div class="origin-viewport">
                <span class="origin-marquee" data-text="{{ $originText }}">{{ $originText }}</span>
              </div>
            </div>
          </td>
          <td class="phase">{{ $phaseLabel ?: '—' }}</td>
          <td class="state">{{ $label }}</td>
        </tr>
      @empty
      @endforelse
      </tbody>
      <tfoot>
        <tr><td colspan="4"><div id="fill"></div></td></tr>
      </tfoot>
    </table>
  </div>

  <!-- Script principal: reloj, paginación y marquee -->
  <script>
  (function () {
    // Reloj (Atlantic/Canary)
    var clock = document.getElementById('clock');
    function hhmm(){
      return new Intl.DateTimeFormat('es-ES', {hour:'2-digit', minute:'2-digit', hour12:false, timeZone:'Atlantic/Canary'}).format(new Date());
    }
    if (clock){ function tick(){ clock.textContent = hhmm(); } tick(); setInterval(tick,1000); }

    // Parámetros URL
    var q = new URLSearchParams(location.search);

    // Anchos columnas (?w1=&w3=)  – siguen funcionando
    var w1 = q.get('w1'), w3 = q.get('w3');
    if (w1) document.documentElement.style.setProperty('--col1', w1+'px');
    if (w3) document.documentElement.style.setProperty('--col3', w3+'px');

    // Paginación por filas
    window.__board = window.__board || {};
    var tbody = document.getElementById('tbody');
    var rows = window.__board.rows = tbody ? Array.prototype.slice.call(tbody.querySelectorAll('tr')) : [];
    var fillBox = document.getElementById('fill');
    var ROWS_PER_PAGE = window.__board.ROWS_PER_PAGE = Math.max(1, parseInt(q.get('rows') || '6', 10));
    var FIRST_DELAY = window.__board.FIRST_DELAY = parseInt(q.get('firstDelay') || '30000', 10);
    var PAGE_DELAY  = window.__board.PAGE_DELAY  = parseInt(q.get('pageDelay')  || '15000', 10);
    var pageIndex = window.__board.pageIndex = 0, timerId = null;

    function renderFill(missing){
      if (!fillBox) return;
      if (missing < 0) missing = 0;
      var html=''; for (var i=0;i<missing;i++) html += '<div class="band"></div>';
      fillBox.innerHTML = html;
    }

    function refreshMarquees(){
      if (typeof window.recalcMarquees === 'function') {
        setTimeout(window.recalcMarquees, 0);
        setTimeout(window.recalcMarquees, 180);
      }
    }

    function showPage(start){
      var end = Math.min(start + ROWS_PER_PAGE, rows.length);
      rows.forEach(function(tr,i){ tr.style.display = (i>=start && i<end) ? 'table-row' : 'none'; });
      var visible = end - start;
      renderFill(ROWS_PER_PAGE - visible);
      refreshMarquees();
    }
    function scheduleNext(delay){
      clearTimeout(timerId);
      timerId = setTimeout(function(){
        pageIndex += ROWS_PER_PAGE;
        if (pageIndex >= rows.length){ pageIndex = 0; showPage(pageIndex); scheduleNext(FIRST_DELAY); }
        else { showPage(pageIndex); scheduleNext(PAGE_DELAY); }
      }, delay);
      window.__board.pageIndex = pageIndex;
      window.__board.timerId = timerId;
    }
    function startPager(){
      rows = window.__board.rows = Array.prototype.slice.call(tbody.querySelectorAll('tr'));
      pageIndex = window.__board.pageIndex = 0;
      showPage(pageIndex);
      scheduleNext(FIRST_DELAY);
    }

    // Rotación tardía (opcional)
    var r = q.get('rotate');
    if (r === '90')  document.body.classList.add('rotate-90');
    if (r === '270') document.body.classList.add('rotate-270');

    window.addEventListener('load', function(){
      startPager();
      refreshMarquees();
    });

    // Exponer reinicio para que el fetch lo llame tras actualizar DOM
    window.__board.startPager = startPager;
  })();

  // Marquee robusto (sin saltos)
  (function(){
    window.recalcMarquees = function(){
      var params = new URLSearchParams(location.search);
      var tol = parseInt(params.get('marqTol') || '4', 10);
      var gap = 48; // px de separación visual entre copias
      var list = document.querySelectorAll('.origin-viewport');
      for (var i = 0; i < list.length; i++) {
        var v = list[i];
        var span = v.querySelector('.origin-marquee');
        if (!span) continue;
        if (!v.offsetParent || v.getClientRects().length === 0) continue;

        span.dataset = span.dataset || {};
        if (!span.dataset.text) span.dataset.text = (span.textContent || '').trim();
        var raw = span.dataset.text;

        v.classList.remove('overflow');
        span.textContent = raw;

        var vw = v.clientWidth;
        var prevDisplay = span.style.display;
        span.style.display = 'inline-block';
        var tw = span.scrollWidth; // ancho exacto del texto
        span.style.display = prevDisplay;

        var needsScroll = (tw - vw) > tol;

        if (needsScroll) {
          // Duplicamos y animamos exactamente la distancia (tw + gap)
          span.innerHTML =
            '<span class="chunk">'+raw+'</span>' +
            '<span class="chunk sep" aria-hidden="true" style="display:inline-block;width:'+gap+'px"></span>' +
            '<span class="chunk">'+raw+'</span>';

          span.style.setProperty('--w', tw + 'px');
          span.style.setProperty('--gap', gap + 'px');

          // Duración proporcional a la longitud ( ~12s a 600px )
          var dur = Math.max(8, Math.min(24, 12 * (tw + gap) / 600));
          span.style.setProperty('--dur', dur + 's');

          void span.offsetWidth; // reflow
          v.classList.add('overflow');
        } else {
          span.textContent = raw;
          v.classList.remove('overflow');
          span.style.removeProperty('--w');
          span.style.removeProperty('--gap');
          span.style.removeProperty('--dur');
        }
      }
    };

    if (document.readyState === 'complete') {
      window.recalcMarquees();
      setTimeout(window.recalcMarquees, 200);
    } else {
      window.addEventListener('load', function(){
        window.recalcMarquees();
        setTimeout(window.recalcMarquees, 200);
      });
    }
  })();

  // Recalcular tras rotación
  window.addEventListener('load', function(){
    setTimeout(function(){ if (typeof window.recalcMarquees === 'function') window.recalcMarquees(); }, 300);
    setTimeout(function(){ if (typeof window.recalcMarquees === 'function') window.recalcMarquees(); }, 1500);
  });
  </script>

  <!-- Auto-UPDATE vía API (sin recargar la página) -->
  <script>
  (function autoUpdate() {
    const airport = "{{ $airport ?? 'FUE' }}";
    const type    = "{{ $type ?? 'arrivals' }}";
    const tbody   = document.getElementById('tbody');

    function hhmmFromSql(s){
      if (!s || typeof s !== 'string' || s.length < 16) return '';
      return s.substr(11,5);
    }

    function computeState(scheduled_at, estimated_at, actual_at){
      const s = scheduled_at, e = actual_at || estimated_at || null;
      if (!s || !e) return { label: 'EN HORA', cls: 'state-on' };
      function toMinutes(x){ return parseInt(x.substr(11,2),10)*60 + parseInt(x.substr(14,2),10); }
      const ds = toMinutes(s), de = toMinutes(e);
      const diff = de - ds;
      const thr = 5;
      if (diff >=  thr) return { label:'RETRASADO',  cls:'state-late'  };
      if (diff <= -thr) return { label:'ADELANTADO', cls:'state-early' };
      return { label:'EN HORA', cls:'state-on' };
    }

    function esc(s){ return (s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
    function prettyPhase(phase){ return (phase || '').replace(/_/g,' ').toUpperCase(); }

    function rowHtml(f){
      const best   = f.best_at || f.estimated_at || f.scheduled_at;
      const mainT  = hhmmFromSql(best);
      const prevT  = hhmmFromSql(f.scheduled_at);
      const state  = computeState(f.scheduled_at, f.estimated_at, f.actual_at);
      const showPrev = prevT && prevT !== mainT;

      const code   = esc((f.flight_no || '—').toUpperCase());
      const place  = esc(((f.origin || f.destination || '—') + '').toUpperCase());
      const logoOk = !!(f.airline_logo && (f.airline_logo.startsWith('http://') || f.airline_logo.startsWith('https://')));
      const logo   = logoOk
        ? `<img src="${esc(f.airline_logo)}" alt="Logo ${esc(f.airline||'')}" style="max-width:100%;max-height:100%;display:block;object-fit:contain">`
        : '<span style="color:#000;font-weight:900">—</span>';

      const phaseText = prettyPhase(f.phase) || '—';

      return `
        <tr class="${state.cls}">
          <td>
            <div class="time-wrap">
              <div class="time-stack">
                <div class="time-prev" style="${showPrev?'':'visibility:hidden'}">${showPrev ? prevT : '00:00'}</div>
                <div class="time-main">${mainT}</div>
              </div>
              <div class="logo-wrap" aria-hidden="true">${logo}</div>
            </div>
          </td>
          <td>
            <div class="flight">
              <div class="flight-code">${code}</div>
              <div class="origin-viewport">
                <span class="origin-marquee" data-text="${place}">${place}</span>
              </div>
            </div>
          </td>
          <td class="phase">${phaseText}</td>
          <td class="state">${state.label}</td>
        </tr>
      `;
    }

    async function fetchFlights() {
      try {
        const res = await fetch(`/api/${type}/${airport}`, { cache:'no-store' });
        const json = await res.json();
        if (!json || json.ok !== true || !Array.isArray(json.items)) return;

        const html = json.items.map(rowHtml).join('');
        tbody.innerHTML = html;

        if (window.__board && typeof window.__board.startPager === 'function') {
          window.__board.startPager();
        }
      } catch (err) {
        console.error('Error al actualizar vuelos:', err);
      } finally {
        setTimeout(fetchFlights, 30000);
      }
    }

    fetchFlights();
  })();
  </script>
</body>
</html>
