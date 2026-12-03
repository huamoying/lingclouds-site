<?php
declare(strict_types=1);

require __DIR__ . '/app/config.php';
require __DIR__ . '/app/db.php';
require __DIR__ . '/app/util.php';
require __DIR__ . '/app/mailer.php';

date_default_timezone_set('Asia/Shanghai');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
session_start();

$action = (string)($_GET['action'] ?? '');

switch ($action) {
    case 'send_code':   api_send_code();   break;
    case 'login_code':  api_login_code();  break;
    case 'register':    api_register();    break;
    case 'login_pass':  api_login_pass();  break;
    case 'logout':      logout_user();     json_ok(); break;
    case 'new_post':    api_new_post();    break;
    case 'comment':     api_comment();     break;
    case 'like':        api_like();        break;
    case 'delete_post': api_delete_post(); break;
    case 'report':      api_report();      break;
    case 'upload':      api_upload();      break;
    case 'me':          api_me();          break;
    case 'uid':         api_set_uid();     break;
    case 'avatar':      api_avatar();      break;
    case 'admin':       api_admin();       break;
    default:            json_err('未知接口', 404);
}

function api_send_code(): void
{
    csrf_check();
    $target = strtolower(post_str('target'));
    if (!filter_var($target, FILTER_VALIDATE_EMAIL)) {
        json_err('邮箱格式不对');
    }
    $last = one('SELECT sent_at FROM login_codes WHERE target=? ORDER BY id DESC LIMIT 1', [$target]);
    if ($last && time() - strtotime($last['sent_at']) < CODE_COOLDOWN_SEC) {
        $wait = CODE_COOLDOWN_SEC - (time() - strtotime($last['sent_at']));
        json_err("发送太频繁，{$wait} 秒后再试", 429);
    }
    $today = (int)scalar(
        "SELECT COUNT(*) FROM login_codes WHERE target=? AND sent_at >= ?",
        [$target, date('Y-m-d 00:00:00')]
    );
    if ($today >= CODE_TARGET_DAILY_MAX) {
        json_err('该邮箱今天已达发送上限（' . CODE_TARGET_DAILY_MAX . ' 条）', 429);
    }

    $code = (string)random_int(100000, 999999);
    q('INSERT INTO login_codes (target, code, expire_at, sent_at) VALUES (?,?,?,?)', [
        $target, $code, date('Y-m-d H:i:s', time() + CODE_TTL_MIN * 60), now_str(),
    ]);
    [$ok, $err] = send_mail(
        $target,
        MAIL_SUBJECT,
        code_mail_html($code, ua_device(), date('Y年m月d日 H:i'), geo_location(client_ip()), mask_account($target))
    );
    if (!$ok) {
        @file_put_contents(SITE_ROOT . '/forum/data/mail_error.log', date('c') . " $target $err\n", FILE_APPEND);
        json_err('邮件发送失败：' . $err, 502);
    }
    json_ok(['msg' => '验证码已发送', 'ttl' => CODE_TTL_MIN]);
}

