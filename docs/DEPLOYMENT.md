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

Isi nilai nyata di `.env`: `APP_URL`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`. Jangan pakai kredensial demo. Pastikan `APP_ENV=production`, `APP_DEBUG=false`, dan `SESSION_SECURE_COOKIE=true`. Opsional: atur `API_TOKEN_EXPIRATION_HOURS` (default `12`; isi `0` untuk menonaktifkan kedaluwarsa token kader).

Autentikasi API memakai **Laravel Sanctum bearer token** dan hanya untuk akun kader yang aktif. Akun orang tua tetap memakai portal web (`/orang-tua/masuk`) dengan akses ke anak yang sudah terverifikasi.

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

Catatan: `public/build` ada di `.gitignore`, jadi aset harus di-build di server/CI atau diunggah. Jangan jalankan `migrate:fresh` di server yang sudah berisi data. Migrasi juga membuat tabel `personal_access_tokens` untuk token API.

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

- `curl -s https://api.posyandu.example.com/api` mengembalikan JSON info API.
- `curl -s -o /dev/null -w "%{http_code}" https://api.posyandu.example.com/api/balita` mengembalikan `401` tanpa token.
- Login kader lewat client di `https://posyandu.example.com/masuk`, lalu uji tambah/ubah/hapus. Token disimpan di session server-side client dan dikirim sebagai `Authorization: Bearer ...`.
- `curl -sI https://api.posyandu.example.com/up` mengembalikan 200.
- Uji juga login gagal 5 kali (harus kena rate limit) dan tombol **Keluar** (token dicabut di server API).
- Cek log di `storage/logs/laravel.log` pada kedua aplikasi.

## 7. Keamanan & operasional

- **API sudah dilindungi Sanctum token auth (khusus kader aktif).** Login API dibatasi 5 percobaan gagal per menit per email/IP, token default kedaluwarsa 12 jam, dan logout mencabut token. Client menyimpan token di session server-side (bukan localStorage/cookie terbuka). Jangan menonaktifkan HTTPS; cookie session client wajib `SESSION_SECURE_COOKIE=true`.
- Client hanya untuk **kader**. Akun orang tua ditolak saat login client (`403`) dan tetap memakai portal web server.
- Ganti password akun demo (`kader@posyandu.test`, `rina@example.test`) dan gunakan password database yang kuat sebelum user asli mulai memakai aplikasi. Pertimbangkan fitur ganti password/reset untuk operasional jangka panjang.
- Wajib HTTPS dan `APP_DEBUG=false` di kedua aplikasi. Batasi akses langsung ke MySQL dari internet.
- Backup MySQL terjadwal (mis. `mysqldump` harian) dan uji restore.
- Rollback: simpan tag rilis Git dan backup database sebelum migrasi.
- Aplikasi ini tidak memakai scheduler atau queue worker (`QUEUE_CONNECTION=sync`).
