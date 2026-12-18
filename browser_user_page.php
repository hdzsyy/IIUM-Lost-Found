<?php
/**
 * admin.php
 * BROWSER (admin) Page
 * Displays item details inside a color-coded card (Red/Green/Yellow)
 * and the "CLAIMED BY :" table with interactive ACCEPT / REJECT / PENDING status controls.
 * Also supports AJAX status updates and adding new items.
 */

require_once 'config.php';

/**
 * Helper: Recalculate an item's status based on its claims.
 * - If any claim is 'ACCEPT'  -> item status = 'claimed' (Green)
 * - Else if any is 'PENDING'  -> item status = 'pending' (Yellow)
 * - Else (none or all REJECT) -> item status = 'unclaimed' (Red)
 */
function syncItemStatus(PDO $pdo, int $itemId): string {
    $stmt = $pdo->prepare("SELECT status FROM claim WHERE item.ItemID = ?");
    $stmt->execute([$itemId]);
    $statuses = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $newItemStatus = 'unclaimed';
    if (in_array('APPROVED', $statuses, true)) {
        $newItemStatus = 'claimed';
    } elseif (in_array('PENDING', $statuses, true)) {
        $newItemStatus = 'pending';
    }

    $update = $pdo->prepare("UPDATE item SET status = ? WHERE id = ?");
    $update->execute([$newItemStatus, $itemId]);
    return $newItemStatus;
}

// ============================================================================
// 1. Handle AJAX Status Update (ACCEPT / REJECT / PENDING)
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_claim_status') {
    header('Content-Type: application/json');
    $claimId   = filter_input(INPUT_POST, 'claim_id', FILTER_VALIDATE_INT);
    $newStatus = $_POST['status'] ?? '';

    if (!$claimId || !in_array($newStatus, ['PENDING', 'APPROVED', 'REJECTED'], true)) {
        echo json_encode(['success' => false, 'message' => 'Invalid claim ID or status.']);
        exit;
    }

    try {
        $pdo->beginTransaction();

        // Find parent item_id
        $stmt = $pdo->prepare("SELECT ItemID FROM claim WHERE id = ?");
        $stmt->execute([$claimId]);
        $claim = $stmt->fetch();

        if (!$claim) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'Claim record not found.']);
            exit;
        }

        $itemId = (int)$claim['ItemID'];

        // Update claim status
        $upd = $pdo->prepare("UPDATE claim SET status = ? WHERE id = ?");
        $upd->execute([$newStatus, $claimId]);

        // Automatically sync the item's overall color/status
        $updatedItemStatus = syncItemStatus($pdo, $itemId);

        $pdo->commit();
        echo json_encode([
            'success' => true,
            'ItemID' => $itemId,
            'item_status' => $updatedItemStatus,
            'message' => "Claim status updated to $newStatus."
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
// 2. Handle Add New Item Form (POST)
// ============================================================================
$feedbackMsg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_item') {
    $itemName         = trim($_POST['ItemName'] ?? '');
    $location         = trim($_POST['LocationName'] ?? ''); // Changed from 'location' to 'LocationName' to match the form input name
    $specificLocation = trim($_POST['Campus'] ?? ''); // Changed from 'specific_location' to 'Campus' to match the form input name
    $description      = trim($_POST['description'] ?? '');
    $imageUrl         = trim($_POST['image_url'] ?? '');

    if ($itemName !== '' && $location !== '') {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO item (ItemName, LocationName, Campus, description, image_url, status) 
                VALUES (?, ?, ?, ?, ?, 'unclaimed')
            ");
            $stmt->execute([$itemName, $location, $specificLocation, $description, $imageUrl]);
            $feedbackMsg = "New item added successfully!";
        } catch (PDOException $e) {
            $feedbackMsg = "Error adding item.";
        }
    }
}

