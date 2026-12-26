<?php
/**
 * 公共函数库
 */
require_once __DIR__ . '/db.php';

/* ---------- mbstring 兼容层：未开启 mbstring 时也能处理中文 ---------- */
if (!function_exists('mb_substr')) {
    function mb_substr(string $string, int $start, ?int $length = null, ?string $encoding = null): string
    {
        $chars = preg_split('//u', $string, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $total = count($chars);
        if ($start < 0) $start = max(0, $total + $start);
        $slice = $length === null ? array_slice($chars, $start) : array_slice($chars, $start, $length);
        return implode('', $slice);
    }
}
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $string, ?string $encoding = null): int
    {
        return count(preg_split('//u', $string, -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }
}
if (!function_exists('mb_strimwidth')) {
    function mb_strimwidth(string $string, int $start, int $width, string $trim = '', ?string $encoding = null): string
    {
        $sub = mb_substr($string, $start, $width);
        return mb_strlen($string) > $start + $width ? $sub . $trim : $sub;
    }
}

if (session_status() === PHP_SESSION_NONE) {
    // 会话 Cookie 加固：HttpOnly 阻断 XSS 窃取会话，SameSite 限制跨站携带，
    // HTTPS 下自动加 Secure。必须在 session_start() 之前设置才生效。
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * 输出基础安全响应头。
 * 所有入口文件（index.php / admin/* / api.php / go.php）在加载本文件时即生效。
 * CSP 采用「允许内联」的宽松策略：本项目大量使用内联 <script> 与 style 属性，
 * 收紧到 nonce 需要改造全部模板，因此先收敛真正高危项（frame 嵌套、object、base-uri）。
 */
function send_security_headers(): void
{
    if (headers_sent()) return;
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');                       // 防点击劫持（与 CSP frame-ancestors 双保险）
    header('Referrer-Policy: strict-origin-when-cross-origin');  // 外链不泄露后台路径
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    header(
        "Content-Security-Policy: default-src 'self'; " .
        "img-src 'self' data: https: http:; " .
        "style-src 'self' 'unsafe-inline'; " .
        "script-src 'self' 'unsafe-inline'; " .
        "font-src 'self' data:; " .
        "connect-src 'self'; " .
        "object-src 'none'; " .
        "base-uri 'self'; " .
        "frame-ancestors 'self'"
    );
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

send_security_headers();

/** HTML 转义（防 XSS） */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** 站点根路径（相对 Web 根目录），例如 /php-blog-nav 或空字符串 */
function base_url(): string
{
    static $base = null;
    if ($base !== null) return $base;

    // 优先按「项目目录相对 DOCUMENT_ROOT」计算，避免前台/后台脚本位置不同导致路径错乱
    $docRoot  = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $projRoot = realpath(__DIR__ . '/..');
    if ($docRoot && $projRoot) {
        $docRoot  = rtrim(str_replace('\\', '/', $docRoot), '/');
        $projRoot = str_replace('\\', '/', $projRoot);
        // 必须做路径边界判断：/var/www 与 /var/www2 不能用前缀比较
        if ($docRoot !== '' && ($projRoot === $docRoot || str_starts_with($projRoot, $docRoot . '/'))) {
            $base = rtrim(substr($projRoot, strlen($docRoot)), '/');
            return $base;
        }
    }

    // 回退：按当前脚本路径推断，若在 admin 目录则回退一级
    $dir  = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $base = rtrim($dir === '/' ? '' : $dir, '/');
    if (substr($base, -6) === '/admin') $base = substr($base, 0, -6);
    return $base;
}

/**
 * 解析媒体地址：允许完整 http(s) 地址、站点绝对路径或相对 uploads/ 的路径；
 * 其他协议一律返回空，避免把可疑地址输出到页面。
 */
function media_url(string $src): string
{
    $src = trim($src);
    if ($src === '') return '';
    if (preg_match('~^https?://~i', $src)) return $src;
    if (str_starts_with($src, '/')) return $src;
    if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $src)) return '';
    return base_url() . '/' . ltrim($src, '/');
}

/**
 * 校验媒体地址（图片）：允许 http(s) 完整地址、站点绝对路径（/uploads/x.jpg）
 * 与相对路径（uploads/x.jpg）。其他协议（javascript:、data: 等）返回空串。
 * 与 media_url() 的区别：本函数只做校验、原样返回，便于入库后再解析。
 */
function validate_media_src(string $src): string
{
    $src = trim($src);
    if ($src === '') return '';
    if (str_contains($src, '..')) return '';
    if (preg_match('~^https?://~i', $src)) {
        return filter_var($src, FILTER_VALIDATE_URL) !== false ? $src : '';
    }
    if (str_starts_with($src, '//')) return '';          // 协议相对地址不收
    if (str_starts_with($src, '/')) return $src;         // 站点绝对路径
    if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $src)) return ''; // 其他协议
    return $src;                                          // 相对路径
}

/**
 * 通用图片上传：格式白名单 + 体积上限 + 随机文件名，统一落到 uploads/。
 * 返回 ['status' => 'none'|'ok'|'error', 'path' => ?string, 'error' => string]
 *  - none ：没有选择文件（调用方继续沿用表单里的 URL）
 *  - ok   ：已保存，path 为相对站点根的路径（如 uploads/post-cover-20261201-ab12cd34ef.jpg）
 *  - error：失败，error 是可直接展示给用户的提示
 */
function save_uploaded_image(string $field, string $prefix = 'img', int $maxBytes = 2097152): array
{
    $none = ['status' => 'none', 'path' => null, 'error' => ''];
    if (empty($_FILES[$field]) || !is_array($_FILES[$field])) {
        return $none;
    }
    $file = $_FILES[$field];
    $err  = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) {
        return $none;
    }
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        return ['status' => 'error', 'path' => null, 'error' => '图片超过服务器允许的上传体积，请压缩后重试。'];
    }
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name'] ?? ''))) {
        return ['status' => 'error', 'path' => null, 'error' => '图片上传失败，请重试。'];
    }
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        $mb = rtrim(rtrim(number_format($maxBytes / 1048576, 1, '.', ''), '0'), '.');
        return ['status' => 'error', 'path' => null, 'error' => '图片不能超过 ' . $mb . ' MB。'];
    }
    // 以图像内容判定真实类型，不信任扩展名与 Content-Type
    $info = @getimagesize((string)$file['tmp_name']);
    $type = is_array($info) ? (int)($info[2] ?? -1) : -1;
    $extMap = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_GIF  => 'gif',
        IMAGETYPE_WEBP => 'webp',
    ];
    $ext = $extMap[$type] ?? '';
    if (!is_array($info) || $ext === '') {
        return ['status' => 'error', 'path' => null, 'error' => '图片格式不支持，请使用 JPG / PNG / GIF / WebP。'];
    }
    $dir = dirname(__DIR__) . '/uploads';
    if ((!is_dir($dir) && !@mkdir($dir, 0755, true)) || !is_writable($dir)) {
        return ['status' => 'error', 'path' => null, 'error' => 'uploads 目录不可写，请检查目录权限。'];
    }
    $prefix = preg_replace('/[^a-z0-9-]/', '', strtolower($prefix)) ?: 'img';
    $name = $prefix . '-' . date('Ymd') . '-' . bin2hex(random_bytes(5)) . '.' . $ext;
    $dest = $dir . DIRECTORY_SEPARATOR . $name;
    if (!move_uploaded_file((string)$file['tmp_name'], $dest)) {
        return ['status' => 'error', 'path' => null, 'error' => '图片保存失败，请检查目录权限。'];
    }
    @chmod($dest, 0644);
    return ['status' => 'ok', 'path' => 'uploads/' . $name, 'error' => ''];
}

/**
 * 删除本系统上传的图片。
 * 只删 uploads/ 下符合 save_uploaded_image() 命名规则的文件，
 * 外部 URL、手填路径与目录穿越一律忽略，避免误删。
 */
