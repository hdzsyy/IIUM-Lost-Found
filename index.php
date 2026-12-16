<<<<<<< HEAD
=======
<?php session_start(); ?>
>>>>>>> edbdb831a51571f5d573773cff0f6c58916c34e8
<!DOCTYPE html>
<html lang = "en">

<head>
    <meta charset = "UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Form</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="container">

    <!--Login Form-->
    <div class="form-box active" id="login-form">
        <form action="login_register.php" method="post">
<<<<<<< HEAD
=======
            <?php if(isset($_SESSION['login_error'])): ?>
            <p style="color: red; text-align: center; font-weight: bold;">
            <?php echo $_SESSION['login_error']; unset($_SESSION['login_error']); ?>
            </p>
            <?php endif; ?>
>>>>>>> edbdb831a51571f5d573773cff0f6c58916c34e8
            <h2>Login</h2>
            <input type = "email" name="email" placeholder="Email" required>
            <input type = "password" name="password" placeholder="Password" required>
            <button type="submit" name="login">Login</button>
            <p>Don't have an account? <a href="#" onclick="showForm('register-form')">Register</a></p>
        </form>
    </div>

    <!--Register Form-->
     <div class="form-box" id="register-form">
        <form action="login_register.php" method="post">
            <h2>Register</h2>
            <input type = "text" name="username" placeholder="Full Name" required>
            <input type = "email" name="email" placeholder="Email" required>
            <input type = "text" name="MatricNo" placeholder="Matric No." pattern="[0-9]{7}" required>
            <input type = "password" name="password" placeholder="Password" required>
            <select name="role" required>
                <option value="">Select Role</option>
                <option value="student">Student</option>
                <option value="staff">Staff</option>
            </select>
            <button type="submit" name="register">Register</button>
            <p>Already have an account? <a href="#" onclick="showForm('login-form')">Login</a></p>
        </form>
    </div>    
</div>

<script src="script.js"></script>
</body>
</html>