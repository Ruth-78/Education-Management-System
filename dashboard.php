<?php
include "db.php";
require_once __DIR__ . "/admin_auth.php";

function getDashboardCount($conn, string $sql): int {
    if (!($conn instanceof mysqli) || $conn->connect_error) {
        return 0;
    }
    $res = @$conn->query($sql);
    return $res ? (int)($res->fetch_assoc()["total"] ?? 0) : 0;
}

function getDashboardSum($conn, string $sql): float {
    if (!($conn instanceof mysqli) || $conn->connect_error) {
        return 0.0;
    }
    $res = @$conn->query($sql);
    return $res ? (float)($res->fetch_assoc()["total"] ?? 0) : 0.0;
}

$total_students = getDashboardCount($conn, "SELECT COUNT(*) AS total FROM students");
$total_faculty  = getDashboardCount($conn, "SELECT COUNT(*) AS total FROM faculty");
$total_courses  = getDashboardCount($conn, "SELECT COUNT(*) AS total FROM courses");
$total_depts    = getDashboardCount($conn, "SELECT COUNT(*) AS total FROM departments");
$fees_collected = getDashboardSum($conn, "SELECT COALESCE(SUM(amount_paid), 0) AS total FROM fees");
$books_issued   = getDashboardCount($conn, "SELECT COUNT(*) AS total FROM book_issues WHERE status = 'Issued'");
$total_users    = getDashboardCount($conn, "SELECT COUNT(*) AS total FROM users");

$ad_msg = "";
$ad_err = "";
if ($_SERVER["REQUEST_METHOD"] === "POST" && $conn instanceof mysqli && !$conn->connect_error) {
    if (isset($_POST["add_college_ad"])) {
        $adTitle = trim($_POST["ad_title"] ?? "");
        $adCat = trim($_POST["ad_category"] ?? "Admissions");
        $adBadge = trim($_POST["ad_badge"] ?? "FEATURED");
        $adDesc = trim($_POST["ad_description"] ?? "");
        $adCtaLabel = trim($_POST["ad_cta_label"] ?? "Learn More");
        $adCtaUrl = trim($_POST["ad_cta_url"] ?? "signup.php");
        $adTheme = in_array($_POST["ad_theme"] ?? "", ["blue", "green", "purple", "amber"], true) ? $_POST["ad_theme"] : "blue";

        if ($adTitle === "" || $adDesc === "") {
            $ad_err = "Advertisement Title and Description are required.";
        } else {
            $aStmt = $conn->prepare("INSERT INTO college_advertisements (title, category, badge_text, description, cta_label, cta_url, theme_color, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)");
            if ($aStmt) {
                $aStmt->bind_param("sssssss", $adTitle, $adCat, $adBadge, $adDesc, $adCtaLabel, $adCtaUrl, $adTheme);
                if ($aStmt->execute()) {
                    $ad_msg = "College advertisement '{$adTitle}' published to main dashboards!";
                } else {
                    $ad_err = "Could not publish advertisement.";
                }
                $aStmt->close();
            }
        }
    } elseif (isset($_POST["delete_college_ad"])) {
        $adId = intval($_POST["delete_college_ad"]);
        if ($adId > 0) {
            $dStmt = $conn->prepare("DELETE FROM college_advertisements WHERE id = ?");
            if ($dStmt) {
                $dStmt->bind_param("i", $adId);
                $dStmt->execute();
                $dStmt->close();
                $ad_msg = "College advertisement #{$adId} removed.";
            }
        }
    }
}

$latest_notices = [];
$course_breakdown = [];
$campus_ads = [];
$recent_students = [];
if ($conn instanceof mysqli && !$conn->connect_error) {
    $nRes = @$conn->query("SELECT id, title, content, COALESCE(NULLIF(category, ''), 'General') AS category, created_at FROM notices ORDER BY id DESC LIMIT 4");
    if ($nRes) {
        while ($row = $nRes->fetch_assoc()) {
            $latest_notices[] = $row;
        }
    }

    $cRes = @$conn->query("SELECT course, COUNT(*) AS cnt FROM students GROUP BY course ORDER BY cnt DESC");
    if ($cRes) {
        while ($row = $cRes->fetch_assoc()) {
            $course_breakdown[] = $row;
        }
    }

    $adRes = @$conn->query("SELECT * FROM college_advertisements ORDER BY id DESC LIMIT 8");
    if ($adRes) {
        while ($row = $adRes->fetch_assoc()) {
            $campus_ads[] = $row;
        }
    }

    $stRes = @$conn->query("SELECT id, roll_no, name, email, course FROM students ORDER BY id DESC LIMIT 6");
    if ($stRes) {
        while ($row = $stRes->fetch_assoc()) {
            $recent_students[] = $row;
        }
    }
}

$page_title = "Admin Dashboard";
$active_page = "dashboard";
include "header.php";
?>

