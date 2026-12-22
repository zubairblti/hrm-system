<?php
$pageTitle = 'Candidate Application';
require_once __DIR__ . '/config.php';

$successApplicationNumber = '';
$error = '';

function generate_application_number(): string
{
    return 'APP-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

$jobs = db()->query("SELECT * FROM job_openings WHERE status = 'Open' ORDER BY title")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$jobs) {
        $error = 'No open positions are available right now.';
    } else {
        $stmt = db()->prepare("
            INSERT INTO candidates (
                job_id, employee_number, full_name, phone, email, position_applied_for,
                expected_salary, start_date, address, experience_years, current_employer,
                qualification, skills, interest_reason, past_work_frustration,
                long_term_goals, strength_weakness, stage, notes
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Waiting', NULL)
        ");

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $applicationNumber = generate_application_number();

            try {
                $stmt->execute([
                    $_POST['job_id'],
                    $applicationNumber,
                    $_POST['full_name'],
                    $_POST['phone'] ?: null,
                    $_POST['email'],
                    $_POST['position_applied_for'],
                    $_POST['expected_salary'] ?: null,
                    $_POST['start_date'] ?: null,
                    $_POST['address'] ?: null,
                    $_POST['experience_years'] ?: null,
                    $_POST['current_employer'] ?: null,
                    $_POST['qualification'] ?: null,
                    $_POST['skills'] ?: null,
                    $_POST['interest_reason'] ?: null,
                    $_POST['past_work_frustration'] ?: null,
                    $_POST['long_term_goals'] ?: null,
                    $_POST['strength_weakness'] ?: null,
                ]);

                $successApplicationNumber = $applicationNumber;
                break;
            } catch (PDOException $exception) {
                if ($exception->getCode() !== '23000' || $attempt === 4) {
                    $error = 'Your application could not be submitted. Please try again.';
                    break;
                }
            }
        }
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
    <div class="page-loader-card" role="status" aria-live="polite"><span class="page-loader-spinner" aria-hidden="true"></span><span>Submitting...</span></div>
</div>
<main class="container py-5">
    <div class="row justify-content-center">
        <div class="col-xl-8">
            <section class="form-card bg-white p-4 shadow-sm">
                <h1 class="h3 mb-1">Candidate Application</h1>
                <p class="text-secondary mb-4">Complete the form below to apply for an open position.</p>

                <?php if ($successApplicationNumber): ?>
                    <div class="alert alert-success">
                        Application submitted. Your application number is <strong><?= e($successApplicationNumber) ?></strong>.
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= e($error) ?></div>
                <?php endif; ?>

                <?php if (!$successApplicationNumber): ?>
                    <form method="post" class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Job Opening</label>
                            <select name="job_id" class="form-select" required <?= !$jobs ? 'disabled' : '' ?>>
                                <?php foreach ($jobs as $job): ?>
                                    <option value="<?= e((string) $job['id']) ?>"><?= e($job['title']) ?> - <?= e($job['department']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Position Applied For</label>
                            <input name="position_applied_for" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Name</label>
                            <input name="full_name" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Phone</label>
                            <input name="phone" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Expected Salary</label>
                            <input type="number" step="0.01" name="expected_salary" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Start Date</label>
                            <input type="date" name="start_date" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">No. of Experience</label>
                            <input type="number" step="0.1" min="0" name="experience_years" class="form-control">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Address</label>
                            <textarea name="address" class="form-control" rows="2"></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Current Employer</label>
                            <input name="current_employer" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Qualification</label>
                            <input name="qualification" class="form-control">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Skills</label>
                            <textarea name="skills" class="form-control" rows="2"></textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Why are you interested in this position?</label>
                            <textarea name="interest_reason" class="form-control" rows="3"></textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label">What have you found to be frustrating about work in the past?</label>
                            <textarea name="past_work_frustration" class="form-control" rows="3"></textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Please share a little about your long term career goals. How does this position fit into your plans for the future?</label>
                            <textarea name="long_term_goals" class="form-control" rows="3"></textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label">What is your greatest strength and your current weakness? Share an example of how these have influenced your career.</label>
                            <textarea name="strength_weakness" class="form-control" rows="3"></textarea>
                        </div>
                        <div class="col-12">
                            <button class="btn btn-primary w-100" <?= !$jobs ? 'disabled' : '' ?>>Submit Application</button>
                        </div>
                    </form>
                <?php endif; ?>
            </section>
        </div>
    </div>
</main>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="assets/js/app.js?v=20261119-1"></script>
</body>
</html>

