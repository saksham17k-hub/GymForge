# GYMFORGE — Jenkins CI/CD Setup Guide (AWS EC2 Ubuntu 22.04 / 24.04)

This guide installs **Jenkins securely** on your existing GYMFORGE EC2 Ubuntu server, keeps **port `8080` completely private** (bound to `127.0.0.1` only — accessed via SSH tunnel), and automates **PHP linting, backup, deployment to Apache2, rollback on failure, and HTTP smoke tests** using the included [Jenkinsfile](Jenkinsfile).

> **Note:** If you deployed GYMFORGE under a subfolder (`http://<EC2_IP>/gymforge`) instead of VirtualHost root (`http://<EC2_IP>/`), set `APP_URL = 'http://127.0.0.1/gymforge'` inside the `Jenkinsfile`.

---

## Step 1: Install Java 17 & Jenkins on Ubuntu EC2

SSH into your EC2 server:
```bash
ssh -i your-key.pem ubuntu@<EC2_PUBLIC_IP>
```

Install Java, `rsync`, `curl`, and Jenkins:
```bash
sudo apt update
sudo apt install -y fontconfig openjdk-17-jre rsync curl

sudo wget -O /usr/share/keyrings/jenkins-keyring.asc \
  https://pkg.jenkins.io/debian-stable/jenkins.io-2023.key

echo "deb [signed-by=/usr/share/keyrings/jenkins-keyring.asc]" \
  https://pkg.jenkins.io/debian-stable binary/ | \
  sudo tee /etc/apt/sources.list.d/jenkins.list > /dev/null

sudo apt update
sudo apt install -y jenkins
```

---

## Step 2: Keep Jenkins Private (Bind to `127.0.0.1:8080` Only)

**Never expose port `8080` in your AWS Security Group.**

Configure Jenkins to listen only on loopback (`127.0.0.1`):
```bash
sudo systemctl edit jenkins
```
Paste this exact block, save, and exit:
```ini
[Service]
Environment="JENKINS_LISTEN_ADDRESS=127.0.0.1"
Environment="JAVA_OPTS=-Djava.awt.headless=true -Xmx512m"
```

Reload and start Jenkins:
```bash
sudo systemctl daemon-reload
sudo systemctl enable --now jenkins
sudo systemctl status jenkins
```

Also block port `8080` in UFW as defense-in-depth:
```bash
sudo ufw deny 8080/tcp
```

Confirm Jenkins is bound **only** to `127.0.0.1`:
```bash
ss -tlnp | grep 8080
# Expected output: 127.0.0.1:8080
```

---

## Step 3: Grant Least-Privilege `sudo` Permissions to Jenkins

The pipeline only needs specific commands (never give `NOPASSWD: ALL`).
```bash
sudo visudo -f /etc/sudoers.d/jenkins-gymforge
```
Add:
```text
jenkins ALL=(root) NOPASSWD: /usr/bin/rsync, /usr/bin/mkdir, /usr/bin/tar, /usr/bin/rm, /bin/chown, /usr/bin/chown, /usr/bin/find, /bin/chmod, /usr/bin/chmod, /usr/sbin/apache2ctl, /bin/systemctl reload apache2, /usr/bin/systemctl reload apache2, /usr/bin/tail
```
Set strict permissions on the sudoers file and verify syntax:
```bash
sudo chmod 440 /etc/sudoers.d/jenkins-gymforge
sudo visudo -c
```

---

## Step 4: *(Optional)* Enable Automatic Database Schema Sync

Skip this step if you prefer importing `database/database.sql` manually once.
To let Jenkins safely run idempotent schema updates (`CREATE IF NOT EXISTS` / `INSERT IGNORE`):
```bash
sudo mkdir -p /etc/gymforge
sudo tee /etc/gymforge/mysql.cnf > /dev/null <<'EOF'
[client]
host=127.0.0.1
user=gymforge_user
password=YOUR_DB_PASSWORD_HERE
EOF
sudo chown jenkins:jenkins /etc/gymforge/mysql.cnf
sudo chmod 600 /etc/gymforge/mysql.cnf
sudo touch /etc/gymforge/db-import.enabled
```

---

## Step 5: Retrieve Initial Admin Password

