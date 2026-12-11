import { createRequire } from 'module';
import path from 'path';
import { fileURLToPath } from 'url';
const require = createRequire('/home/abdelrahman/projects/school-system/frontend/package.json');
const { chromium } = require('playwright');
const here = path.dirname(fileURLToPath(import.meta.url));
const browser = await chromium.launch({ executablePath: process.env.HOME + '/.cache/ms-playwright/chromium-1255/chrome-linux64/chrome', args: ['--no-sandbox'] });
const page = await browser.newPage({ viewport: { width: 1920, height: 1080 } });
page.on('pageerror', (e) => console.log('PAGEERROR', e.message));
await page.goto('file://' + here + '/scene.html');
await page.evaluate(() => window.ready);
const times = [0.2,1.8,2.9,2.99,3.0,3.15,4.5,5.9,6.2,8,9.5,9.9,10.1,12.5,13.9,14.2,15.4,17,17.9,18.2,19];
for (const t of times) {
  const res = await page.evaluate((t) => {
    window.render(t);
    const out = [];
    const sc = [...document.querySelectorAll('.scene.on')];
    const vis = (e) => parseFloat(getComputedStyle(e).opacity) > 0.3;
    for (const s of sc) {
      const so = parseFloat(s.style.opacity || 1);
      if (so < 0.99) out.push(`${s.id} scene opacity ${so.toFixed(2)} (transition)`);
      const els = [...s.querySelectorAll('h1,h2,p,strong,small,td,th,label,.btn,.snack,.hookline,.big,.stat,.tile,.upload,.hero,.field div,.paper')].filter(vis);
      for (const e of els) {
        const r = e.getBoundingClientRect();
        if (e.classList.contains('paper')) continue;
        if (r.left < -1 || r.top < -1 || r.right > 1921 || r.bottom > 1081) out.push(`OFFSCREEN ${s.id} <${e.tagName}.${e.className}> ${e.textContent.trim().slice(0,30)} [${Math.round(r.left)},${Math.round(r.top)},${Math.round(r.right)},${Math.round(r.bottom)}]`);
        if (e.scrollWidth > e.clientWidth + 2 && getComputedStyle(e).display !== 'inline') out.push(`CLIPPED ${s.id} ${e.textContent.trim().slice(0,30)}`);
      }
      const sn = els.filter((e) => e.classList.contains('snack'));
      for (let i = 0; i < sn.length; i++) for (let j = i + 1; j < sn.length; j++) {
        const a = sn[i].getBoundingClientRect(), b = sn[j].getBoundingClientRect();
        if (a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom) out.push(`SNACK OVERLAP ${s.id}: ${sn[i].textContent.trim()} / ${sn[j].textContent.trim()}`);
      }
      const sk = els.find((e) => e.classList.contains('snack'));
      if (sk) {
        const a = sk.getBoundingClientRect();
        for (const e of els) { if (e === sk || e.classList.contains('snack')) continue; const b = e.getBoundingClientRect(); if (a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom && ['TD','TH','H1','H2','P','STRONG','LABEL'].includes(e.tagName)) out.push(`SNACK COVERS ${s.id} ${e.tagName} "${e.textContent.trim().slice(0,20)}"`); }
      }
    }
    return out;
  }, t);
  console.log(`t=${t}:`, res.length ? '\n  ' + res.join('\n  ') : 'ok');
}
await browser.close();
