# ReachDraft

**ReachDraft** is the rebranded Outbound OS Laravel application: one small, self-hosted app that combines email verification with Gmail outreach draft creation and follow-ups.

The name reflects the two jobs the app does: **reach** the right inbox (verify addresses with self-hosted Reacher) and **draft** personalized emails (initial + follow-up drafts via connected Gmail accounts). The app never sends marketing emails automatically.

## What's inside

- **Email verification** — paste 10–5000 business emails, extract/dedupe/validate syntax, verify each address with a queued job against self-hosted Reacher, see results and history, pause/resume batches, copy valid/invalid/unknown/selected emails, export CSV.
- **Outbound campaigns** — paste leads, dedupe and split across Gmail accounts (25 recipients per Gmail account per campaign), create/label Gmail drafts with company-default or first-name personalization, create follow-up drafts, delete campaign-created drafts on campaign deletion.
- **Domains & leads** — existing domain tracking and lead saving features preserved.
- **Queue-driven processing** — verification jobs, campaign label jobs, initial draft jobs and follow-up jobs all run through Laravel's database queue (two worker processes on the VPS).

## Stack

Laravel 13 / PHP 8.3 · Blade + plain CSS (no React/Vue/Next.js/Node backend) · PostgreSQL · Laravel Queue (`database`) · Docker for Reacher only.

## Quick start (local)

```bash
cp .env.example .env
php artisan key:generate
php artisan migrate

# Start the self-hosted Reacher backend (requires outbound TCP 25)
REACHER_SECRET='choose-a-long-random-secret' docker compose -f docker/reacher-compose.yml up -d

# In separate terminals:
php artisan serve
php artisan queue:work database --queue=default --tries=3 --timeout=90
```

Set `REACHER_BASE_URL=http://127.0.0.1:8085` and `REACHER_SECRET` to the same secret in `.env`.

## Main routes (all require authentication + CSRF)

| Route | Purpose |
| --- | --- |
| `GET /dashboard` | Outbound + email verification summary cards |
| `GET /verify`, `POST /verify` | Paste emails, create a verification batch (redirects to results) |
| `GET /batches`, `GET /batches/{batch}` | Batch history and batch results |
| `GET /batches/{batch}/results` | Filtered, paginated JSON results (lightweight polling) |
| `GET /batches/{batch}/emails` | Copy group emails (valid/invalid/unknown) |
| `POST /batches/{batch}/pause`, `POST /batches/{batch}/resume` | Pause / resume pending verification jobs |
| `GET /batches/{batch}/export` | Streamed CSV export |
| `POST /campaigns/{id}/jobs/drafts`, `.../followups` | Queue campaign draft / follow-up jobs |
| `GET /campaigns/{id}/jobs/progress` | Lightweight polling for campaign job progress |

## Verification safety

- `UNKNOWN` is **never** counted as `INVALID`. Only documented Reacher `safe` results are displayed as `VALID`.
- SMTP checks can be blocked by provider firewalls, catch-all domains and greylisting; a `VALID` result is not a guarantee of inbox delivery.
- No aggressive SMTP probing and no marketing email sending from the verification platform.
- Reacher internals and credentials are logged server-side only; browser errors stay generic.

## Tests

```bash
php artisan test
```

See [DEPLOYMENT.md](DEPLOYMENT.md) for VPS-specific deployment steps, environment variables, memory estimates and test results.
