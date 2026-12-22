<?php
$pageTitle = 'Salary Slips';
require_once __DIR__ . '/config.php';
require_login();
ensure_salary_schema();

$currentEmployee = current_employee();
$canManageSalaries = is_admin();
$message = '';
$error = '';

function salary_slips_slip_html(array $slip): string
{
    $month = date('F Y', strtotime($slip['salary_month']));
    $absenceLeaveDeduction = (float) ($slip['absence_leave_deduction'] ?? $slip['leave_deduction'] ?? 0);
    $shortAttendanceDeduction = (float) ($slip['short_attendance_deduction'] ?? 0);

    return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Salary Slip - ' . e($month) . '</title><style>
        :root{--navy:#12263f;--blue:#2463c5;--line:#dce5f0;--muted:#63758b;--green:#087443;--red:#a34b36}*{box-sizing:border-box}body{margin:0;background:#f2f5f9;color:var(--navy);font-family:Arial,Helvetica,sans-serif}.sheet{max-width:920px;margin:32px auto;background:#fff;border:1px solid var(--line);box-shadow:0 10px 30px rgba(18,38,63,.12)}.header{padding:28px 34px;background:linear-gradient(135deg,var(--navy),#234a79);color:#fff;display:flex;justify-content:space-between;gap:20px;align-items:flex-start}.brand{font-size:24px;font-weight:700;letter-spacing:.3px}.subtitle{margin-top:6px;color:#cbd9ea;font-size:13px}.period{text-align:right;font-size:13px;color:#d9e7f7}.period strong{display:block;color:#fff;font-size:20px;margin-top:5px}.employee{margin:24px 34px 18px;padding:16px 18px;border:1px solid var(--line);border-radius:8px;background:#f8fafc;display:grid;grid-template-columns:2fr 1fr 1fr;gap:16px}.label{display:block;color:var(--muted);font-size:11px;text-transform:uppercase;letter-spacing:.06em;margin-bottom:5px}.value{font-size:14px;font-weight:700}.content{padding:0 34px 28px}.columns{display:grid;grid-template-columns:1fr 1fr;gap:18px}.section{border:1px solid var(--line);border-radius:8px;overflow:hidden}.section h2{margin:0;padding:12px 15px;background:#eef4fb;font-size:14px;color:#234a79}.row{display:flex;justify-content:space-between;gap:18px;padding:11px 15px;border-top:1px solid #edf1f5;font-size:13px}.row span:last-child{font-weight:600;text-align:right;white-space:nowrap}.row.total{background:#f7f9fc;font-weight:700}.deductions .row span:last-child{color:var(--red)}.summary{margin-top:20px;padding:18px 20px;border-radius:9px;background:linear-gradient(135deg,#eaf8f0,#f7fffa);border:1px solid #b9e2c9;display:flex;justify-content:space-between;align-items:center}.summary small{display:block;color:#397257;text-transform:uppercase;letter-spacing:.07em;font-weight:700}.summary strong{font-size:25px;color:var(--green)}.footer{padding:16px 34px;border-top:1px solid var(--line);color:var(--muted);font-size:11px;display:flex;justify-content:space-between}@media(max-width:700px){.sheet{margin:0;border:0}.header,.employee,.content,.footer{padding-left:18px;padding-right:18px}.header,.footer{display:block}.period{text-align:left;margin-top:16px}.employee,.columns{grid-template-columns:1fr}.summary{display:block}.summary strong{display:block;margin-top:8px}}
    </style></head><body><main class="sheet"><header class="header"><div><div class="brand">HRM System</div><div class="subtitle">Official Employee Salary Statement</div></div><div class="period">Salary Period<strong>' . e($month) . '</strong></div></header><section class="employee"><div><span class="label">Employee</span><span class="value">' . e($slip['full_name']) . ' (' . e($slip['employee_code']) . ')</span></div><div><span class="label">Department</span><span class="value">' . e($slip['department']) . '</span></div><div><span class="label">Designation</span><span class="value">' . e($slip['designation']) . '</span></div></section><section class="content"><div class="columns"><div class="section"><h2>Earnings</h2><div class="row"><span>Basic Salary</span><span>' . e(money($slip['basic_salary'])) . '</span></div><div class="row"><span>Fuel Allowance</span><span>' . e(money($slip['fuel_allowance'])) . '</span></div><div class="row"><span>Extra Dues</span><span>' . e(money($slip['extra_dues'] ?? 0)) . '</span></div><div class="row total"><span>Gross Salary</span><span>' . e(money($slip['gross_salary'])) . '</span></div></div><div class="section deductions"><h2>Deductions</h2><div class="row"><span>Monthly Tax</span><span>' . e(money($slip['tax_amount'])) . '</span></div><div class="row"><span>Loan Deduction</span><span>' . e(money($slip['loan_deduction'])) . '</span></div><div class="row"><span>Leave / Missing Attendance</span><span>' . e(money($absenceLeaveDeduction)) . '</span></div><div class="row"><span>Short Attendance</span><span>' . e(money($shortAttendanceDeduction)) . '</span></div><div class="row"><span>Provident Fund</span><span>' . e(money($slip['provident_fund'])) . '</span></div><div class="row"><span>EOBI</span><span>' . e(money($slip['eobi_amount'])) . '</span></div><div class="row"><span>Insurance</span><span>' . e(money($slip['insurance'])) . '</span></div><div class="row total"><span>Total Deductions</span><span>' . e(money($slip['total_deductions'])) . '</span></div></div></div><div class="summary"><div><small>Net Payable Salary</small><div>Amount payable for this salary period</div></div><strong>' . e(money($slip['net_salary'])) . '</strong></div></section><footer class="footer"><span>Generated by HRM System</span><span>This is a computer-generated salary statement.</span></footer></main></body></html>';
}

function fetch_salary_slips_slip(int $slipId): ?array
{
    $stmt = db()->prepare("
        SELECT ss.*, COALESCE(NULLIF(ss.insurance, 0), e.insurance, 0) insurance,
               e.employee_code, e.full_name, e.email, e.department, e.designation
        FROM salary_slips ss
        JOIN employees e ON e.id = ss.employee_id
        WHERE ss.id = ?
    ");
    $stmt->execute([$slipId]);
    $slip = $stmt->fetch();

    if (!$slip) {
        return null;
    }

    if (!is_admin() && (int) $slip['employee_id'] !== (int) current_employee()['id']) {
        return null;
    }

    return $slip;
}

if (isset($_GET['download'])) {
    $slip = fetch_salary_slips_slip((int) $_GET['download']);

    if (!$slip) {
        http_response_code(404);
        exit('Salary slip not found.');
    }

    $fileName = 'salary-slip-' . $slip['employee_code'] . '-' . date('Y-m', strtotime($slip['salary_month'])) . '.html';
    header('Content-Type: text/html; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
    echo '<!doctype html><html><head><meta charset="utf-8"><title>' . e($fileName) . '</title></head><body>';
    echo salary_slips_slip_html($slip);
    echo '</body></html>';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManageSalaries) {
    $formType = $_POST['form_type'] ?? '';

    if ($formType === 'email') {
        $slip = fetch_salary_slips_slip((int) $_POST['slip_id']);

        if ($slip) {
            $subject = 'Salary Slip - ' . date('F Y', strtotime($slip['salary_month']));
            $html = salary_slips_slip_html($slip);
            $headers = app_mail_headers('text/html; charset=UTF-8');

            if (hrm_send_mail($slip['email'], $subject, $html, $headers)) {
                $stmt = db()->prepare("UPDATE salary_slips SET emailed_at = NOW() WHERE id = ?");
                $stmt->execute([$slip['id']]);
                notify_employee(
                    (int) $slip['employee_id'],
                    'Salary slip emailed',
                    'Your salary slip for ' . date('F Y', strtotime($slip['salary_month'])) . ' was emailed.',
                    'employee_profile.php'
                );
                redirect('salary_slips.php?month=' . date('Y-m', strtotime($slip['salary_month'])) . '&email_sent=1');
            }

            redirect('salary_slips.php?month=' . date('Y-m', strtotime($slip['salary_month'])) . '&email_failed=1');
        }
    }

    if ($formType === 'mark_paid') {
        $slip = fetch_salary_slips_slip((int) $_POST['slip_id']);

        if ($slip) {
            $stmt = db()->prepare("UPDATE salary_slips SET paid_at = NOW(), paid_by = ? WHERE id = ?");
            $stmt->execute([(int) $currentEmployee['id'], (int) $slip['id']]);
            notify_employee(
                (int) $slip['employee_id'],
                'Salary paid',
                'Your salary for ' . date('F Y', strtotime($slip['salary_month'])) . ' has been marked as paid. Net salary: ' . money((float) $slip['net_salary']) . '.',
                'salary_slips.php?month=' . date('Y-m', strtotime($slip['salary_month']))
            );
            redirect('salary_slips.php?month=' . date('Y-m', strtotime($slip['salary_month'])) . '&salary_paid=1');
        }
    }

    if ($formType === 'delete_slip') {
        $slip = fetch_salary_slips_slip((int) $_POST['slip_id']);

        if ($slip) {
            $deleteStmt = db()->prepare("DELETE FROM salary_slips WHERE id = ?");
            $deleteStmt->execute([$slip['id']]);
            notify_employee(
                (int) $slip['employee_id'],
                'Salary slip deleted',
                'Your salary slip for ' . date('F Y', strtotime($slip['salary_month'])) . ' has been deleted.',
                'employee_profile.php'
            );
            redirect('salary_slips.php?month=' . date('Y-m', strtotime($slip['salary_month'])) . '&salary_deleted=1');
        }
    }

    redirect('salary_slips.php');
}

if (isset($_GET['email_sent'])) {
    $message = 'Salary slip email sent.';
}

if (isset($_GET['email_failed'])) {
    $error = 'Email could not be sent. Configure SMTP/mail settings on this server.';
}

if (isset($_GET['salary_deleted'])) {
    $message = 'Salary slip deleted.';
}

if (isset($_GET['salary_paid'])) {
    $message = 'Salary marked as paid and email sent to the employee.';
}

$monthsStmt = $canManageSalaries
    ? db()->query("SELECT DISTINCT salary_month FROM salary_slips ORDER BY salary_month DESC")
    : null;

if ($canManageSalaries) {
    $availableMonths = $monthsStmt->fetchAll();
} else {
    $monthsStmt = db()->prepare("SELECT DISTINCT salary_month FROM salary_slips WHERE employee_id = ? ORDER BY salary_month DESC");
    $monthsStmt->execute([$currentEmployee['id']]);
    $availableMonths = $monthsStmt->fetchAll();
}

$selectedMonth = $_GET['month'] ?? ($availableMonths[0]['salary_month'] ?? date('Y-m-01'));
$selectedMonth = date('Y-m-01', strtotime($selectedMonth));

if ($canManageSalaries) {
    $stmt = db()->prepare("
        SELECT ss.*, COALESCE(NULLIF(ss.insurance, 0), e.insurance, 0) insurance,
               e.employee_code, e.full_name, e.email, e.department, e.designation
        FROM salary_slips ss
        JOIN employees e ON e.id = ss.employee_id
        WHERE ss.salary_month = ?
        ORDER BY e.full_name
    ");
    $stmt->execute([$selectedMonth]);
} else {
    $stmt = db()->prepare("
        SELECT ss.*, COALESCE(NULLIF(ss.insurance, 0), e.insurance, 0) insurance,
               e.employee_code, e.full_name, e.email, e.department, e.designation
        FROM salary_slips ss
        JOIN employees e ON e.id = ss.employee_id
        WHERE ss.employee_id = ? AND ss.salary_month = ?
        ORDER BY ss.salary_month DESC
    ");
    $stmt->execute([$currentEmployee['id'], $selectedMonth]);
}
$slips = $stmt->fetchAll();

$salaryTotals = [
    'basic_salary' => 0,
    'gross_salary' => 0,
    'extra_dues' => 0,
    'absence_leave_deduction' => 0,
    'short_attendance_deduction' => 0,
    'leave_deduction' => 0,
    'total_deductions' => 0,
    'net_salary' => 0,
];
foreach ($slips as $slip) {
    $salaryTotals['basic_salary'] += (float) $slip['basic_salary'];
    $salaryTotals['gross_salary'] += (float) $slip['gross_salary'];
    $salaryTotals['extra_dues'] += (float) ($slip['extra_dues'] ?? 0);
    $salaryTotals['absence_leave_deduction'] += (float) ($slip['absence_leave_deduction'] ?? $slip['leave_deduction'] ?? 0);
    $salaryTotals['short_attendance_deduction'] += (float) ($slip['short_attendance_deduction'] ?? 0);
    $salaryTotals['leave_deduction'] += (float) ($slip['leave_deduction'] ?? 0);
    $salaryTotals['total_deductions'] += (float) $slip['total_deductions'];
    $salaryTotals['net_salary'] += (float) $slip['net_salary'];
}

require_once __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1"><?= $canManageSalaries ? 'Salary Slips' : 'My Salary Slips' ?></h1>
        <p class="text-secondary mb-0"><?= e(date('F Y', strtotime($selectedMonth))) ?> salary slip records.</p>
    </div>
    <div class="d-flex flex-wrap align-items-end gap-2 salary-page-actions">
        <form method="get">
            <label class="form-label mb-1" for="salary_slip_month">Salary Month</label>
            <select id="salary_slip_month" name="month" class="form-select" onchange="this.form.submit()" <?= !$availableMonths ? 'disabled' : '' ?>>
                <?php foreach ($availableMonths as $monthRow): ?>
                    <?php $monthValue = date('Y-m', strtotime($monthRow['salary_month'])); ?>
                    <option value="<?= e($monthValue) ?>" <?= date('Y-m', strtotime($selectedMonth)) === $monthValue ? 'selected' : '' ?>>
                        <?= e(date('F Y', strtotime($monthRow['salary_month']))) ?>
                    </option>
                <?php endforeach; ?>
                <?php if (!$availableMonths): ?><option>No salary months</option><?php endif; ?>
            </select>
        </form>
        <?php if ($canManageSalaries): ?>
            <a class="btn btn-primary" href="salary.php?month=<?= e(date('Y-m', strtotime($selectedMonth))) ?>">Generate Salary</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($message): ?><div class="alert alert-success"><?= e($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

<?php if ($canManageSalaries): ?>
    <div class="row g-3 mb-4">
        <div class="col-md-4 col-xl-2"><section class="metric-card bg-white p-3"><div class="text-secondary small">Basic Salaries</div><div class="h4 fw-semibold mb-0"><?= e(money($salaryTotals['basic_salary'])) ?></div></section></div>
        <div class="col-md-4 col-xl-2"><section class="metric-card bg-white p-3"><div class="text-secondary small">Gross Salaries</div><div class="h4 fw-semibold mb-0"><?= e(money($salaryTotals['gross_salary'])) ?></div></section></div>
        <div class="col-md-4 col-xl-2"><section class="metric-card bg-white p-3"><div class="text-secondary small">Extra Dues</div><div class="h4 fw-semibold mb-0"><?= e(money($salaryTotals['extra_dues'])) ?></div></section></div>
        <div class="col-md-4 col-xl-2"><section class="metric-card bg-white p-3"><div class="text-secondary small">Leave / Missing Attendance</div><div class="h4 fw-semibold mb-0"><?= e(money($salaryTotals['absence_leave_deduction'])) ?></div></section></div>
        <div class="col-md-4 col-xl-2"><section class="metric-card bg-white p-3"><div class="text-secondary small">Short Attendance</div><div class="h4 fw-semibold mb-0"><?= e(money($salaryTotals['short_attendance_deduction'])) ?></div></section></div>
        <div class="col-md-4 col-xl-2"><section class="metric-card bg-white p-3"><div class="text-secondary small">Net Salaries</div><div class="h4 fw-semibold mb-0"><?= e(money($salaryTotals['net_salary'])) ?></div></section></div>
    </div>
<?php endif; ?>

<section class="table-card salary-slips-card p-0">
    <div class="salary-table-heading d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-3">
        <div><h2 class="h5 mb-1"><?= $canManageSalaries ? 'Monthly Payroll' : 'Your Payroll History' ?></h2><p class="small text-secondary mb-0">Scroll horizontally to view full details.</p></div>
        <?php if ($canManageSalaries): ?><span class="badge badge-soft"><?= e((string) count($slips)) ?> record<?= count($slips) === 1 ? '' : 's' ?></span><?php endif; ?>
    </div>
    <div class="table-responsive salary-table-wrap">
        <table class="table table-hover align-middle salary-table mb-0">
            <thead>
            <tr>
                <?php if ($canManageSalaries): ?><th>Employee</th><?php endif; ?>
                <th>Gross</th>
                <th>Extra Dues</th>
                <th>Monthly Tax</th>
                <th>Leave / Missing Attendance</th>
                <th>Short Attendance</th>
                <th>Deductions</th>
                    <th>PF / EOBI</th>
                    <th>Insurance</th>
                <th>Net Salary</th>
                <?php if ($canManageSalaries): ?><th>Email</th><?php endif; ?>
                <th>Paid</th>
                <th>Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($slips as $slip): ?>
                <tr>
                    <?php if ($canManageSalaries): ?><td><?= e($slip['full_name']) ?><div class="small text-secondary"><?= e($slip['email']) ?></div></td><?php endif; ?>
                    <td class="money-cell"><?= e(money($slip['gross_salary'])) ?></td>
                    <td><?= e(money($slip['extra_dues'] ?? 0)) ?></td>
                    <td><?= e(money($slip['tax_amount'])) ?></td>
                    <td><?= e(money($slip['absence_leave_deduction'] ?? $slip['leave_deduction'] ?? 0)) ?></td>
                    <td><?= e(money($slip['short_attendance_deduction'] ?? 0)) ?></td>
                    <td><?= e(money($slip['total_deductions'])) ?></td>
                    <td><?= e(money($slip['provident_fund'])) ?> / <?= e(money($slip['eobi_amount'] ?? 0)) ?></td>
                    <td><?= e(money($slip['insurance'] ?? 0)) ?></td>
                    <td class="fw-semibold money-cell net-cell"><?= e(money($slip['net_salary'])) ?></td>
                    <?php if ($canManageSalaries): ?><td><?= e($slip['emailed_at'] ?: 'Not sent') ?></td><?php endif; ?>
                    <td>
                        <?php if (!empty($slip['paid_at'])): ?>
                            <span class="badge text-bg-success">Paid</span>
                            <div class="small text-secondary"><?= e(date('d M Y H:i', strtotime($slip['paid_at']))) ?></div>
                        <?php else: ?>
                            <span class="badge badge-soft">Pending</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="salary-actions d-flex flex-wrap gap-2">
                            <a class="btn btn-sm btn-outline-primary" data-no-loader="1" href="salary_slips.php?download=<?= e((string) $slip['id']) ?>">Download</a>
                            <?php if ($canManageSalaries): ?>
                                <?php if (empty($slip['paid_at'])): ?>
                                    <a class="btn btn-sm btn-outline-secondary" href="salary.php?edit=<?= e((string) $slip['id']) ?>">Edit</a>
                                <?php endif; ?>
                                <?php if (empty($slip['paid_at'])): ?>
                                    <form method="post">
                                        <input type="hidden" name="form_type" value="mark_paid">
                                        <input type="hidden" name="slip_id" value="<?= e((string) $slip['id']) ?>">
                                        <button class="btn btn-sm btn-success">Paid + Email</button>
                                    </form>
                                <?php endif; ?>
                                <form method="post">
                                    <input type="hidden" name="form_type" value="email">
                                    <input type="hidden" name="slip_id" value="<?= e((string) $slip['id']) ?>">
                                    <button class="btn btn-sm btn-outline-success">Email</button>
                                </form>
                                <form method="post" data-confirm="Delete this salary slip?">
                                    <input type="hidden" name="form_type" value="delete_slip">
                                    <input type="hidden" name="slip_id" value="<?= e((string) $slip['id']) ?>">
                                    <button class="btn btn-sm btn-outline-danger">Delete</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$slips): ?>
                <tr><td colspan="<?= $canManageSalaries ? '13' : '11' ?>" class="text-secondary">No salary slips found.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
