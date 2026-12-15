<?php
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
include_once "db.php";

if (isset($_GET["student_id"])) {
    $reqId = (int)$_GET["student_id"];
    if ($reqId > 0) {
        $_SESSION["student_id"] = $reqId;
    }
}
if (!isset($_SESSION["student_id"])) {
    $_SESSION["student_id"] = 1;
}
$student_id = (int)$_SESSION["student_id"];

$section = ($_REQUEST["section"] ?? "techfest") === "placements" ? "placements" : "techfest";
$msg = "";
$err = "";

// Fetch Student Profile & Academic Eligibility Stats first (so POST handlers can enforce real criteria)
$student = ["id" => $student_id, "roll_no" => "2024MCA01", "name" => "Student", "course" => "MCA", "email" => "", "phone" => ""];
$available_students = [];
$att_pct = 90.0;
$cgpa = 8.8;
$backlogs = 0;

if ($conn instanceof mysqli && !$conn->connect_error) {
    $sStmt = $conn->prepare("SELECT id, roll_no, name, email, phone, course FROM students WHERE id = ? LIMIT 1");
    if ($sStmt) {
        $sStmt->bind_param("i", $student_id);
        $sStmt->execute();
        $row = $sStmt->get_result()->fetch_assoc();
        $sStmt->close();
        if ($row) $student = $row;
    }

    $allRes = $conn->query("SELECT id, roll_no, name, course FROM students ORDER BY id ASC");
    if ($allRes) {
        while ($sr = $allRes->fetch_assoc()) {
            $available_students[] = $sr;
        }
    }

    // Live attendance %
    $aStmt = $conn->prepare("SELECT SUM(classes_conducted) AS cond, SUM(classes_attended + COALESCE(classes_od, 0)) AS attd FROM subject_attendance WHERE student_id = ?");
    if ($aStmt) {
        $aStmt->bind_param("i", $student_id);
        $aStmt->execute();
        $aRow = $aStmt->get_result()->fetch_assoc();
        $aStmt->close();
        if ($aRow && (int)$aRow["cond"] > 0) {
            $att_pct = round(((int)$aRow["attd"] / (int)$aRow["cond"]) * 100, 1);
        }
    }

    // Live CGPA & Backlogs
    $mStmt = $conn->prepare("SELECT credits, grade_point, result FROM subject_marks WHERE student_id = ?");
    if ($mStmt) {
        $mStmt->bind_param("i", $student_id);
        $mStmt->execute();
        $mRes = $mStmt->get_result();
        $totCred = 0;
        $totPts = 0;
        while ($mr = $mRes->fetch_assoc()) {
            $c = (int)$mr["credits"];
            $totCred += $c;
            $totPts += $c * (int)$mr["grade_point"];
            if (strcasecmp((string)$mr["result"], "Pass") !== 0) {
                $backlogs++;
            }
        }
        $mStmt->close();
        if ($totCred > 0) {
            $cgpa = round(($totPts / $totCred) * 0.99, 2);
        }
    }
}

$placement_drives = [
    ["company" => "TCS Digital", "role" => "Software Engineer (Full-Stack)", "package" => "7.5 LPA", "min_cgpa" => 7.0, "drive_date" => "Dec 08, 2026", "location" => "Chennai / Bengaluru"],
    ["company" => "Zoho Corporation", "role" => "Member Technical Staff", "package" => "8.4 LPA", "min_cgpa" => 6.5, "drive_date" => "Dec 12, 2026", "location" => "Chennai"],
    ["company" => "Freshworks", "role" => "Cloud & Backend Associate", "package" => "9.0 LPA", "min_cgpa" => 7.5, "drive_date" => "Dec 16, 2026", "location" => "Chennai"],
    ["company" => "Cognizant GenC Next", "role" => "AI / ML Data Analyst", "package" => "6.75 LPA", "min_cgpa" => 6.0, "drive_date" => "Dec 20, 2026", "location" => "Hyderabad / Pune"],
];

$drive_map = [];
foreach ($placement_drives as $pd) {
    $drive_map[$pd["company"]] = $pd;
}

