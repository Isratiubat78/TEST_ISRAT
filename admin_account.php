<?php
session_start();

// Admin Authentication Check
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// Database connection
$conn = new mysqli("localhost", "root", "", "rupali_bank_bd");
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

// Handle account status toggle
if (isset($_GET['toggle_status'])) {
    $user_id = intval($_GET['toggle_status']);
    $stmt = $conn->prepare("SELECT account_status FROM users WHERE id=?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($user) {
        $new_status = ($user['account_status']==='active') ? 'inactive' : 'active';
        $stmt = $conn->prepare("UPDATE users SET account_status=? WHERE id=?");
        $stmt->bind_param("si", $new_status, $user_id);
        $stmt->execute();
        $stmt->close();
        header("Location: admin_account.php");
        exit();
    }
}

// Fetch all users
$result_users = $conn->query("SELECT * FROM users ORDER BY id DESC");

// View profile
$view_user = null;
$transactions = null;
if (isset($_GET['view'])) {
    $view_id = intval($_GET['view']);
    $stmt = $conn->prepare("SELECT * FROM users WHERE id=?");
    $stmt->bind_param("i", $view_id);
    $stmt->execute();
    $view_user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $stmt = $conn->prepare("SELECT * FROM transactions WHERE user_id=? ORDER BY created_at DESC");
    $stmt->bind_param("i", $view_id);
    $stmt->execute();
    $transactions = $stmt->get_result();
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Dashboard - User Accounts</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="./assetes/css/admin_account.css">
<style>


</style>
</head>
<body class="flex min-h-screen bg-gray-100">

<!-- Sidebar -->
<aside class="sidebar w-64 min-h-screen fixed left-0 top-0 p-6 flex flex-col">
    <div class="mb-10 flex items-center gap-3">
        <div class="logo-container w-12 h-12 rounded-lg bg-blue-600 flex items-center justify-center">
            <span class="text-white text-xl font-bold">RB</span>
        </div>
        <div>
            <h1 class="text-white text-lg font-bold">Rupali Smart eBanking</h1>
        </div>
    </div>
    <nav class="flex-1 flex flex-col gap-2">
            <a href="admin_dashboard.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
                <i class="fas fa-tachometer-alt"></i><span>Dashboard</span>
            </a>
            <a href="admin_account.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-white active">
                <i class="fas fa-users"></i><span>Users Account</span>
            </a>
            <a href="admin_transactions.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
                <i class="fas fa-exchange-alt"></i><span>Transactions</span>
            </a>
            <a href="admin_payments.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
                <i class="fas fa-file-invoice-dollar"></i><span>Payments</span>
            </a>
            <a href="admin_offers.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
                <i class="fas fa-gift"></i><span>Offers</span>
            </a>
            <a href="admin_cards.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
                <i class="fas fa-credit-card"></i><span>Cards</span>
            </a>
            <a href="admin_security.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
                <i class="fas fa-shield-alt"></i><span>Security</span>
            </a>
            <a href="admin_contact.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
                <i class="fas fa-envelope"></i><span>Contact Request</span>
            </a>
            
        </nav>
        
        <a href="?logout=1" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-red-400">
            <span>Logout</span>
        </a>
    </nav>
</aside>

<!-- Main Content -->
<div class="flex-1 ml-64 p-6">

<?php if($view_user): ?>
    <!-- View Profile -->
    <div class="max-w-4xl mx-auto bg-white p-6 rounded shadow mb-6">
        <div class="flex flex-col md:flex-row gap-6 mb-4 items-center">
            <?php $img_path = !empty($view_user['profile_image']) ? "uploads/".$view_user['profile_image'] : ""; ?>
            <div class="w-32 h-32 rounded-full border overflow-hidden flex items-center justify-center bg-gray-200">
                <?php if($img_path && file_exists($img_path)): ?>
                    <img src="<?= htmlspecialchars($img_path); ?>" alt="Profile Image" class="w-full h-full object-cover">
                <?php else: ?>
                    <span class="text-gray-500 font-semibold">No Image</span>
                <?php endif; ?>
            </div>
            <div class="flex-1 space-y-1">
                <h2 class="text-2xl font-bold"><?= htmlspecialchars($view_user['full_name']); ?></h2>
                <p>Email: <?= htmlspecialchars($view_user['email']); ?></p>
                <p>Account #: <?= htmlspecialchars($view_user['account_number']); ?></p>
                <p>Balance: ৳ <?= number_format($view_user['balance'],2); ?></p>
                <p>Status: <span class="<?= $view_user['account_status']==='active'?'text-green-600':'text-red-600'; ?> font-semibold"><?= ucfirst($view_user['account_status']); ?></span></p>
                <p>DOB: <?= htmlspecialchars($view_user['dob']); ?></p>
                <p>Gender: <?= htmlspecialchars($view_user['gender']); ?></p>
                <p>Phone: <?= htmlspecialchars($view_user['phone']); ?></p>
                <p>Address: <?= htmlspecialchars($view_user['address']); ?></p>
                <p>Account Type: <?= htmlspecialchars($view_user['account_type']); ?></p>
                <p>Student ID: <?= htmlspecialchars($view_user['student_id']); ?></p>
            </div>
        </div>

        <!-- Transactions -->
        <h3 class="text-xl font-semibold mb-2">Transactions History</h3>
        <div class="overflow-x-auto">
            <table class="w-full border rounded">
                <thead class="bg-gray-200">
                    <tr>
                        <th class="p-2 border">#</th>
                        <th class="p-2 border">Type</th>
                        <th class="p-2 border">Amount</th>
                        <th class="p-2 border">Date</th>
                        <th class="p-2 border">Description</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($transactions && $transactions->num_rows>0): $i=1; ?>
                        <?php while($tx = $transactions->fetch_assoc()): ?>
                            <tr class="text-center">
                                <td class="p-2 border"><?= $i++; ?></td>
                                <td class="p-2 border"><?= htmlspecialchars($tx['type']); ?></td>
                                <td class="p-2 border">৳ <?= number_format($tx['amount'],2); ?></td>
                                <td class="p-2 border"><?= htmlspecialchars($tx['created_at']); ?></td>
                                <td class="p-2 border"><?= htmlspecialchars($tx['description']); ?></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="5" class="p-2 border text-center text-gray-500">No transactions found</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <a href="admin_account.php" class="mt-4 inline-block bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">Back to Accounts</a>
    </div>
<?php else: ?>
    <!-- Users List -->
    <div class="max-w-6xl mx-auto bg-white p-6 rounded shadow">
        <h2 class="text-2xl font-bold mb-4">User Accounts</h2>
        <table class="w-full border rounded">
            <thead class="bg-gray-200">
                <tr>
                    <th class="p-2 border">#</th>
                    <th class="p-2 border">Name</th>
                    <th class="p-2 border">Email</th>
                    <th class="p-2 border">Account Number</th>
                    <th class="p-2 border">Balance</th>
                    <th class="p-2 border">Status</th>
                    <th class="p-2 border">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if($result_users->num_rows>0): $i=1; ?>
                    <?php while($user=$result_users->fetch_assoc()): ?>
                        <tr class="text-center">
                            <td class="p-2 border"><?= $i++; ?></td>
                            <td class="p-2 border"><?= htmlspecialchars($user['full_name']); ?></td>
                            <td class="p-2 border"><?= htmlspecialchars($user['email']); ?></td>
                            <td class="p-2 border"><?= htmlspecialchars($user['account_number']); ?></td>
                            <td class="p-2 border">৳ <?= number_format($user['balance'],2); ?></td>
                            <td class="p-2 border"><?= ucfirst($user['account_status']); ?></td>
                            <td class="p-2 border space-x-2">
                                <a href="admin_account.php?toggle_status=<?= $user['id']; ?>" class="bg-yellow-500 text-white px-3 py-1 rounded hover:bg-yellow-600"><?= $user['account_status']==='active'?'Deactivate':'Activate'; ?></a>
                                <a href="admin_account.php?view=<?= $user['id']; ?>" class="bg-blue-600 text-white px-3 py-1 rounded hover:bg-blue-700">View Profile</a>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="7" class="p-2 border text-center text-gray-500">No users found</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

</div>

</body>
</html>
<?php $conn->close(); ?>
