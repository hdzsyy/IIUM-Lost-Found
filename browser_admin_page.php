<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();
require_once 'config.php';

if (!function_exists('e')) {
    function e($s) {
        return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
    }
}

// Security: only Admin can access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Admin') {
    header("Location: index.php");
    exit();
}

// Sync item.Status using ONLY values allowed in SQL ENUM('Lost','Found','Claimed','Returned')
function syncItemStatus(PDO $pdo, int $itemId): string {
    $stmt = $pdo->prepare("SELECT ClaimStatus FROM claim WHERE ItemID = ?");
    $stmt->execute([$itemId]);
    $statuses = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $newItemStatus = 'Found';
    if (in_array('Approved', $statuses, true)) {
        $newItemStatus = 'Claimed';
    }

    $update = $pdo->prepare("UPDATE item SET Status = ? WHERE ItemID = ?");
    $update->execute([$newItemStatus, $itemId]);
    return $newItemStatus;
}

// ============================================================================
// 1. Handle AJAX Status Update (Pending / Approved / Rejected)
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_claim_status') {
    header('Content-Type: application/json');
    $claimId   = filter_input(INPUT_POST, 'ClaimID', FILTER_VALIDATE_INT);
    $rawStatus = ucfirst(strtolower(trim($_POST['ClaimStatus'] ?? '')));

    if (!$claimId || !in_array($rawStatus, ['Pending', 'Approved', 'Rejected'], true)) {
        echo json_encode(['success' => false, 'message' => 'Invalid claim ID or status.']);
        exit;
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT ItemID FROM claim WHERE ClaimID = ?");
        $stmt->execute([$claimId]);
        $claim = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$claim) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'Claim record not found.']);
            exit;
        }

        $itemId = (int)$claim['ItemID'];

        $upd = $pdo->prepare("UPDATE claim SET ClaimStatus = ? WHERE ClaimID = ?");
        $upd->execute([$rawStatus, $claimId]);

        $updatedItemStatus = syncItemStatus($pdo, $itemId);

        $pdo->commit();
        echo json_encode([
            'success' => true,
            'ItemID'  => $itemId,
            'Status'  => strtolower($updatedItemStatus), // 'found' or 'claimed' for CSS class
            //'message' => "Claim status updated to $rawStatus."
        ]);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode(['success' => false, 'message' => 'Database error while updating status.']);
    }
    exit;
}

// ============================================================================
// 2. Handle Add New Item Form (POST) - Matches SQL columns & NOT NULL rules
// ============================================================================
$feedbackMsg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_item') {
    $userId      = (int)$_SESSION['user_id'];
    $itemName    = trim($_POST['item_name'] ?? '');
    $locationId  = filter_input(INPUT_POST, 'location', FILTER_VALIDATE_INT);
    $categoryId  = filter_input(INPUT_POST, 'category', FILTER_VALIDATE_INT) ?: 7; // 7 = 'Other'
    $description = trim($_POST['description'] ?? '');
    $imagePath   = trim($_POST['image_url'] ?? '') ?: null;

    if ($itemName !== '' && $locationId) {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO item (UserID, ItemName, Description, Status, DateFound, CategoryID, LocationID, ImagePath)
                VALUES (?, ?, ?, 'Found', CURDATE(), ?, ?, ?)
            ");
            $stmt->execute([$userId, $itemName, $description, $categoryId, $locationId, $imagePath]);
            $feedbackMsg = "New item added successfully!";
        } catch (PDOException $e) {
            $feedbackMsg = "Error adding item: " . $e->getMessage();
        }
    } else {
        $feedbackMsg = "Please provide an item name and a valid location.";
    }
}

