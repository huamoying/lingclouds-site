<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';
page_head('登录 / 注册', 'narrow');
if (current_user()) {
    echo '<div class="empty">你已经登录了，<a class="link" href="/forum/">回社区</a></div>';
    page_foot();
    return;
}
?>
<section class="auth">
  <div class="auth-head">
    <img class="auth-mascot" src="/forum/assets/mascot-chibi.png" alt="凌云社区吉祥物">
    <h1>凌云社区</h1>
    <p>支持邮箱验证码 / 密码两种方式，同一个账号通用</p>
  </div>

  <div class="tabs">
    <button class="tab on" data-tab="code" type="button">验证码登录</button>
    <button class="tab" data-tab="pass" type="button">密码登录</button>
    <button class="tab" data-tab="reg" type="button" id="reg">注册</button>
  </div>

  <!-- 验证码登录 -->
  <form class="pane on" data-pane="code" id="codeForm">
    <label>邮箱</label>
    <input type="email" name="target" placeholder="你的邮箱，用来收验证码" required>
    <div class="code-row">
      <input type="text" name="code" inputmode="numeric" maxlength="6" placeholder="6 位验证码" required>
      <button class="btn btn-ghost" type="button" id="sendCode">获取验证码</button>
    </div>
    <button class="btn btn-primary btn-block" type="submit">登录</button>
    <p class="hint">验证码 3 分钟有效，同一邮箱 60 秒一条、每天最多 5 条</p>
  </form>

  <!-- 密码登录：UID / 邮箱 / 手机号 三种任选 -->
  <form class="pane" data-pane="pass" id="passForm">
    <label>账号</label>
    <input type="text" name="account" placeholder="UID / 邮箱 / 手机号，任填一个" required>
    <label>密码</label>
    <input type="password" name="password" placeholder="密码" required>
    <button class="btn btn-primary btn-block" type="submit">登录</button>
    <p class="hint">UID 就是你的用户编号（个人中心能看到）；邮箱和手机号要在账号里绑过才能用</p>
  </form>

  <!-- 注册 -->
  <form class="pane" data-pane="reg" id="regForm">
    <label>邮箱</label>
    <input type="email" name="email" placeholder="邮箱" required>
    <label>手机号（可选，绑了就能用手机号登录）</label>
    <input type="text" name="phone" placeholder="11 位手机号，可留空" maxlength="11">
    <label>昵称</label>
    <input type="text" name="nickname" placeholder="2-20 个字" maxlength="20" required>
    <label>自定义 UID（可选，留空自动分配 11 位数字）</label>
    <input type="text" name="uid" placeholder="4-20 位字母/数字/下划线/中划线，不能重复" maxlength="20">
    <label>密码</label>
    <input type="password" name="password" placeholder="至少 6 位" minlength="6" required>
    <button class="btn btn-primary btn-block" type="submit">注册并登录</button>
  </form>

  <p class="auth-msg" id="authMsg"></p>
  <p class="hint center">手机号 / 微信登录通道还在接入，暂时用邮箱</p>
</section>
<?php page_foot(); ?>