// Handle Hackathon Registration, Placement Application Submit/Update & Withdrawal
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    if (isset($_POST["register_hackathon"])) {
        $section = "techfest";
        $track = trim($_POST["track_name"] ?? "");
        $teamName = trim($_POST["team_name"] ?? "");
        $projectLink = trim($_POST["project_link"] ?? "");
        $notes = trim($_POST["team_members"] ?? "");

        if ($track === "" || $teamName === "") {
            $err = "Please choose a Hackathon Track and enter your Team Name.";
        } elseif ($projectLink !== "" && !filter_var($projectLink, FILTER_VALIDATE_URL)) {
            $err = "GitHub / Idea Pitch URL must start with http:// or https://.";
        } elseif ($conn instanceof mysqli && !$conn->connect_error) {
            $stmt = $conn->prepare("INSERT INTO campus_opportunity_registrations (student_id, opportunity_type, opportunity_name, team_or_role, portfolio_or_resume, notes, status) VALUES (?, 'techfest', ?, ?, ?, ?, 'Registered') ON DUPLICATE KEY UPDATE team_or_role = VALUES(team_or_role), portfolio_or_resume = VALUES(portfolio_or_resume), notes = VALUES(notes), status = 'Registered'");
            if ($stmt) {
                $stmt->bind_param("issss", $student_id, $track, $teamName, $projectLink, $notes);
                if ($stmt->execute()) {
                    $msg = "Team '{$teamName}' registered for {$track}!";
                } else {
                    $err = "Could not complete registration: " . $stmt->error;
                }
                $stmt->close();
            }
        }
    } elseif (isset($_POST["apply_placement"])) {
        $section = "placements";
        $company = trim($_POST["company_name"] ?? "");
        $role = trim($_POST["job_role"] ?? "");
        $contactPhone = trim($_POST["contact_phone"] ?? "");
        $skills = trim($_POST["skills"] ?? "");
        $preferredLocation = trim($_POST["preferred_location"] ?? "");
        $resumeUrl = trim($_POST["resume_url"] ?? "");
        $notes = trim($_POST["cover_note"] ?? "");
        $agreed = !empty($_POST["agree_terms"]);

        $selectedDrive = $drive_map[$company] ?? null;
        $phoneDigits = preg_replace('/\D+/', '', $contactPhone);
        $urlScheme = strtolower((string)parse_url($resumeUrl, PHP_URL_SCHEME));

        if (!$selectedDrive) {
            $err = "Please select a valid Campus Recruitment Drive from the Placement Application Form.";
        } elseif (!($cgpa >= $selectedDrive["min_cgpa"] && $att_pct >= 75 && $backlogs === 0)) {
            $err = "You do not currently meet the eligibility criteria for {$company} (requires {$selectedDrive['min_cgpa']}+ CGPA, 75%+ attendance, and 0 backlogs).";
        } elseif ($role === "") {
            $err = "Job Role is required.";
        } elseif (strlen($phoneDigits) < 10 || strlen($phoneDigits) > 15) {
            $err = "Please enter a valid 10-to-15 digit Contact Phone number.";
        } elseif (strlen($skills) < 3) {
            $err = "Please list your Technical Skills (e.g., Java, PHP, MySQL, React).";
        } elseif ($resumeUrl === "" || !filter_var($resumeUrl, FILTER_VALIDATE_URL) || !in_array($urlScheme, ["http", "https"], true)) {
            $err = "Please provide a valid Resume / LinkedIn / Portfolio URL starting with http:// or https://.";
        } elseif (!$agreed) {
            $err = "Please tick the declaration checkbox confirming your academic details and resume link before submitting.";
        } elseif ($conn instanceof mysqli && !$conn->connect_error) {
            $isUpdate = false;
            $chkStmt = $conn->prepare("SELECT id FROM campus_opportunity_registrations WHERE student_id = ? AND opportunity_type = 'placements' AND opportunity_name = ? LIMIT 1");
            if ($chkStmt) {
                $chkStmt->bind_param("is", $student_id, $company);
                $chkStmt->execute();
                $isUpdate = $chkStmt->get_result()->num_rows > 0;
                $chkStmt->close();
            }

            $stmt = $conn->prepare("INSERT INTO campus_opportunity_registrations (student_id, opportunity_type, opportunity_name, team_or_role, contact_phone, skills, preferred_location, portfolio_or_resume, notes, status) VALUES (?, 'placements', ?, ?, ?, ?, ?, ?, ?, 'Applied') ON DUPLICATE KEY UPDATE team_or_role = VALUES(team_or_role), contact_phone = VALUES(contact_phone), skills = VALUES(skills), preferred_location = VALUES(preferred_location), portfolio_or_resume = VALUES(portfolio_or_resume), notes = VALUES(notes), status = 'Applied'");
            if ($stmt) {
                $stmt->bind_param("isssssss", $student_id, $company, $role, $contactPhone, $skills, $preferredLocation, $resumeUrl, $notes);
                if ($stmt->execute()) {
                    $msg = $isUpdate
                        ? "Placement application updated for {$company} ({$role})!"
                        : "Placement application submitted for {$company} ({$role})!";
                } else {
                    $err = "Could not save placement application: " . $stmt->error;
                }
                $stmt->close();
            }
        }
    } elseif (isset($_POST["withdraw_registration"])) {
        $regId = intval($_POST["withdraw_registration"]);
        if ($regId > 0 && $conn instanceof mysqli && !$conn->connect_error) {
            $dStmt = $conn->prepare("DELETE FROM campus_opportunity_registrations WHERE id = ? AND student_id = ?");
            if ($dStmt) {
                $dStmt->bind_param("ii", $regId, $student_id);
                $dStmt->execute();
                $dStmt->close();
                $msg = "Registration #{$regId} withdrawn.";
            }
        }
    }
}

