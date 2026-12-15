<?php
include "db.php";
require_once __DIR__ . "/admin_auth.php";

$id = intval($_GET["id"] ?? 0);
$stmt = $conn->prepare("SELECT * FROM faculty WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$faculty = $stmt->get_result()->fetch_assoc();

if (!$faculty) {
    header("Location: faculty.php");
    exit;
}

$err = "";

// Departments for dropdown
$depts = $conn->query("SELECT dept_name FROM departments ORDER BY dept_name ASC");
$dept_list = [];
if ($depts) {
    while ($d = $depts->fetch_assoc()) {
        $dept_list[] = $d["dept_name"];
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $fac_id = trim($_POST["faculty_id"] ?? "");
    $name = trim($_POST["name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $dept = trim($_POST["department"] ?? "");
    $desig = trim($_POST["designation"] ?? "");
    $qual = trim($_POST["qualification"] ?? "");
    $join = trim($_POST["joining_date"] ?? "");

    if (empty($fac_id) || empty($name) || empty($email)) {
        $err = "Faculty ID, Name, and Email are required.";
    } else {
        $stmt = $conn->prepare("UPDATE faculty SET faculty_id = ?, name = ?, email = ?, phone = ?, department = ?, designation = ?, qualification = ?, joining_date = ? WHERE id = ?");
        $stmt->bind_param("ssssssssi", $fac_id, $name, $email, $phone, $dept, $desig, $qual, $join, $id);
        if ($stmt->execute()) {
            syncFacultyPortalAccount($conn, $fac_id, $name, $email, $phone, $dept, "faculty123");
            header("Location: faculty.php?updated=1");
            exit;
        } else {
            $err = "Error updating faculty: " . $conn->error;
        }
    }
}

$page_title = "Edit Faculty";
$active_page = "faculty";
include "header.php";
?>

<div class="page-header">
    <h1>Edit Faculty: <?php echo htmlspecialchars($faculty["name"]); ?></h1>
    <a href="faculty.php" class="btn btn-secondary">&larr; Back to Faculty</a>
</div>

<div class="panel" style="max-width:700px; margin:0 auto;">
    <?php if ($err): ?>
        <div class="alert-danger"><?php echo htmlspecialchars($err); ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="form-grid">
            <div class="form-group">
                <label>Faculty ID *</label>
                <input type="text" name="faculty_id" value="<?php echo htmlspecialchars($faculty["faculty_id"]); ?>" required>
            </div>
            <div class="form-group">
                <label>Full Name *</label>
                <input type="text" name="name" value="<?php echo htmlspecialchars($faculty["name"]); ?>" required>
            </div>
            <div class="form-group">
                <label>Email Address *</label>
                <input type="email" name="email" value="<?php echo htmlspecialchars($faculty["email"]); ?>" required>
            </div>
        </div>

        <div class="form-grid">
            <div class="form-group">
                <label>Department *</label>
                <select name="department" required>
                    <?php foreach ($dept_list as $d): ?>
                        <option value="<?php echo htmlspecialchars($d); ?>" <?php echo $faculty["department"] === $d ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($d); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Designation *</label>
                <select name="designation" required>
                    <?php foreach (["Assistant Professor", "Associate Professor", "Professor", "Professor & HOD", "Visiting Lecturer"] as $des): ?>
                        <option value="<?php echo htmlspecialchars($des); ?>" <?php echo $faculty["designation"] === $des ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($des); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Highest Qualification</label>
                <input type="text" name="qualification" value="<?php echo htmlspecialchars($faculty["qualification"]); ?>">
            </div>
        </div>

        <div class="form-grid">
            <div class="form-group">
                <label>Phone Number</label>
                <input type="tel" name="phone" value="<?php echo htmlspecialchars($faculty["phone"]); ?>">
            </div>
            <div class="form-group">
                <label>Joining Date</label>
                <input type="date" name="joining_date" value="<?php echo htmlspecialchars($faculty["joining_date"]); ?>">
            </div>
        </div>

        <div style="margin-top:20px; display:flex; gap:12px;">
            <button type="submit" class="btn btn-success">Save Changes</button>
            <a href="faculty.php" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>

<?php include "footer.php"; ?>