<?php if (!($conn instanceof mysqli) || $conn->connect_error): ?>
    <div class="alert-danger">
        <strong>Database Offline:</strong> Could not connect to MySQL (<code>education_db</code>). Please start <strong>MySQL</strong> in the XAMPP Control Panel.
        <?php if (!empty($db_error)) echo "<br><small>Details: " . htmlspecialchars($db_error) . "</small>"; ?>
    </div>
<?php endif; ?>

<section class="admin-overview-hero">
    <div>
        <p class="eyebrow">ADMINISTRATION OVERVIEW</p>
        <h1>Good work starts with a clear view.</h1>
        <p>Manage your campus, keep records up to date, and stay on top of the latest activity across all 14 modules.</p>
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <a href="add_student.php" class="btn btn-light">+ Enroll a student</a>
            <a href="reports.php" class="btn btn-glass">View analytics</a>
            <a href="manage_users.php" class="btn btn-glass">Portal Users (<?php echo $total_users; ?>)</a>
        </div>
    </div>
    <div class="admin-glance-card">
        <small style="font-size:10px;font-weight:700;color:#2563eb;letter-spacing:1px;">EDUMANAGE</small>
        <h3 style="margin:4px 0 6px;">Campus at a glance</h3>
        <p style="font-size:12.5px;color:#64748b;">One workspace for your institution</p>
    </div>
</section>

<div class="dashboard-grid">
    <a href="view_students.php" class="dashboard-card" title="Open Student Management">
        <h3>Total Students</h3>
        <h1 data-count="<?php echo $total_students; ?>"><?php echo $total_students; ?></h1>
    </a>
    <a href="faculty.php" class="dashboard-card success-card" title="Open Faculty Management">
        <h3>Total Faculty</h3>
        <h1 data-count="<?php echo $total_faculty; ?>"><?php echo $total_faculty; ?></h1>
    </a>
    <a href="courses.php" class="dashboard-card purple-card" title="Open Course Management">
        <h3>Academic Courses</h3>
        <h1 data-count="<?php echo $total_courses; ?>"><?php echo $total_courses; ?></h1>
    </a>
    <a href="departments.php" class="dashboard-card warning-card" title="Open Department Management">
        <h3>Departments</h3>
        <h1 data-count="<?php echo $total_depts; ?>"><?php echo $total_depts; ?></h1>
    </a>
    <a href="fees.php" class="dashboard-card success-card" title="Open Fees Management">
        <h3>Fees Collected</h3>
        <h1>&#8377;<?php echo number_format($fees_collected, 0); ?></h1>
    </a>
    <a href="library.php" class="dashboard-card warning-card" title="Open Library Management">
        <h3>Books Currently Issued</h3>
        <h1 data-count="<?php echo $books_issued; ?>"><?php echo $books_issued; ?></h1>
    </a>
</div>

<div class="dashboard-content-grid">
    <div class="panel">
        <p class="eyebrow" style="color:#2563eb;">SHORTCUTS</p>
        <h3>Quick actions</h3>
        <div class="dashboard-action-list">
            <a href="add_student.php" class="btn btn-sm">+ Add Student</a>
            <a href="faculty.php" class="btn btn-sm btn-secondary">👨‍🏫 Add Faculty</a>
            <a href="attendance.php" class="btn btn-sm btn-secondary">📋 Mark Attendance</a>
            <a href="exams.php" class="btn btn-sm btn-secondary">📝 Schedule Exam</a>
            <a href="fees.php" class="btn btn-sm btn-secondary">💳 Record Fee</a>
            <a href="library.php" class="btn btn-sm btn-secondary">📖 Issue Book</a>
            <a href="notices.php" class="btn btn-sm btn-secondary">📢 Post Notice</a>
            <a href="campus_pulse.php" class="btn btn-sm btn-secondary">⚡ Campus Pulse</a>
            <a href="manage_users.php" class="btn btn-sm btn-secondary">👥 Portal Users (<?php echo $total_users; ?>)</a>
        </div>
    </div>

    <div class="panel">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
            <div>
                <p class="eyebrow" style="color:#2563eb;">CAMPUS UPDATES</p>
                <h3 style="margin-bottom:0;">Latest notices</h3>
            </div>
            <a href="notices.php" style="font-size:13px;font-weight:600;text-decoration:none;">All notices &rarr;</a>
        </div>
        <?php if (empty($latest_notices)): ?>
            <p style="color:#64748b;">No notices published yet.</p>
        <?php else: ?>
            <div class="dashboard-notice-list">
                <?php foreach ($latest_notices as $n): ?>
                    <div class="dashboard-notice">
                        <div style="display:flex;justify-content:space-between;align-items:center;">
                            <strong><?php echo htmlspecialchars($n["title"]); ?></strong>
                            <span class="notice-date"><?php echo htmlspecialchars(date("M d, Y", strtotime($n["created_at"]))); ?></span>
                        </div>
                        <p style="font-size:13px;color:#475569;margin-top:4px;"><?php echo htmlspecialchars(mb_strimwidth($n["content"], 0, 110, "...")); ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($ad_msg): ?><div class="alert-success"><?php echo htmlspecialchars($ad_msg); ?></div><?php endif; ?>
