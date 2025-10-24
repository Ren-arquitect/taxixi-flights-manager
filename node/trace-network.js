import puppeteer from 'puppeteer';

(async () => {
  const browser = await puppeteer.launch({
    headless: false, // deja visible el navegador para que veas la interacción
    args: ['--no-sandbox', '--disable-setuid-sandbox']
  });

  const page = await browser.newPage();
  await page.goto('https://www.aena.es/es/infovuelos.html', { waitUntil: 'networkidle2', timeout: 60000 });

  // Aceptar cookies
  try {
    await page.evaluate(() => {
      document.querySelectorAll('button, a').forEach(b => {
        const t = (b.textContent || '').toLowerCase();
        if (t.includes('aceptar')) b.click();
      });
    });
  } catch {}

  // Empezar a registrar peticiones
  page.on('requestfinished', async (req) => {
    const url = req.url();
    const type = req.resourceType();
    if (type === 'xhr' || type === 'fetch') {
      console.log('📡', type, url);
    }
  });

  console.log('👉 Esperando 20 segundos: selecciona manualmente Fuerteventura y pulsa Buscar...');
  console.log('   (Observa las peticiones XHR que se imprimen aquí)');

  // Espera 20s mientras haces clic manualmente
  await new Promise(r => setTimeout(r, 20000));

  await browser.close();
})();
