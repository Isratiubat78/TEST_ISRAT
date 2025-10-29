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

// Fetch all users for dropdown
$users = $conn->query("SELECT id, full_name FROM users ORDER BY full_name ASC");

// Initialize filters
$filter_student = $_GET['student'] ?? '';
$filter_type = $_GET['type'] ?? '';
$filter_date = $_GET['date'] ?? '';
$filter_month = $_GET['month'] ?? '';

// Build SQL query
$sql = "SELECT t.*, u.full_name FROM transactions t JOIN users u ON t.user_id = u.id WHERE 1";
$params = [];
$types = '';

if ($filter_student) {
    $sql .= " AND t.user_id=?";
    $params[] = $filter_student;
    $types .= 'i';
}
if ($filter_type) {
    $sql .= " AND t.type=?";
    $params[] = $filter_type;
    $types .= 's';
}
if ($filter_date) {
    $sql .= " AND DATE(t.created_at)=?";
    $params[] = $filter_date;
    $types .= 's';
}
if ($filter_month) {
    $sql .= " AND MONTH(t.created_at)=? AND YEAR(t.created_at)=?";
    $month_year = explode('-', $filter_month); // format: YYYY-MM
    if(count($month_year) == 2){
        $params[] = intval($month_year[1]);
        $params[] = intval($month_year[0]);
        $types .= 'ii';
    }
}

$sql .= " ORDER BY t.created_at DESC";

$stmt = $conn->prepare($sql);
if($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$transactions = $stmt->get_result();
$stmt->close();

// CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="transactions_report.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['ID','Student','Type','Amount','Date','Description']);
    if($transactions->num_rows > 0){
        while($tx = $transactions->fetch_assoc()){
            fputcsv($output, [
                $tx['id'],
                $tx['full_name'],
                $tx['type'],
                $tx['amount'],
                $tx['created_at'],
                $tx['description']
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
<title>Admin Transactions - Rupali Bank BD</title>
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'Inter', sans-serif; background: #f1f5f9; color: #1e293b; }
.sidebar { background: linear-gradient(180deg, #0f172a 0%, #1e293b 100%); }
.nav-item { transition: all 0.3s ease; }
.nav-item:hover { background: rgba(255, 255, 255, 0.1); transform: translateX(5px); }
.nav-item.active { background: rgba(59, 130, 246, 0.2); border-left: 4px solid #3b82f6; }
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
            <p class="text-blue-300 text-xs"></p>
        </div>
    </div>
    
    <nav class="flex-1 flex flex-col gap-2">
            <a href="admin_dashboard.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
                <i class=""></i><span>Dashboard</span>
            </a>
            <a href="admin_account.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
                <i class=""></i><span>Users Account</span>
            </a>
            <a href="admin_transactions.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-white active">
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
            <a href="admin_contact.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-gray-300">
                <i class=""></i><span>Contact Request</span>
            </a>
            
        </nav>
    
    <div class="pt-4 border-t border-gray-700">
        <a href="?logout=1" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-red-400 hover:bg-red-900 hover:text-white">
            <i class=""></i><span>Logout</span>
        </a>
    </div>
</aside>

<!-- Main Content -->
<div class="flex-1 ml-64 p-6">
    <div class="max-w-6xl mx-auto bg-white p-6 rounded shadow">
        <h1 class="text-2xl font-bold mb-4">Transaction Reports & Logs</h1>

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
                <label for="type" class="font-semibold">Transaction Type</label>
                <select onchange="applyFilters()" name="type" id="type" class="border rounded p-2">
                    <option value="">All Types</option>
                    <!-- <option value="credit" <?= $filter_type=='credit'?'selected':''; ?>>Credit</option> -->
                    <option value="debit" <?= $filter_type=='debit'?'selected':''; ?>>Debit</option>
                </select>
            </div>

            <div class="flex flex-col">
                <label for="date" class="font-semibold">Specific Date</label>
                <input type="date" onchange="applyFilters()" name="date" id="date" value="<?= htmlspecialchars($filter_date); ?>" class="border rounded p-2">
            </div>

            <div class="flex flex-col">
                <label for="month" class="font-semibold">Month</label>
                <input type="month" onchange="applyFilters()" name="month" id="month" value="<?= htmlspecialchars($filter_month); ?>" class="border rounded p-2">
            </div>

            <div class="flex flex-col gap-2">
                <a id="exportCsv" href="<?= $_SERVER['PHP_SELF'].'?'.http_build_query($_GET).'&export=csv'; ?>" class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700 text-center mt-4 md:mt-0">Export CSV</a>
            </div>
        </div>

        <!-- Transactions Table -->
        <div class="overflow-x-auto">
            <table class="w-full border rounded">
                <thead class="bg-gray-200">
                    <tr>
                        <th class="p-2 border">#</th>
                        <th class="p-2 border">Student</th>
                        <th class="p-2 border">Type</th>
                        <th class="p-2 border">Amount</th>
                        <th class="p-2 border">Date</th>
                        <th class="p-2 border">Description</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($transactions->num_rows>0): $i=1; ?>
                        <?php while($tx = $transactions->fetch_assoc()): ?>
                            <tr class="text-center">
                                <td class="p-2 border"><?= $i++; ?></td>
                                <td class="p-2 border"><?= htmlspecialchars($tx['full_name']); ?></td>
                                <td class="p-2 border"><?= htmlspecialchars($tx['type']); ?></td>
                                <td class="p-2 border">৳ <?= number_format($tx['amount'],2); ?></td>
                                <td class="p-2 border"><?= htmlspecialchars($tx['created_at']); ?></td>
                                <td class="p-2 border"><?= htmlspecialchars($tx['description']); ?></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="6" class="p-2 border text-center text-gray-500">No transactions found</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function applyFilters() {
    const student = document.getElementById('student').value;
    const type = document.getElementById('type').value;
    const date = document.getElementById('date').value;
    const month = document.getElementById('month').value;

    let url = '<?= $_SERVER['PHP_SELF']; ?>?';
    if(student) url += 'student='+student+'&';
    if(type) url += 'type='+type+'&';
    if(date) url += 'date='+date+'&';
    if(month) url += 'month='+month+'&';

    document.getElementById('exportCsv').href = url + 'export=csv';
    window.location.href = url;
}
</script>

</body>
</html>
<?php $conn->close(); ?>
