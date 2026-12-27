<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();
require_once 'config.php';

if(!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

if(isset($_GET['logout'])) {
    session_destroy();
    header("Location: index.php");
    exit();
}

$userID = $_SESSION['user_id'];
$message = "";

function e($s) {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

// Handle Delete (only the owner can delete)
if(isset($_GET['delete'])) {
    $deleteID = intval($_GET['delete']);

    $delClaims = $conn->prepare("DELETE FROM claim WHERE ItemID = ?");
    $delClaims->bind_param("i", $deleteID);
    $delClaims->execute();
    $delClaims->close();

    $delNotif = $conn->prepare("DELETE FROM notification WHERE ItemID = ?");
    $delNotif->bind_param("i", $deleteID);
    $delNotif->execute();
    $delNotif->close();

    $delStmt = $conn->prepare("DELETE FROM item WHERE ItemID = ? AND UserID = ?");
    $delStmt->bind_param("ii", $deleteID, $userID);
    $delStmt->execute();
    $delStmt->close();

    header("Location: dashboard.php");
    exit();
}

if(isset($_POST['submit_report'])) {
    $itemName = $_POST['itemName'];
    $itemType = $_POST['itemType'];
    $categoryID = $_POST['categoryID'];
    $locationID = $_POST['locationID'];
    $description = $_POST['description'];
    $dateLost = !empty($_POST['dateLost']) ? $_POST['dateLost'] : NULL;
    $dateFound = !empty($_POST['dateFound']) ? $_POST['dateFound'] : NULL;
    $eventDate = ($itemType === 'Lost') ? $dateLost : $dateFound;

    // Image upload
    $imagePath = NULL;
    if(isset($_FILES['itemImage']) && $_FILES['itemImage']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = __DIR__ . '/uploads/';
        if(!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        $ext = strtolower(pathinfo($_FILES['itemImage']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        if(in_array($ext, $allowed)) {
            $newName = uniqid('item_') . '.' . $ext;
            $target = $uploadDir . $newName;
            if(move_uploaded_file($_FILES['itemImage']['tmp_name'], $target)) {
                $imagePath = 'uploads/' . $newName;
            }
        }
    }

    // Use stored procedure if no image, otherwise manual INSERT to include ImagePath
    if($imagePath === NULL) {
        $stmt = $conn->prepare("CALL sp_ReportNewItem(?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("issssii", $userID, $itemName, $description, $itemType, $eventDate, $categoryID, $locationID);
        if($stmt->execute()) {
            $message = "<div class='alert success'>Report submitted successfully (via procedure)!</div>";
        } else {
            $message = "<div class='alert error'>Error: " . $stmt->error . "</div>";
        }
        $stmt->close();
        // flush remaining result sets from procedure
        while($conn->more_results() && $conn->next_result()) { ; }
    } else {
        // Need ImagePath so use direct INSERT
        $stmt = $conn->prepare("INSERT INTO item (UserID, ItemName, Description, Status, DateLost, DateFound, CategoryID, LocationID, ImagePath) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isssssiis", $userID, $itemName, $description, $itemType, $dateLost, $dateFound, $categoryID, $locationID, $imagePath);
        if($stmt->execute()) {
            $message = "<div class='alert success'>Report submitted successfully!</div>";
        } else {
            $message = "<div class='alert error'>Error: " . $stmt->error . "</div>";
        }
        $stmt->close();
    }
}

$categories = $conn->query("SELECT * FROM category");
$locations = $conn->query("SELECT * FROM location");

$historyQuery = "SELECT i.*, c.CategoryName, l.LocationName 
                 FROM item i 
                 JOIN category c ON i.CategoryID = c.CategoryID 
                 JOIN location l ON i.LocationID = l.LocationID 
                 WHERE i.UserID = ? 
                 ORDER BY i.DateReported DESC";
$historyStmt = $conn->prepare($historyQuery);
$historyStmt->bind_param("i", $userID);
$historyStmt->execute();
$historyResult = $historyStmt->get_result();

// Total reports via stored function fn_TotalUserReports
$totalReportsRow = $conn->query("SELECT fn_TotalUserReports($userID) AS total")->fetch_assoc();
$totalReports = $totalReportsRow['total'];

// Claims
$claimsQuery = "SELECT c.ClaimID, c.ClaimStatus, c.ClaimDate, c.Remarks,
                       i.ItemName
                FROM claim c
                JOIN item i ON c.ItemID = i.ItemID
                WHERE c.UserID = ?
                ORDER BY c.ClaimDate DESC";
$claimsStmt = $conn->prepare($claimsQuery);
$claimsStmt->bind_param("i", $userID);
$claimsStmt->execute();
$claimsResult = $claimsStmt->get_result();

// Notifications
$notifQuery = "SELECT n.NotificationID, n.Message, n.NotifStatus, n.NotifDate,
                      i.ItemName, u.Name AS SenderName
               FROM notification n
               JOIN item i ON n.ItemID = i.ItemID
               JOIN user u ON n.SenderUserID = u.UserID
               WHERE i.UserID = ?
               ORDER BY n.NotifDate DESC";
$notifStmt = $conn->prepare($notifQuery);
$notifStmt->bind_param("i", $userID);
$notifStmt->execute();
$notifResult = $notifStmt->get_result();

// Auto-mark as Read
$conn->query("UPDATE notification n 
              JOIN item i ON n.ItemID = i.ItemID 
              SET n.NotifStatus = 'Read' 
              WHERE i.UserID = $userID AND n.NotifStatus = 'Unread'");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Dashboard - IIUM Lost & Found</title>
    <link rel="stylesheet" href="style.css"> 
    <link rel="stylesheet" href="dashboard.css?v=2"> 
</head>
<body>

    <nav class="navbar">
        <h1>IIUM Lost & Found</h1>
        <div class="nav-links">
            <a href="dashboard.php" class="nav-link active">Dashboard</a>
            <a href="lost_items.php" class="nav-link">Lost Items</a>
            <a href="browser_user_page.php" class="nav-link">Browse Found</a>
        </div>
        <div class="nav-right">
            <span>Welcome, <?php echo e($_SESSION['user_name']); ?></span>
            <a href="dashboard.php?logout=true" class="logout-btn">Logout</a>
        </div>
    </nav>

    <div class="dashboard-container">
        
        <?php echo $message; ?>

        <!-- Summary: total reports via function -->
        <div class="action-cards">
            <div class="card" style="cursor: default;">
                <h2><?php echo $totalReports; ?></h2>
                <p>Your Total Reports</p>
            </div>
            <div class="card" onclick="showForm('lost')">
                <h2>🔍 Report Lost Item</h2>
                <p>Lost something on campus? Let us know.</p>
            </div>
            <div class="card" onclick="showForm('found')">
                <h2>📦 Report Found Item</h2>
                <p>Found an item? Help return it to its owner.</p>
            </div>
        </div>

        <!-- MODAL POPUP -->
        <div id="report-modal" class="modal-overlay" style="display: none;">
            <div class="modal-box">
                <span class="close-btn" onclick="hideForm()">&times;</span>
                <h2 id="form-title">Report Item</h2>
                <form action="dashboard.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="itemType" id="itemTypeInput" value="Lost">
                    
                    <div class="form-group">
                        <label>Item Name</label>
                        <input type="text" name="itemName" required placeholder="e.g. Black Wallet">
                    </div>

                    <div class="form-group">
                        <label>Category</label>
                        <select name="categoryID" required>
                            <option value="">Select Category</option>
                            <?php while($cat = $categories->fetch_assoc()): ?>
                                <option value="<?php echo $cat['CategoryID']; ?>"><?php echo e($cat['CategoryName']); ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Location</label>
                        <select name="locationID" required>
                            <option value="">Select Location</option>
                            <?php while($loc = $locations->fetch_assoc()): ?>
                                <option value="<?php echo $loc['LocationID']; ?>"><?php echo e($loc['LocationName']) . " (" . e($loc['Campus']) . ")"; ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <div class="form-group" id="dateLostGroup">
                        <label>Date Lost</label>
                        <input type="date" name="dateLost" id="dateLostInput">
                    </div>

                    <div class="form-group" id="dateFoundGroup" style="display: none;">
                        <label>Date Found</label>
                        <input type="date" name="dateFound" id="dateFoundInput">
                    </div>

                    <div class="form-group">
                        <label>Description</label>
                        <textarea name="description" rows="3" required placeholder="Describe the item..."></textarea>
                    </div>

                    <div class="form-group">
                        <label>Photo (optional)</label>
                        <input type="file" name="itemImage" accept="image/*">
                    </div>

                    <button type="submit" name="submit_report" class="submit-btn">Submit Report</button>
                    <button type="button" class="cancel-btn" onclick="hideForm()">Cancel</button>
                </form>
            </div>
        </div>

        <!-- Report History -->
        <div class="history-section">
            <h2>Your Report History</h2>
            <?php if($historyResult->num_rows > 0): ?>
                <table class="history-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Item</th>
                            <th>Type</th>
                            <th>Location</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($row = $historyResult->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo date('d M Y', strtotime($row['DateReported'])); ?></td>
                                <td><?php echo e($row['ItemName']); ?></td>
                                <td><span class="badge <?php echo strtolower($row['Status']); ?>"><?php echo $row['Status']; ?></span></td>
                                <td><?php echo e($row['LocationName']); ?></td>
                                <td><?php echo $row['Status']; ?></td>
                                <td>
                                    <a href="edit_item.php?id=<?php echo $row['ItemID']; ?>" class="action-btn edit">Edit</a>
                                    <a href="dashboard.php?delete=<?php echo $row['ItemID']; ?>" class="action-btn delete" onclick="return confirm('Delete this report?');">Delete</a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="no-history">You haven't reported any items yet.</p>
            <?php endif; ?>
        </div>

        <!-- My Claims Section -->
        <div class="history-section" style="margin-top: 30px;">
            <h2>My Claim Submissions</h2>
            <?php if($claimsResult->num_rows > 0): ?>
                <table class="history-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Item</th>
                            <th>My Proof / Remarks</th>
                            <th>Claim Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($claim = $claimsResult->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo date('d M Y', strtotime($claim['ClaimDate'])); ?></td>
                                <td><?php echo e($claim['ItemName']); ?></td>
                                <td><?php echo nl2br(e($claim['Remarks'] ?? '')); ?></td>
                                <td>
                                    <span class="badge <?php echo strtolower($claim['ClaimStatus']); ?>">
                                        <?php echo $claim['ClaimStatus']; ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="no-history">You haven't submitted any claims yet.</p>
            <?php endif; ?>
        </div>

        <!-- Notifications Section -->
        <div class="history-section" style="margin-top: 30px;">
            <h2>Notifications (Found Your Lost Item?)</h2>
            <?php if($notifResult->num_rows > 0): ?>
                <table class="history-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Lost Item</th>
                            <th>From</th>
                            <th>Message</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($notif = $notifResult->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo date('d M Y', strtotime($notif['NotifDate'])); ?></td>
                                <td><?php echo e($notif['ItemName']); ?></td>
                                <td><?php echo e($notif['SenderName']); ?></td>
                                <td><?php echo nl2br(e($notif['Message'])); ?></td>
                                <td>
                                    <span class="badge <?php echo strtolower($notif['NotifStatus']); ?>">
                                        <?php echo $notif['NotifStatus']; ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="no-history">No notifications yet.</p>
            <?php endif; ?>
        </div>

    </div>

    <script src="dashboard.js?v=2"></script>
</body>
</html>