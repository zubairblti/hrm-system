<?php
$pageTitle = 'Office Access';
require_once __DIR__ . '/config.php';
require_hr_manager();
ensure_office_access_schema();
ensure_saturday_workday_schema();

$currentEmployee = current_employee();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formType = $_POST['form_type'] ?? 'settings';

    if ($formType === 'saturday_workday') {
        $employeeId = (int) ($_POST['employee_id'] ?? 0);
        $workDate = $_POST['work_date'] ?? '';
        $notes = trim($_POST['notes'] ?? '');
        $employeeStmt = db()->prepare("SELECT id, role FROM employees WHERE id = ?");
        $employeeStmt->execute([$employeeId]);
        $employee = $employeeStmt->fetch();
        $weekday = $workDate !== '' ? (int) date('N', strtotime($workDate)) : 0;

        if (!$employee || !can_access_employee_record($employee)) {
            $error = 'Please select a valid employee.';
        } elseif ($weekday !== 6) {
            $error = 'Please select a Saturday date.';
        } else {
            $stmt = db()->prepare("
                INSERT INTO employee_saturday_workdays (employee_id, work_date, notes, assigned_by)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    notes = VALUES(notes),
                    assigned_by = VALUES(assigned_by)
            ");
            $stmt->execute([$employeeId, $workDate, $notes ?: null, $currentEmployee['id']]);
            redirect('office_access.php?saturday_saved=1');
        }
    } elseif ($formType === 'delete_saturday_workday') {
        $assignmentId = (int) ($_POST['assignment_id'] ?? 0);
        $stmt = db()->prepare("DELETE FROM employee_saturday_workdays WHERE id = ?");
        $stmt->execute([$assignmentId]);
        redirect('office_access.php?saturday_deleted=1');
    } else {
        $latitude = trim($_POST['office_latitude'] ?? '');
        $longitude = trim($_POST['office_longitude'] ?? '');
        $radius = max(10, (int) ($_POST['radius_meters'] ?? 200));

        if (($latitude !== '' && !is_numeric($latitude)) || ($longitude !== '' && !is_numeric($longitude))) {
            $error = 'Latitude and longitude must be valid numbers.';
        } else {
            $stmt = db()->prepare("
                UPDATE office_access_settings
                SET allowed_ips = ?,
                    office_latitude = ?,
                    office_longitude = ?,
                    radius_meters = ?,
                    require_ip = ?,
                    require_location = ?,
                    saturday_is_working = ?,
                    updated_by = ?
                WHERE id = 1
            ");
            $stmt->execute([
                trim($_POST['allowed_ips'] ?? '') ?: null,
                $latitude === '' ? null : $latitude,
                $longitude === '' ? null : $longitude,
                $radius,
                !empty($_POST['require_ip']) ? 1 : 0,
                !empty($_POST['require_location']) ? 1 : 0,
                !empty($_POST['saturday_is_working']) ? 1 : 0,
                $currentEmployee['id'],
            ]);
            redirect('office_access.php?saved=1');
        }
    }
}

if (!empty($_GET['saved'])) {
    $message = 'Office access settings saved.';
} elseif (!empty($_GET['saturday_saved'])) {
    $message = 'Saturday workday assigned.';
} elseif (!empty($_GET['saturday_deleted'])) {
    $message = 'Saturday workday assignment removed.';
}

$settings = office_access_settings();
$currentIp = client_ip_address();
$employees = db()->query("SELECT id, employee_code, full_name, role FROM employees WHERE status = 'Active' AND " . employee_visibility_sql('employees') . " ORDER BY full_name")->fetchAll();
$saturdayAssignments = db()->query("
    SELECT esw.*, e.employee_code, e.full_name
    FROM employee_saturday_workdays esw
    JOIN employees e ON e.id = esw.employee_id
    WHERE esw.work_date >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)
      AND " . employee_visibility_sql('e') . "
    ORDER BY esw.work_date DESC, e.full_name
")->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Office Access</h1>
        <p class="text-secondary mb-0">Restrict attendance marking by office IP and office location.</p>
    </div>
</div>

<?php if ($message): ?><div class="alert alert-success"><?= e($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

<div class="row g-4">
    <div class="col-xl-7">
        <section class="form-card p-4 office-settings-card">
            <h2 class="h5 mb-3">Allowed Office Rules</h2>
            <form method="post" class="row g-3">
                <input type="hidden" name="form_type" value="settings">
                <div class="col-12">
                    <label class="form-label">Allowed IP Addresses</label>
                    <textarea name="allowed_ips" class="form-control" rows="5" placeholder="203.0.113.10&#10;192.168.1.0/24"><?= e($settings['allowed_ips'] ?? '') ?></textarea>
                    <div class="small text-secondary mt-1">Add one IP or CIDR range per line. Current request IP: <?= e($currentIp ?: '-') ?></div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Office Latitude</label>
                    <input name="office_latitude" class="form-control" value="<?= e((string) ($settings['office_latitude'] ?? '')) ?>" placeholder="24.8607000">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Office Longitude</label>
                    <input name="office_longitude" class="form-control" value="<?= e((string) ($settings['office_longitude'] ?? '')) ?>" placeholder="67.0011000">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Radius Meters</label>
                    <input type="number" min="10" name="radius_meters" class="form-control" value="<?= e((string) ($settings['radius_meters'] ?? 200)) ?>">
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <label class="form-check">
                        <input type="checkbox" name="require_ip" class="form-check-input" <?= !empty($settings['require_ip']) ? 'checked' : '' ?>>
                        <span class="form-check-label">Require office IP</span>
                    </label>
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <label class="form-check">
                        <input type="checkbox" name="require_location" class="form-check-input" <?= !empty($settings['require_location']) ? 'checked' : '' ?>>
                        <span class="form-check-label">Require office location</span>
                    </label>
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <label class="form-check">
                        <input type="checkbox" name="saturday_is_working" class="form-check-input" <?= !empty($settings['saturday_is_working']) ? 'checked' : '' ?>>
                        <span class="form-check-label">Allow general Saturday stamping</span>
                    </label>
                </div>
                <div class="col-12">
                    <button class="btn btn-primary">Save Settings</button>
                </div>
            </form>
        </section>
    </div>
    <div class="col-xl-5">
        <section class="table-card p-4 office-guide-card">
            <h2 class="h5 mb-3">How Attendance Is Checked</h2>
            <div class="border-bottom pb-2 mb-2">
                <div class="fw-semibold">IP check</div>
                <div class="text-secondary">If enabled, employee attendance stamps must come from one of the allowed IP addresses or CIDR ranges.</div>
            </div>
            <div>
                <div class="fw-semibold">Location check</div>
                <div class="text-secondary">If enabled, the browser asks for GPS location and the stamp must be inside the office radius.</div>
            </div>
            <div class="border-top pt-2 mt-2">
                <div class="fw-semibold">Working days</div>
                <div class="text-secondary">Sunday is always off. A Saturday is deducted only when assigned below for that employee. Unassigned Saturdays stay paid off. National holidays are paid and not deducted.</div>
            </div>
        </section>
    </div>
</div>

<div class="row g-4 mt-1">
    <div class="col-xl-5">
        <section class="form-card p-4 saturday-assignment-card">
            <h2 class="h5 mb-3">Assign Employee Saturday</h2>
            <form method="post" class="row g-3">
                <input type="hidden" name="form_type" value="saturday_workday">
                <div class="col-12">
                    <label class="form-label">Employee</label>
                    <select name="employee_id" class="form-select" required>
                        <?php foreach ($employees as $employee): ?>
                            <option value="<?= e((string) $employee['id']) ?>"><?= e($employee['full_name']) ?> (<?= e($employee['employee_code']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Saturday Date</label>
                    <input type="date" name="work_date" class="form-control" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Notes</label>
                    <input name="notes" class="form-control" placeholder="Optional">
                </div>
                <div class="col-12">
                    <button class="btn btn-primary">Assign Saturday</button>
                </div>
            </form>
        </section>
    </div>
    <div class="col-xl-7">
        <section class="table-card p-4 saturday-assignments-card">
            <h2 class="h5 mb-3">Employee Saturday Workdays</h2>
            <div class="table-responsive">
                <table class="table table-hover align-middle office-assignments-table mb-0">
                    <thead>
                    <tr><th>Date</th><th>Employee</th><th>Notes</th><th class="text-end">Action</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($saturdayAssignments as $assignment): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e(date('d M Y', strtotime($assignment['work_date']))) ?></div>
                                <div class="small text-secondary"><?= e(date('l', strtotime($assignment['work_date']))) ?></div>
                            </td>
                            <td>
                                <div class="fw-semibold"><?= e($assignment['full_name']) ?></div>
                                <div class="small text-secondary"><?= e($assignment['employee_code']) ?></div>
                            </td>
                            <td><?= e($assignment['notes'] ?? '-') ?></td>
                            <td class="text-end">
                                <form method="post" data-confirm="Remove this Saturday assignment?">
                                    <input type="hidden" name="form_type" value="delete_saturday_workday">
                                    <input type="hidden" name="assignment_id" value="<?= e((string) $assignment['id']) ?>">
                                    <button class="btn btn-sm btn-outline-danger">Remove</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$saturdayAssignments): ?>
                        <tr><td colspan="4" class="text-secondary">No employee-specific Saturday workdays assigned.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
