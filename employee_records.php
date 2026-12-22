<?php
$pageTitle = 'Employee Records';
require_once __DIR__ . '/config.php';
require_hr_manager();
ensure_employee_profile_schema();

$canManageSensitiveEmployeeData = is_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formType = $_POST['form_type'] ?? '';

    if ($formType === 'update_status') {
        $employeeId = (int) ($_POST['employee_id'] ?? 0);
        $targetStmt = db()->prepare("SELECT id, full_name, role FROM employees WHERE id = ?");
        $targetStmt->execute([$employeeId]);
        $targetEmployee = $targetStmt->fetch();

        if (!$targetEmployee || !can_access_employee_record($targetEmployee)) {
            redirect('employee_records.php');
        }

        $stmt = db()->prepare("UPDATE employees SET status = ? WHERE id = ?");
        $stmt->execute([$_POST['status'], $employeeId]);
        notify_employee($employeeId, 'Employee status updated', 'Your employee status is now ' . $_POST['status'] . '.', 'employee_profile.php');
        redirect('employee_records.php?status_updated=1');
    }

    if ($formType === 'delete_employee' && is_admin()) {
        $employeeId = (int) ($_POST['employee_id'] ?? 0);

        if ($employeeId === (int) current_employee()['id']) {
            redirect('employee_records.php?delete_self=1');
        }

        $stmt = db()->prepare("DELETE FROM employees WHERE id = ?");
        $stmt->execute([$employeeId]);
        redirect('employee_records.php?deleted=1');
    }

    redirect('employee_records.php');
}

require_once __DIR__ . '/includes/header.php';

$employees = db()->query("SELECT * FROM employees WHERE " . employee_visibility_sql('employees'))->fetchAll();
usort($employees, static function (array $left, array $right): int {
    $leftIsAdmin = str_starts_with(strtoupper((string) $left['employee_code']), 'ADMIN') ? 0 : 1;
    $rightIsAdmin = str_starts_with(strtoupper((string) $right['employee_code']), 'ADMIN') ? 0 : 1;
    if ($leftIsAdmin !== $rightIsAdmin) {
        return $leftIsAdmin <=> $rightIsAdmin;
    }

    preg_match('/(\d+)$/', (string) $left['employee_code'], $leftMatch);
    preg_match('/(\d+)$/', (string) $right['employee_code'], $rightMatch);
    return ((int) ($leftMatch[1] ?? 0)) <=> ((int) ($rightMatch[1] ?? 0));
});
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Employee Records</h1>
        <p class="text-secondary mb-0">Full employee list with profile, status, and account actions.</p>
    </div>
    <a class="btn btn-primary" href="employees.php">Add Employee</a>
</div>

<?php if (!empty($_GET['status_updated'])): ?><div class="alert alert-success">Employee status updated.</div><?php endif; ?>
<?php if (!empty($_GET['deleted'])): ?><div class="alert alert-success">Employee deleted.</div><?php endif; ?>
<?php if (!empty($_GET['delete_self'])): ?><div class="alert alert-danger">You cannot delete your own account.</div><?php endif; ?>

<section class="table-card p-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead>
            <tr>
                <th>Code</th>
                <th>Name</th>
                <th>Department</th>
                <th>Designation</th>
                <th>Role</th>
                <?php if ($canManageSensitiveEmployeeData): ?><th>Salary</th><?php endif; ?>
                <th>Status</th>
                <th>Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($employees as $employee): ?>
                <tr>
                    <td><?= e($employee['employee_code']) ?></td>
                    <td>
                        <div class="fw-semibold"><?= e($employee['full_name']) ?></div>
                        <div class="small text-secondary"><?= e($employee['email']) ?></div>
                    </td>
                    <td><?= e($employee['department']) ?></td>
                    <td><?= e($employee['designation']) ?></td>
                    <td><span class="badge badge-soft"><?= e($employee['role'] ?? 'Employee') ?></span></td>
                    <?php if ($canManageSensitiveEmployeeData): ?><td><?= e(money($employee['salary'])) ?></td><?php endif; ?>
                    <td>
                        <form method="post" class="d-flex gap-2 align-items-center">
                            <input type="hidden" name="form_type" value="update_status">
                            <input type="hidden" name="employee_id" value="<?= e((string) $employee['id']) ?>">
                            <select name="status" class="form-select form-select-sm">
                                <?php foreach (['Active', 'On Leave', 'Inactive'] as $status): ?>
                                    <option <?= $employee['status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button class="btn btn-sm btn-outline-primary">Save</button>
                        </form>
                    </td>
                    <td>
                        <div class="d-flex flex-wrap gap-2">
                            <a class="btn btn-sm btn-outline-primary" href="employee_profile.php?employee_id=<?= e((string) $employee['id']) ?>">View</a>
                            <a class="btn btn-sm btn-outline-secondary" href="employee_edit.php?employee_id=<?= e((string) $employee['id']) ?>">Edit</a>
                            <?php if (is_admin() && (int) $employee['id'] !== (int) current_employee()['id']): ?>
                                <form method="post" data-confirm="Delete this employee and all related records?">
                                    <input type="hidden" name="form_type" value="delete_employee">
                                    <input type="hidden" name="employee_id" value="<?= e((string) $employee['id']) ?>">
                                    <button class="btn btn-sm btn-outline-danger">Delete</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$employees): ?>
                <tr><td colspan="<?= $canManageSensitiveEmployeeData ? '8' : '7' ?>" class="text-secondary">No employees found.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
