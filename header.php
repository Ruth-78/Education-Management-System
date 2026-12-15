<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION["admin"])) {
    header("Location: login.php");
    exit;
}
$page_title = $page_title ?? "Education Management System";
$active_page = $active_page ?? "dashboard";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - EduManage</title>
    <link rel="stylesheet" href="style.css?v=20261129">
    <script src="script.js?v=20261127" defer></script>
</head>
<body>
<header class="navbar">
    <h2>🎓 EduManage</h2>
    <div>
        <span>👤 Welcome, <strong><?php echo htmlspecialchars($_SESSION["admin"]); ?></strong></span>
        <a href="profile.php">Profile</a>
        <a href="logout.php">Logout</a>
    </div>
</header>
<div class="layout">
    <aside class="sidebar">
        <a href="dashboard.php" class="<?php echo $active_page === 'dashboard' ? 'active' : ''; ?>">1. 📊 Dashboard</a>
        <a href="campus_pulse.php" class="<?php echo $active_page === 'pulse' ? 'active' : ''; ?>">⚡ Campus Pulse</a>
        <a href="view_students.php" class="<?php echo $active_page === 'students' ? 'active' : ''; ?>">2. 👨‍🎓 Student Management</a>
        <a href="faculty.php" class="<?php echo $active_page === 'faculty' ? 'active' : ''; ?>">3. 👨‍🏫 Faculty Management</a>
        <a href="courses.php" class="<?php echo $active_page === 'courses' ? 'active' : ''; ?>">4. 📚 Course Management</a>
        <a href="departments.php" class="<?php echo $active_page === 'departments' ? 'active' : ''; ?>">5. 🏛️ Department Management</a>
        <a href="attendance.php" class="<?php echo $active_page === 'attendance' ? 'active' : ''; ?>">6. 📋 Attendance Management</a>
        <a href="timetable.php" class="<?php echo $active_page === 'timetable' ? 'active' : ''; ?>">7. 🗓️ Timetable Management</a>
        <a href="exams.php" class="<?php echo $active_page === 'exams' ? 'active' : ''; ?>">8. 📝 Examination Management</a>
        <a href="fees.php" class="<?php echo $active_page === 'fees' ? 'active' : ''; ?>">9. 💳 Fees Management</a>
        <a href="library.php" class="<?php echo $active_page === 'library' ? 'active' : ''; ?>">10. 📖 Library Management</a>
        <a href="notices.php" class="<?php echo $active_page === 'notices' ? 'active' : ''; ?>">11. 📢 Notices &amp; Announcements</a>
        <a href="reports.php" class="<?php echo $active_page === 'reports' ? 'active' : ''; ?>">12. 📈 Reports &amp; Analytics</a>
        <a href="profile.php" class="<?php echo $active_page === 'profile' ? 'active' : ''; ?>">13. ⚙️ Admin Profile</a>
        <a href="manage_users.php" class="<?php echo $active_page === 'users' ? 'active' : ''; ?>" style="color: #93c5fd; border-top: 1px dashed #334155; margin-top: 6px;">👥 Portal Users</a>
        <a href="student_dashboard.php" target="_blank" style="color: #6ee7b7;">👉 🎓 User Dashboard</a>
        <a href="logout.php">14. 🚪 Logout</a>
    </aside>
    <main class="main">
