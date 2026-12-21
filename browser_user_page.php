<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();
require_once 'config.php';

if (!isset($_SESSION['user_id']) && !isset($_SESSION['UserID'])) {
    header("Location: index.php");
    exit();
}

$userID = $_SESSION['user_id'] ?? $_SESSION['UserID'];
$feedbackMsg = '';
$feedbackType = '';

if (!function_exists('e')) {
    function e($s) {
        return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
    }
}

// Handle Claim Form Submission (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_claim') {
    $itemId   = filter_input(INPUT_POST, 'item_id', FILTER_VALIDATE_INT);
    $matricNo = trim($_POST['matric_no'] ?? '');
    $remarks  = trim($_POST['remarks'] ?? '');

    if ($itemId && $matricNo !== '' && $userID) {
        try {
            $pdo->beginTransaction();

            // Verify item exists and is not already claimed
            $checkStmt = $pdo->prepare("SELECT Status FROM item WHERE ItemID = ?");
            $checkStmt->execute([$itemId]);
            $item = $checkStmt->fetch(PDO::FETCH_ASSOC);

            $currentStatus = strtolower($item['Status'] ?? '');

            if ($item && $currentStatus !== 'claimed') {
                // 1. Insert new pending claim
                $insertStmt = $pdo->prepare("
                    INSERT INTO claim (ItemID, UserID, ClaimStatus, Remarks)
                    VALUES (?, ?, 'PENDING', ?)
                ");
                $insertStmt->execute([$itemId, $userID, $remarks]);

                // 2. Save/update matricNo in the user table
                $updateUserStmt = $pdo->prepare("
                    UPDATE user
                    SET matricNo = ?
                    WHERE UserID = ?
                ");
                $updateUserStmt->execute([$matricNo, $userID]);

                // 3. Update item status to 'pending' if it was 'unclaimed'
                if ($currentStatus === 'unclaimed') {
                    $updateStmt = $pdo->prepare("UPDATE item SET Status = 'pending' WHERE ItemID = ?");
                    $updateStmt->execute([$itemId]);
                }

                $pdo->commit();

                $_SESSION['claim_submitted'] = true;
                header('Location: browser_user_page.php');
                exit();
            } else {
                $pdo->rollBack();
                $feedbackMsg = "This item has already been claimed or does not exist.";
                $feedbackType = "error";
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $feedbackMsg = "Database error: " . $e->getMessage();
            $feedbackType = "error";
        }
    } else {
        $feedbackMsg = "Missing item ID, Matric No, or login session. Please try again.";
        $feedbackType = "error";
    }
}

// Fetch all found / unclaimed / pending items
$searchQuery = trim($_GET['search'] ?? '');
try {
    if ($searchQuery !== '') {
        $stmt = $pdo->prepare("
            SELECT i.*, l.LocationName, l.Campus, c.CategoryName
            FROM item AS i
            LEFT JOIN location AS l ON i.LocationID = l.LocationID
            LEFT JOIN category AS c ON i.CategoryID = c.CategoryID
            WHERE LOWER(i.Status) IN ('found', 'unclaimed', 'pending')
              AND (i.ItemName LIKE ? OR l.LocationName LIKE ? OR i.Description LIKE ? OR c.CategoryName LIKE ?)
            ORDER BY i.ItemID ASC
        ");
        $like = "%$searchQuery%";
        $stmt->execute([$like, $like, $like, $like]);
    } else {
        $stmt = $pdo->query("
            SELECT i.*, l.LocationName, l.Campus, c.CategoryName
            FROM item AS i
            LEFT JOIN location AS l ON i.LocationID = l.LocationID
            LEFT JOIN category AS c ON i.CategoryID = c.CategoryID
            WHERE LOWER(i.Status) IN ('found', 'unclaimed', 'pending')
            ORDER BY i.ItemID ASC
        ");
    }
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $items = [];
    $feedbackMsg = "Database error: " . $e->getMessage();
    $feedbackType = "error";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Browse Found Items - IIUM Lost & Found</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="dashboard.css?v=2">
    <link rel="stylesheet" href="lost_items.css">
    <!-- <script src="browser_user.js" defer></script> -->
</head>
<body>

<nav class="navbar">
    <h1>IIUM Lost & Found</h1>
    <div class="nav-links">
        <a href="dashboard.php" class="nav-link">Dashboard</a>
        <a href="lost_items.php" class="nav-link">Lost Items</a>
        <a href="browser_user_page.php" class="nav-link active">Browse Found</a>
    </div>
    <div class="nav-right">
        <span>Welcome, <?php echo e($_SESSION['user_name']); ?></span>
        <a href="dashboard.php?logout=true" class="logout-btn">Logout</a>
    </div>
</nav>

<div class="page-wrapper">

    <div class="page-header">
        <h2>Found Items on Campus</h2>
    </div>

    <form method="GET" action="browser_user_page.php" class="lost-search">
        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#6b7a90" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="11" cy="11" r="7"></circle>
            <line x1="20" y1="20" x2="16.2" y2="16.2"></line>
        </svg>
        <input type="text" id="liveSearchInput" name="search" value="<?php echo e($searchQuery); ?>" placeholder="Search found items..." autocomplete="off">
    </form>

    <?php if ($feedbackMsg !== ''): ?>
        <div class="alert-banner <?php echo $feedbackType === 'success' ? 'alert-success' : 'alert-error'; ?>">
            <?php echo e($feedbackMsg); ?>
        </div>
    <?php endif; ?>

    <?php if (empty($items)): ?>
        <div class="empty-lost">No found items available.</div>
    <?php else: ?>
        <div class="lost-grid" id="cardsGrid">
            <?php foreach ($items as $item): ?>
                <div class="lost-card" data-search="<?php echo e(strtolower($item['ItemName'] . ' ' . ($item['LocationName'] ?? '') . ' ' . ($item['Description'] ?? '') . ' ' . ($item['CategoryName'] ?? ''))); ?>">
                    <div class="lost-image">
                        <?php if (!empty($item['ImagePath'])): ?>
                            <img src="<?php echo e($item['ImagePath']); ?>" alt="<?php echo e($item['ItemName']); ?>">
                        <?php elseif (!empty($item['image_url'])): ?>
                            <img src="<?php echo e($item['image_url']); ?>" alt="<?php echo e($item['ItemName']); ?>">
                        <?php else: ?>
                            No image
                        <?php endif; ?>
                    </div>
                    <div class="lost-info">
                        <span class="lost-badge"><?php echo e(strtoupper($item['Status'] ?? 'FOUND')); ?></span>
                        <h3 class="lost-name"><?php echo e($item['ItemName']); ?></h3>
                        <p class="lost-meta">📍 <?php echo e($item['LocationName'] ?? '-'); ?><?php echo !empty($item['Campus']) ? ' · ' . e($item['Campus']) : ''; ?></p>
                        <p class="lost-meta">🏷 <?php echo e($item['CategoryName'] ?? '-'); ?></p>
                        <p class="lost-desc"><?php echo e($item['Description'] ?? ''); ?></p>
                    </div>
                    <?php if (strtolower($item['Status']) !== 'claimed' && ($item['UserID'] ?? null) != $userID): ?>
                        <div class="lost-footer">
                            <button type="button" class="btn-found"
                                    onclick="openClaimModal(<?php echo (int)$item['ItemID']; ?>, '<?php echo e(addslashes($item['ItemName'])); ?>')">
                                Claim
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

</div>

<!-- Claim Request Modal -->
<div class="modal-overlay" id="claimModal" role="dialog" aria-modal="true" aria-labelledby="modalTitle" style="display:none;">
    <div class="modal-card">
        <h2 id="modalTitle">Claim Item</h2>
        <p class="modal-subtitle" id="modalItemName">Enter your details to request this item.</p>

        <form method="POST" action="browser_user_page.php">
            <input type="hidden" name="action" value="submit_claim">
            <input type="hidden" name="item_id" id="modalItemId" value="">

            <div class="form-group">
                <label for="matricNo">MATRIC NO</label>
                <input type="text" id="matricNo" name="matric_no" placeholder="e.g., A21EC0045" required style="width:100%; padding:10px 12px; border:1.5px solid #d4dce8; border-radius:10px; font-family:inherit; font-size:0.95rem; box-sizing:border-box;">
            </div>

            <div class="form-group">
                <label for="claimerName">FULL NAME</label>
                <input type="text" id="claimerName" name="claimer_name" placeholder="e.g., Ahmad Danial" required style="width:100%; padding:10px 12px; border:1.5px solid #d4dce8; border-radius:10px; font-family:inherit; font-size:0.95rem; box-sizing:border-box;">
            </div>

            <div class="form-group">
                <label for="remarks">REMARKS (optional)</label>
                <textarea id="remarks" name="remarks" rows="3" placeholder="Any additional information..."></textarea>
            </div>

            <div class="modal-actions">
                <button type="button" class="btn-cancel" onclick="closeClaimModal()">Cancel</button>
                <button type="submit" class="btn-submit">Submit Claim</button>
            </div>
        </form>
    </div>
</div>

<script>
function openClaimModal(itemId, itemName) {
    document.getElementById('modalItemId').value = itemId;
    document.getElementById('modalItemName').innerText = 'Enter your details to claim: ' + itemName;
    document.getElementById('claimModal').style.display = 'flex';
}
function closeClaimModal() {
    document.getElementById('claimModal').style.display = 'none';
}
</script>

<?php if (!empty($_SESSION['claim_submitted'])): ?>
    <?php unset($_SESSION['claim_submitted']); ?>
    <script>
        alert("Claim submitted successfully! Please note this is not an approval yet. Your claim is pending review by the admin.");
    </script>
<?php endif; ?>

</body>
</html>