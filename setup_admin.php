<?php
include "db.php";
$username = "admin";
$email = "admin@edumanage.local";
$fullName = "System Administrator";
$password = password_hash("admin123", PASSWORD_DEFAULT);

$check = $conn->prepare("SELECT id, email FROM admin WHERE username = ?");
$check->bind_param("s", $username);
$check->execute();
$existing = $check->get_result()->fetch_assoc();
$check->close();

if ($existing) {
    if (empty($existing["email"])) {
        $upd = $conn->prepare("UPDATE admin SET email = ?, full_name = ? WHERE id = ?");
        $upd->bind_param("ssi", $email, $fullName, $existing["id"]);
        $upd->execute();
        $upd->close();
    }
    echo "Admin already exists! Username: admin | Email: " . htmlspecialchars($existing["email"] ?: $email) . " | Default Password: admin123";
} else {
    $stmt = $conn->prepare("INSERT INTO admin (username, email, full_name, password) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("ssss", $username, $email, $fullName, $password);
    if ($stmt->execute()) {
        echo "Admin created successfully! Username: admin | Email: admin@edumanage.local | Password: admin123";
    } else {
        echo "Error creating admin account.";
    }
    $stmt->close();
}
$conn->close();
?>
