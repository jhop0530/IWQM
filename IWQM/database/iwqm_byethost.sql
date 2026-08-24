-- IWQM BYETHOST database setup
-- IMPORTANT: First create/select your assigned ByetHost MySQL database in phpMyAdmin.
-- Then import this file INTO THAT SELECTED DATABASE.
-- This file intentionally does NOT run CREATE DATABASE or USE because shared hosting
-- normally gives you a pre-created database name.
-- Default admin login: admin / admin123

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS Device_Config;
DROP TABLE IF EXISTS Transmission_Log;
DROP TABLE IF EXISTS Sensor_Reading;
DROP TABLE IF EXISTS Sensors;
DROP TABLE IF EXISTS Monitoring_Station;
DROP TABLE IF EXISTS MonitoringPersonnel_Department;
DROP TABLE IF EXISTS AdminDepartment;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE AdminDepartment (
  admin_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(120) NOT NULL,
  username VARCHAR(60) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  email VARCHAR(120) DEFAULT NULL,
  department VARCHAR(120) DEFAULT NULL,
  role VARCHAR(30) NOT NULL DEFAULT 'admin',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE MonitoringPersonnel_Department (
  personnel_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(120) NOT NULL,
  username VARCHAR(60) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  email VARCHAR(120) DEFAULT NULL,
  department VARCHAR(120) DEFAULT NULL,
  access_area VARCHAR(120) DEFAULT 'TASMORIS',
  role VARCHAR(40) NOT NULL DEFAULT 'monitoring_personnel',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE Monitoring_Station (
  station_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  station_code VARCHAR(30) NOT NULL UNIQUE,
  station_name VARCHAR(120) NOT NULL,
  area_name VARCHAR(120) NOT NULL DEFAULT 'TASMORIS',
  zone_name VARCHAR(120) DEFAULT NULL,
  latitude DECIMAL(10,7) NOT NULL,
  longitude DECIMAL(10,7) NOT NULL,
  node_status VARCHAR(30) NOT NULL DEFAULT 'Active',
  signal_status VARCHAR(60) NOT NULL DEFAULT 'Not yet connected',
  description TEXT DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE Sensors (
  sensor_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  station_id INT UNSIGNED NOT NULL,
  sensor_type VARCHAR(60) NOT NULL,
  sensor_name VARCHAR(120) NOT NULL,
  pin_label VARCHAR(40) DEFAULT NULL,
  unit VARCHAR(20) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_sensors_station
    FOREIGN KEY (station_id) REFERENCES Monitoring_Station(station_id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE Sensor_Reading (
  reading_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  station_id INT UNSIGNED NOT NULL,
  ph_value DECIMAL(6,2) NOT NULL,
  temperature_value DECIMAL(6,2) NOT NULL,
  turbidity_value DECIMAL(8,2) NOT NULL,
  tds_value DECIMAL(8,2) NOT NULL,
  ph_status VARCHAR(20) NOT NULL,
  temperature_status VARCHAR(20) NOT NULL,
  turbidity_status VARCHAR(20) NOT NULL,
  tds_status VARCHAR(20) NOT NULL,
  overall_status VARCHAR(20) NOT NULL,
  battery_voltage DECIMAL(6,2) DEFAULT NULL,
  wifi_rssi INT DEFAULT NULL,
  api_source VARCHAR(60) DEFAULT 'ESP32',
  remarks TEXT DEFAULT NULL,
  received_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_sensor_reading_station_time (station_id, received_at),
  INDEX idx_sensor_reading_status (overall_status),
  CONSTRAINT fk_reading_station
    FOREIGN KEY (station_id) REFERENCES Monitoring_Station(station_id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE Transmission_Log (
  log_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  station_id INT UNSIGNED DEFAULT NULL,
  payload LONGTEXT DEFAULT NULL,
  status VARCHAR(30) NOT NULL,
  message TEXT DEFAULT NULL,
  ip_address VARCHAR(60) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_transmission_station_time (station_id, created_at),
  CONSTRAINT fk_transmission_station
    FOREIGN KEY (station_id) REFERENCES Monitoring_Station(station_id)
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO AdminDepartment
(full_name, username, password_hash, email, department, role, is_active)
VALUES
('System Administrator', 'admin', '$2y$12$xN8Szl8S.7KRsxGZjblm7OlQv0N1P7cRog5O9URvJ2hQUll8vpzsi', 'admin@iwqm.local', 'IWQM', 'admin', 1);

INSERT INTO Monitoring_Station
(station_code, station_name, area_name, zone_name, latitude, longitude, node_status, signal_status, description)
VALUES
('ST-001', 'Station 1', 'TDD Intake / Conveyance Canal', 'Tarlac North Main Canal', 15.4639500, 120.5241000, 'Active', 'Not yet connected', 'Default monitoring station for testing.'),
('ST-002', 'Station 2', 'Conveyance Canal Outlet / North Main Canal Connection', 'Tarlac North Main Canal', 15.4731920, 120.5534720, 'Active', 'Not yet connected', 'Default monitoring station for testing.');

INSERT INTO Sensors (station_id, sensor_type, sensor_name, pin_label, unit) VALUES
(1, 'pH', 'Analog pH Sensor Kit', 'GPIO34', 'pH'),
(1, 'Temperature', 'DS18B20 Waterproof Temperature Sensor', 'GPIO4', '°C'),
(1, 'Turbidity', 'Analog Turbidity Sensor Module', 'GPIO35', 'NTU'),
(1, 'TDS', 'TDS Sensor Module', 'GPIO32', 'ppm'),
(2, 'pH', 'Analog pH Sensor Kit', 'GPIO34', 'pH'),
(2, 'Temperature', 'DS18B20 Waterproof Temperature Sensor', 'GPIO4', '°C'),
(2, 'Turbidity', 'Analog Turbidity Sensor Module', 'GPIO35', 'NTU'),
(2, 'TDS', 'TDS Sensor Module', 'GPIO32', 'ppm');

CREATE TABLE Device_Config (
  config_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  station_id INT UNSIGNED NOT NULL UNIQUE,
  device_enabled TINYINT(1) NOT NULL DEFAULT 1,
  monitoring_interval_seconds INT UNSIGNED NOT NULL DEFAULT 7200,
  command_message VARCHAR(255) DEFAULT 'Normal operation',
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_device_config_station
    FOREIGN KEY (station_id) REFERENCES Monitoring_Station(station_id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO Device_Config
(station_id, device_enabled, monitoring_interval_seconds, command_message)
VALUES
(1, 1, 7200, 'Normal operation'),
(2, 1, 7200, 'Normal operation');

INSERT INTO Sensor_Reading
(station_id, ph_value, temperature_value, turbidity_value, tds_value, ph_status, temperature_status, turbidity_status, tds_status, overall_status, battery_voltage, wifi_rssi, api_source, remarks)
VALUES
(1, 7.20, 28.10, 12.00, 320.00, 'Good', 'Good', 'Good', 'Good', 'Good', 12.60, -55, 'Sample Data', 'Initial sample reading.'),
(2, 6.30, 30.20, 48.00, 420.00, 'Warning', 'Good', 'Warning', 'Warning', 'Warning', 12.40, -62, 'Sample Data', 'Initial sample reading.');
