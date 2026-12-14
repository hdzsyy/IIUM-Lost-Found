<?php
require 'db.php';

if (!isset($_SESSION['student_id'])) {
    header("Location: index.php");
    exit();
}

$student_id = $_SESSION['student_id'];
$message = "";

// Handle Claim Submission
if (isset($_POST['submit_claim'])) {
    $found_id          = (int)$_POST['found_id'];
    $proof_description = mysqli_real_escape_string($conn, $_POST['proof_description']);
    $contact_info      = mysqli_real_escape_string($conn, $_POST['contact_info']);

    $sql = "INSERT INTO claims (found_id, student_id, proof_description, contact_info)
            VALUES ($found_id, $student_id, '$proof_description', '$contact_info')";
    if (mysqli_query($conn, $sql)) {
        $message = "Your claim has been submitted to the Admin for verification.";
    }
}

// Fetch Unclaimed Found Items (Brief info only)
$found_items = mysqli_query($conn, "SELECT found_id, item_name, category, location_found, date_found 
                                   FROM found_items WHERE status='Unclaimed' ORDER BY date_found DESC");

// Fetch Student's Own Claim Statuses
$my_claims = mysqli_query($conn, "SELECT c.*, f.item_name 
                                 FROM claims c 
                                 JOIN found_items f ON c.found_id = f.found_id 
                                 WHERE c.student_id = $student_id ORDER BY c.created_at DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Browse Found Items - IIUM Lost & Found</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<div class="navbar">
    <h1>IIUM Lost & Found</h1>
    <div>
        <a href="dashboard.php">Dashboard</a>
        <a href="report_lost.php">Lost Items</a>
        <a href="report_found.php">Report Found</a>
        <a href="browse_found.php">Browse Found Items</a>
        <a href="logout.php">Logout</a>
    </div>
</div>

<div class="container">
    <?php if ($message != ""): ?>
        <div class="alert alert-success"><?php echo $message; ?></div>
    <?php endif; ?>

    <!-- Public Found Items Table -->
    <div class="card">
        <h2>Found Items on Campus</h2>
        <p>Only brief details are shown for security. Click "Claim Item" if you recognize your belonging.</p>
        <table>
            <thead>
                <tr>
                    <th>Item Name</th>
                    <th>Category</th>
                    <th>Location Found</th>
                    <th>Date Found</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (mysqli_num_rows($found_items) > 0): ?>
                    <?php while ($item = mysqli_fetch_assoc($found_items)): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($item['item_name']); ?></td>
                            <td><?php echo htmlspecialchars($item['category']); ?></td>
                            <td><?php echo htmlspecialchars($item['location_found']); ?></td>
                            <td><?php echo htmlspecialchars($item['date_found']); ?></td>
                            <td>
                                <button type="button" class="btn btn-small" 
                                    onclick="openClaimForm(<?php echo $item['found_id']; ?>, '<?php echo htmlspecialchars(addslashes($item['item_name'])); ?>')">
                                    Claim Item
                                </button>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="5">No unclaimed found items listed at the moment.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Hidden Claim Verification Form (Appears when Claim Item is clicked) -->
    <div id="claimSection" class="card hidden" style="border-left: 5px solid #d4af37;">
        <h3>Submit Ownership Claim for: <span id="claim_item_title" style="color:#c59b27;"></span></h3>
        <form method="POST" action="">
            <input type="hidden" name="found_id" id="claim_found_id">

            <div class="form-group">
                <label>Proof of Ownership (Describe specific details, contents, or unique marks)</label>
                <textarea name="proof_description" placeholder="Provide specific details that only the owner would know..." required></textarea>
            </div>

            <div class="form-group">
                <label>Contact Phone / WhatsApp Number</label>
                <input type="text" name="contact_info" placeholder="e.g. 012-3456789" required>
            </div>

            <button type="submit" name="submit_claim" class="btn btn-gold">Submit Claim to Admin</button>
        </form>
    </div>

    <!-- Student's Claim History -->
    <div class="card">
        <h2>My Claim Submissions</h2>
        <table>
            <thead>
                <tr>
                    <th>Item Name</th>
                    <th>Submitted Proof</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (mysqli_num_rows($my_claims) > 0): ?>
                    <?php while ($claim = mysqli_fetch_assoc($my_claims)): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($claim['item_name']); ?></td>
                            <td><?php echo htmlspecialchars($claim['proof_description']); ?></td>
                            <td>
                                <?php 
                                $badge = "badge-pending";
                                if ($claim['status'] == "Approved") $badge = "badge-approved";
                                if ($claim['status'] == "Rejected") $badge = "badge-rejected";
                                ?>
                                <span class="badge <?php echo $badge; ?>"><?php echo $claim['status']; ?></span>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="3">You have not submitted any claims.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script src="script.js"></script>
</body>
</html>