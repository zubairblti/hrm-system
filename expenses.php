<?php
$pageTitle = 'Expenses';
require_once __DIR__ . '/config.php';
require_hr_manager();
ensure_expense_schema();

$canManageFixedExpenses = is_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formType = $_POST['form_type'] ?? '';

    if ($formType === 'delete_expense') {
        if (!is_admin()) {
            redirect('expenses.php');
        }

        $expenseId = (int) ($_POST['expense_id'] ?? 0);
        $expenseStmt = db()->prepare("SELECT id, expense_date, expense_type, bill_file_path FROM expenses WHERE id = ?");
        $expenseStmt->execute([$expenseId]);
        $expense = $expenseStmt->fetch();

        if ($expense) {
            $deleteStmt = db()->prepare("DELETE FROM expenses WHERE id = ?");
            $deleteStmt->execute([$expenseId]);

            if (!empty($expense['bill_file_path'])) {
                $billPath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $expense['bill_file_path']);
                $uploadsPrefix = 'uploads' . DIRECTORY_SEPARATOR . 'bills' . DIRECTORY_SEPARATOR;
                $absoluteBillPath = __DIR__ . DIRECTORY_SEPARATOR . $billPath;

                if (str_starts_with($billPath, $uploadsPrefix) && is_file($absoluteBillPath)) {
                    unlink($absoluteBillPath);
                }
            }

            $tabKey = $expense['expense_type'] === 'Fixed' ? 'fixed' : 'monthly-' . date('Y-m', strtotime($expense['expense_date']));
            redirect('expenses.php?tab=' . $tabKey . '&deleted=1');
        }

        redirect('expenses.php');
    }

    $expenseType = $canManageFixedExpenses && ($_POST['expense_type'] ?? '') === 'Fixed'
        ? 'Fixed'
        : 'Monthly';
    $billPath = null;
    $billOriginalName = null;

    if (!empty($_FILES['bill_file']['name']) && $_FILES['bill_file']['error'] === UPLOAD_ERR_OK) {
        $allowedExtensions = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
        $extension = strtolower(pathinfo($_FILES['bill_file']['name'], PATHINFO_EXTENSION));

        if (!in_array($extension, $allowedExtensions, true)) {
            redirect('expenses.php');
        }

        if ($_FILES['bill_file']['size'] > 5 * 1024 * 1024) {
            redirect('expenses.php');
        }

        $uploadDir = __DIR__ . '/uploads/bills';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $safeName = 'bill-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $extension;
        $targetPath = $uploadDir . '/' . $safeName;

        if (move_uploaded_file($_FILES['bill_file']['tmp_name'], $targetPath)) {
            $billPath = 'uploads/bills/' . $safeName;
            $billOriginalName = $_FILES['bill_file']['name'];
        }
    }

    $stmt = db()->prepare("
        INSERT INTO expenses (expense_date, expense_type, category, vendor, amount, payment_method, description, bill_file_path, bill_original_name)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $_POST['expense_date'],
        $expenseType,
        $_POST['category'],
        $_POST['vendor'] ?: null,
        $_POST['amount'],
        $_POST['payment_method'],
        $_POST['description'] ?: null,
        $billPath,
        $billOriginalName,
    ]);
    $tabKey = $expenseType === 'Fixed' ? 'fixed' : 'monthly-' . date('Y-m', strtotime($_POST['expense_date']));
    notify_hr_and_admin(
        $expenseType . ' expense added',
        $_POST['category'] . ' expense of ' . money($_POST['amount']) . ' was added for ' . $_POST['expense_date'] . '.',
        'expenses.php?tab=' . $tabKey,
        [(int) current_employee()['id']]
    );
    redirect('expenses.php?tab=' . $tabKey);
}

require_once __DIR__ . '/includes/header.php';

