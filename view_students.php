<?php
include "db.php";
require_once __DIR__ . "/admin_auth.php";

$search = trim($_GET["search"] ?? "");
$filter_course = trim($_GET["course"] ?? "");

$courses = ($conn instanceof mysqli && !$conn->connect_error) ? getCourseOptions($conn) : [];

$sql = "
    SELECT s.*, CASE WHEN sa.student_id IS NOT NULL THEN 1 ELSE 0 END AS portal_enabled
    FROM students s
    LEFT JOIN student_accounts sa ON sa.student_id = s.id
    WHERE 1=1
";
$types = "";
$params = [];

if ($search !== "") {
    $sql .= " AND (s.name LIKE ? OR s.email LIKE ? OR s.phone LIKE ? OR s.roll_no LIKE ?)";
    $like = "%{$search}%";
    $types .= "ssss";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($filter_course !== "") {
    $sql .= " AND s.course = ?";
    $types .= "s";
    $params[] = $filter_course;
}

$sql .= " ORDER BY s.id DESC";

$res = false;
if ($conn instanceof mysqli && !$conn->connect_error) {
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        if ($types !== "") {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
    }
}

$page_title = "Student Management";
$active_page = "students";
include "header.php";
?>

<div class="page-header">
    <div>
        <h1>Student Management</h1>
        <p style="color:#64748b;">Manage student admissions, profiles, and academic records.</p>
    </div>
    <div>
        <a href="add_student.php" class="btn">+ Add New Student</a>
    </div>
</div>

<?php if (isset($_GET["success"])): ?>
    <div class="alert-success">Student added successfully!</div>
<?php elseif (isset($_GET["updated"])): ?>
    <div class="alert-success">Student updated successfully!</div>
<?php elseif (isset($_GET["deleted"])): ?>
    <div class="alert-success">Student deleted successfully.</div>
<?php endif; ?>

<form method="GET" class="filter-bar">
    <input type="search" id="studentSearch" name="search" placeholder="Search by name, email, or phone..." value="<?php echo htmlspecialchars($search); ?>" style="flex:1;">
    <select id="courseFilter" name="course" style="width:180px;">
        <option value="">All Courses</option>
        <?php foreach ($courses as $c): ?>
            <option value="<?php echo htmlspecialchars($c["code"]); ?>" <?php echo $filter_course === $c["code"] ? "selected" : ""; ?>>
                <?php echo htmlspecialchars($c["code"]); ?>
            </option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-sm">Filter</button>
</form>

<div class="table-responsive">
    <table id="studentsTable">
        <thead>
            <tr>
                <th>ID</th>
                <th>Name</th>
                <th>Email</th>
                <th>Course</th>
                <th>Student Portal</th>
                <th>Phone</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody id="studentsTableBody">
            <?php if ($res && $res->num_rows > 0): ?>
                <?php while ($row = $res->fetch_assoc()): ?>
                    <tr>
                        <td><strong>#<?php echo (int)$row["id"]; ?></strong></td>
                        <td>
                            <strong><?php echo htmlspecialchars($row["name"]); ?></strong>
                            <?php if (!empty($row["roll_no"])): ?>
                                <br><small style="color:#64748b;"><?php echo htmlspecialchars($row["roll_no"]); ?></small>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($row["email"]); ?></td>
                        <td><span class="badge badge-info"><?php echo htmlspecialchars($row["course"]); ?></span></td>
                        <td>
                            <?php if ((int)$row["portal_enabled"] === 1): ?>
                                <span class="badge badge-success">Enabled</span>
                            <?php else: ?>
                                <span class="badge badge-secondary">Not set</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($row["phone"] ?: "-"); ?></td>
                        <td>
                            <a href="edit_student.php?id=<?php echo (int)$row["id"]; ?>" class="btn btn-sm">Edit</a>
                            <a href="delete_student.php?id=<?php echo (int)$row["id"]; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this student?')">Delete</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr><td colspan="7" style="text-align:center;color:#64748b;">No student records found.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php include "footer.php"; ?>
