CREATE DATABASE IF NOT EXISTS hrm_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hrm_system;

CREATE TABLE IF NOT EXISTS employees (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_code VARCHAR(30) NOT NULL UNIQUE,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(160) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    phone VARCHAR(40) DEFAULT NULL,
    department VARCHAR(80) NOT NULL,
    designation VARCHAR(100) NOT NULL,
    role ENUM('Employee','HR Manager','Admin') NOT NULL DEFAULT 'Employee',
    salary DECIMAL(12,2) NOT NULL DEFAULT 0,
    provident_fund DECIMAL(12,2) NOT NULL DEFAULT 0,
    eobi_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    insurance DECIMAL(12,2) NOT NULL DEFAULT 0,
    hire_date DATE NOT NULL,
    leaving_date DATE DEFAULT NULL,
    status ENUM('Active','On Leave','Inactive') NOT NULL DEFAULT 'Active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS leave_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    leave_type ENUM('Annual','Sick','Casual','Unpaid','Other') NOT NULL DEFAULT 'Annual',
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    status ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
    reason TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_leave_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS job_openings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(120) NOT NULL,
    department VARCHAR(80) NOT NULL,
    status ENUM('Open','Paused','Closed') NOT NULL DEFAULT 'Open',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS candidates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    job_id INT NOT NULL,
    employee_number VARCHAR(30) NOT NULL UNIQUE,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(160) NOT NULL,
    phone VARCHAR(40) DEFAULT NULL,
    position_applied_for VARCHAR(120) NOT NULL,
    expected_salary DECIMAL(12,2) DEFAULT NULL,
    start_date DATE DEFAULT NULL,
    address TEXT DEFAULT NULL,
    experience_years DECIMAL(4,1) DEFAULT NULL,
    current_employer VARCHAR(120) DEFAULT NULL,
    qualification VARCHAR(160) DEFAULT NULL,
    skills TEXT DEFAULT NULL,
    interest_reason TEXT DEFAULT NULL,
    past_work_frustration TEXT DEFAULT NULL,
    long_term_goals TEXT DEFAULT NULL,
    strength_weakness TEXT DEFAULT NULL,
    stage ENUM('Hired','Waiting','Soft Reject','Hard Reject') NOT NULL DEFAULT 'Waiting',
    notes TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_candidate_job FOREIGN KEY (job_id) REFERENCES job_openings(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS expenses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    expense_date DATE NOT NULL,
    expense_type ENUM('Monthly','Fixed') NOT NULL DEFAULT 'Monthly',
    category VARCHAR(80) NOT NULL,
    vendor VARCHAR(120) DEFAULT NULL,
    amount DECIMAL(12,2) NOT NULL,
    payment_method ENUM('Cash','Bank','Card','Online') NOT NULL DEFAULT 'Cash',
    description TEXT DEFAULT NULL,
    bill_file_path VARCHAR(255) DEFAULT NULL,
    bill_original_name VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS employee_comments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    hr_manager_id INT NOT NULL,
    comment_date DATE NOT NULL,
    comment_text TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_comment_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    CONSTRAINT fk_comment_manager FOREIGN KEY (hr_manager_id) REFERENCES employees(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS employee_warnings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    hr_manager_id INT NOT NULL,
    issue_type ENUM('Warning','Issue') NOT NULL DEFAULT 'Warning',
    title VARCHAR(160) NOT NULL,
    issue_date DATE NOT NULL,
    description TEXT DEFAULT NULL,
    status ENUM('Open','Resolved') NOT NULL DEFAULT 'Open',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_warning_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    CONSTRAINT fk_warning_manager FOREIGN KEY (hr_manager_id) REFERENCES employees(id) ON DELETE CASCADE
);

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
);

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
);

CREATE TABLE IF NOT EXISTS employee_assets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    asset_name VARCHAR(140) NOT NULL,
    asset_tag VARCHAR(80) DEFAULT NULL,
    assigned_date DATE NOT NULL,
    return_date DATE DEFAULT NULL,
    asset_status ENUM('Assigned','Returned','Lost','Damaged') NOT NULL DEFAULT 'Assigned',
    condition_notes TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_asset_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS employee_performance_reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    hr_manager_id INT NOT NULL,
    review_period VARCHAR(80) NOT NULL,
    review_date DATE NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    increment_date DATE DEFAULT NULL,
    summary TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_performance_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    CONSTRAINT fk_performance_manager FOREIGN KEY (hr_manager_id) REFERENCES employees(id) ON DELETE CASCADE,
    CONSTRAINT chk_performance_rating CHECK (rating BETWEEN 1 AND 5)
);

