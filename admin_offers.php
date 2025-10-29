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
$filter_student = $_GET['student'] ?? '';
$filter_status = $_GET['status'] ?? '';

// Fetch all users for dropdown
$users = $conn->query("SELECT id, full_name FROM users ORDER BY full_name ASC");

// Handle Add Offer
if (isset($_POST['add_offer'])) {
    $user_id = intval($_POST['user_id']);
    $offer_title = $_POST['offer_title'];
    $discount_percent = intval($_POST['discount_percent']);

    $stmt = $conn->prepare("INSERT INTO applied_offers (user_id, offer_title, discount_percent, status, applied_at) VALUES (?, ?, ?, 'active', NOW())");
    $stmt->bind_param("isi", $user_id, $offer_title, $discount_percent);
    $stmt->execute();
    $stmt->close();
    header("Location: admin_offers.php");
    exit();
}

// Handle Edit Offer
if (isset($_POST['edit_offer'])) {
    $id = intval($_POST['offer_id']);
    $offer_title = $_POST['offer_title'];
    $discount_percent = intval($_POST['discount_percent']);

    $stmt = $conn->prepare("UPDATE applied_offers SET offer_title=?, discount_percent=? WHERE id=?");
    $stmt->bind_param("sii", $offer_title, $discount_percent, $id);
    $stmt->execute();
    $stmt->close();
    header("Location: admin_offers.php");
    exit();
}

// Handle Delete Offer
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $stmt = $conn->prepare("DELETE FROM applied_offers WHERE id=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();
    header("Location: admin_offers.php");
    exit();
}

// Build SQL query for offers with filters
$sql = "SELECT ao.*, u.full_name FROM applied_offers ao JOIN users u ON ao.user_id=u.id WHERE 1";
$params = [];
$types = '';

if ($filter_student) {
    $sql .= " AND ao.user_id=?";
    $params[] = $filter_student;
    $types .= 'i';
}
if ($filter_status) {
    $sql .= " AND ao.status=?";
    $params[] = $filter_status;
    $types .= 's';
}

$sql .= " ORDER BY ao.applied_at DESC";

