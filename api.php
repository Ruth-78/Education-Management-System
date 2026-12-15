<?php
session_start();
include "db.php";

header("Content-Type: application/json; charset=UTF-8");

$action = $_GET["action"] ?? "";

if ($action === "check_availability") {
    $type = $_GET["type"] ?? "";
    $value = trim($_GET["value"] ?? "");
    if ($value === "" || !in_array($type, ["username", "email"], true)) {
        echo json_encode(["available" => false, "valid" => false, "error" => "Invalid parameters"]);
        exit;
    }

    if ($type === "username") {
        if (!preg_match('/^[A-Za-z0-9_]{3,30}$/', $value) || !preg_match('/[A-Za-z]/', $value)) {
            echo json_encode(["available" => false, "valid" => false, "error" => "Username must be 3–30 chars (letters, numbers, _) and contain a letter."]);
            exit;
        }
        $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
    } else {
        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(["available" => false, "valid" => false, "error" => "Enter a valid email address."]);
            exit;
        }
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    }
    $stmt->bind_param("s", $value);
    $stmt->execute();
    $exists = $stmt->get_result()->num_rows > 0;
    $stmt->close();

    echo json_encode(["available" => !$exists, "valid" => true]);
    exit;
}

if ($action === "search_students") {
    if (!isset($_SESSION["admin"])) {
        http_response_code(403);
        echo json_encode(["success" => false, "error" => "Unauthorized"]);
        exit;
    }

    $q = trim($_GET["q"] ?? "");
    $course = trim($_GET["course"] ?? "");
    $sort = $_GET["sort"] ?? "newest";

    $orderBy = "id DESC";
    if ($sort === "oldest") {
        $orderBy = "id ASC";
    } elseif ($sort === "name_asc") {
        $orderBy = "name ASC";
    } elseif ($sort === "course") {
        $orderBy = "course ASC, name ASC";
    }

    $sql = "
        SELECT s.id, s.roll_no, s.name, s.email, s.course, s.phone,
               CASE WHEN sa.student_id IS NOT NULL THEN 1 ELSE 0 END AS portal_enabled
        FROM students s
        LEFT JOIN student_accounts sa ON sa.student_id = s.id
        WHERE 1=1
    ";
    $types = "";
    $params = [];

    if ($q !== "") {
        $sql .= " AND (s.name LIKE ? OR s.email LIKE ? OR s.phone LIKE ? OR s.course LIKE ? OR s.roll_no LIKE ?)";
        $like = "%{$q}%";
        $types .= "sssss";
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    if ($course !== "") {
        $sql .= " AND s.course = ?";
        $types .= "s";
        $params[] = $course;
    }

    $sql .= " ORDER BY s.{$orderBy}";

    $stmt = $conn->prepare($sql);
    if ($types !== "") {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    $students = [];
    while ($row = $res->fetch_assoc()) {
        $students[] = $row;
    }
    $stmt->close();

    echo json_encode(["success" => true, "students" => $students]);
    exit;
}

if ($action === "dashboard_stats") {
    if (!isset($_SESSION["admin"])) {
        http_response_code(403);
        echo json_encode(["success" => false, "error" => "Unauthorized"]);
        exit;
    }

    $counts = [];
    foreach (["students", "users", "courses", "notices"] as $tbl) {
        $r = $conn->query("SELECT COUNT(*) AS total FROM `{$tbl}`");
        $counts[$tbl] = $r ? (int)$r->fetch_assoc()["total"] : 0;
    }

    $byCourse = [];
    $res = $conn->query("SELECT course, COUNT(*) AS total FROM students GROUP BY course ORDER BY total DESC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $byCourse[] = $row;
        }
    }

    echo json_encode(["success" => true, "counts" => $counts, "by_course" => $byCourse]);
    exit;
}

if ($action === "teacher_notifications") {
    if (($_SESSION["user_role"] ?? "") !== "faculty" || empty($_SESSION["faculty_department"]) || isset($_SESSION["admin"])) {
        http_response_code(403);
        echo json_encode(["success" => false, "error" => "Teachers only"]);
        exit;
    }

    $dept = $_SESSION["faculty_department"];
    $notifications = [];
    $unreadCount = 0;

    $cStmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM leave_notifications WHERE department = ? AND is_read = 0");
    if ($cStmt) {
        $cStmt->bind_param("s", $dept);
        $cStmt->execute();
        $unreadCount = (int)($cStmt->get_result()->fetch_assoc()["cnt"] ?? 0);
        $cStmt->close();
    }

    $lStmt = $conn->prepare("SELECT id, leave_id, student_name, course, department, target_faculty, leave_type, subject_name, message, is_read, created_at FROM leave_notifications WHERE department = ? ORDER BY id DESC LIMIT 15");
    if ($lStmt) {
        $lStmt->bind_param("s", $dept);
        $lStmt->execute();
        $res = $lStmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $notifications[] = $row;
        }
        $lStmt->close();
    }

    echo json_encode([
        "success" => true,
        "department" => $dept,
        "unread_count" => $unreadCount,
        "notifications" => $notifications
    ]);
    exit;
}

if ($action === "mark_notifications_read") {
    if (($_SESSION["user_role"] ?? "") !== "faculty" || empty($_SESSION["faculty_department"]) || isset($_SESSION["admin"])) {
        http_response_code(403);
        echo json_encode(["success" => false, "error" => "Teachers only"]);
        exit;
    }

    $dept = $_SESSION["faculty_department"];
    $uStmt = $conn->prepare("UPDATE leave_notifications SET is_read = 1 WHERE department = ?");
    if ($uStmt) {
        $uStmt->bind_param("s", $dept);
        $uStmt->execute();
        $uStmt->close();
    }
    echo json_encode(["success" => true]);
    exit;
}

http_response_code(400);
echo json_encode(["success" => false, "error" => "Unknown action"]);
?>
