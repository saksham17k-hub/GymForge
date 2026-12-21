#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# GYMFORGE — One-Command EC2 Ubuntu 22.04 / 24.04 Setup Script
# Installs & configures:
#   - Apache2 + PHP + extensions (public port 80)
#   - MySQL 8 + gymforge_db + gymforge_user + imports database/database.sql
#   - Jenkins (PRIVATE on 127.0.0.1:8080 + least-privilege sudoers)
#   - phpMyAdmin (PRIVATE on 127.0.0.1:8081 + blowfish_secret)
#   - UFW firewall (locks SSH to your IP if passed; blocks 8080, 8081, 3306)
#
# Usage:
#   sudo bash scripts/setup-gymforge.sh
#   sudo bash scripts/setup-gymforge.sh 203.0.113.25/32
# ==============================================================================

ALLOWED_SSH_CIDR="${1:-}"
APP_DIR="/var/www/html/gymforge"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"
DB_NAME="gymforge_db"
DB_USER="gymforge_user"
CREDS_FILE="/root/gymforge-credentials.txt"

if [[ "${EUID}" -ne 0 ]]; then
  echo "Please run with sudo: sudo bash scripts/setup-gymforge.sh [YOUR_IP/32]"
  exit 1
fi

export DEBIAN_FRONTEND=noninteractive

echo "==> [1/7] Updating Ubuntu packages..."
apt-get update -y
apt-get install -y software-properties-common curl wget rsync unzip git openssl ufw fontconfig openjdk-17-jre

echo "==> [2/7] Installing Apache2, MySQL 8, PHP & extensions..."
apt-get install -y \
  apache2 mysql-server \
  php libapache2-mod-php php-mysql php-mbstring php-xml php-curl php-gd php-zip php-intl
phpenmod mbstring
a2enmod rewrite headers expires
systemctl enable --now apache2 mysql

echo "==> [3/7] Configuring MySQL (${DB_NAME}) & importing schema..."
if [[ -f /etc/gymforge/mysql.cnf ]]; then
  DB_PASS="$(awk -F= '/^password=/{print $2}' /etc/gymforge/mysql.cnf)"
else
  DB_PASS="Gf_$(openssl rand -base64 16 | tr -d '/+=\n')!"
fi

mysql -u root <<EOSQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'127.0.0.1';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
FLUSH PRIVILEGES;
EOSQL

mkdir -p /etc/gymforge
cat > /etc/gymforge/mysql.cnf <<EOF
[client]
host=127.0.0.1
user=${DB_USER}
password=${DB_PASS}
EOF
chmod 600 /etc/gymforge/mysql.cnf

# Import schema + 54 exercises (idempotent)
mysql --defaults-extra-file=/etc/gymforge/mysql.cnf "${DB_NAME}" < "${REPO_ROOT}/database/database.sql"
touch /etc/gymforge/db-import.enabled

echo "==> [4/7] Deploying GYMFORGE to ${APP_DIR} & configuring Apache2..."
mkdir -p "${APP_DIR}/uploads/exercises"
rsync -a --delete \
  --exclude='.git/' \
  --exclude='uploads/exercises/' \
  "${REPO_ROOT}/" "${APP_DIR}/"

chown -R www-data:www-data "${APP_DIR}"
find "${APP_DIR}" -type d -exec chmod 755 {} \;
find "${APP_DIR}" -type f -exec chmod 644 {} \;
chmod -R 775 "${APP_DIR}/uploads"

cat > /etc/apache2/sites-available/gymforge.conf <<EOF
<VirtualHost *:80>
    ServerName _
    DocumentRoot ${APP_DIR}

    <Directory ${APP_DIR}>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    SetEnv GF_DB_HOST 127.0.0.1
    SetEnv GF_DB_NAME ${DB_NAME}
    SetEnv GF_DB_USER ${DB_USER}
    SetEnv GF_DB_PASS ${DB_PASS}
    SetEnv GF_BASE_URL ""

    ErrorLog \${APACHE_LOG_DIR}/gymforge_error.log
    CustomLog \${APACHE_LOG_DIR}/gymforge_access.log combined
</VirtualHost>
EOF

a2dissite 000-default.conf >/dev/null 2>&1 || true
a2ensite gymforge.conf >/dev/null

echo "==> [5/7] Installing & securing phpMyAdmin (PRIVATE 127.0.0.1:8081)..."
echo "phpmyadmin phpmyadmin/reconfigure-webserver multiselect apache2" | debconf-set-selections
echo "phpmyadmin phpmyadmin/dbconfig-install boolean true" | debconf-set-selections
PMA_APP_PASS="$(openssl rand -hex 16)"
echo "phpmyadmin phpmyadmin/mysql/app-pass password ${PMA_APP_PASS}" | debconf-set-selections
echo "phpmyadmin phpmyadmin/app-password-confirm password ${PMA_APP_PASS}" | debconf-set-selections
apt-get install -y phpmyadmin

# Disable public /phpmyadmin on port 80
a2disconf phpmyadmin >/dev/null 2>&1 || true

# Listen strictly on loopback 127.0.0.1:8081
grep -q "127.0.0.1:8081" /etc/apache2/conf-available/listen-local-pma.conf 2>/dev/null || \
  echo "Listen 127.0.0.1:8081" > /etc/apache2/conf-available/listen-local-pma.conf
a2enconf listen-local-pma >/dev/null

