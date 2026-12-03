<?php
declare(strict_types=1);

function page_head(string $title, string $extraClass = ''): void
{
    $me = current_user();
    $reqUri = (string)($_SERVER['REQUEST_URI'] ?? '/forum/');
    $canon  = 'https://' . SITE_HOST . (parse_url($reqUri, PHP_URL_PATH) ?: '/forum/');
    ?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($title) ?> · <?= e(SITE_NAME) ?></title>
<meta name="description" content="凌云社区：技术、产品、地震预警交流社区，开发者与爱好者一起聊点真东西。">
<meta name="keywords" content="凌云社区,凌云科技,论坛,技术交流,地震预警,AI,二次元">
<meta name="theme-color" content="#8fd3ec">
<link rel="canonical" href="<?= e($canon) ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= e(SITE_NAME) ?>">
<meta property="og:title" content="<?= e($title) ?> · <?= e(SITE_NAME) ?>">
<meta property="og:description" content="凌云社区：技术、产品、地震预警交流社区。">
<meta property="og:url" content="<?= e($canon) ?>">
<meta property="og:image" content="https://<?= e(SITE_HOST) ?>/forum/assets/mascot-hero.png">
<meta name="twitter:card" content="summary">
<link rel="stylesheet" href="/forum/assets/style.css?v=20261201k">
<link rel="icon" href="/assets/icon-192.png">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
</head>
<body class="<?= e($extraClass) ?>">
<header class="nav">
  <div class="nav-inner">
    <a class="brand" href="/forum/">
      <img class="brand-logo" src="/forum/assets/logo.png?v=2" alt="凌云社区">
      <span class="brand-txt"><?= e(SITE_NAME) ?></span>
    </a>
    <nav class="nav-links">
      <a href="/forum/">社区</a>
      <a href="/forum/?board=notice">公告</a>
      <a href="/">官网</a>
      <a href="/quake/">地震预警</a>
    </nav>
    <div class="nav-right">
      <?php if ($me): ?>
        <a class="btn btn-primary btn-sm" href="/forum/?r=submit">发帖</a>
        <?php if (is_admin($me)): ?><a class="btn btn-ghost btn-sm" href="/forum/?r=admin">后台</a><?php endif; ?>
        <a class="nav-user" href="/forum/?r=me">
          <?= avatar_html($me, 32) ?>
          <span class="nav-name"><?= e($me['nickname']) ?><?= badge_html($me) ?><?= level_html($me) ?></span>
        </a>
      <?php else: ?>
        <a class="btn btn-ghost btn-sm" href="/forum/?r=login">登录</a>
        <a class="btn btn-primary btn-sm" href="/forum/?r=login#reg">注册</a>
      <?php endif; ?>
    </div>
  </div>
</header>
<main class="wrap <?= e($extraClass) ?>">
<?php
}

function page_foot(): void
{
    ?>
</main>
<footer class="foot">
  <div class="foot-inner">
    <span>© <?= date('Y') ?> 凌云科技终端有限公司 · <?= e(SITE_NAME) ?></span>
    <span class="foot-sub"><?= e(SITE_SLOGAN) ?></span>
  </div>
</footer>
<script src="/forum/assets/app.js?v=20261201c"></script>
</body>
</html>
<?php
}