function delete_uploaded_image(string $rel): void
{
    $rel = trim(str_replace('\\', '/', $rel));
    if (!preg_match('~^uploads/[a-z0-9-]+-\d{8}-[0-9a-f]{10}\.(?:jpg|png|gif|webp)$~', $rel)) {
        return;
    }
    $root = realpath(dirname(__DIR__) . '/uploads');
    $file = realpath(dirname(__DIR__) . '/' . $rel);
    if (!$root || !$file) return;
    if (str_starts_with($file, $root . DIRECTORY_SEPARATOR) && is_file($file)) {
        @unlink($file);
    }
}

/* ==========================================================
   网站图标（favicon）
   ========================================================== */

/**
 * 由网址推算站点默认图标地址（纯计算，不发请求）。
 * 例如 https://example.com/a/b → https://example.com/favicon.ico
 */
function favicon_guess(string $url): string
{
    $url = trim($url);
    if ($url === '') return '';
    if (!preg_match('~^https?://~i', $url)) {
        $url = 'https://' . ltrim($url, '/');
    }
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['host'])) return '';
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true)) $scheme = 'https';
    $port = isset($parts['port']) ? ':' . (int)$parts['port'] : '';
    return $scheme . '://' . $parts['host'] . $port . '/favicon.ico';
}

/** 判断 IP 是否为公网可路由地址（额外解开 IPv4-mapped IPv6，防止 ::ffff:127.0.0.1 绕过） */
function is_public_ip(string $ip): bool
{
    $ip = strtolower(trim($ip, '[]'));
    $packed = @inet_pton($ip);
    if ($packed !== false && strlen($packed) === 16
        && substr($packed, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
        $ip = (string)inet_ntop(substr($packed, 12));
    }
    return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
}

/** 是否允许服务端抓取该主机（挡掉本机、内网、非标准 IP 写法与解析到内网的域名，降低 SSRF 风险） */
function is_fetchable_host(string $host): bool
{
    $host = rtrim(strtolower(trim($host, '[]')), '.');
    if ($host === '' || $host === 'localhost' || str_contains($host, '%')) return false;
    foreach (['.local', '.internal', '.localhost', '.test'] as $suffix) {
        if (str_ends_with($host, $suffix)) return false;
    }
    // IPv6 字面量
    if (str_contains($host, ':')) {
        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false && is_public_ip($host);
    }
    // IPv4 字面量
    if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
        return is_public_ip($host);
    }
    // 只含数字和点但非合法 IPv4（如 127.1），或纯整数/十六进制 IP（2130706433、0x7f000001）一律拒绝
    if (preg_match('/^[0-9.]+$/', $host) || preg_match('/^0x[0-9a-f]+$/', $host)) {
        return false;
    }
    // 域名：必须能解析且全部 A/AAAA 记录均为公网地址，防止域名直接解析到内网
    $ips = [];
    $a = @gethostbynamel($host);
    if (is_array($a)) $ips = array_merge($ips, $a);
    if (function_exists('dns_get_record')) {
        $aaaa = @dns_get_record($host, DNS_AAAA);
        if (is_array($aaaa)) {
            foreach ($aaaa as $rec) {
                if (isset($rec['ipv6']) && is_string($rec['ipv6'])) $ips[] = $rec['ipv6'];
            }
        }
    }
    if (!$ips) return false;
    foreach (array_unique($ips) as $ip) {
        if (!is_public_ip((string)$ip)) return false;
    }
    return true;
}

/** 把相对地址解析为绝对地址（支持 //host、/path、../path） */
function resolve_url(string $base, string $rel): string
{
    $rel = trim($rel);
    if ($rel === '') return '';
    if (preg_match('~^https?://~i', $rel)) {
        return filter_var($rel, FILTER_VALIDATE_URL) !== false ? $rel : '';
    }
    // data:/javascript:/file: 等其他协议一律不接受，避免拼成畸形地址
    if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $rel)) return '';
    $p = parse_url($base);
    if (!is_array($p) || empty($p['host'])) return '';
    $scheme = strtolower((string)($p['scheme'] ?? 'https'));
    if (!in_array($scheme, ['http', 'https'], true)) $scheme = 'https';
    $origin = $scheme . '://' . $p['host'] . (isset($p['port']) ? ':' . (int)$p['port'] : '');

    if (str_starts_with($rel, '//')) {
        $abs = $scheme . ':' . $rel;
        return filter_var($abs, FILTER_VALIDATE_URL) !== false ? $abs : '';
    }
    if (str_starts_with($rel, '/')) return $origin . $rel;

    // 相对路径：以 base 所在目录为基准，并消解 ./ 与 ../
    $path = (string)($p['path'] ?? '/');
    $pos  = strrpos($path, '/');
    $dir  = $pos === false ? '/' : substr($path, 0, $pos + 1);
    $full = $dir . $rel;
    $parts = [];
    foreach (explode('/', $full) as $seg) {
        if ($seg === '' || $seg === '.') continue;
        if ($seg === '..') { array_pop($parts); continue; }
        $parts[] = $seg;
    }
    return $origin . '/' . implode('/', $parts);
}

/** 从 HTML 标签串中取属性值（支持双引号、单引号与无引号） */
function html_attr(string $tag, string $name): string
{
    $pattern = '~\b' . preg_quote($name, '~') . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i';
    if (preg_match($pattern, $tag, $m)) {
        foreach ([1, 2, 3] as $i) {
            if (isset($m[$i]) && $m[$i] !== '') {
                return html_entity_decode($m[$i], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }
    }
    return '';
}

/** 校验待抓取 URL 的协议与目标主机（每次重定向跳转都必须重新过这一关） */
function is_fetchable_url(string $url): bool
{
    if (!preg_match('~^https?://~i', $url)) return false;
    $parts = parse_url($url);
    return is_array($parts) && !empty($parts['host']) && is_fetchable_host((string)$parts['host']);
}

/**
 * 轻量 HTTP GET：优先 cURL，其次 allow_url_fopen。
 * 仅用于抓取 favicon，带超时与体积上限；关闭自动跟随改为手动重定向（最多 3 跳），逐跳拦截内网目标。
 */
function http_get_text(string $url, int $timeoutMs = 4000, int $maxBytes = 262144): string
{
    for ($hop = 0; $hop <= 3; $hop++) {
        if (!is_fetchable_url($url)) return '';

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) return '';
            $location = '';
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER    => true,
                CURLOPT_FOLLOWLOCATION    => false,
                CURLOPT_TIMEOUT_MS        => $timeoutMs,
                CURLOPT_CONNECTTIMEOUT_MS => $timeoutMs,
                CURLOPT_SSL_VERIFYPEER    => true,
                CURLOPT_SSL_VERIFYHOST    => 2,
                CURLOPT_USERAGENT         => 'Mozilla/5.0 (compatible; BlogNavFavicon/1.0)',
                CURLOPT_MAXFILESIZE       => $maxBytes,
                CURLOPT_HEADERFUNCTION    => static function ($ch, string $header) use (&$location): int {
                    if (stripos($header, 'location:') === 0) $location = trim(substr($header, 9));
                    return strlen($header);
                },
            ]);
            $body = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
        } else {
            if (!filter_var((string)ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) return '';
            $ctx = stream_context_create([
                'http' => [
                    'method'          => 'GET',
                    'timeout'         => $timeoutMs / 1000,
                    'max_redirects'   => 0,
                    'follow_location' => 0,
                    'user_agent'      => 'Mozilla/5.0 (compatible; BlogNavFavicon/1.0)',
                    'ignore_errors'   => true,
                ],
                'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
            ]);
            $body = @file_get_contents($url, false, $ctx, 0, $maxBytes);
            $headers = isset($http_response_header) && is_array($http_response_header) ? $http_response_header : [];
            $code = 0;
            $location = '';
            foreach ($headers as $line) {
                if (preg_match('~^HTTP/\S+\s+(\d{3})~i', (string)$line, $m)) {
                    $code = (int)$m[1];
                    $location = '';
                } elseif (stripos((string)$line, 'location:') === 0) {
                    $location = trim(substr((string)$line, 9));
                }
            }
        }

        if (in_array($code, [301, 302, 303, 307, 308], true) && $location !== '') {
            $next = resolve_url($url, $location);
            if ($next === '' || !preg_match('~^https?://~i', $next)) return '';
            $url = $next;
            continue;
        }
        if (!is_string($body) || $code < 200 || $code >= 400) return '';
        return substr($body, 0, $maxBytes);
    }
    return '';
}

