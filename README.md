# Sistem Informasi SPP & Manajemen Siswa (Laravel)

Web-based school tuition (SPP), billing, student promotion, user management, and school profile onboarding system built with Laravel, Blade, Tailwind CSS, and Alpine.js.

---

## 1. System Requirements

- **PHP** 8.2+ (with `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd` / `imagick`)
- **Composer** 2.x
- **Node.js** 18+ & **NPM**
- **MySQL** / MariaDB
- **Cloudflared** (`cloudflared` CLI installed for local webhook tunneling)

---

## 2. Local Installation

1. **Clone the repository**
   ```bash
   git clone <your-repository-url>
   cd <project-folder>
   ```

2. **Install PHP and frontend dependencies**
   ```bash
   composer install
   npm install
   ```

3. **Create environment file and generate app key**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

4. **Configure database and queue settings in `.env`**
   ```env
   APP_NAME="Sistem SPP Sekolah"
   APP_URL=http://localhost:8000
   APP_TIMEZONE=Asia/Jakarta

   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=spp_app
   DB_USERNAME=root
   DB_PASSWORD=

   QUEUE_CONNECTION=database

   MAIL_MAILER=smtp
   MAIL_HOST=smtp.gmail.com
   MAIL_PORT=587
   MAIL_USERNAME=your_email@gmail.com
   MAIL_PASSWORD=your_app_password
   MAIL_ENCRYPTION=tls
   MAIL_FROM_ADDRESS=your_email@gmail.com
   MAIL_FROM_NAME="${APP_NAME}"

   FONNTE_TOKEN=your_fonnte_api_token

   MIDTRANS_SERVER_KEY=your_midtrans_sandbox_server_key
   MIDTRANS_CLIENT_KEY=your_midtrans_sandbox_client_key
   MIDTRANS_IS_PRODUCTION=false
   ```

5. **Build frontend assets and link storage**
   ```bash
   npm run build
   php artisan storage:link
   ```

---

## 3. Run Migration and Seeders

Run database migrations and seed initial records (roles, default admin/staff accounts, occupations, etc.):

```bash
php artisan migrate --seed
```

*(If you need a fresh database reset during development: `php artisan migrate:fresh --seed`)*

---

## 4. Run Cloudflared Tunnel (Webhook Domain & `.env`)

1. **Start the local Laravel server** (or use your local virtual host):
   ```bash
   php artisan serve
   ```

2. **Start a Cloudflared quick tunnel** pointing to your local port (e.g., `8000`):
   ```bash
   cloudflared tunnel --url http://localhost:8000
   ```
   *(Or run a named tunnel if configured: `cloudflared tunnel run <tunnel-name>`)*

3. **Copy the generated `https://*.trycloudflare.com` URL and update `.env`:**
   ```env
   APP_URL=https://your-generated-subdomain.trycloudflare.com
   ```
   Also set `https://your-generated-subdomain.trycloudflare.com/api/payment/notification` as the notification/webhook URL in your payment gateway dashboard (e.g., Midtrans), then clear cached config:
   ```bash
   php artisan config:clear
   ```

---

## 5. Run Scheduler and Queue

Open separate terminals in the project root to keep background jobs and scheduled tasks running:

```bash
# Terminal 1: Queue worker
php artisan queue:work --tries=3 --timeout=90

# Terminal 2: Task scheduler
php artisan schedule:work
```

### Useful Verification Commands
- `php artisan schedule:list` — Check registered scheduled tasks.
- `php artisan queue:failed` — Inspect any failed queue jobs.