function api_login_code(): void
{
    csrf_check();
    $target = strtolower(post_str('target'));
    $code = post_str('code');
    if (!filter_var($target, FILTER_VALIDATE_EMAIL)) {
        json_err('邮箱格式不对');
    }
    if (!preg_match('/^\d{6}$/', $code)) {
        json_err('验证码应为 6 位数字');
    }
    $row = one('SELECT * FROM login_codes WHERE target=? AND used=0 ORDER BY id DESC LIMIT 1', [$target]);
    if (!$row) {
        json_err('请先获取验证码');
    }
    if (strtotime($row['expire_at']) < time()) {
        json_err('验证码已过期，请重新获取');
    }
    if ((int)$row['tries'] >= CODE_MAX_ATTEMPTS) {
        q('UPDATE login_codes SET used=1 WHERE id=?', [$row['id']]);
        json_err('错误次数过多，请重新获取验证码');
    }
    if (!hash_equals($row['code'], $code)) {
        q('UPDATE login_codes SET tries = tries + 1 WHERE id=?', [$row['id']]);
        $left = CODE_MAX_ATTEMPTS - ((int)$row['tries'] + 1);
        json_err('验证码不对，还可以试 ' . max(0, $left) . ' 次');
    }
    q('UPDATE login_codes SET used=1 WHERE id=?', [$row['id']]);

    $user = one('SELECT * FROM users WHERE email=?', [$target]);
    if (!$user) {
        $uid = gen_uid();
        $nick = '凌云' . substr(md5($target . microtime()), 0, 4);
        q('INSERT INTO users (uid, email, nickname, score, role, status, created_at) VALUES (?,?,?,0,?,?,?)', [
            $uid, $target, $nick, 'user', 'active', now_str(),
        ]);
        $userId = last_id();
    } else {
        $userId = (int)$user['id'];
        if ($user['status'] === 'banned') {
            json_err('该账号已被封禁', 403);
        }
    }
    login_user($userId);
    json_ok(['msg' => '登录成功', 'redirect' => '/forum/']);
}

function api_register(): void
{
    csrf_check();
    $email = strtolower(post_str('email'));
    $phone = post_str('phone');
    $pass  = post_str('password');
    $nick  = post_str('nickname');
    $wantUid = post_str('uid');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_err('邮箱格式不对');
    if ($phone !== '' && !preg_match('/^1[3-9]\d{9}$/', $phone)) json_err('手机号格式不对');
    if (mb_strlen($pass) < 6) json_err('密码至少 6 位');
    if (mb_strlen($nick) < 2 || mb_strlen($nick) > 20) json_err('昵称需 2-20 个字');
    if (one('SELECT id FROM users WHERE email=?', [$email])) json_err('该邮箱已注册，直接登录即可');
    if ($phone !== '' && one('SELECT id FROM users WHERE phone=?', [$phone])) json_err('该手机号已被注册');

    if ($wantUid !== '') {
        if (!is_valid_uid($wantUid)) json_err('UID 只能是 4-20 位字母 / 数字 / 下划线 / 中划线');
        if (uid_taken($wantUid)) json_err('这个 UID 已经有人用了，换一个');
    } else {
        $wantUid = gen_uid();
    }

    q('INSERT INTO users (uid, email, phone, password_hash, nickname, score, role, status, created_at) VALUES (?,?,?,?,?,0,?,?,?)', [
        $wantUid, $email, $phone !== '' ? $phone : null, password_hash($pass, PASSWORD_DEFAULT),
        $nick, 'user', 'active', now_str(),
    ]);
    $userId = last_id();
    login_user($userId);
    json_ok(['msg' => '注册成功，你的 UID 是 ' . $wantUid, 'uid' => $wantUid, 'redirect' => '/forum/']);
}

function api_login_pass(): void
{
    csrf_check();
    $acc = post_str('account');
    if ($acc === '') {
        $acc = post_str('email');
    }
    $pass = post_str('password');
    if ($acc === '') json_err('请填 UID 或邮箱或手机号');
    if ($pass === '') json_err('请填密码');

    $user = find_user_by_account($acc);
    if (!$user || empty($user['password_hash']) || !password_verify($pass, $user['password_hash'])) {
        json_err('账号或密码不对');
    }
    if ($user['status'] === 'banned') json_err('该账号已被封禁', 403);
    login_user((int)$user['id']);
    json_ok(['msg' => '登录成功', 'redirect' => '/forum/']);
}

