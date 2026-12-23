<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$userID = $_SESSION['user_id'];
$message = "";
$messageType = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $itemName     = trim($_POST['ItemName']);
    $categoryID   = (int)$_POST['CategoryID'];
    $locationID   = (int)$_POST['LocationID'];
    $specificSpot = trim($_POST['SpecificSpot']);
    $rawDesc      = trim($_POST['Description']);
    $status       = $_POST['Status'];

    $description = !empty($specificSpot) ? "[Spot: " . $specificSpot . "] " . $rawDesc : $rawDesc;
    $dateLost  = ($status === 'Lost' && !empty($_POST['DateLost'])) ? $_POST['DateLost'] : NULL;
    $dateFound = ($status === 'Found' && !empty($_POST['DateFound'])) ? $_POST['DateFound'] : NULL;

    $imagePath = NULL;
    if (isset($_FILES['ItemPhoto']) && $_FILES['ItemPhoto']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = "uploads/";
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        $ext = pathinfo($_FILES['ItemPhoto']['name'], PATHINFO_EXTENSION);
        $newFileName = "item_" . uniqid() . "." . strtolower($ext);
        $targetFile = $uploadDir . $newFileName;

        if (move_uploaded_file($_FILES['ItemPhoto']['tmp_name'], $targetFile)) {
            $imagePath = $targetFile;
        }
    }

    $sql = "INSERT INTO item (UserID, ItemName, Description, Status, DateLost, DateFound, CategoryID, LocationID, ImagePath) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("isssssiis", $userID, $itemName, $description, $status, $dateLost, $dateFound, $categoryID, $locationID, $imagePath);

    if ($stmt->execute()) {
        $message = "Success! Your " . strtolower($status) . " item report has been submitted.";
        $messageType = "success";
    } else {
        $message = "Error submitting report: " . $stmt->error;
        $messageType = "error";
    }
    $stmt->close();
}

