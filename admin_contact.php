<?php
session_start();

// Admin Authentication Check
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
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
$conn->set_charset("utf8mb4");

// Handle Admin Reply
if (isset($_POST['send_reply'])) {
    $id = intval($_POST['id']);
    $reply = trim($_POST['admin_response']);
    $status = $_POST['status'];

    $stmt = $conn->prepare("UPDATE contact_messages 
        SET admin_response=?, status=?, is_admin_response=1, updated_at=NOW() 
        WHERE id=?");
    $stmt->bind_param("ssi", $reply, $status, $id);

    if ($stmt->execute()) {
        $success_msg = "Reply sent successfully!";
    } else {
        $error_msg = "Failed to send reply.";
    }
    $stmt->close();
}

// Fetch contact messages
$result_contacts = $conn->query("SELECT * FROM contact_messages ORDER BY created_at DESC");

$full_name = $_SESSION['user_name'] ?? "Administrator";
$user_role = $_SESSION['user_role'] ?? "Super Admin";
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin - Contact Messages</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'Inter', sans-serif; background: #f1f5f9; color: #1e293b; }
.sidebar { background: linear-gradient(180deg, #0f172a 0%, #1e293b 100%); }
.nav-item { transition: all 0.3s ease; }
.nav-item:hover { background: rgba(255, 255, 255, 0.1); transform: translateX(5px); }
.nav-item.active { background: rgba(59, 130, 246, 0.2); border-left: 4px solid #3b82f6; }
.table-container { overflow-x:auto; background: white; border-radius: 16px; padding: 1.5rem; box-shadow: 0 1px 3px rgba(0,0,0,0.1); border:1px solid #e2e8f0; }
</style>
</head>
<body class="flex">

<!-- Sidebar -->
<aside class="sidebar w-64 min-h-screen fixed left-0 top-0 p-6 flex flex-col z-40">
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
        <a href="admin_security.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
            <i class=""></i><span>Security</span>
        </a>
        <a href="admin_contact.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-white active">
            <i class=""></i><span>Contact Messages</span>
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
        <h1 class="text-2xl font-bold mb-4">Contact Messages</h1>

        <?php if(isset($success_msg)): ?>
            <div class="bg-green-200 text-green-800 p-3 mb-4 rounded"><?= $success_msg; ?></div>
        <?php elseif(isset($error_msg)): ?>
            <div class="bg-red-200 text-red-800 p-3 mb-4 rounded"><?= $error_msg; ?></div>
        <?php endif; ?>

        <div class="table-container">
            <table class="min-w-full border-collapse">
                <thead class="bg-gray-200">
                    <tr>
                        <th class="p-2 border">#</th>
                        <th class="p-2 border">User ID</th>
                        <th class="p-2 border">Subject</th>
                        <th class="p-2 border">Message</th>
                        <th class="p-2 border">Priority</th>
                        <th class="p-2 border">Status</th>
                        <th class="p-2 border">Admin Response</th>
                        <th class="p-2 border">Created At</th>
                        <th class="p-2 border">Updated At</th>
                        <th class="p-2 border">Reply</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($result_contacts->num_rows>0): $i=1; ?>
                        <?php while($row=$result_contacts->fetch_assoc()): ?>
                        <tr class="text-center hover:bg-gray-50 align-top">
                            <td class="p-2 border"><?= $i++; ?></td>
                            <td class="p-2 border"><?= htmlspecialchars($row['user_id']); ?></td>
                            <td class="p-2 border"><?= htmlspecialchars($row['subject']); ?></td>
                            <td class="p-2 border"><?= htmlspecialchars($row['message']); ?></td>
                            <td class="p-2 border"><?= $row['priority']; ?></td>
                            <td class="p-2 border"><?= $row['status']; ?></td>
                            <td class="p-2 border text-sm"><?= nl2br(htmlspecialchars($row['admin_response'])); ?></td>
                            <td class="p-2 border"><?= $row['created_at']; ?></td>
                            <td class="p-2 border"><?= $row['updated_at']; ?></td>
                            <td class="p-2 border">
                                <form method="post" class="flex flex-col gap-2">
                                    <input type="hidden" name="id" value="<?= $row['id']; ?>">
                                    <textarea name="admin_response" rows="2" class="w-40 border rounded p-1 text-sm" placeholder="Type reply..."><?= htmlspecialchars($row['admin_response']); ?></textarea>
                                    <select name="status" class="w-40 border rounded p-1 text-sm">
                                        <option value="pending" <?= $row['status']=='pending'?'selected':''; ?>>Pending</option>
                                        <option value="in-progress" <?= $row['status']=='in-progress'?'selected':''; ?>>In Progress</option>
                                        <option value="resolved" <?= $row['status']=='resolved'?'selected':''; ?>>Resolved</option>
                                    </select>
                                    <button type="submit" name="send_reply" class="bg-blue-600 text-white px-2 py-1 rounded hover:bg-blue-700 text-sm">Send</button>
                                </form>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="10" class="p-2 border text-center text-gray-500">No contact messages found</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

</body>
</html>
