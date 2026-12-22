<?php
$pageTitle = 'Employee Management';
require_once __DIR__ . '/config.php';
require_hr_manager();
ensure_employee_profile_schema();

$currentEmployee = current_employee();
$employees = db()->query("
    SELECT id, employee_code, full_name, department, designation, role, hire_date, leaving_date
    FROM employees
    WHERE " . employee_visibility_sql('employees') . "
    ORDER BY created_at DESC
")->fetchAll();
$selectedEmployeeId = (int) ($_GET['employee_id'] ?? ($employees[0]['id'] ?? 0));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selectedEmployeeId = (int) $_POST['employee_id'];
    $formType = $_POST['form_type'] ?? '';
    $accessStmt = db()->prepare("SELECT id, role FROM employees WHERE id = ?");
    $accessStmt->execute([$selectedEmployeeId]);
    $targetEmployee = $accessStmt->fetch();

    if (!$targetEmployee || !can_access_employee_record($targetEmployee)) {
        redirect('employee_reports.php');
    }

    if ($formType === 'reset_password' && is_admin()) {
        $generatedPassword = generate_employee_password();
        $stmt = db()->prepare("UPDATE employees SET password_hash = ? WHERE id = ?");
        $stmt->execute([
            password_hash($generatedPassword, PASSWORD_DEFAULT),
            $selectedEmployeeId,
        ]);
        notify_employee($selectedEmployeeId, 'Password reset', 'Admin reset your HRM password. Please sign in with the new temporary password.', 'change_password.php');
        redirect('employee_reports.php?employee_id=' . $selectedEmployeeId . '&reset_password=' . urlencode($generatedPassword));
    }

    if ($formType === 'comment') {
        $stmt = db()->prepare("INSERT INTO employee_comments (employee_id, hr_manager_id, comment_date, comment_text) VALUES (?, ?, ?, ?)");
        $stmt->execute([$selectedEmployeeId, $currentEmployee['id'], $_POST['comment_date'], $_POST['comment_text']]);
        notify_employee($selectedEmployeeId, 'Profile comment added', 'A new HR comment has been added to your employee profile.', 'employee_profile.php');
    }

    if ($formType === 'employment_dates') {
        $stmt = db()->prepare("UPDATE employees SET hire_date = ?, leaving_date = ? WHERE id = ?");
        $stmt->execute([
            $_POST['hire_date'],
            $_POST['leaving_date'] ?: null,
            $selectedEmployeeId,
        ]);
        notify_employee($selectedEmployeeId, 'Employment dates updated', 'Your joining or leaving date has been updated.', 'employee_profile.php');
    }

    if ($formType === 'warning') {
        $stmt = db()->prepare("
            INSERT INTO employee_warnings (employee_id, hr_manager_id, issue_type, title, issue_date, description, status)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $selectedEmployeeId,
            $currentEmployee['id'],
            $_POST['issue_type'],
            $_POST['title'],
            $_POST['issue_date'],
            $_POST['description'] ?: null,
            $_POST['status'],
        ]);
        notify_employee($selectedEmployeeId, $_POST['issue_type'] . ' added', $_POST['title'] . ' has been added to your profile.', 'employee_profile.php');
    }

    if ($formType === 'asset') {
        $stmt = db()->prepare("
            INSERT INTO employee_assets (employee_id, asset_name, asset_tag, assigned_date, return_date, asset_status, condition_notes)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $selectedEmployeeId,
            $_POST['asset_name'],
            $_POST['asset_tag'] ?: null,
            $_POST['assigned_date'],
            $_POST['return_date'] ?: null,
            $_POST['asset_status'],
            $_POST['condition_notes'] ?: null,
        ]);
        notify_employee($selectedEmployeeId, 'Asset updated', $_POST['asset_name'] . ' has been added or updated on your profile.', 'employee_profile.php');
    }

    if ($formType === 'performance') {
        $stmt = db()->prepare("
            INSERT INTO employee_performance_reviews (employee_id, hr_manager_id, review_period, review_date, rating, increment_date, summary)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $selectedEmployeeId,
            $currentEmployee['id'],
            $_POST['review_period'],
            $_POST['review_date'],
            $_POST['rating'],
            $_POST['increment_date'] ?: null,
            $_POST['summary'] ?: null,
        ]);
        notify_employee($selectedEmployeeId, 'Performance review added', 'A performance review has been added to your profile.', 'employee_profile.php');
    }

    if ($formType === 'monthly_expense') {
        $stmt = db()->prepare("
            INSERT INTO employee_monthly_expenses (employee_id, expense_month, category, amount, description)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $selectedEmployeeId,
            $_POST['expense_month'] . '-01',
            $_POST['category'],
            $_POST['amount'],
            $_POST['description'] ?: null,
        ]);
        notify_employee($selectedEmployeeId, 'Monthly expense added', 'A monthly expense has been added to your profile.', 'employee_profile.php');
    }

    if ($formType === 'appreciation') {
        $stmt = db()->prepare("
            INSERT INTO employee_appreciations (employee_id, hr_manager_id, appreciation_date, title, description)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $selectedEmployeeId,
            $currentEmployee['id'],
            $_POST['appreciation_date'],
            $_POST['title'],
            $_POST['description'] ?: null,
        ]);
        notify_employee($selectedEmployeeId, 'Appreciation added', $_POST['title'] . ' has been added to your profile.', 'employee_profile.php');
    }

    if ($formType === 'bonus') {
        $stmt = db()->prepare("
            INSERT INTO employee_bonuses (employee_id, hr_manager_id, bonus_date, title, amount, description)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $selectedEmployeeId,
            $currentEmployee['id'],
            $_POST['bonus_date'],
            $_POST['title'],
            $_POST['amount'],
            $_POST['description'] ?: null,
        ]);
        notify_employee($selectedEmployeeId, 'Bonus added', $_POST['title'] . ' has been added to your profile.', 'employee_profile.php');
    }

    redirect('employee_reports.php?employee_id=' . $selectedEmployeeId);
}