function api_new_post(): void
{
    $u = require_login();
    csrf_check();
    require_active($u);
    $title   = post_str('title');
    $content = post_str('content');
    $boardId = (int)($_POST['board_id'] ?? 0);
    $images  = json_decode((string)($_POST['images'] ?? '[]'), true);

    if (mb_strlen($title) < 4 || mb_strlen($title) > 60) json_err('标题需要 4-60 个字');
    if (mb_strlen($content) < 10) json_err('正文太短了，至少 10 个字');
    if (mb_strlen($content) > 5000) json_err('正文太长，最多 5000 字');
    if (!one('SELECT id FROM boards WHERE id=?', [$boardId])) json_err('版块不存在');
    if (!is_array($images)) $images = [];
    $images = array_slice(array_values(array_filter($images, 'is_string')), 0, 9);

    $lastAt = one('SELECT created_at FROM posts WHERE user_id=? ORDER BY id DESC LIMIT 1', [$u['id']]);
    if ($lastAt && time() - strtotime($lastAt['created_at']) < POST_MIN_INTERVAL_SEC) {
        $wait = POST_MIN_INTERVAL_SEC - (time() - strtotime($lastAt['created_at']));
        json_err("发帖太频繁，{$wait} 秒后再试", 429);
    }

    $status = hits_spam($title . ' ' . $content) ? 'pending' : 'published';
    q('INSERT INTO posts (board_id, user_id, title, content, images, status, created_at) VALUES (?,?,?,?,?,?,?)', [
        $boardId, $u['id'], $title, $content, json_encode($images, JSON_UNESCAPED_UNICODE), $status, now_str(),
    ]);
    $id = last_id();
    add_score((int)$u['id'], 5);            // 发帖 +5，等级自动涨
    json_ok([
        'msg'  => $status === 'pending' ? '已提交，等待巡查通过' : '发布成功',
        'id'   => $id,
        'status' => $status,
        'redirect' => '/forum/?r=p&id=' . $id,
    ]);
}

function api_comment(): void
{
    $u = require_login();
    csrf_check();
    require_active($u);
    $postId = (int)($_POST['post_id'] ?? 0);
    $content = post_str('content');
    if (mb_strlen($content) < 1) json_err('评论不能为空');
    if (mb_strlen($content) > 500) json_err('评论最多 500 字');
    $post = one("SELECT id, user_id, status FROM posts WHERE id=?", [$postId]);
    if (!$post || $post['status'] !== 'published') json_err('帖子不存在或不可评论', 404);

    $last = one('SELECT created_at FROM comments WHERE user_id=? ORDER BY id DESC LIMIT 1', [$u['id']]);
    if ($last && time() - strtotime($last['created_at']) < COMMENT_MIN_INTERVAL_SEC) {
        json_err('评论太快，慢一点', 429);
    }
    $status = hits_spam($content) ? 'hidden' : 'published';
    q('INSERT INTO comments (post_id, user_id, content, status, created_at) VALUES (?,?,?,?,?)', [
        $postId, $u['id'], $content, $status, now_str(),
    ]);
    if ($status === 'published') {
        q('UPDATE posts SET comments = comments + 1 WHERE id = ?', [$postId]);
        add_score((int)$u['id'], 2);        // 评论 +2
    }
    json_ok([
        'msg' => $status === 'hidden' ? '含敏感词，已转人工审核' : '评论成功',
        'status' => $status,
    ]);
}

function api_like(): void
{
    $u = require_login();
    csrf_check();
    $postId = (int)($_POST['post_id'] ?? 0);
    $post = one("SELECT id, user_id FROM posts WHERE id=? AND status='published'", [$postId]);
    if (!$post) {
        json_err('帖子不存在', 404);
    }
    $has = one('SELECT 1 FROM post_likes WHERE post_id=? AND user_id=?', [$postId, $u['id']]);
    if ($has) {
        q('DELETE FROM post_likes WHERE post_id=? AND user_id=?', [$postId, $u['id']]);
        q('UPDATE posts SET likes = MAX(0, likes - 1) WHERE id=?', [$postId]);
        add_score((int)$post['user_id'], -3);
        $liked = false;
    } else {
        q('INSERT INTO post_likes (post_id, user_id, created_at) VALUES (?,?,?)', [$postId, $u['id'], now_str()]);
        q('UPDATE posts SET likes = likes + 1 WHERE id=?', [$postId]);
        add_score((int)$post['user_id'], 3);   // 被点赞 +3
        $liked = true;
    }
    json_ok(['liked' => $liked, 'likes' => (int)scalar('SELECT likes FROM posts WHERE id=?', [$postId])]);
}

