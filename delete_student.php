<?php
session_start();
include "db.php";
if (!isset($_SESSION["admin"])) {
    header("Location: login.php?role=admin");
    exit;
}
$id = intval($_GET["id"] ?? 0);
if ($id > 0) {
    $stmt = $conn->prepare("DELETE FROM students WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();
}
header("Location: view_students.php?deleted=1");
exit;
?>
