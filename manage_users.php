<?php
include "db.php";
require_once __DIR__ . "/admin_auth.php";

if (isset($_GET["action"]) && $_GET["action"] === "delete") {
    $delId = intval($_GET["id"] ?? 0);
    if ($delId > 0) {
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
        $stmt->bind_param("i", $delId);
        $stmt->execute();
        $stmt->close();
        header("Location: manage_users.php?deleted=1");
        exit;
    }
}

$q = trim($_GET["q"] ?? "");
$roleFilter = trim($_GET["role"] ?? "");

$sql = "SELECT id, full_name, username, email, phone, role, course, created_at FROM users WHERE 1=1";
$types = "";
$params = [];

if ($q !== "") {
    $sql .= " AND (full_name LIKE ? OR username LIKE ? OR email LIKE ?)";
    $like = "%{$q}%";
    $types .= "sss";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if (in_array($roleFilter, ["student", "faculty", "user"], true)) {
    $sql .= " AND role = ?";
    $types .= "s";
    $params[] = $roleFilter;
}
$sql .= " ORDER BY id DESC";

$stmt = $conn->prepare($sql);
if ($types !== "") {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$users = $stmt->get_result();

$page_title = "Portal Users";
$active_page = "users";
include "header.php";
?>

<div class="page-header">
    <div>
        <h1>Registered Portal Users</h1>
        <p style="color:#64748b;">Accounts registered via the User Sign Up page.</p>
    </div>
    <div>
        <a href="signup.php" target="_blank" class="btn btn-success">+ Open Sign Up Page</a>
    </div>
</div>

<?php if (isset($_GET["deleted"])): ?>
    <div class="alert-success">User account removed.</div>
<?php endif; ?>

<form method="GET" class="filter-bar">
    <input type="search" name="q" placeholder="Search name, username, or email..." value="<?php echo htmlspecialchars($q); ?>" style="flex:1;">
    <select name="role" style="width:170px;">
        <option value="">All Roles</option>
        <option value="student" <?php echo $roleFilter === "student" ? "selected" : ""; ?>>Student</option>
        <option value="faculty" <?php echo $roleFilter === "faculty" ? "selected" : ""; ?>>Faculty</option>
        <option value="user" <?php echo $roleFilter === "user" ? "selected" : ""; ?>>General User</option>
    </select>
    <button type="submit" class="btn btn-sm">Filter</button>
    <a href="manage_users.php" class="btn btn-sm btn-secondary">Reset</a>
</form>

<div class="table-responsive">
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Full Name</th>
                <th>Username</th>
                <th>Email</th>
                <th>Role</th>
                <th>Course</th>
                <th>Joined</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($users && $users->num_rows > 0): ?>
                <?php while ($u = $users->fetch_assoc()): ?>
                    <tr>
                        <td><strong>#<?php echo (int)$u["id"]; ?></strong></td>
                        <td><strong><?php echo htmlspecialchars($u["full_name"]); ?></strong></td>
                        <td>@<?php echo htmlspecialchars($u["username"]); ?></td>
                        <td><?php echo htmlspecialchars($u["email"]); ?></td>
                        <td><span class="badge badge-success"><?php echo htmlspecialchars(ucfirst($u["role"])); ?></span></td>
                        <td><?php echo htmlspecialchars($u["course"] ?: "-"); ?></td>
                        <td><?php echo htmlspecialchars(date("M d, Y", strtotime($u["created_at"]))); ?></td>
                        <td>
                            <a href="manage_users.php?action=delete&id=<?php echo (int)$u["id"]; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this user?')">Delete</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr><td colspan="8" style="text-align:center;color:#64748b;">No signed-up users yet.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php include "footer.php"; ?>
