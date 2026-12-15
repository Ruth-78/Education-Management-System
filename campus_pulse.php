<?php
include "db.php";
require_once __DIR__ . "/admin_auth.php";

$today = date("Y-m-d");
$overdueFees = 0;
$overdueBooks = 0;
$pendingLeaves = 0;
$unreadNotifications = 0;
$upcomingExams = [];
$overdueIssueList = [];
$riskStudents = [];

if ($conn instanceof mysqli && !$conn->connect_error) {
    $feeRes = @$conn->query("SELECT COUNT(*) AS total FROM fees WHERE status != 'Paid' AND due_date IS NOT NULL AND due_date < '{$today}'");
    if ($feeRes) $overdueFees = (int)($feeRes->fetch_assoc()["total"] ?? 0);

    $bookRes = @$conn->query("SELECT COUNT(*) AS total FROM book_issues WHERE status = 'Issued' AND due_date < '{$today}'");
    if ($bookRes) $overdueBooks = (int)($bookRes->fetch_assoc()["total"] ?? 0);

    $leaveRes = @$conn->query("SELECT COUNT(*) AS total FROM student_leaves WHERE status = 'Pending'");
    if ($leaveRes) $pendingLeaves = (int)($leaveRes->fetch_assoc()["total"] ?? 0);

    $notifyRes = @$conn->query("SELECT COUNT(*) AS total FROM leave_notifications WHERE is_read = 0");
    if ($notifyRes) $unreadNotifications = (int)($notifyRes->fetch_assoc()["total"] ?? 0);

    $examRes = @$conn->query("SELECT id, exam_name, course, subject, exam_date, start_time, room_no FROM exams WHERE exam_date >= '{$today}' ORDER BY exam_date ASC, id ASC LIMIT 8");
    if ($examRes) {
        while ($row = $examRes->fetch_assoc()) $upcomingExams[] = $row;
    }

    $issueRes = @$conn->query(
        "SELECT bi.id, bi.due_date, b.book_title, s.name AS student_name
         FROM book_issues bi
         JOIN library_books b ON b.id = bi.book_id
         JOIN students s ON s.id = bi.student_id
         WHERE bi.status = 'Issued' AND bi.due_date < '{$today}'
         ORDER BY bi.due_date ASC LIMIT 6"
    );
    if ($issueRes) {
        while ($row = $issueRes->fetch_assoc()) $overdueIssueList[] = $row;
    }

    $riskRes = @$conn->query(
        "SELECT s.id, s.roll_no, s.name, s.course,
                ROUND(SUM(sa.classes_attended + COALESCE(sa.classes_od, 0)) / NULLIF(SUM(sa.classes_conducted), 0) * 100, 1) AS attendance_pct
         FROM students s
         JOIN subject_attendance sa ON sa.student_id = s.id
         GROUP BY s.id, s.roll_no, s.name, s.course
         HAVING SUM(sa.classes_conducted) > 0
            AND (SUM(sa.classes_attended + COALESCE(sa.classes_od, 0)) / SUM(sa.classes_conducted) * 100) < 75
         ORDER BY attendance_pct ASC LIMIT 6"
    );
    if ($riskRes) {
        while ($row = $riskRes->fetch_assoc()) $riskStudents[] = $row;
    }
}

$pulseScore = 100;
$pulseScore -= min(25, $overdueFees * 2);
$pulseScore -= min(20, $overdueBooks * 2);
$pulseScore -= min(20, $pendingLeaves * 2);
$pulseScore -= min(20, count($riskStudents) * 3);
$pulseScore = max(0, $pulseScore);

$page_title = "Campus Pulse";
$active_page = "pulse";
include "header.php";
?>

<div class="page-header">
    <div>
        <p class="eyebrow" style="color:#2563eb;">SMART OPERATIONS CENTER</p>
        <h1>Campus Pulse</h1>
        <p style="color:#64748b;">A live daily control room for attendance risk, finance, leave requests, library returns, and examinations.</p>
    </div>
    <div>
        <button type="button" class="btn btn-secondary" onclick="exportCampusPulseCSV()">&#11015; Export Campus Report</button>
        <a href="dashboard.php" class="btn btn-secondary">Back to Dashboard</a>
    </div>
</div>

<div class="dashboard-grid" style="grid-template-columns:repeat(auto-fit,minmax(180px,1fr));">
    <div class="dashboard-card warning-card">
        <h3>Pending Student Leaves</h3>
        <h1><?php echo $pendingLeaves; ?></h1>
    </div>
    <div class="dashboard-card danger-card">
        <h3>Overdue Fee Records</h3>
        <h1><?php echo $overdueFees; ?></h1>
    </div>
    <div class="dashboard-card warning-card">
        <h3>Overdue Library Books</h3>
        <h1><?php echo $overdueBooks; ?></h1>
    </div>
    <div class="dashboard-card purple-card">
        <h3>Unread Leave Alerts</h3>
        <h1><?php echo $unreadNotifications; ?></h1>
    </div>
    <div class="dashboard-card success-card">
        <h3>Campus Health Score</h3>
        <h1><?php echo $pulseScore; ?>%</h1>
    </div>
</div>

