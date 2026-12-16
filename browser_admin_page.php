<?php
/**
 * admin.php
 * BROWSER (admin) Page
 * Displays item details inside a color-coded card (Red/Green/Yellow)
 * and the "CLAIMED BY :" table with interactive ACCEPT / REJECT / PENDING status controls.
 * Also supports AJAX status updates and adding new items.
 */

require_once 'config.example.php';

/**
 * Helper: Recalculate an item's status based on its claims.
 * - If any claim is 'ACCEPT'  -> item status = 'claimed' (Green)
 * - Else if any is 'PENDING'  -> item status = 'pending' (Yellow)
 * - Else (none or all REJECT) -> item status = 'unclaimed' (Red)
 */
function syncItemStatus(PDO $pdo, int $itemId): string {
    $stmt = $pdo->prepare("SELECT status FROM claims WHERE item_id = ?");
    $stmt->execute([$itemId]);
    $statuses = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $newItemStatus = 'unclaimed';
    if (in_array('ACCEPT', $statuses, true)) {
        $newItemStatus = 'claimed';
    } elseif (in_array('PENDING', $statuses, true)) {
        $newItemStatus = 'pending';
    }

    $update = $pdo->prepare("UPDATE items SET status = ? WHERE id = ?");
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

    if (!$claimId || !in_array($newStatus, ['PENDING', 'ACCEPT', 'REJECT'], true)) {
        echo json_encode(['success' => false, 'message' => 'Invalid claim ID or status.']);
        exit;
    }

    try {
        $pdo->beginTransaction();

        // Find parent item_id
        $stmt = $pdo->prepare("SELECT item_id FROM claims WHERE id = ?");
        $stmt->execute([$claimId]);
        $claim = $stmt->fetch();

        if (!$claim) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'Claim record not found.']);
            exit;
        }

        $itemId = (int)$claim['item_id'];

        // Update claim status
        $upd = $pdo->prepare("UPDATE claims SET status = ? WHERE id = ?");
        $upd->execute([$newStatus, $claimId]);

        // Automatically sync the item's overall color/status
        $updatedItemStatus = syncItemStatus($pdo, $itemId);

        $pdo->commit();
        echo json_encode([
            'success' => true,
            'item_id' => $itemId,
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
    $itemName         = trim($_POST['item_name'] ?? '');
    $location         = trim($_POST['location'] ?? '');
    $specificLocation = trim($_POST['specific_location'] ?? '');
    $description      = trim($_POST['description'] ?? '');
    $imageUrl         = trim($_POST['image_url'] ?? '');

    if ($itemName !== '' && $location !== '') {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO items (item_name, location, specific_location, description, image_url, status)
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
        SELECT * FROM items
        ORDER BY FIELD(status, 'pending', 'unclaimed', 'claimed'), id DESC
    ");
    $items = $itemsStmt->fetchAll();

    $claimsStmt = $pdo->query("SELECT * FROM claims ORDER BY id ASC");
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
    <style>
        /* ====================================================================
           Design Tokens & Base Styling (Matches Admin Wireframe)
        ==================================================================== */
        :root {
            --header-bg: #c8d2dc;
            --search-bg: #c8d2dc;
            --card-red: #ff8e8e;
            --card-green: #a5e3a8;
            --card-yellow: #f2eba8;
            --table-green: #1fc772;
            --status-btn-bg: #d9d9d9;
            --img-frame: #c8d2dc;
            --img-placeholder: #e6e6e6;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #ffffff;
            color: #111111;
            min-height: 100vh;
            padding-bottom: 70px;
        }

        /* Top Header */
        .top-header {
            background-color: var(--header-bg);
            padding: 20px 24px;
            text-align: center;
            position: sticky;
            top: 0;
            z-index: 50;
            box-shadow: 0 2px 6px rgba(0,0,0,0.06);
        }

        .top-header h1 {
            font-size: 2.4rem;
            font-weight: 800;
            color: #000000;
        }

        .header-actions {
            position: absolute;
            right: 24px;
            top: 50%;
            transform: translateY(-50%);
            display: flex;
            gap: 10px;
        }

        .header-btn {
            background: rgba(255, 255, 255, 0.8);
            color: #111;
            text-decoration: none;
            padding: 8px 16px;
            border-radius: 999px;
            font-size: 0.85rem;
            font-weight: 600;
            border: 1px solid rgba(0, 0, 0, 0.15);
            cursor: pointer;
            transition: background 0.2s ease;
        }

        .header-btn:hover {
            background: #ffffff;
        }

        .header-btn.primary {
            background: #111111;
            color: #ffffff;
            border-color: #111111;
        }

        @media (max-width: 768px) {
            .header-actions {
                position: static;
                transform: none;
                justify-content: center;
                margin-top: 10px;
            }
        }

        /* Main Container */
        .container {
            width: 100%;
            max-width: 1020px;
            margin: 0 auto;
            padding: 24px 20px;
        }

        /* Search Bar */
        .search-wrapper {
            max-width: 820px;
            margin: 0 auto 28px;
        }

        .search-box {
            display: flex;
            align-items: center;
            background-color: var(--search-bg);
            border-radius: 999px;
            padding: 12px 24px;
            gap: 14px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.06);
        }

        .search-box svg {
            width: 26px;
            height: 26px;
            flex-shrink: 0;
        }

        .search-box input {
            width: 100%;
            border: none;
            background: transparent;
            font-size: 1.2rem;
            color: #111111;
            outline: none;
        }

        /* Admin Item Section Block */
        .admin-item-block {
            margin-bottom: 48px;
        }

        /* Horizontal Detail Card (Matches Admin Yellow/Red/Green Panel) */
        .detail-card {
            border-radius: 26px;
            padding: 24px 28px;
            display: flex;
            gap: 28px;
            align-items: center;
            margin-bottom: 18px;
            transition: background-color 0.3s ease;
        }

        .status-unclaimed { background-color: var(--card-red); }
        .status-claimed   { background-color: var(--card-green); }
        .status-pending   { background-color: var(--card-yellow); }

        @media (max-width: 680px) {
            .detail-card {
                flex-direction: column;
                align-items: stretch;
            }
        }

        .detail-image-frame {
            width: 170px;
            height: 170px;
            flex-shrink: 0;
            background-color: var(--img-frame);
            border-radius: 22px;
            padding: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .detail-image-inner {
            width: 100%;
            height: 100%;
            background-color: var(--img-placeholder);
            border-radius: 16px;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.9rem;
            color: #333;
        }

        .detail-image-inner img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        /* Detail Fields Grid */
        .detail-info {
            flex: 1;
            display: grid;
            grid-template-columns: 180px 1fr;
            row-gap: 10px;
            column-gap: 10px;
            font-size: 0.98rem;
            align-items: baseline;
        }

        @media (max-width: 500px) {
            .detail-info {
                grid-template-columns: 1fr;
            }
        }

        .info-label {
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        .info-value {
            border-bottom: 1.5px solid #222222;
            padding-bottom: 2px;
        }

        /* CLAIMED BY Section & Table */
        .claimed-by-title {
            font-size: 1.25rem;
            font-weight: 500;
            margin-bottom: 8px;
            letter-spacing: 0.5px;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        .claims-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 3px;
            background: #ffffff;
        }

        .claims-table th {
            background-color: var(--table-green);
            color: #000000;
            font-weight: 800;
            font-size: 1rem;
            padding: 14px 12px;
            border: 1.5px solid #333333;
            text-align: center;
        }

        .claims-table td {
            background-color: #ffffff;
            border: 1.5px solid #555555;
            padding: 12px 14px;
            text-align: center;
            font-size: 1rem;
            vertical-align: middle;
        }

        .col-no     { width: 70px; }
        .col-matric { width: 180px; }
        .col-name   { text-align: left !important; }
        .col-status { width: 240px; }

        /* Styled Status Dropdown (Matches "^ ACCEPT", "^ REJECT", "^ PENDING" pills) */
        .status-select {
            appearance: none;
            -webkit-appearance: none;
            background-color: var(--status-btn-bg);
            border: 1.5px solid #333333;
            border-radius: 10px;
            padding: 8px 20px;
            min-width: 165px;
            font-size: 0.92rem;
            font-weight: 700;
            color: #111111;
            text-align: center;
            text-align-last: center;
            cursor: pointer;
            transition: background-color 0.2s ease, transform 0.15s ease;
        }

        .status-select:hover {
            background-color: #c7c7c7;
        }

        .status-select:focus {
            outline: 2px solid #111111;
        }

        /* Bottom-Right Legend */
        .status-legend {
            position: fixed;
            bottom: 14px;
            right: 20px;
            background: rgba(255, 255, 255, 0.94);
            padding: 8px 14px;
            border-radius: 10px;
            font-size: 0.8rem;
            line-height: 1.45;
            text-align: right;
            color: #111111;
            border: 1px solid #e5e7eb;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
        }

        /* Toast Notification (Replaces alert()) */
        .toast {
            position: fixed;
            bottom: 20px;
            left: 24px;
            background: #111827;
            color: #ffffff;
            padding: 12px 20px;
            border-radius: 12px;
            font-size: 0.92rem;
            font-weight: 600;
            opacity: 0;
            transform: translateY(15px);
            pointer-events: none;
            transition: opacity 0.25s ease, transform 0.25s ease;
            z-index: 1100;
        }

        .toast.show {
            opacity: 1;
            transform: translateY(0);
        }

        /* Add Item Modal */
        .modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.45);
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
            z-index: 1000;
        }

        .modal-overlay.active {
            display: flex;
        }

        .modal-card {
            background: #ffffff;
            width: 100%;
            max-width: 480px;
            border-radius: 20px;
            padding: 26px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
        }

        .modal-card h2 {
            margin-bottom: 16px;
        }

        .form-group {
            margin-bottom: 12px;
        }

        .form-group label {
            display: block;
            font-size: 0.85rem;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 9px 12px;
            border: 1.5px solid #cbd5e1;
            border-radius: 10px;
            font-size: 0.95rem;
            font-family: inherit;
        }

        .modal-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 18px;
        }
    </style>
</head>
<body>

    <!-- Top Header -->
    <header class="top-header">
        <h1>BROWSER (admin)</h1>
        <div class="header-actions">
            <button type="button" class="header-btn primary" onclick="openAddModal()">+ Add Item</button>
            <a href="user.php" class="header-btn">User View &rarr;</a>
        </div>
    </header>

    <!-- Main Container -->
    <main class="container">
        <!-- Search Bar -->
        <div class="search-wrapper">
            <div class="search-box">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">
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
                    $searchBlob = strtolower($item['item_name'] . ' ' . $item['location'] . ' ' . $item['specific_location'] . ' ' . $item['description']);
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
                                    <img src="<?= e($item['image_url']) ?>" alt="<?= e($item['item_name']) ?>">
                                <?php else: ?>
                                    <span>image</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="detail-info">
                            <div class="info-label">ITEM NAME :</div>
                            <div class="info-value"><?= e($item['item_name']) ?></div>

                            <div class="info-label">LOCATION :</div>
                            <div class="info-value"><?= e($item['location']) ?></div>

                            <div class="info-label">SPECIFIC LOCATION :</div>
                            <div class="info-value"><?= e($item['specific_location'] ?: '-') ?></div>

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
                                                    <option value="ACCEPT"  <?= $claim['status'] === 'ACCEPT'  ? 'selected' : '' ?>>^ ACCEPT</option>
                                                    <option value="REJECT"  <?= $claim['status'] === 'REJECT'  ? 'selected' : '' ?>>^ REJECT</option>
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

    <!-- JavaScript for Live Search, AJAX Status Update & Modal -->
    <script>
        // Live search across items and claimer names/matric numbers
        const adminSearchInput = document.getElementById('adminSearchInput');
        const itemBlocks = document.querySelectorAll('.admin-item-block');

        adminSearchInput.addEventListener('input', function () {
            const term = this.value.trim().toLowerCase();
            itemBlocks.forEach(block => {
                const haystack = block.getAttribute('data-search') || '';
                block.style.display = haystack.includes(term) ? 'block' : 'none';
            });
        });

        // Show non-blocking toast notification
        let toastTimer = null;
        function showToast(message) {
            const toast = document.getElementById('toastBox');
            toast.textContent = message;
            toast.classList.add('show');
            clearTimeout(toastTimer);
            toastTimer = setTimeout(() => {
                toast.classList.remove('show');
            }, 3000);
        }

        // AJAX Status Update for ACCEPT / REJECT / PENDING
        async function updateClaimStatus(claimId, newStatus) {
            try {
                const formData = new FormData();
                formData.append('action', 'update_claim_status');
                formData.append('claim_id', claimId);
                formData.append('status', newStatus);

                const response = await fetch('admin.php', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (result.success) {
                    // Dynamically update the parent item card color (red / yellow / green)
                    const card = document.getElementById('item-card-' + result.item_id);
                    if (card) {
                        card.classList.remove('status-unclaimed', 'status-pending', 'status-claimed');
                        card.classList.add('status-' + result.item_status);
                    }
                    showToast(result.message);
                } else {
                    showToast(result.message || 'Failed to update status.');
                }
            } catch (err) {
                showToast('Network error while saving status.');
            }
        }

        // Add Item Modal controls
        const addModal = document.getElementById('addModal');
        function openAddModal() {
            addModal.classList.add('active');
            document.getElementById('addItemName').focus();
        }
        function closeAddModal() {
            addModal.classList.remove('active');
        }
        addModal.addEventListener('click', function (e) {
            if (e.target === addModal) {
                closeAddModal();
            }
        });
    </script>
</body>
</html>