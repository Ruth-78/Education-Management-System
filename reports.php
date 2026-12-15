<?php
include "db.php";

// 1. Student Enrollment by Course
$stu_course = $conn->query("
    SELECT course, COUNT(*) AS student_count 
    FROM students 
    GROUP BY course 
    ORDER BY student_count DESC
");
$total_students = $conn->query("SELECT COUNT(*) AS total FROM students")->fetch_assoc()["total"] ?? 0;

// 2. Faculty Distribution by Department
$fac_dept = $conn->query("
    SELECT department, COUNT(*) AS fac_count 
    FROM faculty 
    GROUP BY department 
    ORDER BY fac_count DESC
");
$total_faculty = $conn->query("SELECT COUNT(*) AS total FROM faculty")->fetch_assoc()["total"] ?? 0;

// 3. Financial Summary
$fin_summary = $conn->query("
    SELECT 
        SUM(total_amount) AS total_billed, 
        SUM(amount_paid) AS total_collected,
        COUNT(*) AS total_transactions
    FROM fees
")->fetch_assoc();

$total_billed = (float)($fin_summary["total_billed"] ?? 0);
$total_collected = (float)($fin_summary["total_collected"] ?? 0);
$total_due = max(0, $total_billed - $total_collected);
$collection_rate = $total_billed > 0 ? round(($total_collected / $total_billed) * 100, 1) : 0;

// Payment Modes Breakdown
$pay_modes = $conn->query("
    SELECT payment_method, COUNT(*) AS count, SUM(amount_paid) AS total 
    FROM fees 
    GROUP BY payment_method
");

// 4. Attendance Statistics
$att_stats = $conn->query("
    SELECT 
        COUNT(*) AS total,
        SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) AS present_count,
        SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) AS absent_count,
        SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) AS late_count
    FROM attendance
")->fetch_assoc();

$att_total = (int)($att_stats["total"] ?? 0);
$att_present = (int)($att_stats["present_count"] ?? 0);
$att_absent = (int)($att_stats["absent_count"] ?? 0);
$att_rate = $att_total > 0 ? round(($att_present / $att_total) * 100, 1) : 100;

// 5. Library Metrics
$lib_titles = $conn->query("SELECT COUNT(*) AS total FROM library_books")->fetch_assoc()["total"] ?? 0;
$lib_vols = $conn->query("SELECT SUM(total_copies) AS total FROM library_books")->fetch_assoc()["total"] ?? 0;
$lib_issued = $conn->query("SELECT COUNT(*) AS total FROM book_issues WHERE status = 'Issued'")->fetch_assoc()["total"] ?? 0;

require_once __DIR__ . "/admin_auth.php";

$page_title = "Reports & Analytics";
$active_page = "reports";
include "header.php";
?>

<div class="page-header">
    <div>
        <h1>Reports &amp; Institutional Analytics</h1>
        <p style="color:#64748b;">Comprehensive academic intelligence, enrollment trends, and financial reports.</p>
    </div>
    <div>
        <button type="button" onclick="window.print()" class="btn btn-secondary">🖨️ Print Full Report</button>
    </div>
</div>

<!-- Macro Executive Cards -->
<div class="dashboard-grid">
    <div class="dashboard-card">
        <h3>Total Student Body</h3>
        <h1><?php echo $total_students; ?></h1>
    </div>
    <div class="dashboard-card">
        <h3>Teaching Faculty</h3>
        <h1><?php echo $total_faculty; ?></h1>
    </div>
    <div class="dashboard-card success-card">
        <h3>Fee Collection Rate</h3>
        <h1><?php echo $collection_rate; ?>%</h1>
    </div>
    <div class="dashboard-card purple-card">
        <h3>Attendance Rate</h3>
        <h1><?php echo $att_rate; ?>%</h1>
    </div>
</div>

<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 24px; margin-bottom: 24px;">
    <!-- Student Enrollment by Course -->
    <div class="panel">
        <h3>👨‍🎓 Enrollment by Academic Course</h3>
        <p style="color:#64748b; font-size:13.5px; margin-bottom:15px;">Distribution of registered students across programs.</p>

        <?php if ($stu_course && $stu_course->num_rows > 0): ?>
            <?php while ($sc = $stu_course->fetch_assoc()): 
                $count = (int)$sc["student_count"];
                $pct = $total_students > 0 ? round(($count / $total_students) * 100, 1) : 0;
            ?>
                <div style="margin-bottom:14px;">
                    <div style="display:flex; justify-content:space-between; font-size:13.5px; margin-bottom:4px;">
                        <strong><?php echo htmlspecialchars($sc["course"]); ?></strong>
                        <span><?php echo $count; ?> students (<?php echo $pct; ?>%)</span>
                    </div>
                    <div style="background:#e2e8f0; height:8px; border-radius:4px; overflow:hidden;">
                        <div style="background:#1976d2; height:100%; width:<?php echo $pct; ?>%;"></div>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <p style="color:#64748b;">No enrollment data available.</p>
        <?php endif; ?>
    </div>

    <!-- Faculty Distribution by Department -->
    <div class="panel">
        <h3>👨‍🏫 Faculty Distribution by Department</h3>
        <p style="color:#64748b; font-size:13.5px; margin-bottom:15px;">Academic staff deployment across departments.</p>

        <?php if ($fac_dept && $fac_dept->num_rows > 0): ?>
            <?php while ($fd = $fac_dept->fetch_assoc()): 
                $count = (int)$fd["fac_count"];
                $pct = $total_faculty > 0 ? round(($count / $total_faculty) * 100, 1) : 0;
            ?>
                <div style="margin-bottom:14px;">
                    <div style="display:flex; justify-content:space-between; font-size:13.5px; margin-bottom:4px;">
                        <strong><?php echo htmlspecialchars($fd["department"]); ?></strong>
                        <span><?php echo $count; ?> faculty (<?php echo $pct; ?>%)</span>
                    </div>
                    <div style="background:#e2e8f0; height:8px; border-radius:4px; overflow:hidden;">
                        <div style="background:#10b981; height:100%; width:<?php echo $pct; ?>%;"></div>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <p style="color:#64748b;">No faculty data available.</p>
        <?php endif; ?>
    </div>
</div>

<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 24px;">
    <!-- Financial Revenue Breakdown -->
    <div class="panel">
        <h3>💳 Institutional Finance Overview</h3>
        <table style="margin-top:10px;">
            <tr>
                <td style="color:#64748b;">Total Tuition Billed:</td>
                <td><strong>₹<?php echo number_format($total_billed, 2); ?></strong></td>
            </tr>
            <tr>
                <td style="color:#15803d; font-weight:600;">Total Revenue Collected:</td>
                <td><strong style="color:#15803d;">₹<?php echo number_format($total_collected, 2); ?></strong></td>
            </tr>
            <tr>
                <td style="color:#b91c1c; font-weight:600;">Outstanding Student Dues:</td>
                <td><strong style="color:#b91c1c;">₹<?php echo number_format($total_due, 2); ?></strong></td>
            </tr>
        </table>

        <h4 style="font-size:14px; margin-top:18px; margin-bottom:8px; color:#0f172a;">Collections by Payment Mode</h4>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Mode</th>
                        <th>Transactions</th>
                        <th>Amount (₹)</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($pay_modes && $pay_modes->num_rows > 0): ?>
                    <?php while ($pm = $pay_modes->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($pm["payment_method"]); ?></td>
                            <td><?php echo (int)$pm["count"]; ?></td>
                            <td>₹<?php echo number_format($pm["total"], 2); ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Library & Resource Utilization -->
    <div class="panel">
        <h3>📖 Library &amp; Academic Resources</h3>
        <table style="margin-top:10px;">
            <tr>
                <td style="color:#64748b;">Unique Book Titles:</td>
                <td><strong><?php echo (int)$lib_titles; ?> titles</strong></td>
            </tr>
            <tr>
                <td style="color:#64748b;">Total Volume Copies:</td>
                <td><strong><?php echo (int)$lib_vols; ?> volumes</strong></td>
            </tr>
            <tr>
                <td style="color:#64748b;">Currently Borrowed:</td>
                <td><span class="badge badge-warning"><?php echo (int)$lib_issued; ?> books issued</span></td>
            </tr>
            <tr>
                <td style="color:#64748b;">Available in Stacks:</td>
                <td><span class="badge badge-success"><?php echo max(0, (int)$lib_vols - (int)$lib_issued); ?> available</span></td>
            </tr>
        </table>

        <h4 style="font-size:14px; margin-top:20px; margin-bottom:8px; color:#0f172a;">Attendance Distribution</h4>
        <div style="display:flex; gap:12px; flex-wrap:wrap;">
            <div style="background:#f0fdf4; padding:12px; border-radius:6px; flex:1; text-align:center;">
                <div style="color:#15803d; font-size:20px; font-weight:700;"><?php echo $att_present; ?></div>
                <div style="font-size:12px; color:#64748b;">Present</div>
            </div>
            <div style="background:#fef2f2; padding:12px; border-radius:6px; flex:1; text-align:center;">
                <div style="color:#b91c1c; font-size:20px; font-weight:700;"><?php echo $att_absent; ?></div>
                <div style="font-size:12px; color:#64748b;">Absent</div>
            </div>
            <div style="background:#fffbeb; padding:12px; border-radius:6px; flex:1; text-align:center;">
                <div style="color:#b45309; font-size:20px; font-weight:700;"><?php echo (int)($att_stats["late_count"] ?? 0); ?></div>
                <div style="font-size:12px; color:#64748b;">Late</div>
            </div>
        </div>
    </div>
</div>

<?php include "footer.php"; ?>
