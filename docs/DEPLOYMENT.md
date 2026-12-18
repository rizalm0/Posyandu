# Panduan Deployment

Panduan ini menjelaskan cara men-deploy dua aplikasi Posyandu Gegersuni ke VPS Linux:

- **API server** (repo ini) — `https://api.posyandu.example.com`
- **Client** (`posyandu-client`) — `https://posyandu.example.com`

Client memanggil API dari sisi server (HTTP service), jadi `POSYANDU_API_URL` di client harus mengarah ke URL publik API.

## 1. Prasyarat server

- Ubuntu 24.04 LTS (atau distro Linux lain dengan PHP 8.3)
- Nginx + PHP 8.3-FPM dengan ekstensi: `pdo_mysql`, `mbstring`, `xml`, `curl`, `zip`, `intl`, `bcmath`, `gd`, `openssl`, `tokenizer`, `ctype`, `fileinfo`
- Composer 2
- MySQL 8+ atau MariaDB 10.6+
- Node.js 20.19+ atau 24 + npm — hanya untuk build aset server (Vite 8)
- Certbot untuk HTTPS

## 2. Konfigurasi environment

**Server** (`/var/www/posyandu-api`):

```bash
cp .env.production.example .env
php artisan key:generate
```

Isi nilai nyata di `.env`: `APP_URL`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`. Jangan pakai kredensial demo. Pastikan `APP_ENV=production`, `APP_DEBUG=false`, dan `SESSION_SECURE_COOKIE=true`.

**Client** (`/var/www/posyandu-client`):

```bash
cp .env.production.example .env
php artisan key:generate
```

Set `APP_URL=https://posyandu.example.com` dan `POSYANDU_API_URL=https://api.posyandu.example.com/api`.

Setelah mengubah `.env`, jalankan `php artisan optimize` (atau `php artisan config:cache`) di masing-masing aplikasi.

## 3. Deploy pertama

### API server

```bash
cd /var/www/posyandu-api
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan db:seed --force      # ganti password akun demo sebelum dipakai
npm ci && npm run build          # Node 20.19+/24; hasil ke public/build
php artisan optimize
chown -R www-data:www-data storage bootstrap/cache
```

Catatan: `public/build` ada di `.gitignore`, jadi aset harus di-build di server/CI atau diunggah. Jangan jalankan `migrate:fresh` di server yang sudah berisi data.

### Client

```bash
cd /var/www/posyandu-client
composer install --no-dev --optimize-autoloader
php artisan optimize
chown -R www-data:www-data storage bootstrap/cache
```

Tidak ada build aset di client: stylesheet disajikan dari `public/css/client.css`.

## 4. Nginx + HTTPS

Contoh vhost API (`/etc/nginx/sites-available/posyandu-api`):

```nginx
server {
    listen 80;
    server_name api.posyandu.example.com;
    root /var/www/posyandu-api/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

Untuk client, salin blok yang sama dengan `server_name posyandu.example.com;` dan `root /var/www/posyandu-client/public;`.

Aktifkan dan pasang sertifikat:

```bash
sudo ln -s /etc/nginx/sites-available/posyandu-api /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d posyandu.example.com -d api.posyandu.example.com
```

## 5. Deploy update berikutnya

```bash
# API server
cd /var/www/posyandu-api
git pull --ff-only
bash scripts/deploy.sh                 # tambahkan BUILD_ASSETS=1 jika build di server

# Client
cd /var/www/posyandu-client
git pull --ff-only
bash scripts/deploy.sh
```

Script menjalankan maintenance mode, `composer install --no-dev`, `migrate --force` (server), `php artisan optimize`, perbaikan permission, dan reload PHP-FPM.

## 6. Verifikasi setelah deploy

- `curl -s https://api.posyandu.example.com/api/balita` mengembalikan JSON `data`.
- `curl -sI https://api.posyandu.example.com/up` mengembalikan 200.
- Buka client, login kader/orang tua, lalu uji tambah/ubah/hapus.
- Cek log di `storage/logs/laravel.log` pada kedua aplikasi.

## 7. Keamanan & operasional

- **API saat ini tanpa auth dan tanpa throttle.** Untuk deploy demo, batasi akses lewat firewall/VPN atau Basic Auth di Nginx. Jika Basic Auth diaktifkan, tambahkan kredensial yang sama di `app/Services/PosyanduApi.php` pada client. Untuk publik, tambahkan auth token/Sanctum dan rate limit.
- Ganti password akun demo (`kader@posyandu.test`, `rina@example.test`) dan gunakan password database yang kuat.
- Wajib HTTPS dan `APP_DEBUG=false` di kedua aplikasi.
- Backup MySQL terjadwal (mis. `mysqldump` harian) dan uji restore.
- Rollback: simpan tag rilis Git dan backup database sebelum migrasi.
- Aplikasi ini tidak memakai scheduler atau queue worker (`QUEUE_CONNECTION=sync`).
