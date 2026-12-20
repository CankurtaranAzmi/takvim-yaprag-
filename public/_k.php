<?php
// Takvim Yaprağı – çerezsiz, anonim ziyaret sayacı (sayfadaki küçük betik buraya sendBeacon ile yazar).
// Ham IP saklanmaz; ziyaretçi kimliği her gün değişen tek yönlü bir özettir.
declare(strict_types=1);

require __DIR__ . '/yonetim/_ortak.php';

http_response_code(204);
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') exit;

// Yalnızca kendi sitemizden gelen istekler
$kaynakBaslik = $_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? '');
if (strtolower((string) parse_url($kaynakBaslik, PHP_URL_HOST)) !== SITE_HOST) exit;

$j = json_decode((string) file_get_contents('php://input', false, null, 0, 2048), true);
if (!is_array($j)) exit;

$pv = (string) ($j['i'] ?? '');
if (!preg_match('/^[a-z0-9]{8,16}$/', $pv)) exit;

try {
    $db = db();

    // Sayfadan çıkarken gelen etkileşim bilgisi (süre + kaydırma)
    if (!empty($j['e'])) {
        $sure = max(0, min(1800, (int) ($j['s'] ?? 0)));
        $kay = max(0, min(100, (int) ($j['k'] ?? 0)));
        $db->prepare('UPDATE hits SET sure = MAX(COALESCE(sure,0), ?), kaydirma = MAX(COALESCE(kaydirma,0), ?) WHERE pv = ?')->execute([$sure, $kay, $pv]);
        exit;
    }

    $yol = (string) ($j['p'] ?? '');
    if ($yol === '' || $yol[0] !== '/' || strlen($yol) > 200 || !preg_match('#^/[A-Za-z0-9\-._~%/]*$#', $yol)) exit;
    if (str_starts_with($yol, '/yonetim')) exit;

    $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 400);
    [$bot, $cihaz, $tar, $os] = uaCozumle($ua);

    $ipd = ipDigest();
    $simdi = time();
    // Basit kötüye kullanım sınırı: aynı kaynaktan dakikada en fazla 40 kayıt
    $st = $db->prepare('SELECT COUNT(*) FROM hits WHERE ipd = ? AND t > ?');
    $st->execute([$ipd, $simdi - 60]);
    if ((int) $st->fetchColumn() >= 40) exit;

    $d = new DateTimeImmutable('@' . $simdi);
    $d = $d->setTimezone(tz());
    $gun = $d->format('Y-m-d');

    [$kaynak, $tur, $refhost] = kaynakCozumle(substr((string) ($j['r'] ?? ''), 0, 300));
    $ekran = max(0, min(10000, (int) ($j['w'] ?? 0)));
    $dil = strtolower(substr(preg_replace('/[^A-Za-z\-]/', '', (string) ($j['l'] ?? '')), 0, 5));
    $zona = substr(preg_replace('#[^A-Za-z0-9_/+\-]#', '', (string) ($j['z'] ?? '')), 0, 40);

    $db->prepare('INSERT OR IGNORE INTO hits (t,d,h,pv,yol,kaynak,tur,refhost,ilk,cihaz,tarayici,os,ekran,dil,tz,zid,ipd,bot)
                  VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
       ->execute([$simdi, $gun, (int) $d->format('G'), $pv, $yol, $kaynak, $tur, $refhost, $tur === 'ic' ? 0 : 1,
                  $cihaz, $tar, $os, $ekran, $dil, $zona, ziyaretciKimligi($ua, $gun), $ipd, $bot]);

    // Ara sıra eski kayıtları temizle (13 aydan eski)
    if (random_int(1, 200) === 1) {
        $db->prepare('DELETE FROM hits WHERE t < ?')->execute([$simdi - 400 * 86400]);
        $db->prepare('DELETE FROM giris WHERE t < ?')->execute([$simdi - 86400]);
    }
} catch (Throwable $e) {
    // Sayaç hatası ziyaretçiyi asla etkilemez
}
exit;
