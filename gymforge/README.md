# GYMFORGE — Smart Gym Workout Management System

A complete, database-driven, dark-themed Gym Workout Management System built with **PHP 8.2+**, **MySQL 8**, **HTML5**, **CSS3**, **Vanilla JavaScript**, **Bootstrap 5**, **Font Awesome 6**, and **Chart.js 4** — ready for production deployment on **AWS EC2 (Ubuntu 22.04 / 24.04 LTS) with Apache2**.

---

## Key Features

- **Premium Dark Bodybuilding SaaS Theme**: `#0B0B0B` background, `#121212` sidebar, `#1A1A1A` cards, `#FF5722` glowing orange accents, responsive mobile sidebar, Barlow Condensed + Inter Google Fonts.
- **Role-Based Auth & Security**: Registration, login/logout, `password_hash(PASSWORD_BCRYPT)` / `password_verify()`, strict PHP sessions, CSRF tokens on every POST form, PDO prepared statements, XSS escaping (`e()`), MIME-checked uploads, Apache directory hardening (`.htaccess`).
- **Interactive SVG Muscle Anatomy Diagram**: Front & Back anatomical SVG views with clickable muscle regions highlighting **Primary (Orange `#FF5722`)**, **Secondary (Yellow `#FACC15`)**, and **Other (Grey `#3A3A3A`)** muscles.
- **54-Exercise Database**: All 13 categories (Chest, Back, Shoulders, Biceps, Triceps, Forearms, Abs, Quadriceps, Hamstrings, Glutes, Calves, Full Body, Cardio) with execution steps, starting position, breathing tips, common mistakes, precautions, and local SVG illustrations + safe fallback.
- **Workout Plans & Weekly Calendar**: Custom 7-day schedules, one-click 6-day GymForge split loader, rest days, sets/reps/rest customization, and individual exercise completion checkmarks.
- **Live Workout Tracker & Progress**: Elapsed timer, live completion bar, set/rep/weight logging into MySQL, automatic volume calculation, streak tracking, personal records (PRs), and Chart.js visualizations.
- **Trainer & Admin Portals**: Full CRUD over users, roles, trainers, trainer-member assignments, exercises (with GIF/image upload & muscle map tagging), and workout plans.

---

## Demo Accounts (Auto-Seeded with Real BCrypt Hashes)

| Role | Email | Password | Dashboard |
| :--- | :--- | :--- | :--- |
| **Member** | `member@gymforge.local` | `Member@123` | `/dashboard/index.php` |
| **Trainer** | `trainer@gymforge.local` | `Trainer@123` | `/trainer/dashboard.php` |
| **Admin** | `admin@gymforge.local` | `Admin@123` | `/admin/dashboard.php` |

> Accounts, trainer assignments, a complete 7-day workout split, and historical workout logs are created idempotently on first request via `gf_ensure_seed_data()` in `includes/auth.php`.

---

## Project Structure

```text
gymforge/
├── index.php                  # Public landing page + interactive SVG preview
├── login.php                  # Login with one-click demo fill
├── register.php               # Member registration
├── logout.php                 # Secure session destroy
├── .htaccess                  # Security headers & protects includes/ & database/
├── database/
│   └── database.sql           # Normalized 11-table MySQL 8 schema + 54 exercises
├── includes/
│   ├── config.php             # App & DB config (env override friendly)
│   ├── database.php           # Shared PDO connection
│   ├── auth.php               # Sessions, CSRF, RBAC guards, idempotent seeder
│   ├── functions.php          # Helpers, upload validation, streak, plan queries
│   ├── muscle-map.php         # Reusable Front & Back SVG anatomy component
│   ├── header.php             # Shared HTML head + topbar + flash messages
│   ├── sidebar.php            # Role-aware dark sidebar navigation
│   └── footer.php             # Scripts (Bootstrap, Chart.js, app.js, muscle-map.js)
├── dashboard/
│   ├── index.php              # Member KPI dashboard + 7-day Chart.js activity chart
│   ├── exercises.php          # Searchable library + interactive SVG filter
│   ├── exercise-details.php   # Full guide + muscle map + quick-add to schedule
│   ├── workout-plans.php      # Create/edit/delete 7-day splits & template loader
│   ├── workout-calendar.php   # Weekly split grid with completion toggles
│   ├── workout-tracker.php    # Live session timer + set/rep/weight logging
│   └── progress.php           # Volume trend chart, PRs & completed history
├── trainer/
│   ├── dashboard.php          # Assigned member stats & recent sessions
│   └── members.php            # Roster, coaching notes & manage member plans
├── admin/
│   ├── dashboard.php          # Admin KPIs + Chart.js category chart
│   ├── users.php              # Full CRUD for users, roles & trainer assignments
│   ├── exercises.php          # Full CRUD + image/GIF upload + muscle mapping
│   └── workouts.php           # Platform workout plan & log oversight
├── assets/
│   ├── css/ (style.css, muscle-map.css)
│   ├── js/  (app.js, muscle-map.js)
│   └── images/ (11 local category & fallback SVG illustrations)
└── uploads/ (.htaccess blocks PHP execution inside uploads)
```

---

## AWS EC2 Ubuntu 22.04 / 24.04 + Apache2 Deployment Guide

