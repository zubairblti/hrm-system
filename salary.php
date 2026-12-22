<?php
$pageTitle = 'Salary';
require_once __DIR__ . '/config.php';
require_login();
ensure_employee_profile_schema();
ensure_salary_schema();

$currentEmployee = current_employee();
$canManageSalaries = is_admin();
$message = '';
$error = '';
$editSlip = null;
$currentSalaryMonth = local_date('Y-m');
$lastCompletedSalaryMonth = date('Y-m', strtotime($currentSalaryMonth . '-01 -1 month'));

if (!$canManageSalaries) {
    redirect('salary_slips.php');
}

function salary_slip_html(array $slip): string
{
    $month = date('F Y', strtotime($slip['salary_month']));
    $absenceLeaveDeduction = (float) ($slip['absence_leave_deduction'] ?? $slip['leave_deduction'] ?? 0);
    $shortAttendanceDeduction = (float) ($slip['short_attendance_deduction'] ?? 0);

    return '
        <h2>Salary Slip - ' . e($month) . '</h2>
        <p><strong>Employee:</strong> ' . e($slip['full_name']) . ' (' . e($slip['employee_code']) . ')</p>
        <p><strong>Department:</strong> ' . e($slip['department']) . ' | <strong>Designation:</strong> ' . e($slip['designation']) . '</p>
        <table border="1" cellpadding="8" cellspacing="0" width="100%">
            <tr><th align="left">Basic Salary</th><td align="right">' . e(money($slip['basic_salary'])) . '</td></tr>
            <tr><th align="left">Fuel Allowance</th><td align="right">' . e(money($slip['fuel_allowance'])) . '</td></tr>
            <tr><th align="left">Extra Dues</th><td align="right">' . e(money($slip['extra_dues'] ?? 0)) . '</td></tr>
            <tr><th align="left">Gross Salary</th><td align="right">' . e(money($slip['gross_salary'])) . '</td></tr>
            <tr><th align="left">Monthly Tax</th><td align="right">' . e(money($slip['tax_amount'])) . '</td></tr>
            <tr><th align="left">Loan Deduction</th><td align="right">' . e(money($slip['loan_deduction'])) . '</td></tr>
            <tr><th align="left">Leave / Missing Attendance Deduction</th><td align="right">' . e(money($absenceLeaveDeduction)) . '</td></tr>
            <tr><th align="left">Short Attendance Deduction</th><td align="right">' . e(money($shortAttendanceDeduction)) . '</td></tr>
            <tr><th align="left">Provident Fund</th><td align="right">' . e(money($slip['provident_fund'])) . '</td></tr>
            <tr><th align="left">EOBI</th><td align="right">' . e(money($slip['eobi_amount'])) . '</td></tr>
            <tr><th align="left">Insurance</th><td align="right">' . e(money($slip['insurance'])) . '</td></tr>
            <tr><th align="left">Total Deductions</th><td align="right">' . e(money($slip['total_deductions'])) . '</td></tr>
            <tr><th align="left">Net Salary</th><td align="right"><strong>' . e(money($slip['net_salary'])) . '</strong></td></tr>
        </table>
    ';
}

function fetch_salary_slip(int $slipId): ?array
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