cat > /etc/apache2/sites-available/phpmyadmin-private.conf <<'EOF'
<VirtualHost 127.0.0.1:8081>
    ServerName 127.0.0.1
    DocumentRoot /usr/share/phpmyadmin

    <Directory /usr/share/phpmyadmin>
        Options SymLinksIfOwnerMatch
        DirectoryIndex index.php
        AllowOverride None
        Require local
    </Directory>

    <Directory /usr/share/phpmyadmin/templates>
        Require all denied
    </Directory>
    <Directory /usr/share/phpmyadmin/libraries>
        Require all denied
    </Directory>
    <Directory /usr/share/phpmyadmin/setup/lib>
        Require all denied
    </Directory>

    <IfModule mod_php.c>
        php_value upload_max_filesize 16M
        php_value post_max_size 20M
        php_value memory_limit 256M
    </IfModule>

    ErrorLog ${APACHE_LOG_DIR}/phpmyadmin_error.log
    CustomLog ${APACHE_LOG_DIR}/phpmyadmin_access.log combined
</VirtualHost>
EOF

BLOWFISH="$(openssl rand -hex 16)"
mkdir -p /etc/phpmyadmin/conf.d
cat > /etc/phpmyadmin/conf.d/security.php <<EOF
<?php
\$cfg['blowfish_secret'] = '${BLOWFISH}';
\$cfg['AllowNoPassword'] = false;
\$cfg['LoginCookieValidity'] = 1800;
EOF
chown root:www-data /etc/phpmyadmin/conf.d/security.php
chmod 640 /etc/phpmyadmin/conf.d/security.php

a2ensite phpmyadmin-private.conf >/dev/null
apache2ctl configtest
systemctl reload apache2

echo "==> [6/7] Installing & securing Jenkins (PRIVATE 127.0.0.1:8080)..."
if ! command -v jenkins >/dev/null 2>&1; then
  wget -qO /usr/share/keyrings/jenkins-keyring.asc \
    https://pkg.jenkins.io/debian-stable/jenkins.io-2023.key
  echo "deb [signed-by=/usr/share/keyrings/jenkins-keyring.asc] https://pkg.jenkins.io/debian-stable binary/" \
    > /etc/apt/sources.list.d/jenkins.list
  apt-get update -y
  apt-get install -y jenkins
fi

mkdir -p /etc/systemd/system/jenkins.service.d
cat > /etc/systemd/system/jenkins.service.d/override.conf <<'EOF'
[Service]
Environment="JENKINS_LISTEN_ADDRESS=127.0.0.1"
Environment="JAVA_OPTS=-Djava.awt.headless=true -Xmx512m"
EOF

# Allow Jenkins to read /etc/gymforge/mysql.cnf for optional DB sync
chown jenkins:jenkins /etc/gymforge/mysql.cnf
chmod 600 /etc/gymforge/mysql.cnf

# Least-privilege sudoers for Jenkins pipeline
cat > /etc/sudoers.d/jenkins-gymforge <<'EOF'
jenkins ALL=(root) NOPASSWD: /usr/bin/rsync, /usr/bin/mkdir, /usr/bin/tar, /usr/bin/rm, /bin/chown, /usr/bin/chown, /usr/bin/find, /bin/chmod, /usr/bin/chmod, /usr/sbin/apache2ctl, /bin/systemctl reload apache2, /usr/bin/systemctl reload apache2, /usr/bin/tail
EOF
chmod 440 /etc/sudoers.d/jenkins-gymforge
visudo -c >/dev/null

systemctl daemon-reload
systemctl enable --now jenkins

echo "==> [7/7] Configuring UFW firewall..."
ufw default deny incoming
ufw default allow outgoing
if [[ -n "${ALLOWED_SSH_CIDR}" ]]; then
  ufw allow from "${ALLOWED_SSH_CIDR}" to any port 22 proto tcp comment 'SSH locked to operator IP'
fi
ufw allow 80/tcp comment 'GYMFORGE Apache2 HTTP'
ufw allow 443/tcp comment 'GYMFORGE Apache2 HTTPS'
ufw deny 8080/tcp comment 'Keep Jenkins private'
ufw deny 8081/tcp comment 'Keep phpMyAdmin private'
ufw deny 3306/tcp comment 'Keep MySQL private'
ufw --force enable

# Wait briefly for Jenkins initial password
sleep 5
JENKINS_PW="$(cat /var/lib/jenkins/secrets/initialAdminPassword 2>/dev/null || echo 'Run: sudo cat /var/lib/jenkins/secrets/initialAdminPassword')"

cat > "${CREDS_FILE}" <<EOF
GYMFORGE Credentials (Saved $(date))
====================================
MySQL / phpMyAdmin:
  Database : ${DB_NAME}
  Username : ${DB_USER}
  Password : ${DB_PASS}

Jenkins Initial Admin Password:
  ${JENKINS_PW}

GYMFORGE App Demo Accounts (seeded automatically on first page visit):
  Admin   : admin@gymforge.local   / Admin@123
  Trainer : trainer@gymforge.local / Trainer@123
  Member  : member@gymforge.local  / Member@123
EOF
chmod 600 "${CREDS_FILE}"

echo ""
echo "=================================================================="
echo " GYMFORGE + Jenkins + phpMyAdmin Setup Complete!"
echo "=================================================================="
echo " Public App   : http://<EC2_PUBLIC_IP>/"
echo ""
echo " Open BOTH Jenkins & phpMyAdmin safely (run on your laptop):"
echo "   ssh -i your-key.pem -L 8080:127.0.0.1:8080 -L 8081:127.0.0.1:8081 ubuntu@<EC2_PUBLIC_IP>"
echo ""
echo "   -> Jenkins    : http://127.0.0.1:8080"
echo "   -> phpMyAdmin : http://127.0.0.1:8081"
echo ""
echo " Saved credentials (root-only): sudo cat ${CREDS_FILE}"
echo "------------------------------------------------------------------"
echo " phpMyAdmin Login : ${DB_USER} / ${DB_PASS}"
echo " Jenkins Password : ${JENKINS_PW}"
echo "=================================================================="
