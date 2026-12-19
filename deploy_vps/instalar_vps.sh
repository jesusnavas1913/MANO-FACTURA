#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
#  MAX AHORRO MAYORISTA (MANO-FACTURA) — INSTALADOR AUTOMATICO VPS 24/7
#  Compatible con Ubuntu 22.04 LTS y Ubuntu 24.04 LTS (minimo 2 GB RAM)
#  Instala: Apache2 + PHP + MariaDB + Dolibarr/MaxPOS + Bot WhatsApp IA (Node 22)
#           + Firewall UFW + Backup diario automatico + HTTPS opcional (Certbot)
# ==============================================================================

REPO_URL="https://github.com/jesusnavas1913/MANO-FACTURA.git"
APP_DIR="/var/www/maxahorro"
DB_NAME="dolibarr"
DB_USER="dolibarr_app"
DOMAIN=""
EMAIL=""
SQL_FILE=""

while [[ $# -gt 0 ]]; do
  case "$1" in
    --domain) DOMAIN="${2:-}"; shift 2 ;;
    --email)  EMAIL="${2:-}"; shift 2 ;;
    --sql)    SQL_FILE="${2:-}"; shift 2 ;;
    *) echo "Opcion desconocida: $1"; exit 1 ;;
  esac
done

if [[ "$EUID" -ne 0 ]]; then
  echo "[ERROR] Ejecuta este instalador como root: sudo bash $0"
  exit 1
fi

# Auto-detectar respaldo SQL subido a /root si no se paso --sql
if [[ -z "$SQL_FILE" ]]; then
  if [[ -f "/root/dolibarr_maxahorro.sql.gz" ]]; then
    SQL_FILE="/root/dolibarr_maxahorro.sql.gz"
  elif [[ -f "/root/dolibarr_maxahorro.sql" ]]; then
    SQL_FILE="/root/dolibarr_maxahorro.sql"
  fi
fi

echo "======================================================================"
echo "  INSTALANDO MAX AHORRO MAYORISTA + BOT WHATSAPP IA 24/7"
echo "======================================================================"
echo "  Directorio : $APP_DIR"
echo "  Dominio    : ${DOMAIN:-'(solo IP por ahora)'}"
echo "  Backup SQL : ${SQL_FILE:-'(sin archivo SQL — BD vacia)'}"
echo "======================================================================"

export DEBIAN_FRONTEND=noninteractive

echo "[1/9] Actualizando paquetes e instalando Apache, PHP, MariaDB y utilidades..."
apt-get update -y
apt-get install -y \
  apache2 mariadb-server \
  php libapache2-mod-php php-mysql php-gd php-curl php-intl \
  php-mbstring php-zip php-xml php-soap php-bcmath \
  git curl ca-certificates gnupg ufw certbot python3-certbot-apache gzip

echo "[2/9] Instalando Node.js 22 LTS (para el Bot WhatsApp IA)..."
NODE_MAJOR=0
if command -v node >/dev/null 2>&1; then
  NODE_MAJOR=$(node -v | sed -E 's/^v([0-9]+).*/\1/')
fi
if [[ "$NODE_MAJOR" -lt 20 ]]; then
  curl -fsSL https://deb.nodesource.com/setup_22.x | bash -
  apt-get install -y nodejs
fi
echo "  Node activo: $(node -v) | npm: $(npm -v)"

echo "[3/9] Configurando Firewall UFW (solo SSH 22, HTTP 80, HTTPS 443)..."
ufw allow OpenSSH >/dev/null 2>&1 || ufw allow 22/tcp >/dev/null 2>&1
ufw allow 80/tcp >/dev/null 2>&1
ufw allow 443/tcp >/dev/null 2>&1
ufw --force enable >/dev/null 2>&1 || true

echo "[4/9] Clonando/actualizando codigo de MANO-FACTURA desde GitHub..."
if [[ -d "$APP_DIR/.git" ]]; then
  cd "$APP_DIR"
  git fetch origin main
  git reset --hard origin/main
else
  rm -rf "$APP_DIR"
  git clone --depth 1 "$REPO_URL" "$APP_DIR"
fi

mkdir -p "$APP_DIR/documents/maxpos_backups"

echo "[5/9] Configurando MariaDB segura y base de datos '$DB_NAME'..."
systemctl enable --now mariadb

CREDS_FILE="/root/CREDENCIALES_MAXAHORRO.txt"
if [[ -f "$CREDS_FILE" ]] && grep -q '^DB_PASS=' "$CREDS_FILE"; then
  DB_PASS=$(grep '^DB_PASS=' "$CREDS_FILE" | head -n1 | cut -d'=' -f2-)
else
  DB_PASS=$(tr -dc 'A-Za-z0-9' </dev/urandom | head -c 24)
fi

mariadb <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
CREATE USER IF NOT EXISTS '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL

