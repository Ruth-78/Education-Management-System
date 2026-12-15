<?php
include "db.php";
require_once __DIR__ . "/admin_auth.php";

$action = $_GET["action"] ?? "";
$msg = "";
$err = "";

// Handle Delete
if ($action === "delete") {
    $delId = intval($_GET["id"] ?? 0);
    if ($delId > 0) {
        $stmt = $conn->prepare("DELETE FROM faculty WHERE id = ?");
        $stmt->bind_param("i", $delId);
        $stmt->execute();
        header("Location: faculty.php?deleted=1");
        exit;
    }
}

// Handle Add Faculty
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_faculty"])) {
    $fac_id = trim($_POST["faculty_id"] ?? "");
    $name = trim($_POST["name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $dept = trim($_POST["department"] ?? "");
    $desig = trim($_POST["designation"] ?? "");
    $qual = trim($_POST["qualification"] ?? "");
    $join = trim($_POST["joining_date"] ?? date("Y-m-d"));

    if (empty($fac_id) || empty($name) || empty($email) || empty($dept)) {
        $err = "Please fill in all required fields (Faculty ID, Name, Email, Department).";
    } else {
        $stmt = $conn->prepare("INSERT INTO faculty (faculty_id, name, email, phone, department, designation, qualification, joining_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssssss", $fac_id, $name, $email, $phone, $dept, $desig, $qual, $join);
        if ($stmt->execute()) {
            syncFacultyPortalAccount($conn, $fac_id, $name, $email, $phone, $dept, "faculty123");
            header("Location: faculty.php?success=1");
            exit;
        } else {
            $err = "Error adding faculty: " . $conn->error;
        }
    }
}

// Fetch departments for dropdown
$depts = $conn->query("SELECT dept_name FROM departments ORDER BY dept_name ASC");
$dept_list = [];
if ($depts) {
    while ($d = $depts->fetch_assoc()) {
        $dept_list[] = $d["dept_name"];
    }
}

// Filter and search
$filter_dept = trim($_GET["dept"] ?? "");
$search = trim($_GET["search"] ?? "");

$sql = "SELECT f.*, CASE WHEN u.id IS NOT NULL THEN 1 ELSE 0 END AS portal_active FROM faculty f LEFT JOIN users u ON (u.email = f.email AND u.role = 'faculty') WHERE 1=1";
$params = [];
$types = "";

if ($filter_dept !== "") {
    $sql .= " AND f.department = ?";
    $params[] = $filter_dept;
    $types .= "s";
}
if ($search !== "") {
    $sql .= " AND (f.name LIKE ? OR f.faculty_id LIKE ? OR f.email LIKE ?)";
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
$faculty_list = $stmt->get_result();

$page_title = "Faculty Management";
$active_page = "faculty";
include "header.php";
?>

<div class="page-header">
    <div>
        <h1>Faculty Management</h1>
        <p style="color:#64748b;">Manage teaching staff, departmental assignments, and academic qualifications.</p>
    </div>
    <div>
        <a href="#facultyForm" class="btn btn-success">+ Add Faculty</a>
    </div>
</div>

<?php if (isset($_GET["success"])): ?>
    <div class="alert-success">Faculty member added successfully!</div>
<?php elseif (isset($_GET["deleted"])): ?>
    <div class="alert-success">Faculty record removed successfully.</div>
<?php elseif (isset($_GET["updated"])): ?>
    <div class="alert-success">Faculty details updated successfully.</div>
<?php elseif ($err): ?>
    <div class="alert-danger"><?php echo htmlspecialchars($err); ?></div>
<?php endif; ?>

<!-- Faculty Table Filter -->
<form method="GET" class="filter-bar">
    <input type="text" name="search" placeholder="Search by name, ID or email..." value="<?php echo htmlspecialchars($search); ?>" style="flex:1; min-width:200px;">
    
    <select name="dept" onchange="this.form.submit()" style="width:230px;">
        <option value="">All Departments</option>
        <?php foreach ($dept_list as $d): ?>
            <option value="<?php echo htmlspecialchars($d); ?>" <?php echo $filter_dept === $d ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($d); ?>
            </option>
        <?php endforeach; ?>
    </select>

    <button type="submit" class="btn btn-sm">Search</button>
    <?php if ($search || $filter_dept): ?>
        <a href="faculty.php" class="btn btn-sm btn-secondary">Clear</a>
    <?php endif; ?>
</form>

<div class="table-responsive" style="margin-bottom:30px;">
    <table>
        <thead>
            <tr>
                <th>Faculty ID</th>
                <th>Name</th>
                <th>Department</th>
                <th>Designation</th>
                <th>Qualification</th>
                <th>Portal Access</th>
                <th>Contact</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
        <?php if ($faculty_list && $faculty_list->num_rows > 0): ?>
            <?php while ($f = $faculty_list->fetch_assoc()): ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($f["faculty_id"]); ?></strong></td>
                    <td>
                        <strong><?php echo htmlspecialchars($f["name"]); ?></strong><br>
                        <small style="color:#64748b;"><?php echo htmlspecialchars($f["email"]); ?></small>
                    </td>
                    <td><span class="badge badge-info"><?php echo htmlspecialchars($f["department"]); ?></span></td>
                    <td><?php echo htmlspecialchars($f["designation"]); ?></td>
                    <td><?php echo htmlspecialchars($f["qualification"] ?: '—'); ?></td>
                    <td><span class="badge badge-success">Teacher Portal</span></td>
                    <td><?php echo htmlspecialchars($f["phone"] ?: '—'); ?></td>
                    <td>
                        <a href="edit_faculty.php?id=<?php echo (int)$f["id"]; ?>" class="btn btn-sm">Edit</a>
                        <a href="faculty.php?action=delete&id=<?php echo (int)$f["id"]; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Remove this faculty member?')">Delete</a>
                    </td>
                </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr>
                <td colspan="8" style="text-align:center; padding:30px; color:#64748b;">No faculty records found.</td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Add Faculty Form Panel -->
<div id="facultyForm" class="panel">
    <h3>+ Add New Faculty Member</h3>
    <form method="POST">
        <input type="hidden" name="add_faculty" value="1">
        
        <div class="form-grid">
            <div class="form-group">
                <label>Faculty ID *</label>
                <input type="text" name="faculty_id" placeholder="e.g. FAC-006" required>
            </div>
            <div class="form-group">
                <label>Full Name *</label>
                <input type="text" name="name" placeholder="e.g. Dr. Rajesh Kumar" required>
            </div>
            <div class="form-group">
                <label>Email Address *</label>
                <input type="email" name="email" placeholder="e.g. rajesh.k@edumanage.edu" required>
            </div>
        </div>

        <div class="form-grid">
            <div class="form-group">
                <label>Department *</label>
                <select name="department" required>
                    <option value="">-- Select Department --</option>
                    <?php foreach ($dept_list as $d): ?>
                        <option value="<?php echo htmlspecialchars($d); ?>"><?php echo htmlspecialchars($d); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Designation *</label>
                <select name="designation" required>
                    <option>Assistant Professor</option>
                    <option>Associate Professor</option>
                    <option>Professor</option>
                    <option>Professor &amp; HOD</option>
                    <option>Visiting Lecturer</option>
                </select>
            </div>
            <div class="form-group">
                <label>Highest Qualification</label>
                <input type="text" name="qualification" placeholder="e.g. Ph.D, M.Tech, MCA">
            </div>
        </div>

        <div class="form-grid">
            <div class="form-group">
                <label>Phone Number</label>
                <input type="tel" name="phone" placeholder="e.g. 9840112233">
            </div>
            <div class="form-group">
                <label>Joining Date</label>
                <input type="date" name="joining_date" value="<?php echo date("Y-m-d"); ?>">
            </div>
        </div>

        <div style="margin-top:16px;">
            <button type="submit" class="btn btn-success">Save Faculty Member</button>
        </div>
    </form>
</div>

<?php include "footer.php"; ?>
