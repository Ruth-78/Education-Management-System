<?php
include "db.php";
require_once __DIR__ . "/admin_auth.php";

$action = $_GET["action"] ?? "";
$err = "";

// Delete Department
if ($action === "delete") {
    $delId = intval($_GET["id"] ?? 0);
    if ($delId > 0) {
        $stmt = $conn->prepare("DELETE FROM departments WHERE id = ?");
        $stmt->bind_param("i", $delId);
        $stmt->execute();
        header("Location: departments.php?deleted=1");
        exit;
    }
}

// Add Department
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_dept"])) {
    $code = strtoupper(trim($_POST["dept_code"] ?? ""));
    $name = trim($_POST["dept_name"] ?? "");
    $hod = trim($_POST["hod_name"] ?? "");
    $email = trim($_POST["contact_email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");

    if (empty($code) || empty($name) || empty($hod)) {
        $err = "Department Code, Name, and HOD Name are required.";
    } else {
        $stmt = $conn->prepare("INSERT INTO departments (dept_code, dept_name, hod_name, contact_email, phone) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("sssss", $code, $name, $hod, $email, $phone);
        if ($stmt->execute()) {
            header("Location: departments.php?success=1");
            exit;
        } else {
            $err = "Error adding department: " . $conn->error;
        }
    }
}

// Query departments with faculty members & course count
$departments = $conn->query("
    SELECT d.*,
           COUNT(DISTINCT f.id) AS faculty_count,
           GROUP_CONCAT(DISTINCT f.name ORDER BY f.name SEPARATOR ', ') AS faculty_names,
           COUNT(DISTINCT c.id) AS course_count
    FROM departments d
    LEFT JOIN faculty f ON (f.department = d.dept_name OR f.department = d.dept_code)
    LEFT JOIN courses c ON (c.department = d.dept_name OR c.department = d.dept_code)
    GROUP BY d.id
    ORDER BY d.id ASC
");

$page_title = "Department Management";
$active_page = "departments";
include "header.php";
?>

<div class="page-header">
    <div>
        <h1>Department Management</h1>
        <p style="color:#64748b;">Manage academic departments, Heads of Department (HOD), and institutional divisions.</p>
    </div>
    <div>
        <a href="#deptForm" class="btn btn-success">+ Add Department</a>
    </div>
</div>

<?php if (isset($_GET["success"])): ?>
    <div class="alert-success">Department added successfully!</div>
<?php elseif (isset($_GET["deleted"])): ?>
    <div class="alert-success">Department deleted successfully.</div>
<?php elseif (isset($_GET["updated"])): ?>
    <div class="alert-success">Department updated successfully.</div>
<?php elseif ($err): ?>
    <div class="alert-danger"><?php echo htmlspecialchars($err); ?></div>
<?php endif; ?>

<div class="table-responsive" style="margin-bottom:30px;">
    <table>
        <thead>
            <tr>
                <th>Code</th>
                <th>Department Name</th>
                <th>Head of Department (HOD)</th>
                <th>Contact Email</th>
                <th>Phone</th>
                <th>Courses</th>
                <th>Department Faculty</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
        <?php if ($departments && $departments->num_rows > 0): ?>
            <?php while ($d = $departments->fetch_assoc()): ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($d["dept_code"]); ?></strong></td>
                    <td><?php echo htmlspecialchars($d["dept_name"]); ?></td>
                    <td><strong><?php echo htmlspecialchars($d["hod_name"]); ?></strong></td>
                    <td><?php echo htmlspecialchars($d["contact_email"] ?: '—'); ?></td>
                    <td><?php echo htmlspecialchars($d["phone"] ?: '—'); ?></td>
                    <td>
                        <a href="courses.php" class="badge badge-secondary" style="text-decoration:none;"><?php echo (int)$d["course_count"]; ?> courses</a>
                    </td>
                    <td>
                        <a href="faculty.php?dept=<?php echo urlencode($d["dept_name"]); ?>" class="badge badge-info" style="text-decoration:none;"><?php echo (int)$d["faculty_count"]; ?> faculty &rarr;</a>
                        <?php if (!empty($d["faculty_names"])): ?>
                            <br><small style="color:#64748b;"><?php echo htmlspecialchars($d["faculty_names"]); ?></small>
                        <?php endif; ?>
                    </td>
                    <td>
                        <a href="edit_department.php?id=<?php echo (int)$d["id"]; ?>" class="btn btn-sm">Edit</a>
                        <a href="departments.php?action=delete&id=<?php echo (int)$d["id"]; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this department?')">Delete</a>
                    </td>
                </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr>
                <td colspan="8" style="text-align:center; padding:30px; color:#64748b;">No departments found.</td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Add Department Form -->
<div id="deptForm" class="panel">
    <h3>+ Add New Department</h3>
    <form method="POST">
        <input type="hidden" name="add_dept" value="1">
        
        <div class="form-grid">
            <div class="form-group">
                <label>Department Code *</label>
                <input type="text" name="dept_code" placeholder="e.g. MCA, CS, IT" required>
            </div>
            <div class="form-group">
                <label>Department Name *</label>
                <input type="text" name="dept_name" placeholder="e.g. Department of Computer Applications" required>
            </div>
            <div class="form-group">
                <label>Head of Department (HOD) *</label>
                <input type="text" name="hod_name" placeholder="e.g. Dr. S. Ramesh" required>
            </div>
        </div>

        <div class="form-grid">
            <div class="form-group">
                <label>Contact Email</label>
                <input type="email" name="contact_email" placeholder="e.g. mca.hod@edumanage.edu">
            </div>
            <div class="form-group">
                <label>Phone Number</label>
                <input type="tel" name="phone" placeholder="e.g. 9876543210">
            </div>
        </div>

        <div style="margin-top:16px;">
            <button type="submit" class="btn btn-success">Save Department</button>
        </div>
    </form>
</div>

<?php include "footer.php"; ?>
