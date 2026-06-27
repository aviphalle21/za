<?php
define('SARASWATI_INIT', true);
require_once __DIR__ . '/config.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* ----------------------------------------------------
   DATABASE CONNECTION
---------------------------------------------------- */
try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, '', DB_PORT);
    $conn->set_charset('utf8mb4');
} catch (Throwable $e) {
    error_log('[Library DB] Connection Failed : ' . $e->getMessage());

    http_response_code(503);
    die(json_encode([
        'success' => false,
        'message' => 'Database unavailable'
    ]));
}

/* ----------------------------------------------------
   CREATE DATABASE IF NOT EXISTS
---------------------------------------------------- */
try {

    $dbName = "Library";

    $check = $conn->query("SHOW DATABASES LIKE '{$dbName}'");

    if ($check->num_rows === 0) {

        $conn->query("
            CREATE DATABASE `$dbName`
            CHARACTER SET utf8mb4
            COLLATE utf8mb4_general_ci
        ");
    }

    $conn->select_db($dbName);
} catch (Throwable $e) {

    error_log('[Library DB] Database Error : ' . $e->getMessage());

    http_response_code(503);
    die(json_encode([
        'success' => false,
        'message' => 'Database setup failed'
    ]));
}

/* ----------------------------------------------------
   CREATE TABLES
---------------------------------------------------- */

$conn->multi_query("

CREATE TABLE IF NOT EXISTS admin (
    admin_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100),
    email VARCHAR(100) NOT NULL UNIQUE,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    unique_user_id VARCHAR(50) NOT NULL UNIQUE,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    phone VARCHAR(20) NOT NULL UNIQUE,
    address TEXT NULL,
    password VARCHAR(255) NOT NULL,
    registration_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    account_status ENUM('Active','Inactive','Suspended') DEFAULT 'Active',
    last_login DATETIME NULL,
    reset_otp VARCHAR(255) NULL,
    reset_otp_expires DATETIME NULL,
    registration_ip VARCHAR(45) NULL,
    registration_device VARCHAR(50) NULL,
    registration_browser VARCHAR(100) NULL,
    failed_login_attempts INT DEFAULT 0,
    locked_until DATETIME NULL,
    reset_otp_requested_at DATETIME NULL,
    otp_resend_count INT DEFAULT 0
);

CREATE TABLE IF NOT EXISTS library_tables (
    table_id INT AUTO_INCREMENT PRIMARY KEY,
    unique_table_id VARCHAR(50) NOT NULL UNIQUE,
    table_number INT NOT NULL UNIQUE,
    status ENUM('Available','Booked','Maintenance') DEFAULT 'Available',
    current_user_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (current_user_id)
    REFERENCES users(user_id)
    ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS subscription_plans (
    plan_id INT AUTO_INCREMENT PRIMARY KEY,
    plan_name VARCHAR(100) NOT NULL,
    duration_days INT NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    active TINYINT(1) DEFAULT 1
);

CREATE TABLE IF NOT EXISTS user_subscriptions (
    subscription_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    table_id INT NOT NULL,
    plan_id INT NOT NULL,
    start_date DATE NOT NULL,
    expiry_date DATE NOT NULL,
    amount_paid DECIMAL(10,2) NOT NULL,
    payment_status ENUM('Pending','Paid','Failed','Refunded') DEFAULT 'Pending',
    subscription_status ENUM('Active','Expired','Cancelled') DEFAULT 'Active',

    FOREIGN KEY (user_id)
    REFERENCES users(user_id)
    ON DELETE CASCADE,

    FOREIGN KEY (table_id)
    REFERENCES library_tables(table_id)
    ON DELETE CASCADE,

    FOREIGN KEY (plan_id)
    REFERENCES subscription_plans(plan_id)
);

CREATE TABLE IF NOT EXISTS payments (
    payment_id INT AUTO_INCREMENT PRIMARY KEY,
    payment_reference VARCHAR(100) NOT NULL UNIQUE,
    user_id INT NOT NULL,
    subscription_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_method VARCHAR(50) NOT NULL,
    payment_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    payment_status ENUM('Pending','Paid','Failed','Refunded') DEFAULT 'Pending',

    FOREIGN KEY (user_id)
    REFERENCES users(user_id)
    ON DELETE CASCADE,

    FOREIGN KEY (subscription_id)
    REFERENCES user_subscriptions(subscription_id)
    ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS bookings (
    booking_id INT AUTO_INCREMENT PRIMARY KEY,
    booking_reference VARCHAR(100) NOT NULL UNIQUE,
    user_id INT NOT NULL,
    table_id INT NOT NULL,
    booking_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    start_date DATE NOT NULL,
    expiry_date DATE NOT NULL,
    booking_status ENUM('Pending','Active','Expired','Cancelled','Maintenance') DEFAULT 'Pending',
    booking_price DECIMAL(10,2) NULL,
    plan_price DECIMAL(10,2) NULL,

    FOREIGN KEY (user_id)
    REFERENCES users(user_id)
    ON DELETE CASCADE,

    FOREIGN KEY (table_id)
    REFERENCES library_tables(table_id)
    ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS attendance (
    attendance_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    attendance_date DATE NOT NULL,
    check_in_time TIME NOT NULL,
    status ENUM('Present','Absent','Late') DEFAULT 'Present',
    ip_address VARCHAR(45) NULL,

    UNIQUE KEY user_date_unique(user_id, attendance_date),

    FOREIGN KEY (user_id)
    REFERENCES users(user_id)
    ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS audit_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    admin_id INT NULL,
    action VARCHAR(255) NOT NULL,
    result VARCHAR(50) NOT NULL,
    ip_address VARCHAR(45),
    browser VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS system_notifications (
    notification_id INT AUTO_INCREMENT PRIMARY KEY,
    type VARCHAR(50) NOT NULL,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    is_read TINYINT(1) DEFAULT 0,
    related_id INT NULL
);

CREATE TABLE IF NOT EXISTS user_login_logs (
    log_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    login_time DATETIME DEFAULT CURRENT_TIMESTAMP,
    ip_address VARCHAR(45),
    logout_time DATETIME NULL,
    browser VARCHAR(100),
    os VARCHAR(100),
    device_type VARCHAR(50),
    country VARCHAR(100),
    status ENUM('Success','Failed','Locked') DEFAULT 'Success',


    FOREIGN KEY (user_id)
    REFERENCES users(user_id)
    ON DELETE CASCADE
);
insert into users (unique_user_id, full_name, email, phone, password) values ('U1', 'Test User', 'phalleavinash3@gmail.com', '+91 1234567890', 
'" . password_hash('test123', PASSWORD_DEFAULT) . "');
ALTER TABLE payments 
  ADD COLUMN IF NOT EXISTS created_at DATETIME NOT NULL DEFAULT NOW() 
  AFTER payment_reference;

UPDATE payments SET created_at = payment_date WHERE created_at IS NULL;

");

while ($conn->more_results() && $conn->next_result()) {
}

/* ----------------------------------------------------
   DEFAULT ADMIN
---------------------------------------------------- */

$adminHash = password_hash('admin123', PASSWORD_DEFAULT);

$stmt = $conn->prepare("
INSERT IGNORE INTO admin
(name,email,username,password)
VALUES (?,?,?,?)
");

$name = 'Super Admin';
$email = 'admin@gmail.com';
$username = 'admin';
$adminHash = password_hash('admin123', PASSWORD_DEFAULT);

$stmt->bind_param(
    "ssss",
    $name,
    $email,
    $username,
    $adminHash
);

$stmt->execute();

/* ----------------------------------------------------
   SEED TABLES (1-39)
---------------------------------------------------- */

$count = $conn->query("
SELECT COUNT(*) AS total
FROM library_tables
")->fetch_assoc()['total'];

if ($count == 0) {

    $stmt = $conn->prepare("
    INSERT INTO library_tables
    (unique_table_id, table_number, status)
    VALUES (?, ?, 'Available')
    ");

    for ($i = 1; $i <= 39; $i++) {

        $tableId = 'T' . $i;

        $stmt->bind_param(
            "si",
            $tableId,
            $i
        );

        $stmt->execute();
    }
}

/* ----------------------------------------------------
   DEFAULT PLANS
---------------------------------------------------- */

$plans = $conn->query("
SELECT COUNT(*) c
FROM subscription_plans
")->fetch_assoc()['c'];

if ($plans == 0) {

    $conn->query("
    INSERT INTO subscription_plans
    (plan_name,duration_days,price,active)
    VALUES
    ('1 Month',30,800,1),
    ('3 Months',90,2200,1)
    ");
}
