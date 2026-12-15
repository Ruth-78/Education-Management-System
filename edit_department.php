<?php
include "db.php";
require_once __DIR__ . "/admin_auth.php";

$id = intval($_GET["id"] ?? 0);
$stmt = $conn->prepare("SELECT * FROM departments WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$dept = $stmt->get_result()->fetch_assoc();

if (!$dept) {
    header("Location: departments.php");
    exit;
}

$err = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $code = strtoupper(trim($_POST["dept_code"] ?? ""));
    $name = trim($_POST["dept_name"] ?? "");
    $hod = trim($_POST["hod_name"] ?? "");
    $email = trim($_POST["contact_email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");

    if (empty($code) || empty($name) || empty($hod)) {
        $err = "Department Code, Name, and HOD Name are required.";
    } else {
        $stmt = $conn->prepare("UPDATE departments SET dept_code = ?, dept_name = ?, hod_name = ?, contact_email = ?, phone = ? WHERE id = ?");
        $stmt->bind_param("sssssi", $code, $name, $hod, $email, $phone, $id);
        if ($stmt->execute()) {
            header("Location: departments.php?updated=1");
            exit;
        } else {
            $err = "Error updating department: " . $conn->error;
        }
    }
}

$page_title = "Edit Department";
$active_page = "departments";
include "header.php";
?>

<div class="page-header">
    <h1>Edit Department: <?php echo htmlspecialchars($dept["dept_name"]); ?></h1>
    <a href="departments.php" class="btn btn-secondary">&larr; Back to Departments</a>
</div>

<div class="panel" style="max-width:700px; margin:0 auto;">
    <?php if ($err): ?>
        <div class="alert-danger"><?php echo htmlspecialchars($err); ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="form-grid">
            <div class="form-group">
                <label>Department Code *</label>
                <input type="text" name="dept_code" value="<?php echo htmlspecialchars($dept["dept_code"]); ?>" required>
            </div>
            <div class="form-group">
                <label>Department Name *</label>
                <input type="text" name="dept_name" value="<?php echo htmlspecialchars($dept["dept_name"]); ?>" required>
            </div>
            <div class="form-group">
                <label>Head of Department (HOD) *</label>
                <input type="text" name="hod_name" value="<?php echo htmlspecialchars($dept["hod_name"]); ?>" required>
            </div>
        </div>

        <div class="form-grid">
            <div class="form-group">
                <label>Contact Email</label>
                <input type="email" name="contact_email" value="<?php echo htmlspecialchars($dept["contact_email"]); ?>">
            </div>
            <div class="form-group">
                <label>Phone Number</label>
                <input type="tel" name="phone" value="<?php echo htmlspecialchars($dept["phone"]); ?>">
            </div>
        </div>

        <div style="margin-top:20px; display:flex; gap:12px;">
            <button type="submit" class="btn btn-success">Save Changes</button>
            <a href="departments.php" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>

<?php include "footer.php"; ?>
