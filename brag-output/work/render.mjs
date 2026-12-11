// usage: node render.mjs stills 0.5,2,3.1   |   node render.mjs full
import { createRequire } from 'module';
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';
const require = createRequire('/home/abdelrahman/projects/school-system/frontend/package.json');
const { chromium } = require('playwright');
const here = path.dirname(fileURLToPath(import.meta.url));
const mode = process.argv[2] || 'stills';
const FPS = 30, DUR = 20;
const browser = await chromium.launch({ executablePath: process.env.HOME + '/.cache/ms-playwright/chromium-1255/chrome-linux64/chrome', args: ['--no-sandbox'] });
const page = await browser.newPage({ viewport: { width: 1920, height: 1080 }, deviceScaleFactor: 1 });
page.on('pageerror', (e) => console.log('PAGEERROR', e.message));
await page.goto('file://' + here + '/scene.html');
await page.evaluate(() => window.ready);
if (mode === 'stills') {
  fs.mkdirSync(here + '/stills', { recursive: true });
  for (const t of (process.argv[3] || '0.5').split(',').map(Number)) {
    await page.evaluate((x) => window.render(x), t);
    await page.screenshot({ path: `${here}/stills/t${t.toFixed(2)}.png` });
    console.log('still', t);
  }
} else {
  fs.mkdirSync(here + '/frames', { recursive: true });
  for (let f = 0; f < FPS * DUR; f++) {
    await page.evaluate((x) => window.render(x), f / FPS);
    await page.screenshot({ path: `${here}/frames/f${String(f).padStart(4, '0')}.png` });
  }
  console.log('frames', FPS * DUR);
}
await browser.close();
