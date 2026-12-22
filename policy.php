<?php
$pageTitle = 'Policy & Terms';
require_once __DIR__ . '/config.php';
require_login();
ensure_policy_schema();

$currentEmployee = current_employee();
$policyVersion = '2026-05';
$message = '';
$error = '';
$employees = is_admin()
    ? db()->query("SELECT id, employee_code, full_name, department FROM employees ORDER BY full_name")->fetchAll()
    : [];

$ackStmt = db()->prepare("SELECT * FROM employee_policy_acknowledgements WHERE employee_id = ?");
$ackStmt->execute([(int) $currentEmployee['id']]);
$myAcknowledgement = $ackStmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_type'] ?? '') === 'upload_document' && is_admin()) {
    $titles = $_POST['document_title'] ?? [];
    $files = $_FILES['policy_files'] ?? null;
    $assignedEmployeeIds = array_map('intval', $_POST['employee_ids'] ?? []);

    if ($files && !empty($files['name'][0])) {
        $allowedExtensions = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'webp'];
        $uploadDir = __DIR__ . '/uploads/policies';

        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        foreach ($files['name'] as $index => $originalName) {
            if (($files['error'][$index] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                continue;
            }

            $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            if (!in_array($extension, $allowedExtensions, true) || ($files['size'][$index] ?? 0) > 10 * 1024 * 1024) {
                continue;
            }

            $safeName = 'policy-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '-' . $index . '.' . $extension;
            $targetPath = $uploadDir . '/' . $safeName;

            if (move_uploaded_file($files['tmp_name'][$index], $targetPath)) {
                $title = trim($titles[$index] ?? '') ?: pathinfo($originalName, PATHINFO_FILENAME);
                $stmt = db()->prepare("
                    INSERT INTO policy_documents (title, file_path, original_name, uploaded_by)
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->execute([
                    $title,
                    'uploads/policies/' . $safeName,
                    $originalName,
                    (int) $currentEmployee['id'],
                ]);
                $documentId = (int) db()->lastInsertId();

                if ($assignedEmployeeIds) {
                    $assignmentStmt = db()->prepare("
                        INSERT IGNORE INTO policy_document_assignments (document_id, employee_id)
                        VALUES (?, ?)
                    ");

                    foreach ($assignedEmployeeIds as $employeeId) {
                        $assignmentStmt->execute([$documentId, $employeeId]);
                        notify_employee(
                            $employeeId,
                            'New HR document assigned',
                            'A document has been assigned to you: ' . $title,
                            'policy.php'
                        );
                    }
                }
            }
        }

        redirect('policy.php?uploaded=1');
    }

    $error = 'Please choose at least one valid document.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_type'] ?? '') === 'assign_document' && is_admin()) {
    $documentId = (int) ($_POST['document_id'] ?? 0);
    $assignedEmployeeIds = array_map('intval', $_POST['employee_ids'] ?? []);
    $documentStmt = db()->prepare("SELECT title FROM policy_documents WHERE id = ?");
    $documentStmt->execute([$documentId]);
    $document = $documentStmt->fetch();
    $documentTitle = $document['title'] ?? 'HR document';

    $deleteStmt = db()->prepare("DELETE FROM policy_document_assignments WHERE document_id = ?");
    $deleteStmt->execute([$documentId]);

    if ($assignedEmployeeIds) {
        $assignmentStmt = db()->prepare("
            INSERT IGNORE INTO policy_document_assignments (document_id, employee_id)
            VALUES (?, ?)
        ");

        foreach ($assignedEmployeeIds as $employeeId) {
            $assignmentStmt->execute([$documentId, $employeeId]);
            notify_employee(
                $employeeId,
                'HR document assignment updated',
                'You can now view: ' . $documentTitle,
                'policy.php'
            );
        }
    }

    redirect('policy.php?assigned=1');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_type'] ?? '') === 'agreement' && !$myAcknowledgement) {
    $agreement = $_POST['agreement'] ?? '';

    if ($agreement === 'agreed') {
        $stmt = db()->prepare("
            INSERT INTO employee_policy_acknowledgements (employee_id, agreed_at, policy_version)
            VALUES (?, NOW(), ?)
        ");
        $stmt->execute([(int) $currentEmployee['id'], $policyVersion]);
        if (employee_role($currentEmployee) === 'Admin') {
            notify_admins(
                'Admin policy agreement completed',
                ($currentEmployee['full_name'] ?? 'Employee') . ' agreed to policy version ' . $policyVersion . '.',
                'policy.php',
                [(int) $currentEmployee['id']]
            );
        } else {
            notify_hr_and_admin(
                'Policy agreement completed',
                ($currentEmployee['full_name'] ?? 'Employee') . ' agreed to policy version ' . $policyVersion . '.',
                'policy.php',
                [(int) $currentEmployee['id']]
            );
        }
        redirect('policy.php?agreed=1');
    }
}

if (!empty($_GET['agreed'])) {
    $message = 'Policy and terms accepted.';
    $ackStmt->execute([(int) $currentEmployee['id']]);
    $myAcknowledgement = $ackStmt->fetch();
}

if (!empty($_GET['uploaded'])) {
    $message = 'Policy document uploaded.';
}

if (!empty($_GET['assigned'])) {
    $message = 'Document assignment updated.';
}

if (is_admin()) {
    $policyDocuments = db()->query("
        SELECT pd.*, e.full_name uploaded_by_name,
               COUNT(pda.employee_id) assigned_count,
               GROUP_CONCAT(pda.employee_id ORDER BY pda.employee_id) assigned_ids,
               GROUP_CONCAT(emp.full_name ORDER BY emp.full_name SEPARATOR ', ') assigned_names
        FROM policy_documents pd
        LEFT JOIN employees e ON e.id = pd.uploaded_by
        LEFT JOIN policy_document_assignments pda ON pda.document_id = pd.id
        LEFT JOIN employees emp ON emp.id = pda.employee_id
        GROUP BY pd.id, pd.title, pd.file_path, pd.original_name, pd.uploaded_by, pd.created_at, e.full_name
        ORDER BY pd.created_at DESC
    ")->fetchAll();
} else {
    $documentStmt = db()->prepare("
        SELECT pd.*, e.full_name uploaded_by_name
        FROM policy_documents pd
        JOIN policy_document_assignments pda ON pda.document_id = pd.id
        LEFT JOIN employees e ON e.id = pd.uploaded_by
        WHERE pda.employee_id = ?
        ORDER BY pd.created_at DESC
    ");
    $documentStmt->execute([(int) $currentEmployee['id']]);
    $policyDocuments = $documentStmt->fetchAll();
}

$acknowledgementRows = [];
if (is_hr_manager()) {
    $rows = db()->query("
        SELECT e.id, e.employee_code, e.full_name, e.department, e.designation, e.role,
               epa.agreed_at, epa.policy_version
        FROM employees e
        LEFT JOIN employee_policy_acknowledgements epa ON epa.employee_id = e.id
        WHERE " . employee_visibility_sql('e') . "
        ORDER BY e.full_name
    ")->fetchAll();
    $acknowledgementRows = $rows;
}

require_once __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Company Policy & Terms</h1>
        <p class="text-secondary mb-0">Policy version <?= e($policyVersion) ?></p>
    </div>
    <?php if ($myAcknowledgement): ?>
        <span class="badge text-bg-success fs-6">Agreed <?= e(date('Y-m-d H:i', strtotime($myAcknowledgement['agreed_at']))) ?></span>
    <?php else: ?>
        <span class="badge text-bg-danger fs-6">Agreement Pending</span>
    <?php endif; ?>
</div>

<?php if ($message): ?><div class="alert alert-success"><?= e($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

<?php if (is_admin()): ?>
    <section class="form-card p-3 mb-4">
        <h2 class="h5 mb-3">Upload Policy Documents</h2>
        <form method="post" enctype="multipart/form-data" class="row g-3">
            <input type="hidden" name="form_type" value="upload_document">
            <div class="col-md-6">
                <label class="form-label">Document Title</label>
                <input name="document_title[]" class="form-control" placeholder="Employee Handbook">
            </div>
            <div class="col-md-6">
                <label class="form-label">Document File</label>
                <input type="file" name="policy_files[]" class="form-control" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.webp" multiple required>
                <div class="form-text">PDF, DOC, DOCX, JPG, PNG, or WEBP up to 10MB each.</div>
            </div>
            <div class="col-12">
                <label class="form-label">Show To Employees</label>
                <select name="employee_ids[]" class="form-select" multiple size="6" required>
                    <?php foreach ($employees as $employee): ?>
                        <option value="<?= e((string) $employee['id']) ?>">
                            <?= e($employee['full_name']) ?> (<?= e($employee['employee_code']) ?>) - <?= e($employee['department']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12">
                <button class="btn btn-primary">Upload Documents</button>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="table-card p-3 mb-4 policy-documents-card">
    <h2 class="h5 mb-3">Policy Documents</h2>
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead><tr><th>Document</th><th>Uploaded By</th><th>Date</th><?php if (is_admin()): ?><th>Assigned To</th><?php endif; ?><th>Action</th></tr></thead>
            <tbody>
            <?php foreach ($policyDocuments as $document): ?>
                <?php $assignedIds = array_filter(explode(',', (string) ($document['assigned_ids'] ?? ''))); ?>
                <tr>
                    <td>
                        <div class="fw-semibold"><?= e($document['title']) ?></div>
                        <div class="small text-secondary"><?= e($document['original_name']) ?></div>
                    </td>
                    <td><?= e($document['uploaded_by_name'] ?: 'System') ?></td>
                    <td><?= e(date('Y-m-d H:i', strtotime($document['created_at']))) ?></td>
                    <?php if (is_admin()): ?>
                        <td>
                            <form method="post" class="d-grid gap-2">
                                <input type="hidden" name="form_type" value="assign_document">
                                <input type="hidden" name="document_id" value="<?= e((string) $document['id']) ?>">
                                <select name="employee_ids[]" class="form-select form-select-sm" multiple size="4">
                                    <?php foreach ($employees as $employee): ?>
                                        <option value="<?= e((string) $employee['id']) ?>" <?= in_array((string) $employee['id'], $assignedIds, true) ? 'selected' : '' ?>>
                                            <?= e($employee['full_name']) ?> (<?= e($employee['employee_code']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="small text-secondary"><?= e((string) ($document['assigned_count'] ?? 0)) ?> assigned</div>
                                <button class="btn btn-sm btn-outline-primary">Update</button>
                            </form>
                        </td>
                    <?php endif; ?>
                    <td><a class="btn btn-sm btn-outline-primary" href="<?= e($document['file_path']) ?>" target="_blank">View</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$policyDocuments): ?>
                <tr><td colspan="<?= is_admin() ? '5' : '4' ?>" class="text-secondary">No policy documents uploaded.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="table-card p-3 mb-4 policy-terms-card">
    <h2 class="h5 mb-3">Employment Terms & Conditions</h2>
    <div class="row g-4 policy-terms-grid">
        <div class="col-lg-6 policy-terms-column">
            <h3 class="h6">Employee Role & Responsibilities</h3>
            <p>We are pleased to extend to you the following offer of employment with CoderKod, Inc. You are required to work established hours as determined by the CoderKod’s management team. The job titles, and salaries have been reviewed yearly basis after successfully completing the probation period. The probation period is 3 months. The compensation packages are based upon experience, expertise, skillset, willingness to act as a team and attitude. These terms are nonnegotiable. </p>

<p><strong>Title:</strong> Your position with the Company is listed above. </p>

<p><strong>Duties:</strong> You will be Responsible for managing daily tasks, maintaining coordination within the team, completing assigned work on time, and supporting overall company operations according to the job role and responsibilities. No remote work Allowed</p>



<p><strong>Compensation:</strong> Your base salary to be paid is listed above and will be paid on the 15th of the following month. Your compensation package is highly confidential. You are not allowed to share your compensation with anyone both inside CoderKod and outside the company. The only exception to this rule would be for you to provide proof of income to a bank or other financial institution for the purpose of obtaining credit.</p>
<This><strong>Freelancing is strictly prohibited:</strong> Should CoderKod discover you are working for any other company, or individual other than CoderKod it is grounds for immediate termination. This includes any work on oDesk, eLance, Freelancer.com, or any other freelancing type site. We have much work that must be done for our platforms. Rather than working for other projects – you are being paid enough to compensate for any extra work that you could be doing. </p>

<p><strong>Bonus/Employee of the Month Program:</strong> CoderKod will be selecting one person as an employee of the month. There will be a reward of 10,000 rupees for the same. The employee of the month recognition will include evaluating a) attendance record, b) punctuality, c) delivering products on time, d) work quality, e) attitude, f) teamwork, g) cooperation, and h) customer satisfaction</p>

