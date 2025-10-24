// ESM — AENA infovuelos robust: cookies, iframe, headers -> rows
import puppeteer from 'puppeteer';

function arg(name, def = null) {
  const m = process.argv.find(a => a.startsWith(`--${name}=`));
  return m ? m.split('=').slice(1).join('=') : def;
}

const AIRPORT = (arg('airport', 'FUE') || 'FUE').toUpperCase();
const TYPE = (arg('type', 'arrivals') || 'arrivals').toLowerCase(); // arrivals|departures
const HEADLESS = (arg('headless', 'true') === 'true');

const AENA_URL = 'https://www.aena.es/es/infovuelos.html';
const sleep = (ms) => new Promise(r => setTimeout(r, ms));

async function clickContains(page, selectors, needles) {
  return page.evaluate(({ selectors, needles }) => {
    const norm = s => (s || '').toLowerCase().replace(/\s+/g, ' ').trim();
    for (const sel of selectors) {
      for (const el of Array.from(document.querySelectorAll(sel))) {
        const t = norm(el.textContent || el.value || '');
        if (needles.some(n => t.includes(norm(n)))) {
          el.click();
          return true;
        }
      }
    }
    return false;
  }, { selectors, needles });
}

async function typeInVisible(page, hintWords, text) {
  return page.evaluate(({ hintWords, text }) => {
    const norm = s => (s || '').toLowerCase();
    const inputs = Array.from(document.querySelectorAll('input, [role="combobox"], [contenteditable="true"]'));
    const pick = () => {
      for (const el of inputs) {
        const str = [el.getAttribute('placeholder'), el.getAttribute('aria-label'), el.getAttribute('name'), el.id]
          .map(x => norm(x)).join(' ');
        if (hintWords.some(w => str.includes(norm(w)))) return el;
      }
      return inputs[0] || null;
    };
    const el = pick();
    if (!el) return false;
    el.focus(); el.value = '';
    el.dispatchEvent(new Event('input', { bubbles: true }));
    for (const ch of text) {
      el.value += ch;
      el.dispatchEvent(new Event('input', { bubbles: true }));
    }
    return true;
  }, { hintWords, text });
}

