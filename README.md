# 凌云社区 · 官网 + 论坛整站源码

官网静态页 + PHP 8 论坛（SQLite 单文件，无需 MySQL）。本仓库用于备份代码、在新环境一键拉起重部署。

---

## ⚠️ 上传 GitHub 前必读（安全）

仓库里目前带了**可直接运行**的现成配置，但同时含有敏感信息，公开仓库会被爬取：

| 敏感项 | 位置 | 风险 |
| --- | --- | --- |
| 邮箱 SMTP 授权码 | `forum/app/config.php` → `SMTP_PASS` | 别人可盗用你的邮箱发验证码邮件 |
| 管理员邮箱 / 明文密码 | `forum/init_db.php` 第 52–53 行 | 别人可直接登录后台 |
| 现有账号 / 帖子数据 | `forum/data/forum.db` | 用户信息随仓库外泄 |

**二选一：**

1. **仓库设为 Private（私有）**——最省事，不改代码也能备份。
2. **要公开（Public）**——上传前必须先处理：
   - 把 `forum/app/config.php` 里的 `SMTP_PASS` 改成空串或新授权码；可对照 `deploy/config.example.php`。
   - 改 `forum/init_db.php` 里的管理员邮箱 `$adminEmail` 和密码 `$adminPass`。
   - 删除 `forum/data/forum.db`（首次访问 `/forum/init_db.php` 会按 `forum/sql/schema.sql` 自动重建空库）。

---

## 仓库目录结构

```
lingclouds-site/
├── www/                        # 官网（纯静态，可直接挂 GitHub Pages）
│   ├── index.html              # 官网首页
│   ├── about/                  # 关于页
│   ├── assets/                 # 图片 / 样式资源
│   ├── download/               # 证书、安装包下载
│   ├── quake/                  # 地震预警子页面 + PWA
│   ├── sw.js / manifest.json   # PWA 离线缓存
│   └── b9d70422….txt           # IndexNow 密钥文件
│
├── forum/                      # PHP 论坛（动态，需 PHP 运行时）
│   ├── index.php               # 前台入口
│   ├── api.php                 # 登录 / 发帖 / 评论 / 点赞 / 头像 / 后台接口
│   ├── init_db.php             # 初始化 / 升级数据库（可反复执行，不清空数据）
│   ├── sitemap.php             # 动态站点地图
│   ├── app/
│   │   ├── config.php          # 站点、数据库、SMTP、限制规则配置
│   │   ├── db.php              # SQLite 封装
│   │   ├── mailer.php          # SMTP 发信
│   │   └── util.php            # 工具函数
│   ├── views/                  # 页面模板（首页/登录/发帖/帖子/我的/后台）
│   ├── assets/                 # 论坛前端 JS / CSS / 图片 / 背景
│   ├── sql/schema.sql          # 建表结构
│   ├── data/forum.db           # SQLite 数据库（运行时数据，见上方安全说明）
│   └── uploads/                # 头像 / 发帖图片上传目录
│
├── deploy/
│   ├── deploy.sh              # ★ 从仓库一键部署到 Ubuntu 主机/容器
│   ├── ling-nginx.conf          # Nginx 站点配置（127.0.0.1:8088）
│   ├── config.example.php       # 脱敏配置模板（参考用）
│   └── cloudflared.config.example.yml  # 隧道配置示例（凭证不入库）
│
├── docs/安装说明.txt             # 原始部署说明（账号规则、等级、认证等）
└── .gitignore
```

---

## 关于「传仓库后能不能保持久一点」——先说清楚

**GitHub 仓库本身只是存代码的地方，不是一台 7×24 在跑的服务器。** 把代码 push 上去，不等于网站就一直在线上。能否长期在线，取决于你把它跑在哪：

| 方案 | 官网 www/ | 论坛 forum/ | 能否长期在线 |
| --- | --- | --- | --- |
| **GitHub Pages** | ✅ 可直接托管静态页 | ❌ 跑不了 PHP | 官网静态页可长期免费；论坛不行 |
| **自有云主机 / 容器**（clone 仓库后跑脚本） | ✅ | ✅ | 主机不被回收就在；容器被回收后可重新 clone + 跑脚本恢复 |
| **支持 PHP 的 PaaS**（Render / Railway / Zeabur 等，从仓库部署） | ✅ | ✅ | 看平台免费额度与休眠策略，免费档一般会休眠或有额度限制 |

