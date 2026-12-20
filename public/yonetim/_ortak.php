<?php
// Takvim Yaprağı – yönetim paneli ortak çekirdeği.
// Veritabanı (SQLite), tarayıcı/kaynak çözümleme, giriş doğrulama burada. Tek başına çıktı üretmez.
declare(strict_types=1);

const SITE_HOST = 'takvimyapragi.com';
const VERI_DIZIN = __DIR__ . '/../_veri';

function tz(): DateTimeZone { static $z; return $z ??= new DateTimeZone('Europe/Istanbul'); }
function bugunTarih(int $kaydir = 0): string {
    $d = new DateTimeImmutable('now', tz());
    if ($kaydir) $d = $d->modify(($kaydir > 0 ? '+' : '') . $kaydir . ' day');
    return $d->format('Y-m-d');
}

/** Sunucuya özel ayarlar (parola özeti, gizli tuz). Depoda tutulmaz, _veri/ayar.php içinde durur. */
function ayar(): array {
    static $a;
    if ($a !== null) return $a;
    $f = VERI_DIZIN . '/ayar.php';
    $a = is_file($f) ? (array) (include $f) : [];
    return $a;
}

function tuz(): string { return ayar()['tuz'] ?? hash('sha256', __FILE__ . 'varsayilan'); }

function veriDizininiHazirla(): void {
    if (!is_dir(VERI_DIZIN)) @mkdir(VERI_DIZIN, 0750, true);
    $h = VERI_DIZIN . '/.htaccess';
    if (!is_file($h)) {
        @file_put_contents($h, "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Deny from all\n</IfModule>\n");
    }
    $i = VERI_DIZIN . '/index.html';
    if (!is_file($i)) @file_put_contents($i, '');
}

function db(): PDO {
    static $p;
    if ($p) return $p;
    veriDizininiHazirla();
    $p = new PDO('sqlite:' . VERI_DIZIN . '/panel.sqlite');
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $p->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $p->exec('PRAGMA busy_timeout = 4000');
    $p->exec('PRAGMA synchronous = NORMAL');
    if ((int) $p->query('PRAGMA user_version')->fetchColumn() < 1) {
        $p->exec("CREATE TABLE IF NOT EXISTS hits (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            t INTEGER NOT NULL, d TEXT NOT NULL, h INTEGER NOT NULL,
            pv TEXT, yol TEXT NOT NULL, kaynak TEXT, tur TEXT, refhost TEXT, ilk INTEGER DEFAULT 0,
            cihaz TEXT, tarayici TEXT, os TEXT, ekran INTEGER, dil TEXT, tz TEXT,
            zid TEXT, ipd TEXT, bot TEXT, sure INTEGER, kaydirma INTEGER)");
        $p->exec('CREATE UNIQUE INDEX IF NOT EXISTS i_pv ON hits(pv)');
        $p->exec('CREATE INDEX IF NOT EXISTS i_d ON hits(d)');
        $p->exec('CREATE INDEX IF NOT EXISTS i_t ON hits(t)');
        $p->exec('CREATE INDEX IF NOT EXISTS i_yol ON hits(yol)');
        $p->exec('CREATE TABLE IF NOT EXISTS giris (ipd TEXT, t INTEGER)');
        $p->exec('CREATE TABLE IF NOT EXISTS gsc (tarih TEXT PRIMARY KEY, dizinli INTEGER, dizinsiz INTEGER, not_ TEXT)');
        $p->exec('PRAGMA user_version = 1');
    }
    return $p;
}

function ipDigest(): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return substr(hash('sha256', tuz() . '|ip|' . $ip), 0, 16);
}

/** Günlük dönen ziyaretçi kimliği: IP + tarayıcı + gün + gizli tuz. Ham IP saklanmaz, günler arası eşleştirilemez. */
function ziyaretciKimligi(string $ua, string $gun): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return substr(hash('sha256', tuz() . '|' . $gun . '|' . $ip . '|' . $ua), 0, 16);
}

