# Grandview House — Hotel Room Booking System

A full-stack **PHP + MySQL (`mysqli`)** hotel reservation and property management web application featuring a luxury responsive UI, live database dashboard counts, instant AJAX search, room photo uploads, session-based admin authentication, and **transactional double-booking prevention**.

> **Live Demo:** https://hotel-room-booking.free.nf  
> **Note:** Uses **dummy demo data only**. No real database credentials or passwords are included.

---

## Features

- **Database Dashboard Counts (`index.php`)** — Live MySQL KPI cards for **Total Rooms** (with available count), **Total Bookings** (with active stays), **Total Customers**, **Total Admins**, and **Booked Revenue** (excluding cancelled).
- **Double-Booking Blocker (`check_availability.php`, `booking_form.php`, `booking_edit.php`, `booking_view.php`)** — Blocks overlapping reservations for the same room across create, edit, and status reactivation using MySQL transactions (`FOR UPDATE`), with a live warning banner and already-booked dates list.
- **Bookings CRUD (`booking_form.php`, `bookings_list.php`, `booking_view.php`, `booking_edit.php`, `booking_delete.php`)** — Create (with optional inline new customer), view, edit with auto total recalculation, status update, and `POST` delete confirmation.
- **Customers CRUD (`customers.php`, `customer_form.php`, `customer_view.php`, `customer_edit.php`, `customer_delete.php`)** — Full guest records management with duplicate-email blocking, lowercase email normalization, booking history, and FK-safe delete.
- **Live Search, Sorting & Pagination (`search.php`, `bookings_list.php`, `customers.php`, `index.php`)** — Instant search without page reload (`fetch()` + auth-protected JSON endpoint), column sorting, status filter tabs, and `LIMIT`/`OFFSET` pagination.
- **Room Photo Upload (`room_upload.php`)** — JPG/PNG upload under 2 MB with live preview, `finfo` MIME validation, `getimagesize()`, random filenames, and script-blocked `uploads/.htaccess`.
- **Admin Auth & Security (`auth.php`, `login.php`, `logout.php`, `setup_admin.php`)** — `password_hash()` / `password_verify()`, session fixation protection (`session_regenerate_id(true)`), CSRF tokens on all state-changing `POST` forms, prepared statements, escaped HTML output, and `require_login()` protecting every page (`401` JSON on API endpoints).
- **Responsive Luxury UI & Footer (`style.css`, `footer.php`)** — Deep Forest Emerald, Champagne Gold, and Travertine Ivory theme with hero photography, frosted glass login backdrop, smooth animations (`prefers-reduced-motion` compliant), 3-column footer, and mobile-friendly 2-row header.
- **Database Tables Viewer (`tables.php`)** — Browse live rows across `admins` (excluding `password_hash`), `rooms`, `customers`, and `bookings`.

---

## Tech Used

- **Backend:** PHP 8+ (`mysqli` prepared statements & transactions)
- **Database:** MySQL / MariaDB (`admins`, `rooms`, `customers`, `bookings`)
- **Frontend:** HTML5, CSS3 (custom responsive theme & animations), Vanilla JavaScript (`fetch` API)
- **Fonts:** Fraunces, DM Sans, IBM Plex Mono (Google Fonts)
- **Hosting:** InfinityFree (Free PHP + MySQL hosting)

---

## Screenshots

### Login Page
![Login Page](screenshots/login.png)

### Dashboard & Live Database Counts
![Dashboard](screenshots/dashboard.png)

### Live Room Search (Without Page Reload)
![Live Search](screenshots/live-search.png)

### Double-Booking Blocked (Pradeepa Feature)
![Double Booking Blocked](screenshots/double-booking-blocked.png)

### Booking Date Validation & Blocked Ranges
![Date Validation](screenshots/date-validation.png)

### Room Photo Upload
![Room Photo Upload](screenshots/room-upload.png)

### Mobile View
![Mobile View](screenshots/mobile-view.png)

---

## How to Run Locally (XAMPP)

1. Copy the `php-hotel-booking` folder into your XAMPP `htdocs` folder.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Import **`database.sql`** in phpMyAdmin (or open `setup.php` once).
4. Open **`setup_admin.php`** once in your browser to create your local admin login (hashed with `password_hash()`).
5. Local defaults in `db.php` use `localhost`, user `root`, empty password, database `hotel_booking`, port `3307`. To override locally without editing `db.php`, copy `config.example.php` to **`config.local.php`**.
6. Open **`login.php`** to sign in.

---

## How to Deploy on InfinityFree

1. Create a free account, subdomain, and MySQL database in **MySQL Databases**.
2. Open **phpMyAdmin**, select your database, and import **`database_infinityfree.sql`** (no `CREATE DATABASE` / `USE` statements).
3. Open **File Manager → `htdocs/`** and upload all files and folders (`images/`, `uploads/`) from inside `php-hotel-booking/`.
4. Rename **`config.example.php`** to **`config.local.php`** on the server and enter your hosting MySQL details (port `3306`).
5. Open `https://your-domain/setup_admin.php` once to create an admin login, then sign in at **`login.php`**.

---

## QA & Testing Checklist

- Empty forms & invalid inputs show clear validation messages on both client and server.
- Duplicate customer emails, duplicate admin usernames, and overlapping room bookings are blocked cleanly.
- Invalid or wrong admin passwords are rejected safely.
- Visiting any protected page while logged out redirects to `login.php` (JSON endpoints return HTTP `401`).
- Mobile view (`360px`–`768px`) displays a clean 2-row scrollable header, single-column grids, and zero sideways overflow.

---

## Security Note

- **`config.local.php`**, **`.env`**, and uploaded files in **`uploads/*`** are listed in `.gitignore`.
- **Never** commit or share real database or admin passwords in GitHub or README.
- This project uses dummy demo data only.
