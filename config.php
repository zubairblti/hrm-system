<?php

declare(strict_types=1);

if (!is_file(__DIR__ . '/config.local.php')) {
    http_response_code(500);
    exit('Missing config.local.php. Copy config.local.example.php to config.local.php and update the credentials.');
}

require_once __DIR__ . '/config.local.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set(APP_TIMEZONE);

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    } catch (PDOException $exception) {
        if (defined('HRM_HEALTH_CHECK') && HRM_HEALTH_CHECK) {
            throw $exception;
        }

        http_response_code(500);
        exit('Database connection failed. Please update config.local.php with the correct database name, user, password, and host.');
    }

    return $pdo;
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function verify_employee_password(array $employee, string $password): bool
{
    $storedHash = (string) ($employee['password_hash'] ?? '');

    if (password_verify($password, $storedHash)) {
        return true;
    }

    // Migrate old MD5 credentials after one successful login.
    if (preg_match('/^[a-f0-9]{32}$/i', $storedHash) && hash_equals(strtolower($storedHash), md5($password))) {
        $stmt = db()->prepare('UPDATE employees SET password_hash = ? WHERE id = ?');
        $stmt->execute([password_hash($password, PASSWORD_DEFAULT), (int) $employee['id']]);
        return true;
    }

    return false;
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function app_url(?string $path = null): string
{
    $baseUrl = rtrim(APP_URL, '/');

    if ($path === null || $path === '') {
        return $baseUrl;
    }

    if (preg_match('/^https?:\/\//i', $path)) {
        return $path;
    }

    return $baseUrl . '/' . ltrim($path, '/');
}

function app_mail_headers(?string $contentType = 'text/plain; charset=UTF-8'): string
{
    $headers = "MIME-Version: 1.0\r\n";

    if ($contentType !== null) {
        $headers .= 'Content-type: ' . $contentType . "\r\n";
    }

    $headers .= 'From: ' . APP_NAME . ' <' . NOTIFICATION_EMAIL_FROM . ">\r\n";
    $headers .= 'Reply-To: ' . NOTIFICATION_EMAIL_FROM . "\r\n";
    $headers .= "X-Mailer: PHP/" . phpversion();

    return $headers;
}

function smtp_read($socket): string
{
    $response = '';
    while (($line = fgets($socket, 515)) !== false) {
        $response .= $line;
        if (isset($line[3]) && $line[3] === ' ') {
            break;
        }
    }
    return $response;
}

function smtp_expect($socket, string $expected): bool
{
    return str_starts_with(smtp_read($socket), $expected);
}

function smtp_command($socket, string $command, string $expected = '250'): bool
{
    fwrite($socket, $command . "\r\n");
    return smtp_expect($socket, $expected);
}

function hrm_send_mail(string $to, string $subject, string $body, string $headers): bool
{
    $socket = @stream_socket_client('tcp://' . SMTP_HOST . ':' . SMTP_PORT, $errorCode, $errorMessage, 15, STREAM_CLIENT_CONNECT);
    if (!$socket || !smtp_expect($socket, '220')) {
        if (is_resource($socket)) fclose($socket);
        return false;
    }

    stream_set_timeout($socket, 15);
    $hostname = $_SERVER['SERVER_NAME'] ?? 'localhost';
    if (!smtp_command($socket, 'EHLO ' . $hostname, '250')) return false;
    fwrite($socket, "STARTTLS\r\n");
    if (!smtp_expect($socket, '220') || !stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) return false;
    if (!smtp_command($socket, 'EHLO ' . $hostname, '250')) return false;
    if (!smtp_command($socket, 'AUTH LOGIN', '334')) return false;
    if (!smtp_command($socket, base64_encode(SMTP_USERNAME), '334')) return false;
    if (!smtp_command($socket, base64_encode(SMTP_PASSWORD), '235')) return false;
    if (!smtp_command($socket, 'MAIL FROM:<' . SMTP_USERNAME . '>', '250')) return false;
    if (!smtp_command($socket, 'RCPT TO:<' . $to . '>', '250')) return false;
    if (!smtp_command($socket, 'DATA', '354')) return false;

    $message = $headers . "\r\n";
    $message .= 'To: <' . $to . ">\r\n";
    $message .= 'Subject: ' . preg_replace('/[\r\n]/', '', $subject) . "\r\n\r\n";
    $message .= preg_replace('/^\./m', '..', $body);
    fwrite($socket, $message . "\r\n.\r\n");
    $sent = smtp_expect($socket, '250');
    fwrite($socket, "QUIT\r\n");
    fclose($socket);
    return $sent;
}

function send_notification_email(int $employeeId, string $title, string $message, ?string $link = null): void
{
    $stmt = db()->prepare("SELECT full_name, email FROM employees WHERE id = ? AND email <> ''");
    $stmt->execute([$employeeId]);
    $employee = $stmt->fetch();

    if (!$employee || empty($employee['email']) || !filter_var($employee['email'], FILTER_VALIDATE_EMAIL)) {
        return;
    }

    $safeName = e($employee['full_name']);
    $safeTitle = e($title);
    $safeMessage = nl2br(e($message));
    $action = $link
        ? '<a href="' . e(app_url($link)) . '" style="display:inline-block;background:#3157d5;color:#fff;text-decoration:none;padding:12px 20px;border-radius:7px;font-weight:700">Open HRM</a>'
        : '';
    $html = '<!doctype html><html><body style="margin:0;background:#f3f6fb;font-family:Arial,Helvetica,sans-serif;color:#172b46">'
        . '<div style="padding:28px 14px"><div style="max-width:620px;margin:auto;background:#fff;border:1px solid #dbe3ee;border-radius:12px;overflow:hidden">'
        . '<div style="background:linear-gradient(135deg,#102033,#3157d5);padding:24px 28px;color:#fff"><div style="font-size:22px;font-weight:700">HRM</div><div style="font-size:12px;letter-spacing:1.5px;text-transform:uppercase;color:#cbd9ea;margin-top:5px">Workspace notification</div></div>'
        . '<div style="padding:30px 28px"><div style="font-size:13px;color:#63758b;margin-bottom:8px">Hello ' . $safeName . ',</div><h1 style="font-size:22px;line-height:1.3;margin:0 0 20px;color:#172b46">' . $safeTitle . '</h1><div style="font-size:15px;line-height:1.7;color:#334e6f">' . $safeMessage . '</div>'
        . ($action ? '<div style="margin-top:26px">' . $action . '</div>' : '')
        . '</div><div style="border-top:1px solid #edf1f5;padding:18px 28px;color:#63758b;font-size:12px">This is an automated message from HRM. Please sign in to your HRM workspace for details.</div></div></div></body></html>';

    hrm_send_mail($employee['email'], APP_NAME . ' - ' . $title, $html, app_mail_headers('text/html; charset=UTF-8'));
}

function local_now(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone(APP_TIMEZONE));
}