<p><strong> Work Product:</strong> You are required to log your efforts into chat.google.com. You must be able to prove you are working each day or you cannot expect to receive pay. Considering we are 10 kilometers away, it is really the only way for us to verify the fact that you are working. We are a fair company and we expect you to be fair as well. Simply provide us with a link to your work, notes and efforts on google chat and demonstrate your efforts so we can guarantee pay for the same. </p>

<p><strong> 100% Dedication</strong> We expect you to be 100% devoted to our team, and to CoderKod. We are a team. Your participation is assisting not only yourself, but everyone else in the company and our customers. If you let the company down, you are letting yourself and your coworkers down as well. </p>

<p><strong>Payments:</strong> You will be paid via Bank Wire Transfer.</p>

<p><strong>Advances:</strong> The Company does not provide pay advances for any reason – ever. </p>

<p><strong>Tax standing:</strong> We will work with the Pakistani government to ensure we are fully complying with all laws. Should the government require a tax deduction, we will comply with this law – should the government not require a deduction then we will pay you the entire amount and you are to be responsible for your own taxes. We understand there are laws in Pakistan that allow no taxes to be paid provided you are receiving monies from a foreign based company. We are exploring any, and all, opportunities to reduce the tax burden you will face.</p>

            <h3 class="h6">Leave & Absence</h3>
            <ul>
                <li>Leave requests must be submitted through the HRM leave module.</li>
                <li>Unapproved absence may be treated as unpaid leave or misconduct according to HR review.</li>
                <li>Employees must inform HR or their manager as early as possible in emergencies.</li>
            </ul>