/** 探测地址是否为可访问资源（HEAD 逐跳校验内网；HEAD 不通过时退回小体积 GET） */
function http_probe_ok(string $url, int $timeoutMs = 3000): bool
{
    if (!is_fetchable_url($url)) return false;
    if (function_exists('curl_init')) {
        for ($hop = 0; $hop <= 3; $hop++) {
            if (!is_fetchable_url($url)) return false;
            $ch = curl_init($url);
            if ($ch === false) return false;
            $location = '';
            curl_setopt_array($ch, [
                CURLOPT_NOBODY         => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_TIMEOUT_MS     => $timeoutMs,
                CURLOPT_CONNECTTIMEOUT_MS => $timeoutMs,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; BlogNavFavicon/1.0)',
                CURLOPT_HEADERFUNCTION => static function ($ch, string $header) use (&$location): int {
                    if (stripos($header, 'location:') === 0) $location = trim(substr($header, 9));
                    return strlen($header);
                },
            ]);
            curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            if (in_array($code, [301, 302, 303, 307, 308], true) && $location !== '') {
                $next = resolve_url($url, $location);
                if ($next === '') return false;
                $url = $next;
                continue;
            }
            if ($code >= 200 && $code < 400) return true;
            break;
        }
    }
    // 部分站点不支持 HEAD，退回一次小体积 GET（http_get_text 内部同样逐跳校验）
    return http_get_text($url, $timeoutMs, 2048) !== '';
}

/**
 * 抓取站点图标地址：先解析页面 <link rel="icon|shortcut icon|apple-touch-icon">，
 * 再回退到根目录 /favicon.ico。失败返回空串（前台会退化为 /favicon.ico 或首字母）。
 * 仅供管理员在后台手动触发，带 4 秒超时与内网地址拦截。
 */
function favicon_fetch(string $siteUrl): string
{
    $siteUrl = trim($siteUrl);
    if ($siteUrl === '') return '';
    if (!preg_match('~^https?://~i', $siteUrl)) {
        $siteUrl = 'https://' . ltrim($siteUrl, '/');
    }
    $parts = parse_url($siteUrl);
    if (!is_array($parts) || empty($parts['host'])) return '';
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true)) $scheme = 'https';
    if (!is_fetchable_host((string)$parts['host'])) return '';

    $origin  = $scheme . '://' . $parts['host'] . (isset($parts['port']) ? ':' . (int)$parts['port'] : '');
    $pageUrl = $origin . (($parts['path'] ?? '') !== '' ? $parts['path'] : '/');

    $html = http_get_text($pageUrl, 4000, 262144);
    $found = [];
    if ($html !== '' && preg_match_all('~<link\b[^>]*>~i', $html, $m)) {
        foreach ($m[0] as $tag) {
            $rel = strtolower(html_attr($tag, 'rel'));
            if ($rel === '' || !str_contains($rel, 'icon')) continue;
            $href = html_attr($tag, 'href');
            if ($href === '') continue;
            if (str_contains($rel, 'apple-touch-icon')) {
                array_unshift($found, $href);   // 触屏图标通常分辨率更高，优先
            } else {
                $found[] = $href;
            }
        }
    }
    foreach ($found as $href) {
        $abs = resolve_url($pageUrl, $href);
        if ($abs !== '' && preg_match('~^https?://~i', $abs)) return $abs;
    }

    $fallback = $origin . '/favicon.ico';
    return http_probe_ok($fallback) ? $fallback : '';
}

/**
 * 解析导航图标，供模板直接使用。
 * 返回 ['kind' => 'img'|'text', 'src' => string, 'text' => string, 'fallback' => string]
 * 支持：图片地址 / 省略协议的地址 / emoji 或短文本 / 留空（自动取 favicon）
 */
function nav_icon_data($icon, string $url = '', string $name = ''): array
{
    $icon = trim((string)$icon);
    $name = trim($name);
    $first = function_exists('mb_substr') ? mb_substr($name, 0, 1, 'UTF-8') : substr($name, 0, 1);
    $fallback = $first !== '' ? $first : '🔗';

    if (preg_match('~^https?://~i', $icon) || str_starts_with($icon, '/')) {
        return ['kind' => 'img', 'src' => $icon, 'text' => '', 'fallback' => $fallback];
    }
    // example.com/icon.png 这类省略协议的写法
    if ($icon !== '' && !str_contains($icon, ' ')
        && preg_match('~^[a-z0-9][a-z0-9.-]*\.[a-z]{2,}(?:[/?#]|$)~i', $icon)) {
        return ['kind' => 'img', 'src' => 'https://' . $icon, 'text' => '', 'fallback' => $fallback];
    }
    // emoji / 单字符 / 短符号
    if ($icon !== '' && !str_contains($icon, ' ') && mb_strlen($icon, 'UTF-8') <= 8) {
        return ['kind' => 'text', 'src' => '', 'text' => $icon, 'fallback' => $fallback];
    }
    // 留空 → 站点根目录 favicon
    $guess = favicon_guess($url);
    if ($guess !== '') {
        return ['kind' => 'img', 'src' => $guess, 'text' => '', 'fallback' => $fallback];
    }
    return ['kind' => 'text', 'src' => '', 'text' => $icon !== '' ? $icon : '🔗', 'fallback' => $fallback];
}

/**
 * 输出导航图标 HTML（图片带 data-nav-icon，破图由 main.js 降级为首字母）。
 */
function nav_icon_html($icon, string $url = '', string $name = '', string $class = ''): string
{
    $ic = nav_icon_data($icon, $url, $name);
    $cls = $class !== '' ? ' class="' . e($class) . '"' : '';
    if ($ic['kind'] === 'img') {
        return '<img src="' . e($ic['src']) . '" alt="" loading="lazy" decoding="async"'
            . ' referrerpolicy="no-referrer" data-nav-icon data-fallback="' . e($ic['fallback']) . '"' . $cls . '>';
    }
    return '<span' . $cls . ' aria-hidden="true">' . e($ic['text']) . '</span>';
}

/**
 * 网址导航描述：超过三行默认收起 + 一键展开/收起。
 * 描述完整原文输出，由 CSS `-webkit-line-clamp: 3` 精确限制为三行视觉高度；
 * 超过三行的内容被 CSS 隐藏，点击「展开/收起」按钮切换 clamp 状态。
 * 展开按钮用 <button type="button"> 放在 <a> 卡片内，JS 侧需 preventDefault 阻止跳转。
 */
function nav_desc_html(string $desc): string
{
    $desc = trim($desc);
    if ($desc === '') {
        return '<span class="nav-desc nav-desc-empty">—</span>';
    }
    return '<span class="nav-desc desc-text is-collapsed">'
        . '<span class="desc-full">' . e($desc) . '</span>'
        . '<button type="button" class="desc-toggle nav-desc-toggle" aria-expanded="false">展开</button>'
        . '</span>';
}

/** 生成前台链接 */
function url(string $p = 'home', array $params = []): string
{
    // 首页使用简洁地址：无附加参数时指向站点根路径 /，隐藏 index.php?p=home
    if ($p === 'home' && !$params) {
        $base = base_url();
        return $base === '' ? '/' : $base . '/';
    }
    $query = array_merge(['p' => $p], $params);
    return base_url() . '/index.php?' . http_build_query($query);
}

/** 生成后台链接 */
function admin_url(string $file = 'index.php', array $params = []): string
{
    $path = base_url() . '/admin/' . ltrim($file, '/');
    return $params ? $path . '?' . http_build_query($params) : $path;
}

/**
 * 带版本号的静态资源 URL。
 * 版本号取文件 mtime，文件一改 URL 立即变化，浏览器必然重新拉取——
 * 这是「换主题后样式不生效」类问题的根治方案（无需手动清缓存/CDN）。
 */
function asset_url(string $rel): string
{
    $rel = ltrim($rel, '/');
    $abs = dirname(__DIR__) . '/' . $rel;
    $ver = is_file($abs) ? filemtime($abs) : 0;
    return base_url() . '/' . $rel . ($ver ? '?v=' . $ver : '');
}

/**
 * 轻量缓存：优先 APCu，否则落到文件缓存（cache/ 目录）。
 * $ttl 秒内命中直接返回，避免重复查询。缓存不可用时透明降级为直接执行。
 */
