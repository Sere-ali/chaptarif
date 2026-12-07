// Test de bout en bout : connexion + 2FA + toutes les pages, mobile et ordinateur.
import { createRequire } from 'node:module'; const { chromium } = createRequire(import.meta.url)(process.env.NODE_PATH.split(':')[0] + '/playwright');
import crypto from 'node:crypto';
const B = process.env.BASE || 'http://localhost:8098', LOGIN = '/' + (process.env.FIN_LOGIN_PATH || 'acces-test');
const b32 = s => { const a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; let bits = ''; for (const c of s.replace(/[^A-Z2-7]/gi, '').toUpperCase()) bits += a.indexOf(c).toString(2).padStart(5, '0'); const o = []; for (let i = 0; i + 8 <= bits.length; i += 8) o.push(parseInt(bits.slice(i, i + 8), 2)); return Buffer.from(o); };
const totp = (sec, off = 0) => { const c = Buffer.alloc(8); c.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000) + off)); const h = crypto.createHmac('sha1', b32(sec)).update(c).digest(); const o = h[19] & 15; return String(((h.readUInt32BE(o) & 0x7fffffff) % 1e6)).padStart(6, '0'); };
let fail = 0; const ok = (c, m) => { if (!c) { fail++; console.log('✖', m); } else console.log('✔', m); };
const br = await chromium.launch();
// 1) invisibilité
for (const p of ['/', '/reservations', '/admin', '/login', '/robots.txt', '/parametres']) { const r = await fetch(B + p, { redirect: 'manual' }); if (p === '/robots.txt') ok(r.status === 200 && (await r.text()).includes('Disallow: /'), 'robots.txt interdit tout'); else ok(r.status === 404, `${p} → 404 sans connexion`); }
const r0 = await fetch(B + LOGIN); ok(r0.headers.get('x-robots-tag')?.includes('noindex'), 'en-tête noindex');
for (const [name, vp] of [['mobile', { width: 390, height: 844 }], ['desktop', { width: 1440, height: 900 }]]) {
  const ctx = await br.newContext({ viewport: vp }); const p = await ctx.newPage(); const errs = []; p.on('pageerror', e => errs.push(e.message));
  await p.goto(B + LOGIN); await p.fill('[name=email]', 'dir@test.ci'); await p.fill('[name=password]', name === 'mobile' ? 'Mauvais123!!!' : 'MonSecret#2026Fin'); await p.click('button');
  if (name === 'mobile') { ok((await p.textContent('.al')).includes('incorrects'), 'mauvais mot de passe refusé'); await p.fill('[name=email]', 'dir@test.ci'); await p.fill('[name=password]', 'Provisoire#2026x'); await p.click('button'); }
  if (name === 'mobile' && p.url().endsWith('/mot-de-passe')) { await p.fill('[name=p1]', 'faible'); await p.fill('[name=p2]', 'faible'); await p.click('button'); ok((await p.textContent('.al')).includes('12 caractères'), 'mot de passe faible refusé'); }
  if (false) { await p.fill('[name=p1]', 'faible'); await p.fill('[name=p2]', 'faible'); await p.click('button'); ok((await p.textContent('.al')).includes('12 caractères'), 'mot de passe faible refusé'); }
  if (p.url().endsWith('/mot-de-passe')) { await p.fill('[name=p1]', 'MonSecret#2026Fin'); await p.fill('[name=p2]', 'MonSecret#2026Fin'); await p.click('button'); }
  if (!globalThis.SEC) {
    const sec = (await p.textContent('code')).replace(/\s/g, ''); await p.fill('[name=code]', '000000'); await p.click('button'); ok((await p.textContent('.al')).includes('incorrect'), 'mauvais code refusé');
    await p.fill('[name=code]', totp(sec)); await p.click('button'); globalThis.SEC = sec;
  } else { await p.fill('[name=code]', totp(globalThis.SEC, 1)); await p.click('button'); }
  await p.waitForSelector('.side', { timeout: 5000 }).catch(() => {}); ok(await p.locator('.side').count() === 1, `${name}: connecté`);
  for (const path of ['/', '/reservations', '/paiements', '/commissions', '/garantie-dommage', '/remboursements', '/reversements', '/grand-livre', '/depenses', '/facturation', '/rapports', '/parametres']) {
    const r = await p.goto(B + path); const ov = await p.evaluate(() => document.documentElement.scrollWidth > innerWidth + 2);
    ok(r.status() === 200 && !ov && !(await p.content()).includes('Fatal error') && !(await p.content()).includes('Warning:'), `${name} ${path} ${r.status()}${ov ? ' DÉBORDE' : ''}`);
    if (path === '/' || path === '/parametres') await p.screenshot({ path: `/tmp/fin_${name}${path === '/' ? '' : '_p'}.png`, fullPage: true });
  }
  ok(errs.length === 0, `${name}: aucune erreur JS ${errs.join('|')}`);
  if (name === 'desktop') { const r = await p.request.get(B + '/grand-livre?csv=1'); ok((r.headers()['content-type'] || '').includes('csv') && (await r.text()).includes('Montant'), 'export CSV'); }
  await ctx.close();
}
await br.close(); console.log(fail ? `${fail} échec(s)` : 'Tout est OK'); process.exit(fail ? 1 : 0);