/** @return array{0:?string,1:string,2:string,3:string} bot adı, cihaz, tarayıcı, işletim sistemi */
function uaCozumle(string $ua): array {
    $bot = null;
    $botlar = [
        'Googlebot' => '/Googlebot|Google-InspectionTool|GoogleOther|Storebot-Google|AdsBot-Google|Mediapartners-Google|Google-Read-Aloud/i',
        'Bingbot' => '/bingbot|BingPreview|msnbot/i',
        'Yandex' => '/YandexBot|YandexImages/i',
        'DuckDuckBot' => '/DuckDuckBot|DuckDuckGo-Favicons/i',
        'Applebot' => '/Applebot/i',
        'GPTBot' => '/GPTBot|ChatGPT-User|OAI-SearchBot/i',
        'ClaudeBot' => '/ClaudeBot|Claude-Web|anthropic-ai/i',
        'Perplexity' => '/PerplexityBot|Perplexity-User/i',
        'Facebook' => '/facebookexternalhit|Facebot/i',
        'Ahrefs/Semrush' => '/AhrefsBot|SemrushBot|MJ12bot|DotBot|BLEXBot|DataForSeoBot/i',
        'Bytespider' => '/Bytespider|PetalBot|Amazonbot/i',
        'Lighthouse/PageSpeed' => '/Lighthouse|Chrome-Lighthouse|PageSpeed|GTmetrix/i',
        'Diğer bot' => '/bot\b|crawl|spider|slurp|headless|python-requests|curl\/|wget\/|httpclient|okhttp|libwww|java\/|go-http|scrapy|monitor|uptime/i',
    ];
    foreach ($botlar as $ad => $re) { if (preg_match($re, $ua)) { $bot = $ad; break; } }
    if ($ua === '') $bot = 'Diğer bot';

    if (preg_match('/iPad|Tablet|PlayBook|Silk/i', $ua) || (preg_match('/Android/i', $ua) && !preg_match('/Mobile/i', $ua))) $cihaz = 'Tablet';
    elseif (preg_match('/Mobi|iPhone|iPod|Android/i', $ua)) $cihaz = 'Telefon';
    else $cihaz = 'Bilgisayar';

    if (preg_match('/Instagram/i', $ua)) $tar = 'Instagram (uygulama içi)';
    elseif (preg_match('/FBAN|FBAV|FB_IAB/i', $ua)) $tar = 'Facebook (uygulama içi)';
    elseif (preg_match('/Edg(e|A|iOS)?\//', $ua)) $tar = 'Edge';
    elseif (preg_match('/OPR\/|Opera/i', $ua)) $tar = 'Opera';
    elseif (preg_match('/SamsungBrowser/i', $ua)) $tar = 'Samsung Internet';
    elseif (preg_match('/YaBrowser/i', $ua)) $tar = 'Yandex Tarayıcı';
    elseif (preg_match('/Firefox|FxiOS/i', $ua)) $tar = 'Firefox';
    elseif (preg_match('/CriOS|Chrome\//', $ua)) $tar = 'Chrome';
    elseif (preg_match('/Safari\//', $ua)) $tar = 'Safari';
    elseif (preg_match('/MSIE|Trident/', $ua)) $tar = 'Internet Explorer';
    else $tar = 'Diğer';

    if (preg_match('/Windows/i', $ua)) $os = 'Windows';
    elseif (preg_match('/Android/i', $ua)) $os = 'Android';
    elseif (preg_match('/iPhone|iPad|iPod|iOS/i', $ua)) $os = 'iOS';
    elseif (preg_match('/Mac OS X|Macintosh/i', $ua)) $os = 'macOS';
    elseif (preg_match('/CrOS/', $ua)) $os = 'ChromeOS';
    elseif (preg_match('/Linux|X11/i', $ua)) $os = 'Linux';
    else $os = 'Diğer';

    return [$bot, $cihaz, $tar, $os];
}

/** @return array{0:string,1:string,2:string} kaynak adı, tür (arama|sosyal|diger|dogrudan|ic), ana makine adı */
function kaynakCozumle(string $ref): array {
    $ref = trim($ref);
    if ($ref === '') return ['Doğrudan / bilinmiyor', 'dogrudan', ''];
    $host = strtolower((string) parse_url($ref, PHP_URL_HOST));
    $host = preg_replace('/^(www|m|l|lm|mobile)\./', '', $host);
    if ($host === '') return ['Doğrudan / bilinmiyor', 'dogrudan', ''];
    if ($host === SITE_HOST) return ['Site içi', 'ic', $host];
    if (str_starts_with(strtolower($ref), 'android-app://')) {
        if (str_contains($host, 'googlequicksearchbox')) return ['Google', 'arama', 'google (uygulama)'];
        if (str_contains($host, 'facebook')) return ['Facebook', 'sosyal', 'facebook (uygulama)'];
        if (str_contains($host, 'instagram')) return ['Instagram', 'sosyal', 'instagram (uygulama)'];
        return [$host, 'diger', $host];
    }
    $arama = [
        'Google' => '/(^|\.)google\.[a-z.]+$/', 'Bing' => '/(^|\.)bing\.com$/', 'Yandex' => '/(^|\.)yandex\.[a-z.]+$|^ya\.ru$/',
        'DuckDuckGo' => '/duckduckgo\.com$/', 'Yahoo' => '/(^|\.)yahoo\.[a-z.]+$/', 'Ecosia' => '/ecosia\.org$/',
        'Brave Search' => '/search\.brave\.com$/', 'Baidu' => '/baidu\.com$/',
    ];
    foreach ($arama as $ad => $re) if (preg_match($re, $host)) return [$ad, 'arama', $host];
    $sosyal = [
        'Facebook' => '/(^|\.)(facebook\.com|fb\.com|fb\.me)$/', 'Instagram' => '/instagram\.com$/', 'X (Twitter)' => '/^(t\.co|twitter\.com|x\.com)$/',
        'Reddit' => '/reddit\.com$/', 'Pinterest' => '/pinterest\.[a-z.]+$/', 'LinkedIn' => '/(linkedin\.com|lnkd\.in)$/',
        'YouTube' => '/(youtube\.com|youtu\.be)$/', 'Telegram' => '/(t\.me|telegram\.org|web\.telegram\.org)$/',
        'WhatsApp' => '/whatsapp\.com$/', 'TikTok' => '/tiktok\.com$/', 'Ekşi Sözlük' => '/eksisozluk\.com$/', 'Threads' => '/threads\.net$/',
    ];
    foreach ($sosyal as $ad => $re) if (preg_match($re, $host)) return [$ad, 'sosyal', $host];
    return [$host, 'diger', $host];
}

