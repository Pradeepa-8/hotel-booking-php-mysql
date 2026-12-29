# Grandview House — Hotel Room Booking System (PHP & MySQL)

Complete PHP + MySQL (`mysqli`) CRUD application covering **Bookings** and **Customers** modules across 4 relational tables: `admins`, `rooms`, `customers`, and `bookings`.

## Features
- **Room Cards & Live Search (`index.php` + `search.php`)** — Live rooms, rates, amenities, and property KPIs from MySQL with **instant search without page reload** (JavaScript `fetch()` + auth-protected PHP JSON endpoint `search.php`) and category filter.
- **Room Photo Upload (`room_upload.php`)** — Protected upload form letting signed-in admins upload a new photo for any room with live preview. Enforces **JPG/PNG only** and **under 2 MB** on both browser and server (`finfo` MIME check, `getimagesize()`, safe random filenames, script-blocked `uploads/.htaccess`, and CSRF protection).
- **Booking Form (`booking_form.php`)** — Saves bookings (and optional new customers) with `mysqli` prepared statements, overlap checks, and success/error messages.
- **Booking List (`bookings_list.php`)** — Displays saved reservations (`JOIN` query) with **live AJAX search**, **sorting** (dropdown + clickable column headers), **MySQL pagination** (`LIMIT`/`OFFSET` + per-page selector), status filter tabs, and **View / Edit / Delete** buttons.
- **Booking Details (`booking_view.php`)** — Full reservation view, uploaded room photo preview, price breakdown, and `POST` status updates.
- **Edit Booking (`booking_edit.php`)** — Pre-filled with current database values, validates date overlaps, recalculates totals, and saves with a prepared `UPDATE`.
- **Delete Booking (`booking_delete.php`)** — Confirmation page that deletes strictly via `POST` with a prepared `DELETE`.
- **Customers Module (`customers.php`, `customer_view.php`, `customer_form.php`, `customer_edit.php`, `customer_delete.php`)** — Full CRUD module with **live AJAX search**, **sorting**, **pagination**, booking history per guest, pre-filled edit form, and FK-safe `POST` delete confirmation.
- **Admin Authentication & Sessions (`auth.php`, `login.php`, `logout.php`, `setup_admin.php`)** — `username` and `password_hash` columns on `admins`, hashed via `password_hash()`, verified via `password_verify()`, session fixation protection (`session_regenerate_id(true)`), CSRF protection on state-changing `POST` forms, and `require_login()` protecting every app page including `search.php` (401 JSON when signed out) and `room_upload.php`.
- **Database Tables (`tables.php`)** — Browse live rows across `admins` (excluding `password_hash`), `rooms`, `customers`, and `bookings`.
- **Database Schema (`database.sql` & `setup.php`)** — Schema and dummy data only (port `3307` configured in `db.php`).

## How to Run Locally (XAMPP)
1. Copy the `php-hotel-booking` folder into your XAMPP `htdocs` folder.
2. Start **Apache** and **MySQL** in XAMPP Control Panel.
3. For a fresh database, import `database.sql` in phpMyAdmin (or open `setup.php` once). For an **existing** database, keep your data and go straight to step 4.
4. Open **`setup_admin.php`** once in your browser — it automatically adds `username` & `password_hash` columns (if missing) and lets you create an admin password hashed with `password_hash()`.
5. Update host/port/password in `db.php` if your MySQL differs (`$db_port = 3307`).
6. Open **`login.php`** to sign in and access:
   - `index.php` (Room Cards + Live Search without reload via `search.php`)
   - `room_upload.php` (Room Photo Upload — JPG / PNG only, under 2 MB)
   - `booking_form.php` (Add Booking)
   - `bookings_list.php` (Bookings List — Live Search / Sort / Pagination / View / Edit / Delete)
   - `customers.php` (Customers Module — Live Search / Sort / Pagination / Add / View / Edit / Delete)
   - `logout.php` (Sign out safely)

> **Security note:** Never push real passwords, `.env` files, or private database credentials to GitHub.

