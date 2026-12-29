// Takvim Yaprağı yönetim paneli – veri.php'den gelen JSON'u kartlara, grafiklere ve tablolara çevirir.
(() => {
  'use strict';
  const SITE = 'https://takvimyapragi.com';
  const ana = document.getElementById('ana');
  let donem = 'bugun';
  let csrf = window.__CSRF;
  let sonVeri = null;

  const e = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const sayi = (n) => new Intl.NumberFormat('tr-TR').format(Math.round(Number(n) || 0));
  const sure = (s) => (!s ? '–' : s < 60 ? `${s} sn` : `${Math.floor(s / 60)} dk ${String(s % 60).padStart(2, '0')} sn`);
  const saat = (t) => new Date(t * 1000).toLocaleTimeString('tr-TR', { timeZone: 'Europe/Istanbul', hour: '2-digit', minute: '2-digit' });
  const tarihSaat = (t) => new Date(t * 1000).toLocaleString('tr-TR', { timeZone: 'Europe/Istanbul', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
  const once = (t) => {
    const d = Math.max(0, Math.floor(Date.now() / 1000) - t);
    if (d < 60) return 'az önce';
    if (d < 3600) return `${Math.floor(d / 60)} dk önce`;
    if (d < 86400) return `${Math.floor(d / 3600)} sa önce`;
    return `${Math.floor(d / 86400)} gün önce`;
  };
  const MB = (b) => (b > 1048576 ? `${(b / 1048576).toFixed(1)} MB` : `${Math.round(b / 1024)} KB`);

  function fark(simdi, onceki, ters = false) {
    if (!onceki && !simdi) return '<span class="fark">–</span>';
    if (!onceki) return '<span class="fark art">yeni</span>';
    const y = Math.round(((simdi - onceki) / onceki) * 100);
    if (y === 0) return '<span class="fark">değişmedi</span>';
    const iyi = ters ? y < 0 : y > 0;
    return `<span class="fark ${iyi ? 'art' : 'azal'}">${y > 0 ? '▲' : '▼'} %${Math.abs(y)}</span>`;
  }

  function kpi(etiket, deger, simdi, onceki, kars, ters) {
    return `<div class="kart"><div class="etiket">${e(etiket)}</div><div class="deger">${deger}</div>${fark(simdi, onceki, ters)} <span class="not">${e(kars)}</span></div>`;
  }

  function cubukListe(liste, { renk = '', ek } = {}) {
    if (!liste || !liste.length) return '<div class="bos">Henüz veri yok</div>';
    const toplam = liste.reduce((a, x) => a + Number(x.n), 0) || 1;
    const en = Math.max(...liste.map((x) => Number(x.n)));
    return `<div class="cl ${renk}">${liste.map((x) => `
      <div class="s"><span class="ad" title="${e(x.ad)}">${e(x.ad)}${ek ? ek(x) : ''}</span>
      <span class="sayi">${sayi(x.n)}<span class="yuzde">%${Math.round((x.n / toplam) * 100)}</span></span>
      <span class="cubuk"><i style="width:${Math.max(3, (x.n / en) * 100)}%"></i></span></div>`).join('')}</div>`;
  }

  function gunlukGrafik(g) {
    const W = 760, H = 210, sol = 36, alt = 24, ust = 8;
    const iw = W - sol - 6, ih = H - alt - ust;
    const en = Math.max(4, ...g.map((x) => x.g));
    const yuk = Math.ceil(en / 4) * 4;
    const bw = iw / g.length;
    let s = `<svg class="grafik" viewBox="0 0 ${W} ${H}" role="img" aria-label="Son 30 gün ziyaretçi ve sayfa görüntüleme">`;
    for (let i = 0; i <= 4; i++) {
      const y = ust + ih - (ih * i) / 4;
      s += `<line class="izg" x1="${sol}" x2="${W - 6}" y1="${y}" y2="${y}"/><text x="${sol - 6}" y="${y + 3}" text-anchor="end">${sayi((yuk * i) / 4)}</text>`;
    }
    g.forEach((x, i) => {
      const hg = (x.g / yuk) * ih, hz = (x.z / yuk) * ih;
      const X = sol + i * bw;
      const [, ay, gun] = x.d.split('-');
      s += `<rect class="cg" x="${X + 1}" y="${ust + ih - hg}" width="${Math.max(2, bw - 2)}" height="${hg}" rx="2"><title>${gun}.${ay} — ${sayi(x.g)} görüntüleme, ${sayi(x.z)} ziyaretçi</title></rect>`;
      s += `<rect class="cz" x="${X + bw * 0.22}" y="${ust + ih - hz}" width="${Math.max(2, bw * 0.56)}" height="${hz}" rx="2"><title>${gun}.${ay} — ${sayi(x.z)} ziyaretçi</title></rect>`;
      if (i % (g.length > 20 ? 5 : 2) === 0 || i === g.length - 1) s += `<text x="${X + bw / 2}" y="${H - 6}" text-anchor="middle">${gun}.${ay}</text>`;
    });
    return s + '</svg><div class="lejant"><span><i class="a"></i>Sayfa görüntüleme</span><span><i></i>Ziyaretçi</span></div>';
  }

  function saatlikGrafik(sa) {
    const W = 520, H = 190, sol = 28, alt = 22, ust = 8;
    const iw = W - sol - 4, ih = H - alt - ust;
    const en = Math.max(4, ...sa.map((x) => x.g));
    const yuk = Math.ceil(en / 4) * 4;
    const bw = iw / 24;
    let s = `<svg class="grafik" viewBox="0 0 ${W} ${H}" role="img" aria-label="Saatlik dağılım">`;
    for (let i = 0; i <= 4; i++) {
      const y = ust + ih - (ih * i) / 4;
      s += `<line class="izg" x1="${sol}" x2="${W - 4}" y1="${y}" y2="${y}"/><text x="${sol - 5}" y="${y + 3}" text-anchor="end">${sayi((yuk * i) / 4)}</text>`;
    }
    sa.forEach((x, i) => {
      const hg = (x.g / yuk) * ih;
      const X = sol + i * bw;
      s += `<rect class="cz" x="${X + 1.5}" y="${ust + ih - hg}" width="${bw - 3}" height="${hg}" rx="2"><title>${String(i).padStart(2, '0')}:00 — ${sayi(x.g)} görüntüleme, ${sayi(x.z)} ziyaretçi</title></rect>`;
      if (i % 3 === 0) s += `<text x="${X + bw / 2}" y="${H - 6}" text-anchor="middle">${String(i).padStart(2, '0')}</text>`;
    });
    return s + '</svg>';
  }

  const TUR_AD = { arama: 'Arama motoru', sosyal: 'Sosyal medya', diger: 'Başka site', dogrudan: 'Doğrudan', ic: 'Site içi' };
  const rozet = (x) => (x.tur ? `<span class="etiket-rozet ${e(x.tur)}">${e(TUR_AD[x.tur] || x.tur)}</span>` : '');

  function sayfaTablo(liste, baslikCol = 'Sayfa') {
    if (!liste.length) return '<div class="bos">Henüz veri yok</div>';
    return `<div class="kaydir"><table class="tablo"><thead><tr><th>${baslikCol}</th><th class="sg">Görüntüleme</th><th class="sg">Kişi</th></tr></thead><tbody>${liste.map((x) => `
      <tr><td><a class="baslik" href="${SITE}${e(x.yol)}" target="_blank" rel="noopener" title="${e(x.ad)}">${e(x.ad)}</a>${x.ad !== x.yol ? `<span class="yol">${e(x.yol)}</span>` : ''}</td>
      <td class="sg">${sayi(x.g)}</td><td class="sg">${sayi(x.z)}</td></tr>`).join('')}</tbody></table></div>`;
  }

  function haberListe(liste, mod) {
    if (!liste.length) return '<div class="bos">Henüz yeterli okunma yok. Ziyaretçi geldikçe burada görünecek.</div>';
    return `<div class="haberler">${liste.map((h) => `
      <a class="haber" href="${SITE}/olay/${e(h.id)}/" target="_blank" rel="noopener">
        ${h.gorsel ? `<img src="${e(h.gorsel)}" alt="" loading="lazy" referrerpolicy="no-referrer">` : '<span class="kutu"></span>'}
        <div><div class="b">${e(h.baslik)}</div><div class="m">${e(h.gun)}${h.yil ? ' · ' + e(h.yil) : ''} · ${h.tur === 'haber' ? 'Haber' : 'Olay'}</div></div>
        <div class="r">${mod === 'yuk' ? sayi(h.son24) : sayi(h.goruntuleme)}<small>${mod === 'yuk' ? (h.son24 - h.onceki24 >= 0 ? '+' : '') + sayi(h.son24 - h.onceki24) + ' / 24 sa' : sayi(h.ziyaretci) + ' kişi'}</small></div>
      </a>`).join('')}</div>`;
  }

  function yilTakvimi(gunler) {
    const AYLAR = ['Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];
    const SAYI = [31, 29, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    const harita = new Map(gunler.map((g) => [g.k, g]));
    const b = new Date(new Date().toLocaleString('en-US', { timeZone: 'Europe/Istanbul' }));
    const bugunK = `${String(b.getMonth() + 1).padStart(2, '0')}-${String(b.getDate()).padStart(2, '0')}`;
    let s = '<div class="yil-takvim">';
    for (let m = 0; m < 12; m++) {
      s += `<span class="ay">${AYLAR[m]}</span>`;
      for (let d = 1; d <= 31; d++) {
        if (d > SAYI[m]) { s += '<span class="h yok"></span>'; continue; }
        const k = `${String(m + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
        const g = harita.get(k);
        let c = '', t = `${d} ${AYLAR[m]} — veri yok (sırada)`;
        if (g) {
          if (g.yayinda) { c = 'y'; t = `${g.ad} — yayında, ${g.gorunen} olay görünür`; }
          else if (g.gorunen > 0) { c = 's'; t = `${g.ad} — veri var, ${g.gorunen} olay görünür; yayın için en az 3 gerekir`; }
          else { c = 'v'; t = `${g.ad} — veri var, ${g.bekleyen} kayıt özet bekliyor`; }
        }
        s += `<span class="h ${c}${k === bugunK ? ' bugun' : ''}" title="${e(t)}"></span>`;
      }
    }
    return s + `</div><div class="yil-aciklama"><span><i class="y"></i>Yayında</span><span><i class="s"></i>Kısmen hazır (1–2 olay)</span><span><i class="v"></i>Veri var, özet bekliyor</span><span><i></i>Veri yok</span></div>`;
  }

  function icerikBolumu(ic) {
    if (!ic) return '<div class="kart"><div class="bos">İçerik verisi henüz üretilmedi. Bir sonraki yayında burada görünecek.</div></div>';
    const s = ic.sayilar;
    const sayac = (renk, etiket, deger, alt) => `<div class="kart sayac ${renk}"><span class="e">${etiket}</span><span class="d">${sayi(deger)}</span><span class="a">${alt}</span></div>`;
    const kapsam = Math.round((s.yayindaGun / s.yilGunu) * 100);
    const veriOran = Math.round(((s.gunDosyasi - s.yayindaGun) / s.yilGunu) * 100);
    const bekTop = s.ozetBekleyenOlay + s.ozetBekleyenHaber;
    return `
    <div class="izgara g4">
      ${sayac('yesil', 'Yayındaki günler', s.yayindaGun, `${s.yilGunu} günün %${kapsam}'i`)}
      ${sayac('yesil', 'Yayındaki olay + haber', s.yayindaOlay, `${sayi(s.yayindaVikipedi)} olay · ${sayi(s.yayindaHaber)} haber`)}
      ${sayac('mavi', 'Yayına girecek (özet sırada)', bekTop, `${sayi(s.ozetBekleyenOlay)} görselli olay · ${sayi(s.ozetBekleyenHaber)} ham haber`)}
      ${sayac('sari', 'Gün tamamlanmayı bekleyen', s.gizliGundeOlay, `${ic.gizliGunde.length}+ günde 3 olaya ulaşmadı`)}
    </div>
    <div class="izgara g21">
      <div class="kart"><h3>Yıl kapsamı <small>${s.gunDosyasi}/${s.yilGunu} günün verisi çekildi</small></h3>
        <div class="ilerleme" title="Yeşil: yayında · Sarı: veri var"><i class="y" style="width:${kapsam}%"></i><i class="s" style="width:${veriOran}%"></i></div>
        ${yilTakvimi(ic.gunler)}
        <p class="not">366 günün verisi çekildi; yayına girişi sınırlayan şey yapay zekâ özet kotası. Bot her sabah 09:00'da (İstanbul) bugünden başlayarak özet yazar ve sonucu kendisi yayına alır. Her sabah ve gece 00:05'te site güncellenir.</p>
      </div>
      <div class="kart"><h3>Sıradaki günler <small>özet botunun işleyeceği sıra</small></h3>
        ${(ic.siradakiGunler && ic.siradakiGunler.length) ? `<div class="cipler">${ic.siradakiGunler.map((g, i) => `<span class="cip">${i < 3 ? '<b>▸</b> ' : ''}${e(g.ad)} <b>${g.gorunen}/3</b></span>`).join('')}</div>` : (ic.yakinda.length ? `<div class="cipler">${ic.yakinda.map((g) => `<span class="cip">${e(g.ad)}</span>`).join('')}</div>` : '<div class="bos">Sırada bekleyen gün yok</div>')}
        <p class="not">Sıra bugünden ileriye gider, yıl sonunda Ocak ayına sarar. Rakam, o günün yayına yetecek olay sayısıdır (3 olduğunda gün sayfası açılır). Bot günde ${sayi(ic.gunlukLimit || 400)} özet yazıyor (son çalışmalarda sınıra ulaştı); tüm sıra tahminen <b>${Math.ceil(bekTop / (ic.gunlukLimit || 400))} günde</b> biter.</p>
        ${ic.gizliGunde.length ? `<h3 style="margin-top:16px">Yayına yaklaşanlar <small>1–2 olayı hazır</small></h3><div class="cipler">${ic.gizliGunde.slice(0, 10).map((g) => `<span class="cip">${e(g.ad)} <b>${g.gorunen}/3</b></span>`).join('')}</div>` : ''}
      </div>
    </div>
    <div class="izgara g2">
      <div class="kart"><h3>Yayına girecek olaylar <small>özet sırası · bugüne en yakın günler</small></h3>
        ${ic.bekleyenler.length ? `<div class="kaydir"><table class="tablo"><thead><tr><th>Olay</th><th class="sg">Gün · yıl</th></tr></thead><tbody>${ic.bekleyenler.slice(0, 14).map((b) => `<tr><td>${e(b.baslik)}</td><td class="sg">${e(b.ad)} · ${e(b.yil)}</td></tr>`).join('')}</tbody></table></div>` : '<div class="bos">Sırada bekleyen yok</div>'}
        <p class="not">Toplam ${sayi(bekTop)} kayıt sırada. Görseli bulunamayan ${sayi(s.gorselsizOlay)} olay ve elenen ${sayi(s.elenen)} kayıt yayınlanmaz.</p>
      </div>
      <div class="kart"><h3>Son yayına giren içerikler</h3>
        ${ic.sonYayinlananlar.length ? `<div class="kaydir"><table class="tablo"><tbody>${ic.sonYayinlananlar.map((x) => `<tr><td><a class="baslik" href="${SITE}/olay/${e(x.id)}/" target="_blank" rel="noopener">${e(x.baslik)}</a><span class="yol">${e(x.ad)} · ${e(x.yil)}</span></td><td class="sg"><span class="rozet ${x.tur === 'haber' ? 'sari' : 'mavi'}">${x.tur === 'haber' ? 'Haber' : 'Olay'}</span></td></tr>`).join('')}</tbody></table></div>` : '<div class="bos">–</div>'}
        <p class="not">İçerik verisi son üretim: ${e(tarihSaat(Date.parse(ic.uretim) / 1000))}</p>
      </div>
    </div>`;
  }

  function googleBolumu(v) {
    const botlar = v.sonBotlar || [];
    const gsc = v.gsc || [];
    const bugun = new Date().toLocaleDateString('en-CA', { timeZone: 'Europe/Istanbul' });
    const son = gsc[0];
    const oncekiG = gsc[1];
    const trend = [...gsc].reverse();
    let spark = '';
    if (trend.length > 1) {
      const W = 300, H = 56, en = Math.max(...trend.map((x) => x.dizinli), 1);
      const pts = trend.map((x, i) => `${(i / (trend.length - 1)) * (W - 8) + 4},${H - 6 - (x.dizinli / en) * (H - 14)}`).join(' ');
      spark = `<svg class="grafik" viewBox="0 0 ${W} ${H}"><polyline points="${pts}" fill="none" stroke="var(--yesil)" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/></svg>`;
    }
    return `
    <div class="izgara g2">
      <div class="kart"><h3>Google dizin takibi <small>Search Console'dan elle girilir</small></h3>
        ${son ? `<div class="izgara g3" style="gap:10px">
          <div class="sayac yesil"><span class="e">Dizinli sayfa</span><span class="d">${sayi(son.dizinli)}</span><span class="a">${e(son.tarih)} ${oncekiG ? fark(son.dizinli, oncekiG.dizinli).replace('class="fark', 'class="fark') : ''}</span></div>
          <div class="sayac sari"><span class="e">Dizinlenmeyen</span><span class="d">${sayi(son.dizinsiz)}</span><span class="a">sitemap: ${sayi(v.sistem.haritaSayfa)} adres</span></div>
          <div class="sayac"><span class="e">Dizin oranı</span><span class="d">%${v.sistem.haritaSayfa ? Math.min(100, Math.round((son.dizinli / v.sistem.haritaSayfa) * 100)) : 0}</span><span class="a">sitemap'e göre</span></div>
        </div>${spark}` : '<div class="bos">Henüz kayıt yok. Search Console › Sayfalar ekranındaki "dizine eklenen" ve "eklenmeyen" sayılarını girin; zamanla grafik oluşur.</div>'}
        <form class="satir-form" id="gsc-form">
          <label>Tarih<input type="date" id="g-tarih" value="${bugun}"></label>
          <label>Dizinli<input type="number" id="g-dz" min="0" required></label>
          <label>Dizinlenmeyen<input type="number" id="g-dzs" min="0" required></label>
          <button type="submit">Kaydet</button>
        </form><div class="ayar-mesaj" id="g-mesaj"></div>
        <p class="not">Google'ın dizin sayısını doğrudan çekmek için Search Console API erişimi (hizmet hesabı) gerekir; o bağlanana kadar bu sayıyı haftada bir girmeniz yeterli.</p>
      </div>
      <div class="kart"><h3>Arama motoru botları <small>sitemize en son ne zaman geldiler</small></h3>
        ${botlar.length ? `<div class="kaydir"><table class="tablo"><thead><tr><th>Bot</th><th class="sg">İstek</th><th class="sg">Son ziyaret</th></tr></thead><tbody>${botlar.map((b) => `<tr><td>${e(b.ad)}</td><td class="sg">${sayi(b.n)}</td><td class="sg" title="${e(tarihSaat(b.son))}">${e(once(b.son))}</td></tr>`).join('')}</tbody></table></div>` : '<div class="bos">Henüz bot kaydı yok</div>'}
        <p class="not">Bot kayıtları sayfa betiği çalıştığında düşer; JavaScript çalıştırmayan botlar görünmez. Gerçek tarama sayıları için Search Console › Tarama istatistikleri'ne bakın.</p>
      </div>
    </div>`;
  }

  function sistemKarti(v) {
    const s = v.sistem;
    const d = (a, b) => `<div class="d"><span>${a}</span><b>${b}</b></div>`;
    const tik = (x) => (x ? '<span class="ok">✓ var</span>' : '<span class="yok">✗ yok</span>');
    return `<div class="kart"><h3>Sistem durumu</h3><div class="durum-liste">
      ${d('Son site yayını', s.sonYayin ? `${e(tarihSaat(s.sonYayin))} (${e(once(s.sonYayin))})` : '–')}
      ${d('Sitemap adresi', sayi(s.haritaSayfa))}
      ${d('ads.txt', tik(s.adsTxt))}${d('robots.txt', tik(s.robots))}${d('llms.txt', tik(s.llms))}
      ${d('Ölçüm başlangıcı', s.olcumBasladi ? e(tarihSaat(s.olcumBasladi)) : 'henüz kayıt yok')}
      ${d('Kayıtlı sayfa görüntüleme', sayi(s.toplamKayit))}
      ${d('Veritabanı boyutu', MB(s.dbBoyut))}
      ${d('Boş disk', s.bosDisk ? MB(s.bosDisk) : '–')}
      ${d('Sunucu', 'PHP ' + e(s.php))}
    </div></div>`;
  }

  function akis(v) {
    if (!v.son.length) return '<div class="bos">Henüz ziyaret yok</div>';
    return `<div class="akis">${v.son.map((x) => `
      <div class="o"><span class="z">${saat(x.t)}</span>
      <div class="ic"><div class="p" title="${e(x.yol)}">${x.bot ? `<span class="rozet kirmizi">${e(x.bot)}</span> ` : ''}${e(x.ad)}</div>
      <div class="k">${e(x.cihaz)} · ${e(x.kaynak || '')}${x.ulke && x.ulke !== 'Bilinmiyor' ? ' · ' + e(x.ulke) : ''}</div></div></div>`).join('')}</div>`;
  }

  function ciz(v) {
    sonVeri = v;
    csrf = v.csrf || csrf;
    const o = v.ozet, p = v.onceki;
    const kars = { bugun: 'dünle kıyasla', dun: 'önceki günle kıyasla', 7: 'önceki 7 günle kıyasla', 30: 'önceki 30 günle kıyasla' }[v.donem];
    document.getElementById('canli-n').textContent = v.canli;
    document.getElementById('canli').classList.toggle('bos', !v.canli);

    const bosUyari = !v.sistem.toplamKayit
      ? `<div class="kart" style="border-color:var(--sari)"><b>Ölçüm yeni başladı.</b> <span class="not">Ziyaretçi geldikçe bu sayfa dolacak. Siteyi başka bir tarayıcıdan/telefondan açıp birkaç sayfa gezerek deneyebilirsiniz (kendi tarayıcınız sayılmaz).</span></div>` : '';

    ana.innerHTML = `
    ${bosUyari}
    <div class="izgara g4 kpi">
      ${kpi('Ziyaretçi', sayi(o.ziyaretci), o.ziyaretci, p.ziyaretci, kars)}
      ${kpi('Sayfa görüntüleme', sayi(o.goruntuleme), o.goruntuleme, p.goruntuleme, kars)}
      ${kpi('Ortalama okuma süresi', sure(o.sure), o.sure, p.sure, kars)}
      ${kpi('Ziyaretçi başına sayfa', o.ziyaretciBasinaSayfa ? String(o.ziyaretciBasinaSayfa).replace('.', ',') : '–', o.ziyaretciBasinaSayfa, p.goruntuleme && p.ziyaretci ? p.goruntuleme / p.ziyaretci : 0, kars)}
    </div>

    <div class="izgara g21">
      <div class="kart"><h3>${innerWidth < 700 ? 'Son 14 gün' : 'Son 30 gün'} <small>günlük ziyaretçi ve görüntüleme</small></h3>${gunlukGrafik(innerWidth < 700 ? v.gunluk.slice(-14) : v.gunluk)}</div>
      <div class="kart"><h3>Saatlere göre <small>${e(v.etiket)} · İstanbul saati</small></h3>${saatlikGrafik(v.saatlik)}</div>
    </div>

    <div class="bolum-baslik">Yükselen haberler</div>
    <div class="izgara g2">
      <div class="kart"><h3>Yükselenler <small>son 24 saat, öncesine göre</small></h3>${haberListe(v.yukselen, 'yuk')}</div>
      <div class="kart"><h3>En çok okunanlar <small>son 7 gün</small></h3>${haberListe(v.enCok, 'cok')}</div>
    </div>

    <div class="bolum-baslik">Ziyaretçiler nereden geliyor</div>
    <div class="izgara g3">
      <div class="kart"><h3>Kaynaklar <small>${e(v.etiket)}</small></h3>${cubukListe(v.kaynaklar, { ek: rozet })}<p class="not">Site dışından gelen ziyaretler. "Doğrudan" adresi yazanlar, uygulama içi bağlantılar ve referans göndermeyenlerdir.</p></div>
      <div class="kart"><h3>Kaynak türü</h3>${cubukListe(v.kaynakTur.map((x) => ({ ad: TUR_AD[x.ad] || x.ad, n: x.n })), { renk: 'mavi' })}
        <h3 style="margin-top:18px">Bağlantı veren siteler</h3>${cubukListe(v.siteler, { renk: 'mavi' })}</div>
      <div class="kart"><h3>Konum <small>saat dilimine göre, yaklaşık</small></h3>${cubukListe(v.konum, { renk: 'yesil' })}
        <h3 style="margin-top:18px">Tarayıcı dili</h3>${cubukListe(v.dil.map((x) => ({ ad: (x.ad || '').toUpperCase(), n: x.n })), { renk: 'yesil' })}</div>
    </div>

    <div class="bolum-baslik">Hangi cihaz, hangi tarayıcı</div>
    <div class="izgara g4">
      <div class="kart"><h3>Cihaz</h3>${cubukListe(v.cihaz)}</div>
      <div class="kart"><h3>Tarayıcı</h3>${cubukListe(v.tarayici, { renk: 'mavi' })}</div>
      <div class="kart"><h3>İşletim sistemi</h3>${cubukListe(v.os, { renk: 'yesil' })}</div>
      <div class="kart"><h3>Ekran genişliği</h3>${cubukListe(v.ekran)}</div>
    </div>

    <div class="bolum-baslik">Hangi sayfalara girdiler</div>
    <div class="izgara g2">
      <div class="kart"><h3>En çok görüntülenen sayfalar <small>${e(v.etiket)}</small></h3>${sayfaTablo(v.sayfalar)}</div>
      <div class="kart"><h3>Giriş sayfaları <small>ziyareti başlatan sayfalar</small></h3>${sayfaTablo(v.girisler, 'Giriş sayfası')}</div>
    </div>

    <div class="bolum-baslik">İçerik hattı: yayında, yayına girecek</div>
    ${icerikBolumu(v.icerik)}

    <div class="bolum-baslik">Google ve arama motorları</div>
    ${googleBolumu(v)}

    <div class="bolum-baslik">Canlı akış ve sistem</div>
    <div class="izgara g3">
      <div class="kart"><h3>Son hareketler <small>canlı</small></h3>${akis(v)}</div>
      <div class="kart"><h3>Bot trafiği <small>${e(v.etiket)}</small></h3>${v.botlar.length ? cubukListe(v.botlar.map((b) => ({ ad: b.ad, n: b.n })), { renk: 'mavi' }) : '<div class="bos">Bot kaydı yok</div>'}<p class="not">Botlar ziyaretçi sayılarına dahil edilmez.</p></div>
      ${sistemKarti(v)}
    </div>`;

    const form = document.getElementById('gsc-form');
    if (form) form.addEventListener('submit', gscKaydet);
  }

  async function yukle(sessiz) {
    if (!sessiz) ana.innerHTML = '<div class="yukleniyor">Veriler yükleniyor…</div>';
    try {
      const r = await fetch(`veri.php?donem=${encodeURIComponent(donem)}`, { credentials: 'same-origin', cache: 'no-store' });
      if (r.status === 401) { location.reload(); return; }
      if (!r.ok) throw new Error('HTTP ' + r.status);
      ciz(await r.json());
    } catch (err) {
      if (!sessiz || !sonVeri) ana.innerHTML = `<div class="kart"><b>Veri alınamadı.</b> <span class="not">${e(err.message)} — sayfayı yenileyin.</span></div>`;
    }
  }

  async function yaz(islem, govde) {
    const r = await fetch(`veri.php?islem=${islem}`, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF': csrf }, body: JSON.stringify(govde) });
    return { ok: r.ok, ...(await r.json().catch(() => ({}))) };
  }

  async function gscKaydet(ev) {
    ev.preventDefault();
    const m = document.getElementById('g-mesaj');
    const r = await yaz('gsc', {
      tarih: document.getElementById('g-tarih').value,
      dizinli: Number(document.getElementById('g-dz').value),
      dizinsiz: Number(document.getElementById('g-dzs').value),
    });
    if (r.ok) yukle(true); else { m.className = 'ayar-mesaj h'; m.textContent = r.hata || 'Kaydedilemedi'; }
  }

  document.getElementById('donem').addEventListener('click', (ev) => {
    const b = ev.target.closest('button[data-d]');
    if (!b) return;
    donem = b.dataset.d;
    document.querySelectorAll('#donem button').forEach((x) => x.classList.toggle('act', x === b));
    yukle(false);
  });
  document.getElementById('yenile').addEventListener('click', () => yukle(false));

  const dlg = document.getElementById('ayar');
  document.getElementById('ayar-ac').addEventListener('click', () => dlg.showModal());
  document.getElementById('p-kaydet').addEventListener('click', async () => {
    const m = document.getElementById('p-mesaj');
    const r = await yaz('sifre', { eski: document.getElementById('p-eski').value, yeni: document.getElementById('p-yeni').value });
    if (r.ok && r.ok === true && r.tekrarGiris) { m.className = 'ayar-mesaj t'; m.textContent = 'Parola değişti. Yeniden giriş yapmanız gerekiyor…'; setTimeout(() => (location.href = '?cikis=1'), 1200); }
    else { m.className = 'ayar-mesaj h'; m.textContent = r.hata || 'Değiştirilemedi'; }
  });

  yukle(false);
  setInterval(() => { if (!document.hidden) yukle(true); }, 60000);
})();