<p><strong>Training:</strong> You are expected to identify courses within universities, colleges or from software manufacturers where you can attend and learn more about the best way to do your job. CoderKod agrees to pay for tuition, fees and other associated costs in order to further your education  provided it benefits the company – and provided the expenses are realistic. For example, should there be a Microsoft training course in Karachi – that can be considered – should the training  course be in the South of France, on the beach – or Paris – the answer is no. You agree to provide CoderKod with information regarding the costs and benefits to CoderKod prior to attending – if you wish for CoderKod to fund the same. CoderKod will either pay for these costs directly to the school/university/training institute or reimburse you for the same within 30 days of the incurred expense. It will applicable after serving successfully one year with CoderKod</p>

<p><strong>Professional Standards of Conduct:</strong> Offensive behavior will not be tolerated. We especially are not against cursing, using the Lord’s name in vain.</p>

<p><strong> Killing the Golden Goose:</strong> You, and everyone else on the team, must be very careful to task “the goose that is laying the golden eggs.” If you, or any of the other employees attempt to “kill this goose” in order to get to the golden eggs, it could kill the opportunity for not only yourself but for all of the other employees, managers, vendors, partners and customers to benefit from the effort of the CoderKod team. There is no doubt we all have to make money – however – with CoderKod we must make money together. We must be fair to all other employees as well as you.</p>

