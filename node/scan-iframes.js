// Detecta iframes en la página de infovuelos
import puppeteer from 'puppeteer';

(async () => {
  const browser = await puppeteer.launch({
    headless: true,
    args: ['--no-sandbox', '--disable-setuid-sandbox']
  });

  const page = await browser.newPage();
  await page.goto('https://www.aena.es/es/infovuelos.html', { waitUntil: 'networkidle2', timeout: 60000 });

  // Aceptar cookies si aparecen
  try {
    await page.evaluate(() => {
      document.querySelectorAll('button, a').forEach(b => {
        const t = (b.textContent || '').toLowerCase();
        if (t.includes('aceptar')) b.click();
      });
    });
  } catch {}

  await new Promise(r => setTimeout(r, 2000));

  const iframes = await page.evaluate(() => {
    return Array.from(document.querySelectorAll('iframe')).map(f => ({
      src: f.src,
      id: f.id,
      name: f.name,
    }));
  });

  console.log('🔍 Iframes detectados:', iframes);
  await browser.close();
})();
