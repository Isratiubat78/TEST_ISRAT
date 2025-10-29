<?php
session_start();

// Check admin authentication
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// DB Connection
$conn = new mysqli("localhost", "root", "", "rupali_bank_bd");
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

// Handle security settings update
if (isset($_POST['update_settings'])) {
    $user_id = intval($_POST['user_id']);
    $two_factor_auth = isset($_POST['two_factor_auth']) ? 1 : 0;
    $login_alerts = isset($_POST['login_alerts']) ? 1 : 0;
    $transaction_alerts = isset($_POST['transaction_alerts']) ? 1 : 0;
    $biometric_login = isset($_POST['biometric_login']) ? 1 : 0;

    $stmt = $conn->prepare("UPDATE user_security_settings SET two_factor_auth=?, login_alerts=?, transaction_alerts=?, biometric_login=? WHERE user_id=?");
    $stmt->bind_param("iiiii", $two_factor_auth, $login_alerts, $transaction_alerts, $biometric_login, $user_id);
    if ($stmt->execute()) {
        $success_msg = "Security settings updated successfully for User ID: $user_id.";
    } else {
        $error_msg = "Failed to update settings.";
    }
    $stmt->close();
}

// Fetch all users' security settings
$security_result = $conn->query("
    SELECT u.id AS user_id, u.full_name, s.*
    FROM users u
    LEFT JOIN user_security_settings s ON u.id=s.user_id
    ORDER BY u.id DESC
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Security - Rupali Bank BD</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
.sidebar { background: linear-gradient(180deg, #0f172a 0%, #1e293b 100%); }
.nav-item { transition: all 0.3s ease; }
.nav-item:hover { background: rgba(255,255,255,0.1); transform: translateX(5px); }
.nav-item.active { background: rgba(59,130,246,0.2); border-left:4px solid #3b82f6; }
</style>
</head>
<body class="flex bg-gray-100 text-gray-800">

<!-- Sidebar -->
<aside class="sidebar w-64 min-h-screen fixed left-0 top-0 p-6 flex flex-col text-white">
    <div class="mb-10 flex items-center gap-3">
        <div class="logo-container w-12 h-12 rounded-lg bg-blue-600 flex items-center justify-center">
            <span class="text-white text-xl font-bold">RB</span>
        </div>
        <div>
            <h1 class="text-white text-lg font-bold">Rupali Smart eBanking</h1>
            <p class="text-blue-300 text-xs">Admin Panel</p>
        </div>
    </div>
    <nav class="flex-1 flex flex-col gap-2">
            <a href="admin_dashboard.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
                <i class=""></i><span>Dashboard</span>
            </a>
            <a href="admin_account.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
                <i class=""></i><span>Users Account</span>
            </a>
            <a href="admin_transactions.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
                <i class=""></i><span>Transactions</span>
            </a>
            <a href="admin_payments.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
                <i class=""></i><span>Payments</span>
            </a>
            <a href="admin_offers.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
                <i class=""></i><span>Offers</span>
            </a>
            <a href="admin_cards.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
                <i class=""></i><span>Cards</span>
            </a>
            <a href="admin_security.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-white active">
                <i class=""></i><span>Security</span>
            </a>
            <a href="admin_contact.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
                <i class=""></i><span>Contact Request</span>
            </a>
            
        </nav>
    <div class="pt-4 border-t border-gray-700">
        <a href="?logout=1" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-red-400 hover:bg-red-900 hover:text-white">
            <i class="fas fa-sign-out-alt"></i><span>Logout</span>
        </a>
    </div>
</aside>

<!-- Main Content -->
<div class="flex-1 ml-64 p-6">
    <div class="max-w-7xl mx-auto bg-white p-6 rounded shadow">
        <h1 class="text-2xl font-bold mb-4">Manage Security Settings</h1>

        <?php if(isset($success_msg)): ?>
            <div class="bg-green-200 text-green-800 p-3 mb-4 rounded"><?= htmlspecialchars($success_msg); ?></div>
        <?php elseif(isset($error_msg)): ?>
            <div class="bg-red-200 text-red-800 p-3 mb-4 rounded"><?= htmlspecialchars($error_msg); ?></div>
        <?php endif; ?>

        <div class="overflow-x-auto">
            <table class="w-full border rounded">
                <thead class="bg-gray-200">
                    <tr class="text-center">
                        <th class="p-2 border">#</th>
                        <th class="p-2 border">User</th>
                        <th class="p-2 border">2FA</th>
                        <th class="p-2 border">Login Alerts</th>
                        <th class="p-2 border">Transaction Alerts</th>
                        <th class="p-2 border">Biometric Login</th>
                        <th class="p-2 border">Last Password Change</th>
                        <th class="p-2 border">Failed Logins</th>
                        <th class="p-2 border">Account Locked Until</th>
                        <th class="p-2 border">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($security_result->num_rows > 0): $i = 1; ?>
                        <?php while($sec = $security_result->fetch_assoc()): ?>
                            <tr class="text-center hover:bg-gray-50">
                                <td class="p-2 border"><?= $i++; ?></td>
                                <td class="p-2 border"><?= htmlspecialchars($sec['full_name']); ?></td>
                                <form method="post">
                                    <input type="hidden" name="user_id" value="<?= $sec['user_id']; ?>">
                                    <td class="p-2 border"><input type="checkbox" name="two_factor_auth" class="h-5 w-5" <?= $sec['two_factor_auth']?'checked':'' ?>></td>
                                    <td class="p-2 border"><input type="checkbox" name="login_alerts" class="h-5 w-5" <?= $sec['login_alerts']?'checked':'' ?>></td>
                                    <td class="p-2 border"><input type="checkbox" name="transaction_alerts" class="h-5 w-5" <?= $sec['transaction_alerts']?'checked':'' ?>></td>
                                    <td class="p-2 border"><input type="checkbox" name="biometric_login" class="h-5 w-5" <?= $sec['biometric_login']?'checked':'' ?>></td>
                                    <td class="p-2 border"><?= htmlspecialchars($sec['last_password_change']); ?></td>
                                    <td class="p-2 border"><?= htmlspecialchars($sec['failed_login_attempts']); ?></td>
                                    <td class="p-2 border"><?= htmlspecialchars($sec['account_locked_until'] ?? '-'); ?></td>
                                    <td class="p-2 border">
                                        <button type="submit" name="update_settings" class="bg-blue-600 text-white px-3 py-1 rounded hover:bg-blue-700">
                                            <i class="fas fa-save mr-1"></i>Update
                                        </button>
                                    </td>
                                </form>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="10" class="p-2 border text-center text-gray-500">No security settings found</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

</body>
</html>
<?php $conn->close(); ?>