$monthRows = db()->query("
    SELECT DISTINCT DATE_FORMAT(expense_date, '%Y-%m') month_key
    FROM expenses
    WHERE expense_type = 'Monthly'
    ORDER BY month_key DESC
")->fetchAll();

$currentMonth = date('Y-m');
$monthKeys = array_map(static fn (array $row): string => $row['month_key'], $monthRows);
if (!in_array($currentMonth, $monthKeys, true)) {
    array_unshift($monthKeys, $currentMonth);
}

$expenseTabs = [];
$monthlyRowsStmt = db()->prepare("
    SELECT *
    FROM expenses
    WHERE expense_type = 'Monthly' AND DATE_FORMAT(expense_date, '%Y-%m') = ?
    ORDER BY expense_date DESC, created_at DESC
");
$monthlyTotalStmt = db()->prepare("
    SELECT COALESCE(SUM(amount), 0) total
    FROM expenses
    WHERE expense_type = 'Monthly' AND DATE_FORMAT(expense_date, '%Y-%m') = ?
");

foreach ($monthKeys as $monthKey) {
    $monthlyRowsStmt->execute([$monthKey]);
    $monthlyExpenses = $monthlyRowsStmt->fetchAll();
    $monthlyTotalStmt->execute([$monthKey]);
    $monthlyTotal = $monthlyTotalStmt->fetch()['total'] ?? 0;
    $tabKey = 'monthly-' . $monthKey;

    $expenseTabs[$tabKey] = [
        'label' => date('F Y', strtotime($monthKey . '-01')),
        'type' => 'Monthly',
        'month' => $monthKey,
        'total' => $monthlyTotal,
        'rows' => $monthlyExpenses,
    ];
}

if ($canManageFixedExpenses) {
    $fixedExpenses = db()->query("SELECT * FROM expenses WHERE expense_type = 'Fixed' ORDER BY expense_date DESC, created_at DESC")->fetchAll();
    $fixedTotal = db()->query("SELECT COALESCE(SUM(amount), 0) total FROM expenses WHERE expense_type = 'Fixed'")->fetch()['total'] ?? 0;
    $expenseTabs['fixed'] = [
        'label' => 'Fixed Expenses',
        'type' => 'Fixed',
        'total' => $fixedTotal,
        'rows' => $fixedExpenses,
    ];
}

$requestedTab = $_GET['tab'] ?? 'monthly-' . $currentMonth;
$activeTab = array_key_exists($requestedTab, $expenseTabs) ? $requestedTab : array_key_first($expenseTabs);
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Expenses</h1>
        <p class="text-secondary mb-0"><?= $canManageFixedExpenses ? 'Manage monthly and fixed company expenses.' : 'Manage monthly company expenses.' ?></p>
    </div>
</div>

<?php if (!empty($_GET['deleted'])): ?><div class="alert alert-success">Expense deleted.</div><?php endif; ?>

<ul class="nav nav-tabs mb-4" role="tablist">
    <?php foreach ($expenseTabs as $tabKey => $tab): ?>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $activeTab === $tabKey ? 'active' : '' ?>" id="<?= e($tabKey) ?>-tab" data-bs-toggle="tab" data-bs-target="#<?= e($tabKey) ?>-pane" type="button" role="tab">
                <?= e($tab['label']) ?>
            </button>
        </li>
    <?php endforeach; ?>
</ul>

<div class="tab-content">
    <?php foreach ($expenseTabs as $tabKey => $tab): ?>
        <div class="tab-pane fade <?= $activeTab === $tabKey ? 'show active' : '' ?>" id="<?= e($tabKey) ?>-pane" role="tabpanel" aria-labelledby="<?= e($tabKey) ?>-tab" tabindex="0">
            <div class="row g-4">
                <div class="col-xl-4">
                    <section class="form-card p-3">
                        <h2 class="h4 mb-3">Add <?= e($tab['type']) ?> Expense</h2>
                        <form method="post" enctype="multipart/form-data" class="row g-3">
                            <input type="hidden" name="expense_type" value="<?= e($tab['type']) ?>">
                            <div class="col-md-6">
                                <label class="form-label">Date</label>
                                <input type="date" name="expense_date" class="form-control" value="<?= e(isset($tab['month']) ? ($tab['month'] === date('Y-m') ? date('Y-m-d') : $tab['month'] . '-01') : date('Y-m-d')) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Type</label>
                                <input class="form-control" value="<?= e($tab['type']) ?>" readonly>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Amount</label>
                                <input type="number" step="0.01" name="amount" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Category</label>
                                <input name="category" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Vendor</label>
                                <input name="vendor" class="form-control">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Payment Method</label>
                                <select name="payment_method" class="form-select">
                                    <option>Cash</option><option>Bank</option><option>Card</option><option>Online</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Description</label>
                                <textarea name="description" class="form-control" rows="3"></textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Upload Bill</label>
                                <input type="file" name="bill_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.webp">
                                <div class="form-text">PDF, JPG, PNG, or WEBP up to 5MB.</div>
                            </div>
                            <div class="col-12">
                                <button class="btn btn-primary w-100">Save <?= e($tab['type']) ?> Expense</button>
                            </div>
                        </form>
                    </section>
                </div>
                <div class="col-xl-8">
                    <section class="table-card p-3">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
                            <h2 class="h4 mb-0"><?= e($tab['type'] === 'Monthly' ? $tab['label'] . ' Expenses' : $tab['label']) ?></h2>
                            <div class="badge <?= $tabKey === 'fixed' ? 'text-bg-dark' : 'text-bg-primary' ?> fs-6">Total <?= e(money($tab['total'])) ?></div>
                        </div>
                        <div class="table-responsive">
                            <?php if ($tab['type'] === 'Monthly'): ?>
                                <table class="table table-hover align-middle">
                                    <thead><tr><th>Date</th><th>Particulars</th><th>Method</th><th>Bill</th><th class="text-end">Debit</th><th class="text-end">Credit</th><th class="text-end">Balance</th><?php if (is_admin()): ?><th class="text-end">Action</th><?php endif; ?></tr></thead>
                                    <tbody>
                                    <?php $runningBalance = 0.0; ?>
                                    <?php foreach (array_reverse($tab['rows']) as $expense): ?>
                                        <?php $runningBalance += (float) $expense['amount']; ?>
                                        <tr>
                                            <td><?= e($expense['expense_date']) ?></td>
                                            <td>
                                                <div class="fw-semibold"><?= e($expense['category']) ?></div>
                                                <div class="small text-secondary"><?= e($expense['vendor'] ?: 'No vendor') ?><?= $expense['description'] ? ' · ' . e($expense['description']) : '' ?></div>
                                            </td>
                                            <td><?= e($expense['payment_method']) ?></td>
                                            <td>
                                                <?php if (!empty($expense['bill_file_path'])): ?>
                                                    <a class="btn btn-sm btn-outline-primary" href="<?= e($expense['bill_file_path']) ?>" target="_blank">
                                                        View Bill
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-secondary">No bill</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end fw-semibold"><?= e(money($expense['amount'])) ?></td>
                                            <td class="text-end text-secondary"><?= e(money(0)) ?></td>
                                            <td class="text-end fw-semibold"><?= e(money($runningBalance)) ?></td>
                                            <?php if (is_admin()): ?>
                                                <td class="text-end">
                                                    <form method="post" data-confirm="Delete this expense?">
                                                        <input type="hidden" name="form_type" value="delete_expense">
                                                        <input type="hidden" name="expense_id" value="<?= e((string) $expense['id']) ?>">
                                                        <button class="btn btn-sm btn-outline-danger">Delete</button>
                                                    </form>
                                                </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (!$tab['rows']): ?>
                                        <tr><td colspan="<?= is_admin() ? '8' : '7' ?>" class="text-secondary">No expenses found for <?= e($tab['label']) ?>.</td></tr>
                                    <?php endif; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <table class="table table-hover align-middle">
                                    <thead><tr><th>Date</th><th>Category</th><th>Vendor</th><th>Method</th><th>Amount</th><th>Bill</th><?php if (is_admin()): ?><th class="text-end">Action</th><?php endif; ?></tr></thead>
                                    <tbody>
                                    <?php foreach ($tab['rows'] as $expense): ?>
                                        <tr>
                                            <td><?= e($expense['expense_date']) ?></td>
                                            <td><?= e($expense['category']) ?></td>
                                            <td><?= e($expense['vendor']) ?></td>
                                            <td><?= e($expense['payment_method']) ?></td>
                                            <td class="fw-semibold"><?= e(money($expense['amount'])) ?></td>
                                            <td>
                                                <?php if (!empty($expense['bill_file_path'])): ?>
                                                    <a class="btn btn-sm btn-outline-primary" href="<?= e($expense['bill_file_path']) ?>" target="_blank">
                                                        View Bill
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-secondary">No bill</span>
                                                <?php endif; ?>
                                            </td>
                                            <?php if (is_admin()): ?>
                                                <td class="text-end">
                                                    <form method="post" data-confirm="Delete this expense?">
                                                        <input type="hidden" name="form_type" value="delete_expense">
                                                        <input type="hidden" name="expense_id" value="<?= e((string) $expense['id']) ?>">
                                                        <button class="btn btn-sm btn-outline-danger">Delete</button>
                                                    </form>
                                                </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (!$tab['rows']): ?>
                                        <tr><td colspan="<?= is_admin() ? '7' : '6' ?>" class="text-secondary">No expenses found for <?= e($tab['label']) ?>.</td></tr>
                                    <?php endif; ?>
                                    </tbody>
                                </table>
                            <?php endif; ?>
                        </div>
                    </section>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
