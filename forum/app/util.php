<?php
declare(strict_types=1);

const COOKIE_NAME = 'lc_token';

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function json_ok(array $data = []): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true] + $data, JSON_UNESCAPED_UNICODE);
    exit;
}

function json_err(string $msg, int $code = 400): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'msg' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

function post_str(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function client_ip(): string
{
    return (string)($_SERVER['REMOTE_ADDR'] ?? '');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_check(): void
{
    $t = (string)($_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? ''));
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $t)) {
        json_err('会话已过期，刷新页面再试', 419);
    }
}

/* ---------- 登录态 ---------- */

function current_user(): ?array
{
    static $cached = false;
    static $user = null;
    if ($cached) {
        return $user;
    }
    $cached = true;
    $token = $_COOKIE[COOKIE_NAME] ?? '';
    if (strlen($token) !== 64) {
        return $user = null;
    }
    $row = one(
        'SELECT s.user_id, s.expire_at, u.* FROM sessions s JOIN users u ON u.id = s.user_id WHERE s.token = ?',
        [$token]
    );
    if (!$row || strtotime($row['expire_at']) < time()) {
        return $user = null;
    }
    return $user = $row;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        json_err('请先登录', 401);
    }
    if ($u['status'] === 'banned') {
        json_err('账号已被封禁', 403);
    }
    return $u;
}

/** 发言类操作（发帖 / 评论）额外校验：禁言用户可登录浏览，但不能发言 */
function require_active(array $u): void
{
    if (($u['status'] ?? '') === 'muted') {
        json_err('账号已被禁言，暂时不能发言', 403);
    }
}

