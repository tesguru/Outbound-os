# ReachDraft — Deployment Guide

One Laravel app (Blade + plain CSS, PostgreSQL, database queue) plus one Docker container for Reacher. No Node.js backend, no separate frontend, no extra microservices.

---

## 1. VPS inspection (read-only, performed 2026-12-31)

Target inspected: `64.225.100.254` (DigitalOcean droplet, `fra1`, Ubuntu 24.04.4 LTS, droplet ID `602752592`).

| Item | Finding |
| --- | --- |
| RAM | **2.0 GB total**, ~1.4 GB available, **no swap** |
| CPU | 2 vCPU |
| Disk | 58 GB total, 53 GB free |
| Docker | **not installed** |
| PHP / Composer | **not installed** |
| PostgreSQL / Redis | installed services are **inactive** (not running) |
| Nginx | **active** — serves `egis.ivantage.africa` (Next.js on `127.0.0.1:2021`) with Cloudflare origin cert |
| UFW | active; only Cloudflare 80/443 ranges + OpenSSH allowed |
| Outbound TCP 25 | **BLOCKED** (`smtp.gmail.com:25` connection failed) |

**Important consequences:**
1. Do **not** modify `/etc/nginx/sites-enabled/ivantage.africa`, port 2021, or `/var/www/egis-web`. Deploy ReachDraft to a separate directory and a separate Nginx server block/subdomain.
2. **DigitalOcean blocks outbound port 25 by default.** Reacher needs outbound TCP 25 for SMTP mailbox checks. Open a DigitalOcean support ticket to unblock port 25 for this droplet (or configure a Reacher SMTP proxy). Until port 25 is open, syntax/MX checks work but SMTP checks will return `UNKNOWN`/`TIMEOUT` — the app deliberately never converts those to `INVALID`.
3. Add swap before enabling workers + Reacher on a 2 GB no-swap droplet (see step 1).

No infrastructure changes were made during inspection.

---

## 2. Memory estimates (2 GB droplet)

| Component | Typical RAM | Cap / note |
| --- | --- | --- |
| Existing OS + Nginx + `egis-web` (Next.js) | ~300–450 MB | already running |
| PHP 8.3-FPM (2 children) | ~60–90 MB | `pm.max_children = 2` |
| PostgreSQL | ~100–140 MB | `shared_buffers = 64MB` |
| Queue workers (2 processes, `--memory=128`) | ~80–120 MB | **max 2 workers** |
| Reacher Docker container | ~60–150 MB | `mem_limit: 256m`, `pids_limit: 64` |
|Laravel scheduler + web requests | ~20–40 MB | transient |

**Added by ReachDraft: ~320–540 MB** (worst-case caps ~650 MB). Combined with existing apps: ~0.8–1.1 GB of 2 GB, leaving ~0.9–1.2 GB headroom. A 1 GB swap file is still recommended so a burst of large SMTP checks never OOM-kills the existing Next.js app.

---

## 3. Environment variables

Copy `.env.example` to `.env` and set at minimum:

| Variable | Example | Purpose |
| --- | --- | --- |
| `APP_NAME` | `"ReachDraft"` | Brand name in UI/email |
| `APP_ENV` | `production` | — |
| `APP_DEBUG` | `false` | Must be false in production |
| `APP_KEY` | `base64:...` | `php artisan key:generate` |
| `APP_URL` | `https://reachdraft.example.com` | Your subdomain |
| `DB_CONNECTION` | `pgsql` | PostgreSQL |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | `127.0.0.1`, `5432`, `reachdraft`, ... | Dedicated DB/user for ReachDraft |
| `QUEUE_CONNECTION` | `database` | Uses PostgreSQL job table (Redis not required) |
| `CACHE_STORE` | `database` | Required for `ShouldBeUnique` duplicate-job protection |
| `SESSION_DRIVER` | `database` | — |
| `REDIS_*` | *(optional)* | Only needed if you switch queue/cache to Redis |
| `REACHER_BASE_URL` | `http://127.0.0.1:8085` | Loopback-only Reacher HTTP API |
| `REACHER_PORT` | `8085` | Host port mapped in `docker/reacher-compose.yml` |
| `REACHER_SECRET` | `<64-char random string>` | Must match `RCH__HEADER_SECRET` in Reacher |
| `REACHER_HELLO_NAME` | `mail.yourdomain.com` | Should match reverse DNS of the droplet |
| `REACHER_FROM_EMAIL` | `verify@yourdomain.com` | Should match `hello_name` domain |
| `REACHER_SMTP_TIMEOUT` | `20` | Reacher SMTP timeout (seconds) |
| `REACHER_TIMEOUT` | `25` | Laravel HTTP timeout (seconds) |
| `REACHER_CONNECT_TIMEOUT` | `5` | Laravel HTTP connect timeout |
| `REACHER_MIN_INTERVAL_MS` | `30000` | Minimum spacing between Reacher requests across all workers (production uses 30 seconds to avoid Gmail `421 too many connections`; job/lock timeouts adapt automatically) |
| `REACHER_MAX_EMAILS_PER_BATCH` | `5000` | Max unique emails per batch |
| `REACHER_QUEUE` | `default` | Queue name for verification + campaign jobs |
| `REACHER_WORKERS` | `2` | Worker count hint (Supervisor `numprocs=2`) |
| `REACHER_TRIES` | `3` | Max attempts for temporary failures |
| `REACHER_BACKOFF` | `10,60,300` | Exponential-ish retry delays in seconds |