function cache_remember(string $key, int $ttl, callable $producer)
{
    $key = preg_replace('/[^A-Za-z0-9_.-]/', '_', $key);
    $apcuKey = 'blog_nav_' . $key;

    // 1) APCu（命中率最高，无 IO）；键统一加 blog_nav_ 前缀，避免清缓存时波及其他应用
    if (function_exists('apcu_fetch')) {
        $ok = false;
        $val = apcu_fetch($apcuKey, $ok);
        if ($ok) return $val;
        $val = $producer();
        apcu_store($apcuKey, $val, $ttl);
        return $val;
    }

    // 2) 文件缓存
    $dir  = dirname(__DIR__) . '/cache';
    $file = $dir . '/' . md5($key) . '.cache';
    if (is_file($file) && (time() - (int)@filemtime($file)) < $ttl) {
        $raw = @file_get_contents($file);
        if ($raw !== false) {
            $data = @unserialize($raw, ['allowed_classes' => false]);
            if ($data !== false) return $data;
        }
    }

    $val = $producer();
    if ((is_dir($dir) || @mkdir($dir, 0755, true)) && is_writable($dir)) {
        // 先写同目录临时文件再原子改名，避免并发读者读到写了一半的缓存
        $tmp = $dir . '/' . md5($key) . '.' . getmypid() . '.' . substr(md5(uniqid('', true)), 0, 6) . '.tmp';
        if (@file_put_contents($tmp, serialize($val), LOCK_EX) !== false) {
            if (!@rename($tmp, $file) && @unlink($file)) {
                @rename($tmp, $file);
            }
        }
        if (is_file($tmp)) @unlink($tmp);
    }
    return $val;
}

/** 清空本站缓存（后台保存设置/主题后调用；只按前缀清本站 APCu 键，不影响共享池里的其他应用） */
function cache_flush(): void
{
    if (function_exists('apcu_delete') && class_exists('APCUIterator')) {
        foreach (new \APCUIterator('/^blog_nav_/', APC_ITER_KEY) as $entry) {
            @apcu_delete($entry['key']);
        }
    }
    $dir = dirname(__DIR__) . '/cache';
    if (!is_dir($dir)) return;
    foreach (glob($dir . '/*.cache') ?: [] as $f) {
        @unlink($f);
    }
}

/**
 * 分页窗口：返回要渲染的页码列表，用 0 表示省略号。
 * 避免文章量增大时一次性输出上千个 <a> 标签。
 */
function pagination_window(int $current, int $pages, int $edge = 2): array
{
    if ($pages <= 1) return [];
    $current = max(1, min($current, $pages));
    $out = [];

    // 页数少时全部显示
    if ($pages <= 7) {
        return range(1, $pages);
    }

    $out[] = 1;
    $start = max(2, $current - $edge);
    $end   = min($pages - 1, $current + $edge);

    if ($start > 2) $out[] = 0;                 // 左侧省略号
    for ($i = $start; $i <= $end; $i++) $out[] = $i;
    if ($end < $pages - 1) $out[] = 0;          // 右侧省略号

    $out[] = $pages;
    return $out;
}

/**
 * 站点主域名（对外访问地址），用于生成绝对链接。
 * 优先读取 config.php 的 site_url，其次回退到 settings 表（安装后写入），
 * 均无则返回空字符串。
 */
function site_url(): string
{
    static $url = null;
    if ($url !== null) return $url;

    $cfg = $GLOBALS['DB_CONFIG'] ?? [];
    if (!empty($cfg['site_url']) && is_string($cfg['site_url'])) {
        $url = rtrim($cfg['site_url'], '/');
        return $url;
    }
    // 已连库时从 settings 表兜底读取（安装后写入的 site_url）
    $fromDb = '';
    try {
        $fromDb = setting('site_url', '');
    } catch (Throwable $e) {
        $fromDb = '';
    }
    $url = rtrim((string)$fromDb, '/');
    return $url;
}

/**
 * 生成绝对链接：主域名 + 相对路径。
 * 主域名未配置时回退为相对路径，保证不会生成坏链接。
 */
function absolute_url(string $path = ''): string
{
    $domain = site_url();
    if ($domain === '') {
        return base_url() . '/' . ltrim($path, '/');
    }
    return $domain . base_url() . '/' . ltrim($path, '/');
}

/** 生成 URL 友好的 slug（保留中文与字母数字） */
function slugify(string $str): string
{
    $str = preg_replace('/[^\p{L}\p{N}]+/u', '-', trim($str));
    return trim((string)$str, '-');
}

/**
 * 文本长度校验统一入口：合法返回空字符串，超限返回可直接 flash 的提示文案。
 * 按 UTF-8 字符数计算，与 MySQL VARCHAR(n) 的字符语义一致；
 * 后台所有保存分支在写库前调用，避免超长输入抛 PDOException（严格模式 500）或被截断。
 */
function text_len_error(string $value, int $max, string $label): string
{
    return mb_strlen($value, 'UTF-8') > $max ? $label . '不能超过 ' . $max . ' 字。' : '';
}

/**
 * 校验并规范化外链地址：仅放行 http/https，返回带协议的完整地址；
 * 无法识别为合法 http(s) 地址时返回空字符串，供调用方决定是否拒绝。
 */
function validate_url(string $url): string
{
    $url = trim($url);
    if ($url === '') return '';
    if (!preg_match('~^https?://~i', $url)) {
        $url = 'https://' . $url;
    }
    return filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : '';
}

/**
 * 校验并规范化「站点主域名」：仅接受纯域名（协议 + 主机 + 可选端口），
 * 不允许带路径、查询或锚点。返回去尾斜杠后的地址；非法返回空字符串。
 */
function validate_site_domain(string $url): string
{
    $url = trim($url);
    if ($url === '') return '';
    if (!preg_match('~^https?://~i', $url)) return '';
    if (filter_var($url, FILTER_VALIDATE_URL) === false) return '';
    $parts = parse_url($url);
    if ($parts === false) return '';
    if (($parts['scheme'] ?? '') !== 'http' && ($parts['scheme'] ?? '') !== 'https') return '';
    if (empty($parts['host'])) return '';
    if (!empty($parts['path']) && $parts['path'] !== '/') return '';
    if (!empty($parts['query']) || isset($parts['fragment'])) return '';
    return rtrim($url, '/');
}

/**
 * 生成不重复的 slug。表名仅允许内部固定值，禁止传入用户输入。
 * $excludeId 用于编辑时排除自身；$maxLen 对应字段长度，避免超长导致数据库报错。
 */
function unique_slug(string $table, string $base, int $excludeId = 0, int $maxLen = 200): string
{
    $base = slugify($base) ?: ('item-' . date('YmdHis'));
    if ($maxLen > 0) {
        $base = mb_substr($base, 0, $maxLen, 'UTF-8');
    }
    $slug = $base;
    $i = 2;
    while (DB::fetch("SELECT id FROM `$table` WHERE slug = ? AND id <> ? LIMIT 1", [$slug, $excludeId])) {
        $suffix = '-' . $i++;
        $slug = mb_substr($base, 0, max(1, $maxLen - strlen($suffix)), 'UTF-8') . $suffix;
    }
    return $slug;
}

/** 跳转 */
function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

/** 设置闪存消息 */
function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

/** 读取并清空闪存消息 */
function flash_get(): ?array
{
    if (empty($_SESSION['flash'])) return null;
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $f;
}

/**
 * 站点设置读取。
 * 首次调用一次性载入整张 settings 表（约 10 行），后续全部走内存，
 * 避免每读一个键就发一次查询（原来一页要发 8~10 次）。
 */
function setting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (DB::fetchAll("SELECT `key`, `value` FROM settings") as $row) {
                $cache[$row['key']] = $row['value'];
            }
        } catch (Throwable $e) {
            $cache = [];   // 未安装或数据库不可用时降级为默认值
        }
    }
    return array_key_exists($key, $cache) ? (string)$cache[$key] : $default;
}

