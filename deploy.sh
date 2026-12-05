#!/usr/bin/env bash
set -euo pipefail

echo "[1/5] Pulling latest code from Git..."
git pull origin main

echo "[2/5] Rebuilding Docker app image (cached dependencies)..."
docker compose build app

echo "[3/5] Restarting containers without dropping persistent volumes..."
docker compose up -d

echo "[4/5] Running database migrations and refreshing Laravel caches..."
docker compose exec -T app php artisan migrate --force
docker compose exec -T app php artisan optimize:clear
docker compose exec -T app php artisan optimize

echo "[5/5] Checking running container status..."
docker compose ps
echo "Deployment complete."
