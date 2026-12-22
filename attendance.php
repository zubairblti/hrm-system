<?php
$pageTitle = 'Attendance';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/attendance_export.php';
require_login();
ensure_attendance_schema();
ensure_holiday_schema();
ensure_office_access_schema();
ensure_saturday_workday_schema();

$currentEmployee = current_employee();
$canManageAttendance = is_hr_manager();
$officeSettings = office_access_settings();
$clientIp = client_ip_address();
$message = '';
$error = '';

function attendance_hours(?string $startTime, ?string $endTime, ?string $breakStartTime, ?string $breakEndTime): float
{
    if (!$startTime || !$endTime) {
        return 0;
    }

    $start = strtotime('2000-01-01 ' . $startTime);
    $end = strtotime('2000-01-01 ' . $endTime);

    if ($end <= $start) {
        return -1;
    }

    $workedSeconds = $end - $start;

    if ($breakStartTime && $breakEndTime) {
        $breakStart = strtotime('2000-01-01 ' . $breakStartTime);
        $breakEnd = strtotime('2000-01-01 ' . $breakEndTime);

        if ($breakEnd < $breakStart || $breakStart < $start || $breakEnd > $end) {
            return -1;
        }

        $workedSeconds -= ($breakEnd - $breakStart);
    }

    return round($workedSeconds / 3600, 2);
}

function attendance_hours_label(float $decimalHours): string
{
    $totalMinutes = (int) round($decimalHours * 60);
    $hours = intdiv($totalMinutes, 60);
    $minutes = $totalMinutes % 60;

    return sprintf('%d.%02d', $hours, $minutes);
}

$employees = $canManageAttendance
    ? db()->query("SELECT id, employee_code, full_name, role FROM employees WHERE " . employee_visibility_sql('employees') . " ORDER BY full_name")->fetchAll()
    : [];

// Managers see the company list by default. An employee detail sheet is shown
// only after an explicit View action (or when an employee submits a stamp).
$isAttendanceDetail = !$canManageAttendance
    || array_key_exists('employee_id', $_GET)
    || $_SERVER['REQUEST_METHOD'] === 'POST';

