# Grandview House — Hotel Room Booking System (PHP & MySQL)

Complete PHP + MySQL (`mysqli`) CRUD application covering **Bookings** and **Customers** modules across 4 relational tables: `admins`, `rooms`, `customers`, and `bookings`.

## Features
- **Database Dashboard Counts (`index.php`)** — Live clickable KPI strip showing exact MySQL totals for **Total rooms** (with available count), **Total bookings** (with active stays), **Total customers**, **Total admins**, and **Booked revenue**.
- **Room Cards & Live Search (`index.php` + `search.php`)** — Live rooms, rates, and amenities from MySQL with **instant search without page reload** (JavaScript `fetch()` + auth-protected PHP JSON endpoint `search.php`) and category filter.
- **Double-Booking Blocker (`check_availability.php`, `booking_form.php`, `booking_edit.php`, `booking_view.php`)** — Prevents overlapping reservations for the same room (excluding `Cancelled` and `Checked-Out` stays) across **create**, **edit**, and **status reactivation** using database transactions with row locking (`FOR UPDATE`). Also displays a live availability banner and already-booked date ranges directly on the booking form.
- **Room Photo Upload (`room_upload.php`)** — Protected upload form letting signed-in admins upload a new photo for any room with live preview. Enforces **JPG/PNG only** and **under 2 MB** on both browser and server (`finfo` MIME check, `getimagesize()`, safe random filenames, script-blocked `uploads/.htaccess`, and CSRF protection).
- **Booking Form (`booking_form.php`)** — Saves bookings (and optional new customers) with `mysqli` prepared statements, strict date validation, transactional overlap blocking, and clear success/error messages.
- **Booking List (`bookings_list.php`)** — Displays saved reservations (`JOIN` query) with **live AJAX search**, **sorting** (dropdown + clickable column headers), **MySQL pagination** (`LIMIT`/`OFFSET` + per-page selector), status filter tabs, and **View / Edit / Delete** buttons.
- **Booking Details (`booking_view.php`)** — Full reservation view, uploaded room photo preview, price breakdown, and conflict-checked `POST` status updates.
- **Edit Booking (`booking_edit.php`)** — Pre-filled with current database values, blocks overlapping dates (excluding the current booking), recalculates totals, and saves with a prepared `UPDATE`.
- **Delete Booking (`booking_delete.php`)** — Confirmation page that deletes strictly via `POST` with a prepared `DELETE`.
- **Customers Module (`customers.php`, `customer_view.php`, `customer_form.php`, `customer_edit.php`, `customer_delete.php`)** — Full CRUD module with **live AJAX search**, **sorting**, **pagination**, booking history per guest, pre-filled edit form, and FK-safe `POST` delete confirmation.
- **Admin Authentication & Sessions (`auth.php`, `login.php`, `logout.php`, `setup_admin.php`)** — `username` and `password_hash` columns on `admins`, hashed via `password_hash()`, verified via `password_verify()`, session fixation protection (`session_regenerate_id(true)`), CSRF protection on state-changing `POST` forms, and `require_login()` protecting every app page including `search.php`, `check_availability.php` (401 JSON when signed out), and `room_upload.php`.
- **Database Tables (`tables.php`)** — Browse live rows across `admins` (excluding `password_hash`), `rooms`, `customers`, and `bookings`.
- **Database Files (`database.sql`, `database_infinityfree.sql`, `setup.php`)** — Schema and dummy data only. Use `database_infinityfree.sql` on shared hosting (no `CREATE DATABASE` / `USE` statements).

## How to Run Locally (XAMPP)
1. Copy the `php-hotel-booking` folder into your XAMPP `htdocs` folder.
2. Start **Apache** and **MySQL** in XAMPP Control Panel.
3. For a fresh database, import `database.sql` in phpMyAdmin (or open `setup.php` once). For an **existing** database, keep your data and go straight to step 4.
4. Open **`setup_admin.php`** once in your browser — it automatically adds `username` & `password_hash` columns (if missing) and lets you create an admin password hashed with `password_hash()`.
5. Local defaults in `db.php` are `localhost`, user `root`, empty password, DB `hotel_booking`, port `3307`. To override locally without changing `db.php`, copy `config.example.php` to `config.local.php`.
6. Open **`login.php`** to sign in and test all features.

## How to Deploy to InfinityFree (Free PHP + MySQL Hosting)
1. Sign up at **infinityfree.com** and create a free hosting account with a free subdomain.
2. In the control panel (**MySQL Databases**), create a new database and note the **MySQL Hostname**, **Username**, **Password**, and **Database Name** (port is `3306`).
3. Open **phpMyAdmin** for that database and import **`database_infinityfree.sql`** (safe for shared hosting — no `CREATE DATABASE` or `USE` errors).
4. Open **Online File Manager → `htdocs/`** and upload all files from inside `php-hotel-booking/`.
5. Copy/rename **`config.example.php`** to **`config.local.php`** on the hosting server and fill in your InfinityFree database details (leave `port` as `3306`).
6. Open `https://your-subdomain/setup_admin.php` once to create your admin login, then sign in at `login.php`.
7. Test **login**, **dashboard counts**, **add/edit/delete booking**, **double-booking block** (same room + overlapping dates), **live search**, and **room photo upload** on your live link.

> **Security note:** `config.local.php` and `uploads/*` are already listed in `.gitignore`. **Never** commit or push your live hosting database password to GitHub. Use dummy data only.