function api_report(): void
{
    $u = require_login();
    csrf_check();
    $postId = (int)($_POST['post_id'] ?? 0);
    $reason = post_str('reason');
    if (!one('SELECT id FROM posts WHERE id=?', [$postId])) json_err('帖子不存在', 404);
    if (mb_strlen($reason) < 2) json_err('请填写举报原因');
    q('INSERT INTO reports (post_id, user_id, reason, status, created_at) VALUES (?,?,?,?,?)', [
        $postId, $u['id'], mb_substr($reason, 0, 200), 'open', now_str(),
    ]);
    json_ok(['msg' => '已提交举报，管理员会尽快处理']);
}

/** 删除帖子：作者本人或管理员可删；软删除（status=deleted），收回发帖 +5 奖励 */
function api_delete_post(): void
{
    $u = require_login();
    csrf_check();
    $postId = (int)($_POST['post_id'] ?? 0);
    $post = one('SELECT id, user_id, status FROM posts WHERE id=?', [$postId]);
    if (!$post) json_err('帖子不存在', 404);
    if ((int)$post['user_id'] !== (int)$u['id'] && !is_admin($u)) {
        json_err('只能删除自己的帖子', 403);
    }
    if ($post['status'] === 'deleted') json_err('帖子已经被删除');
    q("UPDATE posts SET status='deleted', updated_at=? WHERE id=?", [now_str(), $postId]);
    add_score((int)$post['user_id'], -5);
    if (is_admin($u)) {
        q('INSERT INTO admin_logs (user_id, action, detail, created_at) VALUES (?,?,?,?)', [
            $u['id'], 'post_delete', "post#$postId", now_str(),
        ]);
    }
    json_ok(['msg' => '帖子已删除']);
}

function api_upload(): void
{
    require_login();
    csrf_check();
    if (empty($_FILES['file'])) json_err('没有收到文件');
    $f = $_FILES['file'];
    if ($f['error'] !== UPLOAD_ERR_OK) json_err('上传失败，错误码 ' . $f['error']);
    if ($f['size'] > MAX_UPLOAD_BYTES) json_err('图片超过 5MB');
    $info = @getimagesize($f['tmp_name']);
    if ($info === false) json_err('不是有效图片');
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_IMAGE_EXT, true)) {
        $map = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
        $ext = $map[$info[2]] ?? '';
        if ($ext === '') json_err('不支持的图片格式');
    }
    $dir = UPLOAD_DIR . '/' . date('Ym');
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = date('d') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
        json_err('保存失败，检查 uploads 目录权限');
    }
    json_ok(['url' => UPLOAD_URL . '/' . date('Ym') . '/' . $name]);
}

function api_me(): void
{
    $u = require_login();
    csrf_check();
    $nick = post_str('nickname');
    $bio  = post_str('bio');
    if ($nick === '') {
        $nick = (string)$u['nickname'];
    } elseif (mb_strlen($nick) < 2 || mb_strlen($nick) > 20) {
        json_err('昵称需 2-20 个字');
    }
    if (mb_strlen($bio) > 120) json_err('简介最多 120 字');
    q('UPDATE users SET nickname = ?, bio = ? WHERE id = ?', [$nick, $bio, $u['id']]);
    json_ok(['msg' => '已保存']);
}

