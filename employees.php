<?php
$pageTitle = 'Employees';
require_once __DIR__ . '/config.php';
require_hr_manager();
ensure_employee_profile_schema();

$canManageSensitiveEmployeeData = is_admin();
$newEmployeeCode = next_employee_code();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formType = $_POST['form_type'] ?? 'create_employee';

    if ($formType !== 'create_employee') {
        redirect('employees.php');
    }

    $generatedPassword = generate_employee_password();
    $newRole = is_admin() ? ($_POST['role'] ?? 'Employee') : 'Employee';

    if (!is_admin() && $newRole === 'Admin') {
        redirect('employees.php');
    }

    $stmt = db()->prepare("
        INSERT INTO employees (employee_code, full_name, email, password_hash, phone, department, designation, role, salary, provident_fund, eobi_amount, insurance, hire_date, leaving_date, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $newEmployeeCode,
        $_POST['full_name'],
        $_POST['email'],
        password_hash($generatedPassword, PASSWORD_DEFAULT),
        $_POST['phone'] ?: null,
        $_POST['department'],
        $_POST['designation'],
        $newRole,
        $canManageSensitiveEmployeeData ? $_POST['salary'] : 0,
        $canManageSensitiveEmployeeData ? ($_POST['provident_fund'] ?: 0) : 0,
        $canManageSensitiveEmployeeData ? ($_POST['eobi_amount'] ?: 0) : 0,
        $canManageSensitiveEmployeeData ? ($_POST['insurance'] ?: 0) : 0,
        $_POST['hire_date'],
        $_POST['leaving_date'] ?: null,
        $_POST['status'],
    ]);
    $employeeId = (int) db()->lastInsertId();
    notify_employee($employeeId, 'Welcome to HRM', 'Your employee profile has been created. Please log in and review your profile.', 'employee_profile.php');
    if ($newRole === 'Admin') {
        notify_admins(
            'Admin employee added',
            $_POST['full_name'] . ' has been added as an Admin employee.',
            'employee_profile.php?employee_id=' . $employeeId,
            [(int) current_employee()['id']]
        );
    } else {
        notify_hr_and_admin(
            'Employee added',
            $_POST['full_name'] . ' has been added to the HRM system.',
            'employee_profile.php?employee_id=' . $employeeId,
            [(int) current_employee()['id']]
        );
    }
    redirect('employees.php?generated_password=' . urlencode($generatedPassword) . '&employee=' . urlencode($_POST['full_name']));
}

require_once __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Add Employee</h1>
        <p class="text-secondary mb-0">Create a new employee account and generate their temporary password.</p>
    </div>
    <a class="btn btn-outline-primary" href="employee_records.php">Employee Records</a>
</div>

<div class="row g-4">
    <div class="col-xl-10 col-xxl-9">
        <section class="form-card p-4 employee-create-card">
            <?php if (!empty($_GET['generated_password'])): ?>
                <div class="alert alert-success employee-password-alert">
                    Password for <?= e($_GET['employee'] ?? 'employee') ?>:
                    <strong><?= e($_GET['generated_password']) ?></strong>
                </div>
            <?php endif; ?>
            <form method="post" class="row g-4">
                <input type="hidden" name="form_type" value="create_employee">
                <div class="col-md-6">
                    <label class="form-label">Employee Code</label>
                    <input name="employee_code" class="form-control" value="<?= e($newEmployeeCode) ?>" readonly>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Full Name</label>
                    <input name="full_name" class="form-control" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Login Password</label>
                    <input class="form-control" value="Auto generated after save" readonly>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Phone</label>
                    <input name="phone" class="form-control">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Department</label>
                    <input name="department" class="form-control" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Designation</label>
                    <input name="designation" class="form-control" required>
                </div>
                <?php if ($canManageSensitiveEmployeeData): ?>
                    <div class="col-md-6">
                        <label class="form-label">Role</label>
                        <select name="role" class="form-select" required>
                            <option>Employee</option>
                            <option>HR Manager</option>
                            <option>Admin</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Salary</label>
                        <input type="number" step="0.01" name="salary" class="form-control" required>
                    </div>
                <div class="col-md-4">
                    <label class="form-label">Provident Fund</label>
                    <input type="number" step="0.01" min="0" name="provident_fund" class="form-control" value="0">
                </div>
                <div class="col-md-4">
                    <label class="form-label">EOBI</label>
                    <input type="number" step="0.01" min="0" name="eobi_amount" class="form-control" value="0">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Insurance</label>
                    <input type="number" step="0.01" min="0" name="insurance" class="form-control" value="0">
                </div>
                <?php endif; ?>
                <div class="col-md-6">
                    <label class="form-label">Hire Date</label>
                    <input type="date" name="hire_date" class="form-control" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Leaving Date</label>
                    <input type="date" name="leaving_date" class="form-control">
                </div>
                <div class="col-12">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option>Active</option>
                        <option>On Leave</option>
                        <option>Inactive</option>
                    </select>
                </div>
                <div class="col-12">
                    <button class="btn btn-primary w-100">Save Employee</button>
                </div>
            </form>
        </section>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
