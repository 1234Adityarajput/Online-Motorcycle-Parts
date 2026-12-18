# Online Motorcycle Parts & Services Shop Management System (BPSMS)

A PHP 8.2 web application for managing motorcycle parts inventory, online orders, client accounts, mechanics, and service requests, powered by **Cloudflare D1** (SQLite) and containerized for **Render**.

## Technology Stack

- **Backend**: PHP 8.2 (Apache)
- **Frontend**: HTML5, CSS3, Bootstrap 4, AdminLTE, jQuery, DataTables, SweetAlert2
- **Database**: Cloudflare D1 (SQLite-compatible serverless SQL via Cloudflare REST API)
- **Deployment**: Docker on Render

## Project Structure

- `bpsms/bpsms/` — Application web root
  - `classes/D1Env.php` — Environment and `.env` loader
  - `classes/D1Connection.php` — `mysqli`-compatible Cloudflare D1 REST API adapter (`D1Connection`, `D1Result`, `D1Statement`)
  - `classes/DBConnection.php` — Shared D1 database connection provider
  - `database/bpsms_d1.sql` — Idempotent SQLite/D1 schema, indexes, triggers, and seed data
  - `database/migrate_d1.php` — CLI script to initialize/verify Cloudflare D1 tables and seed records
  - `health.php` — JSON health check endpoint verifying Cloudflare D1 connectivity
- `Dockerfile` — Render production container (`php:8.2-apache`)
- `.env.example` — Template for required environment variables

## Required Environment Variables

Set these in `.env` locally (never commit `.env`) and in **Render → Environment**:

| Variable | Description |
|---|---|
| `CF_ACCOUNT_ID` (or `CLOUDFLARE_ACCOUNT_ID`) | Your Cloudflare Account ID |
| `CF_API_TOKEN` (or `CLOUDFLARE_API_TOKEN`) | Cloudflare API Token with **Account → D1 → Edit** permission |
| `CF_D1_DATABASE_ID` (or `D1_DATABASE_ID`) | Target Cloudflare D1 Database UUID |
| `BASE_URL` | Optional public base URL with trailing slash (auto-detected if omitted) |
| `APP_TIMEZONE` | Optional PHP timezone (defaults to `Asia/Manila`) |

## Cloudflare D1 Database Setup

1. Create a D1 database in your Cloudflare dashboard and note its **Database ID**.
2. Create an API Token with **Account → D1 → Edit** permission.
3. Configure `.env` from `.env.example`:
   ```bash
   cp .env.example .env
   ```
4. Run the idempotent migration script (safe to run multiple times without creating duplicate rows):
   ```bash
   php bpsms/bpsms/database/migrate_d1.php
   ```
   Alternatively, import `bpsms/bpsms/database/bpsms_d1.sql` directly using Wrangler or the Cloudflare D1 Console.

## Local Development

```bash
php -S localhost:8000 -t bpsms/bpsms
```

Then open:
- Storefront: `http://localhost:8000/`
- Admin Panel: `http://localhost:8000/admin/`
- Health Check: `http://localhost:8000/health.php`

## Render Deployment

1. Push this repository to GitHub (ensure `.env` is excluded via `.gitignore`).
2. In Render, create or configure a **Web Service** connected to this repository with **Docker** runtime (using the root `Dockerfile`).
3. Add the required environment variables (`CF_ACCOUNT_ID`, `CF_API_TOKEN`, `CF_D1_DATABASE_ID`, and optionally `BASE_URL`) in Render's **Environment** tab.
4. Deploy and verify `/health.php` returns `{"status":"ok","connected":true,"tables":14}`.