$stmt = $conn->prepare($sql);
if($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$offers = $stmt->get_result();
$stmt->close();

// CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="applied_offers_report.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['ID','Student','Offer Title','Discount %','Status','Applied At']);
    if($offers->num_rows > 0){
        while($o = $offers->fetch_assoc()){
            fputcsv($output, [
                $o['id'],
                $o['full_name'],
                $o['offer_title'],
                $o['discount_percent'],
                $o['status'],
                $o['applied_at']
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
<title>Admin Offers - Rupali Bank BD</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="./assetes/css/admin_offers.css">
<style>
* { margin:0; padding:0; box-sizing:border-box; }
body { font-family: 'Inter', sans-serif; background: #f1f5f9; color: #1e293b; }
.sidebar { background: linear-gradient(180deg, #0f172a 0%, #1e293b 100%); }
.nav-item { transition: all 0.3s ease; }
.nav-item:hover { background: rgba(255,255,255,0.1); transform: translateX(5px); }
.nav-item.active { background: rgba(59,130,246,0.2); border-left:4px solid #3b82f6; }
.status-active { background-color: #d1fae5; color: #065f46; padding:4px 12px; border-radius:20px; font-size:0.75rem; font-weight:500;}
.status-used { background-color: #fee2e2; color:#991b1b; padding:4px 12px; border-radius:20px; font-size:0.75rem; font-weight:500;}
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
            <p class="text-blue-300 text-xs">Admin Panel</p>
        </div>
    </div>
    <nav class="flex-1 flex flex-col gap-2">
        <a href="admin_dashboard.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
            <i class="fas fa-tachometer-alt"></i><span>Dashboard</span>
        </a>
        <a href="admin_account.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
            <i class="fas fa-users"></i><span>Users Account</span>
        </a>
        <a href="admin_transactions.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
            <i class="fas fa-exchange-alt"></i><span>Transactions</span>
        </a>
        <a href="admin_payments.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
            <i class="fas fa-file-invoice-dollar"></i><span>Payments</span>
        </a>
        <a href="admin_offers.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-white active">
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
    <div class="pt-4 border-t border-gray-700">
        <a href="?logout=1" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-red-400 hover:bg-red-900 hover:text-white">
            <i class="fas fa-sign-out-alt"></i><span>Logout</span>
        </a>
    </div>
</aside>

<!-- Main Content -->
<div class="flex-1 ml-64 p-6">
    <div class="max-w-7xl mx-auto bg-white p-6 rounded shadow">
        <h1 class="text-2xl font-bold mb-4">Manage Offers</h1>

        <!-- Filters & Export -->
        <div class="flex flex-col md:flex-row gap-4 mb-6 items-end">
            <div class="flex flex-col">
                <label for="student" class="font-semibold">Student</label>
                <select onchange="applyFilters()" name="student" id="student" class="border rounded p-2">
                    <option value="">All Students</option>
                    <?php while($u = $users->fetch_assoc()): ?>
                        <option value="<?= $u['id']; ?>" <?= $filter_student==$u['id']?'selected':''; ?>><?= htmlspecialchars($u['full_name']); ?></option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="flex flex-col">
                <label for="status" class="font-semibold">Status</label>
                <select onchange="applyFilters()" name="status" id="status" class="border rounded p-2">
                    <option value="">All Status</option>
                    <option value="active" <?= $filter_status=='active'?'selected':''; ?>>Active</option>
                    <option value="used" <?= $filter_status=='used'?'selected':''; ?>>Used</option>
                </select>
            </div>
            <div class="flex flex-col gap-2">
                <a id="exportCsv" href="<?= $_SERVER['PHP_SELF'].'?'.http_build_query($_GET).'&export=csv'; ?>" class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700 text-center mt-4 md:mt-0">Export CSV</a>
            </div>
        </div>

        <!-- Offers Table -->
        <div class="overflow-x-auto">
            <table class="w-full border rounded">
                <thead class="bg-gray-200">
                    <tr>
                        <th class="p-2 border">#</th>
                        <th class="p-2 border">Student</th>
                        <th class="p-2 border">Offer Title</th>
                        <th class="p-2 border">Discount %</th>
                        <th class="p-2 border">Status</th>
                        <th class="p-2 border">Applied At</th>
                        <th class="p-2 border">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($offers->num_rows>0): $i=1; ?>
                        <?php while($o = $offers->fetch_assoc()): ?>
                            <tr class="text-center hover:bg-gray-50">
                                <td class="p-2 border"><?= $i++; ?></td>
                                <td class="p-2 border"><?= htmlspecialchars($o['full_name']); ?></td>
                                <td class="p-2 border"><?= htmlspecialchars($o['offer_title']); ?></td>
                                <td class="p-2 border"><?= $o['discount_percent']; ?>%</td>
                                <td class="p-2 border">
                                    <?php if($o['status']=='active'): ?>
                                        <span class="status-active">Active</span>
                                    <?php else: ?>
                                        <span class="status-used">Used</span>
                                    <?php endif; ?>
                                </td>
                                <td class="p-2 border"><?= $o['applied_at']; ?></td>
                                <td class="p-2 border">
                                    <div class="flex justify-center gap-2">
                                        <a href="admin_offers.php?delete=<?= $o['id']; ?>" class="text-red-600 hover:text-red-800" onclick="return confirm('Are you sure?')">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                        <button class="text-blue-600 hover:text-blue-800" onclick="openEditModal(<?= $o['id']; ?>, '<?= htmlspecialchars($o['offer_title']); ?>', <?= $o['discount_percent']; ?>)">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="7" class="p-2 border text-center text-gray-500">No offers found</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Add Offer Form -->
        <div class="bg-white p-6 rounded-lg shadow mt-6">
            <h2 class="text-xl font-semibold mb-4">Add New Offer</h2>
            <form action="" method="POST" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">User</label>
                    <select name="user_id" class="w-full border border-gray-300 rounded-md px-3 py-2">
                        <?php $users = $conn->query("SELECT id, full_name FROM users ORDER BY full_name ASC"); while($user = $users->fetch_assoc()): ?>
                            <option value="<?= $user['id']; ?>"><?= htmlspecialchars($user['full_name']); ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Offer Title</label>
                    <input type="text" name="offer_title" class="w-full border border-gray-300 rounded-md px-3 py-2" required>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Discount %</label>
                    <input type="number" name="discount_percent" min="1" max="100" class="w-full border border-gray-300 rounded-md px-3 py-2" required>
                </div>
                <div class="md:col-span-3">
                    <button type="submit" name="add_offer" class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700 mt-2">
                        <i class="fas fa-plus mr-2"></i>Add Offer
                    </button>
                </div>
            </form>
        </div>

    </div>
</div>

<!-- Edit Offer Modal -->
<div id="editModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 hidden">
    <div class="bg-white rounded-lg shadow-lg w-full max-w-md mx-4">
        <div class="p-6 border-b border-gray-200">
            <h3 class="text-xl font-semibold text-gray-800">Edit Offer</h3>
        </div>
        <form id="editForm" method="POST" class="p-6">
            <input type="hidden" name="offer_id" id="editOfferId">
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-1">Offer Title</label>
                <input type="text" name="offer_title" id="editOfferTitle" class="w-full border border-gray-300 rounded-md px-3 py-2" required>
            </div>
            <div class="mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-1">Discount %</label>
                <input type="number" name="discount_percent" id="editDiscountPercent" class="w-full border border-gray-300 rounded-md px-3 py-2" min="1" max="100" required>
            </div>
            <div class="flex justify-end space-x-3">
                <button type="button" onclick="closeEditModal()" class="px-4 py-2 border rounded-md text-gray-700 hover:bg-gray-50">Cancel</button>
                <button type="submit" name="edit_offer" class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">Update Offer</button>
            </div>
        </form>
    </div>
</div>

<script>
function applyFilters() {
    const student = document.getElementById('student').value;
    const status = document.getElementById('status').value;

    let url = '<?= $_SERVER['PHP_SELF']; ?>?';
    if(student) url += 'student='+student+'&';
    if(status) url += 'status='+status+'&';
    document.getElementById('exportCsv').href = url + 'export=csv';
    window.location.href = url;
}

function openEditModal(id, title, discount) {
    document.getElementById('editOfferId').value = id;
    document.getElementById('editOfferTitle').value = title;
    document.getElementById('editDiscountPercent').value = discount;
    document.getElementById('editModal').classList.remove('hidden');
}

function closeEditModal() {
    document.getElementById('editModal').classList.add('hidden');
}

document.getElementById('editModal').addEventListener('click', function(e) {
    if(e.target === this) closeEditModal();
});
</script>
</body>
</html>
<?php $conn->close(); ?>