> 仓库真正的价值：服务器/容器被回收后，不用再手动传整站包，`git clone` 下来跑一次部署脚本即可恢复。**它不能解决「容器被回收」这个根本问题**——那是运行环境决定的。

---

## 部署方式 A：自有 Ubuntu 22.04 主机 / 容器（最直接）

### 1. 安装 Git 并拉仓库

```bash
sudo apt-get update && sudo apt-get install -y git
git clone <你的仓库地址> lingclouds-site
cd lingclouds-site
```

### 2. 跑一键部署脚本

```bash
sudo bash deploy/deploy.sh
```

脚本自动完成：装 PHP-FPM 及扩展 → 同步 `www/`、`forum/` 到 `/var/www/lingclouds` → 写 IndexNow 密钥 → 授权上传目录 → 启动 PHP-FPM、Nginx（`127.0.0.1:8088`）→ 自检。

### 3. 验证

本地自检（脚本结尾会自动跑一遍）：

```bash
curl -I http://127.0.0.1:8088/          # 官网
curl -I http://127.0.0.1:8088/forum/    # 论坛
```

### 4. 对外暴露（二选一）

- **域名 + Cloudflare 隧道**：把隧道凭证 json 和 `config.yml` 放到本机 `~/.cloudflared/`（参考 `deploy/cloudflared.config.example.yml`），脚本会自动起 `cloudflared`；凭证**不要**提交进仓库。
- **直接绑域名 / 端口**：把 Nginx `deploy/ling-nginx.conf` 里的 `listen 127.0.0.1:8088` 改成对外端口，或在前面再挂一层反代。

### 可选：自定义落地目录

```bash
sudo WEB_ROOT=/opt/lingclouds bash deploy/deploy.sh
```

> 注意：改了 `WEB_ROOT` 后，还要同步改 `forum/app/config.php` 里的 `SITE_ROOT`，以及 `deploy/ling-nginx.conf` 里的 `root`。

---

## 部署方式 B：从仓库连到 PaaS（论坛需 PHP 运行时）

1. 在 PaaS 新建项目，关联本仓库。
2. 运行环境选 **PHP 8.1+**，启动命令一般为启动 PHP 内置服务器或接 FPM + Nginx，文档根指向 `www/`，论坛位于 `/forum/`。
3. 确保 `forum/data`、`forum/uploads` 可写；SQLite 文件落在持久化磁盘上，否则重启后数据丢失。
4. 免费档多数会休眠或有流量/时长限制，长期稳定仍建议常驻主机。

> GitHub Pages 只能发布 `www/` 静态官网；把 `www/` 设为 Pages 发布目录即可，论坛部分需另找 PHP 托管。

---

## 内置账号与规则（详见 `docs/安装说明.txt`）

- **超级管理员**：邮箱 `lingclouds@yeah.net`，初始密码见 `forum/init_db.php`（上线前请改）。
- **登录方式**：UID（11 位数字）/ 邮箱 / 手机号三选一；也可用邮箱 6 位动态验证码登录。
- **等级**：Lv1–Lv10 自动按活跃度计算（发帖 +5、评论 +2、被点赞 +3）。
- **官方认证**：后台「用户管理」授予，实心圆 + 白对勾角标（红 / 黄 / 蓝）。
- **SMTP**：在 `forum/app/config.php` 配置；若主机封 465 端口，换其他 SMTP 服务商改 4 个常量即可。

---

## 本地开发 / 调试备忘

- 改完论坛代码，数据库有结构变动时，访问一次 `/forum/init_db.php` 自检补表（不清空已有数据）。
- 上传图片超过默认限制时，改 `config.php` 里的 `AVATAR_MAX_BYTES` / `MAX_UPLOAD_BYTES`，并调 Nginx `client_max_body_size`。
- 爬虫收录：`/sitemap.xml` 由 `forum/sitemap.php` 动态生成；IndexNow 密钥文件在官网根目录。
