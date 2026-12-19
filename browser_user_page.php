<?php
/**
 * user.php
 * BROWSER (user) Page
 * Displays all lost/found items in color-coded cards (Red, Green, Yellow),
 * provides live search, and allows users to submit claim requests.
 */

/* // to show page is running or not
ini_set('display_errors', 1);
error_reporting(E_ALL);
echo "PHP IS RUNNING! ";


require_once 'config.php';

$feedbackMsg = '';
$feedbackType = '';

// Handle Claim Form Submission (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_claim') {
    $itemId      = filter_input(INPUT_POST, 'itemID', FILTER_VALIDATE_INT);
    $matricNo    = trim($_POST['matricNo'] ?? '');
    $claimerName = trim($_POST['UserID'] ?? ''); // dunno either need or not // change from ClaimerName to UserID

    if ($itemId && $matricNo !== '' && $claimerName !== '') {
        try {
            $pdo->beginTransaction();

            // Verify item exists and is not already claimed
            $checkStmt = $pdo->prepare("SELECT status FROM item WHERE ItemID = ?");
            $checkStmt->execute([$itemId]);
            $item = $checkStmt->fetch();

            if ($item && $item['status'] !== 'claimed') {
                // Insert new pending claim
                $insertStmt = $pdo->prepare("
                    INSERT INTO claim (ItemID, UserID, ClaimStatus)
                    VALUES (?, ?, 'PENDING')
                ");
                if ($insertStmt->execute([$itemId, $userId])) {
                // 2. Save or update matricNo in the user table
                $updateUserStmt = $pdo->prepare("
                UPDATE user 
                SET matricNo = ? 
                WHERE UserID = ?
                ");
                $updateUserStmt->execute([$matricNo, $userId]);
                $_SESSION['claim_submitted'] = true;
                header('Location: browser_user_page.php'); 
                exit;
                }

                // Update item status to 'pending' (Yellow) if it was 'unclaimed' (Red)
                if ($item['status'] === 'unclaimed') {
                    $updateStmt = $pdo->prepare("UPDATE item SET status = 'pending' WHERE ItemID = ?");
                    $updateStmt->execute([$itemId]);
                }

                $pdo->commit();
                $feedbackMsg = "Claim request submitted successfully! Status is now pending admin review.";
                $feedbackType = "success";
            } else {
                $pdo->rollBack();
                $feedbackMsg = "This item has already been claimed or does not exist.";
                $feedbackType = "error";
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $feedbackMsg = "Failed to submit claim request. Please try again.";
            $feedbackType = "error";
        }
    } else {
        $feedbackMsg = "Please fill in both your Matric No and Full Name.";
        $feedbackType = "error";
    }
}

// Fetch all items (supports optional PHP search query as well as live JS search)
$searchQuery = trim($_GET['search'] ?? '');
try {
    if ($searchQuery !== '') {
        $stmt = $pdo->prepare("
            SELECT i.*, l.LocationName FROM item i
            LEFT JOIN location AS l ON i.LocationID = l.LocationID
            WHERE i.ItemName LIKE ? OR l.LocationName LIKE ? OR i.Description LIKE ?
            ORDER BY i.ItemID ASC
        ");
        $like = "%$searchQuery%";
        $stmt->execute([$like, $like, $like]);
    } else {
        $stmt = $pdo->query("SELECT i.*, l.LocationName
                            FROM item AS i
                            LEFT JOIN location AS l ON i.LocationID = l.LocationID
                            ORDER BY i.ItemID ASC");
    }
    $items = $stmt->fetchAll();
} catch (PDOException $e) {
    $items = [];
    $feedbackMsg = "Database error: " . $e->getMessage(); // temporarily show real error
    $feedbackType = "error";
}
?>

<?php
// Ensure session_start() and your database connection ($pdo) are already loaded above this

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_claim'])) {
    $itemId   = $_POST['item_id'] ?? null;
    $matricNo = trim($_POST['matricNo'] ?? '');
    $userId   = $_SESSION['user_id'] ?? $_SESSION['UserID'] ?? null; // match your login session key

    if ($itemId && $userId) {
        // 1. Fetch the item to check its status
        $stmt = $pdo->prepare("SELECT * FROM item WHERE ItemID = ?");
        $stmt->execute([$itemId]);
        $item = $stmt->fetch(PDO::FETCH_ASSOC);

        // 2. Check if item exists and isn't already claimed
        $status = strtolower($item['status'] ?? $item['Status'] ?? '');
        if ($item && $status !== 'claimed') {
            // 3. Insert new pending claim into `claim` table
            $insertStmt = $pdo->prepare("
                INSERT INTO claim (ItemID, UserID, ClaimStatus)
                VALUES (?, ?, 'PENDING')
            ");

            if ($insertStmt->execute([$itemId, $userId])) {
                // 4. Save matricNo into `user` table (if provided)
                if (!empty($matricNo)) {
                    $updateUserStmt = $pdo->prepare("
                        UPDATE user 
                        SET matricNo = ? 
                        WHERE UserID = ?
                    ");
                    $updateUserStmt->execute([$matricNo, $userId]);
                }

                // 5. Set flash flag and redirect back to avoid duplicate resubmit on refresh
                $_SESSION['claim_submitted'] = true;
                header('Location: browser_user_page.php');
                exit;
            }
        }
    }
}
*/

