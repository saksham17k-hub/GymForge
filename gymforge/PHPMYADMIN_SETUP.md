# GYMFORGE — phpMyAdmin Setup Guide (AWS EC2 Ubuntu 22.04 / 24.04 + Apache2)

This guide configures **phpMyAdmin** cleanly alongside **GYMFORGE** (`gymforge_db`) on **Ubuntu 22.04 / 24.04 + Apache2 + MySQL 8** — **without exposing phpMyAdmin to the public internet** (recommended security practice).

---

## Why Use a Private Local Port (`127.0.0.1:8081`)?

Because GYMFORGE runs at `DocumentRoot /var/www/html/gymforge` on public port `80`:
- Leaving default `/phpmyadmin` enabled on port `80` exposes your database login to bots worldwide.
- Serving phpMyAdmin on a **loopback-only Apache VirtualHost (`127.0.0.1:8081`)** keeps your public site clean, blocks scanners completely, and lets you open phpMyAdmin safely via an **SSH tunnel** (just like Jenkins on `8080`).

---

## Step 1: Install phpMyAdmin & Required PHP Extensions

SSH into your EC2 server:
```bash
ssh -i your-key.pem ubuntu@<EC2_PUBLIC_IP>
```

Install phpMyAdmin and extensions:
```bash
sudo apt update
sudo apt install -y phpmyadmin php-mbstring php-zip php-gd php-curl php-xml
```

During the interactive installer prompts:
1. **Web server to reconfigure automatically:** press `Space` to select **`apache2`**, then `Tab` → `Enter`.
2. **Configure database for phpmyadmin with dbconfig-common?:** select **`Yes`**, then enter a strong password for the `phpmyadmin` internal user (or press Enter to auto-generate).

Enable `mbstring`:
```bash
sudo phpenmod mbstring
```

---

## Step 2: Isolate phpMyAdmin From Public Port `80`

Disable the global Apache snippet so `/phpmyadmin` is **NOT** publicly reachable on `http://<EC2_PUBLIC_IP>/phpmyadmin`:
```bash
sudo a2disconf phpmyadmin || true
```

Tell Apache to also listen strictly on loopback port `8081`:
```bash
echo "Listen 127.0.0.1:8081" | sudo tee /etc/apache2/conf-available/listen-local-pma.conf
sudo a2enconf listen-local-pma
```

> **Important:** Do **NOT** add port `8081` to your AWS Security Group. Block it in UFW too:
> ```bash
> sudo ufw deny 8081/tcp
> ```

---

## Step 3: Create Private phpMyAdmin VirtualHost

Create `/etc/apache2/sites-available/phpmyadmin-private.conf`:
```bash
sudo tee /etc/apache2/sites-available/phpmyadmin-private.conf > /dev/null <<'EOF'
<VirtualHost 127.0.0.1:8081>
    ServerName 127.0.0.1
    DocumentRoot /usr/share/phpmyadmin

    <Directory /usr/share/phpmyadmin>
        Options SymLinksIfOwnerMatch
        DirectoryIndex index.php
        AllowOverride None
        Require local
    </Directory>

    # Restrict direct access to internal phpMyAdmin folders
    <Directory /usr/share/phpmyadmin/templates>
        Require all denied
    </Directory>
    <Directory /usr/share/phpmyadmin/libraries>
        Require all denied
    </Directory>
    <Directory /usr/share/phpmyadmin/setup/lib>
        Require all denied
    </Directory>

    # Prevent phpMyAdmin session issues and allow importing large SQL files
    <IfModule mod_php.c>
        php_value upload_max_filesize 16M
        php_value post_max_size 20M
        php_value memory_limit 256M
    </IfModule>

    ErrorLog ${APACHE_LOG_DIR}/phpmyadmin_error.log
    CustomLog ${APACHE_LOG_DIR}/phpmyadmin_access.log combined
</VirtualHost>
EOF
```

Enable the private VirtualHost, test syntax, and reload Apache2:
```bash
sudo a2ensite phpmyadmin-private.conf
sudo apache2ctl configtest
sudo systemctl reload apache2
```

Verify phpMyAdmin is bound **only** to `127.0.0.1:8081` (never `0.0.0.0`):
```bash
ss -tlnp | grep 8081
# Expected: 127.0.0.1:8081
```

---

## Step 4: Set a Strong Blowfish Secret (Fixes Warning Banner)

