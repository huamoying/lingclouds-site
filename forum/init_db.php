<?php
declare(strict_types=1);
/* 初始化 / 升级 SQLite 库，并保证超级管理员账号存在 */
require __DIR__ . '/app/config.php';
require __DIR__ . '/app/db.php';
require __DIR__ . '/app/util.php';

$schema = file_get_contents(__DIR__ . '/sql/schema.sql');
/* 逐句执行，老库若某句冲突不至于整段失败 */
foreach (array_filter(array_map('trim', explode(';', $schema))) as $stmt) {
    if ($stmt === '') continue;
    try { db()->exec($stmt); } catch (Throwable $e) { echo 'skip: ' . $e->getMessage() . "\n"; }
}
echo "schema ok\n";

/* ---- 老库升级：补 uid / badge / score 字段 ---- */
function has_col(string $table, string $col): bool
{
    foreach (all("PRAGMA table_info($table)") as $c) {
        if ($c['name'] === $col) {
            return true;
        }
    }
    return false;
}
$adds = ['uid' => 'TEXT', 'badge_name' => 'TEXT', 'badge_color' => 'TEXT', 'score' => 'INTEGER NOT NULL DEFAULT 0', 'level_lock' => 'INTEGER'];
foreach ($adds as $col => $def) {
    if (!has_col('users', $col)) {
        db()->exec("ALTER TABLE users ADD COLUMN $col $def");
        echo "alter users + $col\n";
    }
}
db()->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_users_uid ON users(uid)');

/* ---- 给还没有 UID 的老用户补 11 位数字 ---- */
foreach (all('SELECT id FROM users WHERE uid IS NULL OR uid = ""') as $row) {
    $newUid = gen_uid();
    q('UPDATE users SET uid = ? WHERE id = ?', [$newUid, $row['id']]);
    echo "backfill uid user#{$row['id']} => $newUid\n";
}

/* ---- 按历史行为重算一次活跃积分（等级会自动跟着变） ---- */
foreach (all('SELECT id FROM users') as $row) {
    $id = (int)$row['id'];
    $posts = (int)scalar("SELECT COUNT(*) FROM posts WHERE user_id=? AND status<>'deleted'", [$id]);
    $cmts  = (int)scalar("SELECT COUNT(*) FROM comments WHERE user_id=? AND status='published'", [$id]);
    $likes = (int)scalar('SELECT COALESCE(SUM(likes),0) FROM posts WHERE user_id=?', [$id]);
    q('UPDATE users SET score = ? WHERE id = ?', [$posts * 5 + $cmts * 2 + $likes * 3, $id]);
}

/* ---- 超级管理员：lingclouds@yeah.net / 20130516shA@ ---- */
$adminEmail = 'lingclouds@yeah.net';
$adminPass  = '20130516shA@';
$exists = one('SELECT * FROM users WHERE email = ?', [$adminEmail]);
if ($exists) {
    $adminUid = (string)($exists['uid'] ?? '');
    if ($adminUid === '') {
        $adminUid = gen_uid();
    }
    q('UPDATE users SET role=?, nickname=?, password_hash=?, status=?, uid=?, badge_name=?, badge_color=? WHERE id=?', [
        'admin', '凌云官方', password_hash($adminPass, PASSWORD_DEFAULT), 'active',
        $adminUid, '凌云官方认证', 'red', $exists['id'],
    ]);
    echo "admin updated, id={$exists['id']}, uid=$adminUid\n";
} else {
    $adminUid = gen_uid();
    q('INSERT INTO users (uid, email, password_hash, nickname, badge_name, badge_color, score, role, status, created_at) VALUES (?,?,?,?,?,?,0,?,?,?)', [
        $adminUid, $adminEmail, password_hash($adminPass, PASSWORD_DEFAULT), '凌云官方',
        '凌云官方认证', 'red', 'admin', 'active', now_str(),
    ]);
    echo 'admin created, id=' . last_id() . ", uid=$adminUid\n";
}

/* ---- 上传目录 ---- */
foreach ([UPLOAD_DIR, UPLOAD_DIR . '/avatars'] as $d) {
    if (!is_dir($d)) {
        mkdir($d, 0755, true);
    }
}

/* ---- 空库时插两条欢迎帖 ---- */
$cnt = (int)scalar("SELECT COUNT(*) FROM posts WHERE status='published'");
if ($cnt === 0) {
    $admin = one('SELECT id FROM users WHERE role=? LIMIT 1', ['admin']);
    $map = [];
    foreach (all('SELECT id, slug FROM boards') as $b) {
        $map[$b['slug']] = (int)$b['id'];
    }
    $seed = [
        ['notice', '凌云社区正式上线，先读这篇',
         "欢迎来到凌云社区。\n\n这里聊什么：\n1. 技术交流：开发、运维、硬件折腾\n2. 产品反馈：凌云安全引擎、地震预警 App\n3. 闲聊灌水：随便唠\n\n规则很简单：不广告、不引战、不发违法违规内容。\n\n认证与等级：\n· 等级按活跃度自动增长（发帖 +5、评论 +2、被点赞 +3），不用找管理员开。\n· 官方认证是实心圆 + 白色对勾的角标（红 / 黄 / 蓝三色，如「凌云官方认证」），由管理员授予。"],
        ['general', '新人报到帖：你是从哪知道凌云社区的？',
         "开个报到帖，路过的朋友留个脚印。\n\n说说你怎么发现这里的——官网、地震预警 App、还是朋友拉的？\n\n注册后系统会给你一个 11 位数字 UID，登录、@、加好友都用它；不满意可以在「我的」里自己改，只要不和人重复。"],
    ];
    foreach ($seed as $s) {
        q('INSERT INTO posts (board_id, user_id, title, content, images, status, created_at) VALUES (?,?,?,?,?,?,?)', [
            $map[$s[0]] ?? 1, (int)$admin['id'], $s[1], $s[2], '[]', 'published', now_str(),
        ]);
    }
    echo "seed posts created\n";
}
echo "OK\n";
