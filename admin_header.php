<?php
$currentPage = basename($_SERVER["PHP_SELF"]);
$adminDisplay = htmlspecialchars($_SESSION["admin_name"] ?? $_SESSION["admin"] ?? "Admin");
$navItems = [
    "dashboard.php"     => "📊 Dashboard",
    "view_students.php" => "🎓 Student Management",
    "courses.php"       => "📚 Course Management",
    "manage_users.php"  => "👥 User Accounts",
    "notices.php"       => "📢 Notices & Announcements",
    "profile.php"       => "⚙️ Admin Profile",
];
?>
<header class="navbar">
    <h2>🎓 EduManage Admin</h2>
    <nav>
        <span>Welcome, <strong><?php echo $adminDisplay; ?></strong></span>
        <a href="index.php">Public Home</a>
        <button type="button" id="themeToggle" class="theme-btn">🌙 Dark Mode</button>
        <a href="logout.php">Logout</a>
    </nav>
</header>
<div class="layout">
    <aside class="sidebar">
        <?php foreach ($navItems as $file => $label): ?>
            <a href="<?php echo $file; ?>" class="<?php echo $currentPage === $file ? "active" : ""; ?>"><?php echo $label; ?></a>
        <?php endforeach; ?>
        <a href="logout.php">🚪 Logout</a>
    </aside>
    <main class="main">
