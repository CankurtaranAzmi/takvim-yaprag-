<?php
// Yönetim paneli veri uç noktası (yalnızca giriş yapmış yönetici).
declare(strict_types=1);

require __DIR__ . '/_ortak.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

function cik(array $v, int $kod = 200): never {
    http_response_code($kod);
    echo json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (!girisYapildi()) cik(['hata' => 'giris'], 401);

// ———— Yazma işlemleri (CSRF korumalı) ————
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!hash_equals(csrf(), (string) ($_SERVER['HTTP_X_CSRF'] ?? ''))) cik(['hata' => 'csrf'], 403);
    $g = json_decode((string) file_get_contents('php://input', false, null, 0, 4096), true) ?: [];
    $islem = $_GET['islem'] ?? '';

    if ($islem === 'gsc') {
        $tarih = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($g['tarih'] ?? '')) ? $g['tarih'] : bugunTarih();
        $dz = max(0, min(10000000, (int) ($g['dizinli'] ?? 0)));
        $dzs = max(0, min(10000000, (int) ($g['dizinsiz'] ?? 0)));
        db()->prepare('INSERT OR REPLACE INTO gsc (tarih, dizinli, dizinsiz, not_) VALUES (?,?,?,?)')
            ->execute([$tarih, $dz, $dzs, mb_substr((string) ($g['not'] ?? ''), 0, 200)]);
        cik(['ok' => true]);
    }

    if ($islem === 'sifre') {
        $eski = (string) ($g['eski'] ?? '');
        $yeni = (string) ($g['yeni'] ?? '');
        if (!sifreDogru($eski)) cik(['hata' => 'Mevcut parola yanlış.'], 400);
        if (mb_strlen($yeni) < 12) cik(['hata' => 'Yeni parola en az 12 karakter olmalı.'], 400);
        $a = ayar();
        $a['salt'] = bin2hex(random_bytes(16));
        $a['iter'] = 200000;
        $a['hash'] = hash_pbkdf2('sha256', $yeni, $a['salt'], 200000, 64, false);
        if (!ayarYaz($a)) cik(['hata' => 'Kaydedilemedi (dosya izni).'], 500);
        cik(['ok' => true, 'tekrarGiris' => true]);
    }

    cik(['hata' => 'bilinmeyen_islem'], 400);
}

// ———— Okuma ————
$pdo = db();
$donem = in_array($_GET['donem'] ?? '', ['bugun', 'dun', '7', '30'], true) ? $_GET['donem'] : 'bugun';
$bugun = bugunTarih();
[$a, $b, $oa, $ob, $etiket] = match ($donem) {
    'bugun' => [$bugun, $bugun, bugunTarih(-1), bugunTarih(-1), 'Bugün'],
    'dun' => [bugunTarih(-1), bugunTarih(-1), bugunTarih(-2), bugunTarih(-2), 'Dün'],
    '7' => [bugunTarih(-6), $bugun, bugunTarih(-13), bugunTarih(-7), 'Son 7 gün'],
    '30' => [bugunTarih(-29), $bugun, bugunTarih(-59), bugunTarih(-30), 'Son 30 gün'],
};

function tum(PDO $pdo, string $sql, array $p = []): array { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchAll(); }
function tek(PDO $pdo, string $sql, array $p = []): array { $r = tum($pdo, $sql, $p); return $r[0] ?? []; }