$my_registrations = ["techfest" => [], "placements" => []];
if ($conn instanceof mysqli && !$conn->connect_error) {
    $rStmt = $conn->prepare("SELECT * FROM campus_opportunity_registrations WHERE student_id = ? ORDER BY id DESC");
    if ($rStmt) {
        $rStmt->bind_param("i", $student_id);
        $rStmt->execute();
        $rRes = $rStmt->get_result();
        while ($rr = $rRes->fetch_assoc()) {
            $my_registrations[$rr["opportunity_type"]][] = $rr;
        }
        $rStmt->close();
    }
}

$applied_companies = [];
foreach ($my_registrations["placements"] as $pr) {
    $applied_companies[$pr["opportunity_name"]] = $pr;
}

$editCompany = trim($_GET["edit_company"] ?? "");
$formState = [
    "company_name" => "",
    "job_role" => "",
    "contact_phone" => $student["phone"] ?? "",
    "skills" => "",
    "preferred_location" => "",
    "resume_url" => "",
    "cover_note" => "",
    "agree_terms" => false,
    "is_editing" => false,
];
if ($err !== "" && isset($_POST["apply_placement"])) {
    $formState["company_name"] = trim($_POST["company_name"] ?? "");
    $formState["job_role"] = trim($_POST["job_role"] ?? "");
    $formState["contact_phone"] = trim($_POST["contact_phone"] ?? "");
    $formState["skills"] = trim($_POST["skills"] ?? "");
    $formState["preferred_location"] = trim($_POST["preferred_location"] ?? "");
    $formState["resume_url"] = trim($_POST["resume_url"] ?? "");
    $formState["cover_note"] = trim($_POST["cover_note"] ?? "");
    $formState["agree_terms"] = !empty($_POST["agree_terms"]);
    $formState["is_editing"] = ($formState["company_name"] !== "" && isset($applied_companies[$formState["company_name"]]));
} elseif ($editCompany !== "" && isset($applied_companies[$editCompany])) {
    $existingApp = $applied_companies[$editCompany];
    $formState["company_name"] = $existingApp["opportunity_name"];
    $formState["job_role"] = $existingApp["team_or_role"] ?? "";
    $formState["contact_phone"] = $existingApp["contact_phone"] ?: ($student["phone"] ?? "");
    $formState["skills"] = $existingApp["skills"] ?? "";
    $formState["preferred_location"] = $existingApp["preferred_location"] ?? ($drive_map[$editCompany]["location"] ?? "");
    $formState["resume_url"] = $existingApp["portfolio_or_resume"] ?? "";
    $formState["cover_note"] = $existingApp["notes"] ?? "";
    $formState["agree_terms"] = true;
    $formState["is_editing"] = true;
}

