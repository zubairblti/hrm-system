<?php
$pageTitle = 'Employee Profile';
require_once __DIR__ . '/config.php';
require_login();
ensure_employee_profile_schema();
ensure_employee_request_schema();
ensure_salary_schema();
ensure_holiday_schema();
ensure_saturday_workday_schema();

$currentEmployee = current_employee();
$employeeId = is_hr_manager() && isset($_GET['employee_id'])
    ? (int) $_GET['employee_id']
    : (int) $currentEmployee['id'];

$employeeStmt = db()->prepare("SELECT * FROM employees WHERE id = ?");
$employeeStmt->execute([$employeeId]);
$profileEmployee = $employeeStmt->fetch();

if (!$profileEmployee) {
    redirect('index.php');
}

if (!can_access_employee_record($profileEmployee)) {
    redirect('index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_type'] ?? '') === 'reset_password' && is_admin()) {
    $generatedPassword = generate_employee_password();
    $stmt = db()->prepare("UPDATE employees SET password_hash = ? WHERE id = ?");
    $stmt->execute([
        password_hash($generatedPassword, PASSWORD_DEFAULT),
        $employeeId,
    ]);
    notify_employee($employeeId, 'Password reset', 'Admin reset your HRM password. Please sign in with the new temporary password.', 'change_password.php');
    redirect('employee_profile.php?employee_id=' . $employeeId . '&reset_password=' . urlencode($generatedPassword));
}

$profileMonth = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $profileMonth)) {
    $profileMonth = date('Y-m');
}
$profileMonthStart = date('Y-m-01', strtotime($profileMonth . '-01'));
$profileMonthEnd = date('Y-m-t', strtotime($profileMonthStart));
$previousProfileMonth = date('Y-m', strtotime($profileMonthStart . ' -1 month'));
$nextProfileMonth = date('Y-m', strtotime($profileMonthStart . ' +1 month'));

$leaveStmt = db()->prepare("SELECT * FROM leave_requests WHERE employee_id = ? ORDER BY start_date DESC");
$leaveStmt->execute([$employeeId]);
$leaves = $leaveStmt->fetchAll();

$approvedLeaves = array_values(array_filter($leaves, fn(array $leave): bool => $leave['status'] === 'Approved'));
$approvedLeaveDays = chargeable_leave_day_count($approvedLeaves);
$approvedSandwichDays = count(sandwich_leave_date_set($approvedLeaves));
$leaveTone = $approvedLeaveDays > 10 ? 'text-bg-danger' : 'text-bg-primary';
$sandwichDates = sandwich_leave_date_set($approvedLeaves);