<p><strong> Prayer Time:</strong> CoderKod has tremendous respect for the almighty God. You will always be provided time to worship Allah. Should you not have a prayer rug, it will be provided for you to pray while at work. CoderKod will provide a separate space within the organization specific to worshiping the One Almighty God – Allah. Should we discover you claim on company time to take time to pray to Allah and go out and smoke a cigarette or chit-chat with friends - it is grounds for termination. No one should ever disrespect Allah, yourself, your family or their employer – and merely take a break but blame it on prayer time. If you need a break simply state – “taking a break” in the group chat.</p>

<p><strong>Group Chat:</strong> You will be assigned to group chats as are appropriate. You are expected to log into this chat at the beginning of your work day. You are expected to very clearly state the task you will be working on during the day – Should you take a break – you must state “Break” – should you take time to pray – you are expected to state “Prayer Time” – if you leave for lunch – when you leave you should state “Lunch” and when you return from lunch you type “Return From Lunch” when you leave at the end of the day state “Leaving for Day” – and then a quick recap of the highlights you worked on during the day. If you are going to walk outside and 
smoke a cigarette – then say so – we understand that for those who smoke it is a necessity – but don’t use Allah as an excuse to smoke.</p>
<p><strong>Time for Lunch:</strong> You will receive one hour for your lunch period. You must state in the Group Chat when you leave for lunch, you must state when you return from lunch. We are aggressively keeping track of these times – and repeatedly taking more than the allotted time is grounds for termination. Should you be late back from lunch you will be deducted one hour of your pay from your next pay period.</p>
<p><strong> Honesty: </strong> are expected to be truthful at all times with other members of the company. We will not tolerate any dishonesty or any kind. We have an Honor Code which is based upon the US Military Academy Honor Code– that states “A CoderKod employee will not lie, cheat, steal or tolerate those who do.”</p>


        </div>
        <div class="col-lg-6 policy-terms-column">
          
            <p><strong>Term of Employment:</strong>The company has complete rights to terminate your employment should you violate any of the terms and conditions of your employment agreement. During the probation period, the company may terminate the employee’s employment contract without giving a notice period. After the probation period the company evaluates the violation of contract and will decide whether you allow a few days or not. If you left the company during the probation period, the company has the right to hold your salary. Mobile phones are strictly prohibited during the office hours. Hence, if there is an important call you can answer a call.</p>