Generate the secret with: `openssl rand -hex 32`.

---

## 4. Deployment steps

All commands below run as `root` on the VPS. They are written to avoid touching existing Nginx sites or apps.

### Step 1 — Add swap (recommended)

```bash
fallocate -l 1G /swapfile && chmod 600 /swapfile && mkswap /swapfile
swapon /swapfile
echo '/swapfile none swap sw 0 0' >> /etc/fstab
sysctl vm.swappiness=10
echo 'vm.swappiness=10' >> /etc/sysctl.conf
```

### Step 2 — Install Docker Engine (for Reacher only)

```bash
apt-get update
apt-get install -y ca-certificates curl gnupg
install -m 0755 -d /etc/apt/keyrings
curl -fsSL https://download.docker.com/linux/ubuntu/gpg | gpg --dearmor -o /etc/apt/keyrings/docker.gpg
chmod a+r /etc/apt/keyrings/docker.gpg
echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.gpg] https://download.docker.com/linux/ubuntu noble stable" > /etc/apt/sources.list.d/docker.list
apt-get update
apt-get install -y docker-ce docker-ce-cli containerd.io docker-compose-plugin
systemctl enable --now docker
```

Request outbound port 25 unblocking from DigitalOcean support for droplet `602752592`, then verify:

```bash
timeout 5 bash -c 'cat < /dev/null > /dev/tcp/smtp.gmail.com/25' && echo "port 25 OPEN" || echo "port 25 STILL BLOCKED"
```

### Step 3 — Start Reacher

Copy the project to the VPS (e.g. `/var/www/reachdraft`), then:

```bash
cd /var/www/reachdraft
export REACHER_SECRET="$(openssl rand -hex 32)"
echo "REACHER_SECRET=$REACHER_SECRET" >> .env
docker compose -f docker/reacher-compose.yml up -d --restart unless-stopped

# Check health (secret must match .env)
curl -s -o /dev/null -w "%{http_code}\n" -X POST http://127.0.0.1:8085/v0/check_email \
  -H "Content-Type: application/json" -H "x-reacher-secret: $REACHER_SECRET" \
  -d '{"to_email":"someone@gmail.com"}'
```

Reacher is bound to `127.0.0.1:8085` only — never expose it publicly. Nothing in UFW needs changing for Reacher.

### Step 4 — Install PHP 8.3, Composer and PostgreSQL

```bash
apt-get install -y software-properties-common
add-apt-repository -y ppa:ondrej/php
apt-get update
apt-get install -y php8.3-fpm php8.3-cli php8.3-pgsql php8.3-mbstring php8.3-xml \
  php8.3-curl php8.3-zip php8.3-bcmath php8.3-intl php8.3-gd composer postgresql \
  supervisor

sudo -u postgres psql -c "CREATE USER reachdraft WITH PASSWORD 'change-this-strong-password';"
sudo -u postgres psql -c "CREATE DATABASE reachdraft OWNER reachdraft;"
```

Tune `/etc/postgresql/16/main/postgresql.conf`: `shared_buffers = 64MB`, `max_connections = 30`; then `systemctl enable --now postgresql`.

Keep PHP-FPM small in `/etc/php/8.3/fpm/pool.d/reachdraft.conf` (separate pool, do not change any existing pool):

```ini
[reachdraft]
user = www-data
group = www-data
listen = /run/php/php8.3-fpm-reachdraft.sock
listen.owner = www-data
listen.group = www-data
pm = ondemand
pm.max_children = 2
pm.process_idle_timeout = 20s
pm.max_requests = 500
```

```bash
systemctl enable --now php8.3-fpm
```

### Step 5 — Deploy Laravel app

```bash
cd /var/www/reachdraft
composer install --no-dev --optimize-autoloader
cp .env.example .env   # then fill in DB_*, APP_KEY, REACHER_*, APP_URL
php artisan key:generate
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
chown -R www-data:www-data storage bootstrap/cache
```