function local_date(string $format): string
{
    return local_now()->format($format);
}

function current_employee(): ?array
{
    return $_SESSION['employee'] ?? null;
}

function employee_has_system_access(array $employee): bool
{
    if (($employee['status'] ?? '') !== 'Active') {
        return false;
    }

    if (!empty($employee['leaving_date']) && $employee['leaving_date'] < date('Y-m-d')) {
        return false;
    }

    return true;
}

function refresh_current_employee(): bool
{
    $currentEmployee = current_employee();

    if ($currentEmployee === null) {
        return false;
    }

    $stmt = db()->prepare("
        SELECT id, employee_code, full_name, email, department, designation, role, status, leaving_date
        FROM employees
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$currentEmployee['id']]);
    $employee = $stmt->fetch();

    if (!$employee || !employee_has_system_access($employee)) {
        unset($_SESSION['employee']);
        return false;
    }

    $_SESSION['employee'] = $employee;
    return true;
}

function require_login(): void
{
    $hadEmployeeSession = current_employee() !== null;

    if (refresh_current_employee()) {
        return;
    }

    redirect('login.php' . ($hadEmployeeSession ? '?inactive=1' : ''));
}

function employee_role(?array $employee = null): string
{
    if ($employee === null) {
        $employee = current_employee();
    }

    return $employee['role'] ?? (($employee['designation'] ?? '') === 'HR Manager' ? 'HR Manager' : 'Employee');
}

function is_admin(): bool
{
    return employee_role() === 'Admin';
}

function is_hr_manager(): bool
{
    return in_array(employee_role(), ['Admin', 'HR Manager'], true);
}

function can_access_employee_record(array $employee): bool
{
    if (is_admin()) {
        return true;
    }

    return employee_role($employee) !== 'Admin';
}

