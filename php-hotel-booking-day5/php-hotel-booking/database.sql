-- Grandview House — Hotel Room Booking System
-- MySQL / MariaDB Schema & Dummy Seed Data (phpMyAdmin Compatible)

CREATE DATABASE IF NOT EXISTS `hotel_booking`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `hotel_booking`;

-- Drop tables in FK-safe order if re-importing
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `bookings`;
DROP TABLE IF EXISTS `customers`;
DROP TABLE IF EXISTS `rooms`;
DROP TABLE IF EXISTS `admins`;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------------
-- 1. Admins Table
-- ---------------------------------------------------------------------------
CREATE TABLE `admins` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(160) NOT NULL,
  `username` VARCHAR(60) DEFAULT NULL,
  `password_hash` VARCHAR(255) DEFAULT NULL,
  `phone` VARCHAR(40) DEFAULT NULL,
  `role` VARCHAR(60) NOT NULL,
  `department` VARCHAR(80) DEFAULT NULL,
  `status` ENUM('Active', 'Inactive') NOT NULL DEFAULT 'Active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admins_email` (`email`),
  UNIQUE KEY `uq_admins_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 2. Rooms Table
-- ---------------------------------------------------------------------------
CREATE TABLE `rooms` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `room_number` VARCHAR(12) NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `category` ENUM('Standard', 'Deluxe', 'Executive', 'Suite', 'Penthouse') NOT NULL DEFAULT 'Standard',
  `floor` TINYINT UNSIGNED NOT NULL,
  `area_sqm` SMALLINT UNSIGNED NOT NULL,
  `capacity` TINYINT UNSIGNED NOT NULL,
  `bed_type` VARCHAR(60) NOT NULL,
  `nightly_rate` DECIMAL(10,2) NOT NULL,
  `status` ENUM('Available', 'Occupied', 'Cleaning', 'Maintenance') NOT NULL DEFAULT 'Available',
  `image_file` VARCHAR(255) DEFAULT NULL,
  `amenities` VARCHAR(255) DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rooms_number` (`room_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 3. Customers Table
-- ---------------------------------------------------------------------------
CREATE TABLE `customers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(160) NOT NULL,
  `phone` VARCHAR(40) DEFAULT NULL,
  `city` VARCHAR(80) DEFAULT NULL,
  `country` VARCHAR(80) DEFAULT NULL,
  `id_document` VARCHAR(60) DEFAULT NULL,
  `loyalty_tier` ENUM('Standard', 'Silver', 'Gold', 'Platinum') NOT NULL DEFAULT 'Standard',
  `notes` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_customers_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 4. Bookings Table
-- ---------------------------------------------------------------------------
CREATE TABLE `bookings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_code` VARCHAR(24) NOT NULL,
  `customer_id` INT UNSIGNED NOT NULL,
  `room_id` INT UNSIGNED NOT NULL,
  `admin_id` INT UNSIGNED NOT NULL,
  `check_in` DATE NOT NULL,
  `check_out` DATE NOT NULL,
  `guests` TINYINT UNSIGNED NOT NULL,
  `nightly_rate` DECIMAL(10,2) NOT NULL,
  `subtotal` DECIMAL(10,2) NOT NULL,
  `tax_amount` DECIMAL(10,2) NOT NULL,
  `service_fee` DECIMAL(10,2) NOT NULL DEFAULT 35.00,
  `total_amount` DECIMAL(10,2) NOT NULL,
  `status` ENUM('Pending', 'Confirmed', 'Checked-In', 'Checked-Out', 'Cancelled') NOT NULL DEFAULT 'Pending',
  `payment_status` ENUM('Unpaid', 'Deposit Paid', 'Paid', 'Refunded') NOT NULL DEFAULT 'Unpaid',
  `special_requests` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_bookings_code` (`booking_code`),
  KEY `idx_bookings_customer` (`customer_id`),
  KEY `idx_bookings_room` (`room_id`),
  KEY `idx_bookings_admin` (`admin_id`),
  CONSTRAINT `fk_bookings_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_bookings_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_bookings_admin` FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Dummy Seed Data (Safe for Class / Demo Use Only)
-- ---------------------------------------------------------------------------

INSERT INTO `admins` (`full_name`, `email`, `phone`, `role`, `department`, `status`) VALUES
('Claire Halvorsen', 'c.halvorsen@example.com', '+1 (415) 555-0142', 'General Manager', 'Executive Operations', 'Active'),
('David Okafor', 'd.okafor@example.com', '+1 (415) 555-0188', 'Front Desk Lead', 'Guest Services', 'Active'),
('Mei-Ling Zhou', 'm.zhou@example.com', '+1 (415) 555-0194', 'Reservations Manager', 'Revenue & Bookings', 'Active'),
('Thomas Brennan', 't.brennan@example.com', '+1 (415) 555-0126', 'Night Auditor', 'Finance & Compliance', 'Inactive');

INSERT INTO `rooms` (`room_number`, `name`, `category`, `floor`, `area_sqm`, `capacity`, `bed_type`, `nightly_rate`, `status`, `image_file`, `amenities`, `description`) VALUES
('201', 'Courtyard Queen', 'Standard', 2, 30, 2, '1 Queen Bed', 215.00, 'Available', 'courtyard_queen.jpg', 'Garden View · Rain Shower · Espresso Bar · Wi-Fi', 'Calm limewash walls and oak furnishings overlooking the shaded inner courtyard.'),
('204', 'Garden Twin', 'Standard', 2, 34, 2, '2 Twin Beds', 245.00, 'Available', 'garden_twin.jpg', 'Terrace Doors · Twin Bedding · Tea Service · Blackout Drapes', 'Direct courtyard doors opening onto quiet ferns and maple trees with twin oak beds.'),
('308', 'Deluxe King', 'Deluxe', 3, 42, 2, '1 King Bed', 320.00, 'Occupied', 'deluxe_king.jpg', 'Walnut Millwork · Reading Nook · Soaking Shower · City View', 'Sunlit corner bedroom anchored by a custom walnut headboard and brass sconces.'),
('412', 'Executive Studio', 'Executive', 4, 48, 3, '1 King + Lounge', 385.00, 'Available', 'executive_studio.jpg', 'Full Work Desk · Smart Lighting · Mini-Fridge · Late Checkout', 'Tailored for longer business stays with a full-length walnut desk and acoustic glazing.'),
('505', 'Corner Harbor Suite', 'Suite', 5, 68, 4, '1 King + Sofa Bed', 540.00, 'Occupied', 'harbor_suite.jpg', 'Harbor Panorama · Living Salon · Travertine Dining · Bathrobes', 'Two-room corner suite pairing a sunlit living salon with unobstructed water horizons.'),
('701', 'Penthouse Loft', 'Penthouse', 7, 96, 4, '1 King + Daybed', 860.00, 'Cleaning', 'penthouse_loft.jpg', 'Double-Height Glass · Stone Soaking Tub · Private Bar · Transfer', 'Top-floor architectural loft with skyline views, fluted glass bath, and soaking tub.');

INSERT INTO `customers` (`full_name`, `email`, `phone`, `city`, `country`, `id_document`, `loyalty_tier`, `notes`) VALUES
('Eleanor Vance', 'eleanor.vance@example.com', '+1 (212) 555-0134', 'New York', 'United States', 'DEMO-P884210', 'Platinum', 'Prefers high floor away from elevator; hypoallergenic pillows.'),
('Kenji Takahashi', 'k.takahashi@example.com', '+81 3-5550-0192', 'Tokyo', 'Japan', 'DEMO-TK441920', 'Gold', 'Conference traveler; requests firm mattress.'),
('Sofia Morales', 'sofia.morales@example.com', '+34 91 555 0175', 'Madrid', 'Spain', 'DEMO-M772134', 'Silver', 'Morning coffee service requested at 07:00.'),
('Marcus Lindholm', 'm.lindholm@example.com', '+46 8 555 0149', 'Stockholm', 'Sweden', 'DEMO-L339028', 'Standard', 'First stay; carry-on luggage only.'),
('Priya Nair', 'priya.nair@example.com', '+1 (617) 555-0163', 'Boston', 'United States', 'DEMO-P552819', 'Gold', 'Quiet desk setup for remote video calls.'),
('Daniela Conti', 'd.conti@example.com', '+39 02 5550 0121', 'Milan', 'Italy', 'DEMO-C612945', 'Silver', 'Anniversary stay; requested late checkout if available.');

INSERT INTO `bookings` (`booking_code`, `customer_id`, `room_id`, `admin_id`, `check_in`, `check_out`, `guests`, `nightly_rate`, `subtotal`, `tax_amount`, `service_fee`, `total_amount`, `status`, `payment_status`, `special_requests`) VALUES
('GVH-1035-AK', 1, 5, 2, '2026-12-22', '2026-12-26', 2, 540.00, 2160.00, 259.20, 35.00, 2454.20, 'Checked-In', 'Paid', 'Harbor-facing table setup and extra pillows.'),
('GVH-1036-BM', 2, 3, 3, '2026-12-23', '2026-12-27', 1, 320.00, 1280.00, 153.60, 35.00, 1468.60, 'Checked-In', 'Paid', 'Airport taxi confirmed for 14:20 arrival.'),
('GVH-1037-CQ', 5, 4, 3, '2026-12-28', '2026-12-31', 1, 385.00, 1155.00, 138.60, 35.00, 1328.60, 'Confirmed', 'Deposit Paid', 'HDMI monitor adapter at desk if available.'),
('GVH-1038-DL', 3, 2, 2, '2026-12-29', '2027-01-01', 2, 245.00, 735.00, 88.20, 35.00, 858.20, 'Confirmed', 'Paid', 'Separate twin duvet setup; green tea selection.'),
('GVH-1039-EV', 6, 6, 1, '2027-01-04', '2027-01-07', 2, 860.00, 2580.00, 309.60, 35.00, 2924.60, 'Pending', 'Unpaid', 'Anniversary stay — chilled sparkling water on arrival.');
