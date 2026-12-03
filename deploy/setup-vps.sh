#!/bin/bash
# ==============================================================================
# SMARTIC AGRO — Script Setup Native Nginx & Permissions (Port 58051)
# Sangat ringan, tanpa Docker (hanya ~30MB RAM Nginx + PHP-FPM)
# ==============================================================================
set -e

echo "🚀 Memulai konfigurasi SmarticAgro Map pada port 58051..."

# 1. Cek & Pasang PHP-FPM jika belum ada
if ! dpkg -l | grep -q "php.*-fpm"; then
    echo "📦 PHP-FPM belum terpasang, menginstal php8.3-fpm..."
    sudo apt update
    sudo apt install -y php8.3-fpm php8.3-pgsql php8.3-mbstring php8.3-xml php8.3-curl
fi

# 2. Pastikan layanan PHP-FPM aktif & berjalan
echo "🔌 Memastikan layanan PHP-FPM aktif..."
sudo systemctl enable php8.3-fpm 2>/dev/null || sudo systemctl enable php-fpm 2>/dev/null || true
sudo systemctl restart php8.3-fpm 2>/dev/null || sudo systemctl restart php-fpm 2>/dev/null || true

# Deteksi socket PHP-FPM aktif
PHP_SOCK=$(ls -1 /var/run/php/php*-fpm.sock 2>/dev/null | head -n 1)
if [ -z "$PHP_SOCK" ]; then
    echo "⚠️ Socket PHP-FPM tidak ditemukan di /var/run/php/. Mencoba restart php8.3-fpm..."
    sudo systemctl restart php8.3-fpm || true
    sleep 1
    PHP_SOCK=$(ls -1 /var/run/php/php*-fpm.sock 2>/dev/null | head -n 1)
fi

echo "📍 Socket PHP-FPM aktif: $PHP_SOCK"

# 3. Pasang konfigurasi Nginx untuk port 58051
echo "📋 Menerapkan konfigurasi Nginx..."
sudo cp deploy/nginx/smarticagro-map.conf /etc/nginx/sites-available/smarticagro-map.conf
if [ -n "$PHP_SOCK" ]; then
    sudo sed -i "s|fastcgi_pass unix:.*|fastcgi_pass unix:$PHP_SOCK;|" /etc/nginx/sites-available/smarticagro-map.conf
fi
sudo ln -sf /etc/nginx/sites-available/smarticagro-map.conf /etc/nginx/sites-enabled/smarticagro-map.conf

# 4. Uji konfigurasi & reload Nginx
echo "🔍 Menguji sintaks Nginx..."
sudo nginx -t
echo "🔄 Me-reload Nginx..."
sudo systemctl reload nginx

# 5. Buka port 58051 pada firewall UFW (jika aktif)
if command -v ufw > /dev/null; then
    echo "🛡️ Membuka port 58051 pada UFW firewall..."
    sudo ufw allow 58051/tcp
fi

# 6. Berikan izin baca/tulis folder storage & cache (untuk CLI ubuntu dan Nginx www-data)
echo "🔑 Mengatur permissions storage & bootstrap cache..."
sudo mkdir -p storage/logs storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache
sudo touch storage/logs/laravel.log
sudo chown -R $USER:www-data storage bootstrap/cache
sudo chmod -R 775 storage bootstrap/cache
sudo chmod 666 storage/logs/laravel.log

# 7. Optimasi cache Laravel untuk produksi
echo "⚡ Mengoptimalkan cache Laravel..."
php artisan config:clear
php artisan cache:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

# 8. Verifikasi status endpoint lokal
echo ""
echo "🧪 Menguji koneksi lokal (curl localhost:58051)..."
HTTP_STATUS=$(curl -s -o /dev/null -w "%{http_code}" http://127.0.0.1:58051 || true)
echo "HTTP Status Code: $HTTP_STATUS"

if [ "$HTTP_STATUS" = "200" ]; then
    echo "🎉 Sukses! Server merespons dengan HTTP 200 OK."
else
    echo "ℹ️ Respons code: $HTTP_STATUS (cek /var/log/nginx/error.log jika masih ada kendala)"
fi

PUBLIC_IP=$(curl -fsS --max-time 2 https://api.ipify.org 2>/dev/null || hostname -I 2>/dev/null | awk '{print $1}' || echo "<IP_VPS>")

echo ""
echo "✅ DEPLOYMENT BERHASIL!"
echo "🌐 Buka di browser: http://${PUBLIC_IP}:58051"