function approved_leave_date_set_in_month(int $employeeId, string $monthStart): array
{
    $monthStart = date('Y-m-01', strtotime($monthStart));
    $monthEnd = date('Y-m-t', strtotime($monthStart));
    $queryStart = date('Y-m-d', strtotime($monthStart . ' -14 days'));
    $queryEnd = date('Y-m-d', strtotime($monthEnd . ' +14 days'));

    $stmt = db()->prepare("
        SELECT *
        FROM leave_requests
        WHERE employee_id = ?
          AND status = 'Approved'
          AND start_date <= ?
          AND end_date >= ?
    ");
    $stmt->execute([$employeeId, $queryEnd, $queryStart]);
    // Paid approved leave is part of the employee's entitlement and must not
    // reduce salary. Only approved Unpaid leave is a salary deduction.
    $leaves = array_values(array_filter(
        $stmt->fetchAll(),
        static fn (array $leave): bool => strtolower(trim((string) ($leave['leave_type'] ?? ''))) === 'unpaid'
    ));

    $leaveDates = [];
    foreach ($leaves as $leave) {
        foreach (date_range_list($leave['start_date'], $leave['end_date']) as $date) {
            if ($date >= $monthStart && $date <= $monthEnd) {
                $leaveDates[$date] = true;
            }
        }
    }

    foreach (sandwich_leave_date_set($leaves) as $date => $_) {
        if ($date >= $monthStart && $date <= $monthEnd) {
            $leaveDates[$date] = true;
        }
    }

    return $leaveDates;
}

function attendance_deduction_values(int $employeeId, string $monthStart, float $basicSalary): array
{
    $monthStart = date('Y-m-01', strtotime($monthStart));
    $monthEnd = date('Y-m-t', strtotime($monthStart));
    $today = local_date('Y-m-d');
    $deductionEnd = $monthEnd > $today ? $today : $monthEnd;
    $dailyRate = $basicSalary / 30;
    $hourlyRate = $dailyRate / 9;

    $attendanceStmt = db()->prepare("
        SELECT attendance_date, worked_hours, end_time
        FROM employee_attendance
        WHERE employee_id = ? AND attendance_date BETWEEN ? AND ?
    ");
    $attendanceStmt->execute([$employeeId, $monthStart, $deductionEnd]);
    $attendanceByDate = [];
    foreach ($attendanceStmt->fetchAll() as $row) {
        $attendanceByDate[$row['attendance_date']] = $row;
    }

    $actualHours = 0.0;
    foreach ($attendanceByDate as $attendance) {
        $actualHours += max(0, (float) ($attendance['worked_hours'] ?? 0));
    }

    $requiredHours = employee_month_required_hours($employeeId, $monthStart, $deductionEnd);
    $shortHours = max(0, (float) $requiredHours['required_hours'] - $actualHours);
    $leaveDates = approved_leave_date_set_in_month($employeeId, $monthStart);
    $holidayDates = holiday_date_set($monthStart, $monthEnd);
    foreach ($holidayDates as $holidayDate => $_) {
        unset($leaveDates[$holidayDate]);
    }
    $leaveDeduction = round($dailyRate * count($leaveDates), 2);
    $shortAttendanceDeduction = round($hourlyRate * $shortHours, 2);

    return [
        'approved_leave_days' => count($leaveDates),
        'missing_attendance_days' => 0,
        'leave_days' => count($leaveDates),
        'required_hours' => (float) $requiredHours['required_hours'],
        'actual_hours' => round($actualHours, 2),
        'short_hours' => round($shortHours, 2),
        'leave_deduction' => $leaveDeduction,
        'short_attendance_deduction' => $shortAttendanceDeduction,
        'total_attendance_deduction' => $leaveDeduction + $shortAttendanceDeduction,
    ];
}

function salary_values(int $employeeId, string $salaryMonth, float $basicSalary, float $fuelAllowance, float $extraDues, float $loanDeduction, float $providentFund, float $eobiAmount, float $insurance): array
{
    $grossSalary = $basicSalary + $fuelAllowance + $extraDues;
    $annualSalary = $grossSalary * 12;
    $annualTaxAmount = calculate_annual_salary_tax($annualSalary);
    $taxAmount = round($annualTaxAmount / 12, 2);
    $attendanceDeductions = attendance_deduction_values($employeeId, $salaryMonth, $basicSalary);
    $leaveDays = $attendanceDeductions['leave_days'];
    $leaveDeduction = $attendanceDeductions['total_attendance_deduction'];
    $totalDeductions = $taxAmount + $loanDeduction + $leaveDeduction + $providentFund + $eobiAmount + $insurance;
    $netSalary = $grossSalary - $totalDeductions;

    return [
        'gross_salary' => $grossSalary,
        'annual_salary' => $annualSalary,
        'annual_tax_amount' => $annualTaxAmount,
        'tax_amount' => $taxAmount,
        'leave_days' => $leaveDays,
        'absence_leave_deduction' => $attendanceDeductions['leave_deduction'],
        'short_attendance_deduction' => $attendanceDeductions['short_attendance_deduction'],
        'leave_deduction' => $leaveDeduction,
        'total_deductions' => $totalDeductions,
        'net_salary' => $netSalary,
    ];
}

function save_salary_slip(int $employeeId, string $salaryMonth, float $basicSalary, float $fuelAllowance, float $extraDues, float $loanDeduction, float $providentFund, float $eobiAmount, float $insurance, int $generatedBy): void
{
    $values = salary_values($employeeId, $salaryMonth, $basicSalary, $fuelAllowance, $extraDues, $loanDeduction, $providentFund, $eobiAmount, $insurance);

    $contributionStmt = db()->prepare("
        INSERT INTO employee_monthly_contributions (employee_id, contribution_month, provident_fund, eobi_amount, insurance)
        VALUES (?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            provident_fund = VALUES(provident_fund),
            eobi_amount = VALUES(eobi_amount),
            insurance = VALUES(insurance)
    ");
    $contributionStmt->execute([$employeeId, $salaryMonth, $providentFund, $eobiAmount, $insurance]);

    $stmt = db()->prepare("
        INSERT INTO salary_slips (
            employee_id, salary_month, basic_salary, fuel_allowance, extra_dues, gross_salary,
            annual_salary, tax_amount, annual_tax_amount, loan_deduction,
            absence_leave_deduction, short_attendance_deduction, leave_deduction,
            provident_fund, eobi_amount, insurance, total_deductions, net_salary, generated_by
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            basic_salary = VALUES(basic_salary),
            fuel_allowance = VALUES(fuel_allowance),
            extra_dues = VALUES(extra_dues),
            gross_salary = VALUES(gross_salary),
            annual_salary = VALUES(annual_salary),
            tax_amount = VALUES(tax_amount),
            annual_tax_amount = VALUES(annual_tax_amount),
            loan_deduction = VALUES(loan_deduction),
            absence_leave_deduction = VALUES(absence_leave_deduction),
            short_attendance_deduction = VALUES(short_attendance_deduction),
            leave_deduction = VALUES(leave_deduction),
            provident_fund = VALUES(provident_fund),
            eobi_amount = VALUES(eobi_amount),
            insurance = VALUES(insurance),
            total_deductions = VALUES(total_deductions),
            net_salary = VALUES(net_salary),
            generated_by = VALUES(generated_by)
    ");
    $stmt->execute([
        $employeeId,
        $salaryMonth,
        $basicSalary,
        $fuelAllowance,
        $extraDues,
        $values['gross_salary'],
        $values['annual_salary'],
        $values['tax_amount'],
        $values['annual_tax_amount'],
        $loanDeduction,
        $values['absence_leave_deduction'],
        $values['short_attendance_deduction'],
        $values['leave_deduction'],
        $providentFund,
        $eobiAmount,
        $insurance,
        $values['total_deductions'],
        $values['net_salary'],
        $generatedBy,
    ]);
}

if (isset($_GET['download'])) {
    $slip = fetch_salary_slip((int) $_GET['download']);

    if (!$slip) {
        http_response_code(404);
        exit('Salary slip not found.');
    }

    $fileName = 'salary-slip-' . $slip['employee_code'] . '-' . date('Y-m', strtotime($slip['salary_month'])) . '.html';
    header('Content-Type: text/html; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
    echo '<!doctype html><html><head><meta charset="utf-8"><title>' . e($fileName) . '</title></head><body>';
    echo salary_slip_html($slip);
    echo '</body></html>';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManageSalaries) {
    $formType = $_POST['form_type'] ?? '';

    if (in_array($formType, ['generate', 'generate_active_month'], true)) {
        $requestedSalaryMonth = (string) ($_POST['salary_month'] ?? '');

        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $requestedSalaryMonth)) {
            $error = 'Please select a valid salary month.';
            $formType = '';
        } elseif ($requestedSalaryMonth >= $currentSalaryMonth) {
            $error = 'Salary can only be generated for a completed previous month. The current and future months are blocked.';
            $formType = '';
        }
    }

    if ($formType === 'monthly_contribution') {
        $contributionMonth = $_POST['contribution_month'] . '-01';
        $stmt = db()->prepare("
            INSERT INTO employee_monthly_contributions (employee_id, contribution_month, provident_fund, eobi_amount, insurance)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                provident_fund = VALUES(provident_fund),
                eobi_amount = VALUES(eobi_amount),
                insurance = VALUES(insurance)
        ");
        $stmt->execute([
            (int) $_POST['employee_id'],
            $contributionMonth,
            $_POST['provident_fund'] ?: 0,
            $_POST['eobi_amount'] ?: 0,
            $_POST['insurance'] ?: 0,
        ]);
        notify_employee(
            (int) $_POST['employee_id'],
            'PF/EOBI updated',
            'Your provident fund and EOBI amounts were updated for ' . date('F Y', strtotime($contributionMonth)) . '.',
            'salary_slips.php?month=' . date('Y-m', strtotime($salaryMonth))
        );

        redirect('salary.php?month=' . date('Y-m', strtotime($contributionMonth)));
    }

    if ($formType === 'generate') {
        $editSlipId = (int) ($_POST['slip_id'] ?? 0);
        $oldSlip = $editSlipId > 0 ? fetch_salary_slip($editSlipId) : null;

        if ($editSlipId > 0 && (!$oldSlip || !empty($oldSlip['paid_at']))) {
            redirect('salary.php?edit_locked=1');
        }

        $employeeId = (int) $_POST['employee_id'];
        $salaryMonth = $_POST['salary_month'] . '-01';
        $basicSalary = (float) $_POST['basic_salary'];
        $fuelAllowance = (float) ($_POST['fuel_allowance'] ?: 0);
        $extraDues = (float) ($_POST['extra_dues'] ?: 0);
        $loanDeduction = (float) ($_POST['loan_deduction'] ?: 0);
        $savedContributionStmt = db()->prepare("
            SELECT
                COALESCE(NULLIF(emc.provident_fund, 0), e.provident_fund, 0) provident_fund,
                COALESCE(NULLIF(emc.eobi_amount, 0), e.eobi_amount, 0) eobi_amount,
                COALESCE(NULLIF(emc.insurance, 0), e.insurance, 0) insurance
            FROM employees e
            LEFT JOIN employee_monthly_contributions emc
                ON emc.employee_id = e.id AND emc.contribution_month = ?
            WHERE e.id = ?
        ");
        $savedContributionStmt->execute([$salaryMonth, $employeeId]);
        $savedContribution = $savedContributionStmt->fetch() ?: ['provident_fund' => 0, 'eobi_amount' => 0, 'insurance' => 0];
        $providentFund = $_POST['provident_fund'] === '' ? (float) $savedContribution['provident_fund'] : (float) $_POST['provident_fund'];
        $eobiAmount = $_POST['eobi_amount'] === '' ? (float) $savedContribution['eobi_amount'] : (float) $_POST['eobi_amount'];
        $postedInsurance = (float) ($_POST['insurance'] ?? 0);
        $insurance = $postedInsurance > 0 ? $postedInsurance : (float) $savedContribution['insurance'];

        save_salary_slip($employeeId, $salaryMonth, $basicSalary, $fuelAllowance, $extraDues, $loanDeduction, $providentFund, $eobiAmount, $insurance, (int) $currentEmployee['id']);
        $employeeSalaryStmt = db()->prepare("UPDATE employees SET salary = ? WHERE id = ?");
        $employeeSalaryStmt->execute([$basicSalary, $employeeId]);

        if ($oldSlip && ((int) $oldSlip['employee_id'] !== $employeeId || $oldSlip['salary_month'] !== $salaryMonth)) {
            $deleteOldStmt = db()->prepare("DELETE FROM salary_slips WHERE id = ?");
            $deleteOldStmt->execute([$editSlipId]);
        }

        notify_employee(
            $employeeId,
            $editSlipId > 0 ? 'Salary slip updated' : 'Salary slip generated',
            'Your salary slip for ' . date('F Y', strtotime($salaryMonth)) . ' has been ' . ($editSlipId > 0 ? 'updated' : 'generated') . '.',
            'employee_profile.php'
        );

        redirect('salary.php?month=' . date('Y-m', strtotime($salaryMonth)) . '&salary_saved=1');
    }

    if ($formType === 'generate_active_month') {
        $salaryMonth = ($_POST['salary_month'] ?? date('Y-m')) . '-01';
        $activeEmployeesStmt = db()->query("
            SELECT id, salary, provident_fund, eobi_amount, insurance
            FROM employees
            WHERE status = 'Active'
            ORDER BY full_name
        ");
        $generatedCount = 0;

        foreach ($activeEmployeesStmt->fetchAll() as $employee) {
            $employeeId = (int) $employee['id'];
            $basicSalary = (float) $employee['salary'];

            $savedContributionStmt = db()->prepare("
                SELECT
                    COALESCE(NULLIF(emc.provident_fund, 0), e.provident_fund, 0) provident_fund,
                    COALESCE(NULLIF(emc.eobi_amount, 0), e.eobi_amount, 0) eobi_amount,
                    COALESCE(NULLIF(emc.insurance, 0), e.insurance, 0) insurance
                FROM employees e
                LEFT JOIN employee_monthly_contributions emc
                    ON emc.employee_id = e.id AND emc.contribution_month = ?
                WHERE e.id = ?
            ");
            $savedContributionStmt->execute([$salaryMonth, $employeeId]);
            $savedContribution = $savedContributionStmt->fetch() ?: [
                'provident_fund' => $employee['provident_fund'],
                'eobi_amount' => $employee['eobi_amount'],
                'insurance' => $employee['insurance'],
            ];

            save_salary_slip(
                $employeeId,
                $salaryMonth,
                $basicSalary,
                0,
                0,
                0,
                (float) $savedContribution['provident_fund'],
                (float) $savedContribution['eobi_amount'],
                (float) $savedContribution['insurance'],
                (int) $currentEmployee['id']
            );
            notify_employee(
                $employeeId,
                'Salary slip generated',
                'Your salary slip for ' . date('F Y', strtotime($salaryMonth)) . ' has been generated and is available in your dashboard.',
                'salary_slips.php?month=' . date('Y-m', strtotime($salaryMonth))
            );
            $generatedCount++;
        }

        redirect('salary.php?month=' . date('Y-m', strtotime($salaryMonth)) . '&generated_all=' . $generatedCount);
    }

    if ($formType === 'email') {
        $slip = fetch_salary_slip((int) $_POST['slip_id']);

        if ($slip) {
            $subject = 'Salary Slip - ' . date('F Y', strtotime($slip['salary_month']));
            $html = salary_slip_html($slip);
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
                $message = 'Salary slip email sent to ' . $slip['email'] . '.';
            } else {
                $error = 'Email could not be sent. Configure SMTP/mail settings on this server.';
            }
        }
    }

    if ($formType === 'mark_paid') {
        $slip = fetch_salary_slip((int) $_POST['slip_id']);

        if ($slip) {
            $stmt = db()->prepare("UPDATE salary_slips SET paid_at = NOW(), paid_by = ? WHERE id = ?");
            $stmt->execute([(int) $currentEmployee['id'], (int) $slip['id']]);
            notify_employee(
                (int) $slip['employee_id'],
                'Salary paid',
                'Your salary for ' . date('F Y', strtotime($slip['salary_month'])) . ' has been marked as paid. Net salary: ' . money((float) $slip['net_salary']) . '.',
                'salary.php?month=' . date('Y-m', strtotime($slip['salary_month']))
            );
            redirect('salary.php?month=' . date('Y-m', strtotime($slip['salary_month'])) . '&salary_paid=1');
        }

        redirect('salary.php');
    }

    if ($formType === 'delete_slip') {
        $slip = fetch_salary_slip((int) $_POST['slip_id']);

        if ($slip) {
            $deleteStmt = db()->prepare("DELETE FROM salary_slips WHERE id = ?");
            $deleteStmt->execute([$slip['id']]);
            notify_employee(
                (int) $slip['employee_id'],
                'Salary slip deleted',
                'Your salary slip for ' . date('F Y', strtotime($slip['salary_month'])) . ' has been deleted.',
                'employee_profile.php'
            );
            redirect('salary.php?month=' . date('Y-m', strtotime($slip['salary_month'])) . '&salary_deleted=1');
        }

        redirect('salary.php');
    }
}

if (isset($_GET['generated_all'])) {
    $message = 'Generated salary slips for ' . (int) $_GET['generated_all'] . ' active employees.';
}

if (isset($_GET['salary_saved'])) {
    $message = 'Salary slip saved and employee salary updated.';
}

if (isset($_GET['salary_deleted'])) {
    $message = 'Salary slip deleted.';
}

if (isset($_GET['salary_paid'])) {
    $message = 'Salary marked as paid and email sent to the employee.';
}

if (isset($_GET['edit_locked'])) {
    $error = 'Paid salary slips cannot be edited. Delete the paid slip first if a new slip is required.';
}

require_once __DIR__ . '/includes/header.php';

$selectedEditId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
if ($selectedEditId && $canManageSalaries) {
    $editSlip = fetch_salary_slip($selectedEditId);
    if ($editSlip && !empty($editSlip['paid_at'])) {
        $editSlip = null;
        $error = 'Paid salary slips cannot be edited. Delete the paid slip first if a new slip is required.';
    }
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
$generationMonth = min(date('Y-m', strtotime($selectedMonth)), $lastCompletedSalaryMonth);

$employees = $canManageSalaries
    ? db()->query("SELECT e.id, e.employee_code, e.full_name, e.salary,
        COALESCE(latest.fuel_allowance, 0) fuel_allowance, COALESCE(latest.extra_dues, 0) extra_dues,
        COALESCE(latest.loan_deduction, 0) loan_deduction,
        COALESCE(NULLIF(latest.provident_fund, 0), e.provident_fund, 0) provident_fund,
        COALESCE(NULLIF(latest.eobi_amount, 0), e.eobi_amount, 0) eobi_amount,
        COALESCE(NULLIF(latest.insurance, 0), e.insurance, 0) insurance
        FROM employees e
        LEFT JOIN (
            SELECT ss.* FROM salary_slips ss
            INNER JOIN (SELECT employee_id, MAX(salary_month) AS latest_month FROM salary_slips GROUP BY employee_id) mx
                ON mx.employee_id = ss.employee_id AND mx.latest_month = ss.salary_month
        ) latest ON latest.employee_id = e.id
        ORDER BY e.full_name")->fetchAll()
    : [];

$contributionRows = [];
if ($canManageSalaries) {
    $contributionStmt = db()->prepare("
        SELECT emc.*, COALESCE(NULLIF(emc.insurance, 0), e.insurance, 0) insurance,
               e.employee_code, e.full_name
        FROM employee_monthly_contributions emc
        JOIN employees e ON e.id = emc.employee_id
        WHERE emc.contribution_month = ?
        ORDER BY e.full_name
    ");
    $contributionStmt->execute([$selectedMonth]);
    $contributionRows = $contributionStmt->fetchAll();
}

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
    $slips = $stmt->fetchAll();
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
    $slips = $stmt->fetchAll();
}

$salaryTotals = [
    'basic_salary' => 0,
    'fuel_allowance' => 0,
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
    $salaryTotals['fuel_allowance'] += (float) $slip['fuel_allowance'];
    $salaryTotals['gross_salary'] += (float) $slip['gross_salary'];
    $salaryTotals['extra_dues'] += (float) ($slip['extra_dues'] ?? 0);
    $salaryTotals['absence_leave_deduction'] += (float) ($slip['absence_leave_deduction'] ?? $slip['leave_deduction'] ?? 0);
    $salaryTotals['short_attendance_deduction'] += (float) ($slip['short_attendance_deduction'] ?? 0);
    $salaryTotals['leave_deduction'] += (float) ($slip['leave_deduction'] ?? 0);
    $salaryTotals['total_deductions'] += (float) $slip['total_deductions'];
    $salaryTotals['net_salary'] += (float) $slip['net_salary'];
}
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Generate Salary</h1>
        <p class="text-secondary mb-0">Create and update monthly salary slips with tax, loan, provident fund, EOBI, insurance, and allowances.</p>
    </div>
    <?php if ($canManageSalaries): ?>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-primary" href="salary_slips.php?month=<?= e(date('Y-m', strtotime($selectedMonth))) ?>">Salary Slips</a>
            <a class="btn btn-outline-primary" href="salary_team.php?month=<?= e(date('Y-m', strtotime($selectedMonth))) ?>">Team Salaries</a>
        </div>
    <?php endif; ?>
</div>

<?php if ($message): ?><div class="alert alert-success"><?= e($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

<?php if ($canManageSalaries): ?>
    <div class="row g-3 mb-4 salary-metrics">
        <div class="col-md-4 col-xl-2">
            <section class="metric-card salary-metric-card bg-white p-3">
                <div class="text-secondary small">Basic Salaries</div>
                <div class="h4 fw-semibold mb-0"><?= e(money($salaryTotals['basic_salary'])) ?></div>
            </section>
        </div>
        <div class="col-md-4 col-xl-2">
            <section class="metric-card salary-metric-card bg-white p-3">
                <div class="text-secondary small">Gross Salaries</div>
                <div class="h4 fw-semibold mb-0"><?= e(money($salaryTotals['gross_salary'])) ?></div>
            </section>
        </div>
        <div class="col-md-4 col-xl-2">
            <section class="metric-card salary-metric-card bg-white p-3">
                <div class="text-secondary small">Extra Dues</div>
                <div class="h4 fw-semibold mb-0"><?= e(money($salaryTotals['extra_dues'])) ?></div>
            </section>
        </div>
        <div class="col-md-4 col-xl-2">
            <section class="metric-card salary-metric-card bg-white p-3">
                <div class="text-secondary small">Leave / Missing Attendance</div>
                <div class="h4 fw-semibold mb-0"><?= e(money($salaryTotals['absence_leave_deduction'])) ?></div>
            </section>
        </div>
        <div class="col-md-4 col-xl-2">
            <section class="metric-card salary-metric-card bg-white p-3">
                <div class="text-secondary small">Short Attendance</div>
                <div class="h4 fw-semibold mb-0"><?= e(money($salaryTotals['short_attendance_deduction'])) ?></div>
            </section>
        </div>
        <div class="col-md-4 col-xl-2">
            <section class="metric-card salary-metric-card bg-white p-3">
                <div class="text-secondary small">Total Deductions</div>
                <div class="h4 fw-semibold mb-0"><?= e(money($salaryTotals['total_deductions'])) ?></div>
            </section>
        </div>
        <div class="col-md-4 col-xl-2">
            <section class="metric-card salary-metric-card bg-white p-3">
                <div class="text-secondary small">Net Salaries After Deductions</div>
                <div class="h4 fw-semibold mb-0"><?= e(money($salaryTotals['net_salary'])) ?></div>
            </section>
        </div>
    </div>
<?php endif; ?>

<?php if ($canManageSalaries): ?>
    <section class="form-card p-3 mb-4">
        <div class="d-flex flex-wrap align-items-end justify-content-between gap-3">
            <div>
                <h2 class="h5 mb-1">Auto Generate Active Employee Salaries</h2>
                <div class="text-secondary small">Creates or updates salary slips for all Active employees for the selected month.</div>
            </div>
            <form method="post" class="d-flex flex-wrap gap-2 align-items-end">
                <input type="hidden" name="form_type" value="generate_active_month">
                <div>
                    <label class="form-label">Month</label>
                    <input type="month" name="salary_month" class="form-control" value="<?= e($generationMonth) ?>" max="<?= e($lastCompletedSalaryMonth) ?>" required>
                </div>
                <button class="btn btn-primary">Generate Active Salaries</button>
            </form>
        </div>
    </section>

<?php endif; ?>

<div class="row g-4">
    <?php if ($canManageSalaries): ?>
        <div class="col-xl-10">
            <section class="form-card p-4 salary-generate-card">
                <h2 class="h5 mb-3"><?= $editSlip ? 'Edit Salary Slip' : 'Generate Monthly Slip' ?></h2>
                <form method="post" class="row g-3">
                    <input type="hidden" name="form_type" value="generate">
                    <?php if ($editSlip): ?>
                        <input type="hidden" name="slip_id" value="<?= e((string) $editSlip['id']) ?>">
                    <?php endif; ?>
                    <div class="col-12">
                        <label class="form-label">Employee</label>
                        <select name="employee_id" id="salary_employee_id" class="form-select" required>
                            <?php foreach ($employees as $employee): ?>
                                <option value="<?= e((string) $employee['id']) ?>"
                                    data-salary="<?= e((string) ($employee['salary'] ?? 0)) ?>"
                                    data-fuel="<?= e((string) ($employee['fuel_allowance'] ?? 0)) ?>"
                                    data-extra="<?= e((string) ($employee['extra_dues'] ?? 0)) ?>"
                                    data-loan="<?= e((string) ($employee['loan_deduction'] ?? 0)) ?>"
                                    data-pf="<?= e((string) ($employee['provident_fund'] ?? 0)) ?>"
                                    data-eobi="<?= e((string) ($employee['eobi_amount'] ?? 0)) ?>"
                                    data-insurance="<?= e((string) ($employee['insurance'] ?? 0)) ?>"
                                    <?= $editSlip && (int) $editSlip['employee_id'] === (int) $employee['id'] ? 'selected' : '' ?>>
                                    <?= e($employee['full_name']) ?> (<?= e($employee['employee_code']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Salary Month</label>
                        <input type="month" name="salary_month" class="form-control" value="<?= e($editSlip ? min(date('Y-m', strtotime($editSlip['salary_month'])), $lastCompletedSalaryMonth) : $lastCompletedSalaryMonth) ?>" max="<?= e($lastCompletedSalaryMonth) ?>" required>
                        <div class="small text-secondary mt-1">Completed previous months only. Current and future salary slips are blocked.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Basic Salary</label>
                        <input type="number" step="0.01" name="basic_salary" id="salary_basic_salary" class="form-control" value="<?= e($editSlip['basic_salary'] ?? '') ?>" required>
                        <div class="small text-secondary mt-1">Saving updates the employee base salary.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Fuel Allowance</label>
                        <input type="number" step="0.01" name="fuel_allowance" id="salary_fuel_allowance" class="form-control" value="<?= e($editSlip['fuel_allowance'] ?? '0') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Extra Dues</label>
                        <input type="number" step="0.01" name="extra_dues" id="salary_extra_dues" class="form-control" value="<?= e($editSlip['extra_dues'] ?? '0') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Monthly Tax</label>
                        <input class="form-control" value="<?= e($editSlip ? money($editSlip['tax_amount']) : 'Auto calculated') ?>" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Leave / Missing Attendance Deduction</label>
                        <input class="form-control" value="<?= e($editSlip ? money($editSlip['absence_leave_deduction'] ?? $editSlip['leave_deduction'] ?? 0) : 'Auto calculated') ?>" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Short Attendance Deduction</label>
                        <input class="form-control" value="<?= e($editSlip ? money($editSlip['short_attendance_deduction'] ?? 0) : 'Auto calculated') ?>" readonly>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Loan Deduction</label>
                        <input type="number" step="0.01" name="loan_deduction" id="salary_loan_deduction" class="form-control" value="<?= e($editSlip['loan_deduction'] ?? '0') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Provident Fund</label>
                        <input type="number" step="0.01" name="provident_fund" id="salary_provident_fund" class="form-control" value="<?= e($editSlip['provident_fund'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">EOBI</label>
                        <input type="number" step="0.01" name="eobi_amount" id="salary_eobi_amount" class="form-control" value="<?= e($editSlip['eobi_amount'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Insurance</label>
                        <input type="number" step="0.01" name="insurance" id="salary_insurance" class="form-control" value="<?= e($editSlip['insurance'] ?? '0') ?>">
                    </div>
                    <div class="col-12"><button class="btn btn-primary w-100"><?= $editSlip ? 'Update Slip' : 'Generate Slip' ?></button></div>
                    <?php if ($editSlip): ?>
                        <div class="col-12"><a class="btn btn-outline-secondary w-100" href="salary.php">Cancel Edit</a></div>
                    <?php endif; ?>
                </form>
            </section>
        </div>
    <?php endif; ?>
</div>

<?php if ($canManageSalaries && !$editSlip): ?>
<script>
(() => {
    const employee = document.getElementById('salary_employee_id');
    if (!employee) return;
    const fields = {
        salary: 'salary_basic_salary', fuel: 'salary_fuel_allowance', extra: 'salary_extra_dues',
        loan: 'salary_loan_deduction', pf: 'salary_provident_fund', eobi: 'salary_eobi_amount', insurance: 'salary_insurance'
    };
    const fillSalaryFields = () => {
        const option = employee.options[employee.selectedIndex];
        Object.entries(fields).forEach(([key, id]) => {
            const field = document.getElementById(id);
            if (field) field.value = option.dataset[key] || '0';
        });
    };
    employee.addEventListener('change', fillSalaryFields);
    fillSalaryFields();
})();
</script>
<?php endif; ?>

<?php if ($canManageSalaries): ?>
    <section class="table-card p-3 mt-4">
        <h2 class="h5 mb-3">Monthly Provident Fund / EOBI</h2>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead><tr><th>Employee</th><th>Month</th><th>Provident Fund</th><th>EOBI</th><th>Insurance</th></tr></thead>
                <tbody>
                <?php foreach ($contributionRows as $row): ?>
                    <tr>
                        <td><?= e($row['full_name']) ?><div class="small text-secondary"><?= e($row['employee_code']) ?></div></td>
                        <td><?= e(date('F Y', strtotime($row['contribution_month']))) ?></td>
                        <td><?= e(money($row['provident_fund'])) ?></td>
                        <td><?= e(money($row['eobi_amount'])) ?></td>
                        <td><?= e(money($row['insurance'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$contributionRows): ?>
                    <tr><td colspan="4" class="text-secondary">No provident fund or EOBI records for this month.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