function ozetle(PDO $pdo, string $x, string $y): array {
    $r = tek($pdo, "SELECT COUNT(*) g, COUNT(DISTINCT zid) z, ROUND(AVG(CASE WHEN sure > 0 THEN sure END)) s,
                    ROUND(AVG(CASE WHEN kaydirma IS NOT NULL THEN kaydirma END)) k
                    FROM hits WHERE d BETWEEN ? AND ? AND bot IS NULL", [$x, $y]);
    return ['goruntuleme' => (int) ($r['g'] ?? 0), 'ziyaretci' => (int) ($r['z'] ?? 0), 'sure' => (int) ($r['s'] ?? 0), 'kaydirma' => (int) ($r['k'] ?? 0)];
}

const TEMEL = 'd BETWEEN :a AND :b AND bot IS NULL';
$P = [':a' => $a, ':b' => $b];

$ozet = ozetle($pdo, $a, $b);
$onceki = ozetle($pdo, $oa, $ob);
$ozet['ziyaretciBasinaSayfa'] = $ozet['ziyaretci'] ? round($ozet['goruntuleme'] / $ozet['ziyaretci'], 2) : 0;

// Günlük seri (son 30 gün, boş günler dahil) — grafik her dönemde 30 günü gösterir
$seriBas = bugunTarih(-29);
$ham = tum($pdo, "SELECT d, COUNT(*) g, COUNT(DISTINCT zid) z FROM hits WHERE d >= ? AND bot IS NULL GROUP BY d", [$seriBas]);
$hamHarita = [];
foreach ($ham as $r) $hamHarita[$r['d']] = $r;
$gunluk = [];
for ($i = 29; $i >= 0; $i--) {
    $d = bugunTarih(-$i);
    $gunluk[] = ['d' => $d, 'g' => (int) ($hamHarita[$d]['g'] ?? 0), 'z' => (int) ($hamHarita[$d]['z'] ?? 0)];
}

// Saatlik dağılım (seçili dönem)
$saatHam = tum($pdo, 'SELECT h, COUNT(*) g, COUNT(DISTINCT zid) z FROM hits WHERE ' . TEMEL . ' GROUP BY h', $P);
$saatlik = array_fill(0, 24, ['g' => 0, 'z' => 0]);
foreach ($saatHam as $r) $saatlik[(int) $r['h']] = ['g' => (int) $r['g'], 'z' => (int) $r['z']];

function dagilim(PDO $pdo, string $kolon, array $P, int $limit = 12): array {
    $izinli = ['cihaz', 'tarayici', 'os', 'dil', 'tz'];
    if (!in_array($kolon, $izinli, true)) return [];
    return tum($pdo, "SELECT COALESCE(NULLIF($kolon,''),'Bilinmiyor') ad, COUNT(DISTINCT zid) n FROM hits WHERE " . TEMEL . " GROUP BY ad ORDER BY n DESC LIMIT $limit", $P);
}

$ekran = tum($pdo, "SELECT CASE WHEN ekran = 0 THEN 'Bilinmiyor' WHEN ekran <= 480 THEN 'Telefon (≤480 px)' WHEN ekran <= 820 THEN 'Büyük telefon / küçük tablet (≤820)'
                    WHEN ekran <= 1100 THEN 'Tablet / küçük laptop (≤1100)' WHEN ekran <= 1500 THEN 'Laptop (≤1500)' ELSE 'Geniş ekran (>1500)' END ad,
                    COUNT(DISTINCT zid) n FROM hits WHERE " . TEMEL . " GROUP BY ad ORDER BY n DESC", $P);

$tzler = array_map(fn($r) => ['ad' => tzUlke((string) $r['ad']) . ($r['ad'] !== 'Bilinmiyor' ? '' : ''), 'n' => (int) $r['n']], dagilim($pdo, 'tz', $P, 40));
$ulke = [];
foreach ($tzler as $t) $ulke[$t['ad']] = ($ulke[$t['ad']] ?? 0) + $t['n'];
arsort($ulke);
$konum = array_map(fn($ad, $n) => ['ad' => $ad, 'n' => $n], array_keys($ulke), array_values($ulke));

$kaynaklar = tum($pdo, "SELECT kaynak ad, tur, COUNT(DISTINCT zid) n, COUNT(*) g FROM hits WHERE " . TEMEL . " AND ilk = 1 GROUP BY kaynak, tur ORDER BY n DESC, g DESC LIMIT 14", $P);
$kaynakTur = tum($pdo, "SELECT tur ad, COUNT(DISTINCT zid) n FROM hits WHERE " . TEMEL . " AND ilk = 1 GROUP BY tur ORDER BY n DESC", $P);
$siteler = tum($pdo, "SELECT refhost ad, COUNT(*) n FROM hits WHERE " . TEMEL . " AND ilk = 1 AND tur IN ('diger','sosyal','arama') AND refhost <> '' GROUP BY refhost ORDER BY n DESC LIMIT 12", $P);
$sayfalar = tum($pdo, "SELECT yol, COUNT(*) g, COUNT(DISTINCT zid) z, ROUND(AVG(CASE WHEN sure > 0 THEN sure END)) s FROM hits WHERE " . TEMEL . " GROUP BY yol ORDER BY g DESC, z DESC LIMIT 20", $P);
$girisler = tum($pdo, "SELECT yol, COUNT(*) g, COUNT(DISTINCT zid) z FROM hits WHERE " . TEMEL . " AND ilk = 1 GROUP BY yol ORDER BY g DESC LIMIT 12", $P);

// Canlı: son 5 dakika + son hareketler (botlar etiketli)
$simdi = time();
$canli = (int) (tek($pdo, 'SELECT COUNT(DISTINCT zid) n FROM hits WHERE t >= ? AND bot IS NULL', [$simdi - 300])['n'] ?? 0);
$son = tum($pdo, 'SELECT t, yol, kaynak, cihaz, tarayici, bot, tz FROM hits ORDER BY id DESC LIMIT 14');
foreach ($son as &$s) { $s['ulke'] = tzUlke((string) $s['tz']); unset($s['tz']); }
unset($s);

$botlar = tum($pdo, 'SELECT bot ad, COUNT(*) n, MAX(t) son FROM hits WHERE d BETWEEN :a AND :b AND bot IS NOT NULL GROUP BY bot ORDER BY n DESC', $P);
$sonBotlar = tum($pdo, "SELECT bot ad, COUNT(*) n, MAX(t) son FROM hits WHERE bot IN ('Googlebot','Bingbot','Yandex','DuckDuckBot','Applebot','GPTBot','ClaudeBot','Perplexity') GROUP BY bot ORDER BY son DESC");

// ———— İçerik verisi (derleme sırasında üretilir) ————
$ic = null;
$icDosya = __DIR__ . '/_icerik.php';
if (is_file($icDosya)) $ic = include $icDosya;
$olayHaritasi = $ic['olaylar'] ?? [];
function olayBilgisi(string $yol, array $harita): ?array {
    if (!preg_match('#^/olay/([^/]+)/?$#', $yol, $m)) return null;
    $o = $harita[$m[1]] ?? null;
    return $o ? ['id' => $m[1], 'baslik' => $o[0], 'tur' => $o[1], 'yil' => $o[2], 'gun' => $o[3], 'gorsel' => $o[4] ?? null] : ['id' => $m[1], 'baslik' => $m[1], 'tur' => '', 'yil' => null, 'gun' => '', 'gorsel' => null];
}

// Yükselen: son 24 saatteki okunma, öncesindeki 24 saatle kıyaslı
$yu = tum($pdo, "SELECT yol, SUM(CASE WHEN t >= :s24 THEN 1 ELSE 0 END) a, SUM(CASE WHEN t < :s24 THEN 1 ELSE 0 END) b
                 FROM hits WHERE yol LIKE '/olay/%' AND bot IS NULL AND t >= :s48 GROUP BY yol HAVING a > 0",
          [':s24' => $simdi - 86400, ':s48' => $simdi - 172800]);
usort($yu, fn($x, $y) => [($y['a'] - $y['b']), $y['a']] <=> [($x['a'] - $x['b']), $x['a']]);
$yukselen = [];
foreach (array_slice($yu, 0, 10) as $r) {
    $bilgi = olayBilgisi($r['yol'], $olayHaritasi);
    if ($bilgi) $yukselen[] = $bilgi + ['son24' => (int) $r['a'], 'onceki24' => (int) $r['b']];
}
$enCok = [];
foreach (tum($pdo, "SELECT yol, COUNT(*) g, COUNT(DISTINCT zid) z FROM hits WHERE d >= :a7 AND bot IS NULL AND yol LIKE '/olay/%' GROUP BY yol ORDER BY g DESC LIMIT 10", [':a7' => bugunTarih(-6)]) as $r) {
    $bilgi = olayBilgisi($r['yol'], $olayHaritasi);
    if ($bilgi) $enCok[] = $bilgi + ['goruntuleme' => (int) $r['g'], 'ziyaretci' => (int) $r['z']];
}

// Sayfa başlıklarını okunur hale getir
$yolAdi = function (string $yol) use ($olayHaritasi): string {
    if ($yol === '/') return 'Ana sayfa';
    if (preg_match('#^/olay/([^/]+)/?$#', $yol, $m)) return $olayHaritasi[$m[1]][0] ?? $yol;
    return $yol;
};
foreach ($sayfalar as &$s) { $s['ad'] = $yolAdi($s['yol']); } unset($s);
foreach ($girisler as &$s) { $s['ad'] = $yolAdi($s['yol']); } unset($s);
foreach ($son as &$s) { $s['ad'] = $yolAdi($s['yol']); } unset($s);

// ———— Sistem durumu ————
$kok = dirname(__DIR__);
$haritaSayi = 0;
foreach (['sitemap-0.xml'] as $f) if (is_file("$kok/$f")) $haritaSayi = substr_count((string) file_get_contents("$kok/$f"), '<loc>');
$ilk = tek($pdo, 'SELECT MIN(t) ilk, COUNT(*) n FROM hits');
$sistem = [
    'sonYayin' => is_file("$kok/yayin-manifest.json") ? filemtime("$kok/yayin-manifest.json") : null,
    'icerikUretim' => $ic['uretim'] ?? null,
    'haritaSayfa' => $haritaSayi,
    'adsTxt' => is_file("$kok/ads.txt"),
    'robots' => is_file("$kok/robots.txt"),
    'llms' => is_file("$kok/llms.txt"),
    'php' => PHP_VERSION,
    'dbBoyut' => is_file(VERI_DIZIN . '/panel.sqlite') ? filesize(VERI_DIZIN . '/panel.sqlite') : 0,
    'toplamKayit' => (int) ($ilk['n'] ?? 0),
    'olcumBasladi' => isset($ilk['ilk']) ? (int) $ilk['ilk'] : null,
    'bosDisk' => @disk_free_space($kok) ?: null,
    'simdi' => $simdi,
];

$gsc = tum($pdo, 'SELECT tarih, dizinli, dizinsiz, not_ FROM gsc ORDER BY tarih DESC LIMIT 30');

cik([
    'donem' => $donem, 'etiket' => $etiket, 'aralik' => [$a, $b], 'csrf' => csrf(),
    'ozet' => $ozet, 'onceki' => $onceki, 'gunluk' => $gunluk, 'saatlik' => $saatlik,
    'cihaz' => dagilim($pdo, 'cihaz', $P), 'tarayici' => dagilim($pdo, 'tarayici', $P), 'os' => dagilim($pdo, 'os', $P),
    'ekran' => $ekran, 'dil' => dagilim($pdo, 'dil', $P, 8), 'konum' => array_slice($konum, 0, 10),
    'kaynaklar' => $kaynaklar, 'kaynakTur' => $kaynakTur, 'siteler' => $siteler,
    'sayfalar' => $sayfalar, 'girisler' => $girisler,
    'canli' => $canli, 'son' => $son, 'botlar' => $botlar, 'sonBotlar' => $sonBotlar,
    'yukselen' => $yukselen, 'enCok' => $enCok,
    'icerik' => $ic ? [
        'uretim' => $ic['uretim'], 'sayilar' => $ic['sayilar'], 'gunler' => $ic['gunler'], 'yakinda' => $ic['yakinda'], 'siradakiGunler' => $ic['siradakiGunler'] ?? [],
        'bekleyenler' => $ic['bekleyenler'], 'gizliGunde' => $ic['gizliGunde'], 'sonYayinlananlar' => $ic['sonYayinlananlar'],
        'botSaati' => $ic['botSaati'] ?? null, 'gunlukLimit' => $ic['gunlukLimit'] ?? 400,
    ] : null,
    'sistem' => $sistem, 'gsc' => $gsc,
]);
