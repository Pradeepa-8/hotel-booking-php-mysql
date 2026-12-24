# Grandview House — PHP & MySQL (mysqli) Hotel Booking System

Complete, ready-to-run PHP + MySQL assignment submission matching the 4-table design (**admins**, **rooms**, **customers**, **bookings**).

## Setup Instructions (XAMPP + phpMyAdmin)

1. **Copy folder to XAMPP**
   - Extract `php-hotel-booking` into `C:\xampp\htdocs\php-hotel-booking` (Windows) or `/Applications/XAMPP/htdocs/php-hotel-booking` (macOS).
2. **Start Apache & MySQL**
   - Open XAMPP Control Panel and click **Start** on both **Apache** and **MySQL**.
3. **Import database in phpMyAdmin**
   - Open `http://localhost/phpmyadmin`.
   - Click **Import** → select `database.sql` from this folder → click **Go**.
   - This creates the `hotel_booking` database with `admins`, `rooms`, `customers`, and `bookings` tables plus dummy seed data.
4. **Verify `db.php`**
   - Default XAMPP credentials are pre-configured (`host: localhost`, `user: root`, `pass: ''`, `db: hotel_booking`). Update if your MySQL has a password.
5. **Open the app in your browser**
   - Room cards: `http://localhost/php-hotel-booking/index.php`
   - Booking form: `http://localhost/php-hotel-booking/booking_form.php`
   - Booking list: `http://localhost/php-hotel-booking/bookings_list.php`
   - All 4 database tables: `http://localhost/php-hotel-booking/tables.php`

## Checklist for Submission

- [x] Database & 4 tables (`admins`, `rooms`, `customers`, `bookings`) created in phpMyAdmin
- [x] `db.php` MySQL connection using `mysqli`
- [x] `booking_form.php` saves bookings (and optional new customers) using **prepared statements** (`$conn->prepare()` + `bind_param()`) with date-overlap validation
- [x] `bookings_list.php` shows saved records from MySQL (`JOIN` query) with status updates & delete via prepared statements
- [x] Success and error messages shown after submit
- [x] `.sql` file (`database.sql`) uses dummy data only

## Screenshots to Take

1. `booking_form.php` (after submitting, showing the green success message)
2. `bookings_list.php` (showing your newly saved row from MySQL)
3. phpMyAdmin → `hotel_booking` → `bookings` → **Browse** tab
