<?php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$servername = "localhost";
$db_username = "root";
$db_password = "";
$database = "rupali_bank_bd";

$conn = new mysqli($servername, $db_username, $db_password, $database);
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

// Handle account status toggle
if(isset($_GET['toggle_status'])) {
    $uid = intval($_GET['toggle_status']);
    $stmt = $conn->prepare("SELECT account_status FROM users WHERE id=?");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if($user){
        $new_status = ($user['account_status']==='active')?'inactive':'active';
        $stmt = $conn->prepare("UPDATE users SET account_status=? WHERE id=?");
        $stmt->bind_param("si",$new_status,$uid);
        $stmt->execute();
        $stmt->close();
        header("Location: admin_account.php");
        exit();
    }
}

// Fetch all users
$sql_users = "SELECT * FROM users ORDER BY id DESC";
$result_users = $conn->query($sql_users);

// View profile
$view_user = null;
$transactions = null;
if(isset($_GET['view'])) {
    $vid = intval($_GET['view']);
    $stmt = $conn->prepare("SELECT * FROM users WHERE id=?");
    $stmt->bind_param("i", $vid);
    $stmt->execute();
    $view_user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $stmt = $conn->prepare("SELECT id,type,amount,created_at FROM transactions WHERE user_id=? ORDER BY created_at DESC");
    $stmt->bind_param("i", $vid);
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
<title>Admin - User Accounts</title>
<script src="https://cdn.tailwindcss.com"></script>
<style>
.sidebar { background-color: #1f2937; min-height:100vh; width:250px; }
.sidebar a { display:block; padding:0.75rem 1rem; color:white; font-weight:500; border-radius:0.5rem; margin-bottom:0.25rem; }
.sidebar a:hover { background-color: #374151; }
.header { background-color:#fff; padding:1rem; display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #e5e7eb;}
.main { flex:1; padding:2rem; }
.card { background-color: #fff; padding:2rem; border-radius:1rem; box-shadow:0 10px 25px rgba(0,0,0,0.1); margin-bottom:1.5rem; }
.user-avatar { width:40px; height:40px; background-color:#2563eb; border-radius:9999px; color:white; display:flex; align-items:center; justify-content:center; font-weight:bold; }
tr:hover { background-color: #f3f4f6; transition: all 0.2s ease; }
</style>
</head>
<body class="flex">

<!-- Sidebar -->
<aside class="sidebar flex flex-col p-6">
    <div class="text-white font-bold text-2xl mb-10 flex items-center gap-3 pt-2">
        <div class="w-12 h-12 bg-white text-blue-700 flex items-center justify-center rounded-full shadow-lg">RB</div>
        Admin
    </div>
    <nav class="flex flex-col gap-2">
        <a href="admin_dashboard.php">Dashboard</a>
        <a href="transactions_page.php">Transactions</a>
        <a href="logout.php" class="text-red-400">Logout</a>
    </nav>
</aside>

<div class="flex-1 flex flex-col">
    <!-- Header -->
    <div class="header">
        <h1 class="text-2xl font-semibold">User Accounts</h1>
        <div class="flex items-center gap-4">
            <span class="user-avatar"><?= strtoupper(substr($_SESSION['user_name'],0,1)); ?></span>
            <div class="flex flex-col">
                <span class="font-medium"><?= htmlspecialchars($_SESSION['user_name']); ?></span>
                <span class="text-sm text-gray-500"><?= htmlspecialchars($_SESSION['user_email']); ?></span>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main">
        <?php if($view_user): ?>
        <!-- Profile + Transactions -->
        <div class="card">
            <h2 class="text-3xl font-bold mb-4 text-center">Profile Details</h2>
            <div class="flex flex-col md:flex-row items-center gap-6">
                <?php $img_path = !empty($view_user['profile_image'])?"uploads/".$view_user['profile_image']:""; ?>
                <img src="<?= htmlspecialchars($img_path); ?>" class="w-32 h-32 rounded-full object-cover shadow-lg" alt="Profile Image">
                <div class="space-y-2 text-gray-700">
                    <p><strong>Name:</strong> <?= htmlspecialchars($view_user['full_name']); ?></p>
                    <p><strong>Student ID:</strong> <?= htmlspecialchars($view_user['student_id']); ?></p>
                    <p><strong>Account #:</strong> <?= htmlspecialchars($view_user['account_number']); ?></p>
                    <p><strong>Email:</strong> <?= htmlspecialchars($view_user['email']); ?></p>
                    <p><strong>Phone:</strong> <?= htmlspecialchars($view_user['phone']); ?></p>
                    <p><strong>Address:</strong> <?= htmlspecialchars($view_user['address']); ?></p>
                    <p><strong>Account Type:</strong> <?= htmlspecialchars($view_user['account_type']); ?></p>
                    <p><strong>Status:</strong> 
                        <span class="<?= ($view_user['account_status']==='active')?'text-green-600 font-semibold':'text-red-600 font-semibold'; ?>">
                        <?= htmlspecialchars($view_user['account_status']); ?></span></p>
                    <p><strong>Created At:</strong> <?= $view_user['created_at']; ?></p>
                </div>
            </div>
        </div>

        <div class="card">
            <h2 class="text-2xl font-semibold mb-3">Transactions History</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-sm border border-gray-300 rounded">
                    <thead class="bg-gray-200">
                        <tr>
                            <th class="p-2 border">ID</th>
                            <th class="p-2 border">Type</th>
                            <th class="p-2 border">Amount</th>
                            <th class="p-2 border">Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if($transactions && $transactions->num_rows>0): $i=1; while($tx=$transactions->fetch_assoc()): ?>
                        <tr>
                            <td class="p-2 border"><?= $i++; ?></td>
                            <td class="p-2 border"><?= htmlspecialchars($tx['type']); ?></td>
                            <td class="p-2 border">৳ <?= number_format($tx['amount'],2); ?></td>
                            <td class="p-2 border"><?= $tx['created_at']; ?></td>
                        </tr>
                        <?php endwhile; else: ?>
                        <tr><td colspan="4" class="text-center p-2">No transactions found</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="text-center mt-6">
                <a href="admin_account.php" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded transition">Back to Users</a>
            </div>
        </div>

        <?php else: ?>
        <!-- Users List -->
        <div class="card">
            <table class="w-full border rounded">
                <thead class="bg-gray-200">
                    <tr>
                        <th class="p-2 border">#</th>
                        <th class="p-2 border">Name</th>
                        <th class="p-2 border">Email</th>
                        <th class="p-2 border">Account #</th>
                        <th class="p-2 border">Balance</th>
                        <th class="p-2 border">Status</th>
                        <th class="p-2 border">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($result_users->num_rows>0): $i=1; while($user=$result_users->fetch_assoc()): ?>
                    <tr class="text-center">
                        <td class="p-2 border"><?= $i++; ?></td>
                        <td class="p-2 border"><?= htmlspecialchars($user['full_name']); ?></td>
                        <td class="p-2 border"><?= htmlspecialchars($user['email']); ?></td>
                        <td class="p-2 border"><?= htmlspecialchars($user['account_number']); ?></td>
                        <td class="p-2 border">৳ <?= number_format($user['balance'],2); ?></td>
                        <td class="p-2 border"><?= ucfirst($user['account_status']); ?></td>
                        <td class="p-2 border space-x-2">
                            <a href="admin_account.php?toggle_status=<?= $user['id']; ?>" class="bg-yellow-500 text-white px-3 py-1 rounded hover:bg-yellow-600"><?= ($user['account_status']==='active')?'Deactivate':'Activate'; ?></a>
                            <a href="admin_account.php?view=<?= $user['id']; ?>" class="bg-blue-600 text-white px-3 py-1 rounded hover:bg-blue-700">View Profile</a>
                        </td>
                    </tr>
                    <?php endwhile; else: ?>
                    <tr><td colspan="7" class="text-center p-2">No users found</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php $conn->close(); ?>
</body>
</html>