<?php if ($ad_err): ?><div class="alert-danger"><?php echo htmlspecialchars($ad_err); ?></div><?php endif; ?>

<div class="dashboard-content-grid">
    <div class="panel">
        <p class="eyebrow" style="color:#2563eb;">CAMPUS PROMOTIONS &amp; HIGHLIGHTS</p>
        <h3>📣 Post College Advertisement</h3>
        <form method="POST">
            <input type="hidden" name="add_college_ad" value="1">
            <div class="form-grid">
                <div class="form-group">
                    <label>Title *</label>
                    <input type="text" name="ad_title" placeholder="e.g. Campus Placement Drive 2026" required>
                </div>
                <div class="form-group">
                    <label>Category</label>
                    <select name="ad_category">
                        <option value="Admissions">Admissions</option>
                        <option value="Placements">Placements</option>
                        <option value="Tech Fest">Tech Fest</option>
                        <option value="Scholarship">Scholarship</option>
                        <option value="Workshop">Workshop</option>
                    </select>
                </div>
            </div>
            <div class="form-grid">
                <div class="form-group">
                    <label>Badge Label</label>
                    <input type="text" name="ad_badge" value="FEATURED" placeholder="e.g. APPLY NOW">
                </div>
                <div class="form-group">
                    <label>Card Accent</label>
                    <select name="ad_theme">
                        <option value="blue">Blue</option>
                        <option value="green">Green</option>
                        <option value="purple">Purple</option>
                        <option value="amber">Amber</option>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label>Advertisement Details *</label>
                <textarea name="ad_description" rows="2" placeholder="Highlight key dates, eligibility, or campus achievements..." required></textarea>
            </div>
            <div class="form-grid">
                <div class="form-group">
                    <label>Button Text</label>
                    <input type="text" name="ad_cta_label" value="Learn More">
                </div>
                <div class="form-group">
                    <label>Target Page / URL</label>
                    <input type="text" name="ad_cta_url" value="signup.php">
                </div>
            </div>
            <button type="submit" class="btn">Publish Advertisement</button>
        </form>
    </div>

    <div class="panel">
        <div class="section-heading">
            <div>
                <p class="eyebrow" style="color:#2563eb;">RECENT ENROLLMENTS</p>
                <h3 style="margin:0;">🎓 College Students (<?php echo $total_students; ?>)</h3>
            </div>
            <a href="view_students.php" style="font-size:13px;font-weight:600;text-decoration:none;">View All &rarr;</a>
        </div>
        <?php if (empty($recent_students)): ?>
            <p style="color:#64748b;">No college students enrolled yet.</p>
        <?php else: ?>
            <div class="students-spotlight-grid" style="margin-bottom:14px;">
                <?php foreach ($recent_students as $rs): ?>
                    <div class="student-spotlight-card">
                        <div class="spotlight-avatar"><?php echo htmlspecialchars(strtoupper(substr($rs["name"], 0, 1))); ?></div>
                        <div style="min-width:0;">
                            <strong style="display:block;font-size:13.5px;"><?php echo htmlspecialchars($rs["name"]); ?></strong>
                            <small style="color:var(--muted);"><?php echo htmlspecialchars($rs["roll_no"] ?: ("#" . $rs["id"])); ?> &bull; <?php echo htmlspecialchars($rs["course"]); ?></small>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($campus_ads)): ?>
            <h4 style="margin:10px 0 8px;">Active Advertisements (<?php echo count($campus_ads); ?>)</h4>
            <?php foreach ($campus_ads as $ad): ?>
                <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding:8px 10px;background:var(--surface-alt);border:1px solid var(--border);border-radius:8px;margin-bottom:6px;font-size:13px;">
                    <div>
                        <span class="badge badge-info"><?php echo htmlspecialchars($ad["category"]); ?></span>
                        <strong><?php echo htmlspecialchars($ad["title"]); ?></strong>
                    </div>
                    <form method="POST" style="margin:0;">
                        <input type="hidden" name="delete_college_ad" value="<?php echo (int)$ad["id"]; ?>">
                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                    </form>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($course_breakdown)): ?>
<div class="panel">
    <h3>📊 Live Student Distribution by Course</h3>
    <?php foreach ($course_breakdown as $cb):
        $cnt = (int)$cb["cnt"];
        $pct = $total_students > 0 ? round(($cnt / $total_students) * 100) : 0;
    ?>
        <div style="margin-bottom:12px;">
            <div style="display:flex;justify-content:space-between;font-size:13.5px;margin-bottom:4px;">
                <strong><?php echo htmlspecialchars($cb["course"]); ?></strong>
                <span><?php echo $cnt; ?> student(s) (<?php echo $pct; ?>%)</span>
            </div>
            <div style="background:#e2e8f0;height:8px;border-radius:999px;overflow:hidden;">
                <div style="background:#2563eb;height:100%;width:<?php echo $pct; ?>%;"></div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php include "footer.php"; ?>