$hackathon_tracks = [
    ["name" => "Track 1: AI & Smart Campus Automation", "prize" => "₹20,000 + Internship", "desc" => "Build AI-powered attendance analytics, smart timetable assistants, or predictive academic risk alerts."],
    ["name" => "Track 2: Full-Stack Web & EdTech Solutions", "prize" => "₹18,000 + Mentorship", "desc" => "Design modern student learning portals, absent-day catch-up systems, or peer collaboration tools."],
    ["name" => "Track 3: Cloud Security & FinTech Apps", "prize" => "₹12,000 + Cloud Credits", "desc" => "Create secure fee ledgers, digital hall-ticket verification, or scalable cloud microservices."],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $section === "techfest" ? "National AI & Full-Stack Hackathon" : "Annual Campus Placement Drive 2026"; ?> - EduManage</title>
    <link rel="stylesheet" href="style.css?v=20261213">
    <script src="script.js?v=20261127" defer></script>
</head>
<body class="student-portal">
    <header class="portal-topbar">
        <div class="portal-brand-area">
            <a class="auth-brand" href="index.php" style="margin-bottom:0;"><span class="auth-brand-mark">E</span> EduManage</a>
            <span class="portal-badge">CAMPUS OPPORTUNITIES</span>
        </div>
        <div class="portal-controls">
            <?php if (!empty($available_students)): ?>
                <div class="student-switcher">
                    <select onchange="location.href='campus_opportunities.php?section=<?php echo urlencode($section); ?>&student_id='+this.value">
                        <?php foreach ($available_students as $as): ?>
                            <option value="<?php echo (int)$as["id"]; ?>" <?php echo $student_id === (int)$as["id"] ? "selected" : ""; ?>>
                                <?php echo htmlspecialchars($as["name"] . " (" . $as["course"] . " - " . ($as["roll_no"] ?: "ID " . $as["id"]) . ")"); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <button type="button" id="themeToggle" class="theme-btn">🌙 Dark Mode</button>
            <a href="student_dashboard.php" class="btn btn-sm">Student Dashboard</a>
            <a href="index.php" class="btn btn-sm btn-secondary">Home</a>
        </div>
    </header>

    <main class="portal-main">
        <?php if ($msg): ?><div class="alert-success"><?php echo htmlspecialchars($msg); ?></div><?php endif; ?>
        <?php if ($err): ?><div class="alert-danger"><?php echo htmlspecialchars($err); ?></div><?php endif; ?>

        <nav class="portal-tabs-nav">
            <a href="campus_opportunities.php?section=techfest&student_id=<?php echo $student_id; ?>" class="tab-trigger <?php echo $section === 'techfest' ? 'active' : ''; ?>" style="text-decoration:none;">
                🚀 National AI &amp; Full-Stack Hackathon (Tech Fest)
                <span class="tab-badge"><?php echo count($my_registrations["techfest"]); ?></span>
            </a>
            <a href="campus_opportunities.php?section=placements&student_id=<?php echo $student_id; ?>" class="tab-trigger <?php echo $section === 'placements' ? 'active' : ''; ?>" style="text-decoration:none;">
                💼 Annual Campus Placement Drive 2026
                <span class="tab-badge"><?php echo count($my_registrations["placements"]); ?></span>
            </a>
        </nav>

        <?php if ($section === "techfest"): ?>
            <!-- TECH FEST / HACKATHON SECTION -->
            <section class="catchup-streak-banner" style="background: linear-gradient(120deg, #312e81 0%, #6d28d9 55%, #2563eb 100%);">
                <div>
                    <p class="eyebrow" style="color:#ddd6fe;margin-bottom:4px;">TECH FEST &bull; PRIZES WORTH &#8377;50,000</p>
                    <h1 style="margin:0 0 6px 0;font-size:28px;">🚀 National AI &amp; Full-Stack Hackathon</h1>
                    <p style="margin:0;color:#ede9fe;font-size:14px;max-width:650px;">
                        48-hour coding sprint hosted by the Department of Computer Applications. Form a team of 1–4 members, pick a problem track, and demo your prototype before industry judges.
                    </p>
                </div>
                <div class="streak-metrics">
                    <div class="streak-pill"><span>Student</span><strong><?php echo htmlspecialchars($student["name"]); ?></strong></div>
                    <div class="streak-pill"><span>Your Teams</span><strong><?php echo count($my_registrations["techfest"]); ?></strong></div>
                </div>
            </section>

            <div class="campus-ads-grid" style="margin-bottom:22px;">
                <?php foreach ($hackathon_tracks as $ht): ?>
                    <article class="campus-ad-card ad-purple">
                        <div>
                            <span class="ad-highlight-pill"><?php echo htmlspecialchars($ht["prize"]); ?></span>
                            <h3 style="margin:10px 0 6px;font-size:16px;"><?php echo htmlspecialchars($ht["name"]); ?></h3>
                            <p style="font-size:13px;color:var(--muted);margin:0;"><?php echo htmlspecialchars($ht["desc"]); ?></p>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <div class="dashboard-content-grid">
                <div class="panel">
                    <h3>📝 Register Your Hackathon Team</h3>
                    <form method="POST">
                        <input type="hidden" name="register_hackathon" value="1">
                        <input type="hidden" name="section" value="techfest">
                        <div class="form-group">
                            <label>Select Problem Track *</label>
                            <select name="track_name" required>
                                <?php foreach ($hackathon_tracks as $ht): ?>
                                    <option value="<?php echo htmlspecialchars($ht["name"]); ?>"><?php echo htmlspecialchars($ht["name"]); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Team Name *</label>
                            <input type="text" name="team_name" placeholder="e.g. ByteBuilders MCA" required>
                        </div>
                        <div class="form-group">
                            <label>Team Members &amp; Idea Summary</label>
                            <textarea name="team_members" rows="3" placeholder="List teammate names/roll numbers and a brief project idea..."></textarea>
                        </div>
                        <div class="form-group">
                            <label>GitHub Repo / Pitch Deck Link (Optional)</label>
                            <input type="url" name="project_link" placeholder="https://github.com/...">
                        </div>
                        <button type="submit" class="btn">Confirm Hackathon Registration</button>
                    </form>
                </div>

                <div class="panel">
                    <h3>🎫 Your Hackathon Registrations</h3>
                    <?php if (empty($my_registrations["techfest"])): ?>
                        <div class="info-box">No hackathon team registered yet for <strong><?php echo htmlspecialchars($student["name"]); ?></strong>. Submit the form on the left to register!</div>
                    <?php else: ?>
                        <?php foreach ($my_registrations["techfest"] as $tr): ?>
                            <div class="absent-note-card caught-up">
                                <div class="note-meta-bar">
                                    <strong><?php echo htmlspecialchars($tr["team_or_role"]); ?></strong>
                                    <span class="badge badge-success"><?php echo htmlspecialchars($tr["status"]); ?></span>
                                </div>
                                <div style="font-size:13px;font-weight:700;margin-bottom:4px;"><?php echo htmlspecialchars($tr["opportunity_name"]); ?></div>
                                <?php if (!empty($tr["notes"])): ?>
                                    <div class="note-coverage-box"><?php echo nl2br(htmlspecialchars($tr["notes"])); ?></div>
                                <?php endif; ?>
                                <div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px;">
                                    <?php if (!empty($tr["portfolio_or_resume"])): ?>
                                        <a href="<?php echo htmlspecialchars($tr["portfolio_or_resume"]); ?>" target="_blank" rel="noopener noreferrer">🔗 View Repo / Pitch</a>
                                    <?php else: ?>
                                        <span></span>
                                    <?php endif; ?>
                                    <form method="POST" style="margin:0;">
                                        <input type="hidden" name="section" value="techfest">
                                        <input type="hidden" name="withdraw_registration" value="<?php echo (int)$tr["id"]; ?>">
                                        <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Withdraw this team registration?')">Withdraw</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <!-- PLACEMENT DRIVE SECTION -->
            <section class="catchup-streak-banner" style="background: linear-gradient(120deg, #064e3b 0%, #059669 55%, #0284c7 100%);">
                <div>
                    <p class="eyebrow" style="color:#a7f3d0;margin-bottom:4px;">CAREER &amp; PLACEMENTS CELL &bull; 95% PLACED</p>
                    <h1 style="margin:0 0 6px 0;font-size:28px;">💼 Annual Campus Placement Drive 2026</h1>
                    <p style="margin:0;color:#ecfdf5;font-size:14px;max-width:650px;">
                        Check your live academic eligibility (CGPA, Attendance, Backlogs) and apply directly to visiting software, cloud, and AI recruiters.
                    </p>
                </div>
                <div class="streak-metrics">
                    <div class="streak-pill"><span>CGPA</span><strong><?php echo number_format($cgpa, 2); ?></strong></div>
                    <div class="streak-pill"><span>Attendance</span><strong><?php echo $att_pct; ?>%</strong></div>
                    <div class="streak-pill"><span>Backlogs</span><strong><?php echo $backlogs; ?></strong></div>
                </div>
            </section>

            <div class="panel">
                <div class="section-heading">
                    <div>
                        <p class="eyebrow" style="color:#059669;">VISITING RECRUITERS</p>
                        <h2 style="margin:0;">Open Campus Recruitment Drives for <?php echo htmlspecialchars($student["course"]); ?></h2>
                    </div>
                    <span class="badge <?php echo ($att_pct >= 75 && $backlogs === 0) ? 'badge-success' : 'badge-warning'; ?>">
                        <?php echo ($att_pct >= 75 && $backlogs === 0) ? "✅ Eligible for Campus Placements" : "⚠️ Check Attendance / Backlog Criteria"; ?>
                    </span>
                </div>

                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Company &amp; Location</th>
                                <th>Role</th>
                                <th>CTC Package</th>
                                <th>Eligibility (Min CGPA)</th>
                                <th>Drive Date</th>
                                <th>Apply</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($placement_drives as $pd):
                                $isEligible = ($cgpa >= $pd["min_cgpa"] && $att_pct >= 75 && $backlogs === 0);
                                $alreadyApplied = $applied_companies[$pd["company"]] ?? null;
                            ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($pd["company"]); ?></strong><br>
                                        <small style="color:var(--muted);"><?php echo htmlspecialchars($pd["location"]); ?></small>
                                    </td>
                                    <td><?php echo htmlspecialchars($pd["role"]); ?></td>
                                    <td><span class="badge badge-success"><?php echo htmlspecialchars($pd["package"]); ?></span></td>
                                    <td>
                                        <span class="badge <?php echo $isEligible ? 'badge-info' : 'badge-danger'; ?>">
                                            <?php echo $pd["min_cgpa"]; ?>+ CGPA (<?php echo $isEligible ? "Eligible" : "Not Eligible"; ?>)
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($pd["drive_date"]); ?></td>
                                    <td>
                                        <?php
                                            $existingPhone = $alreadyApplied["contact_phone"] ?? ($student["phone"] ?? "");
                                            $existingSkills = $alreadyApplied["skills"] ?? "";
                                            $existingPrefLoc = $alreadyApplied["preferred_location"] ?? $pd["location"];
                                            $existingResume = $alreadyApplied["portfolio_or_resume"] ?? "";
                                            $existingNotes = $alreadyApplied["notes"] ?? "";
                                        ?>
                                        <?php if ($alreadyApplied): ?>
                                            <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                                                <span class="badge badge-success">✓ Applied</span>
                                                <button type="button" class="btn btn-sm btn-secondary"
                                                    onclick='fillPlacementForm(<?php echo json_encode([
                                                        "company" => $pd["company"],
                                                        "role" => $alreadyApplied["team_or_role"] ?: $pd["role"],
                                                        "phone" => $existingPhone,
                                                        "skills" => $existingSkills,
                                                        "preferred_location" => $existingPrefLoc,
                                                        "resume_url" => $existingResume,
                                                        "cover_note" => $existingNotes,
                                                        "is_editing" => true,
                                                    ], JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>Edit / Update</button>
                                            </div>
                                        <?php elseif ($isEligible): ?>
                                            <button type="button" class="btn btn-sm"
                                                onclick='fillPlacementForm(<?php echo json_encode([
                                                    "company" => $pd["company"],
                                                    "role" => $pd["role"],
                                                    "phone" => $student["phone"] ?? "",
                                                    "skills" => "",
                                                    "preferred_location" => $pd["location"],
                                                    "resume_url" => "",
                                                    "cover_note" => "",
                                                    "is_editing" => false,
                                                ], JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>Fill Application Form &rarr;</button>
                                        <?php else: ?>
                                            <span class="badge badge-danger">Locked (Eligibility Not Met)</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="panel" id="placementApplicationForm">
                <div class="section-heading">
                    <div>
                        <p class="eyebrow" style="color:#2563eb;">PLACEMENT APPLICATION FORM</p>
                        <h3 id="placementFormHeading" style="margin:0;">
                            <?php echo $formState["is_editing"] ? "✏️ Update Placement Application — " . htmlspecialchars($formState["company_name"]) : "📝 Submit Campus Placement Application"; ?>
                        </h3>
                    </div>
                    <button type="button" class="btn btn-sm btn-secondary" onclick="resetPlacementForm()">Reset Form</button>
                </div>

                <div class="info-box" style="margin-bottom:14px;">
                    <strong>Applicant Profile:</strong>
                    <?php echo htmlspecialchars($student["name"]); ?>
                    (<?php echo htmlspecialchars($student["roll_no"] ?: ("ID " . $student_id)); ?> · <?php echo htmlspecialchars($student["course"]); ?>)
                    &nbsp;|&nbsp; <strong>CGPA:</strong> <?php echo number_format($cgpa, 2); ?>
                    &nbsp;|&nbsp; <strong>Attendance:</strong> <?php echo number_format($att_pct, 1); ?>%
                    &nbsp;|&nbsp; <strong>Backlogs:</strong> <?php echo (int)$backlogs; ?>
                </div>

                <form method="POST" action="campus_opportunities.php?section=placements#placementApplicationForm" class="form-grid">
                    <input type="hidden" name="apply_placement" value="1">
                    <input type="hidden" name="section" value="placements">

                    <div class="form-group">
                        <label for="companyNameSelect">Company Recruitment Drive *</label>
                        <select id="companyNameSelect" name="company_name" required onchange="onPlacementCompanyChange(this)">
                            <option value="">-- Select Eligible Company Drive --</option>
                            <?php foreach ($placement_drives as $pd):
                                $isEligOpt = ($cgpa >= $pd["min_cgpa"] && $att_pct >= 75 && $backlogs === 0);
                                $appRow = $applied_companies[$pd["company"]] ?? null;
                                $optSelected = ($formState["company_name"] === $pd["company"]) ? "selected" : "";
                                $optDisabled = (!$isEligOpt && !$appRow) ? "disabled" : "";
                            ?>
                                <option value="<?php echo htmlspecialchars($pd["company"]); ?>"
                                    <?php echo $optSelected . " " . $optDisabled; ?>
                                    data-role="<?php echo htmlspecialchars($appRow["team_or_role"] ?? $pd["role"]); ?>"
                                    data-location="<?php echo htmlspecialchars($appRow["preferred_location"] ?? $pd["location"]); ?>"
                                    data-phone="<?php echo htmlspecialchars($appRow["contact_phone"] ?? ($student["phone"] ?? "")); ?>"
                                    data-skills="<?php echo htmlspecialchars($appRow["skills"] ?? ""); ?>"
                                    data-resume="<?php echo htmlspecialchars($appRow["portfolio_or_resume"] ?? ""); ?>"
                                    data-notes="<?php echo htmlspecialchars($appRow["notes"] ?? ""); ?>"
                                    data-applied="<?php echo $appRow ? '1' : '0'; ?>">
                                    <?php echo htmlspecialchars($pd["company"] . " — " . $pd["role"] . " (" . $pd["package"] . ")"); ?>
                                    <?php echo $appRow ? " [Already Applied — Edit]" : ($isEligOpt ? "" : " [Ineligible]"); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="jobRoleInput">Applied Job Role *</label>
                        <input type="text" id="jobRoleInput" name="job_role" required
                            value="<?php echo htmlspecialchars($formState["job_role"]); ?>"
                            placeholder="Select a company above to auto-fill role">
                    </div>

                    <div class="form-group">
                        <label for="contactPhoneInput">Contact Phone (10–15 digits) *</label>
                        <input type="tel" id="contactPhoneInput" name="contact_phone" required
                            pattern="[0-9+\-\s()]{10,18}"
                            value="<?php echo htmlspecialchars($formState["contact_phone"]); ?>"
                            placeholder="e.g. +91 9876543210">
                    </div>

                    <div class="form-group">
                        <label for="preferredLocationInput">Preferred Work Location</label>
                        <input type="text" id="preferredLocationInput" name="preferred_location"
                            value="<?php echo htmlspecialchars($formState["preferred_location"]); ?>"
                            placeholder="e.g. Chennai / Bengaluru">
                    </div>

                    <div class="form-group" style="grid-column:1/-1;">
                        <label for="skillsInput">Technical Skills &amp; Stack *</label>
                        <input type="text" id="skillsInput" name="skills" required
                            value="<?php echo htmlspecialchars($formState["skills"]); ?>"
                            placeholder="e.g. Java, PHP, MySQL, React, Python, Cloud Basics">
                    </div>

                    <div class="form-group" style="grid-column:1/-1;">
                        <label for="resumeUrlInput">Resume / LinkedIn / GitHub Portfolio URL *</label>
                        <input type="url" id="resumeUrlInput" name="resume_url" required
                            value="<?php echo htmlspecialchars($formState["resume_url"]); ?>"
                            placeholder="https://drive.google.com/file/d/... or https://linkedin.com/in/yourprofile">
                    </div>

                    <div class="form-group" style="grid-column:1/-1;">
                        <label for="coverNoteInput">Cover Note / Key Projects (Optional)</label>
                        <textarea id="coverNoteInput" name="cover_note" rows="3"
                            placeholder="Summarize key MCA projects, hackathon experience, or certifications..."><?php echo htmlspecialchars($formState["cover_note"]); ?></textarea>
                    </div>

                    <div class="form-group" style="grid-column:1/-1;">
                        <label style="display:flex;align-items:flex-start;gap:8px;cursor:pointer;font-weight:500;">
                            <input type="checkbox" id="agreeTermsInput" name="agree_terms" value="1" required <?php echo $formState["agree_terms"] ? "checked" : ""; ?> style="width:auto;margin-top:3px;">
                            <span>I confirm that my academic details (CGPA <?php echo number_format($cgpa, 2); ?>, Attendance <?php echo number_format($att_pct, 1); ?>%, Backlogs <?php echo (int)$backlogs; ?>) and resume link submitted above are accurate.</span>
                        </label>
                    </div>

                    <div class="form-group" style="grid-column:1/-1;display:flex;gap:10px;flex-wrap:wrap;">
                        <button type="submit" id="placementSubmitBtn" class="btn">
                            <?php echo $formState["is_editing"] ? "💾 Update Placement Application" : "🚀 Submit Placement Application"; ?>
                        </button>
                    </div>
                </form>
            </div>

            <?php if (!empty($my_registrations["placements"])): ?>
                <div class="panel">
                    <h3>📋 Your Placement Applications (<?php echo count($my_registrations["placements"]); ?>)</h3>
                    <div class="table-responsive">
                        <table>
                            <thead><tr><th>Company</th><th>Applied Role</th><th>Contact &amp; Skills</th><th>Resume / Portfolio</th><th>Status</th><th>Action</th></tr></thead>
                            <tbody>
                                <?php foreach ($my_registrations["placements"] as $app):
                                    $pdInfo = $drive_map[$app["opportunity_name"]] ?? ["location" => ""];
                                    $appPrefLoc = $app["preferred_location"] ?: $pdInfo["location"];
                                ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($app["opportunity_name"]); ?></strong>
                                            <?php if ($appPrefLoc !== ""): ?>
                                                <br><small style="color:var(--muted);">Loc: <?php echo htmlspecialchars($appPrefLoc); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($app["team_or_role"]); ?></td>
                                        <td>
                                            <?php if (!empty($app["contact_phone"])): ?>
                                                <div><small><strong>Ph:</strong> <?php echo htmlspecialchars($app["contact_phone"]); ?></small></div>
                                            <?php endif; ?>
                                            <?php if (!empty($app["skills"])): ?>
                                                <div><small><strong>Skills:</strong> <?php echo htmlspecialchars($app["skills"]); ?></small></div>
                                            <?php endif; ?>
                                            <?php if (!empty($app["notes"])): ?>
                                                <div><small style="color:var(--muted);"><?php echo htmlspecialchars(mb_strimwidth($app["notes"], 0, 75, "...")); ?></small></div>
                                            <?php endif; ?>
                                            <?php if (empty($app["contact_phone"]) && empty($app["skills"]) && empty($app["notes"])): ?>
                                                <small style="color:var(--muted);">Click Edit / Update to complete details</small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($app["portfolio_or_resume"])): ?>
                                                <a href="<?php echo htmlspecialchars($app["portfolio_or_resume"]); ?>" target="_blank" rel="noopener noreferrer">View Resume / Link</a>
                                            <?php else: ?>
                                                <small style="color:var(--muted);">Missing Resume URL — Please Update</small>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="badge badge-success"><?php echo htmlspecialchars($app["status"]); ?></span></td>
                                        <td>
                                            <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                                                <button type="button" class="btn btn-sm btn-secondary"
                                                    onclick='fillPlacementForm(<?php echo json_encode([
                                                        "company" => $app["opportunity_name"],
                                                        "role" => $app["team_or_role"] ?? "",
                                                        "phone" => $app["contact_phone"] ?: ($student["phone"] ?? ""),
                                                        "skills" => $app["skills"] ?? "",
                                                        "preferred_location" => $appPrefLoc,
                                                        "resume_url" => $app["portfolio_or_resume"] ?? "",
                                                        "cover_note" => $app["notes"] ?? "",
                                                        "is_editing" => true,
                                                    ], JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>Edit / Update</button>
                                                <form method="POST" style="margin:0;">
                                                    <input type="hidden" name="section" value="placements">
                                                    <input type="hidden" name="withdraw_registration" value="<?php echo (int)$app["id"]; ?>">
                                                    <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Withdraw this placement application?')">Withdraw</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <script>
        function fillPlacementForm(data) {
            var panel = document.getElementById('placementApplicationForm');
            var selectEl = document.getElementById('companyNameSelect');
            var roleEl = document.getElementById('jobRoleInput');
            var phoneEl = document.getElementById('contactPhoneInput');
            var skillsEl = document.getElementById('skillsInput');
            var locEl = document.getElementById('preferredLocationInput');
            var resumeEl = document.getElementById('resumeUrlInput');
            var notesEl = document.getElementById('coverNoteInput');
            var agreeEl = document.getElementById('agreeTermsInput');
            var headingEl = document.getElementById('placementFormHeading');
            var submitBtn = document.getElementById('placementSubmitBtn');
            if (!panel || !selectEl) return;

            selectEl.value = data.company || '';
            roleEl.value = data.role || '';
            phoneEl.value = data.phone || '';
            skillsEl.value = data.skills || '';
            locEl.value = data.preferred_location || '';
            resumeEl.value = data.resume_url || '';
            notesEl.value = data.cover_note || '';
            agreeEl.checked = !!data.is_editing;

            if (data.is_editing) {
                headingEl.textContent = '✏️ Update Placement Application — ' + (data.company || '');
                submitBtn.textContent = '💾 Update Placement Application';
            } else {
                headingEl.textContent = '📝 Apply for ' + (data.company || 'Campus Recruitment');
                submitBtn.textContent = '🚀 Submit Placement Application';
            }

            panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
            panel.style.boxShadow = '0 0 0 3px rgba(37, 99, 235, 0.35)';
            setTimeout(function () { panel.style.boxShadow = ''; }, 1600);
            if (!skillsEl.value) {
                skillsEl.focus();
            } else {
                resumeEl.focus();
            }
        }

        function onPlacementCompanyChange(selectEl) {
            var opt = selectEl.options[selectEl.selectedIndex];
            if (!opt || !opt.value) {
                resetPlacementForm();
                return;
            }
            fillPlacementForm({
                company: opt.value,
                role: opt.getAttribute('data-role') || '',
                phone: opt.getAttribute('data-phone') || '',
                skills: opt.getAttribute('data-skills') || '',
                preferred_location: opt.getAttribute('data-location') || '',
                resume_url: opt.getAttribute('data-resume') || '',
                cover_note: opt.getAttribute('data-notes') || '',
                is_editing: opt.getAttribute('data-applied') === '1'
            });
        }

        function resetPlacementForm() {
            var selectEl = document.getElementById('companyNameSelect');
            if (selectEl) selectEl.value = '';
            document.getElementById('jobRoleInput').value = '';
            document.getElementById('contactPhoneInput').value = <?php echo json_encode($student["phone"] ?? ""); ?>;
            document.getElementById('skillsInput').value = '';
            document.getElementById('preferredLocationInput').value = '';
            document.getElementById('resumeUrlInput').value = '';
            document.getElementById('coverNoteInput').value = '';
            document.getElementById('agreeTermsInput').checked = false;
            document.getElementById('placementFormHeading').textContent = '📝 Submit Campus Placement Application';
            document.getElementById('placementSubmitBtn').textContent = '🚀 Submit Placement Application';
        }
    </script>
</body>
</html>
