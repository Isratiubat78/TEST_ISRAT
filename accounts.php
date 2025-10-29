<?php
session_start();

// Redirect if not logged in
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: login.php");
    exit();
}

// Logout
if (isset($_GET['logout'])) {
    session_unset();
    session_destroy();
    header("Location: login.php");
    exit();
}

// Database connection
$conn = new mysqli("localhost", "root", "", "rupali_bank_bd");
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

$user_id = $_SESSION['user_id'];
$msg = "";

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'];
    $phone = $_POST['phone'];
    $address = $_POST['address'];

    $stmt = $conn->prepare("UPDATE users SET email=?, phone=?, address=? WHERE id=?");
    $stmt->bind_param("sssi", $email, $phone, $address, $user_id);
    if ($stmt->execute()) {
        $msg = "Profile updated successfully!";
        $_SESSION['user_email'] = $email;
    } else {
        $msg = "Error updating profile.";
    }
    $stmt->close();
}

// Fetch user info
$stmt = $conn->prepare("SELECT * FROM users WHERE id=?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

// Calculate balance dynamically from transactions
$balance = 0;
$stmt = $conn->prepare("
    SELECT SUM(CASE WHEN type='credit' THEN amount ELSE -amount END) AS balance
    FROM transactions WHERE user_id=?
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $balance = $row['balance']; // do NOT use abs(), keep negative if any
}
$stmt->close();
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>My Account - Rupali Bank BD</title>
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://kit.fontawesome.com/42d5adcbca.js" crossorigin="anonymous"></script>
<link rel="stylesheet" href="./assetes/css/accounts.css">
<style>
.nav-item { transition: all 0.3s ease; color: #cbd5e1; }
.nav-item:hover, .nav-item.active { background-color: rgba(255,255,255,0.1); color: white; transform: translateX(5px); }
.sidebar { background: linear-gradient(180deg, #1a4b8c 0%, #1a4b8c 100%); box-shadow: 0 4px 20px rgba(0,0,0,0.1); }
</style>
</head>
<body class="flex">

<!-- Sidebar -->
<aside class="sidebar w-64 min-h-screen text-white p-6 fixed">
  <div class="flex items-center space-x-3 mb-10">
    <div class="bg-white text-blue-700 font-bold w-12 h-12 flex items-center justify-center rounded-full">RB</div>
    <h1 class="text-xl font-bold">Rupali Smart eBanking</h1>
  </div>
  <nav class="space-y-3">
    <a href="dashboard.php" class="nav-item block py-3 px-4 rounded-lg">Dashboard</a>
    <a href="accounts.php" class="nav-item block py-3 px-4 rounded-lg active">Accounts</a>
    <a href="transactions.php" class="nav-item block py-3 px-4 rounded-lg">Transactions</a>
    <a href="bill_payments.php" class="nav-item block py-3 px-4 rounded-lg">Bill Payments</a>
    <a href="offers_rewards.php" class="nav-item block py-3 px-4 rounded-lg">Offers & Rewards</a>
    <a href="card_management.php" class="nav-item block py-3 px-4 rounded-lg">Card Management</a>
    <a href="security_privacy.php" class="nav-item block py-3 px-4 rounded-lg">Security & Privacy</a>
    <a href="contact.php" class="nav-item block py-3 px-4 rounded-lg">Contact</a>
    <a href="?logout=1" class="nav-item block py-3 px-4 rounded-lg text-red-300 hover:bg-red-600 hover:text-white">Logout</a>
  </nav>
</aside>

<!-- Main content -->
<main class="flex-1 ml-64 p-8">
  <div class="flex justify-between items-center mb-6">
    <div>
      <h2 class="text-2xl font-bold text-white">Account Details</h2>
      <p class="text-blue-200">Hello, <?php echo htmlspecialchars($user['full_name']); ?></p>
    </div>
    <div class="flex items-center space-x-4">
      <span class="bg-gradient-to-r from-blue-500 to-blue-600 text-white px-4 py-2 rounded-full shadow-lg"><?php echo strtoupper(substr($user['full_name'],0,1)); ?></span>
      <span class="text-blue-100"><?php echo htmlspecialchars($user['email']); ?></span>
    </div>
  </div>

  <!-- Account Information + Edit Profile -->
  <div class="glass-card shadow-md rounded-xl p-6 mb-6 grid grid-cols-1 md:grid-cols-2 gap-6">
    <div><span class="font-semibold">Full Name:</span> <?php echo htmlspecialchars($user['full_name']); ?></div>
    <div><span class="font-semibold">Account Number:</span> <?php echo htmlspecialchars($user['account_number']); ?></div>
    <div><span class="font-semibold">Email:</span>
        <form method="post" class="mt-1">
            <input type="email" name="email" value="<?php echo htmlspecialchars($user['email']); ?>" class="w-full p-2 border rounded mb-2" required />
    </div>
    <div><span class="font-semibold">Phone:</span>
            <input type="text" name="phone" value="<?php echo htmlspecialchars($user['phone']); ?>" class="w-full p-2 border rounded mb-2" required />
    </div>
    <div><span class="font-semibold">Account Type:</span> <?php echo htmlspecialchars($user['account_type']); ?></div>
    <div><span class="font-semibold">Account Status:</span> <?php echo htmlspecialchars($user['account_status']); ?></div>
    <div><span class="font-semibold">Balance:</span> ৳ <?php echo number_format($balance, 2); ?></div>

    <div><span class="font-semibold">DOB:</span> <?php echo htmlspecialchars($user['dob']); ?></div>
    <div><span class="font-semibold">Gender:</span> <?php echo htmlspecialchars($user['gender']); ?></div>
    <div><span class="font-semibold">NID:</span> <?php echo htmlspecialchars($user['nid']); ?></div>
    <div class="col-span-2"><span class="font-semibold">Address:</span>
            <textarea name="address" class="w-full p-2 border rounded" required><?php echo htmlspecialchars($user['address']); ?></textarea>
            <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded mt-2">Update Profile</button>
        </form>
        <?php if($msg) echo "<p class='text-green-600 mt-2'>$msg</p>"; ?>
    </div>
  </div>
</main>
</body>
</html>