<div class="dashboard-content-grid">
    <div class="panel">
        <div class="section-heading">
            <div>
                <p class="eyebrow" style="color:#2563eb;">NEXT 7–14 DAYS</p>
                <h3 style="margin:0;">Upcoming Examinations</h3>
            </div>
            <a href="exams.php" style="font-size:13px;font-weight:600;text-decoration:none;">Manage Exams &rarr;</a>
        </div>
        <?php if (empty($upcomingExams)): ?>
            <p style="color:#64748b;">No upcoming examinations are scheduled.</p>
        <?php else: ?>
            <div style="display:grid;gap:8px;">
                <?php foreach ($upcomingExams as $exam): ?>
                    <div style="display:flex;justify-content:space-between;gap:12px;align-items:center;padding:10px 12px;border:1px solid var(--border);border-radius:8px;background:var(--surface-alt);">
                        <div>
                            <strong><?php echo htmlspecialchars($exam["exam_name"]); ?></strong>
                            <p style="font-size:12.5px;color:#64748b;margin-top:2px;"><?php echo htmlspecialchars($exam["course"]); ?> &bull; <?php echo htmlspecialchars($exam["subject"]); ?></p>
                        </div>
                        <div style="text-align:right;">
                            <span class="badge badge-info"><?php echo htmlspecialchars(date("M d", strtotime($exam["exam_date"]))); ?></span>
                            <small style="display:block;color:#64748b;margin-top:3px;"><?php echo htmlspecialchars($exam["start_time"]); ?> &bull; <?php echo htmlspecialchars($exam["room_no"]); ?></small>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="panel">
        <div class="section-heading">
            <div>
                <p class="eyebrow" style="color:#ef4444;">ATTENDANCE WATCH</p>
                <h3 style="margin:0;">Students Below 75%</h3>
            </div>
            <a href="attendance.php" style="font-size:13px;font-weight:600;text-decoration:none;">Open Attendance &rarr;</a>
        </div>
        <?php if (empty($riskStudents)): ?>
            <p style="color:#64748b;">No students are currently below the 75% attendance threshold.</p>
        <?php else: ?>
            <table>
                <thead><tr><th>Student</th><th>Course</th><th>Attendance</th></tr></thead>
                <tbody>
                <?php foreach ($riskStudents as $student): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($student["name"]); ?></strong><br><small><?php echo htmlspecialchars($student["roll_no"]); ?></small></td>
                        <td><?php echo htmlspecialchars($student["course"]); ?></td>
                        <td><span class="badge badge-danger"><?php echo number_format((float)$student["attendance_pct"], 1); ?>%</span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<div class="dashboard-content-grid">
    <div class="panel">
        <p class="eyebrow" style="color:#d97706;">LIBRARY FOLLOW-UP</p>
        <h3>Overdue Book Returns</h3>
        <?php if (empty($overdueIssueList)): ?>
            <p style="color:#64748b;">No overdue book issues found.</p>
        <?php else: ?>
            <?php foreach ($overdueIssueList as $issue): ?>
                <div class="dashboard-notice">
                    <strong><?php echo htmlspecialchars($issue["book_title"]); ?></strong>
                    <p style="font-size:13px;color:#64748b;margin-top:3px;"><?php echo htmlspecialchars($issue["student_name"]); ?> &bull; Due <?php echo htmlspecialchars(date("M d, Y", strtotime($issue["due_date"]))); ?></p>
                </div>
            <?php endforeach; ?>
            <a href="library.php" class="btn btn-sm" style="margin-top:10px;">Open Library</a>
        <?php endif; ?>
    </div>

    <div class="panel">
        <p class="eyebrow" style="color:#2563eb;">QUICK RESPONSE</p>
        <h3>Recommended Next Actions</h3>
        <div class="dashboard-action-list">
            <?php if ($pendingLeaves > 0): ?><a href="faculty.php" class="btn btn-sm btn-secondary">Review Faculty Leave Alerts (<?php echo $pendingLeaves; ?>)</a><?php endif; ?>
            <?php if ($overdueFees > 0): ?><a href="fees.php" class="btn btn-sm btn-secondary">Follow Up Fee Dues (<?php echo $overdueFees; ?>)</a><?php endif; ?>
            <?php if ($overdueBooks > 0): ?><a href="library.php" class="btn btn-sm btn-secondary">Collect Overdue Books (<?php echo $overdueBooks; ?>)</a><?php endif; ?>
            <?php if (!empty($upcomingExams)): ?><a href="exams.php" class="btn btn-sm btn-secondary">Verify Exam Hall Plan</a><?php endif; ?>
            <a href="reports.php" class="btn btn-sm">Open Full Analytics</a>
        </div>
    </div>
</div>

<?php include "footer.php"; ?>

<script>
function exportCampusPulseCSV() {
    const rows = [["Campus Metric", "Value"]];
    document.querySelectorAll(".dashboard-grid .dashboard-card").forEach((card) => {
        const label = card.querySelector("h3")?.textContent.trim();
        const value = card.querySelector("h1")?.textContent.trim();
        if (label && value) rows.push([label, value]);
    });
    const riskTable = document.querySelector(".panel table");
    if (riskTable) {
        rows.push(["", ""], ["Students Below 75% Attendance", ""]);
        riskTable.querySelectorAll("tbody tr").forEach((tr) => {
            const cells = Array.from(tr.querySelectorAll("td")).map((td) => td.innerText.trim().replace(/\s+/g, " "));
            if (cells.length) rows.push(cells);
        });
    }
    const csv = rows.map((row) => row.map((cell) => '"' + String(cell).replace(/"/g, '""') + '"').join(",")).join("\n");
    const blob = new Blob([csv], { type: "text/csv;charset=utf-8;" });
    const link = document.createElement("a");
    link.href = URL.createObjectURL(blob);
    link.download = "campus_pulse_report.csv";
    link.click();
    URL.revokeObjectURL(link.href);
}
</script>
