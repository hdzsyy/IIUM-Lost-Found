<?php
<<<<<<< HEAD
=======
ini_set('display_errors', 1);
error_reporting(E_ALL);
>>>>>>> edbdb831a51571f5d573773cff0f6c58916c34e8
session_start();
require_once 'config.php';

// ==========================================
// 1. REGISTRATION LOGIC
// ==========================================
if(isset($_POST['register'])) {
    
    $name = $_POST['username']; // Matches HTML 'name' attribute
    $email = $_POST['email'];
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $role = $_POST['role'];
    $matricNo = !empty($_POST['MatricNo']) ? $_POST['MatricNo'] : NULL;

    // Check if email exists
    $stmt = $conn->prepare("SELECT UserID FROM user WHERE Email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if($result->num_rows > 0) {
        $_SESSION['register_error'] = 'Email is already registered!';
        $_SESSION['active_form'] = 'register';
    } else {
        // Insert new user
        $insertStmt = $conn->prepare("INSERT INTO user (Name, Email, MatricNo, Password, Role) VALUES (?, ?, ?, ?, ?)");
        $insertStmt->bind_param("sssss", $name, $email, $matricNo, $password, $role);
        
        if($insertStmt->execute()) {
            $_SESSION['success_msg'] = "Registration successful! Please login.";
            $_SESSION['active_form'] = 'login';
        } else {
            $_SESSION['register_error'] = "Something went wrong.";
            $_SESSION['active_form'] = 'register';
        }
        $insertStmt->close();
    }
    $stmt->close();
    header("Location: index.php");
    exit();
}

// ==========================================
// 2. LOGIN LOGIC
// ==========================================
if(isset($_POST['login'])) {
    $email = $_POST['email'];
    $password = $_POST['password'];

    $stmt = $conn->prepare("SELECT UserID, Name, Password, Role FROM user WHERE Email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        
        if(password_verify($password, $user['Password'])) {
            // Login Success
            $_SESSION['user_id'] = $user['UserID'];
            $_SESSION['user_name'] = $user['Name'];
            $_SESSION['role'] = $user['Role'];

<<<<<<< HEAD
            // ⚠️ TEMPORARY DEBUGGING MESSAGE (Instead of redirecting to a missing dashboard)
            die("<h2 style='color:green; text-align:center; margin-top:50px;'>Login Successful! Welcome " . $_SESSION['user_name'] . ".</h2><p style='text-align:center;'>Your role is: " . $_SESSION['role'] . "</p><p style='text-align:center;'><a href='index.php'>Go back to index</a></p>");
            
            /* 
            // THIS IS WHAT YOU WILL UNCOMMENT LATER WHEN YOU MAKE DASHBOARD.PHP
=======
>>>>>>> edbdb831a51571f5d573773cff0f6c58916c34e8
            if($user['Role'] == 'Admin') {
                header("Location: admin_dashboard.php");
            } else {
                header("Location: dashboard.php"); 
            }
            exit();
<<<<<<< HEAD
            */
=======
        
>>>>>>> edbdb831a51571f5d573773cff0f6c58916c34e8

        } else {
            $_SESSION['login_error'] = 'Incorrect password!';
            $_SESSION['active_form'] = 'login';
        }
    } else {
        $_SESSION['login_error'] = 'Email not found!';
        $_SESSION['active_form'] = 'login';
    }
    $stmt->close();
    header("Location: index.php");
    exit();
}
?>