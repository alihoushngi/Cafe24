<?php
/** Cafe24 first-install bootstrap. Generated archive digest + access key hash. */
declare(strict_types=1);
const C24_ARCHIVE_SHA256 = '@@ARCHIVE_SHA256@@';
const C24_ACCESS_HASH = '@@ACCESS_HASH@@';
ini_set('display_errors', '0');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; font-src data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
$secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$host = parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
if (!$secure && !in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)) {
    http_response_code(400); exit('Use HTTPS to install Cafe24.');
}
if (is_file(__DIR__ . '/.cafe24-installed.lock') || is_file(__DIR__ . '/wp-config.php') || is_file(__DIR__ . '/wp-load.php')) {
    http_response_code(409); exit('Installation is locked. Continue at wp-admin/setup-config.php or wp-admin/. Delete installer.php and cafe24-site.zip from hosting.');
}
session_name('c24_installer');
session_set_cookie_params(['httponly' => true, 'secure' => $secure, 'samesite' => 'Strict']);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$error = '';
$missing = [];
if (PHP_VERSION_ID < 80200) $missing[] = 'PHP 8.2+';
foreach (['mysqli', 'mbstring', 'openssl', 'curl', 'zip', 'zlib'] as $extension) {
    if (!extension_loaded($extension)) $missing[] = $extension;
}
if (!function_exists('openssl_get_cipher_methods') || !in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) $missing[] = 'OpenSSL AES-256-GCM';
if (!is_writable(__DIR__)) $missing[] = 'Writable installation directory';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) throw new RuntimeException('Invalid form. Reload the page.');
        if (!is_string($_POST['key'] ?? null) || !hash_equals(C24_ACCESS_HASH, hash('sha256', $_POST['key']))) { sleep(1); throw new RuntimeException('Invalid installation key.'); }
        if ($missing) throw new RuntimeException('Missing: ' . implode(', ', $missing));
        $lock = fopen(__DIR__ . '/.cafe24-installing.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Another installation is running.');
        $archive = __DIR__ . '/cafe24-site.zip';
        if (!is_file($archive) || !hash_equals(C24_ARCHIVE_SHA256, hash_file('sha256', $archive))) throw new RuntimeException('Archive missing or checksum mismatch. Upload cafe24-site.zip from the same release.');
        $zip = new ZipArchive();
        if ($zip->open($archive) !== true) throw new RuntimeException('Cannot open archive.');
        // No overwrite. Reject traversal, symlinks, drive paths and excessive extraction.
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->statIndex($i);
            $name = $entry['name'];
            $total += $entry['size'];
            $zip->getExternalAttributesIndex($i, $os, $attributes);
            if ($total > 512 * 1024 * 1024 || preg_match('~(^/|\\\\|(^|/)\.\.(/|$)|^[a-z]:)~i', $name) || (($attributes >> 16) & 0170000) === 0120000) throw new RuntimeException('Unsafe archive.');
            if (file_exists(__DIR__ . '/' . $name) && !is_dir(__DIR__ . '/' . $name)) throw new RuntimeException('Existing site files found. Use an empty directory.');
        }
        if (!$zip->extractTo(__DIR__)) throw new RuntimeException('Extraction failed. Check disk space and permissions.');
        $zip->close();
        require __DIR__ . '/wp-content/plugins/cafe24-core/vendor/autoload.php';
        $vapid = \Minishlink\WebPush\VAPID::createVapidKeys();
        $secret = "<?php\n// Keep with database backups; never publish or regenerate on upgrade.\n";
        $secret .= "define('CAFE24_TABLE_TOKEN_KEY', " . var_export(base64_encode(random_bytes(32)), true) . ");\n";
        $secret .= "define('CAFE24_VAPID_PUBLIC_KEY', " . var_export($vapid['publicKey'], true) . ");\n";
        $secret .= "define('CAFE24_VAPID_PRIVATE_KEY', " . var_export($vapid['privateKey'], true) . ");\n";
        $secret .= "define('CAFE24_VAPID_SUBJECT', 'https://' . (\$_SERVER['HTTP_HOST'] ?? 'localhost'));\n";
        if (file_put_contents(__DIR__ . '/cafe24-secrets.php', $secret, LOCK_EX) === false) throw new RuntimeException('Cannot write site secrets.');
        chmod(__DIR__ . '/cafe24-secrets.php', 0600);
        // WordPress's native configuration wizard copies this include into wp-config.php.
        $sample = file_get_contents(__DIR__ . '/wp-config-sample.php');
        $sample = str_replace('<?php', "<?php\nrequire_once __DIR__ . '/cafe24-secrets.php';", $sample);
        if (file_put_contents(__DIR__ . '/wp-config-sample.php', $sample) === false) throw new RuntimeException('Cannot prepare configuration.');
        file_put_contents(__DIR__ . '/.cafe24-installed.lock', gmdate('c'));
        flock($lock, LOCK_UN); fclose($lock);
        $_SESSION = []; session_destroy();
        header('Location: wp-admin/setup-config.php'); exit;
    } catch (Throwable $exception) {
        $error = $exception instanceof RuntimeException ? $exception->getMessage() : 'Installation failed. Check PHP error logs. No database was changed. Use a fresh empty directory before retrying.';
        http_response_code(400);
    }
}
function c24_escape(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
?>
<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>نصب کافه ۲۴</title>
<style>@font-face{font-family:Yekan;src:url(data:font/woff2;base64,@@FONT_BASE64@@) format("woff2");font-display:swap}body{margin:0;background:#f5f3f7;color:#211b27;font:16px Yekan,sans-serif;line-height:2}main{max-width:620px;margin:8vh auto;padding:32px;background:white;border:1px solid #ddd1e4;border-radius:24px}h1{margin:0 0 16px}label{display:block}input{display:block;width:100%;box-sizing:border-box;padding:14px;margin:8px 0 20px;border:1px solid #89768e;border-radius:8px;font:inherit}button{padding:14px 24px;background:#8734bd;color:white;border:0;border-radius:10px;font:inherit;cursor:pointer}.error{color:#a51d30}code{direction:ltr;display:inline-block}@media(max-width:650px){main{margin:16px;padding:24px}}</style>
<main><h1>نصب کافه ۲۴</h1><p>فایل‌های <code>installer.php</code> و <code>cafe24-site.zip</code> باید در پوشهٔ خالی سایت باشند. اطلاعات دیتابیس و حساب مدیر را در مرحلهٔ بعد، داخل نصب استاندارد وردپرس وارد می‌کنید.</p>
<?php if ($error): ?><p role="alert" class="error"><?= c24_escape($error) ?></p><?php endif; ?>
<?php if ($missing): ?><p class="error">پیش‌نیازهای ناموجود: <?= c24_escape(implode(', ', $missing)) ?></p><?php endif; ?>
<form method="post"><input type="hidden" name="csrf" value="<?= c24_escape($_SESSION['csrf']) ?>"><label for="key">کلید نصب، داخل فایل محلی INSTALLATION-KEY.txt</label><input id="key" name="key" type="password" autocomplete="off" required><button <?= $missing ? 'disabled' : '' ?>>بررسی بسته و شروع نصب</button></form>
<p>پس از ورود به وردپرس، دکمهٔ «راه‌اندازی کافه ۲۴» را بزنید. سپس فایل‌های نصب را از هاست پاک کنید. این نصب‌کننده برای ارتقای سایت موجود نیست.</p></main></html>
