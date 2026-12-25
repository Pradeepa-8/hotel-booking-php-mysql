# Grandview House — Hotel Room Booking System (PHP & MySQL)

Complete PHP + MySQL (`mysqli`) CRUD application covering **Bookings** and **Customers** modules across 4 relational tables: `admins`, `rooms`, `customers`, and `bookings`.

## Features
- **Room Cards (`index.php`)** — Live rooms, rates, amenities, and property KPIs from MySQL.
- **Booking Form (`booking_form.php`)** — Saves bookings (and optional new customers) with `mysqli` prepared statements, overlap checks, and success/error messages.
- **Booking List (`bookings_list.php`)** — Displays saved reservations (`JOIN` query) with **View**, **Edit**, and **Delete** buttons on every row plus status filter tabs.
- **Booking Details (`booking_view.php`)** — Full reservation view, price breakdown, and `POST` status updates.
- **Edit Booking (`booking_edit.php`)** — Pre-filled with current database values, validates date overlaps, recalculates totals, and saves with a prepared `UPDATE`.
- **Delete Booking (`booking_delete.php`)** — Confirmation page that deletes strictly via `POST` with a prepared `DELETE`.
- **Customers Module (`customers.php`, `customer_view.php`, `customer_form.php`, `customer_edit.php`, `customer_delete.php`)** — Full CRUD module with search, booking history per guest, pre-filled edit form, and FK-safe `POST` delete confirmation.
- **Database Tables (`tables.php`)** — Browse live rows across `admins`, `rooms`, `customers`, and `bookings`.
- **Database Schema (`database.sql` & `setup.php`)** — Schema and dummy data only (port `3307` configured in `db.php`).

## How to Run Locally (XAMPP)
1. Copy the `php-hotel-booking` folder into your XAMPP `htdocs` folder.
2. Start **Apache** and **MySQL** in XAMPP Control Panel.
3. Import `database.sql` in phpMyAdmin (or open `setup.php` once).
4. Update host/port/password in `db.php` if your MySQL differs (`$db_port = 3307`).
5. Open:
   - `index.php` (Room Cards)
   - `booking_form.php` (Add Booking)
   - `bookings_list.php` (Bookings List — View / Edit / Delete)
   - `customers.php` (Customers Module — Add / View / Edit / Delete)
