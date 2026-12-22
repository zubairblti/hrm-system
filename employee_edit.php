
<?php

$pageTitle = 'Edit Employee';

require_once __DIR__ . '/config.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

require_admin();
ensure_employee_profile_schema();


$employeeId = (int) ($_GET['employee_id'] ?? $_POST['employee_id'] ?? 0);

$employeeCode = trim(
    (string) ($_GET['employee_code'] ?? $_POST['employee_code'] ?? '')
);
$stmt = $employeeId > 0
    ? db()->prepare('SELECT * FROM employees WHERE id = ?')
    : db()->prepare('SELECT * FROM employees WHERE employee_code = ?');

$stmt->execute([
    $employeeId > 0 ? $employeeId : $employeeCode
]);

$employee = $stmt->fetch();

if (!$employee) {
    redirect('employee_records.php');
}


$employeeId = (int) $employee['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $update = db()->prepare(
        'UPDATE employees
         SET full_name = ?,
             email = ?,
             phone = ?,
             department = ?,
             designation = ?,
             role = ?,
             salary = ?,
             provident_fund = ?,
             eobi_amount = ?,
             insurance = ?,
             hire_date = ?,
             leaving_date = ?,
             status = ?
         WHERE id = ?'
    );

    $update->execute([
        $_POST['full_name'],
        $_POST['email'],
        $_POST['phone'] ?: null,
        $_POST['department'],
        $_POST['designation'],
        $_POST['role'],
        $_POST['salary'],
        $_POST['provident_fund'] ?: 0,
        $_POST['eobi_amount'] ?: 0,
        $_POST['insurance'] ?: 0,
        $_POST['hire_date'],
        $_POST['leaving_date'] ?: null,
        $_POST['status'],
        $employeeId,
    ]);

    notify_employee(
        $employeeId,
        'Employee profile updated',
        'Your employee profile information has been updated.',
        'employee_profile.php'
    );

    redirect('employee_edit.php?employee_id=' . $employeeId . '&saved=1');
}

require_once __DIR__ . '/includes/header.php';
?>


<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">

    <div>
        <h1 class="h3 mb-1">Edit Employee</h1>
        <p class="text-secondary mb-0">
            Update employee information and salary deductions.
        </p>
    </div>

    <a class="btn btn-outline-primary" href="employee_records.php">
        Back to Records
    </a>

</div>


<?php if (!empty($_GET['saved'])) : ?>

    <div class="alert alert-success">
        Employee profile updated successfully.
    </div>

<?php endif; ?>


<section class="form-card p-4 employee-edit-card">


    <div class="employee-edit-identity mb-4">

        <span class="small text-secondary">
            Employee Code
        </span>
        <strong>
            <?= e($employee['employee_code']) ?>
        </strong>

        <span class="badge badge-soft">
            Code cannot be changed
        </span>

    </div>


    <form method="post" class="row g-4">


        <input
            type="hidden"
            name="employee_id"
            value="<?= e((string) $employeeId) ?>"
        >

        <input
            type="hidden"
            name="employee_code"
            value="<?= e($employee['employee_code']) ?>"
        >


        <div class="col-md-6">

            <label class="form-label">
                Full Name
            </label>

            <input
                name="full_name"
                class="form-control"
                value="<?= e($employee['full_name']) ?>"
                required
            >

        </div>


        <div class="col-md-6">

            <label class="form-label">
                Email
            </label>

            <input
                type="email"
                name="email"
                class="form-control"
                value="<?= e($employee['email']) ?>"
                required
            >

        </div>


        <div class="col-md-6">

            <label class="form-label">
                Phone
            </label>

            <input
                name="phone"
                class="form-control"
                value="<?= e($employee['phone'] ?? '') ?>"
            >

        </div>


        <div class="col-md-6">

            <label class="form-label">
                Department
            </label>

            <input
                name="department"
                class="form-control"
                value="<?= e($employee['department']) ?>"
                required
            >

        </div>


        <div class="col-md-6">

            <label class="form-label">
                Designation
            </label>

            <input
                name="designation"
                class="form-control"
                value="<?= e($employee['designation']) ?>"
                required
            >

        </div>


        <div class="col-md-6">

            <label class="form-label">
                Role
            </label>

            <select name="role" class="form-select">

                <option <?= $employee['role'] === 'Employee' ? 'selected' : '' ?>>
                    Employee
                </option>

                <option <?= $employee['role'] === 'HR Manager' ? 'selected' : '' ?>>
                    HR Manager
                </option>

                <option <?= $employee['role'] === 'Admin' ? 'selected' : '' ?>>
                    Admin
                </option>

            </select>

        </div>


        <div class="col-md-3">

            <label class="form-label">
                Basic Salary
            </label>

            <input
                type="number"
                step="0.01"
                name="salary"
                class="form-control"
                value="<?= e(number_format((float) ($employee['salary'] ?? 0), 2, '.', '')) ?>"
                required
            >

        </div>


        <div class="col-md-3">

            <label class="form-label">
                Provident Fund
            </label>

            <input
                type="number"
                step="0.01"
                name="provident_fund"
                class="form-control"
                value="<?= e(number_format((float) ($employee['provident_fund'] ?? 0), 2, '.', '')) ?>"
            >

        </div>


        <div class="col-md-3">

            <label class="form-label">
                EOBI
            </label>

            <input
                type="number"
                step="0.01"
                name="eobi_amount"
                class="form-control"
                value="<?= e(number_format((float) ($employee['eobi_amount'] ?? 0), 2, '.', '')) ?>"
            >

        </div>


        <div class="col-md-3">

            <label class="form-label">
                Insurance
            </label>

            <input
                type="number"
                step="0.01"
                name="insurance"
                class="form-control"
                value="<?= e(number_format((float) ($employee['insurance'] ?? 0), 2, '.', '')) ?>"
            >

        </div>


        <div class="col-md-4">

            <label class="form-label">
                Hire Date
            </label>

            <input
                type="date"
                name="hire_date"
                class="form-control"
                value="<?= e($employee['hire_date']) ?>"
                required
            >

        </div>


        <div class="col-md-4">

            <label class="form-label">
                Leaving Date
            </label>

            <input
                type="date"
                name="leaving_date"
                class="form-control"
                value="<?= e($employee['leaving_date'] ?? '') ?>"
            >

        </div>


        <div class="col-md-4">

            <label class="form-label">
                Status
            </label>

            <select name="status" class="form-select">

                <option <?= $employee['status'] === 'Active' ? 'selected' : '' ?>>
                    Active
                </option>

                <option <?= $employee['status'] === 'On Leave' ? 'selected' : '' ?>>
                    On Leave
                </option>

                <option <?= $employee['status'] === 'Inactive' ? 'selected' : '' ?>>
                    Inactive
                </option>

            </select>

        </div>


        <div class="col-12">

            <button class="btn btn-primary w-100">
                Save Changes
            </button>

        </div>


    </form>

</section>


<?php require_once __DIR__ . '/includes/footer.php'; ?>
