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
if(!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Admin') { // change 'Staff' to 'Admin'
    header("Location: index.php");
    exit();
}

function syncItemStatus(PDO $pdo, int $itemId): string {
    $stmt = $pdo->prepare("SELECT ClaimStatus FROM claim WHERE ItemID = ?");
    $stmt->execute([$itemId]);
    $statuses = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $newItemStatus = 'Found'; // Default status if no claims exist
    if (in_array('APPROVED', $statuses, true)) {
        $newItemStatus = 'claimed';
    } elseif (in_array('PENDING', $statuses, true)) {
        $newItemStatus = 'pending';
    }

    $update = $pdo->prepare("UPDATE item SET Status = ? WHERE ItemID = ?");
    $update->execute([$newItemStatus, $itemId]);
    return $newItemStatus;
}

// ============================================================================
// 1. Handle AJAX Status Update (PENDING / APPROVED / REJECTED)
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_claim_status') {
    header('Content-Type: application/json');
    $claimId   = filter_input(INPUT_POST, 'ClaimID', FILTER_VALIDATE_INT);
    $newStatus = $_POST['ClaimStatus'] ?? '';

    if (!$claimId || !in_array($newStatus, ['PENDING', 'APPROVED', 'REJECTED'], true)) {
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
        $upd->execute([$newStatus, $claimId]);

        $updatedItemStatus = syncItemStatus($pdo, $itemId);

        $pdo->commit();
        echo json_encode([
            'success' => true,
            'ItemID'  => $itemId,
            'Status'  => $updatedItemStatus,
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
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_item') {
    $itemName    = trim($_POST['item_name'] ?? '');
    $location    = trim($_POST['location'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $imageUrl    = trim($_POST['image_url'] ?? '');

    if ($itemName !== '' && $location !== '') {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO item (ItemName, LocationId, Description, image_url, Status)
                VALUES (?, ?, ?, ?, 'unclaimed')
            ");
            $stmt->execute([$itemName, $location, $description, $imageUrl]);
            $feedbackMsg = "New item added successfully!";
        } catch (PDOException $e) {
            $feedbackMsg = "Error adding item: " . $e->getMessage();
        }
    }
}

// ============================================================================
// 3. Fetch All Items & Their Claims
// ============================================================================
try {
    $itemsStmt = $pdo->query("
        SELECT i.*, l.LocationName, l.Campus, c.CategoryName
        FROM item i
        LEFT JOIN location l ON i.LocationId = l.LocationId
        LEFT JOIN category c ON i.CategoryID = c.CategoryID
        WHERE LOWER(i.Status) IN ('found', 'unclaimed', 'pending')
        ORDER BY FIELD(i.Status, 'pending', 'unclaimed', 'claimed'), i.ItemID DESC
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
    <style>
        /* Compact white admin card adjustments */
        .admin-card {
            cursor: pointer;
            position: relative;
        }
        .claim-count-pill {
            display: inline-block;
            font-size: 0.78rem;
            font-weight: 600;
            color: #4b5563;
            background: #f1f5f9;
            padding: 4px 10px;
            border-radius: 999px;
            margin-top: 4px;
        }
        .claim-count-pill.has-claims {
            background: #e0e7ff;
            color: #3730a3;
        }
        /*.status-badge.status-unclaimed { background: #ffe5e5; color: #d92d20; }
        .status-badge.status-pending   { background: #fff8db; color: #a37f00; }
        .status-badge.status-claimed   { background: #dcfce7; color: #166534; }

        /* Wide Detail Modal */
        .detail-modal-card {
            max-width: 780px;
            width: 94%;
            max-height: 90vh;
            overflow-y: auto;
        }
        .detail-modal-header {
            display: flex;
            gap: 20px;
            align-items: flex-start;
            margin-bottom: 22px;
        }
        .detail-modal-img {
            width: 150px;
            height: 115px;
            border-radius: 12px;
            background: #e6ecf5;
            overflow: hidden;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #e2e2e2;
            font-size: 0.85rem;
        }
        .detail-modal-img img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .detail-modal-meta h2 {
            margin: 6px 0 6px;
            font-size: 1.25rem;
            color: #2c3e50;
        }
        .detail-modal-meta p {
            margin: 3px 0;
            font-size: 0.9rem;
            color: #4b5563;
        }
        .admin-page-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        .admin-page-top h2 {
            margin: 0;
            color: #e2e2e2;
            font-size: 26px;
        }
        @media (max-width: 600px) {
            .detail-modal-header {
                flex-direction: column;
            }
            .detail-modal-img {
                width: 100%;
                height: 180px;
            }
        }
    </style>
</head>
<body>

<nav class="navbar">
    <h1>IIUM Lost & Found</h1>
    <div class="nav-links">
        <a href="admin_dashboard.php" class="nav-link">Dashboard</a>
        <!--<a href="lost_items.php" class="nav-link">Lost Items</a>
        <a href="browser_user_page.php" class="nav-link">Browse Found</a>-->
        <a href="browser_admin_page.php" class="nav-link active">Admin Panel</a>
    </div>
    <div class="nav-right">
        <span>Welcome, <?php echo e($_SESSION['user_name'] ?? 'Admin'); ?></span>
        <a href="admin_dashboard.php?logout=true" class="logout-btn">Logout</a>
    </div>
</nav>

<div class="page-wrapper">

    <!--<div class="admin-page-top">
        <h2>Manage Items & Claims</h2>
        <button type="button" class="btn-submit" onclick="openAddModal()">+ Add Item</button>
    </div>-->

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
        <div class="empty-lost">No items in the system yet. Click "+ Add Item" to create one.</div>
    <?php else: ?>
        <div class="lost-grid" id="adminCardsGrid">
            <?php foreach ($items as $item): ?>
                <?php
                    $itemId     = (int)$item['ItemID'];
                    $itemClaims = $claimsByItem[$itemId] ?? [];
                    $claimCount = count($itemClaims);
                    $statusRaw  = strtolower($item['Status'] ?? 'unclaimed');

                    $statusClass = 'status-unclaimed';
                    if ($statusRaw === 'claimed') {
                        $statusClass = 'status-claimed';
                    } elseif ($statusRaw === 'pending') {
                        $statusClass = 'status-pending';
                    }

                    $imgSrc = !empty($item['ImagePath']) ? $item['ImagePath'] : ($item['image_url'] ?? '');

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

<!-- Add New Item Modal -->
<div class="modal-overlay" id="addModal" style="display:none;">
    <div class="modal-card">
        <h2>Add New Found Item</h2>
        <form method="POST" action="browser_admin_page.php">
            <input type="hidden" name="action" value="add_item">

            <div class="form-group">
                <label for="addItemName">ITEM NAME</label>
                <input type="text" id="addItemName" name="item_name" required>
            </div>

            <div class="form-group">
                <label for="addLocation">LOCATION ID</label>
                <input type="text" id="addLocation" name="location" required>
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
                <button type="button" class="btn-cancel" onclick="closeAddModal()">Cancel</button>
                <button type="submit" class="btn-submit">Save Item</button>
            </div>
        </form>
    </div>
</div>

<div class="toast" id="toastBox"></div>

<script>
const detailModal = document.getElementById('detailModal');
const addModal    = document.getElementById('addModal');
const toastBox    = document.getElementById('toastBox');

function showToast(msg) {
    toastBox.textContent = msg;
    toastBox.classList.add('show');
    setTimeout(() => toastBox.classList.remove('show'), 2800);
}

function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str ?? '';
    return div.innerHTML;
}

let activeItemData = null; // keeps track of the currently opened item

function openDetailModal(item) {
    activeItemData = item;

    const imgBox = document.getElementById('dmImage');
    if (item.image) {
        imgBox.innerHTML = `<img src="${escapeHtml(item.image)}" alt="${escapeHtml(item.ItemName)}">`;
    } else {
        imgBox.textContent = 'No image';
    }

    const badge = document.getElementById('dmBadge');
    badge.textContent = item.Status;
    badge.className = 'status-badge ' + item.statusClass;

    document.getElementById('dmTitle').textContent = item.ItemName;
    document.getElementById('dmLocation').textContent = '📍 ' + item.LocationName + (item.Campus ? ' · ' + item.Campus : '');
    document.getElementById('dmCategory').textContent = '🏷 ' + item.CategoryName;
    document.getElementById('dmDescription').textContent = item.Description || '-';

    const tbody = document.getElementById('dmClaimsBody');
    if (!item.claims || item.claims.length === 0) {
        tbody.innerHTML = `<tr><td colspan="4" style="color:#6b7280;padding:18px;">No claim requests submitted for this item yet.</td></tr>`;
    } else {
        tbody.innerHTML = item.claims.map((c, idx) => `
            <tr>
                <td class="col-no">${idx + 1}</td>
                <td class="col-matric">${escapeHtml(c.MatricNo || '-')}</td>
                <td class="col-name">${escapeHtml(c.Name || '-')}</td>
                <td class="col-status">
                    <select class="status-select" onchange="updateClaimStatus(${Number(c.ClaimID)}, this.value)">
                        <option value="PENDING"  ${c.ClaimStatus === 'PENDING'  ? 'selected' : ''}>PENDING</option>
                        <option value="APPROVED" ${c.ClaimStatus === 'APPROVED' ? 'selected' : ''}>APPROVED</option>
                        <option value="REJECTED" ${c.ClaimStatus === 'REJECTED' ? 'selected' : ''}>REJECTED</option>
                    </select>
                </td>
            </tr>
        `).join('');
    }

    detailModal.style.display = 'flex';
}

function updateClaimStatus(claimId, newStatus) {
    const formData = new FormData();
    formData.append('action', 'update_claim_status');
    formData.append('ClaimID', claimId);
    formData.append('ClaimStatus', newStatus);

    fetch('browser_admin.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            showToast(data.message);

            // Update the claim status in memory so reopening the modal remembers it
            if (activeItemData && activeItemData.claims) {
                const targetClaim = activeItemData.claims.find(c => Number(c.ClaimID) === Number(claimId));
                if (targetClaim) {
                    targetClaim.ClaimStatus = newStatus;
                }
                activeItemData.Status = data.Status.toUpperCase();
                activeItemData.statusClass = 'status-' + data.Status;
            }

            // Update the card badge and modal badge
            const cardBadge = document.getElementById('badge-' + data.ItemID);
            const modalBadge = document.getElementById('dmBadge');
            const newClass = 'status-badge status-' + data.Status;
            if (cardBadge) {
                cardBadge.textContent = data.Status.toUpperCase();
                cardBadge.className = newClass;
            }
            if (modalBadge) {
                modalBadge.textContent = data.Status.toUpperCase();
                modalBadge.className = newClass;
            }

            // Keep the card's onclick payload in sync even after closing the modal
            const cardEl = document.querySelector(`.admin-card[data-item-id="${data.ItemID}"]`);
            if (cardEl && activeItemData) {
                cardEl.onclick = () => openDetailModal(activeItemData);
            }
        } else {
            showToast(data.message || 'Update failed.');
        }
    })
    .catch(() => showToast('Network error while updating claim status.'));
}

    detailModal.style.display = 'flex';
}

function closeDetailModal() {
    detailModal.style.display = 'none';
}

function openAddModal() {
    addModal.style.display = 'flex';
}

function closeAddModal() {
    addModal.style.display = 'none';
}

// Close modals when clicking outside
detailModal.addEventListener('click', (e) => { if (e.target === detailModal) closeDetailModal(); });
addModal.addEventListener('click', (e) => { if (e.target === addModal) closeAddModal(); });

// AJAX Claim Status Update
function updateClaimStatus(claimId, newStatus) {
    const formData = new FormData();
    formData.append('action', 'update_claim_status');
    formData.append('ClaimID', claimId);
    formData.append('ClaimStatus', newStatus);

    fetch('browser_admin_page.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            showToast(data.message);
            // Update the claim status in memory so reopening the modal remembers it
            if (activeItemData && activeItemData.claims) {
                const targetClaim = activeItemData.claims.find(c => Number(c.ClaimID) === Number(claimId));
                if (targetClaim) {
                    targetClaim.ClaimStatus = newStatus;
                }
                activeItemData.Status = data.Status.toUpperCase();
                activeItemData.statusClass = 'status-' + data.Status;
            }
            // Update the card badge and modal badge
            const cardBadge = document.getElementById('badge-' + data.ItemID);
            const modalBadge = document.getElementById('dmBadge');
            const newClass = 'status-badge status-' + data.Status;
            if (cardBadge) {
                cardBadge.textContent = data.Status.toUpperCase();
                cardBadge.className = newClass;
            }
            if (modalBadge) {
                modalBadge.textContent = data.Status.toUpperCase();
                modalBadge.className = newClass;
            }

            // Keep the card's onclick payload in sync even after closing the modal
            const cardEl = document.querySelector(`.admin-card[data-item-id="${data.ItemID}"]`);
            if (cardEl && activeItemData) {
                cardEl.onclick = () => openDetailModal(activeItemData);
            }
        } else {
            showToast(data.message || 'Update failed.');
        }
    })
    .catch(() => showToast('Network error while updating claim status.'));
}

// Live Search Filter
document.getElementById('adminSearchInput').addEventListener('input', function () {
    const q = this.value.toLowerCase().trim();
    document.querySelectorAll('#adminCardsGrid .admin-card').forEach(card => {
        const text = card.getAttribute('data-search') || '';
        card.style.display = text.includes(q) ? '' : 'none';
    });
});
</script>

</body>
</html>