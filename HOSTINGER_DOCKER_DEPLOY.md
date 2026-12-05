# Hostinger KVM 2 Docker Deployment Guide (CAWS System)

This guide deploys the Laravel web dashboard, REST API, MariaDB database, Redis cache/queue, automated `reminders:send` scheduler, and Python 3.14 Random Forest ML engine onto your Hostinger KVM 2 VPS using Docker.

---

## Step 1: Provision Hostinger KVM 2
1. In Hostinger hPanel, set up your **KVM 2 VPS**.
2. Choose **Ubuntu 24.04 LTS** (or **Ubuntu 24.04 with Docker** if shown in the OS template list).
3. Copy your VPS public IP address and root SSH credentials.

---

## Step 2: First-Time Server Setup (Run Once via SSH)
Connect to your VPS:
```bash
ssh root@YOUR_VPS_IP
```

If Docker is not already pre-installed on your VPS template, install Docker Engine + Compose plugin:
```bash
curl -fsSL https://get.docker.com | sh
docker --version
docker compose version
```

Allow web traffic through the firewall:
```bash
ufw allow OpenSSH
ufw allow 80/tcp
ufw allow 443/tcp
ufw --force enable
```

---

## Step 3: Clone Repository & Configure `.env`
```bash
mkdir -p /var/www
cd /var/www
git clone YOUR_REPO_URL pet-adoption-system
cd pet-adoption-system
cp .env.docker.example .env
chmod +x deploy.sh
```

Edit `.env` (`nano .env`) and fill in:
- `APP_URL=https://your-domain.com` (or `http://YOUR_VPS_IP` while testing before SSL)
- Strong passwords for `DB_PASSWORD` and `DB_ROOT_PASSWORD`
- `GEMINI_API_KEY`
- Your SMTP `MAIL_*` settings (for OTP email verification)

---

## Step 4: Build and Start the Docker Stack
```bash
docker compose build
docker compose up -d
```

Generate the Laravel `APP_KEY` and run database migrations:
```bash
docker compose exec app php artisan key:generate --force
docker compose exec app php artisan migrate --force
docker compose exec app php artisan optimize
```

Verify all 6 containers are healthy/running (`app`, `nginx`, `db`, `redis`, `queue`, `scheduler`):
```bash
docker compose ps
```

Verify the Python ML runtime inside the container:
```bash
docker compose exec app /opt/ml-venv/bin/python -c "import sklearn, pandas, joblib; print('ML OK:', sklearn.__version__)"
```

---

## Step 5: Upload Secret Files & Existing Local Data (Optional)
Run these from your **Windows PowerShell** on your local machine to transfer your Firebase credentials, local uploaded photos/signatures, and local database dump:

1. **Upload Firebase credentials JSON** (required by `FirebaseNotificationService.php`):
   ```powershell
   # Copy local firebase JSON onto VPS /tmp first, then place into the Docker storage volume
   scp "C:\Users\Junar\pet-adoption-system\storage\app\firebase\firebase-credentials.json" root@YOUR_VPS_IP:/tmp/firebase-credentials.json
   ```
   Then on VPS:
   ```bash
   docker compose cp /tmp/firebase-credentials.json app:/var/www/html/storage/app/firebase/firebase-credentials.json
   docker compose exec app chown www-data:www-data /var/www/html/storage/app/firebase/firebase-credentials.json
   rm -f /tmp/firebase-credentials.json
   ```

2. **Import local MariaDB/MySQL dump** (if moving existing demo pets, medical logs, and accounts):
   Export on Windows XAMPP (`mysqldump`), copy to VPS `/tmp/caws_dump.sql`, then import into the `db` container:
   ```bash
   docker compose exec -T db mariadb -u root -p"YOUR_DB_ROOT_PASSWORD" caws_petadopt < /tmp/caws_dump.sql
   ```

3. **Copy local `storage/app/public` uploads** (pet photos, digital signatures, health check-in images):
   Zip `storage/app/public` on Windows, upload via `scp`, extract into `/tmp/public_uploads`, and copy into `app:/var/www/html/storage/app/public/`, then fix ownership:
   ```bash
   docker compose exec app chown -R www-data:www-data /var/www/html/storage
   ```

---

## Step 6: Enable HTTPS (Before Testing Mobile App in Production)
If you have a domain pointing A-record to `YOUR_VPS_IP`, install Caddy or Certbot on the host to serve automatic HTTPS (recommended) or use Cloudflare SSL in front of port 80.

Example with Nginx + Certbot on Ubuntu host or Cloudflare:
- Ensure `APP_URL` in `.env` uses `https://your-domain.com`, then run:
  ```bash
  docker compose exec app php artisan config:cache
  ```
- In `mobile_petadopt/lib/services/api_config.dart`, set `isProduction = true` and update `host` to your HTTPS URL, then run `flutter build apk --release` and host the APK for `/download-app`.

---

## Step 7: Future Bug Fixes After Deployment (Takes ~15 Seconds)
You never need to re-setup Hostinger again. Fix code on Windows, `git push origin main`, then SSH into Hostinger and run:
```bash
cd /var/www/pet-adoption-system
./deploy.sh
```
This preserves your MariaDB database (`db_data`) and uploaded files (`storage_data`) while updating code and caches automatically.
