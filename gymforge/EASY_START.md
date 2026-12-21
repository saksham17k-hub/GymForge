# GYMFORGE — 3-Step Easy Setup (App + Jenkins + phpMyAdmin)

Everything is automated by one script: [`scripts/setup-gymforge.sh`](scripts/setup-gymforge.sh).

---

## Step 1: Run ONE Command on Your AWS EC2 Ubuntu Server

After uploading or cloning `gymforge` to your EC2 VM:

```bash
cd /path/to/gymforge
sudo bash scripts/setup-gymforge.sh <YOUR_PUBLIC_IP>/32
```

*(Example: `sudo bash scripts/setup-gymforge.sh 203.0.113.25/32` — locks SSH to your IP.)*

That single command automatically:
- Installs **Apache2, PHP 8.2+, MySQL 8**, creates `gymforge_db` + `gymforge_user`, and imports `database/database.sql` (all 11 tables + 54 exercises).
- Deploys **GYMFORGE** publicly on port `80`.
- Installs **Jenkins** privately on `127.0.0.1:8080` with safe `sudoers` rules.
- Installs **phpMyAdmin** privately on `127.0.0.1:8081` (blocked on port `80` and in UFW).
- Prints your **phpMyAdmin password** and **Jenkins initial password** (also saved to `/root/gymforge-credentials.txt`).

> **AWS Security Group reminder:** Open only **22 (My IP)**, **80 (0.0.0.0/0)**, and optional **443**. Never open `8080`, `8081`, or `3306`.

---

## Step 2: Open BOTH Jenkins & phpMyAdmin With ONE Tunnel Command

Run this on your **laptop/PC** and keep the terminal open:

```bash
ssh -i your-key.pem -L 8080:127.0.0.1:8080 -L 8081:127.0.0.1:8081 ubuntu@<EC2_PUBLIC_IP>
```

Then open in your browser:

| Tool | URL | Login |
| :--- | :--- | :--- |
| **GYMFORGE App** | `http://<EC2_PUBLIC_IP>/` | Demo: `admin@gymforge.local` / `Admin@123` |
| **Jenkins CI/CD** | `http://127.0.0.1:8080/` | Initial password printed at end of Step 1 |
| **phpMyAdmin** | `http://127.0.0.1:8081/` | `gymforge_user` + password printed at end of Step 1 |

Forgot your passwords? Run on EC2:
```bash
sudo cat /root/gymforge-credentials.txt
```

---

## Step 3: Connect Jenkins to Your GitHub Repo (2 Minutes)

1. Open `http://127.0.0.1:8080` → paste initial password → click **Install suggested plugins** → create your admin user.
2. Click **New Item** → name: `gymforge-deploy` → choose **Pipeline** → **OK**.
3. Check **Poll SCM** and enter `H/5 * * * *`.
4. Under **Pipeline**:
   - Definition: **Pipeline script from SCM**
   - SCM: **Git**
   - Repository URL: your GitHub repo URL
   - Branch: `*/main`
   - Script Path: `Jenkinsfile`
5. Click **Save** → **Build Now**!

---

## Detailed Reference Guides
- Full manual EC2 & Apache guide: [README.md](README.md)
- Detailed Jenkins guide: [JENKINS_SETUP.md](JENKINS_SETUP.md)
- Detailed phpMyAdmin guide: [PHPMYADMIN_SETUP.md](PHPMYADMIN_SETUP.md)
