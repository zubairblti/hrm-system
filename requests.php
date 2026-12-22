<?php
$pageTitle = 'Employee Requests';
require_once __DIR__ . '/config.php';
require_login();
ensure_employee_request_schema();

$currentEmployee = current_employee();
$isHrManager = is_hr_manager();
$message = '';
$error = '';

$employees = $isHrManager
    ? db()->query("SELECT id, employee_code, full_name, role FROM employees WHERE status = 'Active' AND " . employee_visibility_sql('employees') . " ORDER BY full_name")->fetchAll()
    : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formType = $_POST['form_type'] ?? '';

    if ($formType === 'create_request') {
        $employeeId = $isHrManager ? (int) ($_POST['employee_id'] ?? $currentEmployee['id']) : (int) $currentEmployee['id'];
        $subject = trim($_POST['subject'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $targetStmt = db()->prepare("SELECT id, role FROM employees WHERE id = ?");
        $targetStmt->execute([$employeeId]);
        $targetEmployee = $targetStmt->fetch();

        if (!$targetEmployee || !can_access_employee_record($targetEmployee)) {
            $error = 'You do not have access to create requests for this employee.';
        } elseif (!$subject || !$description) {
            $error = 'Subject and description are required.';
        } else {
            $stmt = db()->prepare("
                INSERT INTO employee_requests (employee_id, request_type, subject, description)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([
                $employeeId,
                $_POST['request_type'] ?? 'General',
                $subject,
                $description,
            ]);
            $requestId = (int) db()->lastInsertId();

            if ($employeeId !== (int) $currentEmployee['id']) {
                notify_employee($employeeId, 'New request added', 'A request was added to your profile: ' . $subject, 'requests.php');
            }

            if (employee_role($targetEmployee) === 'Admin') {
                notify_admins(
                    'Admin request submitted',
                    ($currentEmployee['full_name'] ?? 'Employee') . ' submitted a request: ' . $subject,
                    'requests.php',
                    [(int) $currentEmployee['id']]
                );
            } else {
                notify_hr_and_admin(
                    'Employee request submitted',
                    ($currentEmployee['full_name'] ?? 'Employee') . ' submitted a request: ' . $subject,
                    'requests.php',
                    [(int) $currentEmployee['id']]
                );
            }
            redirect('requests.php?saved=1');
        }
    }

    if ($formType === 'update_request' && $isHrManager) {
        $requestId = (int) ($_POST['request_id'] ?? 0);
        $requestStmt = db()->prepare("
            SELECT er.employee_id, er.subject, e.role
            FROM employee_requests er
            JOIN employees e ON e.id = er.employee_id
            WHERE er.id = ?
        ");
        $requestStmt->execute([$requestId]);
        $request = $requestStmt->fetch();

        if (!$request || !can_access_employee_record($request)) {
            $error = 'You do not have access to update this request.';
        } else {
            $stmt = db()->prepare("
                UPDATE employee_requests
                SET status = ?, hr_response = ?, reviewed_by = ?, reviewed_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([
                $_POST['status'],
                trim($_POST['hr_response'] ?? '') ?: null,
                $currentEmployee['id'],
                $requestId,
            ]);
            notify_employee(
                (int) $request['employee_id'],
                'Request updated',
                'Your request "' . $request['subject'] . '" is now ' . $_POST['status'] . '.',
                'requests.php'
            );
            redirect('requests.php?updated=1');
        }
    }
}

if (!empty($_GET['saved'])) {
    $message = 'Request submitted.';
}

if (!empty($_GET['updated'])) {
    $message = 'Request updated.';
}

if ($isHrManager) {
    $stmt = db()->query("
        SELECT er.*, e.full_name, e.employee_code, e.department, reviewer.full_name reviewed_by_name
        FROM employee_requests er
        JOIN employees e ON e.id = er.employee_id
        LEFT JOIN employees reviewer ON reviewer.id = er.reviewed_by
        WHERE " . employee_visibility_sql('e') . "
        ORDER BY FIELD(er.status, 'Pending', 'In Progress', 'Approved', 'Rejected', 'Closed'), er.created_at DESC
    ");
    $requests = $stmt->fetchAll();
} else {
    $stmt = db()->prepare("
        SELECT er.*, e.full_name, e.employee_code, e.department, reviewer.full_name reviewed_by_name
        FROM employee_requests er
        JOIN employees e ON e.id = er.employee_id
        LEFT JOIN employees reviewer ON reviewer.id = er.reviewed_by
        WHERE er.employee_id = ?
        ORDER BY er.created_at DESC
    ");
    $stmt->execute([$currentEmployee['id']]);
    $requests = $stmt->fetchAll();
}

require_once __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Employee Requests</h1>
        <p class="text-secondary mb-0"><?= $isHrManager ? 'Review and manage company employee requests.' : 'Submit and track your requests.' ?></p>
    </div>
</div>

<?php if ($message): ?><div class="alert alert-success"><?= e($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

<div class="row g-4">
    <div class="col-xl-4">
        <section class="form-card p-3">
            <h2 class="h5 mb-3">New Request</h2>
            <form method="post" class="row g-3">
                <input type="hidden" name="form_type" value="create_request">
                <?php if ($isHrManager): ?>
                    <div class="col-12">
                        <label class="form-label">Employee</label>
                        <select name="employee_id" class="form-select" required>
                            <?php foreach ($employees as $employee): ?>
                                <option value="<?= e((string) $employee['id']) ?>"><?= e($employee['full_name']) ?> (<?= e($employee['employee_code']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <div class="col-12">
                    <label class="form-label">Type</label>
                    <select name="request_type" class="form-select">
                        <option>General</option>
                        <option>Document</option>
                        <option>Salary</option>
                        <option>Attendance</option>
                        <option>Leave</option>
                        <option>Asset</option>
                        <option>Other</option>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label">Subject</label>
                    <input name="subject" class="form-control" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="5" required></textarea>
                </div>
                <div class="col-12">
                    <button class="btn btn-primary w-100">Submit Request</button>
                </div>
            </form>
        </section>
    </div>

    <div class="col-xl-8">
        <section class="table-card p-3">
            <h2 class="h5 mb-3"><?= $isHrManager ? 'All Requests' : 'My Requests' ?></h2>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead><tr><th>Request</th><th>Employee</th><th>Status</th><th>Response</th><?php if ($isHrManager): ?><th>Update</th><?php endif; ?></tr></thead>
                    <tbody>
                    <?php foreach ($requests as $request): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($request['subject']) ?></div>
                                <div class="small text-secondary"><?= e($request['request_type']) ?> · <?= e(date('d M Y H:i', strtotime($request['created_at']))) ?></div>
                                <div><?= e($request['description']) ?></div>
                            </td>
                            <td>
                                <a href="employee_profile.php?employee_id=<?= e((string) $request['employee_id']) ?>" class="fw-semibold"><?= e($request['full_name']) ?></a>
                                <div class="small text-secondary"><?= e($request['employee_code']) ?> · <?= e($request['department']) ?></div>
                            </td>
                            <td><span class="badge badge-soft"><?= e($request['status']) ?></span></td>
                            <td>
                                <div><?= e($request['hr_response'] ?: '-') ?></div>
                                <?php if (!empty($request['reviewed_by_name'])): ?>
                                    <div class="small text-secondary"><?= e($request['reviewed_by_name']) ?> · <?= e($request['reviewed_at'] ? date('d M Y H:i', strtotime($request['reviewed_at'])) : '') ?></div>
                                <?php endif; ?>
                            </td>
                            <?php if ($isHrManager): ?>
                                <td style="min-width: 260px;">
                                    <form method="post" class="row g-2">
                                        <input type="hidden" name="form_type" value="update_request">
                                        <input type="hidden" name="request_id" value="<?= e((string) $request['id']) ?>">
                                        <div class="col-12">
                                            <select name="status" class="form-select form-select-sm">
                                                <?php foreach (['Pending', 'In Progress', 'Approved', 'Rejected', 'Closed'] as $status): ?>
                                                    <option <?= $request['status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-12">
                                            <textarea name="hr_response" class="form-control form-control-sm" rows="2" placeholder="HR response"><?= e($request['hr_response']) ?></textarea>
                                        </div>
                                        <div class="col-12">
                                            <button class="btn btn-sm btn-outline-primary w-100">Save</button>
                                        </div>
                                    </form>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$requests): ?>
                        <tr><td colspan="<?= $isHrManager ? '5' : '4' ?>" class="text-secondary">No requests found.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
