<?php
session_start();
$wasAdmin = isset($_SESSION["admin"]) && ($_SESSION["user_role"] ?? "") !== "faculty";
session_unset();
session_destroy();
header("Location: " . ($wasAdmin ? "login.php?logged_out=1" : "student_login.php"));
exit;
?>
