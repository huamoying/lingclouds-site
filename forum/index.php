<?php
declare(strict_types=1);

require __DIR__ . '/app/config.php';
require __DIR__ . '/app/db.php';
require __DIR__ . '/app/util.php';
require __DIR__ . '/app/mailer.php';

date_default_timezone_set('Asia/Shanghai');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
session_start();

$r = (string)($_GET['r'] ?? '');

switch ($r) {
    case 'p':
        render_post();
        break;
    case 'login':
        require __DIR__ . '/views/login.php';
        break;
    case 'submit':
        require __DIR__ . '/views/submit.php';
        break;
    case 'me':
        require __DIR__ . '/views/me.php';
        break;
    case 'admin':
        require __DIR__ . '/views/admin.php';
        break;
    default:
        render_home();
}

function render_home(): void
{
    $board = (string)($_GET['board'] ?? '');
    $boards = all('SELECT * FROM boards ORDER BY sort ASC, id ASC');
    $current = null;
    foreach ($boards as $b) {
        if ($b['slug'] === $board) {
            $current = $b;
        }
    }

    $params = [];
    $where = "p.status = 'published'";
    if ($current) {
        $where .= ' AND p.board_id = ?';
        $params[] = $current['id'];
    }
    $posts = all(
        "SELECT p.*, u.nickname, u.uid, u.avatar, u.score, u.level_lock, u.badge_name, u.badge_color,
                (SELECT COUNT(*) FROM post_likes l WHERE l.post_id = p.id) AS like_cnt
           FROM posts p JOIN users u ON u.id = p.user_id
          WHERE $where
          ORDER BY p.created_at DESC
          LIMIT 30",
        $params
    );
    $hot = all(
        "SELECT p.id, p.title, p.views, p.likes FROM posts p
          WHERE p.status='published'
          ORDER BY (p.views + p.likes * 3) DESC, p.created_at DESC LIMIT 6"
    );
    $notice = all("SELECT p.id, p.title FROM posts p JOIN boards b ON b.id=p.board_id
                    WHERE b.slug='notice' AND p.status='published' ORDER BY p.created_at DESC LIMIT 4");
    $stats = [
        'users' => (int)scalar('SELECT COUNT(*) FROM users'),
        'posts' => (int)scalar("SELECT COUNT(*) FROM posts WHERE status='published'"),
        'comments' => (int)scalar("SELECT COUNT(*) FROM comments WHERE status='published'"),
    ];

    require __DIR__ . '/views/home.php';
}

function render_post(): void
{
    $id = (int)($_GET['id'] ?? 0);
    $u = current_user();
    $post = one(
        "SELECT p.*, u.nickname, u.uid, u.avatar, u.bio, u.score, u.level_lock, u.badge_name, u.badge_color,
                u.id AS author_id, b.name AS board_name, b.slug AS board_slug
           FROM posts p JOIN users u ON u.id=p.user_id JOIN boards b ON b.id=p.board_id
          WHERE p.id = ?",
        [$id]
    );
    if (!$post) {
        http_response_code(404);
        echo '<div style="padding:60px;text-align:center;color:#999;font-family:sans-serif">帖子不存在或已被删除</div>';
        return;
    }
    if ($post['status'] !== 'published' && !is_admin($u)) {
        http_response_code(403);
        echo '<div style="padding:60px;text-align:center;color:#999;font-family:sans-serif">该帖子正在审核中</div>';
        return;
    }
    q('UPDATE posts SET views = views + 1 WHERE id = ?', [$id]);
    $post['views'] = (int)$post['views'] + 1;
    $liked = $u ? (bool)one('SELECT 1 FROM post_likes WHERE post_id=? AND user_id=?', [$id, $u['id']]) : false;
    $comments = all(
        "SELECT c.*, u.nickname, u.uid, u.avatar, u.score, u.level_lock, u.badge_name, u.badge_color
           FROM comments c JOIN users u ON u.id=c.user_id
          WHERE c.post_id = ? AND c.status='published' ORDER BY c.created_at ASC LIMIT 200",
        [$id]
    );
    require __DIR__ . '/views/post.php';
}
