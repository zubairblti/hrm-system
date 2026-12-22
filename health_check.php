<?php
define('HRM_HEALTH_CHECK', true);
require_once __DIR__ . '/config.php';

$checks = [];
$checks[] = ['PHP version', PHP_VERSION, version_compare(PHP_VERSION, '7.4.0', '>=')];
$checks[] = ['PDO extension', extension_loaded('pdo') ? 'Loaded' : 'Missing', extension_loaded('pdo')];
$checks[] = ['PDO MySQL extension', extension_loaded('pdo_mysql') ? 'Loaded' : 'Missing', extension_loaded('pdo_mysql')];

$databaseOk = false;
$databaseMessage = 'Not checked';

try {
    $pdo = db();
    $databaseMessage = 'Connected';
    $databaseOk = true;

    $tableStmt = $pdo->query("SHOW TABLES LIKE 'employees'");
    $employeesTableOk = (bool) $tableStmt->fetch();
} catch (Throwable $exception) {
    $databaseMessage = $exception->getMessage();
    $employeesTableOk = false;
}

$checks[] = ['Database connection', $databaseMessage, $databaseOk];
$checks[] = ['Employees table', $employeesTableOk ? 'Found' : 'Missing', $employeesTableOk];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>HRM Health Check</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<main class="container py-5">
    <section class="bg-white rounded shadow-sm p-4">
        <h1 class="h3 mb-4">HRM Health Check</h1>
        <table class="table align-middle">
            <thead><tr><th>Check</th><th>Result</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($checks as $check): ?>
                <tr>
                    <td><?= e($check[0]) ?></td>
                    <td><?= e($check[1]) ?></td>
                    <td><span class="badge <?= $check[2] ? 'text-bg-success' : 'text-bg-danger' ?>"><?= $check[2] ? 'OK' : 'Fix' ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="text-secondary mb-0">Delete this file after deployment testing if you do not want it public.</p>
    </section>
</main>
</body>
</html>