// ============================================================================
// 3. Fetch All Items & Their Claims
// ============================================================================
try {
    // Order pending items first so admin sees active requests immediately
    $itemsStmt = $pdo->query("
        SELECT * FROM item
        ORDER BY FIELD(status, 'pending', 'unclaimed', 'claimed'), id DESC
    ");
    $items = $itemsStmt->fetchAll();

    $claimsStmt = $pdo->query("SELECT * FROM claim ORDER BY id ASC");
    $allClaims = $claimsStmt->fetchAll();

    // Group claims by item_id
    $claimsByItem = [];
    foreach ($allClaims as $c) {
        $claimsByItem[$c['item_id']][] = $c;
    }
} catch (PDOException $e) {
    $items = [];
    $claimsByItem = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BROWSER (admin) - Lost & Found</title>
    <link rel="stylesheet" href="browser_user.css">
    <link rel="stylesheet" href="style.css"> 
    <link rel="stylesheet" href="dashboard.css?v=2"> 
    <script src="browser_user.js" defer></script>
</head>
<body>

    <nav class="navbar">
    <h1>IIUM Lost & Found</h1>
    <div class="nav-links">
        <a href="dashboard.php" class="nav-link active">Dashboard</a>
        <a href="browser_admin_page.php" class="nav-link">Browse Items</a>
    </div>
    <div class="nav-right">
        <span>Welcome, <?php echo $_SESSION['user_name']; ?></span>
        <a href="dashboard.php?logout=true" class="logout-btn">Logout</a>
    </div>
    </nav>

    <!-- Top Header 
    <header class="top-header">
        <h1>BROWSER (admin)</h1>
        <div class="header-actions">
            <button type="button" class="header-btn primary" onclick="openAddModal()">+ Add Item</button>
            <a href="user.php" class="header-btn">User View &rarr;</a>
        </div>
    </header>
    -->

    <!-- Main Container -->
    <main class="container">
        <!-- Search Bar -->
        <div class="search-wrapper">
            <div class="search-box">
                <svg viewBox="0 0 26 26" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="7"></circle>
                    <line x1="20" y1="20" x2="16.2" y2="16.2"></line>
                </svg>
                <input
                    type="text"
                    id="adminSearchInput"
                    placeholder="Search . . ."
                    autocomplete="off"
                >
            </div>
        </div>

        <?php if ($feedbackMsg !== ''): ?>
            <div style="background:#dcfce7;color:#166534;padding:12px 18px;border-radius:12px;margin-bottom:20px;font-weight:600;text-align:center;">
                <?= e($feedbackMsg) ?>
            </div>
        <?php endif; ?>

        <!-- Admin Item & Claims List -->
        <?php if (empty($items)): ?>
            <p style="text-align:center;color:#64748b;padding:40px 0;">No items in the system yet. Click "+ Add Item" to create one.</p>
        <?php else: ?>
            <?php foreach ($items as $item): ?>
                <?php
                    $itemClaims = $claimsByItem[$item['id']] ?? [];
                    $statusClass = 'status-unclaimed';
                    if ($item['status'] === 'claimed') {
                        $statusClass = 'status-claimed';
                    } elseif ($item['status'] === 'pending') {
                        $statusClass = 'status-pending';
                    }

                    // Build searchable text string (includes item info + all claimers)
                    $searchBlob = strtolower($item['ItemID'] . ' ' . $item['location'] . ' ' . $item['specific_location'] . ' ' . $item['description']);
                    foreach ($itemClaims as $c) {
                        $searchBlob .= ' ' . strtolower($c['matric_no'] . ' ' . $c['claimer_name']);
                    }
                ?>
                <section class="admin-item-block" data-search="<?= e($searchBlob) ?>">
                    <!-- Color-Coded Item Detail Card -->
                    <div class="detail-card <?= $statusClass ?>" id="item-card-<?= (int)$item['id'] ?>">
                        <div class="detail-image-frame">
                            <div class="detail-image-inner">
                                <?php if (!empty($item['image_url'])): ?>
                                    <img src="<?= e($item['image_url']) ?>" alt="<?= e($item['ItemID']) ?>">
                                <?php else: ?>
                                    <span>image</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="detail-info">
                            <div class="info-label">ITEM NAME :</div>
                            <div class="info-value"><?= e($item['ItemID']) ?></div>

                            <div class="info-label">LOCATION :</div>
                            <div class="info-value"><?= e($item['LocationID']) ?></div>

                            <div class="info-label">SPECIFIC LOCATION :</div>
                            <div class="info-value"><?= e($item['Campus'] ?: '-') ?></div>

                            <div class="info-label">DESCRIPTION :</div>
                            <div class="info-value"><?= e($item['description'] ?: '-') ?></div>
                        </div>
                    </div>

                    <!-- CLAIMED BY Table -->
                    <div class="claimed-by-title">CLAIMED BY :</div>
                    <div class="table-wrapper">
                        <table class="claims-table">
                            <thead>
                                <tr>
                                    <th class="col-no">NO.</th>
                                    <th class="col-matric">MATRIC NO</th>
                                    <th>NAME</th>
                                    <th class="col-status">STATUS</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($itemClaims)): ?>
                                    <tr>
                                        <td colspan="4" style="color:#6b7280;padding:18px;">No claim requests submitted for this item yet.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($itemClaims as $index => $claim): ?>
                                        <tr>
                                            <td class="col-no"><?= $index + 1 ?></td>
                                            <td class="col-matric"><?= e($claim['matric_no']) ?></td>
                                            <td class="col-name"><?= e($claim['claimer_name']) ?></td>
                                            <td class="col-status">
                                                <select
                                                    class="status-select"
                                                    aria-label="Update claim status"
                                                    onchange="updateClaimStatus(<?= (int)$claim['id'] ?>, this.value)"
                                                >
                                                    <option value="ACCEPT"  <?= $claim['status'] === 'Approved'  ? 'selected' : '' ?>>^ ACCEPT</option>
                                                    <option value="REJECT"  <?= $claim['status'] === 'REJECTED'  ? 'selected' : '' ?>>^ REJECT</option>
                                                    <option value="PENDING" <?= $claim['status'] === 'PENDING' ? 'selected' : '' ?>>^ PENDING</option>
                                                </select>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>

    <!-- Bottom-Right Legend -->
    <aside class="status-legend">
        <div>red - still not claim</div>
        <div>green - claimed</div>
        <div>yellow - pending request</div>
    </aside>

    <!-- Toast Notification -->
    <div class="toast" id="toastBox"></div>

    <!-- Add New Item Modal -->
    <div class="modal-overlay" id="addModal" role="dialog" aria-modal="true">
        <div class="modal-card">
            <h2>Add New Found Item</h2>
            <form method="POST" action="admin.php">
                <input type="hidden" name="action" value="add_item">

                <div class="form-group">
                    <label for="addItemName">ITEM NAME</label>
                    <input type="text" id="addItemName" name="item_name" required>
                </div>

                <div class="form-group">
                    <label for="addLocation">LOCATION</label>
                    <input type="text" id="addLocation" name="location" required>
                </div>

                <div class="form-group">
                    <label for="addSpecificLocation">SPECIFIC LOCATION</label>
                    <input type="text" id="addSpecificLocation" name="specific_location">
                </div>

                <div class="form-group">
                    <label for="addDescription">DESCRIPTION</label>
                    <textarea id="addDescription" name="description" rows="2"></textarea>
                </div>

                <div class="form-group">
                    <label for="addImageUrl">IMAGE URL (Optional)</label>
                    <input type="url" id="addImageUrl" name="image_url" placeholder="https://...">
                </div>

                <div class="modal-actions">
                    <button type="button" class="header-btn" onclick="closeAddModal()">Cancel</button>
                    <button type="submit" class="header-btn primary">Save Item</button>
                </div>
            </form>
        </div>
    </div>

    
</body>
</html>