/**
 * 关于页默认文案（前后台共用同一份，避免默认值不一致）。
 * 正文采用 Markdown 书写：章节用 ## 标题，目录树放入围栏代码块保持等宽；
 * 流程图改用 HTML 结构（.flow / .flow-step），由 CSS 绘制边框与连线，
 * 内容用 <b>/<code>/<br> 标记，避免字符画因中英文宽度不同而错位。
 * 老站点数据库中尚无这些 key 时，后台表单与前台渲染都回退到此处；
 * install.sql 的新装默认数据也与之保持一致。
 */
function about_defaults(): array
{
    return [
        'about_title'   => '关于本站',
        'about_content' => <<<'ABOUT'
本站是一个自建的小站，用原生 PHP 与 MySQL 写成，跑在一台普通虚拟主机上。没有框架，没有构建流程，也没有第三方依赖——把文件传上去就能跑。

## 这里有什么

- **博客** —— 文章按分类和标签归档，支持搜索与评论审核
- **导航** —— 常用站点分类陈列，点击量自动累计
- **站外接入** —— 外部工具凭令牌推送内容，不用登录后台
- **主题** —— 内置三套配色，切换不影响任何数据

## 技术构成

前端采用 `?p=` 查询参数路由，首页就是根路径 `/`。`index.php` 只做两件事：解析路由、取数据，具体展示交给主题层。

目录结构：

```text
├─ index.php            前台入口：?p= 路由与取数据
├─ api.php              站外推送接口
├─ go.php               导航跳转与点击计数
├─ install.php          安装向导（装完删除）
├─ includes/            公共逻辑
│  ├─ db.php            数据库访问
│  ├─ functions.php     公共函数与安全防护
│  ├─ auth.php          登录鉴权
│  └─ theme.php         主题发现与渲染
├─ themes/              模板与样式（_base 兜底）
├─ assets/css/          通用样式
└─ admin/               后台管理
```

公共逻辑都收在 `includes/` 下：`db.php` 管数据库，`functions.php` 放公共函数与安全防护，`auth.php` 管登录鉴权，`theme.php` 负责发现和渲染主题。后台在 `admin/`，所有写操作都走 POST 并校验 CSRF 令牌，密码用 `password_hash` 存储。

样式分三层：`style.css` 管结构与组件，`tokens.css` 定颜色和字体，`theme.css` 做装饰。模板以 `_base` 兜底，主题可以只覆盖想改的那几个文件。

## 站外接入

在后台「站点设置 → 站外接入」生成令牌后，外部工具就能通过 `/api.php` 推送内容。令牌只存哈希，明文仅在生成时显示一次，随时可以撤销。

<div class="flow">
<div class="flow-step"><b>① 后台生成 API 令牌</b><span>明文仅显示一次，库里只存哈希</span></div>
<div class="flow-step"><b>② 外部工具携带令牌</b><span><code>POST /api.php</code>，带 Bearer 令牌</span></div>
<div class="flow-step"><b>③ 令牌校验</b><span>无效 → <code>401</code> 拒绝；有效 → 继续</span></div>
<div class="flow-step"><b>④ 执行动作</b><span><code>ping</code> 连通检测<br><code>catalog</code> 分类与标签<br><code>post.create</code> 发布文章<br><code>link.create</code> 新增网址<br><code>link.batch</code> 批量导入（≤50 条）</span></div>
<div class="flow-step"><b>⑤ 返回结果</b><span>带 <code>client_id</code> 幂等保护，重试不会重复写入</span></div>
</div>

除上面五个动作外，接口还带 `client_id` 幂等保护（网络重试不会重复写入）和结构化审计日志；分类和标签可以直接传名称，不存在时自动创建。

## 安装

1. 把全部文件传到站点根目录
2. 浏览器访问主域名，会自动进入 `install.php`
3. 填写站点地址、数据库信息和管理员账号
4. 点「开始安装」，完成后**删除 `install.php` 与 `install.sql`**
5. 访问 `/admin/login.php` 登录后台

共享主机如果已经分配好数据库，不要勾选「自动创建数据库」，直接填库名即可。手动安装的话：先导入 `install.sql`，把 `includes/config.example.php` 复制成 `config.php` 填好连接信息，再用 `password_hash` 生成管理员密码写进 `users` 表。
ABOUT,
    ];
}

/**
 * 统一正文渲染（文章页与关于页共用同一套解析）。
 *
 * 分流规则，保证「图片文章页行为不变」与「支持标记」两者兼得：
 *   1) 纯 HTML（无 Markdown 语法）：直接输出净化结果，与 post.php 的
 *      sanitize_post_html($content, false) 完全一致，零回归；
 *   2) 含 Markdown 语法：交给 markdown_to_html() 解析，块级 HTML 原样直通，
 *      因此 HTML 与 Markdown 可以混写；
 *   3) 无语法但含制表符/几何符号（老版目录树、流程图纯文本）：聚合为等宽 <pre>，
 *      兼容历史上已入库的旧文案。
 *
 * $decode 语义与 sanitize_post_html 相同：写入时 true，输出时 false。
 * 净化先于解析执行，解析器只生成受控标签，链接地址另经白名单校验。
 */
function render_content(string $raw, bool $decode = true): string
{
    $html = sanitize_post_html($raw, $decode);

    if (md_has_syntax($html)) {
        return markdown_to_html($html);
    }
    if (preg_match('/[\x{2500}-\x{257F}\x{2190}-\x{21FF}\x{25A0}-\x{25FF}]/u', $html)) {
        return md_diagram_blocks($html);
    }
    return $html;
}

/** 内容是否含 Markdown 语法特征（用于决定是否走解析） */
function md_has_syntax(string $s): bool
{
    // 块级：ATX 标题、列表、引用、围栏代码块、水平线
    if (preg_match('/^ {0,3}(?:#{1,6}\s|[-*+]\s|\d+[.)]\s|>\s?|`{3,}|~{3,})/mu', $s)) {
        return true;
    }
    if (preg_match('/^ {0,3}([-*_])(?:\s*\1){2,}\s*$/mu', $s)) {
        return true;
    }
    // 行内：粗体、行内代码、链接/图片
    if (preg_match('/\*\*[^\s*][^*]*\*\*/u', $s)) {
        return true;
    }
    if (preg_match('/(?<!`)`[^`\n]+`(?!`)/u', $s)) {
        return true;
    }
    if (preg_match('/!?\[[^\]\n]*\]\([^()\n]+\)/u', $s)) {
        return true;
    }
    return false;
}

/**
 * Markdown → HTML：零依赖的最小可用子集。
 * 支持：围栏代码块、ATX 标题、水平线、引用、有序/无序列表、段落，
 * 以及行内 粗体/斜体/删除线/行内代码/链接/图片。
 * 块级 HTML（行首即为 h1-6/p/div/ul/pre/table 等）原样直通，不转义。
 */
