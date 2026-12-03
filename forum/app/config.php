<?php
declare(strict_types=1);

/* 站点基础配置 —— 凌云社区 */
const SITE_NAME   = '凌云社区';
const SITE_SLOGAN = '凌云科技终端有限公司 · 官方社区';
/* 部署到新域名时，只改这里的域名（不带 http://，不要带末尾斜杠） */
const SITE_HOST   = 'lingclouds.dpdns.org';
/* 站点根目录自动按本文件位置推导：forum/app/config.php 的上两级，
   因此仓库克隆到任意目录都能跑，无需写死绝对路径。 */
const SITE_ROOT   = dirname(__DIR__, 2);
const UPLOAD_DIR  = SITE_ROOT . '/forum/uploads';
const UPLOAD_URL  = '/forum/uploads';

/* 数据库：SQLite 单文件（零维护，整站备份就是拷这个文件） */
const DB_FILE = SITE_ROOT . '/forum/data/forum.db';

/* 邮件 */
const SMTP_HOST    = 'smtp.yeah.net';
const SMTP_PORT    = 465;
const SMTP_USER    = 'lingclouds@yeah.net';
const SMTP_PASS    = 'FTvrhCjgK9iF4BGA';
const SMTP_FROM    = 'lingclouds@yeah.net';
const SMTP_FROM_NAME = '凌云科技终端有限公司';
const MAIL_SUBJECT = '凌云科技终端有限公司动态验证码';

/* 验证码规则 */
const CODE_TTL_MIN          = 3;
const CODE_COOLDOWN_SEC     = 60;
const CODE_TARGET_DAILY_MAX = 5;
const CODE_MAX_ATTEMPTS     = 5;

/* 行为限制 */
const POST_MIN_INTERVAL_SEC    = 30;
const COMMENT_MIN_INTERVAL_SEC = 10;
const AVATAR_MAX_BYTES = 3 * 1024 * 1024;
const MAX_UPLOAD_BYTES = 5 * 1024 * 1024;
const ALLOWED_IMAGE_EXT = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

/* 等级：按活跃度自动算，无需人工控制
   score 来源：发帖 +5 / 评论 +2 / 被点赞 +3
   档位见下，上限 Lv10 */
const LEVEL_MIN_SCORE = [0, 50, 150, 400, 900, 1800, 3500, 6500, 12000, 20000];

/* 巡查词库：命中先挂待审 */
const SPAM_WORDS = [
  '加微信', '加QQ', '代开发票', '刷单', '兼职日结', '网赚', '博彩', '时时彩',
  '办证', '免考包过', '裸聊', '色情', '出售账号', '低价出币', '跑分',
];