$saturdayWorkdayStmt = db()->prepare("
    SELECT *
    FROM employee_saturday_workdays
    WHERE employee_id = ?
      AND work_date BETWEEN ? AND ?
    ORDER BY work_date
");
$saturdayWorkdayStmt->execute([$employeeId, $profileMonthStart, $profileMonthEnd]);
$saturdayAssignmentsByDate = [];
foreach ($saturdayWorkdayStmt->fetchAll() as $assignment) {
    $saturdayAssignmentsByDate[$assignment['work_date']] = $assignment;
}

$holidayStmt = db()->prepare("
    SELECT *
    FROM national_holidays
    WHERE holiday_date BETWEEN ? AND ?
");
$holidayStmt->execute([$profileMonthStart, $profileMonthEnd]);
$holidaysByDate = [];
foreach ($holidayStmt->fetchAll() as $holiday) {
    $holidaysByDate[$holiday['holiday_date']] = $holiday;
}

$monthlySaturdays = [];
foreach (date_range_list($profileMonthStart, $profileMonthEnd) as $date) {
    if ((int) date('N', strtotime($date)) !== 6) {
        continue;
    }

    $monthlySaturdays[] = [
        'date' => $date,
        'assignment' => $saturdayAssignmentsByDate[$date] ?? null,
        'holiday' => $holidaysByDate[$date] ?? null,
        'is_sandwich' => isset($sandwichDates[$date]),
    ];
}

$warningsStmt = db()->prepare("SELECT * FROM employee_warnings WHERE employee_id = ? ORDER BY issue_date DESC, created_at DESC");
$warningsStmt->execute([$employeeId]);
$warnings = $warningsStmt->fetchAll();

$commentsStmt = db()->prepare("
    SELECT ec.*, hr.full_name manager_name
    FROM employee_comments ec
    JOIN employees hr ON hr.id = ec.hr_manager_id
    WHERE ec.employee_id = ?
    ORDER BY ec.comment_date DESC, ec.created_at DESC
");
$commentsStmt->execute([$employeeId]);
$comments = $commentsStmt->fetchAll();

$assetsStmt = db()->prepare("SELECT * FROM employee_assets WHERE employee_id = ? ORDER BY assigned_date DESC, created_at DESC");
$assetsStmt->execute([$employeeId]);
$assets = $assetsStmt->fetchAll();

$performanceStmt = db()->prepare("
    SELECT epr.*, hr.full_name manager_name
    FROM employee_performance_reviews epr
    JOIN employees hr ON hr.id = epr.hr_manager_id
    WHERE epr.employee_id = ?
    ORDER BY epr.review_date DESC, epr.created_at DESC
");
$performanceStmt->execute([$employeeId]);
$performanceReviews = $performanceStmt->fetchAll();

$expensesStmt = db()->prepare("
    SELECT *, DATE_FORMAT(expense_month, '%Y-%m') month_label
    FROM employee_monthly_expenses
    WHERE employee_id = ?
    ORDER BY expense_month DESC, created_at DESC
");
$expensesStmt->execute([$employeeId]);
$monthlyExpenses = $expensesStmt->fetchAll();

$expenseTotalStmt = db()->prepare("SELECT COALESCE(SUM(amount), 0) total FROM employee_monthly_expenses WHERE employee_id = ?");
$expenseTotalStmt->execute([$employeeId]);
$employeeExpenseTotal = $expenseTotalStmt->fetch()['total'] ?? 0;

$appreciationsStmt = db()->prepare("SELECT * FROM employee_appreciations WHERE employee_id = ? ORDER BY appreciation_date DESC, created_at DESC");
$appreciationsStmt->execute([$employeeId]);
$appreciations = $appreciationsStmt->fetchAll();

$bonusesStmt = db()->prepare("SELECT * FROM employee_bonuses WHERE employee_id = ? ORDER BY bonus_date DESC, created_at DESC");
$bonusesStmt->execute([$employeeId]);
$bonuses = $bonusesStmt->fetchAll();

$requestsStmt = db()->prepare("
    SELECT er.*, reviewer.full_name reviewed_by_name
    FROM employee_requests er
    LEFT JOIN employees reviewer ON reviewer.id = er.reviewed_by
    WHERE er.employee_id = ?
    ORDER BY er.created_at DESC
");
$requestsStmt->execute([$employeeId]);
$employeeRequests = $requestsStmt->fetchAll();

$canViewProfileSalary = is_admin() || (int) $employeeId === (int) $currentEmployee['id'];
$salarySlips = [];
if ($canViewProfileSalary) {
    $salaryStmt = db()->prepare("
        SELECT *
        FROM salary_slips
        WHERE employee_id = ?
        ORDER BY salary_month DESC
        LIMIT 12
    ");
    $salaryStmt->execute([$employeeId]);
    $salarySlips = $salaryStmt->fetchAll();
}

require_once __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Employee Profile</h1>
        <p class="text-secondary mb-0"><?= e($profileEmployee['full_name']) ?> · <?= e($profileEmployee['employee_code']) ?></p>
    </div>
    <?php if (is_hr_manager()): ?>
        <a class="btn btn-outline-primary" href="employee_reports.php?employee_id=<?= e((string) $employeeId) ?>">Manage Records</a>
    <?php endif; ?>
</div>

<?php if (is_admin() && !empty($_GET['reset_password'])): ?>
    <div class="alert alert-success">
        Temporary password for <?= e($profileEmployee['full_name']) ?>:
        <strong><?= e($_GET['reset_password']) ?></strong>
    </div>
<?php endif; ?>

<section class="table-card p-3 mb-4 profile-summary-card">
    <?php if (is_admin()): ?><div class="d-flex justify-content-end mb-3"><a class="btn btn-sm btn-outline-primary" href="employee_edit.php?employee_id=<?= e((string) $employeeId) ?>">Edit Employee</a></div><?php endif; ?>
    <div class="row g-3">
        <div class="col-md-3"><span class="text-secondary small">Name</span><div class="fw-semibold"><?= e($profileEmployee['full_name']) ?></div></div>
        <div class="col-md-3"><span class="text-secondary small">Department</span><div class="fw-semibold"><?= e($profileEmployee['department']) ?></div></div>
        <div class="col-md-3"><span class="text-secondary small">Designation</span><div class="fw-semibold"><?= e($profileEmployee['designation']) ?></div></div>
        <div class="col-md-3"><span class="text-secondary small">Role</span><div class="fw-semibold"><?= e($profileEmployee['role'] ?? 'Employee') ?></div></div>
        <div class="col-md-3"><span class="text-secondary small">Status</span><div><span class="badge text-bg-primary"><?= e($profileEmployee['status']) ?></span></div></div>
        <div class="col-md-3"><span class="text-secondary small">Joining Date</span><div class="fw-semibold"><?= e($profileEmployee['hire_date']) ?></div></div>
        <div class="col-md-3"><span class="text-secondary small">Leaving Date</span><div class="fw-semibold"><?= e($profileEmployee['leaving_date'] ?: 'Still employed') ?></div></div>
        <div class="col-md-3"><span class="text-secondary small">Approved Leaves</span><div><span class="badge <?= e($leaveTone) ?> fs-6"><?= e((string) $approvedLeaveDays) ?> days</span></div><div class="small text-secondary">Includes <?= e((string) $approvedSandwichDays) ?> sandwich days</div></div>
        <div class="col-md-3"><span class="text-secondary small">Email</span><div class="fw-semibold"><?= e($profileEmployee['email']) ?></div></div>
        <div class="col-md-3"><span class="text-secondary small">Recorded Expenses</span><div class="fw-semibold"><?= e(money($employeeExpenseTotal)) ?></div></div>
        <?php if (is_admin()): ?>
            <div class="col-md-3">
                <span class="text-secondary small">Password</span>
                <form method="post" class="mt-1">
                    <input type="hidden" name="form_type" value="reset_password">
                    <button class="btn btn-sm btn-outline-primary">Reset Password</button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="table-card p-3 mb-4 saturday-card">
    <div class="saturday-card-header d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div>
            <h2 class="h5 mb-1">Monthly Saturdays</h2>
            <div class="text-secondary small"><?= e(date('F Y', strtotime($profileMonthStart))) ?></div>
        </div>
        <form method="get" class="d-flex flex-wrap align-items-center gap-2">
            <?php if (is_hr_manager()): ?><input type="hidden" name="employee_id" value="<?= e((string) $employeeId) ?>"><?php endif; ?>
            <label class="visually-hidden" for="profile_month">Month</label>
            <input id="profile_month" type="month" name="month" class="form-control form-control-sm" value="<?= e($profileMonth) ?>" onchange="this.form.submit()">
        </form>
    </div>
    <form method="get" class="row g-3 align-items-end mb-3 saturday-filter-bar">
        <?php if (is_hr_manager()): ?>
            <input type="hidden" name="employee_id" value="<?= e((string) $employeeId) ?>">
        <?php endif; ?>
        <div class="col-md-4 col-xl-3">
            <label class="form-label">Month</label>
            <input type="month" name="month" class="form-control" value="<?= e($profileMonth) ?>" required>
        </div>
        <div class="col-md-3 col-xl-2">
            <button class="btn btn-primary w-100">View</button>
        </div>
    </form>
    <div class="table-responsive">
        <table class="table table-hover align-middle saturday-table mb-0">
            <thead>
            <tr><th>Date</th><th>Status</th><th>Notes</th></tr>
            </thead>
            <tbody>
            <?php foreach ($monthlySaturdays as $saturday): ?>
                <?php
                    $assignment = $saturday['assignment'];
                    $holiday = $saturday['holiday'];
                    $isSandwich = $saturday['is_sandwich'];
                ?>
                <tr class="<?= $isSandwich ? 'table-danger' : ($assignment ? '' : 'table-light') ?>">
                    <td>
                        <div class="fw-semibold"><?= e(date('d M Y', strtotime($saturday['date']))) ?></div>
                        <div class="small text-secondary"><?= e(date('l', strtotime($saturday['date']))) ?></div>
                    </td>
                    <td>
                        <?php if ($isSandwich): ?>
                            <span class="badge text-bg-danger">Sandwich Unpaid</span>
                        <?php elseif ($holiday): ?>
                            <span class="badge text-bg-success">National Holiday</span>
                        <?php elseif ($assignment): ?>
                            <span class="badge text-bg-primary">Assigned Working</span>
                        <?php else: ?>
                            <span class="badge badge-soft">Paid Off</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($isSandwich): ?>
                            Deducted as sandwich leave.
                        <?php elseif ($holiday): ?>
                            <?= e($holiday['title']) ?>
                        <?php elseif ($assignment): ?>
                            <?= e($assignment['notes'] ?: 'Assigned Saturday workday') ?>
                        <?php else: ?>
                            No Saturday assignment for this employee.
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$monthlySaturdays): ?>
                <tr><td colspan="3" class="text-secondary">No Saturdays found for this month.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<div class="row g-4">
    <div class="col-xl-6">
        <section class="table-card p-3 mb-4">
            <h2 class="h5 mb-3">Leaves</h2>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr><th>Type</th><th>Dates</th><th>Days</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($leaves as $leave): ?>
                        <?php $leaveDays = (int) ((strtotime($leave['end_date']) - strtotime($leave['start_date'])) / 86400) + 1; ?>
                        <tr>
                            <td><?= e($leave['leave_type']) ?></td>
                            <td><?= e($leave['start_date']) ?> to <?= e($leave['end_date']) ?></td>
                            <td><?= e((string) $leaveDays) ?></td>
                            <td><span class="badge badge-soft"><?= e($leave['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$leaves): ?><tr><td colspan="4" class="text-secondary">No leave records.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="table-card p-3 mb-4">
            <h2 class="h5 mb-3">Warnings</h2>
            <?php foreach ($warnings as $warning): ?>
                <div class="border-bottom pb-2 mb-2">
                    <div class="d-flex justify-content-between gap-2">
                        <strong><?= e($warning['title']) ?></strong>
                        <span class="badge badge-soft"><?= e($warning['status']) ?></span>
                    </div>
                    <div class="small text-secondary"><?= e($warning['issue_type']) ?> on <?= e($warning['issue_date']) ?></div>
                    <div><?= e($warning['description']) ?></div>
                </div>
            <?php endforeach; ?>
            <?php if (!$warnings): ?><div class="text-secondary">No warnings recorded.</div><?php endif; ?>
        </section>

        <section class="table-card p-3 mb-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <h2 class="h5 mb-0">Employee Requests</h2>
                <a class="btn btn-sm btn-outline-primary" href="requests.php">Open Requests</a>
            </div>
            <?php foreach ($employeeRequests as $request): ?>
                <div class="border-bottom pb-2 mb-2">
                    <div class="d-flex justify-content-between gap-2">
                        <strong><?= e($request['subject']) ?></strong>
                        <span class="badge badge-soft"><?= e($request['status']) ?></span>
                    </div>
                    <div class="small text-secondary"><?= e($request['request_type']) ?> · <?= e(date('d M Y H:i', strtotime($request['created_at']))) ?></div>
                    <div><?= e($request['description']) ?></div>
                    <?php if (!empty($request['hr_response'])): ?>
                        <div class="mt-2 small">
                            <span class="fw-semibold">Response:</span>
                            <?= e($request['hr_response']) ?>
                            <?php if (!empty($request['reviewed_by_name'])): ?>
                                <span class="text-secondary"> · <?= e($request['reviewed_by_name']) ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <?php if (!$employeeRequests): ?><div class="text-secondary">No requests recorded.</div><?php endif; ?>
        </section>

        <section class="table-card p-3 mb-4">
            <h2 class="h5 mb-3">Comments</h2>
            <?php foreach ($comments as $comment): ?>
                <div class="border-bottom pb-2 mb-2">
                    <div class="small text-secondary"><?= e($comment['comment_date']) ?> by <?= e($comment['manager_name']) ?></div>
                    <div><?= e($comment['comment_text']) ?></div>
                </div>
            <?php endforeach; ?>
            <?php if (!$comments): ?><div class="text-secondary">No comments recorded.</div><?php endif; ?>
        </section>

        <section class="table-card p-3 mb-4">
            <h2 class="h5 mb-3">Assigned Assets</h2>
            <?php foreach ($assets as $asset): ?>
                <div class="border-bottom pb-2 mb-2">
                    <div class="d-flex justify-content-between gap-2">
                        <strong><?= e($asset['asset_name']) ?></strong>
                        <span class="badge badge-soft"><?= e($asset['asset_status']) ?></span>
                    </div>
                    <div class="small text-secondary"><?= e($asset['asset_tag']) ?> · Assigned <?= e($asset['assigned_date']) ?></div>
                    <div><?= e($asset['condition_notes']) ?></div>
                </div>
            <?php endforeach; ?>
            <?php if (!$assets): ?><div class="text-secondary">No assets assigned.</div><?php endif; ?>
        </section>
    </div>

    <div class="col-xl-6">
        <section class="table-card p-3 mb-4">
            <h2 class="h5 mb-3">Performance</h2>
            <?php foreach ($performanceReviews as $review): ?>
                <div class="border-bottom pb-2 mb-2">
                    <div class="d-flex justify-content-between gap-2">
                        <strong><?= e($review['review_period']) ?></strong>
                        <span class="badge text-bg-primary">Rating <?= e((string) $review['rating']) ?>/5</span>
                    </div>
                    <div class="small text-secondary">Review <?= e($review['review_date']) ?> by <?= e($review['manager_name']) ?> · Increment <?= e($review['increment_date']) ?></div>
                    <div><?= e($review['summary']) ?></div>
                </div>
            <?php endforeach; ?>
            <?php if (!$performanceReviews): ?><div class="text-secondary">No performance reports recorded.</div><?php endif; ?>
        </section>

        <section class="table-card p-3 mb-4">
            <h2 class="h5 mb-3">Appreciations</h2>
            <?php foreach ($appreciations as $appreciation): ?>
                <div class="border-bottom pb-2 mb-2">
                    <strong><?= e($appreciation['title']) ?></strong>
                    <div class="small text-secondary"><?= e($appreciation['appreciation_date']) ?></div>
                    <div><?= e($appreciation['description']) ?></div>
                </div>
            <?php endforeach; ?>
            <?php if (!$appreciations): ?><div class="text-secondary">No appreciations recorded.</div><?php endif; ?>
        </section>

        <section class="table-card p-3 mb-4">
            <h2 class="h5 mb-3">Bonuses</h2>
            <?php foreach ($bonuses as $bonus): ?>
                <div class="border-bottom pb-2 mb-2">
                    <div class="d-flex justify-content-between gap-2">
                        <strong><?= e($bonus['title']) ?></strong>
                        <span class="fw-semibold"><?= e(money($bonus['amount'])) ?></span>
                    </div>
                    <div class="small text-secondary"><?= e($bonus['bonus_date']) ?></div>
                    <div><?= e($bonus['description']) ?></div>
                </div>
            <?php endforeach; ?>
            <?php if (!$bonuses): ?><div class="text-secondary">No bonuses recorded.</div><?php endif; ?>
        </section>

        <section class="table-card p-3">
            <h2 class="h5 mb-3">Monthly Expenses</h2>
            <?php foreach ($monthlyExpenses as $expense): ?>
                <div class="border-bottom pb-2 mb-2">
                    <div class="d-flex justify-content-between gap-2">
                        <strong><?= e($expense['category']) ?></strong>
                        <span><?= e(money($expense['amount'])) ?></span>
                    </div>
                    <div class="small text-secondary"><?= e($expense['month_label']) ?></div>
                    <div><?= e($expense['description']) ?></div>
                </div>
            <?php endforeach; ?>
            <?php if (!$monthlyExpenses): ?><div class="text-secondary">No monthly expenses recorded.</div><?php endif; ?>
        </section>

        <?php if ($canViewProfileSalary): ?>
        <section class="table-card p-3 mt-4 profile-salary-card">
            <h2 class="h5 mb-3">Salary Slips</h2>
            <div class="table-responsive">
                <table class="table align-middle profile-salary-table mb-0">
                    <thead>
                    <tr>
                        <th>Month</th>
                        <th>Gross</th>
                        <th>Extra Dues</th>
                        <th>Leave / Missing Attendance</th>
                        <th>Short Attendance</th>
                        <th>Total Deductions</th>
                        <th>Net Salary</th>
                        <th>Paid</th>
                        <th>Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($salarySlips as $slip): ?>
                        <tr>
                            <td><?= e(date('F Y', strtotime($slip['salary_month']))) ?></td>
                            <td><?= e(money($slip['gross_salary'])) ?></td>
                            <td><?= e(money($slip['extra_dues'] ?? 0)) ?></td>
                            <td><?= e(money($slip['absence_leave_deduction'] ?? $slip['leave_deduction'] ?? 0)) ?></td>
                            <td><?= e(money($slip['short_attendance_deduction'] ?? 0)) ?></td>
                            <td><?= e(money($slip['total_deductions'])) ?></td>
                            <td class="fw-semibold"><?= e(money($slip['net_salary'])) ?></td>
                            <td>
                                <?php if (!empty($slip['paid_at'])): ?>
                                    <span class="badge text-bg-success">Paid</span>
                                    <div class="small text-secondary"><?= e(date('d M Y H:i', strtotime($slip['paid_at']))) ?></div>
                                <?php else: ?>
                                    <span class="badge badge-soft">Pending</span>
                                <?php endif; ?>
                            </td>
                            <td><a class="btn btn-sm btn-outline-primary" href="salary_slips.php?download=<?= e((string) $slip['id']) ?>">Download</a></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$salarySlips): ?><tr><td colspan="9" class="text-secondary">No salary slips found.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <?php endif; ?>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
