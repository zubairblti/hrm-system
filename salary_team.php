<?php
$pageTitle = 'Team Salaries';
require_once __DIR__ . '/config.php';
require_admin();
ensure_salary_schema();

$monthsStmt = db()->query("SELECT DISTINCT salary_month FROM salary_slips ORDER BY salary_month DESC");
$availableMonths = $monthsStmt->fetchAll();
$selectedMonth = $_GET['month'] ?? ($availableMonths[0]['salary_month'] ?? date('Y-m-01'));
$selectedMonth = date('Y-m-01', strtotime($selectedMonth));

$stmt = db()->prepare("
    SELECT
        ss.*,
        e.employee_code,
        e.full_name,
        e.email,
        e.department,
        e.designation,
        COALESCE(NULLIF(ss.insurance, 0), e.insurance, 0) insurance,
        e.status employee_status
    FROM salary_slips ss
    JOIN employees e ON e.id = ss.employee_id
    WHERE ss.salary_month = ?
    ORDER BY e.department, e.full_name
");
$stmt->execute([$selectedMonth]);
$salaryRows = $stmt->fetchAll();

$totals = [
    'basic_salary' => 0,
    'fuel_allowance' => 0,
    'gross_salary' => 0,
    'extra_dues' => 0,
    'absence_leave_deduction' => 0,
    'short_attendance_deduction' => 0,
    'total_deductions' => 0,
    'net_salary' => 0,
    'paid_count' => 0,
    'pending_count' => 0,
];

foreach ($salaryRows as $row) {
    $totals['basic_salary'] += (float) $row['basic_salary'];
    $totals['fuel_allowance'] += (float) $row['fuel_allowance'];
    $totals['gross_salary'] += (float) $row['gross_salary'];
    $totals['extra_dues'] += (float) ($row['extra_dues'] ?? 0);
    $totals['absence_leave_deduction'] += (float) ($row['absence_leave_deduction'] ?? $row['leave_deduction'] ?? 0);
    $totals['short_attendance_deduction'] += (float) ($row['short_attendance_deduction'] ?? 0);
    $totals['total_deductions'] += (float) $row['total_deductions'];
    $totals['net_salary'] += (float) $row['net_salary'];

    if (!empty($row['paid_at'])) {
        $totals['paid_count']++;
    } else {
        $totals['pending_count']++;
    }
}

require_once __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Team Salaries</h1>
        <p class="text-secondary mb-0"><?= e(date('F Y', strtotime($selectedMonth))) ?> salary list for all team members.</p>
    </div>
    <div class="d-flex flex-wrap align-items-end gap-2 salary-page-actions">
        <form method="get">
            <label class="form-label mb-1" for="team_salary_month">Salary Month</label>
            <select id="team_salary_month" name="month" class="form-select" onchange="this.form.submit()" <?= !$availableMonths ? 'disabled' : '' ?>>
                <?php foreach ($availableMonths as $monthRow): ?>
                    <?php $monthValue = date('Y-m', strtotime($monthRow['salary_month'])); ?>
                    <option value="<?= e($monthValue) ?>" <?= date('Y-m', strtotime($selectedMonth)) === $monthValue ? 'selected' : '' ?>>
                        <?= e(date('F Y', strtotime($monthRow['salary_month']))) ?>
                    </option>
                <?php endforeach; ?>
                <?php if (!$availableMonths): ?><option>No salary months</option><?php endif; ?>
            </select>
        </form>
        <a class="btn btn-outline-primary" href="salary.php?month=<?= e(date('Y-m', strtotime($selectedMonth))) ?>">Salary Module</a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4 col-xl-2">
        <section class="metric-card bg-white p-3">
            <div class="text-secondary small">Employees</div>
            <div class="h4 fw-semibold mb-0"><?= e((string) count($salaryRows)) ?></div>
        </section>
    </div>
    <div class="col-md-4 col-xl-2">
        <section class="metric-card bg-white p-3">
            <div class="text-secondary small">Basic Salaries</div>
            <div class="h4 fw-semibold mb-0"><?= e(money($totals['basic_salary'])) ?></div>
        </section>
    </div>
    <div class="col-md-4 col-xl-2">
        <section class="metric-card bg-white p-3">
            <div class="text-secondary small">Salary + Extra Dues</div>
            <div class="h4 fw-semibold mb-0"><?= e(money($totals['gross_salary'])) ?></div>
        </section>
    </div>
    <div class="col-md-4 col-xl-2">
        <section class="metric-card bg-white p-3">
            <div class="text-secondary small">Extra Dues</div>
            <div class="h4 fw-semibold mb-0"><?= e(money($totals['extra_dues'])) ?></div>
        </section>
    </div>
    <div class="col-md-4 col-xl-2">
        <section class="metric-card bg-white p-3">
            <div class="text-secondary small">Leave / Missing</div>
            <div class="h4 fw-semibold mb-0"><?= e(money($totals['absence_leave_deduction'])) ?></div>
        </section>
    </div>
    <div class="col-md-4 col-xl-2">
        <section class="metric-card bg-white p-3">
            <div class="text-secondary small">Short Attendance</div>
            <div class="h4 fw-semibold mb-0"><?= e(money($totals['short_attendance_deduction'])) ?></div>
        </section>
    </div>
    <div class="col-md-4 col-xl-2">
        <section class="metric-card bg-white p-3">
            <div class="text-secondary small">Net Salaries</div>
            <div class="h4 fw-semibold mb-0"><?= e(money($totals['net_salary'])) ?></div>
        </section>
    </div>
    <div class="col-md-4 col-xl-2">
        <section class="metric-card bg-white p-3">
            <div class="text-secondary small">Paid / Pending</div>
            <div class="h4 fw-semibold mb-0"><?= e((string) $totals['paid_count']) ?> / <?= e((string) $totals['pending_count']) ?></div>
        </section>
    </div>
</div>

<section class="table-card p-3">
    <h2 class="h5 mb-3">Monthly Salary List</h2>
    <div class="table-responsive">
        <table class="table table-hover align-middle salary-team-table">
            <thead>
            <tr>
                <th>Employee</th>
                <th>Department</th>
                <th class="text-end">Basic</th>
                <th class="text-end">Gross</th>
                <th class="text-end">Extra Dues</th>
                <th class="text-end">Monthly Tax</th>
                <th class="text-end">Loan</th>
                <th class="text-end">Provident Fund</th>
                <th class="text-end">EOBI</th>
                <th class="text-end">Insurance</th>
                <th class="text-end">Leave / Missing</th>
                <th class="text-end">Short Attendance</th>
                <th class="text-end">Total Deductions</th>
                <th class="text-end">Net Salary</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($salaryRows as $row): ?>
                <tr>
                    <td>
                        <div class="fw-semibold"><?= e($row['full_name']) ?></div>
                        <div class="small text-secondary"><?= e($row['employee_code']) ?> · <?= e($row['email']) ?></div>
                    </td>
                    <td>
                        <div><?= e($row['department']) ?></div>
                        <div class="small text-secondary"><?= e($row['designation']) ?> · <?= e($row['employee_status']) ?></div>
                    </td>
                    <td class="text-end"><?= e(money($row['basic_salary'])) ?></td>
                    <td class="text-end"><?= e(money($row['gross_salary'])) ?></td>
                    <td class="text-end"><?= e(money($row['extra_dues'] ?? 0)) ?></td>
                    <td class="text-end"><?= e(money($row['tax_amount'])) ?></td>
                    <td class="text-end"><?= e(money($row['loan_deduction'])) ?></td>
                    <td class="text-end"><?= e(money($row['provident_fund'])) ?></td>
                    <td class="text-end"><?= e(money($row['eobi_amount'] ?? 0)) ?></td>
                    <td class="text-end"><?= e(money($row['insurance'])) ?></td>
                    <td class="text-end"><?= e(money($row['absence_leave_deduction'] ?? $row['leave_deduction'] ?? 0)) ?></td>
                    <td class="text-end"><?= e(money($row['short_attendance_deduction'] ?? 0)) ?></td>
                    <td class="text-end"><?= e(money($row['total_deductions'])) ?></td>
                    <td class="text-end fw-semibold"><?= e(money($row['net_salary'])) ?></td>
                    <td>
                        <?php if (!empty($row['paid_at'])): ?>
                            <span class="badge text-bg-success">Paid</span>
                            <div class="small text-secondary"><?= e(date('d M Y H:i', strtotime($row['paid_at']))) ?></div>
                        <?php else: ?>
                            <span class="badge badge-soft">Pending</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="salary-team-actions d-flex gap-2">
                            <a class="btn btn-sm btn-outline-primary" href="salary_slips.php?download=<?= e((string) $row['id']) ?>">Download</a>
                            <a class="btn btn-sm btn-outline-secondary" href="salary.php?edit=<?= e((string) $row['id']) ?>">Edit</a>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$salaryRows): ?>
                <tr><td colspan="16" class="text-secondary">No salary slips found for this month.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