$selectedEmployee = null;
foreach ($employees as $employee) {
    if ((int) $employee['id'] === $selectedEmployeeId) {
        $selectedEmployee = $employee;
        break;
    }
}

if (!$selectedEmployee && $selectedEmployeeId !== 0) {
    redirect('employee_reports.php');
}

if ($selectedEmployee && !can_access_employee_record($selectedEmployee)) {
    redirect('employee_reports.php');
}

require_once __DIR__ . '/includes/header.php';

$commentsStmt = db()->prepare("
    SELECT ec.*, hr.full_name manager_name
    FROM employee_comments ec
    JOIN employees hr ON hr.id = ec.hr_manager_id
    WHERE ec.employee_id = ?
    ORDER BY ec.comment_date DESC, ec.created_at DESC
");
$commentsStmt->execute([$selectedEmployeeId]);
$comments = $commentsStmt->fetchAll();

$warningsStmt = db()->prepare("
    SELECT ew.*, hr.full_name manager_name
    FROM employee_warnings ew
    JOIN employees hr ON hr.id = ew.hr_manager_id
    WHERE ew.employee_id = ?
    ORDER BY ew.issue_date DESC, ew.created_at DESC
");
$warningsStmt->execute([$selectedEmployeeId]);
$warnings = $warningsStmt->fetchAll();

$assetsStmt = db()->prepare("SELECT * FROM employee_assets WHERE employee_id = ? ORDER BY assigned_date DESC, created_at DESC");
$assetsStmt->execute([$selectedEmployeeId]);
$assets = $assetsStmt->fetchAll();

$performanceStmt = db()->prepare("
    SELECT epr.*, hr.full_name manager_name
    FROM employee_performance_reviews epr
    JOIN employees hr ON hr.id = epr.hr_manager_id
    WHERE epr.employee_id = ?
    ORDER BY epr.review_date DESC, epr.created_at DESC
");
$performanceStmt->execute([$selectedEmployeeId]);
$performanceReviews = $performanceStmt->fetchAll();

$expensesStmt = db()->prepare("
    SELECT *, DATE_FORMAT(expense_month, '%Y-%m') month_label
    FROM employee_monthly_expenses
    WHERE employee_id = ?
    ORDER BY expense_month DESC, created_at DESC
");
$expensesStmt->execute([$selectedEmployeeId]);
$monthlyExpenses = $expensesStmt->fetchAll();

$expenseTotalStmt = db()->prepare("SELECT COALESCE(SUM(amount), 0) total FROM employee_monthly_expenses WHERE employee_id = ?");
$expenseTotalStmt->execute([$selectedEmployeeId]);
$employeeExpenseTotal = $expenseTotalStmt->fetch()['total'] ?? 0;

$appreciationsStmt = db()->prepare("
    SELECT ea.*, hr.full_name manager_name
    FROM employee_appreciations ea
    JOIN employees hr ON hr.id = ea.hr_manager_id
    WHERE ea.employee_id = ?
    ORDER BY ea.appreciation_date DESC, ea.created_at DESC
");
$appreciationsStmt->execute([$selectedEmployeeId]);
$appreciations = $appreciationsStmt->fetchAll();

$bonusesStmt = db()->prepare("
    SELECT eb.*, hr.full_name manager_name
    FROM employee_bonuses eb
    JOIN employees hr ON hr.id = eb.hr_manager_id
    WHERE eb.employee_id = ?
    ORDER BY eb.bonus_date DESC, eb.created_at DESC
");
$bonusesStmt->execute([$selectedEmployeeId]);
$bonuses = $bonusesStmt->fetchAll();
?>
<header class="reports-hero mb-4">
    <div class="reports-eyebrow">People workspace</div>
    <h1>Employee management</h1>
    <p>Choose an employee, add a record, and review their history in one place.</p>
</header>

<section class="reports-picker mb-4" aria-labelledby="reports-picker-title">
    <div class="reports-section-heading">
        <div>
            <div class="reports-eyebrow">01 / Select</div>
            <h2 id="reports-picker-title">Choose an employee</h2>
        </div>
        <a class="btn btn-outline-primary btn-sm" href="employee_records.php">Browse all employees</a>
    </div>
    <div class="reports-people-grid">
        <?php foreach ($employees as $employee): ?>
            <?php $isSelected = (int) $employee['id'] === $selectedEmployeeId; ?>
            <a class="reports-person <?= $isSelected ? 'is-selected' : '' ?>" href="employee_reports.php?employee_id=<?= e((string) $employee['id']) ?>" <?= $isSelected ? 'aria-current="true"' : '' ?>>
                <span class="reports-person-avatar"><?= e(strtoupper(substr($employee['full_name'], 0, 1))) ?></span>
                <span class="reports-person-copy"><strong><?= e($employee['full_name']) ?></strong><small><?= e($employee['employee_code']) ?> · <?= e($employee['department']) ?></small><small><?= e($employee['designation']) ?></small></span>
                <span class="reports-person-arrow" aria-hidden="true">→</span>
            </a>
        <?php endforeach; ?>
        <?php if (!$employees): ?><p class="text-secondary mb-0">No employees found.</p><?php endif; ?>
    </div>
</section>

<?php if ($selectedEmployee): ?>
    <?php if (is_admin() && !empty($_GET['reset_password'])): ?>
        <div class="alert alert-success">
            Temporary password for <?= e($selectedEmployee['full_name']) ?>:
            <strong><?= e($_GET['reset_password']) ?></strong>
        </div>
    <?php endif; ?>

<section class="reports-profile mb-4">
        <div class="reports-profile-top">
            <div>
                <div class="reports-eyebrow">02 / Employee overview</div>
                <h2><?= e($selectedEmployee['full_name']) ?></h2>
                <p><?= e($selectedEmployee['employee_code']) ?> · <?= e($selectedEmployee['department']) ?> · <?= e($selectedEmployee['designation']) ?></p>
            </div>
            <a class="btn btn-light" href="employee_profile.php?employee_id=<?= e((string) $selectedEmployeeId) ?>">View full profile</a>
        </div>
        <div class="row g-3 reports-profile-details">
            <div class="col-md-3"><span class="text-secondary small">Role</span><div class="fw-semibold"><?= e($selectedEmployee['role'] ?? 'Employee') ?></div></div>
            <div class="col-md-3"><span class="text-secondary small">Recorded Expenses</span><div class="fw-semibold"><?= e(money($employeeExpenseTotal)) ?></div></div>
            <div class="col-md-3"><span class="text-secondary small">Joining Date</span><div class="fw-semibold"><?= e($selectedEmployee['hire_date']) ?></div></div>
            <div class="col-md-3"><span class="text-secondary small">Leaving Date</span><div class="fw-semibold"><?= e($selectedEmployee['leaving_date'] ?: 'Still employed') ?></div></div>
        </div>
    </section>

<div class="reports-section-heading mb-3">
    <div><div class="reports-eyebrow">03 / Workspace</div><h2>Records & actions</h2></div>
</div>
<ul class="nav nav-pills reports-tabs mb-4" id="reportsTabs" role="tablist">
    <li class="nav-item" role="presentation"><button class="nav-link active" id="reports-add-tab" data-bs-toggle="pill" data-bs-target="#reports-add" type="button" role="tab" aria-controls="reports-add" aria-selected="true">Add records</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link" id="reports-history-tab" data-bs-toggle="pill" data-bs-target="#reports-history" type="button" role="tab" aria-controls="reports-history" aria-selected="false">Record history</button></li>
</ul>
<div class="tab-content">
<div class="tab-pane fade show active" id="reports-add" role="tabpanel" aria-labelledby="reports-add-tab" tabindex="0">
<div class="row g-4 reports-action-grid">
    <div class="col-xl-6">
        <?php if (is_admin()): ?>
            <section class="form-card p-3 mb-4 reports-form-card">
                <h2 class="h5 mb-3">Reset Password</h2>
                <form method="post">
                    <input type="hidden" name="form_type" value="reset_password">
                    <input type="hidden" name="employee_id" value="<?= e((string) $selectedEmployeeId) ?>">
                    <button class="btn btn-outline-primary w-100">Generate Temporary Password</button>
                </form>
            </section>
        <?php endif; ?>

        <section class="form-card p-3 mb-4 reports-form-card">
            <h2 class="h5 mb-3">Employment Dates</h2>
            <form method="post" class="row g-3">
                <input type="hidden" name="form_type" value="employment_dates">
                <input type="hidden" name="employee_id" value="<?= e((string) $selectedEmployeeId) ?>">
                <div class="col-md-6">
                    <label class="form-label">Joining Date</label>
                    <input type="date" name="hire_date" class="form-control" value="<?= e($selectedEmployee['hire_date'] ?? date('Y-m-d')) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Leaving Date</label>
                    <input type="date" name="leaving_date" class="form-control" value="<?= e($selectedEmployee['leaving_date'] ?? '') ?>">
                </div>
                <div class="col-12"><button class="btn btn-primary w-100">Save Dates</button></div>
            </form>
        </section>

        <section class="form-card p-3 mb-4">
            <h2 class="h5 mb-3">Post Comment</h2>
            <form method="post" class="row g-3">
                <input type="hidden" name="form_type" value="comment">
                <input type="hidden" name="employee_id" value="<?= e((string) $selectedEmployeeId) ?>">
                <div class="col-12">
                    <label class="form-label">Date</label>
                    <input type="date" name="comment_date" class="form-control" value="<?= e(date('Y-m-d')) ?>" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Comment</label>
                    <textarea name="comment_text" class="form-control" rows="3" required></textarea>
                </div>
                <div class="col-12"><button class="btn btn-primary w-100">Save Comment</button></div>
            </form>
        </section>

        <section class="form-card p-3 mb-4">
            <h2 class="h5 mb-3">Warnings / Issues</h2>
            <form method="post" class="row g-3">
                <input type="hidden" name="form_type" value="warning">
                <input type="hidden" name="employee_id" value="<?= e((string) $selectedEmployeeId) ?>">
                <div class="col-md-6">
                    <label class="form-label">Type</label>
                    <select name="issue_type" class="form-select"><option>Warning</option><option>Issue</option></select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Date</label>
                    <input type="date" name="issue_date" class="form-control" value="<?= e(date('Y-m-d')) ?>" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Title</label>
                    <input name="title" class="form-control" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="3"></textarea>
                </div>
                <div class="col-12">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select"><option>Open</option><option>Resolved</option></select>
                </div>
                <div class="col-12"><button class="btn btn-primary w-100">Save Warning / Issue</button></div>
            </form>
        </section>

        <section class="form-card p-3">
            <h2 class="h5 mb-3">Company Asset Assignment</h2>
            <form method="post" class="row g-3">
                <input type="hidden" name="form_type" value="asset">
                <input type="hidden" name="employee_id" value="<?= e((string) $selectedEmployeeId) ?>">
                <div class="col-md-6">
                    <label class="form-label">Asset Name</label>
                    <input name="asset_name" class="form-control" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Asset Tag</label>
                    <input name="asset_tag" class="form-control">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Assigned Date</label>
                    <input type="date" name="assigned_date" class="form-control" value="<?= e(date('Y-m-d')) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Return Date</label>
                    <input type="date" name="return_date" class="form-control">
                </div>
                <div class="col-12">
                    <label class="form-label">Status</label>
                    <select name="asset_status" class="form-select"><option>Assigned</option><option>Returned</option><option>Lost</option><option>Damaged</option></select>
                </div>
                <div class="col-12">
                    <label class="form-label">Condition Notes</label>
                    <textarea name="condition_notes" class="form-control" rows="3"></textarea>
                </div>
                <div class="col-12"><button class="btn btn-primary w-100">Save Asset</button></div>
            </form>
        </section>
    </div>

    <div class="col-xl-6">
        <section class="form-card p-3 mb-4">
            <h2 class="h5 mb-3">Performance Report</h2>
            <form method="post" class="row g-3">
                <input type="hidden" name="form_type" value="performance">
                <input type="hidden" name="employee_id" value="<?= e((string) $selectedEmployeeId) ?>">
                <div class="col-md-6">
                    <label class="form-label">Review Period</label>
                    <input name="review_period" class="form-control" placeholder="May 2026" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Review Date</label>
                    <input type="date" name="review_date" class="form-control" value="<?= e(date('Y-m-d')) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Rating</label>
                    <select name="rating" class="form-select">
                        <option value="5">5 - Excellent</option>
                        <option value="4">4 - Good</option>
                        <option value="3">3 - Average</option>
                        <option value="2">2 - Needs Improvement</option>
                        <option value="1">1 - Poor</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Increment Date</label>
                    <input type="date" name="increment_date" class="form-control">
                </div>
                <div class="col-12">
                    <label class="form-label">Performance Summary</label>
                    <textarea name="summary" class="form-control" rows="4"></textarea>
                </div>
                <div class="col-12"><button class="btn btn-primary w-100">Save Performance</button></div>
            </form>
        </section>

        <section class="form-card p-3">
            <h2 class="h5 mb-3">Per Employee Monthly Expense</h2>
            <form method="post" class="row g-3">
                <input type="hidden" name="form_type" value="monthly_expense">
                <input type="hidden" name="employee_id" value="<?= e((string) $selectedEmployeeId) ?>">
                <div class="col-md-6">
                    <label class="form-label">Month</label>
                    <input type="month" name="expense_month" class="form-control" value="<?= e(date('Y-m')) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Amount</label>
                    <input type="number" step="0.01" name="amount" class="form-control" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Category</label>
                    <input name="category" class="form-control" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="3"></textarea>
                </div>
                <div class="col-12"><button class="btn btn-primary w-100">Save Monthly Expense</button></div>
            </form>
        </section>

        <section class="form-card p-3 mt-4">
            <h2 class="h5 mb-3">Appreciation</h2>
            <form method="post" class="row g-3">
                <input type="hidden" name="form_type" value="appreciation">
                <input type="hidden" name="employee_id" value="<?= e((string) $selectedEmployeeId) ?>">
                <div class="col-12">
                    <label class="form-label">Date</label>
                    <input type="date" name="appreciation_date" class="form-control" value="<?= e(date('Y-m-d')) ?>" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Title</label>
                    <input name="title" class="form-control" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="3"></textarea>
                </div>
                <div class="col-12"><button class="btn btn-primary w-100">Save Appreciation</button></div>
            </form>
        </section>

        <section class="form-card p-3 mt-4">
            <h2 class="h5 mb-3">Bonus</h2>
            <form method="post" class="row g-3">
                <input type="hidden" name="form_type" value="bonus">
                <input type="hidden" name="employee_id" value="<?= e((string) $selectedEmployeeId) ?>">
                <div class="col-md-6">
                    <label class="form-label">Date</label>
                    <input type="date" name="bonus_date" class="form-control" value="<?= e(date('Y-m-d')) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Amount</label>
                    <input type="number" step="0.01" name="amount" class="form-control" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Title</label>
                    <input name="title" class="form-control" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="3"></textarea>
                </div>
                <div class="col-12"><button class="btn btn-primary w-100">Save Bonus</button></div>
            </form>
        </section>
    </div>
</div>
</div>
<div class="tab-pane fade" id="reports-history" role="tabpanel" aria-labelledby="reports-history-tab" tabindex="0">
<div class="row g-4 reports-history-grid">
    <div class="col-xl-6">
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
            <h2 class="h5 mb-3">Warnings / Issues</h2>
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
            <?php if (!$warnings): ?><div class="text-secondary">No warnings or issues recorded.</div><?php endif; ?>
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

        <section class="table-card p-3 mb-4">
            <h2 class="h5 mb-3">Performance</h2>
            <?php foreach ($performanceReviews as $review): ?>
                <div class="border-bottom pb-2 mb-2">
                    <div class="d-flex justify-content-between gap-2">
                        <strong><?= e($review['review_period']) ?></strong>
                        <span class="badge text-bg-primary">Rating <?= e((string) $review['rating']) ?>/5</span>
                    </div>
                    <div class="small text-secondary">Review <?= e($review['review_date']) ?> · Increment <?= e($review['increment_date']) ?></div>
                    <div><?= e($review['summary']) ?></div>
                </div>
            <?php endforeach; ?>
            <?php if (!$performanceReviews): ?><div class="text-secondary">No performance reports recorded.</div><?php endif; ?>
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

        <section class="table-card p-3 mt-4">
            <h2 class="h5 mb-3">Appreciations</h2>
            <?php foreach ($appreciations as $appreciation): ?>
                <div class="border-bottom pb-2 mb-2">
                    <strong><?= e($appreciation['title']) ?></strong>
                    <div class="small text-secondary"><?= e($appreciation['appreciation_date']) ?> by <?= e($appreciation['manager_name']) ?></div>
                    <div><?= e($appreciation['description']) ?></div>
                </div>
            <?php endforeach; ?>
            <?php if (!$appreciations): ?><div class="text-secondary">No appreciations recorded.</div><?php endif; ?>
        </section>

        <section class="table-card p-3 mt-4">
            <h2 class="h5 mb-3">Bonuses</h2>
            <?php foreach ($bonuses as $bonus): ?>
                <div class="border-bottom pb-2 mb-2">
                    <div class="d-flex justify-content-between gap-2">
                        <strong><?= e($bonus['title']) ?></strong>
                        <span><?= e(money($bonus['amount'])) ?></span>
                    </div>
                    <div class="small text-secondary"><?= e($bonus['bonus_date']) ?> by <?= e($bonus['manager_name']) ?></div>
                    <div><?= e($bonus['description']) ?></div>
                </div>
            <?php endforeach; ?>
            <?php if (!$bonuses): ?><div class="text-secondary">No bonuses recorded.</div><?php endif; ?>
        </section>
    </div>
</div>
</div>
</div>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