Create the first user (registration is disabled; sign-in is via Google OAuth or seeded user). If you use Google OAuth, set the Google client credentials in `.env` and register `https://reachdraft.example.com/auth/google/callback` in Google Cloud Console.

### Step 6 — Nginx site (isolated from existing sites)

Create `/etc/nginx/sites-available/reachdraft` (use your own domain and the existing Cloudflare origin certificate, or issue a new cert):

```nginx
server {
    listen 80;
    server_name reachdraft.example.com;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    server_name reachdraft.example.com;

    ssl_certificate /etc/nginx/ssl/cloudflare-origin.pem;
    ssl_certificate_key /etc/nginx/ssl/cloudflare-origin.key;

    root /var/www/reachdraft/public;
    index index.php;
    client_max_body_size 12m;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm-reachdraft.sock;
    }

    location ~ /\. { deny all; }
}
```

```bash
ln -s /etc/nginx/sites-available/reachdraft /etc/nginx/sites-enabled/reachdraft
nginx -t && systemctl reload nginx
```

UFW already allows 80/443 from Cloudflare IP ranges; no new inbound ports are needed.

### Step 7 — Two queue workers + scheduler via Supervisor

`/etc/supervisor/conf.d/reachdraft.conf`:

```ini
[program:reachdraft-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/reachdraft/artisan queue:work database --queue=default --sleep=3 --tries=3 --timeout=90 --memory=128
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/reachdraft/storage/logs/worker.log
stopwaitsecs=360
```

`/etc/cron.d/reachdraft-scheduler` (run Laravel scheduler for queue cleanup/retries if enabled):

```
* * * * * www-data cd /var/www/reachdraft && php artisan schedule:run >> /dev/null 2>&1
```

```bash
supervisorctl reread && supervisorctl update && supervisorctl status
```

**Keep exactly 2 worker processes** (`REACHER_WORKERS=2`) so SMTP verification stays gentle and RAM remains bounded.

**Outreach safety cap:** campaign sending is limited to **25 recipients per Gmail account per campaign** (initial drafts + follow-ups count toward that cap).

---

## 5. Verification flow & safety

1. `POST /verify` parses and dedupes pasted addresses (limit 5000 unique per batch, 10 requests/minute per user).
2. `verification_batches` + `email_verifications` rows are created; one `VerifyEmailJob` is queued per unique address; the browser redirects immediately to the batch results page.
3. `VerifyEmailJob` calls `ReacherService` (`POST /v0/check_email` with `x-reacher-secret`), stores documented fields in JSONB `raw_response` / `mx_records`, and refreshes batch counters.
4. Only temporary failures (timeout / HTTP 5xx / 429 / connection errors) retry with backoff `10, 60, 300` seconds; permanent results never retry. `ShouldBeUnique` prevents duplicate jobs.
5. Pause sets batch status `PAUSED`; pending jobs release themselves without burning retries. Resume re-dispatches only `verified_at IS NULL` rows. **Retry unknown** (`POST /batches/{batch}/retry-unknown`) clears and re-queues only `UNKNOWN` / `BLOCKED` / `TIMEOUT` / `ERROR` rows; confirmed `VALID` / `INVALID` / `CATCH_ALL` results are never overwritten. `REACHER_MIN_INTERVAL_MS=1000` spaces requests across workers to reduce MX rate limiting.
6. Browser polling hits `/batches/{batch}/results` every 2.5s only while a batch is active; no WebSockets.
7. `UNKNOWN` is never `INVALID`; only documented Reacher `safe` results are `VALID`. SMTP verification cannot guarantee inbox delivery.

## 6. Test results

`php artisan test` — **18 tests, 81 assertions, all passing** (local SQLite :memory: test DB):

- `tests/Unit/EmailParserTest.php` — extraction, dedupe, invalid syntax/domain, `Name <email>` form
- `tests/Unit/ReacherServiceTest.php` — documented request/secret, valid, unknown, catch-all, disposable, role-based, invalid MX/syntax, timeout retryability
- `tests/Feature/VerificationTest.php` — auth protection, batch creation/dedupe/job dispatch, queue processing & counters, unknown vs catch-all safety, pause/resume, search/copy/CSV export, user-scoped batch access, dashboard summary
- `tests/Feature/CampaignQueueTest.php` — queued label creation on campaign store, queued draft/follow-up dispatch, progress endpoint, skip already-processed recipients

## 7. Post-deploy smoke test

```bash
cd /var/www/reachdraft
php artisan queue:work database --queue=default --stop-when-empty --tries=3 --timeout=90
curl -I https://reachdraft.example.com/dashboard      # expect 302 redirect to login
docker logs --tail 30 reachdraft-reacher
supervisorctl status
free -m
```

---

## 8. Current production: SMTP port 25 via the Mac bridge

