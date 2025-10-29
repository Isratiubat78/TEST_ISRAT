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

// Initialize filters
$filter_user = $_GET['user'] ?? '';
$filter_status = $_GET['status'] ?? '';

// Fetch all users for dropdown
$users = $conn->query("SELECT id, full_name FROM users ORDER BY full_name ASC");

// Handle card actions
if (isset($_GET['action'], $_GET['id'])) {
    $id = intval($_GET['id']);
    $action = $_GET['action'];

    $stmt = $conn->prepare("SELECT user_id FROM cards WHERE id=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $card_user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($card_user) {
        $user_id = $card_user['user_id'];
        $notification = '';
        $stmt = null;

        switch($action){
            case 'approve':
                $stmt = $conn->prepare("UPDATE cards SET status='active' WHERE id=?");
                $notification = "Your card request has been approved!";
                break;
            case 'reject':
                $stmt = $conn->prepare("UPDATE cards SET status='expired' WHERE id=?");
                $notification = "Your card request has been rejected.";
                break;
            case 'block':
                $stmt = $conn->prepare("UPDATE cards SET status='blocked' WHERE id=?");
                $notification = "Your card has been blocked by admin.";
                break;
            case 'unblock':
                $stmt = $conn->prepare("UPDATE cards SET status='active' WHERE id=?");
                $notification = "Your card has been unblocked by admin.";
                break;
        }

        if($stmt){
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();

            // Insert notification
            if($notification){
                $stmt2 = $conn->prepare("INSERT INTO user_notifications (user_id, message) VALUES (?, ?)");
                $stmt2->bind_param("is", $user_id, $notification);
                $stmt2->execute();
                $stmt2->close();
            }

            header("Location: admin_cards.php");
            exit();
        }
    }
}

// Build SQL query with filters
$sql = "SELECT c.*, u.full_name, u.account_number FROM cards c LEFT JOIN users u ON c.user_id=u.id WHERE 1";
$params = [];
$types = '';

if($filter_user){
    $sql .= " AND c.user_id=?";
    $params[] = $filter_user;
    $types .= 'i';
}
if($filter_status){
    $sql .= " AND c.status=?";
    $params[] = $filter_status;
    $types .= 's';
}

$sql .= " ORDER BY c.id DESC";

$stmt = $conn->prepare($sql);
if($params){
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result_cards = $stmt->get_result();
$stmt->close();

// CSV Export
if(isset($_GET['export']) && $_GET['export']=='csv'){
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="cards_report.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['ID','User','Account Number','Card Number','Type','Brand','Status']);
    if($result_cards->num_rows>0){
        while($c = $result_cards->fetch_assoc()){
            fputcsv($output, [
                $c['id'],
                $c['full_name'],
                $c['account_number'],
                $c['card_number'],
                $c['card_type'],
                $c['card_brand'],
                $c['status']
            ]);
        }
    }
    fclose($output);
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Cards - Rupali Bank BD</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
body{font-family:'Inter',sans-serif;background:#f1f5f9;color:#1e293b;}
.sidebar{background:linear-gradient(180deg,#0f172a 0%,#1e293b 100%);}
.nav-item{transition:all 0.3s ease;}
.nav-item:hover{background:rgba(255,255,255,0.1);transform:translateX(5px);}
.nav-item.active{background:rgba(59,130,246,0.2);border-left:4px solid #3b82f6;}
</style>
</head>
<body class="flex">

<!-- Sidebar -->
<aside class="sidebar w-64 min-h-screen fixed left-0 top-0 p-6 flex flex-col z-40 text-white">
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
        <a href="admin_cards.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-white active">
            <i class=""></i><span>Cards</span>
        </a>
        <a href="admin_security.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
            <i class=""></i><span>Security</span>
        </a>
        <a href="admin_contact.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
            <i class=""></i><span>Contact Request</span>
        </a>
        
    </nav>
    <div class="pt-4 border-t border-gray-700">
        <a href="?logout=1" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-red-400 hover:bg-red-900 hover:text-white">Logout</a>
    </div>
</aside>

<!-- Main Content -->
<div class="flex-1 ml-64 p-6">
    <h1 class="text-2xl font-bold mb-4">Manage Cards</h1>

    <!-- Cards Table -->
    <div class="overflow-x-auto bg-white p-4 rounded shadow">
        <table class="w-full border-collapse text-center">
            <thead class="bg-gray-100">
                <tr>
                    <th class="border p-2">#</th>
                    <th class="border p-2">User</th>
                    <th class="border p-2">Account Number</th>
                    <th class="border p-2">Card Number</th>
                    <th class="border p-2">Type</th>
                    <th class="border p-2">Brand</th>
                    <th class="border p-2">Status</th>
                    <th class="border p-2">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if($result_cards->num_rows>0): $i=1; while($c=$result_cards->fetch_assoc()): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="border p-2"><?= $i++; ?></td>
                        <td class="border p-2"><?= htmlspecialchars($c['full_name']); ?></td>
                        <td class="border p-2"><?= htmlspecialchars($c['account_number']); ?></td>
                        <td class="border p-2"><?= htmlspecialchars($c['card_number']); ?></td>
                        <td class="border p-2"><?= ucfirst($c['card_type']); ?></td>
                        <td class="border p-2"><?= ucfirst($c['card_brand']); ?></td>
                        <td class="border p-2"><?= ucfirst($c['status']); ?></td>
                        <td class="border p-2 space-x-1">
                            <?php if($c['status']=='active'): ?>
                                <a href="?action=block&id=<?= $c['id']; ?>" class="bg-yellow-500 text-white px-2 py-1 rounded hover:bg-yellow-600">Block</a>
                            <?php elseif($c['status']=='blocked'): ?>
                                <a href="?action=unblock&id=<?= $c['id']; ?>" class="bg-green-600 text-white px-2 py-1 rounded hover:bg-green-700">Unblock</a>
                            <?php elseif($c['status']=='expired'): ?>
                                <a href="?action=approve&id=<?= $c['id']; ?>" class="bg-blue-600 text-white px-2 py-1 rounded hover:bg-blue-700">Approve</a>
                            <?php endif; ?>
                            <a href="?action=reject&id=<?= $c['id']; ?>" class="bg-red-600 text-white px-2 py-1 rounded hover:bg-red-700">Reject</a>
                        </td>
                    </tr>
                <?php endwhile; else: ?>
                    <tr><td colspan="8" class="border p-2 text-gray-500">No cards found</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function applyFilters(){
    const user = document.getElementById('user').value;
    const status = document.getElementById('status').value;
    let url = '<?= $_SERVER['PHP_SELF']; ?>?';
    if(user) url += 'user='+user+'&';
    if(status) url += 'status='+status+'&';
    document.getElementById('exportCsv').href = url+'export=csv';
    window.location.href = url;
}
</script>

</body>
</html>
<?php $conn->close(); ?>
