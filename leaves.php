<?php
$pageTitle = 'Leave Calendar';
require_once __DIR__ . '/config.php';
require_login();
ensure_holiday_schema();
ensure_attendance_schema();

$currentEmployee = current_employee();
$isHrManager = is_hr_manager();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formType = $_POST['form_type'] ?? 'create_leave';

    if ($formType === 'update_leave_status' && $isHrManager) {
        $leaveId = (int) ($_POST['leave_id'] ?? 0);
        $status = $_POST['status'] ?? 'Pending';

        if (!in_array($status, ['Approved', 'Rejected', 'Pending'], true)) {
            redirect('leaves.php');
        }

        $leaveStmt = db()->prepare("
            SELECT lr.*, e.role, e.full_name
            FROM leave_requests lr
            JOIN employees e ON e.id = lr.employee_id
            WHERE lr.id = ?
        ");
        $leaveStmt->execute([$leaveId]);
        $leave = $leaveStmt->fetch();

        if (!$leave || !can_access_employee_record($leave)) {
            redirect('leaves.php');
        }

        $stmt = db()->prepare("UPDATE leave_requests SET status = ? WHERE id = ?");
        $stmt->execute([$status, $leaveId]);

        notify_employee(
            (int) $leave['employee_id'],
            'Leave request ' . strtolower($status),
            'Your ' . $leave['leave_type'] . ' leave from ' . $leave['start_date'] . ' to ' . $leave['end_date'] . ' is now ' . $status . '.',
            'leaves.php?month=' . date('Y-m', strtotime($leave['start_date']))
        );

        redirect('leaves.php?month=' . date('Y-m', strtotime($leave['start_date'])) . '&status_updated=1');
    }

    $employeeId = $isHrManager ? (int) $_POST['employee_id'] : (int) $currentEmployee['id'];
    $status = $isHrManager ? $_POST['status'] : 'Pending';
    $targetStmt = db()->prepare("SELECT id, role FROM employees WHERE id = ?");
    $targetStmt->execute([$employeeId]);
    $targetEmployee = $targetStmt->fetch();

    if (!$targetEmployee || !can_access_employee_record($targetEmployee)) {
        redirect('leaves.php');
    }

    $stmt = db()->prepare("
        INSERT INTO leave_requests (employee_id, leave_type, start_date, end_date, status, reason)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $employeeId,
        $_POST['leave_type'],
        $_POST['start_date'],
        $_POST['end_date'],
        $status,
        $_POST['reason'] ?: null,
    ]);

    $leaveMessage = $_POST['leave_type'] . ' leave from ' . $_POST['start_date'] . ' to ' . $_POST['end_date'] . ' is ' . $status . '.';
    if ($employeeId !== (int) $currentEmployee['id']) {
        notify_employee($employeeId, 'Leave record updated', $leaveMessage, 'leaves.php?month=' . date('Y-m', strtotime($_POST['start_date'])));
    }

    if (employee_role($targetEmployee) === 'Admin') {
        notify_admins(
            'Admin leave request added',
            ($currentEmployee['full_name'] ?? 'Employee') . ' added ' . $leaveMessage,
            'leaves.php?month=' . date('Y-m', strtotime($_POST['start_date'])),
            [(int) $currentEmployee['id']]
        );
    } else {
        notify_hr_and_admin(
            'Leave request added',
            ($currentEmployee['full_name'] ?? 'Employee') . ' added ' . $leaveMessage,
            'leaves.php?month=' . date('Y-m', strtotime($_POST['start_date'])),
            [(int) $currentEmployee['id']]
        );
    }
    redirect('leaves.php?month=' . date('Y-m', strtotime($_POST['start_date'])));
}

