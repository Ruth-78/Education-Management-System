<?php
include "db.php";
require_once __DIR__ . "/admin_auth.php";

$err = "";

if (isset($_GET["action"]) && $_GET["action"] === "delete") {
    $delId = intval($_GET["id"] ?? 0);
    if ($delId > 0) {
        $stmt = $conn->prepare("DELETE FROM notices WHERE id = ?");
        $stmt->bind_param("i", $delId);
        $stmt->execute();
        $stmt->close();
        header("Location: notices.php?deleted=1");
        exit;
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_notice"])) {
    $title    = trim($_POST["title"] ?? "");
    $content  = trim($_POST["content"] ?? "");
    $category = trim($_POST["category"] ?? "Announcement");
    $audience = trim($_POST["audience"] ?? "All");
    $postedBy = $_SESSION["admin"] ?? "Admin";
    $today    = date("Y-m-d");

    if ($title === "" || $content === "") {
        $err = "Notice title and message content are required.";
    } else {
        $stmt = $conn->prepare("INSERT INTO notices (title, content, category, audience, posted_by, date_posted) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssss", $title, $content, $category, $audience, $postedBy, $today);
        if ($stmt->execute()) {
            $stmt->close();
            header("Location: notices.php?success=1");
            exit;
        }
        $err = "Error publishing notice: " . $conn->error;
        $stmt->close();
    }
}

$notices = $conn->query("SELECT *, COALESCE(NULLIF(category, ''), 'General') AS disp_category FROM notices ORDER BY id DESC");

$page_title = "Notices & Announcements";
$active_page = "notices";
include "header.php";
?>

<div class="page-header">
    <div>
        <h1>Notices &amp; Announcements</h1>
        <p style="color:#64748b;">Publish campus-wide announcements, exam alerts, and student circulars.</p>
    </div>
    <div>
        <a href="#noticeForm" class="btn btn-success">+ Post New Notice</a>
    </div>
</div>

<?php if (isset($_GET["success"])): ?>
    <div class="alert-success">Notice published successfully!</div>
<?php elseif (isset($_GET["deleted"])): ?>
    <div class="alert-success">Notice deleted.</div>
<?php elseif ($err): ?>
    <div class="alert-danger"><?php echo htmlspecialchars($err); ?></div>
<?php endif; ?>

<div class="dashboard-content-grid">
    <div class="panel" id="noticeForm">
        <h3>📢 Publish Announcement</h3>
        <form method="POST">
            <div class="form-group">
                <label>Notice Title *</label>
                <input type="text" name="title" placeholder="e.g. Semester Examination Timetable" required>
            </div>
            <div class="form-grid">
                <div class="form-group">
                    <label>Category</label>
                    <select name="category">
                        <option>Announcement</option>
                        <option>Examination</option>
                        <option>Academic</option>
                        <option>Event</option>
                        <option>General</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Target Audience</label>
                    <select name="audience">
                        <option value="All">All (Public, Students &amp; Faculty)</option>
                        <option value="Students">Students Only</option>
                        <option value="Faculty">Faculty Only</option>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label>Message Content *</label>
                <textarea name="content" rows="4" placeholder="Enter circular details..." required></textarea>
            </div>
            <button type="submit" name="add_notice" class="btn btn-success">Publish Notice</button>
        </form>
    </div>

    <div class="panel">
        <h3>📋 Published Notices</h3>
        <?php if ($notices && $notices->num_rows > 0): ?>
            <div class="dashboard-notice-list">
                <?php while ($n = $notices->fetch_assoc()): ?>
                    <div class="dashboard-notice">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
                            <div>
                                <span class="badge badge-info"><?php echo htmlspecialchars($n["disp_category"]); ?></span>
                                <span class="badge badge-secondary"><?php echo htmlspecialchars($n["audience"]); ?></span>
                                <span class="notice-date" style="margin-left:6px;"><?php echo htmlspecialchars(date("M d, Y", strtotime($n["created_at"]))); ?></span>
                            </div>
                            <a href="notices.php?action=delete&id=<?php echo (int)$n["id"]; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this notice?')">Delete</a>
                        </div>
                        <h4 style="margin:8px 0 4px;"><?php echo htmlspecialchars($n["title"]); ?></h4>
                        <p style="font-size:13.5px;color:#475569;"><?php echo nl2br(htmlspecialchars($n["content"])); ?></p>
                    </div>
                <?php endwhile; ?>
            </div>
        <?php else: ?>
            <p style="color:#64748b;">No notices published yet.</p>
        <?php endif; ?>
    </div>
</div>

<?php include "footer.php"; ?>
