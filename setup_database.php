<?php
include "db.php";

echo "<!DOCTYPE html><html><head><title>Database Setup</title><link rel='stylesheet' href='style.css'></head><body style='padding:40px; font-family:Arial,sans-serif;'>";
echo "<div class='panel' style='max-width:600px; margin:0 auto;'>";
echo "<h2>🎓 Education Management System - Database Setup</h2>";

if ($conn && !$conn->connect_error) {
    include_once "init_db.php";
    echo "<p class='alert-success' style='margin-top:20px;'><strong>Success!</strong> All database tables and default sample records have been verified and initialized.</p>";
    echo "<div style='background:#f8fafc; padding:15px; border-radius:6px; margin:15px 0; font-size:13.5px;'>";
    echo "<p><strong>Default Admin Credentials:</strong></p>";
    echo "<p>Username: <code>admin</code></p>";
    echo "<p>Password: <code>admin123</code></p>";
    echo "</div>";
    echo "<a href='login.php' class='btn btn-success'>Proceed to Login &rarr;</a>";
} else {
    echo "<p class='alert-danger'>Database connection failed: " . htmlspecialchars($conn->connect_error) . "</p>";
    echo "<p>Please ensure MySQL is running in your XAMPP Control Panel.</p>";
}

echo "</div></body></html>";
?>