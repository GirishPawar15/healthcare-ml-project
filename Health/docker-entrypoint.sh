#!/bin/bash
set -e

# Port configuration (Render passes dynamic PORT env var)
PORT="${PORT:-80}"
sed -i "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost \*:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Ensure upload and asset directories exist and permissions are set
mkdir -p /var/www/html/uploads/scans /var/www/html/uploads/reports /var/www/html/assets/images
chown -R www-data:www-data /var/www/html/uploads /var/www/html/assets
chmod -R 775 /var/www/html/uploads
chmod -R 755 /var/www/html/assets

# Start FastAPI Uvicorn ML microservice in background if app.py exists
if [ -f "/var/www/html/ai_service/app.py" ]; then
    echo "[Entrypoint] Starting Multi-Cancer ML service on 127.0.0.1:8000..."
    /opt/venv/bin/python -m uvicorn app:app --app-dir /var/www/html/ai_service --host 127.0.0.1 --port 8000 &
fi

echo "[Entrypoint] Starting Apache on port ${PORT}..."
exec apache2-foreground