// ============================================================================
// 3. Fetch All Found / Claimed Items & Their Claims
// ============================================================================
try {
    $itemsStmt = $pdo->query("
        SELECT i.*, l.LocationName, l.Campus, c.CategoryName
        FROM item i
        LEFT JOIN location l ON i.LocationID = l.LocationID
        LEFT JOIN category c ON i.CategoryID = c.CategoryID
        WHERE i.Status IN ('Found', 'Claimed')
        ORDER BY FIELD(i.Status, 'Found', 'Claimed'), i.ItemID DESC
    ");
    $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

    $claimsStmt = $pdo->query("
        SELECT c.ClaimID, c.ItemID, c.ClaimStatus, c.Remarks, u.MatricNo, u.Name
        FROM claim c
        LEFT JOIN user u ON c.UserID = u.UserID
        ORDER BY c.ClaimID ASC
    ");
    $allClaims = $claimsStmt->fetchAll(PDO::FETCH_ASSOC);

    $claimsByItem = [];
    foreach ($allClaims as $c) {
        $claimsByItem[$c['ItemID']][] = $c;
    }
} catch (PDOException $e) {
    $items = [];
    $claimsByItem = [];
    $feedbackMsg = "Database error: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Browse Items & Claims</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="dashboard.css?v=2">
    <link rel="stylesheet" href="lost_items.css">
    <link rel="stylesheet" href="browser_admin.css">
    <script src="browser_admin.js" defer></script>
</head>
<body>

<nav class="navbar">
    <h1>IIUM Lost & Found</h1>
    <div class="nav-links">
        <a href="admin_dashboard.php" class="nav-link">Dashboard</a>
        <a href="browser_admin_page.php" class="nav-link active">Admin Panel</a>
    </div>
    <div class="nav-right">
        <span>Welcome, <?php echo e($_SESSION['user_name'] ?? 'Admin'); ?></span>
        <a href="admin_dashboard.php?logout=true" class="logout-btn">Logout</a>
    </div>
</nav>

<div class="page-wrapper">

    <!-- Search Bar -->
    <div class="lost-search">
        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#6b7a90" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="11" cy="11" r="7"></circle>
            <line x1="20" y1="20" x2="16.2" y2="16.2"></line>
        </svg>
        <input type="text" id="adminSearchInput" placeholder="Search by item name, location, matric no, or claimer name..." autocomplete="off">
    </div>

    <?php if ($feedbackMsg !== ''): ?>
        <div class="alert-banner alert-success"><?php echo e($feedbackMsg); ?></div>
    <?php endif; ?>

    <?php if (empty($items)): ?>
        <div class="empty-lost">No found items in the system yet.</div>
    <?php else: ?>
        <div class="lost-grid" id="adminCardsGrid">
            <?php foreach ($items as $item): ?>
                <?php
                    $itemId     = (int)$item['ItemID'];
                    $itemClaims = $claimsByItem[$itemId] ?? [];
                    $claimCount = count($itemClaims);
                    $statusRaw  = strtolower($item['Status'] ?? 'found');

                    $statusClass = ($statusRaw === 'claimed') ? 'status-claimed' : 'status-unclaimed';
                    $imgSrc      = $item['ImagePath'] ?? '';

                    // Searchable text (item + claimers)
                    $searchBlob = strtolower(
                        $item['ItemName'] . ' ' .
                        ($item['LocationName'] ?? '') . ' ' .
                        ($item['CategoryName'] ?? '') . ' ' .
                        ($item['Description'] ?? '')
                    );
                    foreach ($itemClaims as $c) {
                        $searchBlob .= ' ' . strtolower(($c['MatricNo'] ?? '') . ' ' . ($c['Name'] ?? ''));
                    }

                    // Pack item + claims JSON for the detail modal
                    $modalPayload = [
                        'ItemID'       => $itemId,
                        'ItemName'     => $item['ItemName'],
                        'LocationName' => $item['LocationName'] ?? '-',
                        'Campus'       => $item['Campus'] ?? '',
                        'CategoryName' => $item['CategoryName'] ?? '-',
                        'Description'  => $item['Description'] ?? '-',
                        'Status'       => strtoupper($statusRaw),
                        'statusClass'  => $statusClass,
                        'image'        => $imgSrc,
                        'claims'       => $itemClaims,
                    ];
                ?>
                <div
                    class="lost-card admin-card"
                    data-search="<?php echo e($searchBlob); ?>"
                    data-item-id="<?php echo $itemId; ?>"
                    onclick='openDetailModal(<?php echo htmlspecialchars(json_encode($modalPayload), ENT_QUOTES, "UTF-8"); ?>)'
                >
                    <div class="lost-image">
                        <?php if ($imgSrc !== ''): ?>
                            <img src="<?php echo e($imgSrc); ?>" alt="<?php echo e($item['ItemName']); ?>">
                        <?php else: ?>
                            No image
                        <?php endif; ?>
                    </div>
                    <div class="lost-info">
                        <span class="status-badge <?php echo $statusClass; ?>" id="badge-<?php echo $itemId; ?>">
                            <?php echo e(strtoupper($statusRaw)); ?>
                        </span>
                        <h3 class="lost-name"><?php echo e($item['ItemName']); ?></h3>
                        <p class="lost-meta">📍 <?php echo e($item['LocationName'] ?? '-'); ?><?php echo !empty($item['Campus']) ? ' · ' . e($item['Campus']) : ''; ?></p>
                        <p class="lost-meta">🏷 <?php echo e($item['CategoryName'] ?? '-'); ?></p>
                        <p class="lost-desc"><?php echo e($item['Description'] ?? ''); ?></p>
                        <span class="claim-count-pill <?php echo $claimCount > 0 ? 'has-claims' : ''; ?>">
                            <?php echo $claimCount === 0 ? 'No claims yet' : ($claimCount . ' Claim Request' . ($claimCount > 1 ? 's' : '')); ?>
                        </span>
                    </div>

                    <div class="lost-footer">
                        <button type="button" class="btn-found">View Details & Claims</button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Item Detail & Claims Modal -->
<div class="modal-overlay" id="detailModal" style="display:none;">
    <div class="modal-card detail-modal-card">
        <div class="detail-modal-header">
            <div class="detail-modal-img" id="dmImage">No image</div>
            <div class="detail-modal-meta">
                <span class="status-badge" id="dmBadge"></span> 
                <h2 id="dmTitle"></h2>
                <p id="dmLocation"></p>
                <p id="dmCategory"></p>
                <p id="dmDescription"></p>
            </div>
        </div>

        <div class="claimed-by-title">CLAIMED BY :</div>
        <div class="table-wrapper">
            <table class="claims-table">
                <thead>
                    <tr>
                        <th class="col-no">NO.</th>
                        <th class="col-matric">MATRIC NO</th>
                        <th>NAME</th>
                        <th class="col-remarks">REMARKS</th>
                        <th class="col-status">STATUS</th>
                    </tr>
                </thead>
                <tbody id="dmClaimsBody"></tbody>
            </table>
        </div>

        <div class="modal-actions">
            <button type="button" class="btn-cancel" onclick="closeDetailModal()">Close</button>
        </div>
    </div>
</div>

<div class="toast" id="toastBox"></div>

</body>
</html>