<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';
page_head(SITE_NAME, 'home');
$me = current_user();
?>
<section class="hero">
  <div class="hero-copy">
    <h1>凌云社区</h1>
    <p>技术、产品、预警，一起聊点真东西</p>
    <div class="hero-stats">
      <span><b><?= $stats['posts'] ?></b> 帖子</span>
      <span><b><?= $stats['comments'] ?></b> 评论</span>
      <span><b><?= $stats['users'] ?></b> 用户</span>
    </div>
  </div>
  <div class="hero-side">
    <img class="hero-mascot" src="/forum/assets/mascot-hero.png?v=5" alt="凌云社区吉祥物" loading="lazy">
    <?php if ($me): ?>
      <a class="btn btn-primary btn-lg" href="/forum/?r=submit">发布新帖</a>
    <?php else: ?>
      <a class="btn btn-primary btn-lg" href="/forum/?r=login">登录 / 注册</a>
    <?php endif; ?>
  </div>
</section>

<div class="chips">
  <a class="chip <?= $current ? '' : 'on' ?>" href="/forum/">全部</a>
  <?php foreach ($boards as $b): ?>
    <a class="chip <?= ($current && $current['slug'] === $b['slug']) ? 'on' : '' ?>"
       href="/forum/?board=<?= e($b['slug']) ?>"><?= e($b['name']) ?></a>
  <?php endforeach; ?>
</div>

<div class="layout-2col">
  <section class="feed">
    <?php if (!$posts): ?>
      <div class="empty"><img class="empty-mascot" src="/forum/assets/mascot-chibi.png" alt=""><br>这里还没有帖子，来做第一个吧</div>
    <?php endif; ?>
    <?php foreach ($posts as $p):
        $imgs = json_decode((string)$p['images'], true) ?: [];
        $cover = $imgs[0] ?? '';
    ?>
    <article class="card">
      <?php if ($cover): ?>
        <a class="card-cover" href="/forum/?r=p&id=<?= (int)$p['id'] ?>">
          <img src="<?= e($cover) ?>" alt="" loading="lazy">
        </a>
      <?php endif; ?>
      <div class="card-body">
        <div class="card-top">
          <?= avatar_html($p, 34) ?>
          <div class="card-meta">
            <span class="name"><?= e($p['nickname']) ?><?= badge_html($p) ?><?= level_html($p) ?></span>
            <span class="sub"><?= e(board_name((int)$p['board_id'])) ?> · <?= e(time_ago($p['created_at'])) ?></span>
          </div>
        </div>
        <a class="card-title" href="/forum/?r=p&id=<?= (int)$p['id'] ?>"><?= e($p['title']) ?></a>
        <p class="card-text"><?= e(excerpt($p['content'])) ?></p>
        <div class="card-foot">
          <button class="like" data-id="<?= (int)$p['id'] ?>" type="button">
            <span class="like-ico">♡</span><span class="like-num"><?= (int)$p['like_cnt'] ?></span>
          </button>
          <span class="mini">💬 <?= (int)$p['comments'] ?></span>
          <span class="mini">👁 <?= (int)$p['views'] ?></span>
          <a class="mini link" href="/forum/?r=p&id=<?= (int)$p['id'] ?>">查看</a>
        </div>
      </div>
    </article>
    <?php endforeach; ?>
  </section>

  <aside class="side">
    <div class="side-card">
      <h3>社区数据</h3>
      <ul class="stat-list">
        <li><span>注册用户</span><b><?= $stats['users'] ?></b></li>
        <li><span>帖子总数</span><b><?= $stats['posts'] ?></b></li>
        <li><span>评论总数</span><b><?= $stats['comments'] ?></b></li>
      </ul>
    </div>
    <div class="side-card">
      <h3>热门帖</h3>
      <ol class="hot-list">
        <?php foreach ($hot as $h): ?>
          <li><a href="/forum/?r=p&id=<?= (int)$h['id'] ?>"><?= e($h['title']) ?></a></li>
        <?php endforeach; ?>
        <?php if (!$hot): ?><li class="muted">暂无</li><?php endif; ?>
      </ol>
    </div>
    <div class="side-card">
      <h3>公告</h3>
      <ul class="hot-list">
        <?php foreach ($notice as $n): ?>
          <li><a href="/forum/?r=p&id=<?= (int)$n['id'] ?>"><?= e($n['title']) ?></a></li>
        <?php endforeach; ?>
        <?php if (!$notice): ?><li class="muted">暂无公告</li><?php endif; ?>
      </ul>
    </div>
  </aside>
</div>
<?php page_foot(); ?>
