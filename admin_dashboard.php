<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();
require_once 'config.php';

function e($s) {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

// Security: only Admin can access
if(!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Admin') {
    header("Location: index.php");
    exit();
}

if(isset($_GET['logout'])) {
    session_destroy();
    header("Location: index.php");
    exit();
}

$message = "";

// ✅ APPROVE CLAIM
if(isset($_POST['approve_claim'])) {
    $claimID = intval($_POST['claim_id']);
    $itemID  = intval($_POST['item_id']);

    $stmt = $conn->prepare("UPDATE claim SET ClaimStatus = 'Approved' WHERE ClaimID = ?");
    $stmt->bind_param("i", $claimID);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("UPDATE item SET Status = 'Claimed' WHERE ItemID = ?");
    $stmt->bind_param("i", $itemID);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("UPDATE claim SET ClaimStatus = 'Rejected' WHERE ItemID = ? AND ClaimID != ? AND ClaimStatus = 'Pending'");
    $stmt->bind_param("ii", $itemID, $claimID);
    $stmt->execute();
    $stmt->close();

    $message = "<div class='alert success'>Claim #$claimID approved. Item marked as Claimed.</div>";
}

// ❌ REJECT CLAIM
if(isset($_POST['reject_claim'])) {
    $claimID = intval($_POST['claim_id']);

    $stmt = $conn->prepare("UPDATE claim SET ClaimStatus = 'Rejected' WHERE ClaimID = ?");
    $stmt->bind_param("i", $claimID);
    $stmt->execute();
    $stmt->close();

    $message = "<div class='alert error'>Claim #$claimID rejected.</div>";
}

// 📊 Summary counts
$pendingClaims = $conn->query("SELECT COUNT(*) AS c FROM claim WHERE ClaimStatus='Pending'")->fetch_assoc()['c'];
$totalItems    = $conn->query("SELECT COUNT(*) AS c FROM item")->fetch_assoc()['c'];
$totalUsers    = $conn->query("SELECT COUNT(*) AS c FROM user")->fetch_assoc()['c'];

// 📋 Pending Claims
$pendingQuery = "SELECT c.ClaimID, c.Remarks, c.ClaimDate,
                        i.ItemID, i.ItemName, i.Description, i.Status AS ItemStatus,
                        u.Name AS ClaimantName, u.Email, u.MatricNo
                 FROM claim c
                 JOIN item i ON c.ItemID = i.ItemID
                 JOIN user u ON c.UserID = u.UserID
                 WHERE c.ClaimStatus = 'Pending'
                 ORDER BY c.ClaimDate DESC";
$pendingResult = $conn->query($pendingQuery);

// 📋 All Items
$itemsQuery = "SELECT i.*, c.CategoryName, fn_GetItemLocation(i.ItemID) AS locName
                FROM item i
                LEFT JOIN category c ON i.CategoryID = c.CategoryID
                ORDER BY i.DateReported DESC";
$itemsResult = $conn->query($itemsQuery);

// 📋 Locations for stored procedure dropdown
$locList = $conn->query("SELECT LocationID, LocationName FROM location");

// 🧪 Stored procedure call: List Lost items by location
$procRows = [];
$selectedLocID = 0;
$selectedLocName = '';

if(isset($_GET['loc'])) {
    $selectedLocID = intval($_GET['loc']);
    if($selectedLocID > 0) {
        $locNameRow = $conn->query("SELECT LocationName FROM location WHERE LocationID = $selectedLocID")->fetch_assoc();
        $selectedLocName = $locNameRow['LocationName'] ?? '';

        $procResult = $conn->query("CALL sp_ListLostItemsByLocation($selectedLocID)");
        if ($procResult) {
            while ($row = $procResult->fetch_assoc()) {
                $procRows[] = $row;
            }
            $procResult->free();
            // Clear remaining result sets from the CALL immediately
            while ($conn->more_results() && $conn->next_result()) {
                if ($extra = $conn->store_result()) {
                    $extra->free();
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Dashboard - IIUM Lost & Found</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="dashboard.css?v=2">
</head>
<body>

<nav class="navbar">
    <h1>IIUM Lost & Found</h1>
    <div class="nav-links">
        <a href="admin_dashboard.php" class="nav-link active">Dashboard</a>
        <a href="browser_admin_page.php" class="nav-link">Admin Panel</a>
    </div>
    <div class="nav-right">
        <span>Welcome, <?php echo e($_SESSION['user_name'] ?? 'Admin'); ?></span>
        <a href="admin_dashboard.php?logout=true" class="logout-btn">Logout</a>
    </div>
</nav>

<div class="dashboard-container">

    <?php echo $message; ?>

    <!-- Summary Cards -->
    <div class="action-cards">
        <div class="card">
            <h2><?php echo $pendingClaims; ?></h2>
            <p>Pending Claims</p>
        </div>
        <div class="card">
            <h2><?php echo $totalItems; ?></h2>
            <p>Total Items</p>
        </div>
        <div class="card">
            <h2><?php echo $totalUsers; ?></h2>
            <p>Registered Users</p>
        </div>
    </div>

    <!-- Pending Claims -->
    <div class="history-section" style="margin-bottom: 30px;">
        <h2>Pending Claims</h2>
        <?php if($pendingResult->num_rows > 0): ?>
            <table class="history-table">
                <thead>
                    <tr>
                        <th>Claim ID</th>
                        <th>Item</th>
                        <th>Claimant</th>
                        <th>Email / Matric</th>
                        <th>Remarks</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($row = $pendingResult->fetch_assoc()): ?>
                        <tr>
                            <td>#<?php echo $row['ClaimID']; ?></td>
                            <td><?php echo e($row['ItemName']); ?></td>
                            <td><?php echo e($row['ClaimantName']); ?></td>
                            <td>
                                <?php echo e($row['Email']); ?><br>
                                <small><?php echo e($row['MatricNo'] ?? '-'); ?></small>
                            </td>
                            <td><?php echo nl2br(e($row['Remarks'] ?? '')); ?></td>
                            <td><?php echo date('d M Y', strtotime($row['ClaimDate'])); ?></td>
                            <td>
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="claim_id" value="<?php echo $row['ClaimID']; ?>">
                                    <input type="hidden" name="item_id" value="<?php echo $row['ItemID']; ?>">
                                    <button type="submit" name="approve_claim" class="action-btn edit">Approve</button>
                                </form>
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="claim_id" value="<?php echo $row['ClaimID']; ?>">
                                    <button type="submit" name="reject_claim" class="action-btn delete">Reject</button>
                                </form>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p class="no-history">No pending claims at the moment.</p>
        <?php endif; ?>
    </div>

    <!-- All Items (Location via fn_GetItemLocation) -->
    <div class="history-section">
        <h2>All Reported Items</h2>
        <table class="history-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Item</th>
                    <!--<th>Type</th>-->
                    <th>Category</th>
                    <th>Location</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php while($item = $itemsResult->fetch_assoc()): ?>
                    <?php
                        $itemId = (int)$item['ItemID'];
                        $locRow = $conn->query("SELECT fn_GetItemLocation($itemId) AS loc")->fetch_assoc();
                        $locName = $locRow['loc'] ?? '-';
                    ?>
                    <tr>
                        <td><?php echo date('d M Y', strtotime($item['DateReported'])); ?></td>
                        <td><?php echo e($item['ItemName']); ?></td>
                        <!--<td><span class="badge <?php echo strtolower($item['Status']); ?>"><?php echo $item['Status']; ?></span></td>-->
                        <td><?php echo e($item['CategoryName'] ?? '-'); ?></td>
                        <td><?php echo e($locName); ?></td>
                        <td><?php echo $item['Status']; ?></td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>

    <!-- Lost Items by Location (Stored Procedure) -->
    <div class="history-section" style="margin-top: 30px;">
        <h2>Lost Items by Location (Stored Procedure)</h2>
        <form method="GET" action="admin_dashboard.php" style="margin-bottom: 16px; display:flex; gap:10px; align-items:center;">
            <select name="loc" required>
                <option value="">Select Location</option>
                <?php while($loc = $locList->fetch_assoc()): ?>
                    <option value="<?php echo $loc['LocationID']; ?>"
                        <?php echo ($selectedLocID == $loc['LocationID']) ? 'selected' : ''; ?>>
                        <?php echo e($loc['LocationName']); ?>
                    </option>
                <?php endwhile; ?>
            </select>
            <button type="submit" class="action-btn edit">List Lost Items</button>
        </form>

        <?php if(!empty($procRows)): ?>
    <h3 style="margin-bottom:10px;">Lost items at <?php echo e($selectedLocName); ?>:</h3>
    <table class="history-table">
        <thead>
            <tr>
                <th>Item ID</th>
                <th>Item Name</th>
                <th>Description</th>
                <th>Date Lost</th>
                <th>Reported By</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach($procRows as $p): ?>
                <tr>
                    <td><?php echo (int)$p['ItemID']; ?></td>
                    <td><?php echo e($p['ItemName']); ?></td>
                    <td><?php echo e($p['Description']); ?></td>
                    <td><?php echo e($p['DateLost']); ?></td>
                    <td><?php echo e($p['ReportedBy']); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php elseif($selectedLocID > 0): ?>
    <p class="no-history">No lost items found at <?php echo e($selectedLocName); ?>.</p>
<?php endif; ?>
    </div>

</div>

</body>
</html>