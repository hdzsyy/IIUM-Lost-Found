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
$itemID = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Fetch item — only if it belongs to this user
$stmt = $conn->prepare("SELECT * FROM item WHERE ItemID = ? AND UserID = ?");
$stmt->bind_param("ii", $itemID, $userID);
$stmt->execute();
$result = $stmt->get_result();

if($result->num_rows === 0) {
    die("Item not found or you don't have permission to edit it.");
}

$item = $result->fetch_assoc();
$stmt->close();

// Handle update
if(isset($_POST['update_report'])) {
    $itemName = $_POST['itemName'];
    $categoryID = $_POST['categoryID'];
    $locationID = $_POST['locationID'];
    $description = $_POST['description'];

    $updateStmt = $conn->prepare("UPDATE item SET ItemName = ?, CategoryID = ?, LocationID = ?, Description = ? WHERE ItemID = ? AND UserID = ?");
    $updateStmt->bind_param("siiiii", $itemName, $categoryID, $locationID, $description, $itemID, $userID);
    $updateStmt->execute();
    $updateStmt->close();

    header("Location: dashboard.php");
    exit();
}

$categories = $conn->query("SELECT * FROM category");
$locations = $conn->query("SELECT * FROM location");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Edit Report - IIUM Lost & Found</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="dashboard.css?v=2">
</head>
<body>
    <nav class="navbar">
        <h1>IIUM Lost & Found</h1>
        <div class="nav-right">
            <a href="dashboard.php" class="logout-btn" style="background:#6c8ae4;">Back to Dashboard</a>
        </div>
    </nav>

    <div class="dashboard-container">
        <div class="history-section">
            <h2>Edit Report</h2>
            <form action="edit_item.php?id=<?php echo $itemID; ?>" method="POST">
                <div class="form-group">
                    <label>Item Name</label>
                    <input type="text" name="itemName" value="<?php echo htmlspecialchars($item['ItemName']); ?>" required>
                </div>

                <div class="form-group">
                    <label>Category</label>
                    <select name="categoryID" required>
                        <?php while($cat = $categories->fetch_assoc()): ?>
                            <option value="<?php echo $cat['CategoryID']; ?>" <?php echo ($cat['CategoryID'] == $item['CategoryID']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cat['CategoryName']); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Location</label>
                    <select name="locationID" required>
                        <?php while($loc = $locations->fetch_assoc()): ?>
                            <option value="<?php echo $loc['LocationID']; ?>" <?php echo ($loc['LocationID'] == $item['LocationID']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($loc['LocationName']) . " (" . htmlspecialchars($loc['Campus']) . ")"; ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" rows="4" required><?php echo htmlspecialchars($item['Description']); ?></textarea>
                </div>

                <button type="submit" name="update_report" class="submit-btn">Save Changes</button>
                <a href="dashboard.php" class="cancel-btn" style="text-decoration:none; display:inline-block; padding:12px 20px;">Cancel</a>
            </form>
        </div>
    </div>
</body>
</html>