if [[ -n "$SQL_FILE" && -f "$SQL_FILE" ]]; then
  echo "  Importando respaldo real ($SQL_FILE)..."
  if [[ "$SQL_FILE" == *.gz ]]; then
    gunzip -c "$SQL_FILE" | mariadb "$DB_NAME"
  else
    mariadb "$DB_NAME" < "$SQL_FILE"
  fi
  PROD_COUNT=$(mariadb -N -B "$DB_NAME" -e "SELECT COUNT(*) FROM llx_product WHERE tosell=1;" 2>/dev/null || echo "0")
  echo "  Respaldo importado OK -> Productos activos en catalogo: $PROD_COUNT"
else
  echo "  [AVISO] No se encontro archivo SQL en /root. La BD quedo creada y lista para importar."
fi

echo "[6/9] Generando conf.php seguro para Linux/HTTPS y bloqueando /install..."
UNIQUE_ID=$(tr -dc 'a-f0-9' </dev/urandom | head -c 64)
cat > "$APP_DIR/htdocs/conf/conf.php" <<PHP
<?php
// Generado automaticamente por instalar_vps.sh para Max Ahorro Mayorista (24/7)
\$_maxpos_is_https = (!empty(\$_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower(\$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
	|| (!empty(\$_SERVER['HTTPS']) && \$_SERVER['HTTPS'] !== 'off');
if (\$_maxpos_is_https) {
	\$_SERVER['HTTPS'] = 'on';
}
\$_maxpos_proto = \$_maxpos_is_https ? 'https' : 'http';
\$_maxpos_host = !empty(\$_SERVER['HTTP_HOST']) ? \$_SERVER['HTTP_HOST'] : 'localhost';
\$dolibarr_main_url_root = \$_maxpos_proto . '://' . \$_maxpos_host;
\$dolibarr_main_document_root = '${APP_DIR}/htdocs';
\$dolibarr_main_url_root_alt = '/custom';
\$dolibarr_main_document_root_alt = '${APP_DIR}/htdocs/custom';
\$dolibarr_main_data_root = '${APP_DIR}/documents';
\$dolibarr_main_db_host = '127.0.0.1';
\$dolibarr_main_db_port = '3306';
\$dolibarr_main_db_name = '${DB_NAME}';
\$dolibarr_main_db_prefix = 'llx_';
\$dolibarr_main_db_user = '${DB_USER}';
\$dolibarr_main_db_pass = '${DB_PASS}';
\$dolibarr_main_db_type = 'mysqli';
\$dolibarr_main_db_character_set = 'utf8mb4';
\$dolibarr_main_db_collation = 'utf8mb4_unicode_ci';
\$dolibarr_main_authentication = 'dolibarr';
\$dolibarr_main_prod = '1';
\$dolibarr_main_force_https = '0';
\$dolibarr_main_restrict_os_commands = 'mariadb-dump, mysqldump, mysql, mariadb, ls, tar, gzip, bzip2, zstd';
\$dolibarr_main_restrict_eval_methods = 'getDolGlobalString, getDolGlobalInt, getDolCurrency, getDolEntity, getDolDBType, fetchNoCompute, hasRight, isAdmin, isModEnabled, isStringVarMatching, dolSort, abs, min, max, round, dol_now, preg_match';
\$dolibarr_nocsrfcheck = '0';
\$dolibarr_main_instance_unique_id = '${UNIQUE_ID}';
\$dolibarr_mailing_limit_sendbyweb = '0';
\$dolibarr_mailing_limit_sendbycli = '0';
\$dolibarr_main_distrib = 'standard';
PHP

touch "$APP_DIR/documents/install.lock"
chown -R www-data:www-data "$APP_DIR/documents" "$APP_DIR/htdocs/conf" "$APP_DIR/maxpos_bot"
chmod 440 "$APP_DIR/htdocs/conf/conf.php"

echo "[7/9] Instalando y dejando 24/7 el Bot WhatsApp IA (systemd: maxpos-bot)..."
cat > "$APP_DIR/maxpos_bot/.env" <<ENV
DB_HOST=127.0.0.1
DB_PORT=3306
DB_USER=${DB_USER}
DB_PASS=${DB_PASS}
DB_NAME=${DB_NAME}
ENV
chown www-data:www-data "$APP_DIR/maxpos_bot/.env"
chmod 600 "$APP_DIR/maxpos_bot/.env"

# Si se subio config.json del PC (clave Groq + textos del negocio), copiarlo con permisos seguros
if [[ -f "/root/bot_config.json" ]]; then
  cp /root/bot_config.json "$APP_DIR/maxpos_bot/config.json"
  chown www-data:www-data "$APP_DIR/maxpos_bot/config.json"
  chmod 600 "$APP_DIR/maxpos_bot/config.json"
fi

cd "$APP_DIR/maxpos_bot"
npm install --omit=dev --no-audit --no-fund
chown -R www-data:www-data "$APP_DIR/maxpos_bot"

cat > /etc/systemd/system/maxpos-bot.service <<UNIT
[Unit]
Description=MaxPOS Bot WhatsApp IA (24/7)
After=network-online.target mariadb.service
Wants=network-online.target

[Service]
Type=simple
User=www-data
Group=www-data
WorkingDirectory=${APP_DIR}/maxpos_bot
EnvironmentFile=${APP_DIR}/maxpos_bot/.env
ExecStart=/usr/bin/node server.js
Restart=always
RestartSec=4
StandardOutput=journal
StandardError=journal

[Install]
WantedBy=multi-user.target
UNIT

systemctl daemon-reload
systemctl enable --now maxpos-bot.service
systemctl restart maxpos-bot.service

echo "[8/9] Configurando Apache VirtualHost seguro y PHP..."
PHP_INI_DIR=$(php -r 'echo dirname(php_ini_loaded_file());' 2>/dev/null || true)
for ini in /etc/php/*/apache2/php.ini; do
  [[ -f "$ini" ]] || continue
  sed -i 's/^upload_max_filesize.*/upload_max_filesize = 32M/' "$ini"
  sed -i 's/^post_max_size.*/post_max_size = 36M/' "$ini"
  sed -i 's/^memory_limit.*/memory_limit = 256M/' "$ini"
  sed -i 's/^max_execution_time.*/max_execution_time = 120/' "$ini"
  sed -i 's|^;\?date\.timezone.*|date.timezone = America/Bogota|' "$ini"
done

SERVER_NAME="${DOMAIN:-_}"
cat > /etc/apache2/sites-available/maxahorro.conf <<APACHE
<VirtualHost *:80>
    ServerName ${SERVER_NAME}
    DocumentRoot ${APP_DIR}/htdocs

    <Directory ${APP_DIR}/htdocs>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    <LocationMatch "(?i)^/(install|conf|phpmyadmin)">
        Require all denied
    </LocationMatch>

    ErrorLog \${APACHE_LOG_DIR}/maxahorro_error.log
    CustomLog \${APACHE_LOG_DIR}/maxahorro_access.log combined
</VirtualHost>
APACHE

a2enmod rewrite headers >/dev/null 2>&1 || true
a2dissite 000-default.conf >/dev/null 2>&1 || true
a2ensite maxahorro.conf >/dev/null 2>&1
apache2ctl configtest
systemctl enable --now apache2
systemctl restart apache2

if [[ -n "$DOMAIN" ]]; then
  echo "  Solicitando certificado HTTPS gratis (Let's Encrypt) para $DOMAIN..."
  if [[ -n "$EMAIL" ]]; then
    certbot --apache -d "$DOMAIN" --non-interactive --agree-tos -m "$EMAIL" --redirect || true
  else
    certbot --apache -d "$DOMAIN" --non-interactive --agree-tos --register-unsafely-without-email --redirect || true
  fi
fi

echo "[9/9] Activando respaldo automatico diario a las 2:00 AM..."
mkdir -p /root/backups_maxahorro
cat > /etc/cron.d/maxahorro-backup <<CRON
0 2 * * * root mariadb-dump --single-transaction --routines --triggers ${DB_NAME} | gzip > /root/backups_maxahorro/dolibarr_\$(date +\%Y\%m\%d).sql.gz && find /root/backups_maxahorro -name 'dolibarr_*.sql.gz' -mtime +14 -delete
CRON
chmod 644 /etc/cron.d/maxahorro-backup

SERVER_IP=$(curl -fsS --max-time 5 https://api.ipify.org 2>/dev/null || hostname -I | awk '{print $1}')
PROTO="http"
HOST_SHOW="${SERVER_IP}"
if [[ -n "$DOMAIN" ]]; then
  PROTO="https"
  HOST_SHOW="$DOMAIN"
fi

cat > "$CREDS_FILE" <<CRED
# CREDENCIALES LOCALES DEL VPS MAX AHORRO MAYORISTA (NO COMPARTIR)
DB_NAME=${DB_NAME}
DB_USER=${DB_USER}
DB_PASS=${DB_PASS}
PANEL_MAXPOS=${PROTO}://${HOST_SHOW}/custom/maxpos/index.php
CAJA_TPV=${PROTO}://${HOST_SHOW}/takepos/index.php
BOT_PANEL=${PROTO}://${HOST_SHOW}/custom/maxpos/index.php?tab=bot
CRED
chmod 600 "$CREDS_FILE"

sleep 2
BOT_STATUS=$(curl -fsS --max-time 4 http://127.0.0.1:3850/status 2>/dev/null | head -c 160 || echo "iniciando...")

echo ""
echo "======================================================================"
echo "  INSTALACION COMPLETADA 100% — MAX AHORRO MAYORISTA 24/7"
echo "======================================================================"
echo "  Panel MaxPOS    : ${PROTO}://${HOST_SHOW}/custom/maxpos/index.php"
echo "  Caja TakePOS    : ${PROTO}://${HOST_SHOW}/takepos/index.php"
echo "  Bot WhatsApp IA : ${PROTO}://${HOST_SHOW}/custom/maxpos/index.php?tab=bot"
echo "  Credenciales BD : $CREDS_FILE"
echo "  Estado Bot 24/7 : $BOT_STATUS"
echo "======================================================================"
echo "  IMPORTANTE:"
echo "  1. Entra al Bot WhatsApp IA y escanea el QR para vincular tu WhatsApp 24/7."
echo "  2. Cambia la clave de 'admin' en Dolibarr por una contrasena fuerte."
echo "======================================================================"