function markdown_to_html(string $md): string
{
    $md   = str_replace(["\r\n", "\r"], "\n", $md);
    $src  = explode("\n", $md);
    $n    = count($src);
    $codes = [];
    $lines = [];

    // 第一遍：抽出围栏代码块，替换为占位符，避免内部语法被二次解析
    for ($i = 0; $i < $n; $i++) {
        $line = $src[$i];
        if (preg_match('/^ {0,3}(`{3,}|~{3,})[ \t]*([^\s`]*)[ \t]*$/', $line, $m)) {
            $fence = $m[1];
            $fChar = $fence[0];
            $fLen  = strlen($fence);
            $lang  = preg_replace('/[^\w+#.-]/', '', $m[2]);
            $body  = [];
            $i++;
            while ($i < $n) {
                $t = trim($src[$i]);
                if ($t !== '' && $t[0] === $fChar
                    && strspn($t, $fChar) === strlen($t) && strlen($t) >= $fLen) {
                    break;
                }
                $body[] = $src[$i];
                $i++;
            }
            // 去掉代码块首尾的空行，避免 <pre> 内出现多余空行
            while ($body !== [] && trim($body[0]) === '')     array_shift($body);
            while ($body !== [] && trim($body[count($body) - 1]) === '') array_pop($body);

            $key = "\x02B" . count($codes) . "\x03";
            $codes[$key] = '<pre class="md-code"><code'
                . ($lang !== '' ? ' class="language-' . e($lang) . '"' : '')
                . '>' . e(implode("\n", $body)) . '</code></pre>';
            $lines[] = $key;
        } else {
            $lines[] = $line;
        }
    }

    $n    = count($lines);
    $out  = [];
    $i    = 0;

    while ($i < $n) {
        $line = $lines[$i];
        $t    = trim($line);

        if ($t === '') { $i++; continue; }

        // 代码块占位符：整块输出，不包 <p>
        if (isset($codes[$t])) { $out[] = $codes[$t]; $i++; continue; }

        // 块级 HTML：原样直通到空行
        if (preg_match('/^ {0,3}<(?:address|article|aside|blockquote|details|div|dl|fieldset|figcaption|figure|footer|form|h[1-6]|header|hr|main|nav|ol|p|pre|section|table|ul)\b/i', $line)) {
            $buf = [];
            while ($i < $n && trim($lines[$i]) !== '') { $buf[] = $lines[$i]; $i++; }
            $out[] = implode("\n", $buf);
            continue;
        }

        // ATX 标题
        if (preg_match('/^ {0,3}(#{1,6})\s+(.*?)\s*#*\s*$/u', $line, $m)) {
            $lv   = strlen($m[1]);
            $out[] = '<h' . $lv . '>' . md_inline($m[2]) . '</h' . $lv . '>';
            $i++; continue;
        }

        // 水平线
        if (preg_match('/^ {0,3}([-*_])(?:\s*\1){2,}\s*$/u', $line)) {
            $out[] = '<hr>';
            $i++; continue;
        }

        // 引用（内部递归解析）
        if (preg_match('/^ {0,3}>\s?/', $line)) {
            $buf = [];
            while ($i < $n && preg_match('/^ {0,3}>\s?(.*)$/u', $lines[$i], $m)) {
                $buf[] = $m[1];
                $i++;
            }
            $out[] = '<blockquote>' . markdown_to_html(implode("\n", $buf)) . '</blockquote>';
            continue;
        }

        // 无序列表
        if (preg_match('/^ {0,3}[-*+]\s+(.*)$/u', $line)) {
            $items = [];
            while ($i < $n && preg_match('/^ {0,3}[-*+]\s+(.*)$/u', $lines[$i], $m)) {
                $items[] = '<li>' . md_inline($m[1]) . '</li>';
                $i++;
            }
            $out[] = '<ul>' . implode('', $items) . '</ul>';
            continue;
        }

        // 有序列表（保留起始序号）
        if (preg_match('/^ {0,3}(\d+)[.)]\s+(.*)$/u', $line, $m)) {
            $start = (int)$m[1];
            $items = [];
            while ($i < $n && preg_match('/^ {0,3}\d+[.)]\s+(.*)$/u', $lines[$i], $mm)) {
                $items[] = '<li>' . md_inline($mm[1]) . '</li>';
                $i++;
            }
            $out[] = '<ol' . ($start > 1 ? ' start="' . $start . '"' : '') . '>' . implode('', $items) . '</ol>';
            continue;
        }

        // 段落：连续非空且非块级起始的行，行内解析后以 <br> 连接（中文习惯：单换行即换行）
        $buf = [$line];
        $i++;
        while ($i < $n && trim($lines[$i]) !== '' && !md_is_block_start($lines[$i], $codes)) {
            $buf[] = $lines[$i];
            $i++;
        }
        $out[] = '<p>' . implode('<br>', array_map('md_inline', $buf)) . '</p>';
    }

    return implode("\n", $out);
}

/** 该行是否块级语法起始（用于中断段落） */
function md_is_block_start(string $line, array $codes): bool
{
    $t = trim($line);
    if ($t === '') return true;
    if (isset($codes[$t])) return true;

    return (bool)preg_match('/^ {0,3}(?:#{1,6}\s|[-*+]\s|\d+[.)]\s|>|`{3,}|~{3,})/u', $line)
        || (bool)preg_match('/^ {0,3}([-*_])(?:\s*\1){2,}\s*$/u', $line)
        || (bool)preg_match('/^ {0,3}<(?:address|article|aside|blockquote|div|dl|figure|footer|form|h[1-6]|header|hr|main|nav|ol|p|pre|section|table|ul)\b/i', $line);
}

/** 行内标记解析：代码/链接先占位保护，再处理强调，最后回填 */
function md_inline(string $s): string
{
    $tokens = [];

    // 行内代码
    $s = preg_replace_callback('/`([^`\n]+)`/u', static function (array $m) use (&$tokens): string {
        $k = "\x02I" . count($tokens) . "\x03";
        $tokens[$k] = '<code>' . e($m[1]) . '</code>';
        return $k;
    }, $s);

    // 图片（URL 内不允许裸括号，与 CommonMark 一致，避免 (…) 被截断）
    $s = preg_replace_callback(
        '/!\[([^\]\n]*)\]\(([^()\s]+)(?:\s+&quot;([^&]*?)&quot;|\s+"([^"\n]*)")?\)/u',
        static function (array $m): string {
            $url = md_safe_url($m[2]);
            if ($url === '') return $m[1];
            $title = ($m[3] ?? '') !== '' ? $m[3] : ($m[4] ?? '');
            return '<img src="' . e($url) . '" alt="' . e($m[1]) . '"'
                . ($title !== '' ? ' title="' . e($title) . '"' : '') . '>';
        },
        $s
    );

    // 链接
    $s = preg_replace_callback(
        '/\[([^\]\n]+)\]\(([^()\s]+)(?:\s+&quot;([^&]*?)&quot;|\s+"([^"\n]*)")?\)/u',
        static function (array $m): string {
            $url = md_safe_url($m[2]);
            if ($url === '') return $m[1];
            $title = ($m[3] ?? '') !== '' ? $m[3] : ($m[4] ?? '');
            return '<a href="' . e($url) . '"'
                . ($title !== '' ? ' title="' . e($title) . '"' : '')
                . '>' . $m[1] . '</a>';
        },
        $s
    );

    // 强调（先粗体后斜体，避免 * 与 ** 相互干扰）
    $s = preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/su', '<strong>$1</strong>', $s);
    $s = preg_replace('/(?<!\*)\*(?!\*)(?=\S)(.+?)(?<=\S)(?<!\*)\*(?!\*)/su', '<em>$1</em>', $s);
    $s = preg_replace('/~~(?=\S)(.+?)(?<=\S)~~/su', '<del>$1</del>', $s);

    if ($tokens !== []) {
        $s = strtr($s, $tokens);
    }
    return $s;
}

/** 链接地址白名单：拒绝 javascript:/data: 等危险协议，放行 http(s)/mailto/tel 与相对路径 */
function md_safe_url(string $url): string
{
    // 先剥离全部空白与控制字符：防止 "java\nscript:" 这类换行混淆绕过协议判断
    $url = preg_replace('/[\x00-\x20\x7F]+/u', '', trim($url));
    if ($url === '') return '';
    if (preg_match('/^[a-z][a-z0-9+.\-]*:/i', $url)) {
        return preg_match('/^(?:https?|mailto|tel):/i', $url) ? $url : '';
    }
    // 无协议的相对路径 / 锚点
    return $url;
}

/**
 * 兼容层：把无 Markdown 语法、但含目录树或流程图的旧纯文本内容，
 * 按空行分块聚合为等宽 <pre>（块内含绘图字符即整块按 pre 渲染）。
 */
function md_diagram_blocks(string $text): string
{
    $lines = preg_split('/\R/u', $text) ?: [];
    $hasDiagram = static function (array $block): bool {
        foreach ($block as $line) {
            if (preg_match('/[\x{2500}-\x{257F}\x{2190}-\x{21FF}\x{25A0}-\x{25FF}]/u', $line)) {
                return true;
            }
        }
        return false;
    };

    $html  = '';
    $block = [];
    $flush = static function () use (&$block, &$html, $hasDiagram): void {
        if ($block === []) return;
        $joined = implode("\n", $block);
        $html  .= $hasDiagram($block)
            ? '<pre class="about-tree"><code>' . e($joined) . '</code></pre>'
            : '<p>' . nl2br(e($joined)) . '</p>';
        $block = [];
    };

    foreach ($lines as $line) {
        if (trim($line) === '') { $flush(); continue; }
        $block[] = rtrim($line);
    }
    $flush();

    return $html;
}