Generate a random 32-character secret:
```bash
openssl rand -hex 16
```
Open `/etc/phpmyadmin/config.inc.php` (or add a drop-in in `/etc/phpmyadmin/conf.d/security.php`):
```bash
SECRET=$(openssl rand -hex 16)
sudo tee /etc/phpmyadmin/conf.d/security.php > /dev/null <<EOF
<?php
\$cfg['blowfish_secret'] = '${SECRET}';
\$cfg['AllowNoPassword'] = false;
\$cfg['LoginCookieValidity'] = 1800;
EOF
sudo chmod 640 /etc/phpmyadmin/conf.d/security.php
sudo chown root:www-data /etc/phpmyadmin/conf.d/security.php
```

---

## Step 5: Verify MySQL Login Account for phpMyAdmin

On Ubuntu MySQL 8, `root` uses `auth_socket` (so phpMyAdmin rejects `root` password login by default). **Do not weaken `root`** — log in with `gymforge_user`:

```bash
sudo mysql -u root
```
```sql
-- Confirm gymforge_db and gymforge_user exist
CREATE DATABASE IF NOT EXISTS gymforge_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'gymforge_user'@'localhost' IDENTIFIED BY 'GymForge@StrongPass2026!';
GRANT ALL PRIVILEGES ON gymforge_db.* TO 'gymforge_user'@'localhost';
FLUSH PRIVILEGES;
SHOW DATABASES;
EXIT;
```

*(Optional)* If you want a **separate GUI admin account** across all databases (for college demos):
```sql
CREATE USER 'pma_admin'@'localhost' IDENTIFIED BY 'AnotherStrongPass@2026!';
GRANT ALL PRIVILEGES ON *.* TO 'pma_admin'@'localhost' WITH GRANT OPTION;
FLUSH PRIVILEGES;
```

---

## Step 6: Open phpMyAdmin via SSH Tunnel

From your **local laptop/PC**, run:
```bash
ssh -i your-key.pem -L 8081:127.0.0.1:8081 ubuntu@<EC2_PUBLIC_IP>
```
*(You can even tunnel **both Jenkins and phpMyAdmin** in one command!)*
```bash
ssh -i your-key.pem -L 8080:127.0.0.1:8080 -L 8081:127.0.0.1:8081 ubuntu@<EC2_PUBLIC_IP>
```

Keep that terminal open, then browse to:
- **phpMyAdmin:** `http://127.0.0.1:8081/`
- **Jenkins (if tunneled):** `http://127.0.0.1:8080/`

Log in using:
- **Username:** `gymforge_user`
- **Password:** *(your `gymforge_user` password)*

---

## Step 7: Import `database/database.sql` in phpMyAdmin

1. In the left sidebar, click **`gymforge_db`**.
2. Click the **Import** tab at the top.
3. Click **Choose File** → select `gymforge/database/database.sql` from your computer.
4. Confirm Format is **SQL** and click **Import** (or **Go**).
5. You should see **11 tables** created (`users`, `trainers`, `trainer_assignments`, `muscle_groups`, `exercises`, `exercise_muscles`, `workout_plans`, `workout_days`, `workout_exercises`, `workout_logs`, `exercise_logs`) with **54 exercises** and **18 muscle groups**.

---

## Quick Verification & Security Check

Run on EC2:
```bash
# 1. Confirm public port 80 does NOT serve phpMyAdmin (should return 404)
curl -s -o /dev/null -w "%{http_code}\n" http://127.0.0.1/phpmyadmin/

# 2. Confirm local port 8081 serves phpMyAdmin (should return 200)
curl -s -o /dev/null -w "%{http_code}\n" http://127.0.0.1:8081/
```

---

## Troubleshooting

| Issue | Fix |
| :--- | :--- |
| `mysqli::real_connect(): Access denied for user 'root'@'localhost'` | Expected on Ubuntu MySQL 8 (`auth_socket`). Log in with `gymforge_user` (or `pma_admin`). |
| `The mbstring extension is missing` | Run `sudo apt install -y php-mbstring && sudo phpenmod mbstring && sudo systemctl restart apache2`. |
| `Deprecation` warnings on PHP 8.2/8.3 | On Ubuntu 24.04 (`apt`), update packages (`sudo apt upgrade`). If needed, add `error_reporting = E_ALL & ~E_DEPRECATED` in `/etc/phpmyadmin/conf.d/security.php`. |
| `404 Not Found` on `http://127.0.0.1:8081/` | Confirm `sudo apache2ctl -S` lists `127.0.0.1:8081` → `phpmyadmin-private.conf` and your SSH tunnel is active. |
| `File too large` when importing SQL | Increase `upload_max_filesize` and `post_max_size` in `/etc/apache2/sites-available/phpmyadmin-private.conf`, then `sudo systemctl reload apache2`. |
| `The configuration file now needs a secret passphrase (blowfish_secret)` | Re-run Step 4 and clear browser cookies for `127.0.0.1:8081`. |