<p><strong>Notice of Quitting Your Job:</strong> You are required to provide a minimum of one month’ notice prior to quitting your position. Should you quit your job, you are required to assist in the training of the new person who replaces you with all of the tasks you have been performing, what this new person must be responsible for and doing anything possible to ensure there is a reasonable and professional transition. If you left the company without serving the notice period, the company has the right to hold you experience letters and salaries. </p>

<p><strong>Termination:</strong> Should you lie to the company, steal from the company, cheat any of our customers and deliver tremendously substandard work product – you are eligible for a writeup and possibly immediate termination. You are expected to support the internal chain of command and always treat your boss, their bosses and the Officers of the Company with tremendous respect. Insubordination is ground for termination. </p>

<p><strong>Reliable information:</strong> Your salary and overall compensation package is based upon the information you have provided to CoderKod such as your CV, credentials, previous work history, transcripts, work experience and references. You agree that everything you have provided to CoderKod is true. Should CoderKod discover lies, falsehoods or misrepresentations this is grounds for immediate termination. You authorize CoderKod to check your educational transcripts, experience, work history and all information provided by you, on your behalf to the particular resource – and this contract serves as our written, and signed, permission from you to check with your university, colleges, or previous employers to validate the same. For the purpose of University, College educational information you agree to provide CoderKod with your school ID number to facilitate the same. Additionally, you authorize CoderKod to share this employment contract and agreement with anyone, as needed, in order to receive this information. </p>

<p><strong>Equal Opportunity Employer:</strong> The Company is an equal opportunity employer. We do not discriminate on age, sexual orientation, race or religion.</p>

<p><strong>Promotions and Pay Increases:</strong> The Company will provide you with a number of opportunities to expand your resume, and work experience. Based upon your talent, work product, attendance, timeliness, honesty, integrity, ambition, loyalty, respect and drive – you will be eligible to receive bonus and promotions. We will evaluate your work deliverables, progress, customer feedback and attitude toward determining a fair and equitable promotion and pay increase. We will evaluate your performance every year and should we determine that you deserve a salary raise, it will be paid at 15th of every month.</p>

        
  <p><strong> Office Timings:</strong> You are expected to work hours as will be determined. There are a great many times that are needed for individuals to work. Depending upon your role, you have to complete 9 hours on a daily basis. </p>

<p><strong> Company Holidays:</strong> There are a number of days throughout the year that are recognized as national holidays. CoderKod is a international based company – we have 9 days we allow for our employees to take that will be paid. 
March 23rd – Pakistan Day, May 1st – Labour Day, August 14th – Independence Day, December 25th – Quaid-e-Azam Birthday, Eid ul-Adha – 3 Days, Eid-ul-Fitr – 3 Days. Muharam - 2 Days.</p>

<p><strong>Sick Leave:</strong> After successfully completing the probation period. You have a maximum of ten days per year should you be ill. You must notify your direct superior and HR via telephone unless you are in the hospital and unable to call. Sending an email saying you are sick – having your wife call and say you are sick, having your mother call and say you are sick – DOES NOT COUNT.  </p>

<p><strong>Weekends:</strong> There may be nights and weekends where your time is needed at the office in order to meet the obligations of our customers. No-one can be expected to work every single weekend – however your pay includes extra pay to compensate you for the days which you may be needed to assist in the completion of important business related tasks. It is in your interest to work nights, weekends and as much time as possible in order to ensure our tasks are delivered on time so you could achieve the on-time bonuses.</p>

  <p><strong>Office location:</strong> Your primary office is in Lahore Pakistan. You are expected to show up on time. The timings are still being determined. </p>

