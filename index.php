<?php
session_start();
include_once "db.php";

$totalStudents = 0;
$totalCourses  = 0;
$totalFaculty  = 0;
$notices       = [];
$campusAds     = [];
$collegeStudents = [];

if ($conn instanceof mysqli && !$conn->connect_error) {
    if ($r = $conn->query("SELECT COUNT(*) AS total FROM students")) {
        $totalStudents = (int)($r->fetch_assoc()["total"] ?? 0);
    }
    if ($r = $conn->query("SELECT COUNT(*) AS total FROM courses")) {
        $totalCourses = (int)($r->fetch_assoc()["total"] ?? 0);
    }
    if ($r = $conn->query("SELECT COUNT(*) AS total FROM faculty")) {
        $totalFaculty = (int)($r->fetch_assoc()["total"] ?? 0);
    }
    $nRes = $conn->query("SELECT title, content, COALESCE(NULLIF(category, ''), 'Announcement') AS category, created_at FROM notices WHERE LOWER(audience) IN ('all', 'students') ORDER BY id DESC LIMIT 3");
    if ($nRes) {
        while ($row = $nRes->fetch_assoc()) {
            $notices[] = $row;
        }
    }
    $adRes = @$conn->query("SELECT * FROM college_advertisements WHERE is_active = 1 ORDER BY id DESC LIMIT 4");
    if ($adRes) {
        while ($row = $adRes->fetch_assoc()) {
            $campusAds[] = $row;
        }
    }
    $stRes = @$conn->query("SELECT id, roll_no, name, email, course FROM students ORDER BY id DESC LIMIT 8");
    if ($stRes) {
        while ($row = $stRes->fetch_assoc()) {
            $collegeStudents[] = $row;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EduManage - Education Management System</title>
    <link rel="stylesheet" href="style.css?v=20261129">
    <script src="script.js?v=20261127" defer></script>
</head>
<body class="home-page">
    <header class="home-navbar">
        <a class="auth-brand" href="index.php" style="margin-bottom:0;"><span class="auth-brand-mark">E</span> EduManage</a>
        <nav>
            <a href="#features">Platform</a>
            <a href="student_dashboard.php" style="color: #2563eb; font-weight: 700;">Student Portal</a>
            <a href="student_login.php?demo_faculty=FAC-001">Faculty Portal</a>
            <a href="signup.php">Sign Up</a>
            <a href="forgot_password.php">Forgot Password</a>
            <button type="button" id="themeToggle" class="theme-btn">🌙 Dark Mode</button>
            <a class="btn btn-sm" href="login.php">Admin Login</a>
        </nav>
    </header>

    <main>
        <section class="home-hero">
            <div class="home-hero-copy">
                <p class="eyebrow">ONE CAMPUS. ONE CLEAR VIEW.</p>
                <h1>Better tools for a better learning experience.</h1>
                <p>Keep academic records organized and give students and users a simple, secure way to register, view attendance, and check examination results.</p>
                <div class="home-actions">
                    <a href="student_login.php" class="btn">User / Student portal <span aria-hidden="true">&rarr;</span></a>
                    <a href="signup.php" class="btn btn-light">Create User Account</a>
                    <a href="login.php" class="btn btn-glass">Administrator sign in</a>
                </div>
                <div class="home-trust"><span class="trust-dot"></span> <?php echo $totalStudents; ?> Students &bull; <?php echo $totalFaculty; ?> Faculty &bull; <?php echo $totalCourses; ?> Active Courses</div>
            </div>
            <div class="home-hero-art" aria-hidden="true">
                <div class="hero-dashboard-card">
                    <div class="hero-card-top"><span class="hero-card-icon">E</span><span>STUDENT OVERVIEW</span><span class="hero-live-dot"></span></div>
                    <div class="hero-card-title">Your progress, at a glance</div>
                    <div class="hero-progress-row"><span>Academic records</span><strong>Organized</strong></div>
                    <div class="hero-progress"><span></span></div>
                    <div class="hero-mini-grid">
                        <div><small>PROFILE</small><strong>Up to date</strong></div>
                        <div><small>RESULTS</small><strong>Easy to view</strong></div>
                    </div>
                </div>
                <div class="hero-floating-badge"><span>✓</span> Learning in focus</div>
            </div>
        </section>

        <section class="home-features" id="features">
            <div class="home-section-heading">
                <p class="eyebrow">A CONNECTED CAMPUS</p>
                <h2>Everything in its right place.</h2>
                <p>Purpose-built spaces for administrators, faculty, and students.</p>
            </div>
            <div class="home-feature-grid">
                <article class="home-feature-card">
                    <span class="feature-icon feature-blue">01</span>
                    <h3>Student &amp; User Signup</h3>
                    <p>Section-by-section validated registration for Students, Teachers, and Portal Users.</p>
                    <a href="signup.php">Open Sign Up &rarr;</a>
                </article>
                <article class="home-feature-card">
                    <span class="feature-icon feature-green">02</span>
                    <h3>Streaks &amp; Absent-Day Notes</h3>
                    <p>Track Daily Study, Attendance, Assignment &amp; Absent-Day Catch-Up Streaks directly in one place.</p>
                    <div style="display:flex;flex-wrap:wrap;gap:10px;">
                        <a href="student_dashboard.php?tab=tab-streaks">🔥 Academic Streaks &rarr;</a>
                        <a href="student_dashboard.php?tab=tab-missed-notes">📚 Missed Notes &rarr;</a>
                    </div>
                </article>
                <article class="home-feature-card">
                    <span class="feature-icon feature-violet">03</span>
                    <h3>Student Portal, Fees &amp; Exams</h3>
                    <p>View attendance, fees paid &amp; balance, semester results, and register for semester exam courses.</p>
                    <div style="display:flex;flex-wrap:wrap;gap:8px;">
                        <a href="student_login.php?demo_id=1">Student Portal &rarr;</a>
                        <a href="student_dashboard.php?tab=tab-fees">Fees &amp; Balance</a>
                        <a href="student_dashboard.php?tab=tab-results">Results</a>
                        <a href="student_dashboard.php?tab=tab-exam-reg">Exam Reg</a>
                    </div>
                </article>
                <article class="home-feature-card">
                    <span class="feature-icon feature-blue">04</span>
                    <h3>Teacher / Faculty Portal</h3>
                    <p>Manage department leaves, daily class notes, Assignments, Course Materials, and Internal Marks.</p>
                    <div style="display:flex;flex-wrap:wrap;gap:8px;">
                        <a href="student_login.php?demo_faculty=FAC-001">Open Faculty Portal &rarr;</a>
                        <a href="faculty_portal.php?tab=ftab-assignments">Assignments</a>
                        <a href="faculty_portal.php?tab=ftab-materials">Materials</a>
                        <a href="faculty_portal.php?tab=ftab-internal-marks">Internal Marks</a>
                    </div>
                </article>
                <article class="home-feature-card">
                    <span class="feature-icon feature-green">05</span>
                    <h3>Admin, Attendance &amp; Recovery</h3>
                    <p>Manage students, mark daily attendance, post class notes, fees, notices, or reset passwords.</p>
                    <div style="display:flex;flex-wrap:wrap;gap:10px;">
                        <a href="login.php">Admin Login &rarr;</a>
                        <a href="forgot_password.php">Forgot Password &rarr;</a>
                    </div>
                </article>
            </div>
        </section>

        <?php if (!empty($campusAds)): ?>
        <section class="home-features" style="margin-top:24px;">
            <div class="home-section-heading" style="margin-bottom:20px;">
                <p class="eyebrow">CAMPUS ADVERTISEMENTS &amp; HIGHLIGHTS</p>
                <h2>Admissions, Placements &amp; Upcoming Events</h2>
                <p>Latest college opportunities, scholarships, and institutional announcements.</p>
            </div>
            <div class="campus-ads-grid">
                <?php foreach ($campusAds as $ad): ?>
                    <article class="campus-ad-card ad-<?php echo htmlspecialchars($ad["theme_color"] ?? "blue"); ?>">
                        <div>
                            <div class="ad-badge-row">
                                <span class="badge badge-secondary"><?php echo htmlspecialchars($ad["category"]); ?></span>
                                <span class="ad-highlight-pill"><?php echo htmlspecialchars($ad["badge_text"]); ?></span>
                            </div>
                            <h3 style="margin:10px 0 6px;font-size:17px;"><?php echo htmlspecialchars($ad["title"]); ?></h3>
                            <p style="font-size:13.5px;color:var(--muted);margin:0;"><?php echo htmlspecialchars($ad["description"]); ?></p>
                        </div>
                        <?php if (!empty($ad["cta_url"])): ?>
                            <a href="<?php echo htmlspecialchars($ad["cta_url"]); ?>" class="btn btn-sm" style="align-self:flex-start;">
                                <?php echo htmlspecialchars($ad["cta_label"] ?: "Explore"); ?> &rarr;
                            </a>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <?php if (!empty($collegeStudents)): ?>
        <section class="home-features" style="margin-top:24px;">
            <div class="panel">
                <div class="section-heading">
                    <div>
                        <p class="eyebrow" style="color:var(--primary);">CAMPUS COMMUNITY</p>
                        <h2 style="margin:0;">🎓 College Students Directory (<?php echo $totalStudents; ?> Enrolled)</h2>
                    </div>
                    <a href="signup.php" class="btn btn-sm">+ Enroll / Register Student</a>
                </div>
                <div class="students-spotlight-grid">
                    <?php foreach ($collegeStudents as $cs): ?>
                        <div class="student-spotlight-card">
                            <div class="spotlight-avatar"><?php echo htmlspecialchars(strtoupper(substr($cs["name"], 0, 1))); ?></div>
                            <div style="min-width:0;flex:1;">
                                <strong style="display:block;font-size:14.5px;"><?php echo htmlspecialchars($cs["name"]); ?></strong>
                                <small style="color:var(--muted);display:block;"><?php echo htmlspecialchars($cs["roll_no"] ?: ("ID #" . $cs["id"])); ?> &bull; <span class="badge badge-info" style="font-size:10.5px;"><?php echo htmlspecialchars($cs["course"]); ?></span></small>
                                <a href="student_login.php?demo_id=<?php echo (int)$cs["id"]; ?>" style="font-size:12px;font-weight:600;text-decoration:none;">Open Student Dashboard &rarr;</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <?php if (!empty($notices)): ?>
        <section class="home-features" style="margin-top:20px;">
            <div class="panel">
                <h2>📢 Latest Campus Notices</h2>
                <div class="dashboard-notice-list">
                    <?php foreach ($notices as $notice): ?>
                        <div class="dashboard-notice">
                            <span class="badge badge-info"><?php echo htmlspecialchars($notice["category"]); ?></span>
                            <span class="notice-date" style="margin-left:8px;"><?php echo htmlspecialchars(date("M d, Y", strtotime($notice["created_at"]))); ?></span>
                            <h4 style="margin:6px 0 4px;"><?php echo htmlspecialchars($notice["title"]); ?></h4>
                            <p style="color:#475569;font-size:14px;"><?php echo nl2br(htmlspecialchars($notice["content"])); ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php endif; ?>
    </main>

    <footer class="home-footer">
        <a class="auth-brand" href="index.php" style="margin-bottom:0;"><span class="auth-brand-mark">E</span> EduManage</a>
        <span>Education Management System</span>
    </footer>
</body>
</html>
