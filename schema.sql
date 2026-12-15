CREATE DATABASE IF NOT EXISTS hotel_booking_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE hotel_booking_db;

CREATE TABLE IF NOT EXISTS reservations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(120) NOT NULL,
  email VARCHAR(160) NOT NULL,
  guests TINYINT UNSIGNED NOT NULL,
  check_in DATE NOT NULL,
  check_out DATE NOT NULL,
  nights SMALLINT UNSIGNED NOT NULL,
  room_type VARCHAR(60) NOT NULL,
  meal_plan VARCHAR(60) NOT NULL,
  extras VARCHAR(255) NOT NULL DEFAULT 'None',
  estimated_total DECIMAL(10, 2) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_check_in (check_in),
  INDEX idx_email (email)
) ENGINE=InnoDB;