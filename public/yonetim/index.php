<?php
declare(strict_types=1);

require __DIR__ . '/_ortak.php';

header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

if (isset($_GET['cikis'])) { oturumKapat(); header('Location: /yonetim/'); exit; }

$hata = '';
if (!girisYapildi() && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $db = db();
    $ipd = ipDigest();
    $st = $db->prepare('SELECT COUNT(*) FROM giris WHERE ipd = ? AND t > ?');
    $st->execute([$ipd, time() - 900]);
    if ((int) $st->fetchColumn() >= 5) {
        $hata = 'Çok fazla deneme. 15 dakika sonra tekrar deneyin.';
    } elseif (sifreDogru((string) ($_POST['sifre'] ?? ''))) {
        oturumAc();
        header('Location: /yonetim/');
        exit;
    } else {
        $db->prepare('INSERT INTO giris (ipd, t) VALUES (?, ?)')->execute([$ipd, time()]);
        usleep(600000);
        $hata = 'Parola yanlış.';
    }
}

$giris = girisYapildi();
$v = fn(string $f) => (string) @filemtime(__DIR__ . '/' . $f);
?><!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive">
<meta name="theme-color" content="#0f1115">
<title>Yönetim · Takvim Yaprağı</title>
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="panel.css?v=<?= $v('panel.css') ?>">
</head>
<body class="<?= $giris ? 'panel' : 'giris' ?>">
<?php if (!$giris): ?>
  <main class="giris-kutu">
    <div class="marka"><span class="nokta"></span> Takvim<b>Yaprağı</b></div>
    <h1>Yönetim paneli</h1>
    <p class="alt">Devam etmek için parolanızı girin.</p>
    <form method="post" autocomplete="on">
      <label for="sifre">Parola</label>
      <input id="sifre" name="sifre" type="password" autocomplete="current-password" required autofocus>
      <?php if ($hata): ?><div class="hata" role="alert"><?= htmlspecialchars($hata) ?></div><?php endif; ?>
      <button type="submit">Giriş yap</button>
    </form>
  </main>
<?php else: ?>
  <header class="ust">
    <div class="ust-sol">
      <div class="marka"><span class="nokta"></span> Takvim<b>Yaprağı</b> <em>yönetim</em></div>
      <span class="canli" id="canli" title="Son 5 dakikada sitede olan ziyaretçiler"><i></i><span id="canli-n">–</span><span class="canli-yazi">&nbsp;şu an sitede</span></span>
    </div>
    <nav class="donem" id="donem" aria-label="Dönem">
      <button data-d="bugun" class="act">Bugün</button>
      <button data-d="dun">Dün</button>
      <button data-d="7">7 gün</button>
      <button data-d="30">30 gün</button>
    </nav>
    <div class="ust-sag">
      <button class="ikon" id="yenile" title="Yenile" aria-label="Yenile">↻</button>
      <a class="ikon" href="/" target="_blank" rel="noopener" title="Siteyi aç" aria-label="Siteyi aç">↗</a>
      <button class="ikon" id="ayar-ac" title="Ayarlar" aria-label="Ayarlar">⚙</button>
      <a class="ikon" href="?cikis=1" title="Çıkış" aria-label="Çıkış">⏻</a>
    </div>
  </header>

  <main class="ana" id="ana" aria-live="polite">
    <div class="yukleniyor">Veriler yükleniyor…</div>
  </main>

  <dialog id="ayar">
    <form method="dialog" class="ayar-ic">
      <h2>Ayarlar</h2>
      <h3>Parolayı değiştir</h3>
      <label>Mevcut parola<input type="password" id="p-eski" autocomplete="current-password"></label>
      <label>Yeni parola (en az 12 karakter)<input type="password" id="p-yeni" autocomplete="new-password"></label>
      <div class="ayar-mesaj" id="p-mesaj"></div>
      <div class="ayar-dugme">
        <button value="iptal" class="ikincil">Kapat</button>
        <button type="button" id="p-kaydet">Parolayı değiştir</button>
      </div>
      <h3>Kendi ziyaretlerim</h3>
      <p class="not">Bu tarayıcıdan yaptığınız ziyaretler istatistiğe sayılmaz (panele girdiğiniz anda otomatik ayarlanır). Telefon ve diğer cihazlarda da bir kez panele girmeniz yeterli.</p>
    </form>
  </dialog>

  <script>window.__CSRF = <?= json_encode(csrf()) ?>; try { localStorage.setItem('tk_yok', '1'); } catch (e) {}</script>
  <script src="panel.js?v=<?= $v('panel.js') ?>" defer></script>
<?php endif; ?>
</body>
</html>