Production host is Interserver `135.126.197.32` (`/var/www/reachdraft`, `https://reachdraft.lookupfy.com`). Interserver blocks outbound TCP 25 from the VPS, but the Mac has TCP 25 connectivity. Reacher supports a SOCKS5 proxy for SMTP checks (`RCH__PROXY__HOST`, `RCH__PROXY__PORT`), so all SMTP verification traffic is routed through the Mac while the Laravel app, queue workers, PostgreSQL and Reacher stay on the VPS.

```
Laravel queue worker (VPS)
  -> Reacher HTTP API 127.0.0.1:8085 (VPS Docker, --network=host)
  -> SOCKS5 127.0.0.1:11080 (reverse SSH tunnel, VPS loopback only)
  -> Mac SOCKS5 proxy 127.0.0.1:1080 (SMTP port 25 only)
  -> target MX:25 (from the Mac's public IP)
```

No app code changes are needed: `REACHER_BASE_URL` remains `http://127.0.0.1:8085`.

### One-time setup on the Mac

```bash
cd /path/to/Outbound-os
bash scripts/install_mac_bridge.sh
# Installs a LaunchAgent at ~/Library/LaunchAgents/com.reachdraft.mac-bridge.plist
# Copies the scripts into ~/.reachdraft/bin (outside ~/Documents so launchd can run them)
# Creates ~/.ssh/reachdraft_vps if missing
ssh-copy-id -i ~/.ssh/reachdraft_vps.pub root@135.126.197.32
launchctl list | grep reachdraft
```

`scripts/mac_smtp_socks5.py` is a dependency-free Python SOCKS5 proxy that only permits CONNECT to port 25. `scripts/mac_verification_bridge.sh` starts it, keeps a reverse SSH tunnel open (`-R 127.0.0.1:11080:127.0.0.1:1080`, `ExitOnForwardFailure=yes`, auto-reconnect), and survives Mac reboots and network changes. Logs: `~/.reachdraft/{bridge,socks5,tunnel}.log`.

### Reacher container on the VPS

```bash
SECRET="$(grep '^REACHER_SECRET=' /var/www/reachdraft/.env | cut -d= -f2-)"
docker stop reachdraft-reacher && docker rm reachdraft-reacher
docker run -d --name reachdraft-reacher --network=host --restart unless-stopped \
  --memory=256m --pids-limit=64 --security-opt=no-new-privileges:true \
  -e RCH__HTTP_HOST=127.0.0.1 \
  -e RCH__HTTP_PORT=8085 \
  -e RCH__HELLO_NAME=reachdraft.lookupfy.com \
  -e RCH__FROM_EMAIL=verify@reachdraft.lookupfy.com \
  -e RCH__HEADER_SECRET="$SECRET" \
  -e RCH__SMTP_TIMEOUT=20 \
  -e RCH__PROXY__HOST=127.0.0.1 \
  -e RCH__PROXY__PORT=11080 \
  -e RCH__WORKER__ENABLE=false \
  reacherhq/backend:latest
```

Because `GatewayPorts` is off in SSH, the tunnel listens only on `127.0.0.1:11080` on the VPS; `--network=host` lets the container reach it. Nothing is exposed publicly.

### Verify the SMTP path

```bash
# On the VPS: confirm tunnel + proxy are active
ss -ltnp | grep 11080
curl -s -X POST http://127.0.0.1:8085/v0/check_email \
  -H 'Content-Type: application/json' -H "x-reacher-secret: $SECRET" \
  -d '{"to_email":"someone@example.com"}'

# On the Mac: confirm Reacher's SMTP connections go through the proxy
tail -20 ~/.reachdraft/socks5.log
```

The response's `debug.smtp.verif_method.proxy` should be `"default"` and the Mac SOCKS5 log should show `CONNECT <mx-host>:25 OK`.

**Caveat:** Reacher takes the Mac's public IP reputation. Some mail providers (notably Gmail and Proton) reject residential IPs at the SMTP banner with `421 service not available (connection refused, too many connections)` or DNSBL blocks; those addresses remain `UNKNOWN` (never `INVALID`). With `REACHER_MIN_INTERVAL_MS=1000` the connection-refused/DNSBL rate drops sharply, and **Retry unknown** on the batch page re-checks only indeterminate rows. Switching the Mac to a cleaner network (e.g. mobile hotspot) helps further.

**When Interserver opens outbound port 25 (expected ~1 month):** remove `RCH__PROXY__HOST` and `RCH__PROXY__PORT` from the Reacher container (recreate it in normal bridge mode from `docker/reacher-compose.yml`, or keep `--network=host` without those two env vars), then stop the Mac LaunchAgent with `launchctl unload ~/Library/LaunchAgents/com.reachdraft.mac-bridge.plist`. No Laravel changes or redeploy are needed; verification then runs directly from the VPS IP.
