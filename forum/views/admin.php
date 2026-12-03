<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';
page_head('管理后台', 'admin');
$me = current_user();
if (!is_admin($me)) {
    echo '<div class="empty">没有权限访问后台</div>';
    page_foot();
    return;
}

$counts = [
    'users'    => (int)scalar('SELECT COUNT(*) FROM users'),
    'active'   => (int)scalar("SELECT COUNT(*) FROM users WHERE status='active'"),
    'pending'  => (int)scalar("SELECT COUNT(*) FROM posts WHERE status='pending'"),
    'published'=> (int)scalar("SELECT COUNT(*) FROM posts WHERE status='published'"),
    'hidden'   => (int)scalar("SELECT COUNT(*) FROM posts WHERE status='hidden'"),
    'reports'  => (int)scalar("SELECT COUNT(*) FROM reports WHERE status='open'"),
];
$pendingPosts = all("SELECT p.id, p.title, p.content, p.created_at, u.nickname FROM posts p JOIN users u ON u.id=p.user_id
                      WHERE p.status='pending' ORDER BY p.id DESC LIMIT 30");
$openReports = all("SELECT r.*, p.title, p.content, p.status AS post_status,
                       au.id AS author_id, au.nickname AS author_name, au.status AS author_status,
                       u.nickname AS reporter_name
                     FROM reports r
                     JOIN posts p ON p.id=r.post_id
                     JOIN users au ON au.id=p.user_id
                     JOIN users u ON u.id=r.user_id
                     WHERE r.status='open' ORDER BY r.id DESC LIMIT 20");
$userStatusText = ['active' => '正常', 'muted' => '禁言', 'banned' => '封禁'];
$allPosts = all("SELECT p.id, p.title, p.status, p.created_at, u.nickname
                   FROM posts p JOIN users u ON u.id=p.user_id
                   WHERE p.status != 'deleted' ORDER BY p.id DESC LIMIT 50");
$statusText = ['published' => '已发布', 'hidden' => '已隐藏', 'pending' => '待审', 'deleted' => '已删除'];
$users = all("SELECT id, uid, nickname, email, score, badge_name, badge_color, role, status, created_at
                FROM users ORDER BY id DESC LIMIT 50");
?>
<section class="admin">
  <h1>管理后台</h1>
  <div class="stat-grid">
    <div class="stat"><b><?= $counts['users'] ?></b><span>用户总数</span></div>
    <div class="stat"><b><?= $counts['pending'] ?></b><span>待审帖子</span></div>
    <div class="stat"><b><?= $counts['published'] ?></b><span>已发布</span></div>
    <div class="stat"><b><?= $counts['hidden'] ?></b><span>已隐藏</span></div>
    <div class="stat"><b><?= $counts['reports'] ?></b><span>待处理举报</span></div>
  </div>

  <h2>待审帖子</h2>
  <?php if (!$pendingPosts): ?><div class="empty">没有待审内容</div><?php endif; ?>
  <div class="admin-list">
    <?php foreach ($pendingPosts as $p): ?>
      <div class="admin-row">
        <div>
          <a class="link" href="/forum/?r=p&id=<?= (int)$p['id'] ?>" target="_blank"><?= e($p['title']) ?></a>
          <div class="sub"><?= e($p['nickname']) ?> · <?= e(time_ago($p['created_at'])) ?></div>
          <div class="sub"><?= e(excerpt($p['content'], 60)) ?></div>
        </div>
        <div class="admin-ops" data-post="<?= (int)$p['id'] ?>">
          <button class="btn btn-sm btn-primary" data-do="publish">通过</button>
          <button class="btn btn-sm btn-ghost" data-do="hide">隐藏</button>
          <button class="btn btn-sm btn-danger" data-do="delete">删除</button>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <h2>全部帖子</h2>
  <?php if (!$allPosts): ?><div class="empty">没有帖子</div><?php endif; ?>
  <div class="admin-list">
    <?php foreach ($allPosts as $p): ?>
      <div class="admin-row">
        <div>
          <a class="link" href="/forum/?r=p&id=<?= (int)$p['id'] ?>" target="_blank"><?= e($p['title']) ?></a>
          <div class="sub"><?= e($p['nickname']) ?> · <?= e(time_ago($p['created_at'])) ?> · <span class="badge warn"><?= e($statusText[$p['status']] ?? $p['status']) ?></span></div>
        </div>
        <div class="admin-ops" data-post="<?= (int)$p['id'] ?>">
          <?php if ($p['status'] === 'pending'): ?>
            <button class="btn btn-sm btn-primary" data-do="publish">通过</button>
          <?php endif; ?>
          <?php if ($p['status'] !== 'hidden'): ?>
            <button class="btn btn-sm btn-ghost" data-do="hide">隐藏</button>
          <?php else: ?>
            <button class="btn btn-sm btn-ghost" data-do="restore">恢复</button>
          <?php endif; ?>
          <button class="btn btn-sm btn-danger" data-do="delete">删除</button>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <h2>待处理举报</h2>
  <?php if (!$openReports): ?><div class="empty">没有举报</div><?php endif; ?>
  <div class="admin-list">
    <?php foreach ($openReports as $r): ?>
      <div class="admin-row">
        <div>
          帖子：<a class="link" href="/forum/?r=p&id=<?= (int)$r['post_id'] ?>" target="_blank"><?= e($r['title']) ?></a>
          <span class="badge warn"><?= e($statusText[$r['post_status']] ?? $r['post_status']) ?></span>
          <div class="sub">作者 <?= e($r['author_name']) ?>（<?= e($userStatusText[$r['author_status']] ?? $r['author_status']) ?>） · 举报人 <?= e($r['reporter_name']) ?> · <?= e(time_ago($r['created_at'])) ?></div>
          <div class="sub">原因：<?= e($r['reason']) ?></div>
          <div class="sub">内容：<?= e(excerpt((string)$r['content'], 80)) ?></div>
        </div>
        <div class="admin-ops" data-report="<?= (int)$r['id'] ?>">
          <button class="btn btn-sm btn-primary" data-post-action="keep" data-user-action="none">保留结案</button>
          <button class="btn btn-sm btn-ghost" data-post-action="hide" data-user-action="none">隐藏帖子</button>
          <button class="btn btn-sm btn-ghost" data-post-action="none" data-user-action="muted">禁言作者</button>
          <button class="btn btn-sm btn-danger" data-post-action="delete" data-user-action="none">删除帖子</button>
          <button class="btn btn-sm btn-danger" data-post-action="delete" data-user-action="muted">删帖+禁言</button>
          <button class="btn btn-sm btn-danger" data-post-action="delete" data-user-action="banned">删帖+封禁</button>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <h2>用户管理</h2>
  <p class="hint">等级默认按活跃度自动算（发帖 +5 / 评论 +2 / 被点赞 +3）；需要给某个人定级就用手动等级，选「自动」即恢复随活跃自动涨。官方认证不等于人人都有，选「无」就是不给认证。</p>
  <table class="table">
    <thead><tr><th>UID</th><th>昵称</th><th>邮箱</th><th>活跃值 / 等级</th><th>官方认证</th><th>状态</th><th>操作</th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
      <tr>
        <td><?= e((string)($u['uid'] ?? '—')) ?></td>
        <td><?= e($u['nickname']) ?><?= $u['role'] === 'admin' ? ' <span class="badge">管理员</span>' : '' ?></td>
        <td><?= e($u['email'] ?: '—') ?></td>
        <td>
          <span class="sub"><?= (int)$u['score'] ?> 分</span>
          <select class="level-select" data-user="<?= (int)$u['id'] ?>">
            <?php $lock = (int)($u['level_lock'] ?? 0); ?>
            <option value="0" <?= $lock === 0 ? 'selected' : '' ?>>自动（当前 Lv<?= level_of((int)$u['score']) ?>）</option>
            <?php for ($lv = 1; $lv <= 10; $lv++): ?>
              <option value="<?= $lv ?>" <?= $lock === $lv ? 'selected' : '' ?>>Lv<?= $lv ?>（手动）</option>
            <?php endfor; ?>
          </select>
        </td>
        <td>
          <form class="badge-form" data-user="<?= (int)$u['id'] ?>">
            <input type="text" name="badge_name" value="<?= e((string)($u['badge_name'] ?? '')) ?>"
                   maxlength="12" placeholder="如：凌云官方认证">
            <select name="badge_color" class="color-in">
              <?php $curColor = strtolower((string)($u['badge_color'] ?? 'blue')); ?>
              <option value="red"    <?= $curColor === 'red' ? 'selected' : '' ?>>红</option>
              <option value="yellow" <?= $curColor === 'yellow' ? 'selected' : '' ?>>黄</option>
              <option value="blue"   <?= $curColor === 'blue' || !in_array($curColor, ['red','yellow'], true) ? 'selected' : '' ?>>蓝</option>
            </select>
            <button class="btn btn-sm btn-ghost" type="submit">保存</button>
            <button class="btn btn-sm btn-danger" type="button" data-none="1">无</button>
          </form>
        </td>
        <td><?= e($u['status']) ?></td>
        <td class="admin-ops" data-user-status="<?= (int)$u['id'] ?>">
          <button class="btn btn-sm btn-ghost" data-do="active">正常</button>
          <?php if ($u['role'] !== 'admin'): ?>
          <button class="btn btn-sm btn-ghost" data-do="muted">禁言</button>
          <button class="btn btn-sm btn-danger" data-do="banned">封禁</button>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php page_foot(); ?>
