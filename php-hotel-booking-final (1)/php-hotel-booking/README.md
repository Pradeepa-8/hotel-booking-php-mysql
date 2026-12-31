# Grandview House — Hotel Room Booking System

A full-stack **PHP + MySQL (`mysqli`)** hotel reservation and property management web application featuring a luxury responsive UI, live database dashboard counts, instant AJAX search, room photo uploads, session-based admin authentication, and **transactional double-booking prevention**.

> **Live Demo:** https://hotel-room-booking.free.nf  
> **Note:** This repository uses **dummy demo data only**. No real database credentials or passwords are included.

---

## Features

- **Database Dashboard Counts (`index.php`)** — Live MySQL KPI strip showing **Total Rooms** (with available count), **Total Bookings** (with active stays), **Total Customers**, **Total Admins**, and **Booked Revenue** (excluding cancelled).
- **Double-Booking Blocker (`check_availability.php`, `booking_form.php`, `booking_edit.php`, `booking_view.php`)** — Blocks overlapping reservations for the same room across **create**, **edit**, and **status reactivation** using MySQL transactions with `FOR UPDATE` row locking. Includes a live availability warning banner and an "Already booked dates" sidebar list.
- **Bookings CRUD (`booking_form.php`, `bookings_list.php`, `booking_view.php`, `booking_edit.php`, `booking_delete.php`)** — Create (with optional inline new customer), view details, edit with automatic total recalculation, update status, and `POST` delete confirmation.
- **Customers CRUD (`customers.php`, `customer_form.php`, `customer_view.php`, `customer_edit.php`, `customer_delete.php`)** — Full guest records management with lowercase email normalization, duplicate-email protection, booking history per guest, and FK-safe deletion.
- **Live Search, Sorting & Pagination (`search.php`, `bookings_list.php`, `customers.php`, `index.php`)** — Instant search without page reload using JavaScript `fetch()` and auth-protected JSON endpoints (`401` JSON when signed out), column sorting, status filters, and `LIMIT`/`OFFSET` pagination.
- **Room Photo Upload (`room_upload.php`)** — Upload JPG/PNG room photos under 2 MB with live preview, MIME verification (`finfo`), image header validation (`getimagesize()`), random filenames, and script-blocked `uploads/.htaccess`.
- **Admin Authentication & Security (`auth.php`, `login.php`, `logout.php`, `setup_admin.php`)** — `password_hash()` / `password_verify()`, session fixation protection (`session_regenerate_id(true)`), CSRF protection on every state-changing `POST` form, prepared statements everywhere, escaped HTML output, and `require_login()` protecting every app page.
- **Responsive Luxury UI & Footer (`style.css`, `footer.php`)** — Deep Forest Emerald, Champagne Gold, and Travertine Ivory theme with hero photography, glass login screen, subtle animations (`prefers-reduced-motion` compliant), 3-column footer, and mobile-friendly 2-row header.
- **Database Browser (`tables.php`)** — View live rows across `admins` (excluding `password_hash`), `rooms`, `customers`, and `bookings`.

---

## Tech Stack

- **Backend:** PHP 8+ (`mysqli` prepared statements & transactions)
- **Database:** MySQL / MariaDB (4 relational tables: `admins`, `rooms`, `customers`, `bookings`)
- **Frontend:** HTML5, CSS3 (custom design system, animations, responsive media queries), Vanilla JavaScript (`fetch` API)
- **Fonts:** Fraunces, DM Sans, IBM Plex Mono (Google Fonts)
- **Hosting:** InfinityFree (Free PHP + MySQL shared hosting)

---

## Screenshots

Save your screenshots inside a `screenshots/` folder in this repo to display them directly below:

| Page | Preview |
| :--- | :--- |
| **Login Page** | `![Login Page](screenshots/login.png)` |
| **Dashboard & Total Counts** | `![Dashboard](screenshots/dashboard.png)` |
| **Live Room Search** | `![Live Search](screenshots/live-search.png)` |
| **Double-Booking Blocked** | `![Double Booking Blocked](screenshots/double-booking-blocked.png)` |
| **Bookings List** | `![Bookings List](screenshots/bookings-list.png)` |
| **Room Photo Upload** | `![Photo Upload](screenshots/room-upload.png)` |
| **Mobile View** | `![Mobile View](screenshots/mobile-view.png)` |

---

## How to Run Locally (XAMPP)

1. Copy the `php-hotel-booking` folder into your XAMPP `htdocs` directory.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Import **`database.sql`** in phpMyAdmin (or visit `setup.php` once).
4. Visit **`setup_admin.php`** once in your browser to create your local admin login (hashed with `password_hash()`).
5. Local defaults in `db.php` use `localhost`, user `root`, empty password, database `hotel_booking`, port `3307`. To override locally without editing `db.php`, copy `config.example.php` to **`config.local.php`**.
6. Open **`login.php`** to sign in.

---

## How to Deploy to InfinityFree

1. Create a free account, subdomain, and MySQL database in InfinityFree (**MySQL Databases**).
2. Open **phpMyAdmin**, select your database, and import **`database_infinityfree.sql`** (contains no `CREATE DATABASE` / `USE` statements).
3. Open **File Manager → `htdocs/`** and upload all files and subfolders (`images/`, `uploads/`) from inside `php-hotel-booking/`.
4. Copy/rename **`config.example.php`** to **`config.local.php`** on the server and enter your hosting MySQL hostname, username, password, database name, and port `3306`.
5. Open `https://your-domain/setup_admin.php` once to create an admin login, then sign in at **`login.php`**.

---

## QA & Validation Checklist

- Empty forms & invalid inputs show clear validation messages on both browser and server.
- Duplicate customer emails, duplicate admin usernames, and overlapping room bookings are blocked cleanly.
- Invalid or wrong admin passwords are rejected with a generic error message.
- Visiting any protected page while logged out redirects to `login.php` (and JSON endpoints return HTTP `401`).
- Mobile view (`360px`–`768px`) uses a 2-row scrollable topbar, single-column grids, wrapped room actions, and zero horizontal overflow.

---

## Security Note

- **`config.local.php`**, **`.env`**, and uploaded files under **`uploads/*`** are excluded via `.gitignore`.
- **Never** commit or share real database or admin passwords in this `README.md`, screenshots, or GitHub.
- Always use dummy demo data for class submissions.
