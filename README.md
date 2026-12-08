# Men's Salon Management System (MSMS)

A PHP 8.2 + MySQL web application for managing Men's Salon services, customer appointment bookings, and admin operations — containerized with Docker (`php:8.2-apache`) for **Render** and secured with SSL for **Aiven Cloud MySQL**.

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

## Aiven Cloud MySQL Environment Variables

Configure these environment variables on **Render Dashboard → Environment** (also defined in [`render.yaml`](render.yaml)):

| Variable | Example / Default | Description |
| :--- | :--- | :--- |
| `DB_SERVER` | `mysql-xxxx.aivencloud.com` | Aiven MySQL host |
| `DB_PORT` | `26284` | Aiven custom 5-digit MySQL port |
| `DB_USERNAME` | `avnadmin` | Aiven MySQL username |
| `DB_PASSWORD` | `<your-aiven-password>` | Aiven MySQL password |
| `DB_NAME` | `defaultdb` | Target Aiven database name |
| `DB_SSL` | `true` | Enforces SSL (`mysqli_init` + `MYSQLI_CLIENT_SSL`) |
| `BASE_URL` | `https://your-app.onrender.com/` | Optional explicit base URL (auto-detected behind Render proxy if omitted) |

---

## Deployment & Setup Guide

### 1. Create Aiven Cloud MySQL Database
1. Sign in to [Aiven Console](https://console.aiven.io/) and create a **MySQL** service (Free Tier supported).
2. Copy **Host** (`DB_SERVER`), **Port** (`DB_PORT`), **User** (`DB_USERNAME`), **Password** (`DB_PASSWORD`), and **Database Name** (`DB_NAME`, usually `defaultdb`).

### 2. Deploy on Render (Docker)
1. Push this repository to GitHub (`main` branch).
2. On [Render Dashboard](https://dashboard.render.com/), choose **New + → Blueprint** (or **Web Service → Docker**) and connect `maheshchouhanmsk12-sketch/Men-Salon-Management-System`.
3. Add the Aiven Environment Variables listed above (`DB_SSL=true`).
4. Deploy! `Dockerfile` + `start.sh` automatically bind Apache to Render's dynamic `$PORT` with `UseCanonicalName Off` and `UseCanonicalPhysicalPort Off` so reverse-proxy redirects never leak `:10000`.

### 3. Import Database Schema (1-Click)
1. Open `https://<your-render-url>/db_setup.php`.
2. Verify the green **Connected (SSL: Active)** health status.
3. Click **1-Click Import msms_db.sql** (automatically handles `SET FOREIGN_KEY_CHECKS=0` and Aiven primary key requirements).
4. Click **Go to Admin Login** and sign in with `admin` / `admin123`.

---

## Project Modifications & Backups

Every original source file that was modified has a safe `.original` backup alongside it (e.g., `initialize.php.original`, `DBConnection.php.original`).

Key upgrades applied:
- **PHP 8.2 Compatibility:** Constructor-based property initialization, safe `mysqli_result` and null checks.
- **Aiven SSL MySQL:** `mysqli_init()` + `MYSQLI_CLIENT_SSL` + 5-digit custom port support.
- **Render Reverse Proxy Fix:** `Dockerfile`, `start.sh`, `render.yaml`, direct file routing (`admin/login.php`, `admin/index.php`), and port-stripping `.htaccess`.
- **1-Click Installer:** `msms/msms/db_setup.php` with JSON health check (`?health=1`).
