# Men's Salon Management System (MSMS)

A PHP 8.2 web application for managing Men's Salon services, customer appointment bookings, and admin operations — containerized with Docker (`php:8.2-apache`) for **Render** and powered by **Cloudflare D1** (with MySQLi fallback).

---

## Live Application

- **Live App URL:** `https://men-salon-management-system.onrender.com/`
- **Admin Panel:** `https://men-salon-management-system.onrender.com/admin/login.php`
- **1-Click DB Setup:** `https://men-salon-management-system.onrender.com/db_setup.php`
- **Health Check Endpoint:** `https://men-salon-management-system.onrender.com/db_setup.php?health=1`

---

## Default Login Credentials

| Role | Username | Password | Login URL |
| :--- | :--- | :--- | :--- |
| **Administrator** | `admin` | `admin123` | `/admin/login.php` |
| **Staff User** | `jsmith` | `jsmith123` | `/admin/login.php` |

> **Security Tip:** Log in to `/admin/index.php?page=user` after deployment and update the default passwords.

---

## Cloudflare D1 Environment Variables (Render)

Configure these environment variables on **Render Dashboard → Environment** (also defined in [`render.yaml`](render.yaml)):

| Variable | Example / Value | Description |
| :--- | :--- | :--- |
| `DB_DRIVER` | `d1` | Activates the Cloudflare D1 REST driver (`classes/D1Client.php`) |
| `CF_ACCOUNT_ID` | `<your-cloudflare-account-id>` | Cloudflare Account ID |
| `CF_D1_DATABASE_ID` | `<your-d1-database-id>` | Cloudflare D1 Database UUID |
| `CF_API_TOKEN` | `<your-cloudflare-api-token>` | Cloudflare API Token with D1 Edit permission |
| `BASE_URL` | `https://men-salon-management-system.onrender.com/` | Optional explicit base URL |

---

## Deployment & Setup Guide

### 1. Cloudflare D1 Database
1. Create a D1 database in Cloudflare Dashboard and copy `CF_ACCOUNT_ID`, `CF_D1_DATABASE_ID`, and `CF_API_TOKEN`.
2. Schema & seed data live in [`msms/msms/database/msms_d1.sql`](msms/msms/database/msms_d1.sql).

### 2. Deploy on Render (Docker)
1. Push this repository to GitHub (`main` branch).
2. Add the Cloudflare D1 Environment Variables on **Render Dashboard → Environment** (`DB_DRIVER=d1`, `CF_ACCOUNT_ID`, `CF_D1_DATABASE_ID`, `CF_API_TOKEN`).
3. Deploy! `Dockerfile` + `start.sh` automatically bind Apache to Render's dynamic `$PORT` with `UseCanonicalName Off` and `UseCanonicalPhysicalPort Off` so reverse-proxy redirects never leak `:10000`.

### 3. Verify / Re-Import Database (1-Click)
1. Open `https://men-salon-management-system.onrender.com/db_setup.php?health=1` to confirm `driver: "cloudflare_d1"` and `tables_ready: true`.
2. Visit `/db_setup.php` anytime for 1-click schema import/reset and click **Go to Admin Login** (`admin` / `admin123`).
