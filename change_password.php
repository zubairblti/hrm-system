<?php
$pageTitle = 'Change Password';
require_once __DIR__ . '/config.php';
require_login();

$currentEmployee = current_employee();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    $stmt = db()->prepare("SELECT password_hash FROM employees WHERE id = ?");
    $stmt->execute([(int) $currentEmployee['id']]);
    $employee = $stmt->fetch();

    if (!$employee || !verify_employee_password($employee, $currentPassword)) {
        $error = 'Current password is incorrect.';
    } elseif (strlen($newPassword) < 8) {
        $error = 'New password must be at least 8 characters.';
    } elseif ($newPassword !== $confirmPassword) {
        $error = 'New password and confirmation do not match.';
    } else {
        $updateStmt = db()->prepare("UPDATE employees SET password_hash = ? WHERE id = ?");
        $updateStmt->execute([
            password_hash($newPassword, PASSWORD_DEFAULT),
            (int) $currentEmployee['id'],
        ]);
        $message = 'Password changed successfully.';
    }
}

require_once __DIR__ . '/includes/header.php';
?>
<div class="row justify-content-center">
    <div class="col-lg-6 col-xl-5">
        <section class="form-card p-3">
            <h1 class="h4 mb-3">Change Password</h1>

            <?php if ($message): ?><div class="alert alert-success"><?= e($message) ?></div><?php endif; ?>
            <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

            <form method="post" class="row g-3">
                <div class="col-12">
                    <label class="form-label" for="current_password">Current Password</label>
                    <div class="password-field">
                        <input id="current_password" type="password" name="current_password" class="form-control" required>
                        <button class="password-toggle" type="button" data-password-toggle="current_password" aria-label="Show current password" aria-pressed="false">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.5"/><path class="eye-slash" d="m4 4 16 16"/></svg>
                        </button>
                    </div>
                </div>
                <div class="col-12">
                    <label class="form-label" for="new_password">New Password</label>
                    <div class="password-field">
                        <input id="new_password" type="password" name="new_password" class="form-control" minlength="8" required>
                        <button class="password-toggle" type="button" data-password-toggle="new_password" aria-label="Show new password" aria-pressed="false">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.5"/><path class="eye-slash" d="m4 4 16 16"/></svg>
                        </button>
                    </div>
                </div>
                <div class="col-12">
                    <label class="form-label" for="confirm_password">Confirm New Password</label>
                    <div class="password-field">
                        <input id="confirm_password" type="password" name="confirm_password" class="form-control" minlength="8" required>
                        <button class="password-toggle" type="button" data-password-toggle="confirm_password" aria-label="Show password confirmation" aria-pressed="false">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.5"/><path class="eye-slash" d="m4 4 16 16"/></svg>
                        </button>
                    </div>
                </div>
                <div class="col-12">
                    <button class="btn btn-primary w-100">Update Password</button>
                </div>
            </form>
        </section>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
