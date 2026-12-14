<?php
$host = "localhost";
$user = "root";
$password = "";
$database = "iium lost&found"; 

$conn = mysqli_connect($host, $user, $password, $database);

if($conn->connect_error){
    die("Connection failed: " . $conn->connect_error);
}
?>