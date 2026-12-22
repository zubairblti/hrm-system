<?php
$pageTitle = 'Employee Login';
require_once __DIR__ . '/config.php';
ensure_employee_profile_schema();

if (current_employee() !== null && refresh_current_employee()) {
    redirect('index.php');
}

$error = isset($_GET['inactive']) ? 'Your account is not active. Please contact HR or Admin.' : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = db()->prepare("
        SELECT id, employee_code, full_name, email, password_hash, department, designation, role, status, leaving_date
        FROM employees
        WHERE email = ?
        LIMIT 1
    ");
    $stmt->execute([$email]);
    $employee = $stmt->fetch();

    if ($employee && verify_employee_password($employee, $password)) {
        if (employee_has_system_access($employee)) {
            unset($employee['password_hash']);
            session_regenerate_id(true);
            $_SESSION['employee'] = $employee;
            redirect('index.php');
        }

        $error = 'Your account is not active. Please contact HR or Admin.';
    } else {
        $error = 'Invalid email or password.';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | HRM System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/styles.css?v=20261116-6" rel="stylesheet">
</head>
<body class="login-page">
<div class="page-loader" id="pageLoader" aria-hidden="true">
    <div class="page-loader-card" role="status" aria-live="polite"><span class="page-loader-spinner" aria-hidden="true"></span><span>Loading...</span></div>
</div>
<main class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-5">
            <section class="form-card bg-white p-4 shadow-sm">
                <h1 class="h3 mb-1">Employee Login</h1>
                <p class="text-secondary mb-4">Sign in to access the HRM system.</p>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="post" class="row g-3">
                    <div class="col-12">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" required autofocus>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="login_password">Password</label>
                        <div class="password-field">
                            <input id="login_password" type="password" name="password" class="form-control" required>
                            <button class="password-toggle" type="button" data-password-toggle="login_password" aria-label="Show password" aria-pressed="false">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.5"/><path class="eye-slash" d="m4 4 16 16"/></svg>
                            </button>
                        </div>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-primary w-100">Login</button>
                    </div>
                </form>
            </section>
        </div>
    </div>
</main>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="assets/js/app.js?v=20261116-3"></script>
</body>
</html>