function employee_visibility_sql(string $alias = 'employees'): string
{
    if (is_admin()) {
        return '1 = 1';
    }

    return $alias . ".role <> 'Admin'";
}

function require_admin(): void
{
    require_login();

    if (is_admin()) {
        return;
    }

    redirect('index.php');
}

function require_hr_manager(): void
{
    require_login();

    if (is_hr_manager()) {
        return;
    }

    redirect('index.php');
}

function money($amount): string
{
    return 'PKR ' . number_format((float) $amount, 2);
}

function ensure_employee_profile_schema(): void
{
    static $ready = false;

    if ($ready) {
        return;
    }

    $roleColumnStmt = db()->query("SHOW COLUMNS FROM employees LIKE 'role'");
    if (!$roleColumnStmt->fetch()) {
        db()->exec("ALTER TABLE employees ADD role ENUM('Employee','HR Manager','Admin') NOT NULL DEFAULT 'Employee' AFTER designation");
        db()->exec("UPDATE employees SET role = 'Admin' WHERE designation = 'HR Manager'");
    }

    $leavingDateColumnStmt = db()->query("SHOW COLUMNS FROM employees LIKE 'leaving_date'");
    if (!$leavingDateColumnStmt->fetch()) {
        db()->exec("ALTER TABLE employees ADD leaving_date DATE DEFAULT NULL AFTER hire_date");
    }

    foreach ([
        'provident_fund' => "ALTER TABLE employees ADD provident_fund DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER salary",
        'eobi_amount' => "ALTER TABLE employees ADD eobi_amount DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER provident_fund",
        'insurance' => "ALTER TABLE employees ADD insurance DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER eobi_amount",
    ] as $column => $alterSql) {
        $columnStmt = db()->query("SHOW COLUMNS FROM employees LIKE " . db()->quote($column));
        if (!$columnStmt->fetch()) {
            db()->exec($alterSql);
        }
    }

    db()->exec("
        CREATE TABLE IF NOT EXISTS employee_appreciations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            hr_manager_id INT NOT NULL,
            appreciation_date DATE NOT NULL,
            title VARCHAR(160) NOT NULL,
            description TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_appreciation_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            CONSTRAINT fk_appreciation_manager FOREIGN KEY (hr_manager_id) REFERENCES employees(id) ON DELETE CASCADE
        )
    ");

    db()->exec("
        CREATE TABLE IF NOT EXISTS employee_bonuses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            hr_manager_id INT NOT NULL,
            bonus_date DATE NOT NULL,
            title VARCHAR(160) NOT NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            description TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_bonus_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            CONSTRAINT fk_bonus_manager FOREIGN KEY (hr_manager_id) REFERENCES employees(id) ON DELETE CASCADE
        )
    ");

    $ready = true;
}

function ensure_expense_schema(): void
{
    static $ready = false;

    if ($ready) {
        return;
    }

    $typeColumnStmt = db()->query("SHOW COLUMNS FROM expenses LIKE 'expense_type'");
    if (!$typeColumnStmt->fetch()) {
        db()->exec("ALTER TABLE expenses ADD expense_type ENUM('Monthly','Fixed') NOT NULL DEFAULT 'Monthly' AFTER expense_date");
    }

    $ready = true;
}