/** Saat dilimi → ülke/bölge (yaklaşık; IP'den konum çözümlemesi yapılmaz). */
function tzUlke(string $tz): string {
    static $m = [
        'Europe/Istanbul' => 'Türkiye', 'Asia/Istanbul' => 'Türkiye', 'Europe/Berlin' => 'Almanya', 'Europe/Paris' => 'Fransa', 'Europe/London' => 'Birleşik Krallık',
        'Europe/Amsterdam' => 'Hollanda', 'Europe/Brussels' => 'Belçika', 'Europe/Vienna' => 'Avusturya', 'Europe/Zurich' => 'İsviçre', 'Europe/Rome' => 'İtalya',
        'Europe/Madrid' => 'İspanya', 'Europe/Stockholm' => 'İsveç', 'Europe/Athens' => 'Yunanistan', 'Europe/Sofia' => 'Bulgaristan', 'Europe/Moscow' => 'Rusya',
        'Asia/Baku' => 'Azerbaycan', 'Asia/Nicosia' => 'Kıbrıs', 'Europe/Nicosia' => 'Kıbrıs', 'Asia/Dubai' => 'BAE', 'Asia/Riyadh' => 'Suudi Arabistan',
        'Asia/Tehran' => 'İran', 'Asia/Baghdad' => 'Irak', 'Asia/Kolkata' => 'Hindistan', 'Asia/Calcutta' => 'Hindistan', 'Asia/Karachi' => 'Pakistan',
        'Asia/Tokyo' => 'Japonya', 'Asia/Shanghai' => 'Çin', 'Asia/Singapore' => 'Singapur', 'Asia/Jakarta' => 'Endonezya', 'Africa/Cairo' => 'Mısır',
        'America/New_York' => 'ABD (Doğu)', 'America/Chicago' => 'ABD (Orta)', 'America/Denver' => 'ABD (Dağ)', 'America/Los_Angeles' => 'ABD (Batı)',
        'America/Toronto' => 'Kanada', 'America/Sao_Paulo' => 'Brezilya', 'Australia/Sydney' => 'Avustralya', 'UTC' => 'UTC (belirsiz)',
    ];
    return $m[$tz] ?? ($tz === '' ? 'Bilinmiyor' : $tz);
}

// ———— Yönetici girişi: oturum çerezi yerine imzalı, durumsuz belirteç (paylaşımlı sunucuda oturum dosyaları erken silinebilir) ————
const OTURUM_CEREZ = 'tk_yonetim';
const OTURUM_GUN = 14;

function imza(string $veri): string { return hash_hmac('sha256', $veri, tuz() . (ayar()['hash'] ?? '')); }

function girisYapildi(): bool {
    $c = $_COOKIE[OTURUM_CEREZ] ?? '';
    if (!is_string($c) || substr_count($c, '.') !== 1) return false;
    [$exp, $sig] = explode('.', $c, 2);
    return ctype_digit($exp) && (int) $exp > time() && hash_equals(imza('oturum|' . $exp), $sig) && !empty(ayar()['hash']);
}

function oturumAc(): void {
    $exp = time() + OTURUM_GUN * 86400;
    setcookie(OTURUM_CEREZ, $exp . '.' . imza('oturum|' . $exp), [
        'expires' => $exp, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict',
    ]);
}

function oturumKapat(): void {
    setcookie(OTURUM_CEREZ, '', ['expires' => 1, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
}

function csrf(): string { return substr(imza('csrf|' . ($_COOKIE[OTURUM_CEREZ] ?? '')), 0, 32); }

function sifreDogru(string $sifre): bool {
    $a = ayar();
    if (empty($a['hash']) || empty($a['salt'])) return false;
    $h = hash_pbkdf2('sha256', $sifre, $a['salt'], (int) ($a['iter'] ?? 200000), 64, false);
    return hash_equals($a['hash'], $h);
}

function ayarYaz(array $a): bool {
    veriDizininiHazirla();
    $kod = "<?php\nreturn " . var_export($a, true) . ";\n";
    $gecici = VERI_DIZIN . '/ayar.tmp';
    return file_put_contents($gecici, $kod, LOCK_EX) !== false && rename($gecici, VERI_DIZIN . '/ayar.php');
}
