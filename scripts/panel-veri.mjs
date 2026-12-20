// Derleme sonrası çalışır: yönetim paneli için içerik durumunu dist/yonetim/_icerik.php dosyasına yazar.
// Dosya "return json_decode(...)" biçiminde bir PHP dosyasıdır; doğrudan açılırsa hiçbir şey göstermez,
// yalnızca panelin veri.php'si içeri alır. Görünürlük kuralları src/lib/veri.mjs ile aynıdır.
import fs from 'node:fs';
import path from 'node:path';
import { istanbulBugun, tumGunler, gunAnahtar, gunAdi, gunSlug } from '../src/lib/tarih.mjs';

const VERI = path.resolve('src/data/gunler');
const HEDEF = path.resolve('dist/yonetim/_icerik.php');
const ASGARI_OLAY = 3; // bir günün sayfası için gereken görünür olay sayısı (veri.mjs ile aynı)

const gorunur = (o) => o.gorsel && o.ozet && (o.durum === 'yayinda' || o.durum === 'yazildi');
const kisalt = (s, n) => {
  const t = String(s ?? '').replace(/\s+/g, ' ').trim();
  return t.length > n ? t.slice(0, n - 1).replace(/\s+\S*$/, '') + '…' : t;
};

const dosyalar = fs.readdirSync(VERI).filter((f) => /^\d\d-\d\d\.json$/.test(f)).sort();
const bugun = istanbulBugun();
const bugunAnahtar = gunAnahtar(bugun.ay, bugun.gun);

const sayilar = {
  yilGunu: 366, gunDosyasi: dosyalar.length, yayindaGun: 0, yayindaOlay: 0, yayindaVikipedi: 0, yayindaHaber: 0,
  ozetBekleyenOlay: 0, ozetBekleyenHaber: 0, gorselsizOlay: 0, gorselsizHaber: 0, gizliGundeOlay: 0, elenen: 0, incele: 0,
};
const gunler = [];
const olaylar = {};
const bekleyenler = [];
const gizliGunde = [];
const yayindakiler = [];

for (const f of dosyalar) {
  const g = JSON.parse(fs.readFileSync(path.join(VERI, f), 'utf8'));
  const tum = [...(g.olaylar ?? []), ...(g.haberler ?? [])];
  const gor = tum.filter(gorunur);
  const yayinda = gor.length >= ASGARI_OLAY;
  const anahtar = gunAnahtar(g.ay, g.gun);
  const ad = gunAdi(g.ay, g.gun);
  const slug = gunSlug(g.ay, g.gun);

  let bekleyen = 0;
  for (const o of tum) {
    const haber = o.tur === 'haber';
    if (o.durum === 'elendi') { sayilar.elenen++; continue; }
    if (o.durum === 'incele') { sayilar.incele++; continue; }
    if (gorunur(o)) continue;
    if (haber && o.durum === 'haber') { sayilar.ozetBekleyenHaber++; bekleyen++; continue; }
    if (!haber && o.durum === 'bekliyor') {
      if (o.gorsel) { sayilar.ozetBekleyenOlay++; bekleyen++; bekleyenler.push({ g: anahtar, ad, yil: o.yil, baslik: kisalt(o.metin, 110), tur: 'olay' }); }
      else sayilar.gorselsizOlay++;
      continue;
    }
    if (haber && o.durum === 'yazildi' && !o.gorsel) sayilar.gorselsizHaber++;
  }

  if (yayinda) {
    sayilar.yayindaGun++;
    for (const o of gor) {
      sayilar.yayindaOlay++;
      if (o.tur === 'haber') sayilar.yayindaHaber++; else sayilar.yayindaVikipedi++;
      olaylar[o.id] = [o.baslik ?? kisalt(o.metin, 90), o.tur === 'haber' ? 'haber' : 'olay', o.yil, ad, o.gorsel?.kucukUrl ?? o.gorsel?.url ?? null];
      yayindakiler.push({ id: o.id, baslik: o.baslik ?? kisalt(o.metin, 90), tur: o.tur === 'haber' ? 'haber' : 'olay', yil: o.yil, ad, guncelleme: g.guncelleme ?? '' });
    }
  } else if (gor.length) {
    sayilar.gizliGundeOlay += gor.length;
    gizliGunde.push({ g: anahtar, ad, gorunen: gor.length, eksik: ASGARI_OLAY - gor.length });
  }

  gunler.push({ k: anahtar, ad, slug, gorunen: gor.length, yayinda, bekleyen, guncelleme: g.guncelleme ?? null });
}

