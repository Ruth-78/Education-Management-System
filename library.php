<?php
include "db.php";
require_once __DIR__ . "/admin_auth.php";

$action = $_GET["action"] ?? "";
$err = "";

// Return Book
if ($action === "return") {
    $issue_id = intval($_GET["id"] ?? 0);
    if ($issue_id > 0) {
        $chk = $conn->prepare("SELECT book_id, status FROM book_issues WHERE id = ?");
        $chk->bind_param("i", $issue_id);
        $chk->execute();
        $issue = $chk->get_result()->fetch_assoc();

        if ($issue && $issue["status"] === "Issued") {
            $today = date("Y-m-d");
            $upd = $conn->prepare("UPDATE book_issues SET status = 'Returned', return_date = ? WHERE id = ?");
            $upd->bind_param("si", $today, $issue_id);
            $upd->execute();

            // Increment available copies
            $conn->query("UPDATE library_books SET available_copies = available_copies + 1 WHERE id = " . (int)$issue["book_id"]);
            header("Location: library.php?returned=1");
            exit;
        }
    }
}

// Delete Book
if ($action === "delete_book") {
    $book_id = intval($_GET["id"] ?? 0);
    if ($book_id > 0) {
        $stmt = $conn->prepare("DELETE FROM library_books WHERE id = ?");
        $stmt->bind_param("i", $book_id);
        $stmt->execute();
        header("Location: library.php?deleted=1");
        exit;
    }
}

// Add New Book
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_book"])) {
    $title = trim($_POST["book_title"] ?? "");
    $author = trim($_POST["author"] ?? "");
    $isbn = trim($_POST["isbn"] ?? "");
    $category = trim($_POST["category"] ?? "General");
    $copies = max(1, intval($_POST["total_copies"] ?? 1));

    if (empty($title) || empty($author)) {
        $err = "Book Title and Author are required.";
    } else {
        $stmt = $conn->prepare("INSERT INTO library_books (book_title, author, isbn, category, total_copies, available_copies) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssii", $title, $author, $isbn, $category, $copies, $copies);
        if ($stmt->execute()) {
            header("Location: library.php?book_added=1");
            exit;
        } else {
            $err = "Error adding book: " . $conn->error;
        }
    }
}

// Issue Book to Student
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["issue_book"])) {
    $book_id = intval($_POST["book_id"] ?? 0);
    $student_id = intval($_POST["student_id"] ?? 0);
    $issue_date = trim($_POST["issue_date"] ?? date("Y-m-d"));
    $due_date = trim($_POST["due_date"] ?? date("Y-m-d", strtotime("+14 days")));

    if ($book_id <= 0 || $student_id <= 0) {
        $err = "Please select both a valid book and a student.";
    } else {
        // Verify available copies
        $b_chk = $conn->prepare("SELECT available_copies FROM library_books WHERE id = ?");
        $b_chk->bind_param("i", $book_id);
        $b_chk->execute();
        $book_data = $b_chk->get_result()->fetch_assoc();

        if ($book_data && $book_data["available_copies"] > 0) {
            $ins = $conn->prepare("INSERT INTO book_issues (book_id, student_id, issue_date, due_date, status) VALUES (?, ?, ?, ?, 'Issued')");
            $ins->bind_param("iiss", $book_id, $student_id, $issue_date, $due_date);
            if ($ins->execute()) {
                // Decrement available copies
                $conn->query("UPDATE library_books SET available_copies = available_copies - 1 WHERE id = {$book_id}");
                header("Location: library.php?issued=1");
                exit;
            } else {
                $err = "Error issuing book: " . $conn->error;
            }
        } else {
            $err = "No copies currently available for this book.";
        }
    }
}

// Metrics
$total_titles = $conn->query("SELECT COUNT(*) AS total FROM library_books")->fetch_assoc()["total"] ?? 0;
$total_vols = $conn->query("SELECT SUM(total_copies) AS total FROM library_books")->fetch_assoc()["total"] ?? 0;
$total_issued = $conn->query("SELECT COUNT(*) AS total FROM book_issues WHERE status = 'Issued'")->fetch_assoc()["total"] ?? 0;
$today_str = date("Y-m-d");
$total_overdue = $conn->query("SELECT COUNT(*) AS total FROM book_issues WHERE status = 'Issued' AND due_date < '{$today_str}'")->fetch_assoc()["total"] ?? 0;