$selectedEmployeeId = $canManageAttendance
    ? (int) ($_GET['employee_id'] ?? $_POST['employee_id'] ?? ($employees[0]['id'] ?? $currentEmployee['id']))
    : (int) $currentEmployee['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $today = local_date('Y-m-d');
    $attendanceDate = $_POST['attendance_date'] ?? $today;
    $stampType = $_POST['stamp_type'] ?? '';
    $allowedStampTypes = ['start_time', 'break_start_time', 'break_end_time', 'end_time'];
    $stampLatitude = trim($_POST['stamp_latitude'] ?? '');
    $stampLongitude = trim($_POST['stamp_longitude'] ?? '');
    $stampAddress = trim($_POST['stamp_address'] ?? '');
    $requiresIp = !empty($officeSettings['require_ip']) && trim((string) ($officeSettings['allowed_ips'] ?? '')) !== '';
    $requiresLocation = !empty($officeSettings['require_location']);
    $targetStmt = db()->prepare("SELECT id, role FROM employees WHERE id = ?");
    $targetStmt->execute([$selectedEmployeeId]);
    $targetEmployee = $targetStmt->fetch();

    if (!$targetEmployee || !can_access_employee_record($targetEmployee)) {
        $error = 'You do not have access to mark attendance for this employee.';
    } elseif ($attendanceDate !== $today) {
        $error = 'Attendance can only be stamped for today.';
    } elseif (!is_attendance_working_day($attendanceDate, holiday_date_set($attendanceDate, $attendanceDate), $selectedEmployeeId)) {
        $error = 'Attendance can only be stamped on a working day for this employee.';
    } elseif (!in_array($stampType, $allowedStampTypes, true)) {
        $error = 'Please select a valid attendance action.';
    } elseif ($requiresIp && !client_ip_allowed($clientIp, $officeSettings['allowed_ips'] ?? '')) {
        $error = 'Attendance can only be marked from the approved office IP address.';
    } elseif ($requiresLocation && (empty($officeSettings['office_latitude']) || empty($officeSettings['office_longitude']))) {
        $error = 'Office location is not configured. Please ask Admin to set office access location.';
    } elseif ($requiresLocation && (!is_numeric($stampLatitude) || !is_numeric($stampLongitude))) {
        $error = 'Please allow browser location access to mark attendance inside the office.';
    } elseif (
        $requiresLocation
        && distance_meters(
            (float) $officeSettings['office_latitude'],
            (float) $officeSettings['office_longitude'],
            (float) $stampLatitude,
            (float) $stampLongitude
        ) > (float) $officeSettings['radius_meters']
    ) {
        $error = 'Attendance can only be marked from inside the office location.';
    } else {
        $existingStmt = db()->prepare("SELECT * FROM employee_attendance WHERE employee_id = ? AND attendance_date = ?");
        $existingStmt->execute([$selectedEmployeeId, $attendanceDate]);
        $existing = $existingStmt->fetch();

        if ($existing && !empty($existing[$stampType])) {
            $error = 'This time has already been stamped.';
        } elseif ($stampType !== 'start_time' && empty($existing['start_time'])) {
            $error = 'Stamp Start before marking a break or End.';
        } elseif ($stampType === 'start_time' && (!empty($existing['end_time']) || !empty($existing['break_start_time']) || !empty($existing['break_end_time']))) {
            $error = 'This attendance day already has later stamps.';
        } elseif ($stampType === 'break_end_time' && empty($existing['break_start_time'])) {
            $error = 'Stamp Break Start before Break End.';
        } elseif ($stampType === 'end_time' && !empty($existing['break_start_time']) && empty($existing['break_end_time'])) {
            $error = 'Stamp Break End before End.';
        } elseif ($stampType === 'break_start_time' && !empty($existing['end_time'])) {
            $error = 'This attendance day has already ended.';
        } elseif ($stampType === 'break_end_time' && !empty($existing['end_time'])) {
            $error = 'This attendance day has already ended.';
        } else {
            $stampTime = local_date('H:i:s');
            $startTime = $existing['start_time'] ?? null;
            $endTime = $existing['end_time'] ?? null;
            $breakStartTime = $existing['break_start_time'] ?? null;
            $breakEndTime = $existing['break_end_time'] ?? null;

            if ($stampType === 'start_time') {
                $startTime = $stampTime;
            } elseif ($stampType === 'break_start_time') {
                $breakStartTime = $stampTime;
            } elseif ($stampType === 'break_end_time') {
                $breakEndTime = $stampTime;
            } elseif ($stampType === 'end_time') {
                $endTime = $stampTime;
            }

            $workedHours = attendance_hours($startTime, $endTime, $breakStartTime, $breakEndTime);

            if ($workedHours < 0) {
                $error = 'Attendance stamps are not in a valid order.';
            } else {
                $stmt = db()->prepare("
                    INSERT INTO employee_attendance (
                        employee_id, attendance_date, start_time, end_time, break_start_time, break_end_time, worked_hours,
                        stamp_ip, stamp_latitude, stamp_longitude, stamp_address
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        start_time = VALUES(start_time),
                        end_time = VALUES(end_time),
                        break_start_time = VALUES(break_start_time),
                        break_end_time = VALUES(break_end_time),
                        worked_hours = VALUES(worked_hours),
                        stamp_ip = VALUES(stamp_ip),
                        stamp_latitude = VALUES(stamp_latitude),
                        stamp_longitude = VALUES(stamp_longitude),
                        stamp_address = VALUES(stamp_address)
                ");
                $stmt->execute([
                    $selectedEmployeeId,
                    $attendanceDate,
                    $startTime,
                    $endTime,
                    $breakStartTime,
                    $breakEndTime,
                    $workedHours,
                    $clientIp ?: null,
                    is_numeric($stampLatitude) ? $stampLatitude : null,
                    is_numeric($stampLongitude) ? $stampLongitude : null,
                    $stampAddress ?: null,
                ]);

                notify_employee(
                    $selectedEmployeeId,
                    'Attendance updated',
                    ucfirst(str_replace('_', ' ', $stampType)) . ' stamped at ' . substr($stampTime, 0, 5) . ' for ' . $attendanceDate . '.',
                    'attendance.php?employee_id=' . $selectedEmployeeId . '&month=' . date('Y-m', strtotime($attendanceDate))
                );

                redirect('attendance.php?employee_id=' . $selectedEmployeeId . '&month=' . date('Y-m', strtotime($attendanceDate)) . '&saved=1');
            }
        }
    }
}

if (!empty($_GET['saved'])) {
    $message = 'Attendance saved.';
}

$month = $_GET['month'] ?? local_date('Y-m');
if (!is_string($month) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month)) {
    $month = local_date('Y-m');
}
$monthStart = date('Y-m-01', strtotime($month . '-01'));
$monthEnd = date('Y-m-t', strtotime($monthStart));

$selectedEmployeeStmt = db()->prepare("SELECT id, employee_code, full_name, role FROM employees WHERE id = ?");
$selectedEmployeeStmt->execute([$selectedEmployeeId]);
$selectedEmployee = $selectedEmployeeStmt->fetch();

if (!$selectedEmployee || !can_access_employee_record($selectedEmployee)) {
    redirect('attendance.php');
}

$attendanceStmt = db()->prepare("
    SELECT ea.*, e.employee_code, e.full_name
    FROM employee_attendance ea
    JOIN employees e ON e.id = ea.employee_id
    WHERE ea.employee_id = ? AND ea.attendance_date BETWEEN ? AND ?
    ORDER BY ea.attendance_date DESC
");
$attendanceStmt->execute([$selectedEmployeeId, $monthStart, $monthEnd]);
$attendanceRows = $attendanceStmt->fetchAll();
$attendanceByDate = [];
foreach ($attendanceRows as $row) {
    if (empty($row['start_time']) && !empty($row['end_time'])) {
        $row['start_time'] = $row['end_time'];
    }
    $attendanceByDate[$row['attendance_date']] = $row;
}

$holidayStmt = db()->prepare("
    SELECT *
    FROM national_holidays
    WHERE holiday_date BETWEEN ? AND ?
    ORDER BY holiday_date
");
$holidayStmt->execute([$monthStart, $monthEnd]);
$holidaysByDate = [];
foreach ($holidayStmt->fetchAll() as $holiday) {
    $holidaysByDate[$holiday['holiday_date']] = $holiday;
}

$leaveQueryStart = date('Y-m-d', strtotime($monthStart . ' -14 days'));
$leaveQueryEnd = date('Y-m-d', strtotime($monthEnd . ' +14 days'));
$approvedLeaveStmt = db()->prepare("
    SELECT *
    FROM leave_requests
    WHERE employee_id = ?
      AND status = 'Approved'
      AND start_date <= ?
      AND end_date >= ?
");
$approvedLeaveStmt->execute([$selectedEmployeeId, $leaveQueryEnd, $leaveQueryStart]);
$approvedLeaves = $approvedLeaveStmt->fetchAll();
$approvedLeavesByDate = [];
foreach ($approvedLeaves as $leave) {
    foreach (date_range_list($leave['start_date'], $leave['end_date']) as $date) {
        if ($date >= $monthStart && $date <= $monthEnd && !isset($holidaysByDate[$date])) {
            $approvedLeavesByDate[$date] = $leave;
        }
    }
}

$sandwichLeaveDates = [];
foreach (sandwich_leave_date_set($approvedLeaves) as $date => $_) {
    if ($date >= $monthStart && $date <= $monthEnd && !isset($holidaysByDate[$date])) {
        $sandwichLeaveDates[$date] = true;
    }
}

$targetThroughDate = min($monthEnd, local_date('Y-m-d'));
$monthlyTarget = employee_month_required_hours($selectedEmployeeId, $monthStart, $targetThroughDate);
$monthlyTargetHours = (float) $monthlyTarget['required_hours'];

$monthlyTotalStmt = db()->prepare("
    SELECT COALESCE(SUM(worked_hours), 0) total
    FROM employee_attendance
    WHERE employee_id = ? AND attendance_date BETWEEN ? AND ?
");
$monthlyTotalStmt->execute([$selectedEmployeeId, $monthStart, $monthEnd]);
$monthlyHours = (float) ($monthlyTotalStmt->fetch()['total'] ?? 0);
$remainingHours = max(0, $monthlyTargetHours - $monthlyHours);
$monthTone = $monthlyHours >= $monthlyTargetHours ? 'text-bg-success' : 'text-bg-danger';

$attendanceSummary = [];
if ($canManageAttendance && ($_GET['export'] ?? '') !== 'excel') {
    $summaryStmt = db()->prepare("
        SELECT
            e.id,
            e.employee_code,
            e.full_name,
            e.department,
            e.designation,
            COALESCE(SUM(ea.worked_hours), 0) worked_hours,
            SUM(CASE WHEN ea.end_time IS NOT NULL AND ea.worked_hours < 9 THEN 1 ELSE 0 END) short_days,
            COUNT(ea.id) attendance_days,
            SUM(CASE WHEN ea.end_time IS NULL AND ea.id IS NOT NULL THEN 1 ELSE 0 END) incomplete_days
        FROM employees e
        LEFT JOIN employee_attendance ea
            ON ea.employee_id = e.id
            AND ea.attendance_date BETWEEN ? AND ?
        WHERE " . employee_visibility_sql('e') . "
        GROUP BY e.id, e.employee_code, e.full_name, e.department, e.designation
        ORDER BY e.full_name
    ");
    $summaryStmt->execute([$monthStart, $monthEnd]);
    $attendanceSummary = $summaryStmt->fetchAll();
}

$previousMonth = date('Y-m', strtotime($monthStart . ' -1 month'));
$nextMonth = date('Y-m', strtotime($monthStart . ' +1 month'));
$localNow = local_now();
$todayAttendance = $attendanceByDate[$localNow->format('Y-m-d')] ?? [];

$attendanceDays = [];
foreach (date_range_list($monthStart, $monthEnd) as $date) {
    $row = $attendanceByDate[$date] ?? [
        'start_time' => null, 'break_start_time' => null,
        'break_end_time' => null, 'end_time' => null, 'worked_hours' => 0,
    ];
    $holiday = $holidaysByDate[$date] ?? null;
    $isWorkingDay = is_attendance_working_day($date, $holidaysByDate, $selectedEmployeeId);
    $attendanceDays[] = [
        'date' => $date,
        'row' => $row,
        'holiday' => $holiday,
        'can_stamp' => $date === $localNow->format('Y-m-d') && $isWorkingDay,
        'presentation' => attendance_day_presentation(
            $row, $holiday, $approvedLeavesByDate[$date] ?? null,
            isset($sandwichLeaveDates[$date]), $isWorkingDay, $date < $localNow->format('Y-m-d')
        ),
    ];
}

if (($_GET['export'] ?? '') === 'excel') {
    $workbook = attendance_excel_workbook($selectedEmployee, $monthStart, attendance_hours_label($monthlyHours), $attendanceDays);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="attendance-' . $selectedEmployeeId . '-' . date('Y-m', strtotime($monthStart)) . '.xlsx"');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    echo $workbook;
    exit;
}

if (($_GET['export'] ?? '') === 'all' && $canManageAttendance) {
    $allSheets = [];
    foreach ($employees as $employee) {
        $rowsStmt = db()->prepare("SELECT * FROM employee_attendance WHERE employee_id = ? AND attendance_date BETWEEN ? AND ? ORDER BY attendance_date");
        $rowsStmt->execute([(int) $employee['id'], $monthStart, $monthEnd]);
        $byDate = [];
        foreach ($rowsStmt->fetchAll() as $attendanceRow) {
            $byDate[$attendanceRow['attendance_date']] = $attendanceRow;
        }
        $days = [];
        foreach (date_range_list($monthStart, $monthEnd) as $date) {
            $dayRow = $byDate[$date] ?? ['worked_hours' => 0];
            $working = is_attendance_working_day($date, $holidaysByDate, (int) $employee['id']);
            $days[] = [
                'date' => $date,
                'row' => $dayRow,
                'status' => !empty($holidaysByDate[$date]) ? 'National Holiday' : ($working ? (!empty($dayRow['end_time']) ? 'Complete' : 'Pending') : 'Off Day'),
            ];
        }
        $allSheets[] = ['name' => $employee['full_name'], 'employee' => $employee, 'monthStart' => $monthStart, 'hours' => attendance_hours_label(array_sum(array_map(static fn ($day) => (float) ($day['row']['worked_hours'] ?? 0), $days))), 'days' => $days];
    }
    $workbook = attendance_excel_workbook_multi($allSheets);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="attendance-all-' . date('Y-m', strtotime($monthStart)) . '.xlsx"');
    header('Cache-Control: private, no-store');
    echo $workbook;
    exit;
}

require_once __DIR__ . '/includes/header.php';
?>
<?php if ($isAttendanceDetail): ?>
<div class="attendance-hero d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Daily Attendance Sheet</h1>
        <p class="text-secondary mb-0"><?= e($selectedEmployee['full_name']) ?> · <?= e(date('F Y', strtotime($monthStart))) ?></p>
        <p class="text-secondary small mb-0">Local time: <?= e($localNow->format('d M Y, h:i A')) ?> (<?= e(APP_TIMEZONE) ?>)</p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <?php if ($canManageAttendance): ?>
            <a class="btn btn-outline-primary" href="attendance.php">Back to Attendance</a>
        <?php endif; ?>
        <form method="get" class="d-flex align-items-center gap-2">
            <input type="hidden" name="employee_id" value="<?= e((string) $selectedEmployeeId) ?>">
            <label class="visually-hidden" for="attendance_detail_month">Month</label>
            <input id="attendance_detail_month" type="month" name="month" class="form-control" value="<?= e($month) ?>" onchange="this.form.submit()">
        </form>
    </div>
</div>

<?php if ($message): ?><div class="alert alert-success"><?= e($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<?php if (!empty($officeSettings['require_ip']) || !empty($officeSettings['require_location'])): ?>
    <div class="alert alert-info">
        Attendance stamping is limited to approved office access.
        <?php if (!empty($officeSettings['require_ip'])): ?> Current IP: <?= e($clientIp ?: '-') ?>.<?php endif; ?>
        <?php if (!empty($officeSettings['require_location'])): ?> Browser location permission is required.<?php endif; ?>
    </div>
<?php endif; ?>

<div class="row g-4 mb-4 attendance-metrics">
    <div class="col-md-3">
        <section class="metric-card attendance-metric-card bg-white p-3">
            <div class="text-secondary small">Actual Working Hours</div>
            <div class="display-6 fw-semibold"><?= e(attendance_hours_label($monthlyHours)) ?></div>
        </section>
    </div>
    <div class="col-md-3">
        <section class="metric-card attendance-metric-card bg-white p-3">
            <div class="text-secondary small">Short Attendance</div>
            <div class="display-6 fw-semibold"><?= e(attendance_hours_label($remainingHours)) ?></div>
        </section>
    </div>
    <div class="col-md-3">
        <section class="metric-card attendance-metric-card bg-white p-3">
            <div class="text-secondary small">Attendance Entries</div>
            <div class="display-6 fw-semibold"><?= e((string) count($attendanceRows)) ?></div>
        </section>
    </div>
    <div class="col-md-3">
        <section class="metric-card attendance-metric-card bg-white p-3" id="liveWorkingTime"
            data-start="<?= e(!empty($todayAttendance['start_time']) && empty($todayAttendance['end_time']) ? $localNow->format('Y-m-d') . 'T' . $todayAttendance['start_time'] . $localNow->format('P') : '') ?>"
            data-break-start="<?= e(!empty($todayAttendance['break_start_time']) ? $localNow->format('Y-m-d') . 'T' . $todayAttendance['break_start_time'] . $localNow->format('P') : '') ?>"
            data-break-end="<?= e(!empty($todayAttendance['break_end_time']) ? $localNow->format('Y-m-d') . 'T' . $todayAttendance['break_end_time'] . $localNow->format('P') : '') ?>">
            <div class="text-secondary small">Today’s Live Working Time</div>
            <?php
                $todayWorkedMinutes = (int) round((float) ($todayAttendance['worked_hours'] ?? 0) * 60);
                $todayWorkedHours = intdiv($todayWorkedMinutes, 60);
            ?>
            <div class="display-6 fw-semibold" id="liveWorkingTimeValue"><?= e($todayWorkedHours . 'h ' . ($todayWorkedMinutes % 60) . 'm') ?></div>
            <div class="small text-secondary" id="liveWorkingTimeStatus"><?= !empty($todayAttendance['end_time']) ? 'Day ended' : (!empty($todayAttendance['start_time']) ? 'Counting since Start' : 'Starts after you stamp Start') ?></div>
        </section>
    </div>
</div>
<script>
(() => {
    const card = document.getElementById('liveWorkingTime');
    if (!card.dataset.start) return;
    const start = Date.parse(card.dataset.start);
    const breakStart = card.dataset.breakStart ? Date.parse(card.dataset.breakStart) : 0;
    const breakEnd = card.dataset.breakEnd ? Date.parse(card.dataset.breakEnd) : 0;
    const value = document.getElementById('liveWorkingTimeValue');
    const status = document.getElementById('liveWorkingTimeStatus');
    const update = () => {
        const now = Date.now();
        const breakMinutes = breakStart ? Math.max(0, ((breakEnd || now) - breakStart) / 60000) : 0;
        const minutes = Math.max(0, Math.floor((now - start) / 60000 - breakMinutes));
        const hours = Math.floor(minutes / 60);
        value.textContent = `${hours}h ${minutes % 60}m`;
        if (breakStart && !breakEnd) status.textContent = 'Paused during break';
    };
    update();
    setInterval(update, 1000);
})();
</script>
<?php endif; ?>

<?php if (!$isAttendanceDetail): ?>
<div class="attendance-hero d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Company Attendance Dashboard</h1>
        <p class="text-secondary mb-0"><?= e(date('F Y', strtotime($monthStart))) ?></p>
        <p class="text-secondary small mb-0">Local time: <?= e($localNow->format('d M Y, h:i A')) ?> (<?= e(APP_TIMEZONE) ?>)</p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <a class="btn btn-success" href="attendance.php?month=<?= e(date('Y-m', strtotime($monthStart))) ?>&amp;export=all">Export All</a>
        <form method="get" class="d-flex align-items-center gap-2">
            <label class="visually-hidden" for="attendance_dashboard_month">Month</label>
            <input id="attendance_dashboard_month" type="month" name="month" class="form-control" value="<?= e($month) ?>" onchange="this.form.submit()">
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($canManageAttendance && !$isAttendanceDetail): ?>
    <section class="table-card attendance-dashboard-card p-3 mb-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
            <h2 class="h5 mb-0">Company Attendance Dashboard</h2>
            <span class="badge text-bg-primary fs-6"><?= e(date('F Y', strtotime($monthStart))) ?></span>
        </div>
        <div class="table-responsive">
                    <table class="table table-hover align-middle attendance-summary-table">
                <thead>
                <tr>
                    <th>Employee</th>
                    <th>Department</th>
                    <th class="text-end">Worked</th>
                    <th class="text-end">Short</th>
                    <th class="text-end">Short Days</th>
                    <th class="text-end">Entries</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($attendanceSummary as $summary): ?>
                    <?php
                        $worked = (float) $summary['worked_hours'];
                        $summaryTarget = employee_month_required_hours((int) $summary['id'], $monthStart, $targetThroughDate);
                        $summaryTargetHours = (float) $summaryTarget['required_hours'];
                        $shortHours = max(0, $summaryTargetHours - $worked);
                        $isMonthlyComplete = $worked >= $summaryTargetHours;
                    ?>
                    <tr class="<?= $isMonthlyComplete ? '' : 'table-danger' ?>">
                        <td>
                            <div class="fw-semibold"><?= e($summary['full_name']) ?></div>
                            <div class="small text-secondary"><?= e($summary['employee_code']) ?> · <?= e($summary['designation']) ?></div>
                        </td>
                        <td><?= e($summary['department']) ?></td>
                        <td class="text-end fw-semibold"><?= e(attendance_hours_label($worked)) ?></td>
                        <td class="text-end fw-semibold"><?= e(attendance_hours_label($shortHours)) ?></td>
                        <td class="text-end"><?= e((string) ($summary['short_days'] ?? 0)) ?></td>
                        <td class="text-end"><?= e((string) ($summary['attendance_days'] ?? 0)) ?></td>
                        <td>
                            <span class="badge <?= $isMonthlyComplete ? 'text-bg-success' : 'text-bg-danger' ?>">
                                <?= e($isMonthlyComplete ? 'Complete' : 'Short') ?>
                            </span>
                            <?php if ((int) ($summary['incomplete_days'] ?? 0) > 0): ?>
                                <span class="badge badge-soft"><?= e((string) $summary['incomplete_days']) ?> incomplete</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a class="btn btn-sm btn-outline-primary" href="attendance.php?employee_id=<?= e((string) $summary['id']) ?>&month=<?= e(date('Y-m', strtotime($monthStart))) ?>">View</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$attendanceSummary): ?>
                    <tr><td colspan="8" class="text-secondary">No employees found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

<?php endif; ?>

<?php if ($isAttendanceDetail): ?>
<div class="row g-4">
    <div class="col-12">
        <section class="table-card attendance-table-card p-3">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
                <h2 class="h5 mb-0">Monthly Attendance List</h2>
                <a class="btn btn-success" href="attendance.php?employee_id=<?= e((string) $selectedEmployeeId) ?>&amp;month=<?= e(date('Y-m', strtotime($monthStart))) ?>&amp;export=excel">Export Excel</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle attendance-table mb-0">
                    <thead>
                    <tr><th>Date</th><th>Start</th><th>Break Start</th><th>Break End</th><th>End</th><th class="text-end">Hours</th><th>Status</th><th>Location</th><th>Stamp</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($attendanceDays as $day): ?>
                        <?php
                            $date = $day['date'];
                            $time = strtotime($date);
                            $row = $day['row'];
                            $holiday = $day['holiday'];
                            $canStampRow = $day['can_stamp'];
                            $presentation = $day['presentation'];
                        ?>
                        <tr class="<?= e($presentation['row_class']) ?>">
                            <td>
                                <div class="fw-semibold"><?= e(date('d M Y', $time)) ?></div>
                                <div class="small text-secondary"><?= e(date('l', $time)) ?></div>
                                <?php if ($holiday): ?>
                                    <div class="badge text-bg-success mt-1"><?= e($holiday['title']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($row['start_time'] ? substr($row['start_time'], 0, 5) : '-') ?></td>
                            <td><?= e($row['break_start_time'] ? substr($row['break_start_time'], 0, 5) : '-') ?></td>
                            <td><?= e($row['break_end_time'] ? substr($row['break_end_time'], 0, 5) : '-') ?></td>
                            <td><?= e($row['end_time'] ? substr($row['end_time'], 0, 5) : '-') ?></td>
                            <td class="text-end fw-semibold"><?= e(attendance_hours_label((float) $row['worked_hours'])) ?></td>
                            <td>
                                <span class="badge <?= $presentation['tone'] === 'soft' ? 'badge-soft' : 'text-bg-' . e($presentation['tone']) ?>"><?= e($presentation['status']) ?></span>
                            </td>
                            <td>
                                <div class="small attendance-location"><?= ($row['stamp_ip'] ?? '') === '::1' ? 'Localhost (::1)' : e($row['stamp_ip'] ?? '-') ?></div>
                                <?php if (!empty($row['stamp_latitude']) && !empty($row['stamp_longitude'])): ?>
                                    <div class="small text-secondary"><?= e($row['stamp_latitude']) ?>, <?= e($row['stamp_longitude']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form method="post" class="attendance-stamp-form d-flex flex-wrap gap-2" data-require-location="<?= !empty($officeSettings['require_location']) ? '1' : '0' ?>">
                                    <input type="hidden" name="employee_id" value="<?= e((string) $selectedEmployeeId) ?>">
                                    <input type="hidden" name="attendance_date" value="<?= e($date) ?>">
                                    <input type="hidden" name="stamp_latitude">
                                    <input type="hidden" name="stamp_longitude">
                                    <input type="hidden" name="stamp_address">
                                    <?php foreach ([
                                        'start_time' => 'Start',
                                        'break_start_time' => 'Break Start',
                                        'break_end_time' => 'Break End',
                                        'end_time' => 'End',
                                    ] as $stampValue => $stampLabel): ?>
                                        <label class="small d-flex align-items-center gap-1">
                                            <?php
                                                $canStampAction = match ($stampValue) {
                                                    'start_time' => empty($row['start_time']) && empty($row['end_time']) && empty($row['break_start_time']) && empty($row['break_end_time']),
                                                    'break_start_time' => !empty($row['start_time']) && empty($row['break_start_time']) && empty($row['end_time']),
                                                    'break_end_time' => !empty($row['break_start_time']) && empty($row['break_end_time']) && empty($row['end_time']),
                                                    'end_time' => !empty($row['start_time']) && empty($row['end_time']) && (empty($row['break_start_time']) || !empty($row['break_end_time'])),
                                                };
                                            ?>
                                            <input type="radio" name="stamp_type" value="<?= e($stampValue) ?>" <?= !$canStampRow || !$canStampAction ? 'disabled' : '' ?>>
                                            <?= e($stampLabel) ?>
                                        </label>
                                    <?php endforeach; ?>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
<script>
document.querySelectorAll('.attendance-stamp-form input[name="stamp_type"]').forEach((radio) => {
    radio.addEventListener('change', () => {
        const form = radio.form;
        const requiresLocation = form.dataset.requireLocation === '1';

        if (!requiresLocation) {
            form.submit();
            return;
        }

        if (!navigator.geolocation) {
            Swal.fire({
                icon: 'info',
                title: 'Location required',
                text: 'Browser location is required to mark attendance inside the office.',
                confirmButtonColor: '#3157d5'
            });
            radio.checked = false;
            return;
        }

        navigator.geolocation.getCurrentPosition((position) => {
            const latitude = position.coords.latitude.toFixed(7);
            const longitude = position.coords.longitude.toFixed(7);
            form.querySelector('[name="stamp_latitude"]').value = latitude;
            form.querySelector('[name="stamp_longitude"]').value = longitude;
            form.querySelector('[name="stamp_address"]').value = latitude + ', ' + longitude;
            form.submit();
        }, () => {
            Swal.fire({
                icon: 'warning',
                title: 'Location permission required',
                text: 'Please allow browser location access to mark attendance inside the office.',
                confirmButtonColor: '#3157d5'
            });
            radio.checked = false;
        }, {
            enableHighAccuracy: true,
            timeout: 10000,
            maximumAge: 0
        });
    });
});
</script>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
