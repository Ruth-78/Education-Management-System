<?php
include "db.php";
require_once __DIR__ . "/admin_auth.php";

$action = $_GET["action"] ?? "";
$receipt_id = intval($_GET["receipt_id"] ?? 0);
$err = "";

// Delete Fee Record
if ($action === "delete") {
    $delId = intval($_GET["id"] ?? 0);
    if ($delId > 0) {
        $stmt = $conn->prepare("DELETE FROM fees WHERE id = ?");
        $stmt->bind_param("i", $delId);
        $stmt->execute();
        header("Location: fees.php?deleted=1");
        exit;
    }
}

// Record Fee Payment
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["record_fee"])) {
    $student_id = intval($_POST["student_id"] ?? 0);
    $total_amount = floatval($_POST["total_amount"] ?? 0);
    $amount_paid = floatval($_POST["amount_paid"] ?? 0);
    $payment_date = trim($_POST["payment_date"] ?? date("Y-m-d"));
    $payment_method = trim($_POST["payment_method"] ?? "Cash");
    $remarks = trim($_POST["remarks"] ?? "");

    if ($student_id <= 0 || $total_amount <= 0) {
        $err = "Please select a student and enter a valid total fee amount.";
    } else {
        // Determine status
        if ($amount_paid >= $total_amount) {
            $status = "Paid";
        } elseif ($amount_paid > 0) {
            $status = "Partial";
        } else {
            $status = "Pending";
        }

        // Generate unique receipt number
        $receipt_no = "REC-" . date("Y") . "-" . str_pad(mt_rand(1, 9999), 4, "0", STR_PAD_LEFT);

        $stmt = $conn->prepare("INSERT INTO fees (receipt_no, student_id, total_amount, amount_paid, payment_date, payment_method, status, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("siddssss", $receipt_no, $student_id, $total_amount, $amount_paid, $payment_date, $payment_method, $status, $remarks);
        if ($stmt->execute()) {
            $new_id = $stmt->insert_id;
            header("Location: fees.php?receipt_id={$new_id}&success=1");
            exit;
        } else {
            $err = "Error recording fee payment: " . $conn->error;
        }
    }
}

// Fetch all students for dropdown
$students_res = $conn->query("SELECT id, name, course, roll_no FROM students ORDER BY name ASC");
$students = [];
if ($students_res) {
    while ($s = $students_res->fetch_assoc()) {
        $students[] = $s;
    }
}

// Filter and search
$filter_status = trim($_GET["status"] ?? "");
$search = trim($_GET["search"] ?? "");

$sql = "
    SELECT f.*, s.name AS student_name, s.course AS student_course, s.roll_no, s.email 
    FROM fees f 
    JOIN students s ON s.id = f.student_id 
    WHERE 1=1
";
$params = [];
$types = "";

if ($filter_status !== "") {
    $sql .= " AND f.status = ?";
    $params[] = $filter_status;
    $types .= "s";
}
if ($search !== "") {
    $sql .= " AND (s.name LIKE ? OR f.receipt_no LIKE ? OR s.roll_no LIKE ?)";
    $like = "%{$search}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= "sss";
}

$sql .= " ORDER BY f.id DESC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$fees_list = $stmt->get_result();

// Metrics
$tot_collected = $conn->query("SELECT SUM(amount_paid) AS total FROM fees")->fetch_assoc()["total"] ?? 0;
$tot_expected = $conn->query("SELECT SUM(total_amount) AS total FROM fees")->fetch_assoc()["total"] ?? 0;
$tot_pending = max(0, $tot_expected - $tot_collected);

// Receipt Details if requested
$receipt = null;
if ($receipt_id > 0) {
    $rec_stmt = $conn->prepare("
        SELECT f.*, s.name AS student_name, s.course AS student_course, s.roll_no, s.email, s.phone 
        FROM fees f 
        JOIN students s ON s.id = f.student_id 
        WHERE f.id = ?
    ");
    $rec_stmt->bind_param("i", $receipt_id);
    $rec_stmt->execute();
    $receipt = $rec_stmt->get_result()->fetch_assoc();
}

$page_title = "Fees Management";
$active_page = "fees";
include "header.php";
?>

<div class="page-header">
    <div>
        <h1>Fees Management</h1>
        <p style="color:#64748b;">Manage student fee structures, track payments, generate receipts, and monitor outstanding dues.</p>
    </div>
    <div>
        <a href="#feeForm" class="btn btn-success">+ Record Fee Payment</a>
    </div>
</div>

<?php if (isset($_GET["success"])): ?>
    <div class="alert-success">Fee payment recorded and receipt generated!</div>
<?php elseif (isset($_GET["deleted"])): ?>
    <div class="alert-success">Fee payment record removed.</div>
<?php elseif ($err): ?>
    <div class="alert-danger"><?php echo htmlspecialchars($err); ?></div>
<?php endif; ?>

<!-- Printable Receipt Modal / View if selected -->
<?php if ($receipt): ?>
<div class="panel" style="background:#fff; border: 2px solid #10b981; margin-bottom:30px;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:15px; flex-wrap:wrap; gap:10px;">
        <h3>🧾 Payment Receipt Preview: <?php echo htmlspecialchars($receipt["receipt_no"]); ?></h3>
        <div>
            <button type="button" onclick="window.print()" class="btn btn-sm btn-success">🖨️ Print Receipt</button>
            <a href="fees.php" class="btn btn-sm btn-secondary">Close Preview</a>
        </div>
    </div>

    <div class="receipt-card">
        <div class="receipt-header">
            <h2>EduManage Educational Academy</h2>
            <p>Official Student Tuition &amp; Academic Fee Receipt</p>
            <p>Date: <strong><?php echo htmlspecialchars($receipt["payment_date"]); ?></strong> | Receipt No: <strong><?php echo htmlspecialchars($receipt["receipt_no"]); ?></strong></p>
        </div>
        <div class="receipt-body">
            <table style="width:100%; margin-bottom:20px;">
                <tr>
                    <td style="width:30%; color:#64748b;">Student Name:</td>
                    <td><strong><?php echo htmlspecialchars($receipt["student_name"]); ?></strong></td>
                </tr>
                <tr>
                    <td style="color:#64748b;">Roll / Reg No:</td>
                    <td><?php echo htmlspecialchars($receipt["roll_no"] ?? '—'); ?></td>
                </tr>
                <tr>
                    <td style="color:#64748b;">Enrolled Course:</td>
                    <td><strong><?php echo htmlspecialchars($receipt["student_course"]); ?></strong></td>
                </tr>
                <tr>
                    <td style="color:#64748b;">Payment Method:</td>
                    <td><?php echo htmlspecialchars($receipt["payment_method"]); ?></td>
                </tr>
                <tr>
                    <td style="color:#64748b;">Total Course Fee:</td>
                    <td>₹<?php echo number_format($receipt["total_amount"], 2); ?></td>
                </tr>
                <tr style="background:#f0fdf4;">
                    <td style="color:#15803d; font-weight:bold;">Amount Paid:</td>
                    <td><strong style="font-size:18px; color:#15803d;">₹<?php echo number_format($receipt["amount_paid"], 2); ?></strong></td>
                </tr>
                <tr>
                    <td style="color:#64748b;">Balance Due:</td>
                    <td><strong>₹<?php echo number_format(max(0, $receipt["total_amount"] - $receipt["amount_paid"]), 2); ?></strong></td>
                </tr>
                <tr>
                    <td style="color:#64748b;">Payment Status:</td>
                    <td>
                        <?php if ($receipt["status"] === 'Paid'): ?>
                            <span class="badge badge-success">Fully Paid</span>
                        <?php elseif ($receipt["status"] === 'Partial'): ?>
                            <span class="badge badge-warning">Partial Payment</span>
                        <?php else: ?>
                            <span class="badge badge-danger">Pending</span>
                        <?php endif; ?>
                    </td>
                </tr>
            </table>
            <div style="display:flex; justify-content:space-between; margin-top:30px; font-size:12px; color:#64748b;">
                <div>Cashier / Accounts Signature</div>
                <div>Authorized Registrar Stamp</div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Financial Metrics -->
<div class="dashboard-grid">
    <div class="dashboard-card success-card">
        <h3>Total Fees Collected</h3>
        <h1>₹<?php echo number_format($tot_collected); ?></h1>
    </div>
    <div class="dashboard-card warning-card">
        <h3>Pending Receivables</h3>
        <h1>₹<?php echo number_format($tot_pending); ?></h1>
    </div>
    <div class="dashboard-card">
        <h3>Total Billings</h3>
        <h1>₹<?php echo number_format($tot_expected); ?></h1>
    </div>
</div>

<!-- Filter Bar -->
<form method="GET" class="filter-bar">
    <input type="text" name="search" placeholder="Search by student name, roll no, or receipt no..." value="<?php echo htmlspecialchars($search); ?>" style="flex:1; min-width:200px;">

    <select name="status" onchange="this.form.submit()" style="width:160px;">
        <option value="">All Statuses</option>
        <option value="Paid" <?php echo $filter_status === 'Paid' ? 'selected' : ''; ?>>Paid</option>
        <option value="Partial" <?php echo $filter_status === 'Partial' ? 'selected' : ''; ?>>Partial</option>
        <option value="Pending" <?php echo $filter_status === 'Pending' ? 'selected' : ''; ?>>Pending</option>
    </select>

    <button type="submit" class="btn btn-sm">Filter</button>
    <?php if ($search || $filter_status): ?>
        <a href="fees.php" class="btn btn-sm btn-secondary">Clear</a>
    <?php endif; ?>
</form>

<!-- Fees Table -->
<div class="table-responsive" style="margin-bottom:30px;">
    <table>
        <thead>
            <tr>
                <th>Receipt #</th>
                <th>Student</th>
                <th>Course</th>
                <th>Total Fee</th>
                <th>Amount Paid</th>
                <th>Balance</th>
                <th>Payment Date</th>
                <th>Method</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
        <?php if ($fees_list && $fees_list->num_rows > 0): ?>
            <?php while ($f = $fees_list->fetch_assoc()): 
                $balance = max(0, $f["total_amount"] - $f["amount_paid"]);
            ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($f["receipt_no"]); ?></strong></td>
                    <td>
                        <strong><?php echo htmlspecialchars($f["student_name"]); ?></strong><br>
                        <small style="color:#64748b;"><?php echo htmlspecialchars($f["roll_no"] ?? ''); ?></small>
                    </td>
                    <td><span class="badge badge-info"><?php echo htmlspecialchars($f["student_course"]); ?></span></td>
                    <td>₹<?php echo number_format($f["total_amount"], 2); ?></td>
                    <td><strong style="color:#15803d;">₹<?php echo number_format($f["amount_paid"], 2); ?></strong></td>
                    <td>₹<?php echo number_format($balance, 2); ?></td>
                    <td><?php echo htmlspecialchars($f["payment_date"]); ?></td>
                    <td><?php echo htmlspecialchars($f["payment_method"]); ?></td>
                    <td>
                        <?php if ($f["status"] === 'Paid'): ?>
                            <span class="badge badge-success">Paid</span>
                        <?php elseif ($f["status"] === 'Partial'): ?>
                            <span class="badge badge-warning">Partial</span>
                        <?php else: ?>
                            <span class="badge badge-danger">Pending</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <a href="fees.php?receipt_id=<?php echo (int)$f["id"]; ?>" class="btn btn-sm btn-success">Receipt</a>
                        <a href="fees.php?action=delete&id=<?php echo (int)$f["id"]; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this fee record?')">Delete</a>
                    </td>
                </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr>
                <td colspan="10" style="text-align:center; padding:30px; color:#64748b;">No fee payment transactions found.</td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Record Fee Payment Form -->
<div id="feeForm" class="panel">
    <h3>+ Record New Fee Payment</h3>
    <form method="POST">
        <input type="hidden" name="record_fee" value="1">

        <div class="form-grid">
            <div class="form-group">
                <label>Select Student *</label>
                <select name="student_id" required>
                    <option value="">-- Choose Student --</option>
                    <?php foreach ($students as $s): ?>
                        <option value="<?php echo (int)$s["id"]; ?>">
                            <?php echo htmlspecialchars($s["name"] . " (" . $s["course"] . ($s["roll_no"] ? " - " . $s["roll_no"] : "") . ")"); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Total Tuition Fee (₹) *</label>
                <input type="number" step="0.01" name="total_amount" placeholder="e.g. 45000" required>
            </div>
            <div class="form-group">
                <label>Amount Being Paid (₹) *</label>
                <input type="number" step="0.01" name="amount_paid" placeholder="e.g. 45000" required>
            </div>
        </div>

        <div class="form-grid">
            <div class="form-group">
                <label>Payment Date</label>
                <input type="date" name="payment_date" value="<?php echo date("Y-m-d"); ?>" required>
            </div>
            <div class="form-group">
                <label>Payment Method</label>
                <select name="payment_method">
                    <option>Cash</option>
                    <option>UPI / GPay / PhonePe</option>
                    <option>Net Banking</option>
                    <option>Debit Card / Credit Card</option>
                    <option>Cheque / DD</option>
                </select>
            </div>
            <div class="form-group">
                <label>Remarks / Transaction Ref</label>
                <input type="text" name="remarks" placeholder="e.g. UPI Ref # 123456789">
            </div>
        </div>

        <div style="margin-top:16px;">
            <button type="submit" class="btn btn-success">Save Payment &amp; Generate Receipt</button>
        </div>
    </form>
</div>

<?php include "footer.php"; ?>