/** 向后兼容：旧调用点（关于页曾直接调用此函数） */
function render_about_content(string $text): string
{
    return render_content($text, false);
}

/** 分页信息 */
function paginate(int $total, int $perPage, int $current): array
{
    $pages = max(1, (int)ceil($total / $perPage));
    $current = max(1, min($current, $pages));
    return [
        'total'   => $total,
        'pages'   => $pages,
        'current' => $current,
        'offset'  => ($current - 1) * $perPage,
        'perPage' => $perPage,
    ];
}

/** 相对时间 */
function time_ago(string $datetime): string
{
    $ts = strtotime($datetime);
    if ($ts === false) return '';
    $diff = time() - $ts;
    if ($diff < 60)    return '刚刚';
    if ($diff < 3600)  return floor($diff / 60) . ' 分钟前';
    if ($diff < 86400) return floor($diff / 3600) . ' 小时前';
    if ($diff < 2592000) return floor($diff / 86400) . ' 天前';
    return date('Y-m-d', $ts);
}

/** 截取摘要 */
function excerpt(string $html, int $len = 160): string
{
    $text = trim(preg_replace('/\s+/', ' ', strip_tags($html)));
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return mb_substr($text, 0, $len, 'UTF-8') . (mb_strlen($text, 'UTF-8') > $len ? '…' : '');
}

/**
 * 正文净化：白名单重建（标签 / 属性 / URL 协议三重白名单）。
 *
 * 旧实现是正则黑名单，已被验证可绕过（引号后无空白的事件属性
 * <img src="x"onerror=...>、协议词内嵌 Tab 的 java&#9;script: 等），
 * 因此改为逐标签解析后只输出白名单内的标签与属性，其余一律丢弃：
 *   - script/style/iframe/svg/math/form 等危险标签连同内容整块移除；
 *   - 未知标签只去掉标签本身、保留文字（unwrap）；
 *   - on* 事件、style 等属性不在白名单内，天然被剥除；
 *   - href/src/cite 先剥除全部控制字符再判协议，只放行
 *     http(s)（链接另加 mailto/tel）与相对地址，拒绝协议相对地址。
 *
 * 文本节点原样保留（Markdown 的 > 引用、## 标题等语法不受影响，
 * render_content 在净化之后再做 Markdown 解析）；无法解析为标签的
 * 裸 "<" 转义为 &lt;。未闭合的白名单标签在结尾自动补齐。
 *
 * $decode=true（写入时）先还原 HTML 实体，避免实体编码绕过；
 * $decode=false（输出时）不解码文本，避免把读者手写的 &lt;div&gt;
 * 代码示例变成真标签。属性值始终做实体解码后再校验与转义输出。
 */