```bash
sudo cat /var/lib/jenkins/secrets/initialAdminPassword
```
Copy the password shown in your terminal.

---

## Step 6: Access Jenkins via SSH Tunnel (From Your Laptop)

Keep a terminal open on your local computer with:
```bash
ssh -i your-key.pem -L 8080:127.0.0.1:8080 ubuntu@<EC2_PUBLIC_IP>
```
Open your browser and visit:
```text
http://127.0.0.1:8080
```

1. Paste the **initialAdminPassword**.
2. Click **Install suggested plugins**.
3. Create your admin username and password.
4. Confirm Jenkins URL and click **Save and Finish**.

---

## Step 7: Push GYMFORGE to GitHub (If Not Already Done)

From your project folder:
```bash
cd /path/to/gymforge
git init
git add .
git commit -m "Initial GYMFORGE commit with Jenkinsfile"
git branch -M main
git remote add origin https://github.com/<YOUR_USER>/gymforge.git
git push -u origin main
```

> Make sure you do **not** commit real production passwords in `includes/config.php`. Pass them via Apache `SetEnv` in `/etc/apache2/sites-available/gymforge.conf`.

---

## Step 8: Create the Jenkins Pipeline Job

1. In Jenkins, click **New Item**.
2. Name it `gymforge-deploy`.
3. Select **Pipeline** → click **OK**.
4. Under **Build Triggers**, check **Poll SCM** and enter:
   ```text
   H/5 * * * *
   ```
   *(The `Jenkinsfile` also configures this automatically after the first run.)*
5. Under **Pipeline**:
   - **Definition**: `Pipeline script from SCM`
   - **SCM**: `Git`
   - **Repository URL**: `https://github.com/<YOUR_USER>/gymforge.git`
   - *(If private repo, click **Add → Jenkins** and add your GitHub Personal Access Token.)*
   - **Branch Specifier**: `*/main`
   - **Script Path**: `Jenkinsfile`
6. Click **Save**.

---

## Step 9: Run & Verify Your First Build

1. Click **Build Now** inside `gymforge-deploy`.
2. Open the build number → **Console Output** to watch all 6 stages:
   1. **Checkout** — Pulls latest commit from Git.
   2. **PHP Syntax & Security Checks** — Runs `php -l` on every PHP file, checks `database.sql`, `.htaccess`, and scans for unsafe functions.
   3. **Backup Current Release** — Saves a `.tar.gz` snapshot to `/var/backups/gymforge/` (keeps last 5).
   4. **Deploy to Apache2** — Syncs files with `rsync` (preserving `uploads/exercises/`), sets `www-data` permissions, runs `apache2ctl configtest`, and reloads Apache2.
   5. **Database Schema Sync (Optional)** — Runs only if `/etc/gymforge/db-import.enabled` exists.
   6. **Smoke Tests** — Verifies HTTP `200` on `/`, `/login.php`, `/register.php`; HTTP `302` auth redirects on `/dashboard/`, `/admin/`, `/trainer/`; HTTP `403` blocks on `/includes/` and `/database/`; and checks `gymforge_error.log` for PHP fatal/parse errors.
3. If any stage fails after backup, the **`post { failure { ... } }`** block automatically restores the previous backup and reloads Apache2.

---

## Troubleshooting

| Issue | Fix |
| :--- | :--- |
| `sudo: a password is required` | Re-check exact binary paths with `which rsync tar chown chmod find apache2ctl systemctl tail` and update `/etc/sudoers.d/jenkins-gymforge`. |
| `HTTP 404` during smoke test | If hosted at `/gymforge/` instead of root, change `APP_URL = 'http://127.0.0.1/gymforge'` in `Jenkinsfile`. |
| `HTTP 200` instead of `403` on `/includes/` | Enable `AllowOverride All` in `/etc/apache2/sites-available/gymforge.conf` and run `sudo a2enmod rewrite && sudo systemctl restart apache2`. |
| Can't open `http://127.0.0.1:8080` | Confirm your SSH tunnel command (`-L 8080:127.0.0.1:8080`) is still running in another terminal. |
| Out of memory on `t2.micro` | Add a 2 GB swap file: `sudo fallocate -l 2G /swapfile && sudo chmod 600 /swapfile && sudo mkswap /swapfile && sudo swapon /swapfile`. |