/** 自定义 UID：11 位数字，全局唯一 */
function api_set_uid(): void
{
    $u = require_login();
    csrf_check();
    $uid = post_str('uid');
    if (!is_valid_uid($uid)) json_err('UID 只能是 4-20 位字母 / 数字 / 下划线 / 中划线');
    if ($uid === (string)($u['uid'] ?? '')) {
        json_ok(['msg' => '新 UID 和原来一样', 'uid' => $uid]);
    }
    if (uid_taken($uid, (int)$u['id'])) {
        json_err('这个 UID 已经有人用了，换一个', 409);
    }
    q('UPDATE users SET uid = ? WHERE id = ?', [$uid, $u['id']]);
    q('INSERT INTO admin_logs (user_id, action, detail, created_at) VALUES (?,?,?,?)', [
        $u['id'], 'uid_change', "user#{$u['id']} : " . ($u['uid'] ?? '') . " => $uid", now_str(),
    ]);
    json_ok(['msg' => 'UID 已更新为 ' . $uid, 'uid' => $uid]);
}

/** 上传自定义头像 */
function api_avatar(): void
{
    $u = require_login();
    csrf_check();
    if (empty($_FILES['avatar'])) json_err('没有收到图片');
    $f = $_FILES['avatar'];
    if ($f['error'] !== UPLOAD_ERR_OK) json_err('上传失败，错误码 ' . $f['error']);
    if ($f['size'] > AVATAR_MAX_BYTES) json_err('头像不能超过 3MB');
    $info = @getimagesize($f['tmp_name']);
    if ($info === false) json_err('不是有效图片');
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_IMAGE_EXT, true)) {
        $map = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
        $ext = $map[$info[2]] ?? '';
        if ($ext === '') json_err('不支持的图片格式');
    }
    $dir = UPLOAD_DIR . '/avatars';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = 'u' . $u['id'] . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
        json_err('保存失败，检查 uploads 目录权限');
    }
    $old = (string)($u['avatar'] ?? '');
    q('UPDATE users SET avatar = ? WHERE id = ?', [UPLOAD_URL . '/avatars/' . $name, $u['id']]);
    if ($old !== '' && strpos($old, UPLOAD_URL . '/avatars/') === 0) {
        $oldFile = UPLOAD_DIR . '/avatars/' . basename($old);
        if (is_file($oldFile)) @unlink($oldFile);
    }
    json_ok(['msg' => '头像已更新', 'url' => UPLOAD_URL . '/avatars/' . $name]);
}

