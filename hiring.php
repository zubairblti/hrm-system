<?php
$pageTitle = 'Hiring';
require_once __DIR__ . '/config.php';
require_hr_manager();

$currentEmployee = current_employee();
$canManageHiringStage = is_hr_manager();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($_POST['form_type'] === 'job' && $canManageHiringStage) {
        $stmt = db()->prepare("INSERT INTO job_openings (title, department, status) VALUES (?, ?, ?)");
        $stmt->execute([$_POST['title'], $_POST['department'], $_POST['status']]);
    }

    if ($_POST['form_type'] === 'stage' && $canManageHiringStage) {
        $stmt = db()->prepare("UPDATE candidates SET stage = ?, notes = ? WHERE id = ?");
        $stmt->execute([
            $_POST['stage'],
            $_POST['notes'] ?: null,
            $_POST['candidate_id'],
        ]);
    }

    redirect('hiring.php');
}

require_once __DIR__ . '/includes/header.php';
$jobs = db()->query("SELECT * FROM job_openings ORDER BY created_at DESC")->fetchAll();
$candidates = db()->query("
    SELECT c.*, j.title job_title
    FROM candidates c
    JOIN job_openings j ON j.id = c.job_id
    ORDER BY c.created_at DESC
")->fetchAll();
?>
<div class="row g-4">
    <div class="col-xl-4">
        <?php if ($canManageHiringStage): ?>
            <section class="form-card p-3 mb-4">
                <h1 class="h4 mb-3">Create Job Opening</h1>
                <form method="post" class="row g-3">
                    <input type="hidden" name="form_type" value="job">
                    <div class="col-12">
                        <label class="form-label">Job Title</label>
                        <input name="title" class="form-control" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Department</label>
                        <input name="department" class="form-control" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option>Open</option><option>Paused</option><option>Closed</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-primary w-100">Save Job</button>
                    </div>
                </form>
            </section>
        <?php endif; ?>

        <section class="form-card p-3">
            <h2 class="h4 mb-3">Candidate Application</h2>
            <p class="text-secondary mb-3">Candidates fill the public form. HR managers update stages from this backend.</p>
            <a class="btn btn-outline-primary w-100" href="apply.php" target="_blank">Open Public Form</a>
        </section>
    </div>
    <div class="col-xl-8">
        <section class="table-card p-3 mb-4">
            <h2 class="h4 mb-3">Job Openings</h2>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead><tr><th>Title</th><th>Department</th><th>Status</th><th>Created</th></tr></thead>
                    <tbody>
                    <?php foreach ($jobs as $job): ?>
                        <tr>
                            <td><?= e($job['title']) ?></td>
                            <td><?= e($job['department']) ?></td>
                            <td><span class="badge text-bg-success"><?= e($job['status']) ?></span></td>
                            <td><?= e($job['created_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$jobs): ?>
                        <tr><td colspan="4" class="text-secondary">No job openings found.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="table-card p-3">
            <h2 class="h4 mb-3">Candidates</h2>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                    <tr>
                        <th>Application No.</th>
                        <th>Name</th>
                        <th>Position</th>
                        <th>Experience</th>
                        <?php if ($canManageHiringStage): ?><th>Stage</th><?php endif; ?>
                        <th>Details</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($candidates as $candidate): ?>
                        <tr>
                            <td><?= e($candidate['employee_number']) ?></td>
                            <td>
                                <div class="fw-semibold"><?= e($candidate['full_name']) ?></div>
                                <div class="small text-secondary"><?= e($candidate['email']) ?></div>
                                <div class="small text-secondary"><?= e($candidate['phone']) ?></div>
                            </td>
                            <td>
                                <div><?= e($candidate['position_applied_for']) ?></div>
                                <div class="small text-secondary"><?= e($candidate['job_title']) ?></div>
                            </td>
                            <td><?= e((string) $candidate['experience_years']) ?></td>
                            <?php if ($canManageHiringStage): ?>
                                <td><span class="badge badge-soft"><?= e($candidate['stage']) ?></span></td>
                            <?php endif; ?>
                            <td>
                                <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#candidate-<?= e((string) $candidate['id']) ?>">
                                    View
                                </button>
                            </td>
                        </tr>
                        <tr class="collapse" id="candidate-<?= e((string) $candidate['id']) ?>">
                            <td colspan="<?= $canManageHiringStage ? '6' : '5' ?>">
                                <div class="row g-3 small">
                                    <?php if ($canManageHiringStage): ?>
                                        <div class="col-12">
                                            <form method="post" class="row g-2 align-items-end">
                                                <input type="hidden" name="form_type" value="stage">
                                                <input type="hidden" name="candidate_id" value="<?= e((string) $candidate['id']) ?>">
                                                <div class="col-md-4">
                                                    <label class="form-label">Stage</label>
                                                    <select name="stage" class="form-select form-select-sm">
                                                        <?php foreach (['Waiting', 'Hired', 'Soft Reject', 'Hard Reject'] as $stage): ?>
                                                            <option <?= $candidate['stage'] === $stage ? 'selected' : '' ?>><?= e($stage) ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label">HR Notes</label>
                                                    <input name="notes" class="form-control form-control-sm" value="<?= e($candidate['notes']) ?>">
                                                </div>
                                                <div class="col-md-2">
                                                    <button class="btn btn-sm btn-primary w-100">Update</button>
                                                </div>
                                            </form>
                                        </div>
                                    <?php endif; ?>
                                    <div class="col-md-4"><span class="fw-semibold">Expected Salary:</span> <?= e($candidate['expected_salary'] !== null ? money($candidate['expected_salary']) : '') ?></div>
                                    <div class="col-md-4"><span class="fw-semibold">Start Date:</span> <?= e($candidate['start_date']) ?></div>
                                    <div class="col-md-4"><span class="fw-semibold">Current Employer:</span> <?= e($candidate['current_employer']) ?></div>
                                    <div class="col-md-6"><span class="fw-semibold">Qualification:</span> <?= e($candidate['qualification']) ?></div>
                                    <div class="col-md-6"><span class="fw-semibold">Skills:</span> <?= e($candidate['skills']) ?></div>
                                    <div class="col-12"><span class="fw-semibold">Address:</span> <?= e($candidate['address']) ?></div>
                                    <div class="col-12"><span class="fw-semibold">Interest:</span> <?= e($candidate['interest_reason']) ?></div>
                                    <div class="col-12"><span class="fw-semibold">Past Work Frustration:</span> <?= e($candidate['past_work_frustration']) ?></div>
                                    <div class="col-12"><span class="fw-semibold">Long Term Goals:</span> <?= e($candidate['long_term_goals']) ?></div>
                                    <div class="col-12"><span class="fw-semibold">Strength / Weakness:</span> <?= e($candidate['strength_weakness']) ?></div>
                                    <div class="col-12"><span class="fw-semibold">Notes:</span> <?= e($candidate['notes']) ?></div>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$candidates): ?>
                        <tr><td colspan="<?= $canManageHiringStage ? '6' : '5' ?>" class="text-secondary">No candidates found.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
