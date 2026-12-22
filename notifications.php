<?php
$pageTitle = 'Notifications';
require_once __DIR__ . '/config.php';
require_login();
ensure_notification_schema();

$currentEmployee = current_employee();
$employeeId = (int) $currentEmployee['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formType = $_POST['form_type'] ?? '';

    if ($formType === 'mark_read') {
        $notificationId = (int) ($_POST['notification_id'] ?? 0);
        $stmt = db()->prepare("
            UPDATE employee_notifications
            SET is_read = 1, read_at = NOW()
            WHERE id = ? AND employee_id = ?
        ");
        $stmt->execute([$notificationId, $employeeId]);
    }

    if ($formType === 'mark_all_read') {
        $stmt = db()->prepare("
            UPDATE employee_notifications
            SET is_read = 1, read_at = NOW()
            WHERE employee_id = ? AND is_read = 0
        ");
        $stmt->execute([$employeeId]);
    }

    redirect('notifications.php');
}

$stmt = db()->prepare("
    SELECT *
    FROM employee_notifications
    WHERE employee_id = ?
    ORDER BY is_read ASC, created_at DESC
    LIMIT 100
");
$stmt->execute([$employeeId]);
$notifications = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Notifications</h1>
        <p class="text-secondary mb-0">Your latest HRM updates and actions.</p>
    </div>
    <form method="post">
        <input type="hidden" name="form_type" value="mark_all_read">
        <button class="btn btn-outline-primary">Mark All Read</button>
    </form>
</div>

<section class="table-card p-2 notifications-card">
    <?php foreach ($notifications as $notification): ?>
        <article class="notification-item <?= (int) $notification['is_read'] === 0 ? 'notification-unread' : '' ?>">
            <div class="d-flex flex-wrap justify-content-between gap-2">
                <div>
                    <div class="notification-title"><span class="notification-dot"></span><?= e($notification['title']) ?></div>
                    <div class="small text-secondary"><?= e(date('d M Y H:i', strtotime($notification['created_at']))) ?></div>
                </div>
                <div class="notification-actions d-flex gap-2">
                    <?php if (!empty($notification['link'])): ?>
                        <a class="btn btn-sm btn-outline-primary" href="<?= e($notification['link']) ?>">Open</a>
                    <?php endif; ?>
                    <?php if ((int) $notification['is_read'] === 0): ?>
                        <form method="post">
                            <input type="hidden" name="form_type" value="mark_read">
                            <input type="hidden" name="notification_id" value="<?= e((string) $notification['id']) ?>">
                            <button class="btn btn-sm btn-outline-secondary">Mark Read</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
            <div class="notification-message"><?= e($notification['message']) ?></div>
        </article>
    <?php endforeach; ?>
    <?php if (!$notifications): ?>
        <div class="text-secondary">No notifications yet.</div>
    <?php endif; ?>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