### 1. Launch an Ubuntu EC2 Instance
- **AMI**: Ubuntu Server 24.04 LTS (or 22.04 LTS), 64-bit (x86_64)
- **Instance type**: `t3.small` (recommended) or `t2.micro` (Free Tier)
- **Storage**: 15–20 GB gp3 EBS
- **Key Pair**: Download `.pem` file and secure locally (`chmod 400 your-key.pem`).

### 2. Configure AWS Security Group (Inbound Rules)
| Type | Protocol | Port | Source | Purpose |
| :--- | :--- | :--- | :--- | :--- |
| SSH | TCP | `22` | **My IP (`/32`)** | Locked administrative SSH |
| HTTP | TCP | `80` | `0.0.0.0/0` | Apache2 public web access |
| HTTPS | TCP | `443` | `0.0.0.0/0` | Optional Let's Encrypt TLS |

> Never open MySQL port `3306` to the internet.

### 3. Connect Through SSH
```bash
ssh -i your-key.pem ubuntu@<EC2_PUBLIC_IP>
```

### 4. Update Ubuntu Packages
```bash
sudo apt update && sudo apt upgrade -y
```

### 5. Install Apache2, PHP & Required Extensions
```bash
sudo apt install -y apache2 mysql-server php libapache2-mod-php php-mysql php-mbstring php-xml php-curl php-gd php-zip php-intl unzip git
sudo systemctl enable --now apache2
```

### 6. Secure & Configure MySQL 8
```bash
sudo systemctl enable --now mysql
sudo mysql_secure_installation
```

### 7. Create `gymforge_db` and Dedicated Database User
```bash
sudo mysql -u root
```
```sql
CREATE DATABASE gymforge_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'gymforge_user'@'localhost' IDENTIFIED BY 'GymForge@StrongPass2026!';
GRANT ALL PRIVILEGES ON gymforge_db.* TO 'gymforge_user'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

### 8. Upload the Project to `/var/www/html/gymforge`
Using `scp` from your local computer:
```bash
scp -i your-key.pem -r ./gymforge ubuntu@<EC2_PUBLIC_IP>:/tmp/gymforge
```
Then on EC2:
```bash
sudo mv /tmp/gymforge /var/www/html/gymforge
```
*(Or clone directly from your GitHub repository into `/var/www/html/gymforge`.)*

### 9. Import `database.sql`
```bash
mysql -u gymforge_user -p gymforge_db < /var/www/html/gymforge/database/database.sql
```

### 10. Configure Database Credentials Securely
Either update `DB_PASS` inside `/var/www/html/gymforge/includes/config.php`, **or** pass environment variables via Apache `SetEnv` in the VirtualHost (recommended).

### 11. Enable Required Apache2 Modules
```bash
sudo a2enmod rewrite headers expires
```

### 12. Configure Apache2 VirtualHost
Create `/etc/apache2/sites-available/gymforge.conf`:
```apache
<VirtualHost *:80>
    ServerName <EC2_PUBLIC_IP_OR_DOMAIN>
    DocumentRoot /var/www/html/gymforge

    <Directory /var/www/html/gymforge>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    # Recommended: set DB credentials via Apache environment
    SetEnv GF_DB_HOST 127.0.0.1
    SetEnv GF_DB_NAME gymforge_db
    SetEnv GF_DB_USER gymforge_user
    SetEnv GF_DB_PASS GymForge@StrongPass2026!
    SetEnv GF_BASE_URL ""

    ErrorLog ${APACHE_LOG_DIR}/gymforge_error.log
    CustomLog ${APACHE_LOG_DIR}/gymforge_access.log combined
</VirtualHost>
```
Enable the site and disable the default site:
```bash
sudo a2dissite 000-default.conf
sudo a2ensite gymforge.conf
```

### 13. Configure Folder Permissions
```bash
sudo chown -R www-data:www-data /var/www/html/gymforge
sudo find /var/www/html/gymforge -type d -exec chmod 755 {} \;
sudo find /var/www/html/gymforge -type f -exec chmod 644 {} \;
sudo mkdir -p /var/www/html/gymforge/uploads/exercises
sudo chown -R www-data:www-data /var/www/html/gymforge/uploads
sudo chmod -R 775 /var/www/html/gymforge/uploads
```

### 14. Validate Config & Restart Apache2
```bash
sudo apache2ctl configtest
sudo systemctl restart apache2
```

### 15. Test the Application via EC2 Public IP
1. Open `http://<EC2_PUBLIC_IP>/` in your browser.
2. Verify the interactive SVG muscle preview switches highlights cleanly.
3. Click **Sign In**, test the **Member**, **Trainer**, and **Admin** demo accounts.
4. Test Exercise Library filtering, Workout Plans CRUD, Weekly Calendar toggling, Workout Tracker saving, and Admin Exercise creation + image upload.

### 16. Optional Domain & Free HTTPS (Let's Encrypt)
Point your domain's DNS `A` record to `<EC2_PUBLIC_IP>`, update `ServerName` in `gymforge.conf`, then run:
```bash
sudo apt install -y certbot python3-certbot-apache
sudo certbot --apache -d yourdomain.com -d www.yourdomain.com
sudo certbot renew --dry-run
```
