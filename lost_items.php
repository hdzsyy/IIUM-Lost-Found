<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();
require_once 'config.php';

if(!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$userID = $_SESSION['user_id'];
$feedbackMsg = '';
$feedbackType = '';

function e($s) {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

// Handle Notification Submission
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'send_notification') {
    $itemID = intval($_POST['item_id'] ?? 0);
    $message = trim($_POST['message'] ?? '');

    if($itemID > 0 && $message !== '') {
        $check = $conn->prepare("SELECT UserID, Status FROM item WHERE ItemID = ?");
        $check->bind_param("i", $itemID);
        $check->execute();
        $res = $check->get_result();

        if($res->num_rows > 0) {
            $item = $res->fetch_assoc();

            if($item['Status'] === 'Lost' && $item['UserID'] != $userID) {
                $insert = $conn->prepare("INSERT INTO notification (ItemID, SenderUserID, Message) VALUES (?, ?, ?)");
                $insert->bind_param("iis", $itemID, $userID, $message);
                if($insert->execute()) {
                    $feedbackMsg = "Notification sent to the owner!";
                    $feedbackType = "success";
                } else {
                    $feedbackMsg = "Failed to send notification.";
                    $feedbackType = "error";
                }
                $insert->close();
            } else {
                $feedbackMsg = "You cannot notify this item.";
                $feedbackType = "error";
            }
        } else {
            $feedbackMsg = "Item not found.";
            $feedbackType = "error";
        }
        $check->close();
    } else {
        $feedbackMsg = "Please write a message.";
        $feedbackType = "error";
    }
}

$searchQuery = trim($_GET['search'] ?? '');

$sql = "SELECT i.*, c.CategoryName, l.LocationName, l.Campus
        FROM item i
        LEFT JOIN category c ON i.CategoryID = c.CategoryID
        LEFT JOIN location l ON i.LocationID = l.LocationID
        WHERE i.Status = 'Lost'";

if($searchQuery !== '') {
    $like = "%$searchQuery%";
    $sql .= " AND (i.ItemName LIKE ? OR i.Description LIKE ? OR l.LocationName LIKE ? OR c.CategoryName LIKE ?)";
    $stmt = $conn->prepare($sql . " ORDER BY i.DateReported DESC");
    $stmt->bind_param("ssss", $like, $like, $like, $like);
    $stmt->execute();
    $itemsResult = $stmt->get_result();
} else {
    $itemsResult = $conn->query($sql . " ORDER BY i.DateReported DESC");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lost Items - IIUM Lost & Found</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="dashboard.css?v=2">
    <link rel="stylesheet" href="lost_items.css">
</head>
<body>

<nav class="navbar">
    <h1>IIUM Lost & Found</h1>
    <div class="nav-links">
        <a href="dashboard.php" class="nav-link">Dashboard</a>
        <a href="lost_items.php" class="nav-link active">Lost Items</a>
        <a href="browser_user_page.php" class="nav-link">Browse Found</a>
    </div>
    <div class="nav-right">
        <span>Welcome, <?php echo e($_SESSION['user_name']); ?></span>
        <a href="dashboard.php?logout=true" class="logout-btn">Logout</a>
    </div>
</nav>

<div class="page-wrapper">

    <div class="page-header">
        <h2>Lost Items on Campus</h2>
    </div>

    <form method="GET" action="lost_items.php" class="lost-search">
        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#6b7a90" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="11" cy="11" r="7"></circle>
            <line x1="20" y1="20" x2="16.2" y2="16.2"></line>
        </svg>
        <input type="text" name="search" value="<?php echo e($searchQuery); ?>" placeholder="Search lost items...">
    </form>

    <?php if($feedbackMsg !== ''): ?>
        <div class="alert-banner <?php echo $feedbackType === 'success' ? 'alert-success' : 'alert-error'; ?>">
            <?php echo e($feedbackMsg); ?>
        </div>
    <?php endif; ?>

    <?php if($itemsResult->num_rows === 0): ?>
        <div class="empty-lost">No lost items found.</div>
    <?php else: ?>
        <div class="lost-grid">
            <?php while($item = $itemsResult->fetch_assoc()): ?>
                <div class="lost-card">
                    <div class="lost-image">
                        <?php if(!empty($item['ImagePath'])): ?>
                            <img src="<?php echo e($item['ImagePath']); ?>" alt="<?php echo e($item['ItemName']); ?>">
                        <?php else: ?>
                            No image
                        <?php endif; ?>
                    </div>
                    <div class="lost-info">
                        <span class="lost-badge">LOST</span>
                        <h3 class="lost-name"><?php echo e($item['ItemName']); ?></h3>
                        <p class="lost-meta">📍 <?php echo e($item['LocationName'] ?? '-'); ?><?php echo !empty($item['Campus']) ? ' · ' . e($item['Campus']) : ''; ?></p>
                        <p class="lost-meta">🏷 <?php echo e($item['CategoryName'] ?? '-'); ?></p>
                        <p class="lost-desc"><?php echo e($item['Description']); ?></p>
                    </div>
                    <?php if($item['UserID'] != $userID): ?>
                        <div class="lost-footer">
                            <button type="button" class="btn-found"
                                    onclick="openNotifyModal(<?php echo (int)$item['ItemID']; ?>, '<?php echo e(addslashes($item['ItemName'])); ?>')">
                                I Found This
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endwhile; ?>
        </div>
    <?php endif; ?>

</div>

<!-- Notify Modal -->
<div class="modal-overlay" id="notifyModal" style="display:none;">
    <div class="modal-card">
        <h2>Notify Owner</h2>
        <p class="modal-subtitle" id="modalItemName">Let the owner know you found their item.</p>

        <form method="POST" action="lost_items.php">
            <input type="hidden" name="action" value="send_notification">
            <input type="hidden" name="item_id" id="modalItemId" value="">

            <div class="form-group">
                <label for="message">MESSAGE TO OWNER</label>
                <textarea id="message" name="message" rows="4" required placeholder="e.g., I found this item at the library. Contact me at 012-3456789."></textarea>
            </div>

            <div class="modal-actions">
                <button type="button" class="btn-cancel" onclick="closeNotifyModal()">Cancel</button>
                <button type="submit" class="btn-submit">Send Notification</button>
            </div>
        </form>
    </div>
</div>

<script>
function openNotifyModal(itemId, itemName) {
    document.getElementById('modalItemId').value = itemId;
    document.getElementById('modalItemName').innerText = 'Notify owner about: ' + itemName;
    document.getElementById('notifyModal').style.display = 'flex';
}
function closeNotifyModal() {
    document.getElementById('notifyModal').style.display = 'none';
}
</script>

</body>
</html>