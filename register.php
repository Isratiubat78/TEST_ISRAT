<?php
session_start();

// Database connection
$servername = "localhost";
$db_username = "root";
$db_password = "";
$database = "rupali_bank_bd";

$conn = new mysqli($servername, $db_username, $db_password, $database);
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

$msg = "";
$success = $_SESSION['success'] ?? '';
unset($_SESSION['success']);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name']);
    $dob = $_POST['dob'];
    $gender = $_POST['gender'];
    $nid = trim($_POST['nid']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);
    $account_type = $_POST['account_type'];
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $student_id = trim($_POST['student_id']);
    $role = 'user'; // default role

    // Profile image handling
    $profile_image = null;
    if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
        $fileTmpPath = $_FILES['profile_image']['tmp_name'];
        $fileName = $_FILES['profile_image']['name'];
        $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $allowed_ext = ['jpg','jpeg','png','webp'];

        if (!in_array($fileExt, $allowed_ext)) {
            $msg = "Only JPG, JPEG, PNG, WEBP images are allowed!";
        } else {
            $newFileName = uniqid('student_').'.'.$fileExt;
            $uploadDir = 'uploads/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
            $dest_path = $uploadDir.$newFileName;
            if (move_uploaded_file($fileTmpPath, $dest_path)) {
                $profile_image = $newFileName;
            } else {
                $msg = "Error uploading image!";
            }
        }
    }

    if (!$msg) {
        if ($password !== $confirm_password) {
            $msg = "Passwords do not match!";
        } else {
            $password_hash = password_hash($password, PASSWORD_DEFAULT);
            $account_number = 'RB'.mt_rand(10000000, 99999999);

            $sql = "INSERT INTO users 
            (account_number, full_name, dob, gender, nid, email, phone, address, account_type, username, password, student_id, role, profile_image) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param(
                "ssssssssssssss",
                $account_number,
                $full_name,
                $dob,
                $gender,
                $nid,
                $email,
                $phone,
                $address,
                $account_type,
                $username,
                $password_hash,
                $student_id,
                $role,
                $profile_image
            );

            if ($stmt->execute()) {
                $_SESSION['success'] = "Registration successful! You can now login.";
                header("Location: login.php");
                exit();
            } else {
                $msg = "Error: " . $stmt->error;
            }
            $stmt->close();
        }
    }
}
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Register - Rupali Bank BD</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="./assetes/css/register_styles.css">
</head>
<body>
<div class="bg-white/95 shadow-2xl rounded-2xl p-8 w-full max-w-md card-enter">
    <h2 class="text-2xl font-bold mb-4 text-center">Student Registration</h2>

    <?php if($msg) echo "<p class='text-red-600 mb-2 text-center'>$msg</p>"; ?>
    <?php if($success) echo "<p class='text-green-600 mb-2 text-center'>$success</p>"; ?>

    <form method="post" enctype="multipart/form-data" class="space-y-3">
        <input type="text" name="full_name" placeholder="Full Name" required class="w-full p-2 border rounded">
        <input type="date" name="dob" required class="w-full p-2 border rounded">
        <select name="gender" required class="w-full p-2 border rounded">
            <option value="">Select Gender</option>
            <option value="Male">Male</option>
            <option value="Female">Female</option>
            <option value="Other">Other</option>
        </select>
        <input type="text" name="nid" placeholder="NID Number" required class="w-full p-2 border rounded">
        <input type="email" name="email" placeholder="Email" required class="w-full p-2 border rounded">
        <input type="text" name="phone" placeholder="Phone" required class="w-full p-2 border rounded">
        <textarea name="address" placeholder="Address" required class="w-full p-2 border rounded"></textarea>
        <select name="account_type" required class="w-full p-2 border rounded">
            <option value="">Select Account Type</option>
            <option value="Savings">Savings</option>
            <option value="Current">Current</option>
            <option value="Student">Student</option>
            <option value="Business">Business</option>
        </select>
        <input type="text" name="username" placeholder="Username" required class="w-full p-2 border rounded">
        <input type="password" name="password" placeholder="Password" required class="w-full p-2 border rounded">
        <input type="password" name="confirm_password" placeholder="Confirm Password" required class="w-full p-2 border rounded">
        <input type="text" name="student_id" placeholder="Student ID" required class="w-full p-2 border rounded">
        <label class="block font-semibold">Student ID Card Image</label>
        <input type="file" name="profile_image" accept="image/*" required class="w-full p-2 border rounded">
        <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded w-full">Register</button>
    </form>

    <div class="mt-6 pt-6 border-t border-gray-200 text-center">
        <p class="text-gray-600">Already have an account? 
            <a href="login.php" class="text-blue-600 font-semibold hover:underline">Login here</a>
        </p>
    </div>
</div>
</body>
</html>