<p><strong>Computer Required:</strong> CoderKod will provide you a Computer/Laptop.  You can use a Laptop/Computer in the premises of CoderKod. You are not allowed to take any CoderKod asset at home.</p>

<p><strong>Email account:</strong> CoderKod will provide you with an email account. You must use this company email account for all corporate intercommunication, as well as with any CoderKod customer. </p>
        
<p><strong>Confidential information:</strong> You agree to keep all internal company information private (e.g. data search techniques, data results, validation techniques, etc.) Should your employment end, you agree to maintain The Company confidentiality for a term of no less than 3 years. </p>

<p><strong>Quitting to Work For CoderKod Clients or Competitors:</strong> You agree not to accept any job offers, from any CoderKod customers. Should we discover you have left CoderKod to work for a customer, or a competitor you agree to pay CoderKod 500,000 rupees in one lump sum.</p>

<p><strong>Company Computers & Equipment:</strong> Should CoderKod have provided you with any equipment such as a computer, smartphone, iPad, testing devices of any sort, headphone, headset or any other devices – you are required to a) take professional care of these devices and b) return these properties to CoderKod the day of your termination. Should you not return the equipment that has been provided to you, you agree to be responsible for any and all kinds of legal actions and costs associated with CoderKod hiring an attorney to file suit for the return of CoderKod property. No final paycheck will be paid until all CoderKod property is returned.<p>

<If><strong>Backing Up Code:</strong> You will be provided with access to Github or another cloud based computer code storage system. You are required to backup your code each day to this system. If you are writing the code in your notebook – that is ok – but – make sure the code is uploaded at the end of your work day.</p>

<p><strong> Documenting Your Task:</strong> It is important for all tasks to be well documented. The tasks should be able to be picked up by another employee and by reading your notes and  documentation, they should be able to understand your logic, algorithms and methodology toward your strategies and decisions.  </p>

<p><strong>Showing Up Late For Work:</strong> It is imperative you arrive to work on time. The Company must start each day at a particular time, and must have all staff members there. Should you be late – by even a minute – you will be deducted one hour of pay in your next pay period. </p>




</div>
    </div>
</section>

<section class="form-card p-3 mb-4">
    <h2 class="h5 mb-3">Employee Agreement</h2>
    <?php if ($myAcknowledgement): ?>
        <div class="alert alert-success mb-0">
            You agreed to this policy on <?= e(date('F j, Y H:i', strtotime($myAcknowledgement['agreed_at']))) ?>.
            This agreement cannot be changed.
        </div>
    <?php else: ?>
        <form method="post" class="d-flex flex-wrap align-items-center gap-3">
            <input type="hidden" name="form_type" value="agreement">
            <label class="d-flex align-items-center gap-2 mb-0">
                <input type="radio" name="agreement" value="agreed" required>
                <span>I have read and agree to follow the company policy, terms, conditions, and employee role responsibilities.</span>
            </label>
            <button class="btn btn-primary">Submit Agreement</button>
        </form>
    <?php endif; ?>
</section>

<?php if (is_hr_manager()): ?>
    <section class="table-card p-3">
        <h2 class="h5 mb-3">Employee Agreement Status</h2>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead><tr><th>Employee</th><th>Department</th><th>Role</th><th>Status</th><th>Agreed At</th><th>Version</th></tr></thead>
                <tbody>
                <?php foreach ($acknowledgementRows as $row): ?>
                    <?php $hasAgreed = !empty($row['agreed_at']); ?>
                    <tr class="<?= $hasAgreed ? '' : 'table-danger' ?>">
                        <td>
                            <div class="fw-semibold"><?= e($row['full_name']) ?></div>
                            <div class="small text-secondary"><?= e($row['employee_code']) ?> · <?= e($row['designation']) ?></div>
                        </td>
                        <td><?= e($row['department']) ?></td>
                        <td><?= e($row['role'] ?? 'Employee') ?></td>
                        <td><span class="badge <?= $hasAgreed ? 'text-bg-success' : 'text-bg-danger' ?>"><?= e($hasAgreed ? 'Agreed' : 'Pending') ?></span></td>
                        <td><?= e($hasAgreed ? date('Y-m-d H:i', strtotime($row['agreed_at'])) : '-') ?></td>
                        <td><?= e($row['policy_version'] ?: '-') ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$acknowledgementRows): ?>
                    <tr><td colspan="6" class="text-secondary">No employees found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
