<?php
$pageTitle = 'Reports';
require_once __DIR__ . '/config.php';
require_admin();
require_once __DIR__ . '/includes/header.php';

$departmentRows = db()->query("
    SELECT department, COUNT(*) employees, SUM(salary) payroll
    FROM employees
    GROUP BY department
    ORDER BY department
")->fetchAll();

$leaveRows = db()->query("
    SELECT e.id, e.full_name, lr.id leave_id, lr.start_date, lr.end_date, lr.status
    FROM employees e
    LEFT JOIN leave_requests lr ON lr.employee_id = e.id
    ORDER BY e.full_name, lr.start_date
")->fetchAll();
$leaveSummary = [];
foreach ($leaveRows as $row) {
    $employeeId = (int) $row['id'];
    if (!isset($leaveSummary[$employeeId])) {
        $leaveSummary[$employeeId] = [
            'full_name' => $row['full_name'],
            'leave_count' => 0,
            'leave_days' => 0,
            'approved_leaves' => [],
        ];
    }

    if ($row['leave_id'] !== null) {
        $leaveSummary[$employeeId]['leave_count']++;

        if ($row['status'] === 'Approved') {
            $leaveSummary[$employeeId]['approved_leaves'][] = $row;
        }
    }
}

foreach ($leaveSummary as &$summary) {
    $summary['leave_days'] = chargeable_leave_day_count($summary['approved_leaves']);
    unset($summary['approved_leaves']);
}
unset($summary);

usort($leaveSummary, fn(array $a, array $b): int => $b['leave_days'] <=> $a['leave_days']);

$expenseRows = db()->query("
    SELECT category, COUNT(*) entries, SUM(amount) total
    FROM expenses
    GROUP BY category
    ORDER BY total DESC
")->fetchAll();
?>
<h1 class="h3 mb-4">Employee Report</h1>
<div class="row g-4">
    <div class="col-lg-4">
        <section class="table-card p-3">
            <h2 class="h5 mb-3">Department Payroll</h2>
            <table class="table align-middle">
                <thead><tr><th>Department</th><th>Employees</th><th>Payroll</th></tr></thead>
                <tbody>
                <?php foreach ($departmentRows as $row): ?>
                    <tr>
                        <td><?= e($row['department']) ?></td>
                        <td><?= e((string) $row['employees']) ?></td>
                        <td><?= e(money($row['payroll'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    </div>
    <div class="col-lg-4">
        <section class="table-card p-3">
            <h2 class="h5 mb-3">Leave Summary</h2>
            <table class="table align-middle">
                <thead><tr><th>Employee</th><th>Requests</th><th>Days</th></tr></thead>
                <tbody>
                <?php foreach ($leaveSummary as $row): ?>
                    <tr>
                        <td><?= e($row['full_name']) ?></td>
                        <td><?= e((string) $row['leave_count']) ?></td>
                        <td><?= e((string) $row['leave_days']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    </div>
    <div class="col-lg-4">
        <section class="table-card p-3">
            <h2 class="h5 mb-3">Expense Summary</h2>
            <table class="table align-middle">
                <thead><tr><th>Category</th><th>Entries</th><th>Total</th></tr></thead>
                <tbody>
                <?php foreach ($expenseRows as $row): ?>
                    <tr>
                        <td><?= e($row['category']) ?></td>
                        <td><?= e((string) $row['entries']) ?></td>
                        <td><?= e(money($row['total'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