function api_admin(): void
{
    $u = require_login();
    if (!is_admin($u)) json_err('没有权限', 403);
    csrf_check();
    $do = post_str('do');
    switch ($do) {
        case 'post_status':
            $pid = (int)($_POST['post_id'] ?? 0);
            $st  = post_str('status');
            if (!in_array($st, ['published', 'hidden', 'pending', 'deleted'], true)) json_err('状态不对');
            q('UPDATE posts SET status=?, updated_at=? WHERE id=?', [$st, now_str(), $pid]);
            q('INSERT INTO admin_logs (user_id, action, detail, created_at) VALUES (?,?,?,?)', [
                $u['id'], 'post_status', "post#$pid => $st", now_str(),
            ]);
            json_ok(['msg' => '已更新']);
        case 'user_status':
            $uid = (int)($_POST['user_id'] ?? 0);
            $st  = post_str('status');
            if (!in_array($st, ['active', 'muted', 'banned'], true)) json_err('状态不对');
            $target = one('SELECT id, role FROM users WHERE id=?', [$uid]);
            if (!$target) json_err('用户不存在');
            if ($target['role'] === 'admin' && $st !== 'active') json_err('管理员账号不能被封禁或禁言');
            q('UPDATE users SET status=? WHERE id=?', [$st, $uid]);
            q('INSERT INTO admin_logs (user_id, action, detail, created_at) VALUES (?,?,?,?)', [
                $u['id'], 'user_status', "user#$uid => $st", now_str(),
            ]);
            json_ok(['msg' => '已更新']);
        /* 官方认证：自定义名称 + 颜色，菱形角标。留空即取消认证 */
        case 'user_badge':
            $uid   = (int)($_POST['user_id'] ?? 0);
            $name  = post_str('badge_name');
            $color = post_str('badge_color');
            if (post_str('none') === '1') {   // 官方认证可以设为「无」
                $name = '';
            }
            if (mb_strlen($name) > 12) json_err('认证名称最多 12 个字');
            $color = strtolower($color);
            if ($name !== '' && !in_array($color, ['red', 'yellow', 'blue'], true)) {
                $color = 'blue';
            }
            q('UPDATE users SET badge_name = ?, badge_color = ? WHERE id = ?', [
                $name !== '' ? $name : null,
                $name !== '' ? $color : null,
                $uid,
            ]);
            q('INSERT INTO admin_logs (user_id, action, detail, created_at) VALUES (?,?,?,?)', [
                $u['id'], 'user_badge', "user#$uid => " . ($name !== '' ? $name : '（取消）'), now_str(),
            ]);
            json_ok(['msg' => $name !== '' ? '已授予认证' : '已取消认证']);
        /* 官方自定义等级：level=0 恢复自动；1-10 为手动锁定 */
        case 'user_level':
            $uid = (int)($_POST['user_id'] ?? 0);
            $lv  = (int)($_POST['level'] ?? 0);
            if ($lv < 0 || $lv > 10) json_err('等级只能是 1-10，或 0 表示自动');
            q('UPDATE users SET level_lock = ? WHERE id = ?', [$lv === 0 ? null : $lv, $uid]);
            q('INSERT INTO admin_logs (user_id, action, detail, created_at) VALUES (?,?,?,?)', [
                $u['id'], 'user_level', "user#$uid => " . ($lv === 0 ? '自动' : "Lv$lv"), now_str(),
            ]);
            json_ok(['msg' => $lv === 0 ? '已恢复自动等级' : "已设为 Lv$lv"]);
        case 'report_done':
            $rid = (int)($_POST['report_id'] ?? 0);
            q("UPDATE reports SET status='done' WHERE id=?", [$rid]);
            json_ok(['msg' => '已处理']);
        /* 举报处置：post_action=keep|hide|delete|none；user_action=none|muted|banned|active；一步结案 */
        case 'report_action':
            $rid      = (int)($_POST['report_id'] ?? 0);
            $postAct  = post_str('post_action');
            $userAct  = post_str('user_action');
            $report = one(
                'SELECT r.*, p.user_id AS author_id, p.status AS post_status
                   FROM reports r JOIN posts p ON p.id = r.post_id WHERE r.id = ?',
                [$rid]
            );
            if (!$report) json_err('举报不存在', 404);

            $postLog = 'none';
            if (in_array($postAct, ['hide', 'delete'], true)) {
                $st = $postAct === 'delete' ? 'deleted' : 'hidden';
                q('UPDATE posts SET status=?, updated_at=? WHERE id=?', [$st, now_str(), $report['post_id']]);
                $postLog = $st;
            }

            $userLog = 'none';
            if (in_array($userAct, ['muted', 'banned', 'active'], true)) {
                $author = one('SELECT id, role FROM users WHERE id=?', [(int)$report['author_id']]);
                if (!$author) json_err("帖子作者不存在");
                if ($author['role'] === 'admin' && $userAct !== 'active') json_err('管理员账号不能被封禁或禁言');
                q('UPDATE users SET status=? WHERE id=?', [$userAct, (int)$author['id']]);
                $userLog = $userAct;
            }

            q("UPDATE reports SET status='done' WHERE id=?", [$rid]);
            q('INSERT INTO admin_logs (user_id, action, detail, created_at) VALUES (?,?,?,?)', [
                $u['id'], 'report_action', "report#$rid 帖=>$postLog 作者=>$userLog", now_str(),
            ]);
            json_ok(['msg' => '已处置并结案']);
        default:
            json_err('未知操作');
    }
}
