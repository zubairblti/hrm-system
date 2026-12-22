<?php
$pageTitle = 'Dashboard';
require_once __DIR__ . '/includes/header.php';

$currentEmployee = current_employee();

if (is_hr_manager()) {
    $stats = [
        'employees' => db()->query("SELECT COUNT(*) total FROM employees WHERE " . employee_visibility_sql('employees'))->fetch()['total'] ?? 0,
        'active_employees' => db()->query("SELECT COUNT(*) total FROM employees WHERE status = 'Active' AND " . employee_visibility_sql('employees'))->fetch()['total'] ?? 0,
        'pending_leaves' => db()->query("
            SELECT COUNT(*) total
            FROM leave_requests lr
            JOIN employees e ON e.id = lr.employee_id
            WHERE lr.status = 'Pending' AND " . employee_visibility_sql('e') . "
        ")->fetch()['total'] ?? 0,
        'open_jobs' => db()->query("SELECT COUNT(*) total FROM job_openings WHERE status = 'Open'")->fetch()['total'] ?? 0,
    ];

    if (is_admin()) {
        $stats['month_expenses'] = db()->query("SELECT COALESCE(SUM(amount), 0) total FROM expenses WHERE MONTH(expense_date) = MONTH(CURDATE()) AND YEAR(expense_date) = YEAR(CURDATE())")->fetch()['total'] ?? 0;
    }

    $recentLeaves = db()->query("
        SELECT lr.*, e.full_name
        FROM leave_requests lr
        JOIN employees e ON e.id = lr.employee_id
        WHERE " . employee_visibility_sql('e') . "
        ORDER BY lr.created_at DESC
        LIMIT 5
    ")->fetchAll();

    $recentCandidates = db()->query("
        SELECT c.*, j.title
        FROM candidates c
        JOIN job_openings j ON j.id = c.job_id
        ORDER BY c.created_at DESC
        LIMIT 5
    ")->fetchAll();

    $workforceStatus = in_array($_GET['workforce_status'] ?? 'all', ['all', 'active', 'other'], true) ? ($_GET['workforce_status'] ?? 'all') : 'all';
    $workforceStatusSql = $workforceStatus === 'active' ? " AND status = 'Active'" : ($workforceStatus === 'other' ? " AND status <> 'Active'" : '');
    $departmentRows = db()->query("
        SELECT department,
               COUNT(*) total,
               SUM(CASE WHEN status = 'Active' THEN 1 ELSE 0 END) active_total,
               SUM(CASE WHEN status <> 'Active' THEN 1 ELSE 0 END) other_total
        FROM employees
        WHERE " . employee_visibility_sql('employees') . $workforceStatusSql . "
        GROUP BY department
        ORDER BY total DESC, department
    ")->fetchAll();

    ensure_attendance_schema();
    $attendanceDays = in_array($_GET['attendance_days'] ?? '7', ['7', '14', '30'], true) ? (int) ($_GET['attendance_days'] ?? 7) : 7;
    $attendanceEnd = local_date('Y-m-d');
    $attendanceStart = date('Y-m-d', strtotime($attendanceEnd . ' -' . ($attendanceDays - 1) . ' days'));
    $attendanceStmt = db()->prepare("
        SELECT ea.attendance_date, SUM(ea.worked_hours) worked_hours
        FROM employee_attendance ea
        JOIN employees e ON e.id = ea.employee_id
        WHERE ea.attendance_date BETWEEN ? AND ? AND ea.end_time IS NOT NULL
          AND " . employee_visibility_sql('e') . "
        GROUP BY ea.attendance_date
    ");
    $attendanceStmt->execute([$attendanceStart, $attendanceEnd]);
    $attendanceByDate = array_column($attendanceStmt->fetchAll(), 'worked_hours', 'attendance_date');
    $attendanceTrend = [];
    foreach (date_range_list($attendanceStart, $attendanceEnd) as $date) {
        $attendanceTrend[] = ['date' => $date, 'hours' => round((float) ($attendanceByDate[$date] ?? 0), 2)];
    }

    $payrollTrend = [];
    $payrollRange = in_array($_GET['payroll_range'] ?? 'year', ['3', '6', 'year', 'custom'], true) ? ($_GET['payroll_range'] ?? 'year') : 'year';
    $payrollStart = '';
    $payrollEnd = '';
    if (is_admin()) {
        ensure_salary_schema();
        $currentMonth = local_date('Y-m');
        if ($payrollRange === 'custom') {
            $payrollStart = preg_match('/^\d{4}-\d{2}$/', $_GET['payroll_start'] ?? '') ? $_GET['payroll_start'] : date('Y-m', strtotime('-11 months'));
            $payrollEnd = preg_match('/^\d{4}-\d{2}$/', $_GET['payroll_end'] ?? '') ? $_GET['payroll_end'] : $currentMonth;
            if ($payrollStart > $payrollEnd) {
                [$payrollStart, $payrollEnd] = [$payrollEnd, $payrollStart];
            }
        } else {
            $monthsBack = $payrollRange === '3' ? 2 : ($payrollRange === '6' ? 5 : 11);
            $payrollStart = date('Y-m', strtotime('-' . $monthsBack . ' months'));
            $payrollEnd = $currentMonth;
        }
        $payrollStmt = db()->prepare("
            SELECT salary_month, SUM(gross_salary) gross_salary, SUM(net_salary) net_salary
            FROM salary_slips
            WHERE salary_month BETWEEN ? AND LAST_DAY(CONCAT(?, '-01'))
            GROUP BY salary_month
            ORDER BY salary_month
        ");
        $payrollStmt->execute([$payrollStart . '-01', $payrollEnd]);
        $payrollRows = $payrollStmt->fetchAll();
        $payrollByMonth = [];
        foreach ($payrollRows as $row) {
            $payrollByMonth[date('Y-m', strtotime($row['salary_month']))] = [
                'salary_month' => date('Y-m-01', strtotime($row['salary_month'])),
                'gross_salary' => (float) $row['gross_salary'],
                'net_salary' => (float) $row['net_salary'],
            ];
        }
        $periodStart = new DateTimeImmutable($payrollStart . '-01');
        $periodEnd = new DateTimeImmutable($payrollEnd . '-01');
        for ($periodMonth = $periodStart; $periodMonth <= $periodEnd; $periodMonth = $periodMonth->modify('+1 month')) {
            $monthKey = $periodMonth->format('Y-m');
            $payrollTrend[] = $payrollByMonth[$monthKey] ?? [
                'salary_month' => $periodMonth->format('Y-m-01'),
                'gross_salary' => 0,
                'net_salary' => 0,
            ];
        }
    }
    ?>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div>
        <h1 class="h3 mb-1"><?= is_admin() ? 'Admin Dashboard' : 'HR Manager Dashboard' ?></h1>
            <p class="text-secondary mb-0">Company-wide employees, leaves, hiring, reports, and expenses.</p>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-6 col-xl"><div class="metric-card bg-white p-3"><div class="text-secondary small">Total Employees</div><div class="display-6 fw-semibold"><?= e((string) $stats['employees']) ?></div></div></div>
        <div class="col-md-6 col-xl"><div class="metric-card bg-white p-3"><div class="text-secondary small">Active Employees</div><div class="display-6 fw-semibold"><?= e((string) $stats['active_employees']) ?></div></div></div>
        <div class="col-md-6 col-xl"><div class="metric-card bg-white p-3"><div class="text-secondary small">Pending Leaves</div><div class="display-6 fw-semibold"><?= e((string) $stats['pending_leaves']) ?></div></div></div>
        <div class="col-md-6 col-xl"><div class="metric-card bg-white p-3"><div class="text-secondary small">Open Jobs</div><div class="display-6 fw-semibold"><?= e((string) $stats['open_jobs']) ?></div></div></div>
        <?php if (is_admin()): ?>
            <div class="col-md-6 col-xl"><div class="metric-card bg-white p-3"><div class="text-secondary small">This Month Expenses</div><div class="h4 fw-semibold mb-0 mt-2"><?= e(money($stats['month_expenses'])) ?></div></div></div>
        <?php endif; ?>
    </div>

    <section class="table-card dashboard-attendance-card p-3 mb-4">
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-2">
            <div><h2 class="h5 mb-1">Team Working Hours</h2><p class="small text-secondary mb-0">Completed attendance hours over the last <?= e((string) $attendanceDays) ?> days</p></div>
            <form method="get" class="d-flex align-items-center gap-2">
                <input type="hidden" name="workforce_status" value="<?= e($workforceStatus) ?>">
                <?php if (is_admin()): ?>
                    <input type="hidden" name="payroll_range" value="<?= e($payrollRange) ?>">
                    <input type="hidden" name="payroll_start" value="<?= e($payrollStart) ?>">
                    <input type="hidden" name="payroll_end" value="<?= e($payrollEnd) ?>">
                <?php endif; ?>
                <label class="small text-secondary fw-semibold" for="attendance_days">Period</label>
                <select class="form-select form-select-sm" id="attendance_days" name="attendance_days" onchange="this.form.submit()">
                    <?php foreach ([7, 14, 30] as $days): ?><option value="<?= $days ?>" <?= $attendanceDays === $days ? 'selected' : '' ?>>Last <?= $days ?> days</option><?php endforeach; ?>
                </select>
            </form>
        </div>
        <div id="attendanceTrendChart" role="img" aria-label="Team working hours for each of the last <?= e((string) $attendanceDays) ?> days"></div>
    </section>

    <div class="dashboard-grid">
    <div class="row g-4 mb-4 dashboard-charts">
        <div class="dashboard-workforce-column <?= is_admin() ? 'col-xl-8 order-xl-4' : 'col-12' ?>">
            <section class="table-card dashboard-chart-card p-3 h-100">
                <form method="get" class="dashboard-chart-filter" id="workforceFilter">
                    <label for="workforce_status">View</label>
                    <select name="workforce_status" id="workforce_status" class="form-select form-select-sm">
                        <option value="all" <?= $workforceStatus === 'all' ? 'selected' : '' ?>>All employees</option>
                        <option value="active" <?= $workforceStatus === 'active' ? 'selected' : '' ?>>Active only</option>
                        <option value="other" <?= $workforceStatus === 'other' ? 'selected' : '' ?>>Other / inactive</option>
                    </select>
                    <button class="btn btn-sm btn-primary" type="submit">Apply</button>
                </form>
                <div class="dashboard-chart-wrap dashboard-workforce-chart"><div id="departmentChart"></div></div>
            </section>
        </div>
        <?php if (is_admin()): ?>
            <div class="dashboard-payroll-column col-xl-8 order-xl-1">
                <section class="table-card dashboard-chart-card p-3 h-100">
                    <form method="get" class="dashboard-chart-filter" id="payrollFilter">
                        <label for="payroll_range">Period</label>
                        <select name="payroll_range" id="payroll_range" class="form-select form-select-sm">
                            <option value="3" <?= $payrollRange === '3' ? 'selected' : '' ?>>Last 3 months</option>
                            <option value="6" <?= $payrollRange === '6' ? 'selected' : '' ?>>Last 6 months</option>
                            <option value="year" <?= $payrollRange === 'year' ? 'selected' : '' ?>>Full year (12 months)</option>
                            <option value="custom" <?= $payrollRange === 'custom' ? 'selected' : '' ?>>Custom</option>
                        </select>
                        <div class="dashboard-custom-period <?= $payrollRange === 'custom' ? '' : 'd-none' ?>" id="payrollCustomPeriod">
                            <input type="month" name="payroll_start" class="form-control form-control-sm" value="<?= e($payrollStart) ?>" aria-label="Payroll start month">
                            <span>to</span>
                            <input type="month" name="payroll_end" class="form-control form-control-sm" value="<?= e($payrollEnd) ?>" aria-label="Payroll end month">
                        </div>
                        <button class="btn btn-sm btn-primary" type="submit">Apply</button>
                    </form>
                    <div class="dashboard-chart-wrap dashboard-payroll-chart"><div id="payrollChart"></div></div>
                </section>
            </div>
        <?php endif; ?>
    </div>

    <div class="row g-4">
        <div class="dashboard-leaves-column col-lg-4">
            <section class="table-card p-3">
                <h2 class="h5 mb-3">Recent Leave Requests</h2>
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead><tr><th>Employee</th><th>Dates</th><th>Status</th></tr></thead>
                        <tbody>
                        <?php foreach ($recentLeaves as $leave): ?>
                            <tr><td><?= e($leave['full_name']) ?></td><td><?= e($leave['start_date']) ?> to <?= e($leave['end_date']) ?></td><td><span class="badge text-bg-secondary"><?= e($leave['status']) ?></span></td></tr>
                        <?php endforeach; ?>
                        <?php if (!$recentLeaves): ?><tr><td colspan="3" class="text-secondary">No leave requests yet.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <div class="dashboard-hiring-column col-lg-4">
            <section class="table-card p-3">
                <h2 class="h5 mb-3">Hiring Pipeline</h2>
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead><tr><th>Candidate</th><th>Job</th><th>Stage</th></tr></thead>
                        <tbody>
                        <?php foreach ($recentCandidates as $candidate): ?>
                            <tr><td><?= e($candidate['full_name']) ?></td><td><?= e($candidate['title']) ?></td><td><span class="badge badge-soft"><?= e($candidate['stage']) ?></span></td></tr>
                        <?php endforeach; ?>
                        <?php if (!$recentCandidates): ?><tr><td colspan="3" class="text-secondary">No candidates yet.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/apexcharts@3.49.1"></script>
    <script>
    (() => {
        const payrollRange = document.getElementById('payroll_range');
        const payrollCustomPeriod = document.getElementById('payrollCustomPeriod');
        if (payrollRange && payrollCustomPeriod) {
            payrollRange.addEventListener('change', () => payrollCustomPeriod.classList.toggle('d-none', payrollRange.value !== 'custom'));
        }

        const departmentRows = <?= json_encode($departmentRows, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const attendanceRows = <?= json_encode($attendanceTrend, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const attendanceEl = document.getElementById('attendanceTrendChart');
        if (attendanceEl && window.ApexCharts) {
            new ApexCharts(attendanceEl, {
                chart: { type: 'area', height: 290, toolbar: { show: false }, fontFamily: 'inherit' },
                series: [{ name: 'Working hours', data: attendanceRows.map((row) => Number(row.hours)) }],
                colors: ['#3157d5'],
                stroke: { curve: 'smooth', width: 3 },
                fill: { type: 'gradient', gradient: { opacityFrom: .35, opacityTo: .04, stops: [0, 95] } },
                dataLabels: { enabled: false },
                markers: { size: 0, hover: { size: 5 } },
                grid: { borderColor: '#edf0f5', strokeDashArray: 4 },
                xaxis: { categories: attendanceRows.map((row) => row.date), labels: { formatter: (value) => new Date(value + 'T00:00:00').toLocaleDateString('en-US', { day: 'numeric', month: 'short' }) } },
                yaxis: { min: 0, tickAmount: 4, labels: { formatter: (value) => `${Number(value).toFixed(1)}h` } },
                tooltip: { theme: 'light', y: { formatter: (value) => `${Number(value).toFixed(2)} hours` } }
            }).render();
        }
        const departmentEl = document.getElementById('departmentChart');
        if (departmentEl && window.ApexCharts) {
            const departmentLabels = departmentRows.length ? departmentRows.map((row) => row.department || 'Unassigned') : ['No data'];
            const departmentValues = departmentRows.length ? departmentRows.map((row) => Math.max(0, Number(row.total) || 0)) : [0];
            const activeValues = departmentRows.length ? departmentRows.map((row) => Math.max(0, Number(row.active_total) || 0)) : [0];
            const otherValues = departmentRows.length ? departmentRows.map((row) => Math.max(0, Number(row.other_total) || 0)) : [0];
            new ApexCharts(departmentEl, {
                chart: { height: 350, type: 'line', stacked: false, toolbar: { show: true }, fontFamily: 'inherit' },
                series: [
                    { name: 'Total Employees', type: 'column', data: departmentValues },
                    { name: 'Active Employees', type: 'area', data: activeValues },
                    { name: 'Other / Inactive', type: 'line', data: otherValues }
                ],
                colors: ['#3157d5', '#08a77a', '#d58b18'],
                stroke: { width: [0, 2, 4], curve: 'smooth' },
                plotOptions: { bar: { columnWidth: '45%', borderRadius: 5 } },
                fill: { opacity: [0.88, 0.25, 1], gradient: { inverseColors: false, shade: 'light', type: 'vertical', opacityFrom: 0.85, opacityTo: 0.45, stops: [0, 100] } },
                dataLabels: { enabled: false },
                markers: { size: 0, hover: { size: 5 } },
                title: { text: 'Workforce by Department', align: 'left', style: { fontSize: '16px', fontWeight: 700, color: '#172b46' } },
                xaxis: { categories: departmentLabels, labels: { trim: true } },
                yaxis: { min: 0, forceNiceScale: true, title: { text: 'Employees' }, labels: { formatter: (value) => Math.round(value) } },
                grid: { borderColor: '#edf0f5' },
                legend: { position: 'bottom', markers: { radius: 12 } },
                tooltip: { shared: true, intersect: false, theme: 'light', y: { formatter: (value) => `${Math.round(value)} employee${Math.round(value) === 1 ? '' : 's'}` } },
                noData: { text: 'No workforce data available' }
            }).render();
        }

        const payrollRows = <?= json_encode($payrollTrend, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const payrollEl = document.getElementById('payrollChart');
        if (payrollEl && window.ApexCharts) {
            const payrollLabels = payrollRows.length ? payrollRows.map((row) => {
                const rawMonth = String(row.salary_month || '').slice(0, 10);
                const parsedMonth = new Date(`${rawMonth}T00:00:00`);
                return Number.isNaN(parsedMonth.getTime()) ? null : rawMonth;
            }) : [null];
            const grossValues = payrollRows.length ? payrollRows.map((row) => Math.max(0, Number(row.gross_salary) || 0)) : [0];
            const netValues = payrollRows.length ? payrollRows.map((row) => Math.max(0, Number(row.net_salary) || 0)) : [0];
            new ApexCharts(payrollEl, {
                chart: { height: 350, type: 'area', toolbar: { show: true }, fontFamily: 'inherit' },
                series: [{ name: 'Gross Salary', data: grossValues }, { name: 'Net Salary', data: netValues }],
                colors: ['#1687e8', '#08a77a'],
                dataLabels: { enabled: false },
                stroke: { curve: 'smooth', width: 3 },
                fill: { type: 'gradient', gradient: { shadeIntensity: 1, opacityFrom: 0.42, opacityTo: 0.12, stops: [0, 90, 100] } },
                markers: { size: 0, hover: { size: 5 } },
                title: { text: 'Payroll Trend', align: 'left', style: { fontSize: '16px', fontWeight: 700, color: '#172b46' } },
                xaxis: { type: 'datetime', categories: payrollLabels, tickAmount: Math.min(12, payrollLabels.length), labels: { datetimeUTC: false, format: 'MMM' } },
                yaxis: { min: 0, labels: { formatter: (value) => Number(value).toLocaleString() } },
                grid: { borderColor: '#edf0f5' },
                legend: { position: 'bottom', markers: { radius: 12 }, itemMargin: { horizontal: 8 } },
                tooltip: { shared: true, intersect: false, theme: 'light', x: { format: 'MMM yyyy' }, y: { formatter: (value) => `PKR ${Number(value).toLocaleString()}` } },
                noData: { text: 'No payroll data available' }
            }).render();
        }
    })();
    </script>
    <?php
} else {
    ensure_attendance_schema();

    $employeeId = (int) $currentEmployee['id'];

    $employeeStmt = db()->prepare("SELECT * FROM employees WHERE id = ?");
    $employeeStmt->execute([$employeeId]);
    $employee = $employeeStmt->fetch();

    $monthStart = local_date('Y-m-01');
    $monthEnd = date('Y-m-t', strtotime($monthStart));
    $actualHoursStmt = db()->prepare("
        SELECT COALESCE(SUM(worked_hours), 0) total
        FROM employee_attendance
        WHERE employee_id = ?
          AND attendance_date BETWEEN ? AND ?
    ");
    $actualHoursStmt->execute([$employeeId, $monthStart, $monthEnd]);
    $actualWorkingHours = (float) ($actualHoursStmt->fetch()['total'] ?? 0);

    $leaveStmt = db()->prepare("SELECT * FROM leave_requests WHERE employee_id = ? ORDER BY start_date DESC LIMIT 6");
    $leaveStmt->execute([$employeeId]);
    $myLeaves = $leaveStmt->fetchAll();

    $assetStmt = db()->prepare("SELECT * FROM employee_assets WHERE employee_id = ? ORDER BY assigned_date DESC LIMIT 5");
    $assetStmt->execute([$employeeId]);
    $myAssets = $assetStmt->fetchAll();

    $performanceStmt = db()->prepare("SELECT * FROM employee_performance_reviews WHERE employee_id = ? ORDER BY review_date DESC LIMIT 3");
    $performanceStmt->execute([$employeeId]);
    $myPerformance = $performanceStmt->fetchAll();

    $warningStmt = db()->prepare("SELECT * FROM employee_warnings WHERE employee_id = ? ORDER BY issue_date DESC LIMIT 5");
    $warningStmt->execute([$employeeId]);
    $myWarnings = $warningStmt->fetchAll();

    $commentStmt = db()->prepare("SELECT * FROM employee_comments WHERE employee_id = ? ORDER BY comment_date DESC LIMIT 5");
    $commentStmt->execute([$employeeId]);
    $myComments = $commentStmt->fetchAll();

    $expenseStmt = db()->prepare("
        SELECT *, DATE_FORMAT(expense_month, '%Y-%m') month_label
        FROM employee_monthly_expenses
        WHERE employee_id = ?
        ORDER BY expense_month DESC
        LIMIT 6
    ");
    $expenseStmt->execute([$employeeId]);
    $myExpenses = $expenseStmt->fetchAll();

    ensure_salary_schema();
    $salaryStmt = db()->prepare("SELECT id, salary_month, gross_salary, net_salary FROM salary_slips WHERE employee_id = ? ORDER BY salary_month DESC LIMIT 6");
    $salaryStmt->execute([$employeeId]);
    $mySalarySlips = $salaryStmt->fetchAll();
    ?>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div>
            <h1 class="h3 mb-1">Employee Dashboard</h1>
            <p class="text-secondary mb-0">Your own profile, leave records, assets, performance, and HR notes.</p>
        </div>
    </div>

    <section class="table-card p-3 mb-4">
        <div class="row g-3">
            <div class="col-md-3"><span class="text-secondary small">Employee Code</span><div class="fw-semibold"><?= e($employee['employee_code']) ?></div></div>
            <div class="col-md-3"><span class="text-secondary small">Name</span><div class="fw-semibold"><?= e($employee['full_name']) ?></div></div>
            <div class="col-md-3"><span class="text-secondary small">Department</span><div class="fw-semibold"><?= e($employee['department']) ?></div></div>
            <div class="col-md-3"><span class="text-secondary small">Designation</span><div class="fw-semibold"><?= e($employee['designation']) ?></div></div>
            <div class="col-md-3"><span class="text-secondary small">Actual Working Hours</span><div class="fw-semibold"><?= e(number_format($actualWorkingHours, 2)) ?></div><div class="small text-secondary"><?= e(date('F Y', strtotime($monthStart))) ?></div></div>
        </div>
    </section>

    <?php if ($mySalarySlips): $latestSalary = $mySalarySlips[0]; ?>
        <section class="dashboard-salary-card mb-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
                <div><div class="small text-uppercase text-secondary fw-semibold">Latest salary slip</div><h2 class="h5 mb-0"><?= e(date('F Y', strtotime($latestSalary['salary_month']))) ?></h2></div>
                <a class="btn btn-primary" href="salary_slips.php?download=<?= e((string) $latestSalary['id']) ?>">View / Download Slip</a>
            </div>
            <div class="row g-3">
                <div class="col-sm-4"><div class="salary-stat-label">Gross Salary</div><div class="salary-stat-value"><?= e(money($latestSalary['gross_salary'])) ?></div></div>
                <div class="col-sm-4"><div class="salary-stat-label">Total Deductions</div><div class="salary-stat-value deduction"><?= e(money((float) $latestSalary['gross_salary'] - (float) $latestSalary['net_salary'])) ?></div></div>
                <div class="col-sm-4"><div class="salary-stat-label">Net Salary</div><div class="salary-stat-value net"><?= e(money($latestSalary['net_salary'])) ?></div></div>
            </div>
        </section>

        <section class="table-card dashboard-chart-card p-3 mb-4">
            <h2 class="h5 mb-1">My Salary Trend</h2>
            <p class="small text-secondary mb-3">Gross and net salary history from your latest slips.</p>
            <div class="dashboard-chart-wrap dashboard-chart-wide"><canvas id="employeeSalaryChart"></canvas></div>
        </section>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-xl-6">
            <section class="table-card p-3 mb-4">
                <h2 class="h5 mb-3">My Leaves</h2>
                <table class="table align-middle">
                    <thead><tr><th>Type</th><th>Dates</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($myLeaves as $leave): ?>
                        <tr><td><?= e($leave['leave_type']) ?></td><td><?= e($leave['start_date']) ?> to <?= e($leave['end_date']) ?></td><td><span class="badge badge-soft"><?= e($leave['status']) ?></span></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$myLeaves): ?><tr><td colspan="3" class="text-secondary">No leave records.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </section>

            <section class="table-card p-3 mb-4">
                <h2 class="h5 mb-3">My Assets</h2>
                <?php foreach ($myAssets as $asset): ?>
                    <div class="border-bottom pb-2 mb-2"><strong><?= e($asset['asset_name']) ?></strong><div class="small text-secondary"><?= e($asset['asset_tag']) ?> · <?= e($asset['asset_status']) ?></div></div>
                <?php endforeach; ?>
                <?php if (!$myAssets): ?><div class="text-secondary">No assigned assets.</div><?php endif; ?>
            </section>

            <section class="table-card p-3">
                <h2 class="h5 mb-3">My Monthly Expenses</h2>
                <?php foreach ($myExpenses as $expense): ?>
                    <div class="border-bottom pb-2 mb-2"><strong><?= e($expense['category']) ?></strong><div class="small text-secondary"><?= e($expense['month_label']) ?></div></div>
                <?php endforeach; ?>
                <?php if (!$myExpenses): ?><div class="text-secondary">No monthly expenses recorded.</div><?php endif; ?>
            </section>

            <section class="table-card p-3 mt-4 dashboard-salary-history">
                <h2 class="h5 mb-3">My Salary Slips</h2>
                <?php foreach ($mySalarySlips as $slip): ?>
                    <div class="border-bottom pb-2 mb-2 d-flex justify-content-between align-items-center gap-2">
                        <div><strong><?= e(date('F Y', strtotime($slip['salary_month']))) ?></strong><div class="small text-secondary">Gross: <?= e(money($slip['gross_salary'])) ?> · Net: <?= e(money($slip['net_salary'])) ?></div></div>
                        <a class="btn btn-sm btn-outline-primary" href="salary_slips.php?download=<?= e((string) $slip['id']) ?>">View / Download</a>
                    </div>
                <?php endforeach; ?>
                <?php if (!$mySalarySlips): ?><div class="text-secondary">No salary slips generated yet.</div><?php endif; ?>
            </section>
        </div>

        <div class="col-xl-6">
            <section class="table-card p-3 mb-4">
                <h2 class="h5 mb-3">My Performance</h2>
                <?php foreach ($myPerformance as $review): ?>
                    <div class="border-bottom pb-2 mb-2"><strong><?= e($review['review_period']) ?></strong><span class="badge text-bg-primary ms-2">Rating <?= e((string) $review['rating']) ?>/5</span><div class="small text-secondary">Review <?= e($review['review_date']) ?> · Increment <?= e($review['increment_date']) ?></div><div><?= e($review['summary']) ?></div></div>
                <?php endforeach; ?>
                <?php if (!$myPerformance): ?><div class="text-secondary">No performance reports.</div><?php endif; ?>
            </section>

            <section class="table-card p-3 mb-4">
                <h2 class="h5 mb-3">My Warnings / Issues</h2>
                <?php foreach ($myWarnings as $warning): ?>
                    <div class="border-bottom pb-2 mb-2"><strong><?= e($warning['title']) ?></strong><span class="badge badge-soft ms-2"><?= e($warning['status']) ?></span><div class="small text-secondary"><?= e($warning['issue_type']) ?> · <?= e($warning['issue_date']) ?></div><div><?= e($warning['description']) ?></div></div>
                <?php endforeach; ?>
                <?php if (!$myWarnings): ?><div class="text-secondary">No warnings or issues.</div><?php endif; ?>
            </section>

            <section class="table-card p-3">
                <h2 class="h5 mb-3">HR Comments</h2>
                <?php foreach ($myComments as $comment): ?>
                    <div class="border-bottom pb-2 mb-2"><div class="small text-secondary"><?= e($comment['comment_date']) ?></div><div><?= e($comment['comment_text']) ?></div></div>
                <?php endforeach; ?>
                <?php if (!$myComments): ?><div class="text-secondary">No HR comments.</div><?php endif; ?>
            </section>
        </div>
    </div>
    <?php if ($mySalarySlips): ?>
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
        <script>
        (() => {
            const salaryRows = <?= json_encode(array_reverse($mySalarySlips), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            const canvas = document.getElementById('employeeSalaryChart');
            if (!canvas || !window.Chart) return;
            new Chart(canvas, {
                type: 'line',
                data: {
                    labels: salaryRows.map((row) => new Date(row.salary_month + 'T00:00:00').toLocaleDateString('en-US', { month: 'short', year: '2-digit' })),
                    datasets: [
                        { label: 'Gross Salary', data: salaryRows.map((row) => Number(row.gross_salary)), borderColor: '#3157d5', backgroundColor: 'rgba(49,87,213,.1)', tension: .35, fill: true },
                        { label: 'Net Salary', data: salaryRows.map((row) => Number(row.net_salary)), borderColor: '#0e9384', backgroundColor: 'transparent', tension: .35 }
                    ]
                },
                options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } } }, scales: { y: { beginAtZero: true, grid: { color: '#edf0f5' } }, x: { grid: { display: false } } } }
            });
        })();
        </script>
    <?php endif; ?>
    <?php
}

require_once __DIR__ . '/includes/footer.php';
?>