require_once 'config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$feedbackMsg = '';
$feedbackType = '';

// Handle Claim Form Submission (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_claim') {
    $itemId   = filter_input(INPUT_POST, 'item_id', FILTER_VALIDATE_INT);
    $matricNo = trim($_POST['matric_no'] ?? '');
    $userId   = $_SESSION['user_id'] ?? $_SESSION['UserID'] ?? null; // Logged-in user ID

    if ($itemId && $matricNo !== '' && $userId) {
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
                    INSERT INTO claim (ItemID, UserID, ClaimStatus,Remarks)
                    VALUES (?, ?, 'PENDING', ?)
                ");
                $insertStmt->execute([$itemId, $userId, $remarks]); // Add remarks if needed ()

                // 2. Save/update matricNo in the user table
                $updateUserStmt = $pdo->prepare("
                    UPDATE user 
                    SET matricNo = ? 
                    WHERE UserID = ?
                ");
                $updateUserStmt->execute([$matricNo, $userId]);

                // 3. Update item status to 'pending' (Yellow) if it was 'unclaimed' (Red)
                if ($currentStatus === 'unclaimed') {
                    $updateStmt = $pdo->prepare("UPDATE item SET Status = 'pending' WHERE ItemID = ?");
                    $updateStmt->execute([$itemId]);
                }

                // 4. COMMIT BEFORE redirecting!
                $pdo->commit();

                $_SESSION['claim_submitted'] = true;
                header('Location: browser_user_page.php');
                exit;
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

// Fetch all items (supports optional PHP search query as well as live JS search)
$searchQuery = trim($_GET['search'] ?? '');
try {
    if ($searchQuery !== '') {
        $stmt = $pdo->prepare("
            SELECT i.*, l.LocationName FROM item i
            LEFT JOIN location AS l ON i.LocationID = l.LocationID
            WHERE i.Status = 'Found' AND (i.ItemName LIKE ? OR l.LocationName LIKE ? OR i.Description LIKE ?)
            ORDER BY i.ItemID ASC
        ");
        $like = "%$searchQuery%";
        $stmt->execute([$like, $like, $like]);
    } else {
        $stmt = $pdo->query("SELECT i.*, l.LocationName
                            FROM item AS i
                            LEFT JOIN location AS l ON i.LocationID = l.LocationID
                            WHERE i.Status = 'Found'
                            ORDER BY i.ItemID ASC");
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
    <title>BROWSER (user) - Lost & Found</title>
    <link rel="stylesheet" href="browser_admin.css">
    <link rel="stylesheet" href="style.css"> 
    <link rel="stylesheet" href="dashboard.css?v=2"> 
    <script src="browser_user.js" defer></script>
    
</head>
<body>

    <nav class="navbar">
    <h1>IIUM Lost & Found</h1>
    <div class="nav-links">
        <a href="dashboard.php" class="nav-link active">Dashboard</a>
        <a href="browser_user_page.php" class="nav-link">Browse Items</a>
    </div>
    <div class="nav-right">
        <span>Welcome, <?php echo $_SESSION['user_name']; ?></span>
        <a href="dashboard.php?logout=true" class="logout-btn">Logout</a>
    </div>
    </nav>

    <!-- Header 
    <header class="top-header">
        <h1>BROWSER (user)</h1>
        <a href="admin.php" class="nav-switch">Switch to Admin &rarr;</a>
    </header>
    -->

    <!-- Main Content -->
    <main class="container">
        <!-- Search Bar -->
        <div class="search-wrapper">
            <form method="GET" action="user.php" class="search-box" onsubmit="return false;">
                <!-- Magnifying Glass Icon -->
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="7"></circle>
                    <line x1="20" y1="20" x2="16.2" y2="16.2"></line>
                </svg>
                <input
                    type="text"
                    id="liveSearchInput"
                    name="search"
                    value="<?= e($searchQuery) ?>"
                    placeholder="Search . . ."
                    autocomplete="off"
                >
            </form>
        </div>

        <!-- Feedback Alert -->
        <?php if ($feedbackMsg !== ''): ?>
            <div class="alert-banner <?= $feedbackType === 'success' ? 'alert-success' : 'alert-error' ?>">
                <?= e($feedbackMsg) ?>
            </div>
        <?php endif; ?>

        <!-- Cards Grid -->
        <section class="cards-grid" id="cardsGrid">
            <?php if (empty($items)): ?>
                <div class="empty-state">No items found.</div>
            <?php else: ?>
                <?php foreach ($items as $item): ?>
                    <?php
                        $statusClass = 'status-unclaimed';
                        if ($item['Status'] === 'claimed') {
                            $statusClass = 'status-claimed';
                        } elseif ($item['Status'] === 'pending') {
                            $statusClass = 'status-pending';
                        }
                    ?>
                    <article
                        class="item-card <?= $statusClass ?>"
                        data-search="<?= e(strtolower($item['ItemName'] . ' ' . ($item['LocationName'] ?? '') . ' ' . $item['Description'])) ?>"
                    >
                <!--line 168 problem-->
                        <!-- Image Frame -->
                        <div class="image-frame">
                            <div class="image-inner">
                                <?php if (!empty($item['image_url'])): ?>
                                    <img src="<?= e($item['image_url']) ?>" alt="<?= e($item['ItemName']) ?>">
                                <?php else: ?>
                                    <span>image</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Item Details -->
                        <div class="item-details">
                            <div class="detail-line">
                                <span class="detail-label">ITEM NAME :</span>
                                <span class="detail-value"><?= e($item['ItemName']) ?></span>
                            </div>
                            <div class="detail-line">
                                <span class="detail-label">LOCATION :</span>
                                <span class="detail-value"><?= e($item['LocationName'] ?? '') ?></span>
                            </div>
                        </div>

                        <!-- Claim Button (Hidden for Green / Claimed items, shown for Red & Yellow) -->
                        <?php if ($item['Status'] !== 'claimed'): ?>
                            <button
                                type="button"
                                class="btn-claim"
                                onclick="openClaimModal(<?= (int)$item['ItemID'] ?>, '<?= e(addslashes($item['ItemName'])) ?>')"
                            >
                                claim
                            </button>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </main>

    <!-- Bottom-Right Status Legend 
    <aside class="status-legend">
        <div>red - still not claim</div>
        <div>green - claimed</div>
        <div>yellow - pending request</div>
    </aside>
    -->
    
    <!-- Claim Request Modal -->
    <div class="modal-overlay" id="claimModal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
        <div class="modal-card">
            <h2 id="modalTitle">Claim Item</h2>
            <p class="modal-subtitle" id="modalItemName">Enter your details to request this item.</p>

            <form method="POST" action="">
                <input type="hidden" name="action" value="submit_claim">
                <input type="hidden" name="item_id" id="modalItemId" value="">

                <div class="form-group">
                    <label for="matricNo">MATRIC NO</label>
                    <input type="text" id="matricNo" name="matric_no" placeholder="e.g., A21EC0045" required>
                </div>

                <div class="form-group">
                    <label for="claimerName">FULL NAME</label>
                    <input type="text" id="claimerName" name="claimer_name" placeholder="e.g., Ahmad Danial" required>
                </div>

                <div class="form-group">
                    <label for="remarks">REMARKS (optional)</label>
                    <textarea id="remarks" name="remarks" placeholder="Any additional information..."></textarea>
                </div>

                <div class="modal-actions">
                    <button type="button" class="btn-cancel" onclick="closeClaimModal()">Cancel</button>
                    <button type="submit" class="btn-submit">Submit Claim</button>
                </div>
            </form>
        </div>
    </div>

    <?php if (!empty($_SESSION['claim_submitted'])): ?>
    <?php unset($_SESSION['claim_submitted']); ?>
    <script>
        alert("Claim submitted successfully! Please note this is not an approval yet. Your claim is pending review by the admin.");
    </script>
    <?php endif; ?>

</body>
</html>