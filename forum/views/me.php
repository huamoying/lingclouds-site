<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';
page_head('个人中心', 'narrow profile');
$me = current_user();
if (!$me) {
    echo '<div class="empty">请先 <a class="link" href="/forum/?r=login">登录</a></div>';
    page_foot();
    return;
}
$myPosts = all(
    "SELECT p.*, (SELECT COUNT(*) FROM post_likes l WHERE l.post_id=p.id) AS like_cnt
       FROM posts p WHERE p.user_id=? ORDER BY p.created_at DESC LIMIT 20",
    [$me['id']]
);
$myComments = (int)scalar('SELECT COUNT(*) FROM comments WHERE user_id=? AND status="published"', [$me['id']]);
$totalLikes = (int)scalar('SELECT COUNT(*) FROM post_likes l JOIN posts p ON p.id=l.post_id WHERE p.user_id=?', [$me['id']]);
$score  = (int)($me['score'] ?? 0);
$level  = level_of($score);
$nextAt = LEVEL_MIN_SCORE[$level] ?? null;   // 下一级门槛（已是最高级则为 null）
?>
<section class="profile">
  <div class="profile-head">
    <div class="avatar-box">
      <?= avatar_html($me, 64) ?>
      <form id="avatarForm" enctype="multipart/form-data">
        <label class="avatar-upload">
          换头像
          <input type="file" name="avatar" accept="image/*" hidden id="avatarInput">
        </label>
      </form>
    </div>
    <div class="profile-meta">
      <h1><?= e($me['nickname']) ?><?= badge_html($me) ?><?= level_html($me) ?></h1>
      <p class="sub"><?= e($me['bio'] ?: '这个人很懒，还没写简介') ?></p>
      <p class="sub">UID <b id="myUid"><?= e((string)($me['uid'] ?? '')) ?></b> · <?= e($me['email'] ?: '未绑邮箱') ?><?= $me['phone'] ? ' · ' . e($me['phone']) : '' ?></p>
      <p class="sub">注册于 <?= e(date('Y-m-d', strtotime($me['created_at']))) ?> · 活跃值 <?= $score ?><?= $nextAt !== null ? '（还差 ' . max(0, $nextAt - $score) . ' 升到 Lv' . ($level + 1) . '）' : '（已满级）' ?></p>
    </div>
    <div class="profile-stats">
      <span><b><?= count($myPosts) ?></b> 帖子</span>
      <span><b><?= $myComments ?></b> 评论</span>
      <span><b><?= $totalLikes ?></b> 获赞</span>
    </div>
  </div>

  <div class="profile-cards">
    <div class="side-card">
      <h3>资料设置</h3>
      <form id="meForm">
        <label>昵称</label>
        <input type="text" name="nickname" value="<?= e($me['nickname']) ?>" maxlength="20">
        <label>简介</label>
        <input type="text" name="bio" value="<?= e($me['bio']) ?>" maxlength="120">
        <button class="btn btn-primary btn-block" type="submit">保存</button>
        <p class="hint" id="meMsg"></p>
      </form>

      <h3 class="mt">自定义 UID</h3>
      <p class="hint">4-20 位，可用字母、数字、下划线、中划线；全局唯一（不分大小写）。登录、@、加好友都用它。</p>
      <form id="uidForm">
        <input type="text" name="uid" pattern="[A-Za-z0-9_-]{4,20}" maxlength="20"
               value="<?= e((string)($me['uid'] ?? '')) ?>" placeholder="4-20 位，字母/数字/下划线/中划线">
        <button class="btn btn-ghost btn-block" type="submit">保存 UID</button>
        <p class="hint" id="uidMsg"></p>
      </form>

      <button class="btn btn-ghost btn-block" id="logoutBtn" type="button" style="margin-top:10px">退出登录</button>
    </div>

    <div class="side-card grow">
      <h3>我的帖子</h3>
      <?php if (!$myPosts): ?><div class="empty"><img class="empty-mascot" src="/forum/assets/mascot-chibi.png" alt=""><br>还没发过帖子，<a class="link" href="/forum/?r=submit">去发一个</a></div><?php endif; ?>
      <ul class="my-list">
        <?php foreach ($myPosts as $p): ?>
          <li>
            <a href="/forum/?r=p&id=<?= (int)$p['id'] ?>"><?= e($p['title']) ?></a>
            <span class="sub">
              <?php if ($p['status'] !== 'published'): ?><span class="badge warn"><?= e($p['status']) ?></span><?php endif; ?>
              ♥ <?= (int)$p['like_cnt'] ?> · <?= e(time_ago($p['created_at'])) ?>
              <?php if ($p['status'] !== 'deleted'): ?>
                <button class="mini-btn del-post" type="button" data-id="<?= (int)$p['id'] ?>">删除</button>
              <?php endif; ?>
            </span>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</section>
<?php page_foot(); ?>