CREATE TABLE IF NOT EXISTS employee_monthly_expenses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    expense_month DATE NOT NULL,
    category VARCHAR(100) NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    description TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_monthly_expense_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
);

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
);

CREATE TABLE IF NOT EXISTS employee_attendance (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    attendance_date DATE NOT NULL,
    start_time TIME DEFAULT NULL,
    end_time TIME DEFAULT NULL,
    break_start_time TIME DEFAULT NULL,
    break_end_time TIME DEFAULT NULL,
    worked_hours DECIMAL(5,2) NOT NULL DEFAULT 0,
    stamp_ip VARCHAR(45) DEFAULT NULL,
    stamp_latitude DECIMAL(10,7) DEFAULT NULL,
    stamp_longitude DECIMAL(10,7) DEFAULT NULL,
    stamp_address VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_attendance_employee_date (employee_id, attendance_date),
    CONSTRAINT fk_attendance_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
);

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
);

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
);

CREATE TABLE IF NOT EXISTS national_holidays (
    id INT AUTO_INCREMENT PRIMARY KEY,
    holiday_date DATE NOT NULL UNIQUE,
    title VARCHAR(160) NOT NULL,
    description TEXT DEFAULT NULL,
    created_by INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_holiday_creator FOREIGN KEY (created_by) REFERENCES employees(id) ON DELETE SET NULL
);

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
);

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
);

CREATE TABLE IF NOT EXISTS employee_policy_acknowledgements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL UNIQUE,
    agreed_at DATETIME NOT NULL,
    policy_version VARCHAR(30) NOT NULL DEFAULT '2026-05',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_policy_ack_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS policy_documents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(160) NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    uploaded_by INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_policy_document_uploader FOREIGN KEY (uploaded_by) REFERENCES employees(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS policy_document_assignments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    document_id INT NOT NULL,
    employee_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_policy_document_employee (document_id, employee_id),
    CONSTRAINT fk_policy_assignment_document FOREIGN KEY (document_id) REFERENCES policy_documents(id) ON DELETE CASCADE,
    CONSTRAINT fk_policy_assignment_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS salary_slips (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    salary_month DATE NOT NULL,
    basic_salary DECIMAL(12,2) NOT NULL,
    fuel_allowance DECIMAL(12,2) NOT NULL DEFAULT 0,
    extra_dues DECIMAL(12,2) NOT NULL DEFAULT 0,
    gross_salary DECIMAL(12,2) NOT NULL,
    annual_salary DECIMAL(12,2) NOT NULL DEFAULT 0,
    tax_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    annual_tax_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    loan_deduction DECIMAL(12,2) NOT NULL DEFAULT 0,
    absence_leave_deduction DECIMAL(12,2) NOT NULL DEFAULT 0,
    short_attendance_deduction DECIMAL(12,2) NOT NULL DEFAULT 0,
    leave_deduction DECIMAL(12,2) NOT NULL DEFAULT 0,
    provident_fund DECIMAL(12,2) NOT NULL DEFAULT 0,
    eobi_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    insurance DECIMAL(12,2) NOT NULL DEFAULT 0,
    total_deductions DECIMAL(12,2) NOT NULL DEFAULT 0,
    net_salary DECIMAL(12,2) NOT NULL,
    generated_by INT DEFAULT NULL,
    emailed_at DATETIME DEFAULT NULL,
    paid_at DATETIME DEFAULT NULL,
    paid_by INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_salary_employee_month (employee_id, salary_month),
    CONSTRAINT fk_salary_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    CONSTRAINT fk_salary_generated_by FOREIGN KEY (generated_by) REFERENCES employees(id) ON DELETE SET NULL,
    CONSTRAINT fk_salary_paid_by FOREIGN KEY (paid_by) REFERENCES employees(id) ON DELETE SET NULL
);

INSERT INTO employees (employee_code, full_name, email, password_hash, phone, department, designation, role, salary, hire_date, leaving_date, status) VALUES
('ADMIN-001', 'System Admin', 'admin@example.com', '$2y$12$mUTtoXz/b14LZanIwOD5uefWvejQ2YSjI.ntldOpnCpycyzdY0NFK', NULL, 'Administration', 'System Administrator', 'Admin', 0, '2026-05-01', NULL, 'Active')
ON DUPLICATE KEY UPDATE
    full_name = VALUES(full_name),
    role = IF(email = 'admin@example.com', 'Admin', role),
    status = IF(email = 'admin@example.com', 'Active', status);
