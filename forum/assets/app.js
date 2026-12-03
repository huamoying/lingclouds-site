(function () {
  const CSRF = (document.querySelector('meta[name=csrf]') || {}).content || '';
  const API = '/forum/api.php?action=';

  function toast(msg, isErr) {
    let el = document.querySelector('.toast');
    if (!el) {
      el = document.createElement('div');
      el.className = 'toast';
      document.body.appendChild(el);
    }
    el.textContent = msg;
    el.classList.toggle('err', !!isErr);
    requestAnimationFrame(() => el.classList.add('on'));
    clearTimeout(el._t);
    el._t = setTimeout(() => el.classList.remove('on'), 2600);
  }

  async function post(action, data, isForm) {
    const opts = { method: 'POST', credentials: 'same-origin' };
    if (isForm) {
      data.append('csrf', CSRF);
      opts.body = data;
    } else {
      data.csrf = CSRF;
      opts.body = new URLSearchParams(data);
      opts.headers = { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' };
    }
    const res = await fetch(API + action, opts);
    let json;
    try { json = await res.json(); } catch (e) { throw new Error('服务器返回异常（' + res.status + '）'); }
    if (!json.ok) throw new Error(json.msg || '操作失败');
    return json;
  }

  /* 点赞 */
  document.addEventListener('click', async (ev) => {
    const btn = ev.target.closest('.like');
    if (!btn) return;
    ev.preventDefault();
    try {
      const r = await post('like', { post_id: btn.dataset.id });
      btn.classList.toggle('on', r.liked);
      const ico = btn.querySelector('.like-ico');
      const num = btn.querySelector('.like-num');
      if (ico) ico.textContent = r.liked ? '♥' : '♡';
      if (num) num.textContent = r.likes;
    } catch (e) {
      toast(e.message, true);
      if (/登录/.test(e.message)) setTimeout(() => location.href = '/forum/?r=login', 600);
    }
  });

  /* 删除帖子：作者本人或管理员 */
  document.addEventListener('click', async (ev) => {
    const del = ev.target.closest('.del-post');
    if (!del) return;
    ev.preventDefault();
    if (!confirm('确定删除这篇帖子吗？删除后不可恢复。')) return;
    try {
      const r = await post('delete_post', { post_id: del.dataset.id });
      toast(r.msg || '已删除');
      setTimeout(() => location.href = '/forum/', 600);
    } catch (e) {
      toast(e.message, true);
      if (/登录/.test(e.message)) setTimeout(() => location.href = '/forum/?r=login', 600);
    }
  });

  /* 登录页 tab */
  const tabs = document.querySelectorAll('.tab');
  if (tabs.length) {
    tabs.forEach(t => t.addEventListener('click', () => {
      tabs.forEach(x => x.classList.remove('on'));
      t.classList.add('on');
      document.querySelectorAll('.pane').forEach(p => p.classList.toggle('on', p.dataset.pane === t.dataset.tab));
    }));
    if (location.hash === '#reg') {
      const rt = document.querySelector('.tab[data-tab="reg"]');
      if (rt) rt.click();
    }
  }

  /* 发送验证码 */
  const sendBtn = document.getElementById('sendCode');
  if (sendBtn) {
    sendBtn.addEventListener('click', async () => {
      const form = document.getElementById('codeForm');
      const target = form.target.value.trim();
      if (!target) return toast('先填邮箱', true);
      sendBtn.disabled = true;
      try {
        const r = await post('send_code', { target });
        toast('验证码已发送，3 分钟内有效');
        let left = 60;
        sendBtn.textContent = left + 's';
        const timer = setInterval(() => {
          left--;
          if (left <= 0) { clearInterval(timer); sendBtn.disabled = false; sendBtn.textContent = '重新获取'; }
          else sendBtn.textContent = left + 's';
        }, 1000);
      } catch (e) {
        toast(e.message, true);
        sendBtn.disabled = false;
        sendBtn.textContent = '获取验证码';
      }
    });
  }

  /* 登录 / 注册表单 */
  function bindAuth(formId, action, slide) {
    const form = document.getElementById(formId);
    if (!form) return;
    form.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      const btn = form.querySelector('button[type=submit]');
      btn.disabled = true;
      const fd = new FormData(form);
      const data = {};
      fd.forEach((v, k) => data[k] = v);
      try {
        const r = await post(action, data);
        toast(r.msg || '成功');
        setTimeout(() => location.href = r.redirect || '/forum/', 500);
      } catch (e) {
        toast(e.message, true);
        btn.disabled = false;
      }
    });
  }
  bindAuth('codeForm', 'login_code');
  bindAuth('passForm', 'login_pass');
  bindAuth('regForm', 'register');

  /* 发帖 */
  const postForm = document.getElementById('postForm');
  if (postForm) {
    const images = [];
    const picker = document.getElementById('filePicker');
    const preview = document.getElementById('previewWrap');
    if (picker) {
      picker.addEventListener('change', async () => {
        for (const f of Array.from(picker.files).slice(0, 9 - images.length)) {
          if (f.size > 5 * 1024 * 1024) { toast('图片超过 5MB：' + f.name, true); continue; }
          const fd = new FormData();
          fd.append('file', f);
          try {
            const r = await post('upload', fd, true);
            images.push(r.url);
            const img = document.createElement('img');
            img.src = r.url;
            preview.appendChild(img);
          } catch (e) { toast(e.message, true); }
        }
        picker.value = '';
      });
    }
    postForm.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      const btn = postForm.querySelector('button[type=submit]');
      btn.disabled = true;
      const data = {
        board_id: postForm.board_id.value,
        title: postForm.title.value.trim(),
        content: postForm.content.value.trim(),
        images: JSON.stringify(images)
      };
      try {
        const r = await post('new_post', data);
        toast(r.msg || '发布成功');
        setTimeout(() => location.href = '/forum/?r=p&id=' + r.id, 600);
      } catch (e) {
        toast(e.message, true);
        btn.disabled = false;
      }
    });
  }

  /* 评论 */
  const cForm = document.getElementById('commentForm');
  if (cForm) {
    cForm.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      const content = cForm.content.value.trim();
      if (!content) return toast('写点什么吧', true);
      try {
        const r = await post('comment', { post_id: cForm.dataset.post, content });
        toast(r.msg || '评论成功');
        setTimeout(() => location.reload(), 600);
      } catch (e) { toast(e.message, true); }
    });
  }

  /* 举报 */
  const reportBtn = document.getElementById('reportBtn');
  if (reportBtn) {
    reportBtn.addEventListener('click', async () => {
      const reason = prompt('举报原因（例如广告、引战、违规内容）');
      if (!reason) return;
      const id = document.querySelector('.like')?.dataset.id;
      try {
        const r = await post('report', { post_id: id, reason });
        toast(r.msg || '已提交');
      } catch (e) { toast(e.message, true); }
    });
  }

  /* 个人资料 */
  const meForm = document.getElementById('meForm');
  if (meForm) {
    meForm.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      try {
        const r = await post('me', { nickname: meForm.nickname.value.trim(), bio: meForm.bio.value.trim() });
        toast(r.msg || '已保存');
        setTimeout(() => location.reload(), 500);
      } catch (e) { toast(e.message, true); }
    });
  }
  const logoutBtn = document.getElementById('logoutBtn');
  if (logoutBtn) {
    logoutBtn.addEventListener('click', async () => {
      try { await post('logout', {}); } catch (e) {}
      location.href = '/forum/';
    });
  }

  /* 自定义 UID */
  const uidForm = document.getElementById('uidForm');
  if (uidForm) {
    uidForm.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      const uid = uidForm.querySelector('input[name=uid]').value.trim();
      try {
        const r = await post('uid', { uid });
        toast(r.msg || 'UID 已更新');
        const el = document.getElementById('myUid');
        if (el) el.textContent = r.uid;
        const msg = document.getElementById('uidMsg');
        if (msg) msg.textContent = '已保存：' + r.uid;
      } catch (e) { toast(e.message, true); }
    });
  }

  /* 上传自定义头像：选图后立即上传并替换显示 */
  const avatarInput = document.getElementById('avatarInput');
  if (avatarInput) {
    avatarInput.addEventListener('change', async () => {
      const f = avatarInput.files[0];
      if (!f) return;
      if (f.size > 3 * 1024 * 1024) return toast('头像不能超过 3MB', true);
      const fd = new FormData();
      fd.append('avatar', f);
      try {
        const r = await post('avatar', fd, true);
        toast(r.msg || '头像已更新');
        const img = document.querySelector('.profile-head .avatar');
        if (img) {
          if (img.tagName === 'IMG') {
            img.src = r.url + '?t=' + Date.now();
          } else {
            const ni = document.createElement('img');
            ni.className = 'avatar';
            ni.src = r.url + '?t=' + Date.now();
            ni.style.width = img.style.width;
            ni.style.height = img.style.height;
            img.replaceWith(ni);
          }
        }
      } catch (e) { toast(e.message, true); }
      avatarInput.value = '';
    });
  }

  /* 后台：官方认证（自定义名称 + 颜色，可设「无」） */
  /* 后台：官方自定义等级（0 = 自动） */
  document.querySelectorAll('.level-select').forEach(sel => {
    sel.addEventListener('change', async () => {
      try {
        const r = await post('admin', { do: 'user_level', user_id: sel.dataset.user, level: sel.value });
        toast(r.msg || '已更新');
        setTimeout(() => location.reload(), 400);
      } catch (e) { toast(e.message, true); }
    });
  });

  document.querySelectorAll('.badge-form').forEach(f => {
    f.addEventListener('click', async (ev) => {
      const none = ev.target.closest('button[data-none]');
      if (!none) return;
      ev.preventDefault();
      try {
        const r = await post('admin', { do: 'user_badge', user_id: f.dataset.user, none: '1' });
        toast(r.msg || '已取消认证');
        setTimeout(() => location.reload(), 400);
      } catch (e) { toast(e.message, true); }
    });
    f.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      const name = f.querySelector('input[name=badge_name]').value.trim();
      const color = f.querySelector('[name=badge_color]').value.trim();
      if (!name) return toast('认证名称不能为空；要取消认证请点「无」', true);
      try {
        const r = await post('admin', {
          do: 'user_badge', user_id: f.dataset.user, badge_name: name, badge_color: color
        });
        toast(r.msg || '已保存');
        setTimeout(() => location.reload(), 400);
      } catch (e) { toast(e.message, true); }
    });
  });

  /* 后台 */
  document.querySelectorAll('.admin-ops').forEach(box => {
    box.addEventListener('click', async (ev) => {
      const btn = ev.target.closest('button[data-do], button[data-post-action]');
      if (!btn) return;
      const doIt = btn.dataset.do;
      const statusMap = { publish: 'published', hide: 'hidden', delete: 'deleted', restore: 'published' };
      let payload = {};
      if (box.dataset.post) {
        payload = { do: 'post_status', post_id: box.dataset.post, status: statusMap[doIt] || 'hidden' };
      } else if (box.dataset.report) {
        if (btn.dataset.postAction !== undefined) {
          const severe = btn.dataset.postAction === 'delete' || btn.dataset.userAction === 'banned';
          if (severe && !confirm('确认执行该处置？删除帖子 / 封禁作者后需要管理员手动恢复。')) return;
          payload = {
            do: 'report_action', report_id: box.dataset.report,
            post_action: btn.dataset.postAction, user_action: btn.dataset.userAction
          };
        } else {
          payload = { do: 'report_done', report_id: box.dataset.report };
        }
      } else if (box.dataset.userStatus) {
        payload = { do: 'user_status', user_id: box.dataset.userStatus, status: doIt };
      }
      try {
        const r = await post('admin', payload);
        toast(r.msg || '已处理');
        setTimeout(() => location.reload(), 500);
      } catch (e) { toast(e.message, true); }
    });
  });

})();
