<?php
$pageTitle = 'Holiday Calendar';
require_once __DIR__ . '/config.php';
require_login();
ensure_holiday_schema();

$currentEmployee = current_employee();
$canManageHolidays = is_hr_manager();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManageHolidays) {
    $formType = $_POST['form_type'] ?? '';

    if ($formType === 'save_holiday') {
        $holidayStartDate = $_POST['holiday_start_date'] ?? ($_POST['holiday_date'] ?? '');
        $holidayEndDate = $_POST['holiday_end_date'] ?? $holidayStartDate;
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');

        if (!$holidayStartDate || !$holidayEndDate || !$title) {
            $error = 'Holiday start date, end date, and title are required.';
        } elseif (strtotime($holidayEndDate) < strtotime($holidayStartDate)) {
            $error = 'Holiday end date cannot be before start date.';
        } else {
            $stmt = db()->prepare("
                INSERT INTO national_holidays (holiday_date, title, description, created_by)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    title = VALUES(title),
                    description = VALUES(description),
                    created_by = VALUES(created_by)
            ");
            $holidayDates = date_range_list($holidayStartDate, $holidayEndDate);
            foreach ($holidayDates as $holidayDate) {
                $stmt->execute([
                    $holidayDate,
                    $title,
                    $description ?: null,
                    $currentEmployee['id'],
                ]);
            }

            $dateLabel = $holidayStartDate === $holidayEndDate
                ? $holidayStartDate
                : $holidayStartDate . ' to ' . $holidayEndDate;
            $activeEmployees = db()->query("SELECT id FROM employees WHERE status = 'Active'")->fetchAll();
            foreach ($activeEmployees as $employee) {
                notify_employee(
                    (int) $employee['id'],
                    'Holiday calendar updated',
                    $title . ' has been marked on ' . $dateLabel . '.',
                    'holidays.php?month=' . date('Y-m', strtotime($holidayStartDate))
                );
            }
            redirect('holidays.php?month=' . date('Y-m', strtotime($holidayStartDate)) . '&saved=' . count($holidayDates));
        }
    }

    if ($formType === 'delete_holiday') {
        $holidayId = (int) ($_POST['holiday_id'] ?? 0);
        $stmt = db()->prepare("DELETE FROM national_holidays WHERE id = ?");
        $stmt->execute([$holidayId]);
        $activeEmployees = db()->query("SELECT id FROM employees WHERE status = 'Active'")->fetchAll();
        foreach ($activeEmployees as $employee) {
            notify_employee(
                (int) $employee['id'],
                'Holiday calendar updated',
                'A holiday has been removed from the calendar.',
                'holidays.php?month=' . ($_POST['month'] ?? date('Y-m'))
            );
        }
        redirect('holidays.php?month=' . urlencode($_POST['month'] ?? date('Y-m')) . '&deleted=1');
    }
}

if (!empty($_GET['saved'])) {
    $savedCount = (int) $_GET['saved'];
    $message = $savedCount > 1 ? $savedCount . ' holidays saved.' : 'Holiday saved.';
}

if (!empty($_GET['deleted'])) {
    $message = 'Holiday removed.';
}

$month = $_GET['month'] ?? date('Y-m');
$monthStart = date('Y-m-01', strtotime($month . '-01'));
$monthEnd = date('Y-m-t', strtotime($monthStart));
$previousMonth = date('Y-m', strtotime($monthStart . ' -1 month'));
$nextMonth = date('Y-m', strtotime($monthStart . ' +1 month'));

$holidayStmt = db()->prepare("
    SELECT nh.*, e.full_name created_by_name
    FROM national_holidays nh
    LEFT JOIN employees e ON e.id = nh.created_by
    WHERE nh.holiday_date BETWEEN ? AND ?
    ORDER BY nh.holiday_date
");
$holidayStmt->execute([$monthStart, $monthEnd]);
$holidays = $holidayStmt->fetchAll();
$holidaysByDate = [];
foreach ($holidays as $holiday) {
    $holidaysByDate[$holiday['holiday_date']] = $holiday;
}

$calendarStart = strtotime('monday this week', strtotime($monthStart));
if (date('N', strtotime($monthStart)) === '1') {
    $calendarStart = strtotime($monthStart);
}
$calendarEnd = strtotime('sunday this week', strtotime($monthEnd));

require_once __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">National Holiday Calendar</h1>
        <p class="text-secondary mb-0"><?= e(date('F Y', strtotime($monthStart))) ?></p>
    </div>
    <form method="get" class="d-flex align-items-center gap-2">
        <label class="visually-hidden" for="holiday_month">Month</label>
        <input id="holiday_month" type="month" name="month" class="form-control" value="<?= e($month) ?>" onchange="this.form.submit()">
    </form>
</div>

<?php if ($message): ?><div class="alert alert-success"><?= e($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

<?php if ($canManageHolidays): ?>
    <section class="form-card p-3 mb-4">
        <h2 class="h5 mb-3">Mark Holiday</h2>
        <form method="post" class="row g-3 align-items-end">
            <input type="hidden" name="form_type" value="save_holiday">
            <div class="col-md-3">
                <label class="form-label">Start Date</label>
                <input type="date" name="holiday_start_date" class="form-control" value="<?= e(date('Y-m-d')) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">End Date</label>
                <input type="date" name="holiday_end_date" class="form-control" value="<?= e(date('Y-m-d')) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Holiday Name</label>
                <input name="title" class="form-control" placeholder="National holiday" required>
            </div>
            <div class="col-md-2">
                <label class="form-label">Description</label>
                <input name="description" class="form-control">
            </div>
            <div class="col-md-1">
                <button class="btn btn-primary w-100">Save</button>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="table-card p-3 mb-4">
    <div class="table-responsive">
        <table class="table table-bordered align-top mb-0">
            <thead>
            <tr>
                <th>Mon</th>
                <th>Tue</th>
                <th>Wed</th>
                <th>Thu</th>
                <th>Fri</th>
                <th>Sat</th>
                <th>Sun</th>
            </tr>
            </thead>
            <tbody>
            <?php for ($weekStart = $calendarStart; $weekStart <= $calendarEnd; $weekStart = strtotime('+1 week', $weekStart)): ?>
                <tr>
                    <?php for ($day = 0; $day < 7; $day++): ?>
                        <?php
                            $time = strtotime('+' . $day . ' day', $weekStart);
                            $date = date('Y-m-d', $time);
                            $holiday = $holidaysByDate[$date] ?? null;
                            $inMonth = date('Y-m', $time) === date('Y-m', strtotime($monthStart));
                        ?>
                        <td class="<?= $holiday ? 'table-success' : '' ?> <?= $inMonth ? '' : 'text-secondary bg-light' ?>" style="min-width: 140px; height: 110px;">
                            <div class="fw-semibold"><?= e(date('d', $time)) ?></div>
                            <?php if ($holiday): ?>
                                <div class="badge text-bg-success mt-2"><?= e($holiday['title']) ?></div>
                                <?php if (!empty($holiday['description'])): ?>
                                    <div class="small text-secondary mt-1"><?= e($holiday['description']) ?></div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    <?php endfor; ?>
                </tr>
            <?php endfor; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="table-card p-3">
    <h2 class="h5 mb-3">Holiday List</h2>
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead><tr><th>Date</th><th>Holiday</th><th>Description</th><th>Marked By</th><?php if ($canManageHolidays): ?><th>Action</th><?php endif; ?></tr></thead>
            <tbody>
            <?php foreach ($holidays as $holiday): ?>
                <tr>
                    <td>
                        <div class="fw-semibold"><?= e(date('d M Y', strtotime($holiday['holiday_date']))) ?></div>
                        <div class="small text-secondary"><?= e(date('l', strtotime($holiday['holiday_date']))) ?></div>
                    </td>
                    <td><?= e($holiday['title']) ?></td>
                    <td><?= e($holiday['description'] ?? '-') ?></td>
                    <td><?= e($holiday['created_by_name'] ?? '-') ?></td>
                    <?php if ($canManageHolidays): ?>
                        <td>
                            <form method="post" data-confirm="Remove this holiday?">
                                <input type="hidden" name="form_type" value="delete_holiday">
                                <input type="hidden" name="holiday_id" value="<?= e((string) $holiday['id']) ?>">
                                <input type="hidden" name="month" value="<?= e(date('Y-m', strtotime($monthStart))) ?>">
                                <button class="btn btn-sm btn-outline-danger">Remove</button>
                            </form>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            <?php if (!$holidays): ?>
                <tr><td colspan="<?= $canManageHolidays ? '5' : '4' ?>" class="text-secondary">No holidays marked for this month.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