// Fetch books catalog
$books_list = $conn->query("SELECT * FROM library_books ORDER BY id DESC");

// Fetch active book issues
$issues_list = $conn->query("
    SELECT bi.*, b.book_title, b.isbn, s.name AS student_name, s.course, s.roll_no 
    FROM book_issues bi 
    JOIN library_books b ON b.id = bi.book_id 
    JOIN students s ON s.id = bi.student_id 
    ORDER BY bi.status ASC, bi.due_date ASC
");

// Students and available books for issuance
$students = $conn->query("SELECT id, name, course, roll_no FROM students ORDER BY name ASC");
$available_books = $conn->query("SELECT id, book_title, author, available_copies FROM library_books WHERE available_copies > 0 ORDER BY book_title ASC");

$page_title = "Library Management";
$active_page = "library";
include "header.php";
?>

<div class="page-header">
    <div>
        <h1>Library Management</h1>
        <p style="color:#64748b;">Manage academic book catalog, student lending, due dates, and return tracking.</p>
    </div>
    <div style="display:flex; gap:10px;">
        <a href="#issueForm" class="btn btn-success">+ Issue Book</a>
        <a href="#bookForm" class="btn">+ Add Book</a>
    </div>
</div>

<?php if (isset($_GET["book_added"])): ?>
    <div class="alert-success">New book added to library catalog!</div>
<?php elseif (isset($_GET["issued"])): ?>
    <div class="alert-success">Book successfully issued to student!</div>
<?php elseif (isset($_GET["returned"])): ?>
    <div class="alert-success">Book returned and catalog copies updated!</div>
<?php elseif (isset($_GET["deleted"])): ?>
    <div class="alert-success">Book removed from catalog.</div>
<?php elseif ($err): ?>
    <div class="alert-danger"><?php echo htmlspecialchars($err); ?></div>
<?php endif; ?>

<!-- Library Metrics -->
<div class="dashboard-grid">
    <div class="dashboard-card">
        <h3>Total Book Titles</h3>
        <h1><?php echo (int)$total_titles; ?></h1>
    </div>
    <div class="dashboard-card success-card">
        <h3>Total Copies / Volumes</h3>
        <h1><?php echo (int)$total_vols; ?></h1>
    </div>
    <div class="dashboard-card warning-card">
        <h3>Currently Issued</h3>
        <h1><?php echo (int)$total_issued; ?></h1>
    </div>
    <div class="dashboard-card purple-card">
        <h3>Overdue Returns</h3>
        <h1><?php echo (int)$total_overdue; ?></h1>
    </div>
</div>

<!-- Active Lending & Issues Table -->
<div class="panel">
    <h3>📖 Book Circulation &amp; Issued Books</h3>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Book Title</th>
                    <th>Borrower Student</th>
                    <th>Issue Date</th>
                    <th>Due Date</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($issues_list && $issues_list->num_rows > 0): ?>
                <?php while ($iss = $issues_list->fetch_assoc()): 
                    $is_overdue = ($iss["status"] === 'Issued' && $iss["due_date"] < $today_str);
                ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($iss["book_title"]); ?></strong></td>
                        <td>
                            <?php echo htmlspecialchars($iss["student_name"]); ?> 
                            <small style="color:#64748b;">(<?php echo htmlspecialchars($iss["course"]); ?>)</small>
                        </td>
                        <td><?php echo htmlspecialchars($iss["issue_date"]); ?></td>
                        <td>
                            <strong style="<?php echo $is_overdue ? 'color:#ef4444;' : ''; ?>">
                                <?php echo htmlspecialchars($iss["due_date"]); ?>
                            </strong>
                        </td>
                        <td>
                            <?php if ($iss["status"] === 'Returned'): ?>
                                <span class="badge badge-secondary">Returned</span>
                            <?php elseif ($is_overdue): ?>
                                <span class="badge badge-danger">Overdue!</span>
                            <?php else: ?>
                                <span class="badge badge-success">Issued</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($iss["status"] === 'Issued'): ?>
                                <a href="library.php?action=return&id=<?php echo (int)$iss["id"]; ?>" class="btn btn-sm btn-success" onclick="return confirm('Confirm book return?')">Mark Returned</a>
                            <?php else: ?>
                                <small style="color:#94a3b8;">Returned on <?php echo htmlspecialchars($iss["return_date"]); ?></small>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="6" style="text-align:center; padding:25px; color:#64748b;">No active book loans recorded.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Book Catalog Table -->
<div class="panel">
    <h3>📚 Library Book Catalog</h3>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Title</th>
                    <th>Author</th>
                    <th>Category</th>
                    <th>ISBN</th>
                    <th>Total Copies</th>
                    <th>Available Copies</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($books_list && $books_list->num_rows > 0): ?>
                <?php while ($b = $books_list->fetch_assoc()): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($b["book_title"]); ?></strong></td>
                        <td><?php echo htmlspecialchars($b["author"]); ?></td>
                        <td><span class="badge badge-info"><?php echo htmlspecialchars($b["category"]); ?></span></td>
                        <td><?php echo htmlspecialchars($b["isbn"] ?: '—'); ?></td>
                        <td><?php echo (int)$b["total_copies"]; ?></td>
                        <td>
                            <span class="badge <?php echo $b["available_copies"] > 0 ? 'badge-success' : 'badge-danger'; ?>">
                                <?php echo (int)$b["available_copies"]; ?> left
                            </span>
                        </td>
                        <td>
                            <a href="library.php?action=delete_book&id=<?php echo (int)$b["id"]; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Remove this book from catalog?')">Delete</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="7" style="text-align:center; padding:25px; color:#64748b;">No books in the library catalog.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 24px;">
    <!-- Issue Book Form -->
    <div id="issueForm" class="panel">
        <h3>+ Issue Book to Student</h3>
        <form method="POST">
            <input type="hidden" name="issue_book" value="1">
            
            <div class="form-group" style="margin-bottom:12px;">
                <label>Select Available Book *</label>
                <select name="book_id" required>
                    <option value="">-- Choose Book --</option>
                    <?php if ($available_books): ?>
                        <?php while ($bk = $available_books->fetch_assoc()): ?>
                            <option value="<?php echo (int)$bk["id"]; ?>">
                                <?php echo htmlspecialchars($bk["book_title"] . " (" . $bk["available_copies"] . " available)"); ?>
                            </option>
                        <?php endwhile; ?>
                    <?php endif; ?>
                </select>
            </div>

            <div class="form-group" style="margin-bottom:12px;">
                <label>Select Borrower Student *</label>
                <select name="student_id" required>
                    <option value="">-- Choose Student --</option>
                    <?php if ($students): ?>
                        <?php while ($st = $students->fetch_assoc()): ?>
                            <option value="<?php echo (int)$st["id"]; ?>">
                                <?php echo htmlspecialchars($st["name"] . " (" . $st["course"] . ")"); ?>
                            </option>
                        <?php endwhile; ?>
                    <?php endif; ?>
                </select>
            </div>

            <div class="form-grid">
                <div class="form-group">
                    <label>Issue Date</label>
                    <input type="date" name="issue_date" value="<?php echo date("Y-m-d"); ?>" required>
                </div>
                <div class="form-group">
                    <label>Due Date</label>
                    <input type="date" name="due_date" value="<?php echo date("Y-m-d", strtotime("+14 days")); ?>" required>
                </div>
            </div>

            <div style="margin-top:16px;">
                <button type="submit" class="btn btn-success">Complete Book Issue</button>
            </div>
        </form>
    </div>

    <!-- Add Book Form -->
    <div id="bookForm" class="panel">
        <h3>+ Add Book to Catalog</h3>
        <form method="POST">
            <input type="hidden" name="add_book" value="1">

            <div class="form-group" style="margin-bottom:12px;">
                <label>Book Title *</label>
                <input type="text" name="book_title" placeholder="e.g. Design Patterns" required>
            </div>

            <div class="form-group" style="margin-bottom:12px;">
                <label>Author *</label>
                <input type="text" name="author" placeholder="e.g. Erich Gamma" required>
            </div>

            <div class="form-grid">
                <div class="form-group">
                    <label>Category</label>
                    <input type="text" name="category" placeholder="e.g. Computer Science">
                </div>
                <div class="form-group">
                    <label>ISBN Number</label>
                    <input type="text" name="isbn" placeholder="e.g. 978-0201633610">
                </div>
            </div>

            <div class="form-group" style="margin-bottom:12px;">
                <label>Total Copies</label>
                <input type="number" name="total_copies" value="3" min="1" max="100">
            </div>

            <div style="margin-top:16px;">
                <button type="submit" class="btn btn-success">Save to Catalog</button>
            </div>
        </form>
    </div>
</div>

<?php include "footer.php"; ?>