(async () => {
  const browser = await puppeteer.launch({
    headless: HEADLESS,
    args: ['--no-sandbox', '--disable-setuid-sandbox', '--lang=es-ES']
  });
  const page = await browser.newPage();
  await page.setUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124 Safari/537.36');
  await page.setExtraHTTPHeaders({ 'Accept-Language': 'es-ES,es;q=0.9' });

  // Capturamos posibles respuestas JSON (diagnóstico)
  const seenJson = [];
  page.on('response', async (res) => {
    try {
      const ct = res.headers()['content-type'] || '';
      if (ct.includes('application/json')) {
        seenJson.push(res.url());
      }
    } catch {}
  });

  // Ir a /infovuelos.html
  await page.goto(AENA_URL, { waitUntil: 'networkidle2', timeout: 60000 });

  // 1) Aceptar cookies
  try {
    await clickContains(page, ['button','a','[role="button"]'], ['aceptar','aceptar todas','accept all']);
    await page.evaluate(() => {
      const ids = ['didomi-notice-agree-button','onetrust-accept-btn-handler'];
      ids.forEach(id => document.getElementById(id)?.click());
    });
    await sleep(800);
  } catch {}

  // 2) Tab Llegadas/Salidas
  try {
    if (TYPE === 'arrivals') {
      await clickContains(page, ['button','[role="tab"]','a'], ['llegadas','arrivals']);
    } else {
      await clickContains(page, ['button','[role="tab"]','a'], ['salidas','departures']);
    }
    await sleep(600);
  } catch {}

  // 3) Aeropuerto: escribir “Fuerteventura” y elegir sugerencia
  await page.waitForSelector('input, [role="combobox"]', { timeout: 15000 }).catch(() => {});
  await typeInVisible(page, TYPE === 'arrivals' ? ['llegada','destino','aeropuerto'] : ['salida','origen','aeropuerto'], 'Fuerteventura');
  await sleep(1000);
  await clickContains(page, ['li','div','button','a'], ['fuerteventura (fue)','fuerteventura fue','fuerteventura']);
  await sleep(600);

  // 4) Buscar
  await clickContains(page, ['button','a','input[type="button"]','input[type="submit"]'], ['buscar','search']);
  await Promise.race([
    page.waitForSelector('table, [data-flight-row], .itemVuelo, .fila, .flight-row, iframe', { timeout: 20000 }),
    sleep(2500),
  ]).catch(() => {});
  await sleep(500);

  // 5) Entrar a iframe si existe
  let ctx = page.mainFrame();
  const frames = page.frames();
  const flightFrame = frames.find(f => /infovuelos|vuel|flight/i.test(f.url()));
  if (flightFrame) ctx = flightFrame;

  // 6) Extraer filas (headers o tarjetas)
  let flights = [];
  try {
    const extracted = await ctx.evaluate(() => {
      const norm = s => (s || '').trim().replace(/\s+/g, ' ');
      const low = s => (s || '').toLowerCase();

      function byHeaders() {
        const tables = Array.from(document.querySelectorAll('table'));
        for (const table of tables) {
          const ths = Array.from(table.querySelectorAll('thead th, thead td'));
          if (!ths.length) continue;
          const headers = ths.map(th => low(norm(th.textContent)));
          const idx = {
            flight: headers.findIndex(h => /vuelo|flight|n[úu]mero/.test(h)),
            airline: headers.findIndex(h => /compa[ñn]?[ií]a|airline|aerol/.test(h)),
            place: headers.findIndex(h => /origen|procedencia|destino|from|to/.test(h)),
            sched: headers.findIndex(h => /programad|previst|scheduled|hora/.test(h)),
            estim: headers.findIndex(h => /estimad|estimated/.test(h)),
            status: headers.findIndex(h => /estado|status/.test(h)),
            gatebelt: headers.findIndex(h => /puerta|gate|cinta|belt/.test(h)),
          };
          // necesitamos mínimo vuelo+origen/destino+hora
          const needed = [idx.flight, idx.place, idx.sched].every(i => i >= 0);
          if (!needed) continue;

          const rows = Array.from(table.querySelectorAll('tbody tr'));
          const out = [];
          for (const r of rows) {
            const tds = Array.from(r.querySelectorAll('td'));
            const pick = i => (i >= 0 && tds[i]) ? norm(tds[i].textContent) : '';
            const item = {
              flight_no: pick(idx.flight),
              airline: pick(idx.airline),
              place: pick(idx.place),
              sched: pick(idx.sched),
              estim: pick(idx.estim),
              status: pick(idx.status),
              gatebelt: pick(idx.gatebelt),
            };
            const looksLike = /\w{2}\d{2,4}/.test(item.flight_no) || /\d{1,2}:\d{2}/.test(item.sched) || item.place.length > 0;
            if (looksLike) out.push(item);
          }
          if (out.length) return out;
        }
        return null;
      }

      function byCards() {
        const rows = [];
        document.querySelectorAll('[data-flight-row], .flight-row, .itemVuelo, .fila, .row.vuelo').forEach(x => rows.push(x));
        const out = [];
        for (const r of rows) {
          const pick = sel => {
            const el = r.querySelector(sel);
            return el ? (el.textContent || '').trim().replace(/\s+/g, ' ') : '';
          };
          const item = {
            flight_no: pick('[data-col="flight"], .flight, .codigo, .vuelo'),
            airline: pick('[data-col="airline"], .airline, .compania, .aerolinea'),
            place: pick('[data-col="origin"], [data-col="destination"], .origen, .procedencia, .destino'),
            sched: pick('[data-col="scheduled"], .scheduled, .hora, .programada'),
            estim: pick('[data-col="estimated"], .estimated, .estimada'),
            status: pick('[data-col="status"], .status, .estado'),
            gatebelt: pick('[data-col="gate"], [data-col="belt"], .gate, .puerta, .cinta'),
          };
          const looksLike = /\w{2}\d{2,4}/.test(item.flight_no) || /\d{1,2}:\d{2}/.test(item.sched) || item.place.length > 0;
          if (looksLike) out.push(item);
        }
        return out.length ? out : null;
      }

      return byHeaders() || byCards() || [];
    });

    if (Array.isArray(extracted)) {
      flights = extracted;
    } else {
      flights = [];
    }
  } catch (e) {
    flights = [];
  }

  await browser.close();

  // Limpieza final
  const clean = flights.filter(f =>
    (f.flight_no && f.flight_no.trim() !== '') ||
    (f.place && f.place.trim() !== '') ||
    (f.sched && f.sched.trim() !== '')
  );

  process.stdout.write(JSON.stringify({
    ok: true,
    airport: AIRPORT,
    type: TYPE,
    usedPlanB: true,
    count: clean.length,
    flights: clean.slice(0, 200),
    debug_json_urls: Array.from(new Set(seenJson)).slice(0, 10),
  }, null, 2));
  process.exit(0);
})().catch(err => {
  console.error(err && err.stack || String(err));
  process.stdout.write(JSON.stringify({ ok: false, error: String(err) }));
  process.exit(1);
});