function ensure_salary_schema(): void
{
    static $ready = false;

    if ($ready) {
        return;
    }

    $eobiColumnStmt = db()->query("SHOW COLUMNS FROM salary_slips LIKE 'eobi_amount'");
    if (!$eobiColumnStmt->fetch()) {
        db()->exec("ALTER TABLE salary_slips ADD eobi_amount DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER provident_fund");
    }

    $extraDuesColumnStmt = db()->query("SHOW COLUMNS FROM salary_slips LIKE 'extra_dues'");
    if (!$extraDuesColumnStmt->fetch()) {
        db()->exec("ALTER TABLE salary_slips ADD extra_dues DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER fuel_allowance");
    }

    $leaveDeductionColumnStmt = db()->query("SHOW COLUMNS FROM salary_slips LIKE 'leave_deduction'");
    if (!$leaveDeductionColumnStmt->fetch()) {
        db()->exec("ALTER TABLE salary_slips ADD leave_deduction DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER loan_deduction");
    }

    $absenceLeaveDeductionColumnStmt = db()->query("SHOW COLUMNS FROM salary_slips LIKE 'absence_leave_deduction'");
    if (!$absenceLeaveDeductionColumnStmt->fetch()) {
        db()->exec("ALTER TABLE salary_slips ADD absence_leave_deduction DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER loan_deduction");
    }

    $shortAttendanceDeductionColumnStmt = db()->query("SHOW COLUMNS FROM salary_slips LIKE 'short_attendance_deduction'");
    if (!$shortAttendanceDeductionColumnStmt->fetch()) {
        db()->exec("ALTER TABLE salary_slips ADD short_attendance_deduction DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER absence_leave_deduction");
    }

    $emailedAtColumnStmt = db()->query("SHOW COLUMNS FROM salary_slips LIKE 'emailed_at'");
    if (!$emailedAtColumnStmt->fetch()) {
        db()->exec("ALTER TABLE salary_slips ADD emailed_at DATETIME DEFAULT NULL AFTER generated_by");
    }

    $paidAtColumnStmt = db()->query("SHOW COLUMNS FROM salary_slips LIKE 'paid_at'");
    if (!$paidAtColumnStmt->fetch()) {
        db()->exec("ALTER TABLE salary_slips ADD paid_at DATETIME DEFAULT NULL AFTER emailed_at");
    }

    $paidByColumnStmt = db()->query("SHOW COLUMNS FROM salary_slips LIKE 'paid_by'");
    if (!$paidByColumnStmt->fetch()) {
        db()->exec("ALTER TABLE salary_slips ADD paid_by INT DEFAULT NULL AFTER paid_at");
    }

    db()->exec("
        CREATE TABLE IF NOT EXISTS employee_monthly_contributions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            contribution_month DATE NOT NULL,
            provident_fund DECIMAL(12,2) NOT NULL DEFAULT 0,
            eobi_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
            insurance DECIMAL(12,2) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_contribution_employee_month (employee_id, contribution_month),
            CONSTRAINT fk_contribution_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
        )
    ");

    $insuranceColumnStmt = db()->query("SHOW COLUMNS FROM employee_monthly_contributions LIKE 'insurance'");
    if (!$insuranceColumnStmt->fetch()) {
        db()->exec("ALTER TABLE employee_monthly_contributions ADD insurance DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER eobi_amount");
    }

    $ready = true;
}

