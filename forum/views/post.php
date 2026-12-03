<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';
page_head($post['title'], 'detail');
$me = current_user();
$imgs = json_decode((string)$post['images'], true) ?: [];
?>
<article class="post">
  <div class="post-head">
    <?= avatar_html(['id' => (int)$post['author_id'], 'nickname' => $post['nickname'], 'avatar' => $post['avatar']], 44) ?>
    <div class="post-meta">
      <div class="name"><?= e($post['nickname']) ?><?= badge_html($post) ?><?= level_html($post) ?></div>
      <div class="sub">
        <a class="tag" href="/forum/?board=<?= e($post['board_slug']) ?>"><?= e($post['board_name']) ?></a>
        UID <?= e($post['uid']) ?> · <?= e(time_ago($post['created_at'])) ?> · <?= (int)$post['views'] ?> 次浏览
      </div>
    </div>
    <?php if ($post['status'] !== 'published'): ?>
      <span class="badge warn">审核中</span>
    <?php endif; ?>
  </div>

  <h1 class="post-title"><?= e($post['title']) ?></h1>
  <div class="post-content"><?= nl2br(e($post['content'])) ?></div>

  <?php if ($imgs): ?>
    <div class="post-gallery">
      <?php foreach ($imgs as $src): ?>
        <a href="<?= e($src) ?>" target="_blank" rel="noopener"><img src="<?= e($src) ?>" alt="" loading="lazy"></a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="post-actions">
    <button class="like <?= $liked ? 'on' : '' ?>" data-id="<?= (int)$post['id'] ?>" type="button">
      <span class="like-ico"><?= $liked ? '♥' : '♡' ?></span>
      <span class="like-num"><?= (int)$post['likes'] ?></span>
    </button>
    <button class="mini-btn" type="button" id="reportBtn">举报</button>
    <?php if ($me && ((int)$me['id'] === (int)$post['author_id'] || is_admin($me)) && $post['status'] !== 'deleted'): ?>
      <button class="mini-btn del-post" type="button" data-id="<?= (int)$post['id'] ?>">删除帖子</button>
    <?php endif; ?>
    <span class="mini">💬 <?= (int)$post['comments'] ?></span>
  </div>
</article>

<section class="comments" id="comments">
  <h2>评论 <span class="muted"><?= count($comments) ?></span></h2>
  <div class="comment-list">
    <?php foreach ($comments as $c): ?>
      <div class="comment">
        <?= avatar_html(['id' => (int)$c['user_id'], 'nickname' => $c['nickname'], 'avatar' => $c['avatar']], 32) ?>
        <div class="comment-body">
          <div class="name"><?= e($c['nickname']) ?><?= badge_html($c) ?><?= level_html($c) ?> <span class="sub"><?= e(time_ago($c['created_at'])) ?></span></div>
          <div class="comment-text"><?= nl2br(e($c['content'])) ?></div>
        </div>
      </div>
    <?php endforeach; ?>
    <?php if (!$comments): ?><div class="empty">还没有评论，说两句</div><?php endif; ?>
  </div>

  <?php if ($me): ?>
    <form class="comment-form" id="commentForm" data-post="<?= (int)$post['id'] ?>">
      <textarea name="content" rows="3" placeholder="友善评论，别吵架…" maxlength="500"></textarea>
      <button class="btn btn-primary" type="submit">发表评论</button>
    </form>
  <?php else: ?>
    <div class="empty"><a class="link" href="/forum/?r=login">登录</a> 后可以评论</div>
  <?php endif; ?>
</section>
<?php page_foot(); ?>