function sanitize_post_html(string $html, bool $decode = true): string
{
    if ($decode) {
        $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    // 标签 => 该标签额外允许的属性（全局属性 class/id/title 另行放行）
    $allowed = [
        'a' => ['href', 'target', 'rel'], 'abbr' => [], 'b' => [],
        'blockquote' => ['cite'], 'br' => [], 'cite' => [], 'code' => [],
        'dd' => [], 'del' => ['datetime'], 'details' => ['open'],
        'div' => [], 'dl' => [], 'dt' => [], 'em' => [],
        'figcaption' => [], 'figure' => [], 'h1' => [], 'h2' => [],
        'h3' => [], 'h4' => [], 'h5' => [], 'h6' => [], 'hr' => [],
        'i' => [], 'img' => ['src', 'alt', 'width', 'height', 'loading', 'decoding'],
        'ins' => ['datetime'], 'kbd' => [], 'li' => ['value'], 'mark' => [],
        'ol' => ['start'], 'p' => [], 'pre' => [], 'q' => ['cite'],
        's' => [], 'small' => [], 'span' => [], 'strong' => [],
        'sub' => [], 'summary' => [], 'sup' => [],
        'table' => [], 'tbody' => [], 'td' => ['colspan', 'rowspan'],
        'tfoot' => [], 'th' => ['colspan', 'rowspan', 'scope'],
        'thead' => [], 'time' => ['datetime'], 'tr' => [], 'u' => [],
        'ul' => [],
    ];
    // 连同内容整块移除的标签（脚本、样式、表单、嵌入与外来内容）
    $dropContent = array_flip([
        'script', 'style', 'iframe', 'svg', 'math', 'object', 'embed',
        'form', 'textarea', 'select', 'button', 'noscript', 'template',
        'title', 'head', 'audio', 'video', 'canvas', 'map', 'applet',
        'frameset', 'frame', 'link', 'meta', 'base', 'input', 'source',
        'track', 'area', 'option',
    ]);
    $void = ['br' => true, 'hr' => true, 'img' => true];
    // 危险标签中的空元素：只丢标签本身，不能去找不存在的闭合标签而吞掉后文
    $dropVoid = array_flip(['meta', 'link', 'base', 'input', 'source', 'track', 'area', 'frame', 'embed']);

    $out = '';
    $stack = [];
    $pos = 0;
    $len = strlen($html);

    while ($pos < $len) {
        $lt = strpos($html, '<', $pos);
        if ($lt === false) {
            $out .= substr($html, $pos);
            break;
        }
        $out .= substr($html, $pos, $lt - $pos);

        // 注释 / 声明 / 处理指令：整段丢弃
        if (substr($html, $lt, 4) === '<!--') {
            $end = strpos($html, '-->', $lt + 4);
            $pos = $end === false ? $len : $end + 3;
            continue;
        }
        if (substr($html, $lt, 2) === '<!' || substr($html, $lt, 2) === '<?') {
            $end = strpos($html, '>', $lt + 2);
            $pos = $end === false ? $len : $end + 1;
            continue;
        }

        // 解析标签头：</name 或 <name（允许 < name、<img/src=.. 等浏览器容错写法）
        if (!preg_match('/\G<(\/?)([a-zA-Z][a-zA-Z0-9-]*)/', $html, $m, 0, $lt)) {
            $out .= '&lt;';
            $pos = $lt + 1;
            continue;
        }
        $closing = $m[1] === '/';
        $tag = strtolower($m[2]);
        $i = $lt + strlen($m[0]);

        // 解析属性，直到 >（尊重引号；属性间可以没有空白、可以用 / 分隔）
        $attrs = [];
        $selfClosing = false;
        $tagEnd = -1;
        while ($i < $len) {
            $ch = $html[$i];
            if ($ch === '>') { $tagEnd = $i; break; }
            if ($ch === '/' && $i + 1 < $len && $html[$i + 1] === '>') {
                $selfClosing = true;
                $tagEnd = $i + 1;
                break;
            }
            if (ctype_space($ch) || $ch === '/') { $i++; continue; }
            if (!preg_match('/\G[^\s\/>=]+/', $html, $am, 0, $i)) { $i++; continue; }
            $name = strtolower($am[0]);
            $i += strlen($am[0]);
            while ($i < $len && ctype_space($html[$i])) $i++;
            $value = '';
            if ($i < $len && $html[$i] === '=') {
                $i++;
                while ($i < $len && ctype_space($html[$i])) $i++;
                if ($i < $len && ($html[$i] === '"' || $html[$i] === "'")) {
                    $quote = $html[$i];
                    $close = strpos($html, $quote, $i + 1);
                    if ($close === false) { $i = $len; break; }
                    $value = substr($html, $i + 1, $close - $i - 1);
                    $i = $close + 1;
                } elseif (preg_match('/\G[^\s>]*/', $html, $vm, 0, $i)) {
                    $value = $vm[0];
                    $i += strlen($vm[0]);
                }
            }
            if (!array_key_exists($name, $attrs)) {
                $attrs[$name] = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }
        if ($tagEnd === -1) {           // 标签未闭合：按文本处理
            $out .= '&lt;';
            $pos = $lt + 1;
            continue;
        }
        $pos = $tagEnd + 1;

        if ($closing) {
            if (isset($allowed[$tag]) && !isset($void[$tag])) {
                $idx = array_search($tag, $stack, true);
                if ($idx !== false) {
                    while (count($stack) > $idx) {
                        $out .= '</' . array_pop($stack) . '>';
                    }
                }
            }
            continue;
        }

        if (isset($dropContent[$tag])) {
            if (!$selfClosing && !isset($dropVoid[$tag])) {
                // 跳到匹配的闭合标签（同名嵌套计数）
                $depth = 1;
                while ($pos < $len && preg_match('/<(\/?)' . preg_quote($tag, '/') . '\b[^>]*>/i', $html, $dm, PREG_OFFSET_CAPTURE, $pos)) {
                    $depth += $dm[1][0] === '/' ? -1 : 1;
                    $pos = $dm[0][1] + strlen($dm[0][0]);
                    if ($depth === 0) break;
                }
                if ($depth > 0) $pos = $len;
            }
            continue;
        }

        if (!isset($allowed[$tag])) {
            continue;                   // 未知标签：unwrap，保留内部文字
        }

        $out .= sanitize_build_tag($tag, $attrs, $allowed[$tag], $stack, $selfClosing, isset($void[$tag]));
    }

    while ($stack !== []) {
        $out .= '</' . array_pop($stack) . '>';
    }
    return $out;
}

/** 按白名单重建一个开始标签；img 无合法 src 时整标签丢弃 */
function sanitize_build_tag(string $tag, array $attrs, array $extraAttrs, array &$stack, bool $selfClosing, bool $isVoid): string
{
    $keep = [];
    foreach (['class', 'id', 'title'] as $name) {
        if (!isset($attrs[$name])) continue;
        $value = trim($attrs[$name]);
        if ($value === '') continue;
        if (($name === 'class' || $name === 'id') && !preg_match('/^[A-Za-z0-9 _-]+$/', $value)) continue;
        $keep[$name] = $value;
    }
    foreach ($extraAttrs as $name) {
        if (!isset($attrs[$name])) continue;
        $value = trim($attrs[$name]);
        switch ($name) {
            case 'href':
                $value = sanitize_url_attr($value, true);
                break;
            case 'src':
            case 'cite':
                $value = sanitize_url_attr($value, false);
                break;
            case 'target':
                $value = in_array($value, ['_blank', '_self'], true) ? $value : '';
                break;
            case 'rel':
                $tokens = array_intersect(
                    preg_split('/\s+/', strtolower($value)) ?: [],
                    ['noopener', 'noreferrer', 'nofollow', 'ugc', 'sponsored']
                );
                $value = implode(' ', $tokens);
                break;
            case 'width':
            case 'height':
                $value = preg_match('/^\d{1,5}%?$/', $value) ? $value : '';
                break;
            case 'colspan':
            case 'rowspan':
                $value = preg_match('/^\d{1,3}$/', $value) ? $value : '';
                break;
            case 'start':
            case 'value':
                $value = preg_match('/^-?\d{1,9}$/', $value) ? $value : '';
                break;
            case 'scope':
                $value = in_array($value, ['row', 'col', 'rowgroup', 'colgroup'], true) ? $value : '';
                break;
            case 'loading':
                $value = in_array($value, ['lazy', 'eager'], true) ? $value : '';
                break;
            case 'decoding':
                $value = in_array($value, ['async', 'sync', 'auto'], true) ? $value : '';
                break;
            case 'datetime':
                $value = preg_match('/^[0-9TtZz:.\-+ ]+$/', $value) ? $value : '';
                break;
            case 'open':
                $value = 'open';
                break;
        }
        if ($value !== '') $keep[$name] = $value;
    }

    if ($tag === 'img' && empty($keep['src'])) return '';
    if ($tag === 'a' && ($keep['target'] ?? '') === '_blank') {
        $rel = array_filter(explode(' ', $keep['rel'] ?? ''));
        $keep['rel'] = implode(' ', array_unique(array_merge($rel, ['noopener', 'noreferrer'])));
    }
    if ($tag === 'img') {
        $keep['alt'] = $keep['alt'] ?? '';
        $keep['loading'] = $keep['loading'] ?? 'lazy';
        $keep['decoding'] = $keep['decoding'] ?? 'async';
    }

    $html = '<' . $tag;
    foreach ($keep as $name => $value) {
        $html .= $name === 'open' ? ' open' : ' ' . $name . '="' . e($value) . '"';
    }
    $html .= '>';

    if ($isVoid) return $html;
    if ($selfClosing) return $html . '</' . $tag . '>';
    $stack[] = $tag;
    return $html;
}

/** URL 属性校验：剥控制字符后判协议，只放行 http(s)/mailto/tel 与相对地址 */
function sanitize_url_attr(string $url, bool $isHref): string
{
    $url = preg_replace('/[\x00-\x20\x7F]+/u', '', trim($url)) ?? '';
    if ($url === '' || str_starts_with($url, '//')) return '';
    if (preg_match('/^[a-z][a-z0-9+.\-]*:/i', $url)) {
        $pattern = $isHref ? '/^(?:https?|mailto|tel):/i' : '/^https?:/i';
        return preg_match($pattern, $url) ? $url : '';
    }
    return $url;
}

/** CSRF 令牌：生成 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** CSRF 令牌：校验 */
function csrf_check(?string $token = null): bool
{
    $token = $token ?? (is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '');
    return !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/** 分页链接（保留当前路由参数） */
function page_link(int $page): string
{
    global $p;
    $params = ['page' => $page];
    if ($p === 'category' || $p === 'tag') $params['id'] = (int)($_GET['id'] ?? 0);
    if ($p === 'search') {
        $q = $_GET['q'] ?? '';
        $params['q'] = is_string($q) ? $q : '';
    }
    return url($p, $params);
}

/**
 * 侧边栏数据（缓存 60 秒，避免每页固定 4 次查询）。
 * 渲染交给主题模板 partials/sidebar.php。
 */
function sidebar_data(): array
{
    $build = function () {
        return [
            'cats' => DB::fetchAll(
                "SELECT c.*, COALESCE(pc.cnt, 0) AS cnt
                 FROM categories c
                 LEFT JOIN (SELECT category_id, COUNT(*) AS cnt FROM posts WHERE status = 1 GROUP BY category_id) pc
                        ON pc.category_id = c.id
                 ORDER BY c.sort_order, c.id"
            ),
            // 标签计数只算已发布文章，与分类计数口径一致（草稿不进标签云）
            'tags' => DB::fetchAll(
                "SELECT t.*, COUNT(p.id) AS cnt FROM tags t
                 LEFT JOIN post_tags pt ON pt.tag_id = t.id
                 LEFT JOIN posts p ON p.id = pt.post_id AND p.status = 1
                 GROUP BY t.id HAVING cnt > 0 ORDER BY cnt DESC LIMIT 20"
            ),
            'hot'  => DB::fetchAll("SELECT id,title,slug,views FROM posts WHERE status=1 ORDER BY views DESC LIMIT 5"),
            'links'=> DB::fetchAll("SELECT id,name,url,icon FROM nav_links WHERE status = 1 ORDER BY clicks DESC LIMIT 8"),
            'recent_comments' => DB::fetchAll(
                "SELECT c.author, c.content, c.created_at, p.title AS post_title, p.slug AS post_slug
                 FROM comments c JOIN posts p ON p.id = c.post_id AND p.status = 1
                 WHERE c.status = 1 ORDER BY c.created_at DESC, c.id DESC LIMIT 5"
            ),
            'stats' => [
                'posts' => (int)(DB::fetch("SELECT COUNT(*) c FROM posts WHERE status = 1")['c'] ?? 0),
                'links' => (int)(DB::fetch("SELECT COUNT(*) c FROM nav_links WHERE status = 1")['c'] ?? 0),
                'cats'  => (int)(DB::fetch("SELECT COUNT(*) c FROM categories")['c'] ?? 0),
                'tags'  => (int)(DB::fetch("SELECT COUNT(*) c FROM tags")['c'] ?? 0),
            ],
        ];
    };
    $data = cache_remember('sidebar:v4', 60, $build);
    // 防御缓存被污染为非数组标量导致 :array 返回类型 TypeError，命中脏值时现场重算
    return is_array($data) ? $data : $build();
}

/** 侧边栏渲染（保留旧函数名以兼容；实际输出在主题模板中） */
function render_sidebar(): void
{
    if (function_exists('theme_view')) {
        theme_view('partials/sidebar');
    }
}