function ensure_attendance_schema(): void
{
    static $ready = false;

    if ($ready) {
        return;
    }

    db()->exec("
        CREATE TABLE IF NOT EXISTS employee_attendance (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            attendance_date DATE NOT NULL,
            start_time TIME DEFAULT NULL,
            end_time TIME DEFAULT NULL,
            break_start_time TIME DEFAULT NULL,
            break_end_time TIME DEFAULT NULL,
            worked_hours DECIMAL(5,2) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_attendance_employee_date (employee_id, attendance_date),
            CONSTRAINT fk_attendance_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
        )
    ");

    db()->exec("ALTER TABLE employee_attendance MODIFY start_time TIME DEFAULT NULL");
    db()->exec("ALTER TABLE employee_attendance MODIFY end_time TIME DEFAULT NULL");

    foreach ([
        'stamp_ip' => "ALTER TABLE employee_attendance ADD stamp_ip VARCHAR(45) DEFAULT NULL AFTER worked_hours",
        'stamp_latitude' => "ALTER TABLE employee_attendance ADD stamp_latitude DECIMAL(10,7) DEFAULT NULL AFTER stamp_ip",
        'stamp_longitude' => "ALTER TABLE employee_attendance ADD stamp_longitude DECIMAL(10,7) DEFAULT NULL AFTER stamp_latitude",
        'stamp_address' => "ALTER TABLE employee_attendance ADD stamp_address VARCHAR(255) DEFAULT NULL AFTER stamp_longitude",
    ] as $column => $sql) {
        $columnStmt = db()->query("SHOW COLUMNS FROM employee_attendance LIKE " . db()->quote($column));
        if (!$columnStmt->fetch()) {
            db()->exec($sql);
        }
    }

    $ready = true;
}

function ensure_saturday_workday_schema(): void
{
    static $ready = false;

    if ($ready) {
        return;
    }

    db()->exec("
        CREATE TABLE IF NOT EXISTS employee_saturday_workdays (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            work_date DATE NOT NULL,
            notes VARCHAR(255) DEFAULT NULL,
            assigned_by INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_saturday_workday_employee_date (employee_id, work_date),
            CONSTRAINT fk_saturday_workday_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            CONSTRAINT fk_saturday_workday_assigned_by FOREIGN KEY (assigned_by) REFERENCES employees(id) ON DELETE SET NULL
        )
    ");

    $ready = true;
}

function ensure_office_access_schema(): void
{
    static $ready = false;

    if ($ready) {
        return;
    }

    db()->exec("
        CREATE TABLE IF NOT EXISTS office_access_settings (
            id TINYINT PRIMARY KEY DEFAULT 1,
            allowed_ips TEXT DEFAULT NULL,
            office_latitude DECIMAL(10,7) DEFAULT NULL,
            office_longitude DECIMAL(10,7) DEFAULT NULL,
            radius_meters INT NOT NULL DEFAULT 200,
            require_ip TINYINT(1) NOT NULL DEFAULT 0,
            require_location TINYINT(1) NOT NULL DEFAULT 0,
            saturday_is_working TINYINT(1) NOT NULL DEFAULT 0,
            updated_by INT DEFAULT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT fk_office_access_updated_by FOREIGN KEY (updated_by) REFERENCES employees(id) ON DELETE SET NULL
        )
    ");

    db()->exec("INSERT IGNORE INTO office_access_settings (id) VALUES (1)");

    $saturdayColumnStmt = db()->query("SHOW COLUMNS FROM office_access_settings LIKE 'saturday_is_working'");
    if (!$saturdayColumnStmt->fetch()) {
        db()->exec("ALTER TABLE office_access_settings ADD saturday_is_working TINYINT(1) NOT NULL DEFAULT 0 AFTER require_location");
    }

    $ready = true;
}

function office_access_settings(): array
{
    ensure_office_access_schema();

    $settings = db()->query("SELECT * FROM office_access_settings WHERE id = 1")->fetch();

    return $settings ?: [
        'allowed_ips' => null,
        'office_latitude' => null,
        'office_longitude' => null,
        'radius_meters' => 200,
        'require_ip' => 0,
        'require_location' => 0,
        'saturday_is_working' => 0,
    ];
}

function employee_has_saturday_workday(int $employeeId, string $date): bool
{
    ensure_saturday_workday_schema();

    $stmt = db()->prepare("SELECT id FROM employee_saturday_workdays WHERE employee_id = ? AND work_date = ? LIMIT 1");
    $stmt->execute([$employeeId, $date]);

    return (bool) $stmt->fetch();
}

function saturday_workday_employee_ids(string $startDate, string $endDate): array
{
    ensure_saturday_workday_schema();

    $stmt = db()->prepare("
        SELECT work_date, employee_id
        FROM employee_saturday_workdays
        WHERE work_date BETWEEN ? AND ?
    ");
    $stmt->execute([$startDate, $endDate]);

    $employeeIdsByDate = [];
    foreach ($stmt->fetchAll() as $row) {
        $employeeIdsByDate[$row['work_date']][] = (int) $row['employee_id'];
    }

    return $employeeIdsByDate;
}

function is_attendance_working_day(string $date, array $holidayDates = [], ?int $employeeId = null): bool
{
    if (isset($holidayDates[$date])) {
        return false;
    }

    $weekday = (int) date('N', strtotime($date));
    if ($weekday === 7) {
        return false;
    }

    if ($weekday === 6) {
        if ($employeeId !== null) {
            return employee_has_saturday_workday($employeeId, $date);
        }

        $settings = office_access_settings();
        return !empty($settings['saturday_is_working']);
    }

    return true;
}

function employee_month_required_hours(int $employeeId, string $monthStart, ?string $throughDate = null): array
{
    $monthStart = date('Y-m-01', strtotime($monthStart));
    $monthEnd = date('Y-m-t', strtotime($monthStart));
    $throughDate = $throughDate ? date('Y-m-d', strtotime($throughDate)) : $monthEnd;
    $throughDate = min($monthEnd, $throughDate);

    $employeeStmt = db()->prepare('SELECT hire_date, leaving_date FROM employees WHERE id = ?');
    $employeeStmt->execute([$employeeId]);
    $employee = $employeeStmt->fetch() ?: [];
    $joiningDate = $employee['hire_date'] ?? $monthStart;
    $leavingDate = $employee['leaving_date'] ?: null;

    $holidayDates = holiday_date_set($monthStart, $monthEnd);
    $queryStart = date('Y-m-d', strtotime($monthStart . ' -14 days'));
    $queryEnd = date('Y-m-d', strtotime($monthEnd . ' +14 days'));
    $leaveStmt = db()->prepare("SELECT start_date, end_date FROM leave_requests
        WHERE employee_id = ? AND status = 'Approved'
        AND start_date <= ? AND end_date >= ?");
    $leaveStmt->execute([$employeeId, $queryEnd, $queryStart]);
    $approvedLeaves = $leaveStmt->fetchAll();
    $leaveDates = [];
    foreach ($approvedLeaves as $leave) {
        foreach (date_range_list($leave['start_date'], $leave['end_date']) as $date) {
            if ($date >= $monthStart && $date <= $monthEnd) {
                $leaveDates[$date] = true;
            }
        }
    }
    foreach (sandwich_leave_date_set($approvedLeaves) as $date => $_) {
        if ($date >= $monthStart && $date <= $monthEnd) {
            $leaveDates[$date] = true;
        }
    }

    $workingDays = 0;
    foreach (date_range_list($monthStart, $throughDate) as $date) {
        if ($date < $joiningDate || ($leavingDate && $date > $leavingDate)) {
            continue;
        }
        if (!isset($leaveDates[$date]) && is_attendance_working_day($date, $holidayDates, $employeeId)) {
            $workingDays++;
        }
    }

    return [
        'working_days' => $workingDays,
        'required_hours' => $workingDays * 9,
        'approved_leave_days' => count($leaveDates),
    ];
}

function client_ip_address(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '';
}

function ip_matches_rule(string $ip, string $rule): bool
{
    $rule = trim($rule);

    if ($rule === '') {
        return false;
    }

    if ($ip === $rule) {
        return true;
    }

    if (strpos($rule, '/') === false) {
        return false;
    }

    [$subnet, $bits] = explode('/', $rule, 2);
    $ipLong = ip2long($ip);
    $subnetLong = ip2long($subnet);

    if ($ipLong === false || $subnetLong === false || !ctype_digit($bits)) {
        return false;
    }

    $bits = (int) $bits;
    if ($bits < 0 || $bits > 32) {
        return false;
    }

    $mask = -1 << (32 - $bits);

    return ($ipLong & $mask) === ($subnetLong & $mask);
}

function client_ip_allowed(string $ip, ?string $allowedIps): bool
{
    $rules = preg_split('/[\r\n,]+/', (string) $allowedIps);

    foreach ($rules as $rule) {
        if (ip_matches_rule($ip, $rule)) {
            return true;
        }
    }

    return false;
}

function distance_meters(float $lat1, float $lon1, float $lat2, float $lon2): float
{
    $earthRadius = 6371000;
    $latDelta = deg2rad($lat2 - $lat1);
    $lonDelta = deg2rad($lon2 - $lon1);
    $a = sin($latDelta / 2) ** 2
        + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($lonDelta / 2) ** 2;

    return $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

function ensure_holiday_schema(): void
{
    static $ready = false;

    if ($ready) {
        return;
    }

    db()->exec("
        CREATE TABLE IF NOT EXISTS national_holidays (
            id INT AUTO_INCREMENT PRIMARY KEY,
            holiday_date DATE NOT NULL UNIQUE,
            title VARCHAR(160) NOT NULL,
            description TEXT DEFAULT NULL,
            created_by INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_holiday_creator FOREIGN KEY (created_by) REFERENCES employees(id) ON DELETE SET NULL
        )
    ");

    $ready = true;
}

function ensure_employee_request_schema(): void
{
    static $ready = false;

    if ($ready) {
        return;
    }

    db()->exec("
        CREATE TABLE IF NOT EXISTS employee_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            request_type ENUM('General','Document','Salary','Attendance','Leave','Asset','Other') NOT NULL DEFAULT 'General',
            subject VARCHAR(180) NOT NULL,
            description TEXT NOT NULL,
            status ENUM('Pending','In Progress','Approved','Rejected','Closed') NOT NULL DEFAULT 'Pending',
            hr_response TEXT DEFAULT NULL,
            reviewed_by INT DEFAULT NULL,
            reviewed_at DATETIME DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT fk_employee_request_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            CONSTRAINT fk_employee_request_reviewer FOREIGN KEY (reviewed_by) REFERENCES employees(id) ON DELETE SET NULL
        )
    ");

    $ready = true;
}

function ensure_notification_schema(): void
{
    static $ready = false;

    if ($ready) {
        return;
    }

    db()->exec("
        CREATE TABLE IF NOT EXISTS employee_notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            title VARCHAR(180) NOT NULL,
            message TEXT NOT NULL,
            link VARCHAR(255) DEFAULT NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            read_at DATETIME DEFAULT NULL,
            CONSTRAINT fk_notification_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
        )
    ");

    $ready = true;
}

function notify_employee(int $employeeId, string $title, string $message, ?string $link = null): void
{
    ensure_notification_schema();

    $stmt = db()->prepare("
        INSERT INTO employee_notifications (employee_id, title, message, link)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->execute([$employeeId, $title, $message, $link]);
    send_notification_email($employeeId, $title, $message, $link);
}

function notify_hr_and_admin(string $title, string $message, ?string $link = null, array $excludeEmployeeIds = []): void
{
    ensure_notification_schema();

    $employees = db()->query("
        SELECT id
        FROM employees
        WHERE status = 'Active' AND role IN ('HR Manager', 'Admin')
    ")->fetchAll();

    foreach ($employees as $employee) {
        $employeeId = (int) $employee['id'];

        if (in_array($employeeId, $excludeEmployeeIds, true)) {
            continue;
        }

        notify_employee($employeeId, $title, $message, $link);
    }
}

function notify_admins(string $title, string $message, ?string $link = null, array $excludeEmployeeIds = []): void
{
    ensure_notification_schema();

    $employees = db()->query("
        SELECT id
        FROM employees
        WHERE status = 'Active' AND role = 'Admin'
    ")->fetchAll();

    foreach ($employees as $employee) {
        $employeeId = (int) $employee['id'];

        if (in_array($employeeId, $excludeEmployeeIds, true)) {
            continue;
        }

        notify_employee($employeeId, $title, $message, $link);
    }
}

function unread_notification_count(int $employeeId): int
{
    ensure_notification_schema();

    $stmt = db()->prepare("SELECT COUNT(*) total FROM employee_notifications WHERE employee_id = ? AND is_read = 0");
    $stmt->execute([$employeeId]);

    return (int) ($stmt->fetch()['total'] ?? 0);
}

function ensure_policy_schema(): void
{
    static $ready = false;

    if ($ready) {
        return;
    }

    db()->exec("
        CREATE TABLE IF NOT EXISTS employee_policy_acknowledgements (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL UNIQUE,
            agreed_at DATETIME NOT NULL,
            policy_version VARCHAR(30) NOT NULL DEFAULT '2026-05',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_policy_ack_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
        )
    ");

    db()->exec("
        CREATE TABLE IF NOT EXISTS policy_documents (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(160) NOT NULL,
            file_path VARCHAR(255) NOT NULL,
            original_name VARCHAR(255) NOT NULL,
            uploaded_by INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_policy_document_uploader FOREIGN KEY (uploaded_by) REFERENCES employees(id) ON DELETE SET NULL
        )
    ");

    db()->exec("
        CREATE TABLE IF NOT EXISTS policy_document_assignments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            document_id INT NOT NULL,
            employee_id INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_policy_document_employee (document_id, employee_id),
            CONSTRAINT fk_policy_assignment_document FOREIGN KEY (document_id) REFERENCES policy_documents(id) ON DELETE CASCADE,
            CONSTRAINT fk_policy_assignment_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
        )
    ");

    $ready = true;
}

function calculate_monthly_salary_tax(float $monthlySalary): float
{
    return round(calculate_annual_salary_tax($monthlySalary * 12) / 12, 2);
}

function calculate_annual_salary_tax(float $annualSalary): float
{
    if ($annualSalary <= 600000) {
        $annualTax = 0;
    } elseif ($annualSalary <= 1200000) {
        $annualTax = ($annualSalary - 600000) * 0.025;
    } elseif ($annualSalary <= 2400000) {
        $annualTax = 15000 + (($annualSalary - 1200000) * 0.125);
    } elseif ($annualSalary <= 3600000) {
        $annualTax = 165000 + (($annualSalary - 2400000) * 0.20);
    } elseif ($annualSalary <= 6000000) {
        $annualTax = 405000 + (($annualSalary - 3600000) * 0.25);
    } elseif ($annualSalary <= 12000000) {
        $annualTax = 1005000 + (($annualSalary - 6000000) * 0.325);
    } else {
        $annualTax = 2955000 + (($annualSalary - 12000000) * 0.35);
    }

    return round($annualTax, 2);
}

function generate_employee_password(int $length = 10): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789@#$';
    $password = '';
    $max = strlen($alphabet) - 1;

    for ($i = 0; $i < $length; $i++) {
        $password .= $alphabet[random_int(0, $max)];
    }

    return $password;
}

function next_employee_code(): string
{
    $codes = db()->query("SELECT employee_code FROM employees WHERE employee_code LIKE 'EMP%'")->fetchAll(PDO::FETCH_COLUMN);
    $highest = 0;
    foreach ($codes as $code) {
        if (preg_match('/(\d+)$/', (string) $code, $match)) {
            $highest = max($highest, (int) $match[1]);
        }
    }
    return 'EMP-' . str_pad((string) ($highest + 1), 3, '0', STR_PAD_LEFT);
}

function date_range_list(string $startDate, string $endDate): array
{
    $dates = [];
    $start = strtotime($startDate);
    $end = strtotime($endDate);

    if ($start === false || $end === false || $end < $start) {
        return $dates;
    }

    for ($time = $start; $time <= $end; $time = strtotime('+1 day', $time)) {
        $dates[] = date('Y-m-d', $time);
    }

    return $dates;
}

function holiday_date_set(string $startDate, string $endDate): array
{
    ensure_holiday_schema();

    $stmt = db()->prepare("SELECT holiday_date FROM national_holidays WHERE holiday_date BETWEEN ? AND ?");
    $stmt->execute([$startDate, $endDate]);

    $holidayDates = [];
    foreach ($stmt->fetchAll() as $row) {
        $holidayDates[$row['holiday_date']] = true;
    }

    return $holidayDates;
}

function is_non_working_leave_date(string $date, array $holidayDates): bool
{
    $weekday = (int) date('N', strtotime($date));

    return $weekday >= 6 || isset($holidayDates[$date]);
}

function sandwich_leave_date_set(array $leaves): array
{
    if (!$leaves) {
        return [];
    }

    $leaveDates = [];
    $minDate = null;
    $maxDate = null;

    foreach ($leaves as $leave) {
        foreach (date_range_list($leave['start_date'], $leave['end_date']) as $date) {
            $leaveDates[$date] = true;
            $minDate = $minDate === null || $date < $minDate ? $date : $minDate;
            $maxDate = $maxDate === null || $date > $maxDate ? $date : $maxDate;
        }
    }

    if ($minDate === null || $maxDate === null) {
        return [];
    }

    $scanStart = date('Y-m-d', strtotime($minDate . ' -14 days'));
    $scanEnd = date('Y-m-d', strtotime($maxDate . ' +14 days'));
    $holidayDates = holiday_date_set($scanStart, $scanEnd);
    $sandwichDates = [];

    foreach (date_range_list($scanStart, $scanEnd) as $date) {
        if (isset($leaveDates[$date]) || !is_non_working_leave_date($date, $holidayDates)) {
            continue;
        }

        $previousDate = date('Y-m-d', strtotime($date . ' -1 day'));
        while (is_non_working_leave_date($previousDate, $holidayDates) && !isset($leaveDates[$previousDate])) {
            $previousDate = date('Y-m-d', strtotime($previousDate . ' -1 day'));
        }

        $nextDate = date('Y-m-d', strtotime($date . ' +1 day'));
        while (is_non_working_leave_date($nextDate, $holidayDates) && !isset($leaveDates[$nextDate])) {
            $nextDate = date('Y-m-d', strtotime($nextDate . ' +1 day'));
        }

        if (isset($leaveDates[$previousDate]) && isset($leaveDates[$nextDate])) {
            $sandwichDates[$date] = true;
        }
    }

    return $sandwichDates;
}

function chargeable_leave_day_count(array $leaves): int
{
    $chargeableDates = [];

    foreach ($leaves as $leave) {
        foreach (date_range_list($leave['start_date'], $leave['end_date']) as $date) {
            $chargeableDates[$date] = true;
        }
    }

    foreach (sandwich_leave_date_set($leaves) as $date => $_) {
        $chargeableDates[$date] = true;
    }

    return count($chargeableDates);
}
