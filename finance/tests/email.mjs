// Test : validation par e-mail pour la gestion des comptes (serveur SMTP factice sur le port 25)
import { createRequire } from 'node:module'; const { chromium } = createRequire(import.meta.url)(process.env.NODE_PATH.split(':')[0] + '/playwright');
import crypto from 'node:crypto'; import fs from 'node:fs';
const B = 'http://localhost:8098', LOGIN = '/acces-test';
const b32 = s => { const a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; let bits = ''; for (const c of s.replace(/[^A-Z2-7]/gi, '').toUpperCase()) bits += a.indexOf(c).toString(2).padStart(5, '0'); const o = []; for (let i = 0; i + 8 <= bits.length; i += 8) o.push(parseInt(bits.slice(i, i + 8), 2)); return Buffer.from(o); };
const totp = (sec, off = 0) => { const c = Buffer.alloc(8); c.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000) + off)); const h = crypto.createHmac('sha1', b32(sec)).update(c).digest(); const o = h[19] & 15; return String(((h.readUInt32BE(o) & 0x7fffffff) % 1e6)).padStart(6, '0'); };
let fail = 0; const ok = (c, m) => { if (!c) { fail++; } console.log(c ? '✔' : '✖', m); };
const br = await chromium.launch(); const p = await (await br.newContext()).newPage();
await p.goto(B + LOGIN); await p.fill('[name=email]', 'dir@test.ci'); await p.fill('[name=password]', 'Provisoire#2026x'); await p.click('button');
await p.fill('[name=p1]', 'MonSecret#2026Fin'); await p.fill('[name=p2]', 'MonSecret#2026Fin'); await p.click('button');
const sec = (await p.textContent('code')).replace(/\s/g, ''); await p.fill('[name=code]', totp(sec)); await p.click('button');
await p.goto(B + '/parametres'); await p.fill('form [name=name] >> nth=0', 'Awa Test'); await p.fill('form [name=email] >> nth=0', 'awa@test.ci');
await p.click('text=Créer le compte');
ok((await p.textContent('h2')).includes('Confirmer par e-mail'), 'page de code e-mail affichée');
await new Promise(r => setTimeout(r, 800)); const mail = fs.readFileSync('/tmp/lastmail.txt', 'utf8'); const dec = Buffer.from(mail.split('\n\n').slice(1).join('').replace(/\s/g, ''), 'base64').toString();
const code = dec.match(/Code de validation : (\d{6})/)?.[1]; ok(!!code, 'e-mail reçu avec un code');
await p.fill('[name=_ec]', '000000'); await p.click('text=Confirmer >> nth=-1'); ok((await p.textContent('.al')).includes('incorrect'), 'mauvais code refusé');
await p.fill('[name=_ec]', code); await p.click('text=Confirmer >> nth=-1'); ok((await p.content()).includes('awa@test.ci') && (await p.content()).includes('Mot de passe provisoire'), 'compte créé après validation');
await br.close(); process.exit(fail ? 1 : 0);
