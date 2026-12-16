<?php
session_start();
if(!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Admin') {
    header("Location: index.php");
    exit();
}
echo "<h1>Welcome Admin " . $_SESSION['user_name'] . "</h1>";
echo "<a href='login_register.php?logout=true'>Logout</a>";
?>