function login_user(int $userId): void
{
    $token = bin2hex(random_bytes(32));
    q('INSERT INTO sessions (token, user_id, expire_at, ip, ua, created_at) VALUES (?,?,?,?,?,?)', [
        $token,
        $userId,
        date('Y-m-d H:i:s', time() + 86400 * 30),
        client_ip(),
        substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        now_str(),
    ]);
    setcookie(COOKIE_NAME, $token, [
        'expires'  => time() + 86400 * 30,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    q('UPDATE users SET last_login = ? WHERE id = ?', [now_str(), $userId]);
    q("DELETE FROM sessions WHERE expire_at < datetime('now','localtime')");
}

function logout_user(): void
{
    $token = $_COOKIE[COOKIE_NAME] ?? '';
    if ($token !== '') {
        q('DELETE FROM sessions WHERE token = ?', [$token]);
    }
    setcookie(COOKIE_NAME, '', ['expires' => time() - 3600, 'path' => '/']);
}

/* ---------- 内容审核 ---------- */

function hits_spam(string $text): bool
{
    foreach (SPAM_WORDS as $w) {
        if ($w !== '' && mb_stripos($text, $w) !== false) {
            return true;
        }
    }
    return false;
}

function is_admin(?array $u): bool
{
    return $u !== null && ($u['role'] ?? '') === 'admin';
}

/* ---------- UID（11 位数字，可自定义、不可重复） ---------- */

/** UID：4-20 位，只能字母 / 数字 / 下划线 / 中划线，且必须含至少一个字母或数字 */
function is_valid_uid(string $uid): bool
{
    if (!preg_match('/^[A-Za-z0-9_-]{4,20}$/', $uid)) {
        return false;
    }
    return (bool)preg_match('/[A-Za-z0-9]/', $uid);
}

/** 生成一个未被占用的 11 位 UID */
function gen_uid(): string
{
    for ($i = 0; $i < 200; $i++) {
        $head = (string)random_int(1, 9);
        $tail = '';
        for ($j = 0; $j < 10; $j++) {
            $tail .= (string)random_int(0, 9);
        }
        $uid = $head . $tail;
        if (!one('SELECT id FROM users WHERE uid = ?', [$uid])) {
            return $uid;
        }
    }
    // 极端情况兜底：用时间戳后段补足
    return substr((string)time() . (string)random_int(100000, 999999), 0, 11);
}

function uid_taken(string $uid, int $exceptUserId = 0): bool
{
    $row = one('SELECT id FROM users WHERE LOWER(uid) = LOWER(?)', [$uid]);
    return $row && (int)$row['id'] !== $exceptUserId;
}

/* ---------- 等级：按活跃度自动增长 ---------- */

/** 发帖 +5 / 评论 +2 / 收到点赞 +3 */
function add_score(int $userId, int $delta): void
{
    if ($delta === 0) {
        return;
    }
    q('UPDATE users SET score = MAX(0, COALESCE(score, 0) + ?) WHERE id = ?', [$delta, $userId]);
}

/** 由积分换算等级（1~10），不需要管理员手动调 */
function level_of(int $score): int
{
    $lv = 1;
    foreach (LEVEL_MIN_SCORE as $i => $need) {
        if ($score >= $need) {
            $lv = $i + 1;
        }
    }
    return $lv;
}

/** 实际等级：官方手动锁定优先，否则按活跃积分自动算 */
function level_of_user(array $u): int
{
    if (!empty($u['level_lock'])) {
        return max(1, min(10, (int)$u['level_lock']));
    }
    return level_of((int)($u['score'] ?? 0));
}

function is_level_custom(array $u): bool
{
    return !empty($u['level_lock']);
}

function level_html(array $u): string
{
    $lv = level_of_user($u);
    $custom = is_level_custom($u);
    return '<span class="lv lv-' . $lv . ($custom ? ' lv-custom' : '')
        . '" title="' . ($custom ? '官方设定等级' : '活跃等级（自动）') . '">Lv' . $lv . '</span>';
}

/** 认证颜色：只认 红 / 黄 / 蓝 三色（也兼容填 #RRGGBB） */
function badge_color_hex(?string $c): string
{
    $map = ['red' => '#ff3b4e', 'yellow' => '#ffb020', 'blue' => '#3d8bff'];
    $c = strtolower(trim((string)$c));
    if ($c !== '' && isset($map[$c])) {
        return $map[$c];
    }
    if ($c !== '' && preg_match('/^#[0-9a-f]{6}$/', $c)) {
        return $c;
    }
    return $map['blue'];
}

/** 自定义官方认证：实心圆 + 白色对勾，后面跟认证名称，如「凌云官方认证」 */
function badge_html(?array $u): string
{
    if (!$u || empty($u['badge_name'])) {
        return '';
    }
    /* 圆内白勾用内联 SVG 画，坐标系 13×13，几何居中，不依赖字体也不用手调偏移 */
    return '<span class="auth-badge" style="--bc:' . badge_color_hex($u['badge_color'] ?? '') . '" title="' . e($u['badge_name']) . '">'
        . '<i class="ck"><svg viewBox="0 0 13 13" aria-hidden="true">'
        . '<path d="M3.6 6.7 L5.9 9.0 L9.4 4.3" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>'
        . '</svg></i>' . e($u['badge_name']) . '</span>';
}

/* ---------- 展示辅助 ---------- */

function time_ago(string $dt): string
{
    $t = strtotime($dt);
    if (!$t) {
        return '';
    }
    $d = time() - $t;
    if ($d < 60)    return '刚刚';
    if ($d < 3600)  return intdiv($d, 60) . ' 分钟前';
    if ($d < 86400) return intdiv($d, 3600) . ' 小时前';
    if ($d < 86400 * 7) return intdiv($d, 86400) . ' 天前';
    return date('Y-m-d', $t);
}

function avatar_color(int $userId): string
{
    $palette = ['#ff2d55', '#ff7a45', '#ffc53d', '#36cfc9', '#40a9ff', '#9254de', '#f759ab', '#73d13d'];
    return $palette[$userId % count($palette)];
}

/** 有上传图就用图，没有就首字色块 */
function avatar_html(array $u, int $size = 40): string
{
    if (!empty($u['avatar'])) {
        return sprintf('<img class="avatar" src="%s" alt="" style="width:%dpx;height:%dpx">',
            e($u['avatar']), $size, $size);
    }
    $name = mb_substr((string)($u['nickname'] ?: ('用户' . ($u['uid'] ?? $u['id']))), 0, 1);
    $color = avatar_color((int)($u['id'] ?? 0));
    return sprintf('<span class="avatar avatar-letter" style="width:%dpx;height:%dpx;background:%s;font-size:%dpx">%s</span>',
        $size, $size, $color, (int)($size * 0.45), e($name));
}

function excerpt(string $text, int $len = 90): string
{
    $text = preg_replace('/\s+/u', ' ', strip_tags($text));
    return mb_strlen($text) > $len ? mb_substr($text, 0, $len) . '…' : $text;
}

function board_name(int $id): string
{
    static $cache = [];
    if (!isset($cache[$id])) {
        $b = one('SELECT name FROM boards WHERE id = ?', [$id]);
        $cache[$id] = $b['name'] ?? '综合讨论';
    }
    return $cache[$id];
}

/* ---------- 登录账号 / 设备 / 地点 ---------- */

/** 按 UID(11位) / 手机号 / 邮箱 查用户 */
function find_user_by_account(string $acc): ?array
{
    $acc = trim($acc);
    if ($acc === '') {
        return null;
    }
    if (preg_match('/^[A-Za-z0-9_-]{4,20}$/', $acc)) {
        $u = one('SELECT * FROM users WHERE LOWER(uid) = LOWER(?)', [$acc]);
        if ($u) {
            return $u;
        }
    }
    if (strpos($acc, '@') !== false) {
        return one('SELECT * FROM users WHERE LOWER(email) = LOWER(?)', [$acc]);
    }
    if (preg_match('/^1[3-9]\d{9}$/', $acc)) {
        $u = one('SELECT * FROM users WHERE phone = ?', [$acc]);
        if ($u) {
            return $u;
        }
    }
    return null;
}

/** 账号打码：XXXX****XXXX */
function mask_account(string $acc): string
{
    if ($acc === '') {
        return '未知账号';
    }
    $len = mb_strlen($acc);
    if ($len <= 3) {
        return mb_substr($acc, 0, 1) . '****';
    }
    if (strpos($acc, '@') !== false) {
        [$name, $domain] = explode('@', $acc, 2);
        $n = mb_strlen($name);
        $head = mb_substr($name, 0, min(3, $n));
        $tail = $n > 4 ? mb_substr($name, -2) : '';
        return $head . '****' . $tail . '@' . $domain;
    }
    return mb_substr($acc, 0, 3) . '****' . mb_substr($acc, -3);
}

/** 从 UA 粗略解析：系统 · 型号 · 浏览器 */
function ua_device(): string
{
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    if ($ua === '') {
        return '未知设备';
    }

    $sys = '未知系统';
    if (stripos($ua, 'iPhone') !== false) {
        $sys = 'iOS · iPhone';
    } elseif (stripos($ua, 'iPad') !== false) {
        $sys = 'iPadOS · iPad';
    } elseif (stripos($ua, 'Android') !== false) {
        $sys = 'Android';
        if (preg_match('/;\s([^;()]+)\sBuild/', $ua, $m)) {
            $sys .= ' · ' . trim($m[1]);
        } elseif (preg_match('/Android\s[0-9.]+;\s([^;)]+)/', $ua, $m)) {
            $sys .= ' · ' . trim($m[1]);
        }
    } elseif (stripos($ua, 'Windows') !== false) {
        $sys = 'Windows';
    } elseif (stripos($ua, 'Mac OS X') !== false) {
        $sys = 'macOS';
    } elseif (stripos($ua, 'HarmonyOS') !== false || stripos($ua, 'OpenHarmony') !== false) {
        $sys = 'HarmonyOS';
    } elseif (stripos($ua, 'Linux') !== false) {
        $sys = 'Linux';
    }

    $app = '浏览器';
    if (stripos($ua, 'MicroMessenger') !== false) {
        $app = '微信内置浏览器';
    } elseif (stripos($ua, 'Doubao') !== false) {
        $app = '豆包';
    } elseif (stripos($ua, 'Edg') !== false) {
        $app = 'Edge';
    } elseif (stripos($ua, 'Chrome') !== false) {
        $app = 'Chrome';
    } elseif (stripos($ua, 'Safari') !== false) {
        $app = 'Safari';
    } elseif (stripos($ua, 'Firefox') !== false) {
        $app = 'Firefox';
    }

    return $sys . ' · ' . $app;
}

/** IP → 登录地点（失败就返回「中国」） */
function geo_location(string $ip): string
{
    if ($ip === '' || $ip === '127.0.0.1' || preg_match('/^(10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.|::1)/', $ip)) {
        return '本地网络';
    }
    $cacheFile = SITE_ROOT . '/forum/data/geo_cache.json';
    $cache = is_file($cacheFile) ? (json_decode((string)file_get_contents($cacheFile), true) ?: []) : [];
    if (isset($cache[$ip]) && time() - ($cache[$ip]['t'] ?? 0) < 3600) {
        return $cache[$ip]['loc'];
    }

    $loc = '中国';
    $url = 'http://ip-api.com/json/' . urlencode($ip) . '?lang=zh-CN&fields=status,country,regionName,city';
    $ctx = stream_context_create(['http' => ['timeout' => 4]]);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw) {
        $j = json_decode($raw, true);
        if (($j['status'] ?? '') === 'success') {
            $country = $j['country'] ?? '中国';
            $province = $j['regionName'] ?? '';
            $city = $j['city'] ?? '';
            $loc = ($country === '中国' ? '中国（大陆）' : $country)
                . ($province ? ' - ' . $province : '')
                . ($city ? ' ' . $city : '');
        }
    }

    $cache[$ip] = ['t' => time(), 'loc' => $loc];
    if (count($cache) > 500) {
        $cache = array_slice($cache, -500, null, true);
    }
    @file_put_contents($cacheFile, json_encode($cache, JSON_UNESCAPED_UNICODE));
    return $loc;
}
