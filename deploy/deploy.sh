#!/usr/bin/env bash
# =============================================================================
# 凌云社区 · 从仓库一键部署脚本（官网 www/ + 论坛 forum/）
# 适用：Ubuntu 22.04 / Debian 12，PHP 8.1 + SQLite + Nginx + PHP-FPM
#
# 用法：
#   git clone <你的仓库地址> lingclouds-site
#   cd lingclouds-site
#   sudo bash deploy/deploy.sh
#
# 可选环境变量：
#   WEB_ROOT=/var/www/lingclouds   站点落地目录
#   DOMAIN=lingclouds.dpdns.org    站点域名（写入 nginx server_name）
#   WITH_TUNNEL=1                  1=启动 cloudflared 隧道，0=不启动
#
# 说明：本脚本只在本机部署并启动服务；GitHub 仓库本身不是 7×24 服务器，
#       能否长期在线取决于所使用主机是否常驻、容器是否会被回收。
# =============================================================================
set -e

WEB_ROOT="${WEB_ROOT:-/var/www/lingclouds}"
DOMAIN="${DOMAIN:-lingclouds.dpdns.org}"
WITH_TUNNEL="${WITH_TUNNEL:-0}"
INDEXNOW_KEY="b9d7042251aa26276f0fc58f0b8e8661"

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"
NGINX_CONF_SRC="$SCRIPT_DIR/ling-nginx.conf"

echo "==> 仓库根   : $REPO_ROOT"
echo "==> 站点目录 : $WEB_ROOT"
echo "==> 域名     : $DOMAIN"

# ---------- 1. 安装依赖 ----------
echo "==> 1. 安装 PHP-FPM / Nginx / 扩展（已装则跳过）"
sudo DEBIAN_FRONTEND=noninteractive apt-get update -qq
sudo DEBIAN_FRONTEND=noninteractive apt-get install -y -qq \
  php8.1-fpm php8.1-sqlite3 php8.1-gd php8.1-mbstring php8.1-xml php8.1-curl \
  nginx unzip curl

# ---------- 2. 拷贝官网与论坛 ----------
echo "==> 2. 拷贝站点文件到 $WEB_ROOT"
sudo mkdir -p "$WEB_ROOT"
sudo cp -a "$REPO_ROOT/www/." "$WEB_ROOT/"
sudo rm -rf "$WEB_ROOT/forum"
sudo cp -a "$REPO_ROOT/forum" "$WEB_ROOT/forum"

# ---------- 3. IndexNow 密钥文件 ----------
echo "$INDEXNOW_KEY" | sudo tee "$WEB_ROOT/$INDEXNOW_KEY.txt" >/dev/null
sudo chmod 644 "$WEB_ROOT/$INDEXNOW_KEY.txt"

# ---------- 4. 目录授权 ----------
echo "==> 3. 授权论坛可写目录"
sudo mkdir -p "$WEB_ROOT/forum/data" "$WEB_ROOT/forum/uploads/avatars"
sudo chown -R www-data:www-data "$WEB_ROOT/forum/data" "$WEB_ROOT/forum/uploads"
sudo chmod -R 775 "$WEB_ROOT/forum/data" "$WEB_ROOT/forum/uploads"

# ---------- 5. 启动 PHP-FPM ----------
echo "==> 4. 启动 PHP-FPM"
sudo mkdir -p /run/php
if ! pgrep -f 'php-fpm8.1' >/dev/null 2>&1; then
  sudo nohup php-fpm8.1 -F >/tmp/php8.1-fpm.log 2>&1 &
  sleep 2
fi

# ---------- 6. 启动站点 Nginx ----------
echo "==> 5. 启动站点 Nginx (127.0.0.1:8088)"
sudo rm -rf /tmp/ling-nginx
sudo mkdir -p /tmp/ling-nginx/body /tmp/ling-nginx/proxy /tmp/ling-nginx/fastcgi
sudo sed -e "s#__WEB_ROOT__#$WEB_ROOT#g" -e "s#__DOMAIN__#$DOMAIN#g" \
  "$NGINX_CONF_SRC" > /tmp/ling-nginx/ling-nginx.conf
sudo nginx -t -c /tmp/ling-nginx/ling-nginx.conf
if ! ss -tlnp | grep -q 127.0.0.1:8088; then
  sudo nginx -c /tmp/ling-nginx/ling-nginx.conf
  sleep 1
fi

# ---------- 7. 可选 cloudflared 隧道 ----------
if [ "$WITH_TUNNEL" = "1" ]; then
  echo "==> 6. 启动 cloudflared 隧道"
  if ! command -v cloudflared >/dev/null 2>&1; then
    curl -fL --max-time 60 -o /tmp/cloudflared \
      https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-linux-amd64
    chmod +x /tmp/cloudflared && sudo mv /tmp/cloudflared /usr/local/bin/cloudflared
  fi
  # 隧道凭证放在本机 ~/.cloudflared/，不随仓库发布（参考 deploy/cloudflared.config.example.yml）
  if [ -f "$HOME/.cloudflared/config.yml" ] && ! pgrep -f 'cloudflared' >/dev/null 2>&1; then
    nohup cloudflared tunnel --config "$HOME/.cloudflared/config.yml" run >/tmp/cloudflared.log 2>&1 &
    sleep 6
  else
    echo "    跳过：未找到 ~/.cloudflared/config.yml 或隧道已在运行"
  fi
else
  echo "==> 6. 跳过 cloudflared 隧道（WITH_TUNNEL=0）"
fi

# ---------- 8. 本地自检 ----------
echo "==> 7. 本地健康检查"
for p in / /robots.txt /sitemap.xml /forum/ "/$INDEXNOW_KEY.txt"; do
  code=$(curl -s -o /dev/null -w "%{http_code}" "http://127.0.0.1:8088$p")
  echo "    $p -> $code"
done

echo "==> 完成。本机: http://127.0.0.1:8088/  论坛: http://127.0.0.1:8088/forum/"
echo "==> 用域名时把解析/反代指向本机 8088 端口；公网示例 https://$DOMAIN/"