$categories = $conn->query("SELECT CategoryID, CategoryName FROM category ORDER BY CategoryID ASC");
$locations  = $conn->query("SELECT LocationID, LocationName, Campus FROM location ORDER BY LocationID ASC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Lost & Found Hub - Report Item</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { background-color: #ffffff; color: #111; }
        .navbar { background-color: #cfd8e3; padding: 15px 40px; display: flex; justify-content: space-between; align-items: center; }
        .brand { display: flex; align-items: center; gap: 12px; font-size: 22px; font-weight: 700; }
        .brand-icon { width: 38px; height: 38px; background-color: #1e293b; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: #facc15; font-size: 18px; border: 3px solid #2563eb; }
        .btn-back { background-color: #7b93ad; color: white; text-decoration: none; padding: 10px 24px; border-radius: 25px; font-weight: 600; font-size: 16px; transition: 0.2s; }
        .btn-back:hover { background-color: #647b94; }
        .container { display: flex; justify-content: center; padding: 35px 20px; }
        .form-card { background-color: #cfd8e3; width: 100%; max-width: 720px; border-radius: 25px; padding: 30px 60px; }
        .form-title { font-size: 24px; font-weight: 700; margin-bottom: 18px; }
        .alert { padding: 12px 18px; border-radius: 15px; margin-bottom: 18px; font-weight: 600; font-size: 14px; text-align: center; }
        .alert.success { background-color: #d1fae5; color: #065f46; border: 1px solid #34d399; }
        .alert.error { background-color: #fee2e2; color: #991b1b; border: 1px solid #f87171; }
        .tab-wrapper { display: flex; justify-content: center; margin-bottom: 20px; }
        .tab-container { background-color: #ececec; border-radius: 25px; display: flex; width: 440px; overflow: hidden; }
        .tab-btn { flex: 1; padding: 10px 0; border: none; background: transparent; font-size: 16px; font-weight: 700; cursor: pointer; border-radius: 25px; transition: 0.2s; }
        .tab-btn.active { background-color: #ffcc00; color: #000; }
        .form-group { margin-bottom: 14px; }
        label { display: block; font-size: 14px; font-weight: 700; margin-bottom: 5px; }
        input[type="text"], input[type="date"], select { width: 100%; background-color: #f6efe6; border: none; border-radius: 20px; padding: 10px 18px; font-size: 14px; outline: none; }
        .upload-box { background-color: #f6efe6; border-radius: 20px; padding: 18px; text-align: center; cursor: pointer; display: block; }
        .upload-box input[type="file"] { display: none; }
        .upload-icon { font-size: 22px; color: #555; display: block; margin-bottom: 4px; }
        .upload-text { font-size: 11px; font-weight: 600; color: #333; }
        .submit-wrapper { text-align: center; margin-top: 22px; }
        .btn-submit { background-color: #ffcc00; color: #000; border: none; padding: 12px 45px; border-radius: 25px; font-size: 18px; font-weight: 700; cursor: pointer; transition: 0.2s; }
        .btn-submit:hover { background-color: #f2c200; }
    </style>
</head>
<body>

    <header class="navbar">
        <div class="brand">
            <div class="brand-icon">🔍</div>
            <span>Smart Lost &amp; Found Hub</span>
        </div>
        <a href="dashboard.php" class="btn-back">&larr; Back to Dashboard</a>
    </header>

    <main class="container">
        <div class="form-card">
            <h2 class="form-title" id="formHeading">Report Lost Item</h2>

            <?php if (!empty($message)): ?>
                <div class="alert <?php echo $messageType; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <div class="tab-wrapper">
                <div class="tab-container">
                    <button type="button" class="tab-btn active" id="tabLost" onclick="switchForm('Lost')">Lost Item Form</button>
                    <button type="button" class="tab-btn" id="tabFound" onclick="switchForm('Found')">Found Item Form</button>
                </div>
            </div>

            <form action="report_item.php" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="Status" id="statusInput" value="Lost">

                <div class="form-group">
                    <label for="ItemName">Item Name</label>
                    <input type="text" id="ItemName" name="ItemName" required>
                </div>

                <div class="form-group">
                    <label for="CategoryID">Category</label>
                    <select id="CategoryID" name="CategoryID" required>
                        <option value="" disabled selected>Select Category</option>
                        <?php while ($cat = $categories->fetch_assoc()): ?>
                            <option value="<?php echo $cat['CategoryID']; ?>">
                                <?php echo htmlspecialchars($cat['CategoryName']); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="LocationID" id="locationLabel">Location Lost</label>
                    <select id="LocationID" name="LocationID" required>
                        <option value="" disabled selected>Select Campus Location</option>
                        <?php while ($loc = $locations->fetch_assoc()): ?>
                            <option value="<?php echo $loc['LocationID']; ?>">
                                <?php echo htmlspecialchars($loc['LocationName'] . " (" . $loc['Campus'] . ")"); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="SpecificSpot">Specific Spot</label>
                    <input type="text" id="SpecificSpot" name="SpecificSpot" placeholder="e.g., Level 2 Computer Lab, near entrance">
                </div>

                <div class="form-group">
                    <label for="ItemDate" id="dateLabel">Date Lost</label>
                    <input type="date" id="ItemDate" name="DateLost" required>
                </div>

                <div class="form-group">
                    <label for="Description">Item Description</label>
                    <input type="text" id="Description" name="Description" required>
                </div>

                <div class="form-group">
                    <label>Item Photo (Optional)</label>
                    <label class="upload-box" for="ItemPhoto">
                        <span class="upload-icon">&#9729;&#8593;</span>
                        <span class="upload-text" id="fileName">Click to upload or drag and drop</span>
                        <input type="file" id="ItemPhoto" name="ItemPhoto" accept="image/*" onchange="showFileName(this)">
                    </label>
                </div>

                <div class="submit-wrapper">
                    <button type="submit" class="btn-submit" id="submitBtn">Submit Lost Form</button>
                </div>
            </form>
        </div>
    </main>

    <script>
        function switchForm(type) {
            const tabLost = document.getElementById('tabLost');
            const tabFound = document.getElementById('tabFound');
            const formHeading = document.getElementById('formHeading');
            const locationLabel = document.getElementById('locationLabel');
            const dateLabel = document.getElementById('dateLabel');
            const itemDate = document.getElementById('ItemDate');
            const submitBtn = document.getElementById('submitBtn');
            const statusInput = document.getElementById('statusInput');

            if (type === 'Lost') {

            tabLost.classList.add('active');

            tabFound.classList.remove('active');

            formHeading.textContent = 'Report Lost Item';

            locationLabel.textContent = 'Location Lost';

            dateLabel.textContent = 'Date Lost';

            itemDate.name = 'DateLost';

            submitBtn.textContent = 'Submit Lost Form';

            statusInput.value = 'Lost';

        } else {

        tabFound.classList.add('active');


        tabLost.classList.remove('active');


        formHeading.textContent = 'Report Found Item';

        locationLabel.textContent = 'Location Found';

        dateLabel.textContent = 'Date Found';

        itemDate.name = 'DateFound';

        submitBtn.textContent = 'Submit Found Form';

        statusInput.value = 'Found';

    }

}

function showFileName(input) {

const fileNameDisplay = document.getElementById('fileName');

if (input.files && input.files[0]) {

fileNameDisplay.textContent = "Selected: " + input.files[0].name;

}
}
    </script>
</body>
</html>