require_once __DIR__ . '/includes/header.php';
$month = $_GET['month'] ?? date('Y-m');
$firstDay = new DateTime($month . '-01');
$daysInMonth = (int) $firstDay->format('t');
$startWeekday = (int) $firstDay->format('N');
$monthStart = $firstDay->format('Y-m-01');
$monthEnd = $firstDay->format('Y-m-t');
$queryStart = date('Y-m-d', strtotime($monthStart . ' -14 days'));
$queryEnd = date('Y-m-d', strtotime($monthEnd . ' +14 days'));

$employees = $isHrManager ? db()->query("SELECT id, full_name, role, hire_date, leaving_date FROM employees WHERE " . employee_visibility_sql('employees') . " ORDER BY full_name")->fetchAll() : [];
$calendarEmployees = $employees;
if (!$isHrManager) {
    $employeeStmt = db()->prepare("SELECT id, full_name, role, hire_date, leaving_date FROM employees WHERE id = ?");
    $employeeStmt->execute([(int) $currentEmployee['id']]);
    $calendarEmployees = $employeeStmt->fetchAll();
}

if ($isHrManager) {
    $stmt = db()->prepare("
        SELECT lr.*, e.full_name
        FROM leave_requests lr
        JOIN employees e ON e.id = lr.employee_id
        WHERE lr.start_date <= ? AND lr.end_date >= ? AND " . employee_visibility_sql('e') . "
        ORDER BY lr.start_date
    ");
    $stmt->execute([$queryEnd, $queryStart]);
} else {
    $stmt = db()->prepare("
        SELECT lr.*, e.full_name
        FROM leave_requests lr
        JOIN employees e ON e.id = lr.employee_id
        WHERE lr.start_date <= ? AND lr.end_date >= ? AND lr.employee_id = ?
        ORDER BY lr.start_date
    ");
    $stmt->execute([$queryEnd, $queryStart, $currentEmployee['id']]);
}

$leaves = $stmt->fetchAll();

$pendingLeaves = [];
if ($isHrManager) {
    $pendingStmt = db()->prepare("
        SELECT lr.*, e.full_name, e.department, e.designation
        FROM leave_requests lr
        JOIN employees e ON e.id = lr.employee_id
        WHERE lr.status = 'Pending' AND " . employee_visibility_sql('e') . "
        ORDER BY lr.start_date ASC, lr.created_at ASC
    ");
    $pendingStmt->execute();
    $pendingLeaves = $pendingStmt->fetchAll();
}

$leavesByDate = [];
$approvedLeavesByEmployee = [];
foreach ($leaves as $leave) {
    if ($leave['status'] === 'Approved') {
        $approvedLeavesByEmployee[(int) $leave['employee_id']][] = $leave;
    }

    $periodStart = max(strtotime($leave['start_date']), strtotime($monthStart));
    $periodEnd = min(strtotime($leave['end_date']), strtotime($monthEnd));
    for ($time = $periodStart; $time <= $periodEnd; $time = strtotime('+1 day', $time)) {
        $leavesByDate[date('Y-m-d', $time)][] = $leave;
    }
}

$sandwichLeavesByDate = [];
foreach ($approvedLeavesByEmployee as $employeeLeaves) {
    $firstLeave = $employeeLeaves[0];
    foreach (sandwich_leave_date_set($employeeLeaves) as $date => $_) {
        if ($date < $monthStart || $date > $monthEnd) {
            continue;
        }

        $sandwichLeavesByDate[$date][] = [
            'full_name' => $firstLeave['full_name'],
            'leave_type' => 'Sandwich Unpaid',
            'status' => 'Approved',
        ];
    }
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

$attendanceEnd = min($monthEnd, date('Y-m-d', strtotime(local_date('Y-m-d') . ' -1 day')));
if ($attendanceEnd >= $monthStart && $calendarEmployees) {
    $attendanceStmt = db()->prepare("
        SELECT employee_id, attendance_date, end_time
        FROM employee_attendance
        WHERE attendance_date BETWEEN ? AND ?
    ");
    $attendanceStmt->execute([$monthStart, $attendanceEnd]);
    $attendanceByEmployeeDate = [];
    foreach ($attendanceStmt->fetchAll() as $attendance) {
        $attendanceByEmployeeDate[(int) $attendance['employee_id']][$attendance['attendance_date']] = $attendance;
    }

    $approvedLeaveDatesByEmployee = [];
    foreach ($approvedLeavesByEmployee as $employeeId => $employeeLeaves) {
        foreach ($employeeLeaves as $leave) {
            foreach (date_range_list($leave['start_date'], $leave['end_date']) as $date) {
                if ($date >= $monthStart && $date <= $attendanceEnd) {
                    $approvedLeaveDatesByEmployee[$employeeId][$date] = true;
                }
            }
        }

        foreach (sandwich_leave_date_set($employeeLeaves) as $date => $_) {
            if ($date >= $monthStart && $date <= $attendanceEnd) {
                $approvedLeaveDatesByEmployee[$employeeId][$date] = true;
            }
        }
    }

    foreach ($calendarEmployees as $employee) {
        $employeeId = (int) $employee['id'];
        $hireDate = $employee['hire_date'] ?: $monthStart;
        $leavingDate = $employee['leaving_date'] ?: null;

        foreach (date_range_list($monthStart, $attendanceEnd) as $date) {
            if ($date < $hireDate || ($leavingDate !== null && $date > $leavingDate)) {
                continue;
            }

            if (!is_attendance_working_day($date, $holidaysByDate, $employeeId)) {
                continue;
            }

            $attendance = $attendanceByEmployeeDate[$employeeId][$date] ?? null;
            if ($attendance && !empty($attendance['end_time'])) {
                continue;
            }

            if (isset($approvedLeaveDatesByEmployee[$employeeId][$date])) {
                continue;
            }

            $leavesByDate[$date][] = [
                'full_name' => $employee['full_name'],
                'leave_type' => 'Unpaid Leave',
                'status' => 'Approved',
            ];
        }
    }
}

$previousMonth = (clone $firstDay)->modify('-1 month')->format('Y-m');
$nextMonth = (clone $firstDay)->modify('+1 month')->format('Y-m');
$message = !empty($_GET['status_updated']) ? 'Leave request status updated.' : '';
?>
<div class="row g-4">
    <div class="col-xl-3">
        <section class="form-card p-3">
            <h1 class="h4 mb-3">Mark Leave</h1>
            <form method="post" class="row g-3">
                <?php if ($isHrManager): ?>
                    <div class="col-12">
                        <label class="form-label">Employee</label>
                        <select name="employee_id" class="form-select" required>
                            <?php foreach ($employees as $employee): ?>
                                <option value="<?= e((string) $employee['id']) ?>"><?= e($employee['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php else: ?>
                    <div class="col-12">
                        <label class="form-label">Employee</label>
                        <input class="form-control" value="<?= e($currentEmployee['full_name']) ?>" readonly>
                    </div>
                <?php endif; ?>
                <div class="col-12">
                    <label class="form-label">Leave Type</label>
                    <select name="leave_type" class="form-select">
                        <option>Annual</option><option>Sick</option><option>Casual</option><option>Unpaid</option><option>Other</option>
                    </select>
                </div>
                <div class="col-md-6 col-xl-12">
                    <label class="form-label">Start Date</label>
                    <input type="date" name="start_date" class="form-control" required>
                </div>
                <div class="col-md-6 col-xl-12">
                    <label class="form-label">End Date</label>
                    <input type="date" name="end_date" class="form-control" required>
                </div>
                <?php if ($isHrManager): ?>
                    <div class="col-12">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option>Pending</option><option>Approved</option><option>Rejected</option>
                        </select>
                    </div>
                <?php endif; ?>
                <div class="col-12">
                    <label class="form-label">Reason</label>
                    <textarea name="reason" class="form-control" rows="3"></textarea>
                </div>
                <div class="col-12">
                    <button class="btn btn-primary w-100">Save Leave</button>
                </div>
            </form>
        </section>
    </div>
    <div class="col-xl-9">
        <?php if ($message): ?><div class="alert alert-success"><?= e($message) ?></div><?php endif; ?>
        <?php if ($isHrManager): ?>
            <section class="table-card p-3 mb-4">
                <h2 class="h5 mb-3">Pending Leave Requests</h2>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                        <tr><th>Employee</th><th>Type</th><th>Dates</th><th>Reason</th><th>Action</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($pendingLeaves as $leave): ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold"><?= e($leave['full_name']) ?></div>
                                    <div class="small text-secondary"><?= e($leave['department']) ?> · <?= e($leave['designation']) ?></div>
                                </td>
                                <td><?= e($leave['leave_type']) ?></td>
                                <td>
                                    <div><?= e($leave['start_date']) ?> to <?= e($leave['end_date']) ?></div>
                                    <div class="small text-secondary"><?= e((string) (count(date_range_list($leave['start_date'], $leave['end_date'])))) ?> days</div>
                                </td>
                                <td><?= e($leave['reason'] ?: '-') ?></td>
                                <td>
                                    <div class="d-flex flex-wrap gap-2">
                                        <form method="post">
                                            <input type="hidden" name="form_type" value="update_leave_status">
                                            <input type="hidden" name="leave_id" value="<?= e((string) $leave['id']) ?>">
                                            <input type="hidden" name="status" value="Approved">
                                            <button class="btn btn-sm btn-success">Approve</button>
                                        </form>
                                        <form method="post">
                                            <input type="hidden" name="form_type" value="update_leave_status">
                                            <input type="hidden" name="leave_id" value="<?= e((string) $leave['id']) ?>">
                                            <input type="hidden" name="status" value="Rejected">
                                            <button class="btn btn-sm btn-outline-danger">Reject</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$pendingLeaves): ?>
                            <tr><td colspan="5" class="text-secondary">No pending leave requests.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>

        <section class="calendar-shell p-3">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <h2 class="h4 mb-0"><?= e($firstDay->format('F Y')) ?></h2>
                <form method="get" class="d-flex align-items-center gap-2">
                    <label class="visually-hidden" for="leave_month">Month</label>
                    <input id="leave_month" type="month" name="month" class="form-control" value="<?= e($month) ?>" onchange="this.form.submit()">
                </form>
            </div>
            <div class="calendar-grid">
                <?php foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $dayName): ?>
                    <div class="calendar-head"><?= e($dayName) ?></div>
                <?php endforeach; ?>
                <?php for ($blank = 1; $blank < $startWeekday; $blank++): ?>
                    <div class="calendar-day bg-light"></div>
                <?php endfor; ?>
                <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
                    <?php
                        $date = $firstDay->format('Y-m-') . str_pad((string) $day, 2, '0', STR_PAD_LEFT);
                        $holiday = $holidaysByDate[$date] ?? null;
                    ?>
                    <div class="calendar-day <?= $holiday ? 'table-success' : '' ?>">
                        <div class="calendar-date"><?= e((string) $day) ?></div>
                        <?php if ($holiday): ?>
                            <span class="leave-pill approved">
                                Holiday · <?= e($holiday['title']) ?>
                            </span>
                            <?php if (!empty($holiday['description'])): ?>
                                <div class="small text-secondary mt-1"><?= e($holiday['description']) ?></div>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php foreach ($leavesByDate[$date] ?? [] as $leave): ?>
                            <span class="leave-pill <?= e(strtolower($leave['status'])) ?>">
                                <?= e($leave['full_name']) ?> · <?= e($leave['leave_type']) ?>
                            </span>
                        <?php endforeach; ?>
                        <?php foreach ($sandwichLeavesByDate[$date] ?? [] as $leave): ?>
                            <span class="leave-pill approved">
                                <?= e($leave['full_name']) ?> · <?= e($leave['leave_type']) ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                <?php endfor; ?>
            </div>
        </section>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
