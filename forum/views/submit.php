<?php
declare(strict_types=1);
require_once __DIR__ . '/layout.php';
page_head('发布新帖', 'narrow');
$me = current_user();
if (!$me) {
    echo '<div class="empty">请先 <a class="link" href="/forum/?r=login">登录</a> 再发帖</div>';
    page_foot();
    return;
}
$boards = all('SELECT * FROM boards WHERE slug <> ? ORDER BY sort ASC', ['notice']);
?>
<section class="editor">
  <h1>发布新帖</h1>
  <form id="postForm">
    <label>版块</label>
    <select name="board_id">
      <?php foreach ($boards as $b): ?>
        <option value="<?= (int)$b['id'] ?>"><?= e($b['name']) ?></option>
      <?php endforeach; ?>
    </select>

    <label>标题</label>
    <input type="text" name="title" maxlength="60" placeholder="4-60 个字，说清楚主题" required>

    <label>正文</label>
    <textarea name="content" rows="10" maxlength="5000" placeholder="正文至少 10 个字。支持换行，图片请用下方上传。" required></textarea>

    <label>图片（最多 9 张，可选）</label>
    <div class="upload-row">
      <input type="file" id="filePicker" accept="image/*" multiple>
      <span class="hint">单张不超过 5MB</span>
    </div>
    <div class="preview" id="previewWrap"></div>

    <button class="btn btn-primary btn-block" type="submit">发布</button>
    <p class="hint" id="postMsg"></p>
  </form>
</section>
<?php page_foot(); ?>