// Botun bir sonraki işleyeceği günler: bugünden ileriye, verisi olmayan en yakın günler (wiki-cek --eksikler ile aynı sıra)
const tum = tumGunler().sort((a, b) => gunAnahtar(a.ay, a.gun).localeCompare(gunAnahtar(b.ay, b.gun)));
const sirali = [...tum.filter((g) => gunAnahtar(g.ay, g.gun) >= bugunAnahtar), ...tum.filter((g) => gunAnahtar(g.ay, g.gun) < bugunAnahtar)];
const veriVar = new Set(dosyalar.map((f) => f.replace('.json', '')));
const yakinda = sirali.filter((g) => !veriVar.has(gunAnahtar(g.ay, g.gun))).slice(0, 14)
  .map((g) => ({ k: gunAnahtar(g.ay, g.gun), ad: gunAdi(g.ay, g.gun) }));

// ozet-yaz.mjs ile aynı sıra: bugün ve sonrası önce (ileriye), sonra geçmiş günler (geriye doğru)
const anahtarlar = dosyalar.map((f) => f.replace('.json', '')).sort();
const siraAnahtar = [...anahtarlar.filter((a) => a >= bugunAnahtar), ...anahtarlar.filter((a) => a < bugunAnahtar).reverse()];
const sira = new Map(siraAnahtar.map((a, i) => [a, i]));
bekleyenler.sort((a, b) => sira.get(a.g) - sira.get(b.g) || b.yil - a.yil);
gizliGunde.sort((a, b) => sira.get(a.g) - sira.get(b.g));
yayindakiler.sort((a, b) => String(b.guncelleme).localeCompare(String(a.guncelleme)) || b.yil - a.yil);
const gunHarita = new Map(gunler.map((g) => [g.k, g]));
const siradakiGunler = siraAnahtar.map((a) => gunHarita.get(a)).filter((g) => g && g.bekleyen > 0 && !g.yayinda).slice(0, 14)
  .map((g) => ({ k: g.k, ad: g.ad, bekleyen: g.bekleyen, gorunen: g.gorunen }));

let gunlukLimit = 400;
try {
  const wf = fs.readFileSync('.github/workflows/icerik.yml', 'utf8');
  const m = wf.match(/limit \|\| '(\d+)'/);
  if (m) gunlukLimit = Number(m[1]);
} catch {}

const veri = {
  uretim: new Date().toISOString(),
  sayilar, gunler, yakinda, siradakiGunler,
  bekleyenler: bekleyenler.slice(0, 30),
  gizliGunde: gizliGunde.slice(0, 20),
  sonYayinlananlar: yayindakiler.slice(0, 12),
  olaylar,
  botSaati: { icerik: '09:00', yukleme: '00:05' },
  gunlukLimit,
};

fs.mkdirSync(path.dirname(HEDEF), { recursive: true });
fs.writeFileSync(HEDEF, `<?php\n// Otomatik üretilir (scripts/panel-veri.mjs). Elle değiştirmeyin.\nreturn json_decode(<<<'JSON'\n${JSON.stringify(veri)}\nJSON, true);\n`);
console.log(`panel-veri: ${sayilar.yayindaGun} gün, ${sayilar.yayindaOlay} yayında, ${sayilar.ozetBekleyenOlay + sayilar.ozetBekleyenHaber} özet bekliyor → ${path.relative('.', HEDEF)}`);
