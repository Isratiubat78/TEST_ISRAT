<?php
session_start();

// Enhanced session validation
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// Logout Handler
if (isset($_GET['logout'])) {
    session_unset();
    session_destroy();
    header("Location: login.php");
    exit();
}

// User Information with proper validation
$full_name = isset($_SESSION['user_name']) ? $_SESSION['user_name'] : "Administrator";
$email = isset($_SESSION['user_email']) ? $_SESSION['user_email'] : "admin@example.com";
$user_role = isset($_SESSION['user_role']) ? $_SESSION['user_role'] : "Super Admin";
$user_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 1;

// Database Connection
try {
    $conn = new mysqli("localhost", "root", "", "rupali_bank_bd");
    if ($conn->connect_error) {
        throw new Exception("Database connection failed: " . $conn->connect_error);
    }
    $conn->set_charset("utf8mb4");
} catch (Exception $e) {
    die("System error. Please contact administrator.");
}

// Handle Report Generation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_report'])) {
    $report_type = $_POST['report_type'] ?? 'user_summary';
    $start_date = $_POST['start_date'] ?? date('Y-m-01');
    $end_date = $_POST['end_date'] ?? date('Y-m-d');
    
    // Generate report data
    $report_data = [];
    $report_name = "";
    
    switch($report_type) {
        case 'user_summary':
            $report_name = "User_Summary_Report_" . date('Y_m_d');
            $report_data = generateUserSummaryReport($conn, $start_date, $end_date);
            break;
        case 'transaction_summary':
            $report_name = "Transaction_Summary_Report_" . date('Y_m_d');
            $report_data = generateTransactionSummaryReport($conn, $start_date, $end_date);
            break;
        case 'financial_summary':
            $report_name = "Financial_Summary_Report_" . date('Y_m_d');
            $report_data = generateFinancialSummaryReport($conn, $start_date, $end_date);
            break;
    }
    
    // Generate file
    $file_path = generateReportFile($report_data, $report_name, $report_type);
    
    if ($file_path) {
        // Save to database
        $stmt = $conn->prepare("INSERT INTO generated_reports (report_type, report_name, generated_by, file_path) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssis", $report_type, $report_name, $user_id, $file_path);
        
        if ($stmt->execute()) {
            $_SESSION['report_success'] = "Report generated successfully!";
            $_SESSION['report_file'] = $file_path;
        }
        $stmt->close();
    }
    
    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}

// Handle Notification Sending
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_notification'])) {
    $notification_message = $_POST['notification_message'] ?? '';
    $notification_type = $_POST['notification_type'] ?? 'info';
    
    if (!empty($notification_message)) {
        // Save notification to database
        $stmt = $conn->prepare("INSERT INTO notifications (title, message, type, target_audience, created_by) VALUES (?, ?, ?, 'all', ?)");
        $title = "Admin Notification - " . date('M j, Y');
        $stmt->bind_param("sssi", $title, $notification_message, $notification_type, $user_id);
        
        if ($stmt->execute()) {
            $_SESSION['notification_success'] = "Notification sent successfully to all users!";
        }
        $stmt->close();
    }
    
    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}

// Report generation functions
function generateUserSummaryReport($conn, $start_date, $end_date) {
    $data = [];
    
    $sql = "SELECT COUNT(*) as total_users FROM users";
    $result = $conn->query($sql);
    $data['total_users'] = $result->fetch_assoc()['total_users'];
    
    $sql = "SELECT COUNT(*) as active_users FROM users WHERE account_status='active'";
    $result = $conn->query($sql);
    $data['active_users'] = $result->fetch_assoc()['active_users'];
    
    $sql = "SELECT COUNT(*) as new_users FROM users WHERE DATE(created_at) BETWEEN ? AND ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ss", $start_date, $end_date);
    $stmt->execute();
    $result = $stmt->get_result();
    $data['new_users'] = $result->fetch_assoc()['new_users'];
    
    $data['start_date'] = $start_date;
    $data['end_date'] = $end_date;
    $data['report_title'] = "User Summary Report";
    
    return $data;
}

function generateTransactionSummaryReport($conn, $start_date, $end_date) {
    $data = [];
    
    $sql = "SELECT COUNT(*) as total_transactions FROM transactions WHERE DATE(date) BETWEEN ? AND ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ss", $start_date, $end_date);
    $stmt->execute();
    $result = $stmt->get_result();
    $data['total_transactions'] = $result->fetch_assoc()['total_transactions'];
    
    $sql = "SELECT COALESCE(SUM(amount), 0) as total_amount FROM transactions WHERE DATE(date) BETWEEN ? AND ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ss", $start_date, $end_date);
    $stmt->execute();
    $result = $stmt->get_result();
    $data['total_amount'] = $result->fetch_assoc()['total_amount'];
    
    $data['start_date'] = $start_date;
    $data['end_date'] = $end_date;
    $data['report_title'] = "Transaction Summary Report";
    
    return $data;
}

function generateFinancialSummaryReport($conn, $start_date, $end_date) {
    $data = [];
    
    $sql = "SELECT COALESCE(SUM(balance), 0) as total_balance FROM users WHERE account_status='active'";
    $result = $conn->query($sql);
    $data['total_balance'] = $result->fetch_assoc()['total_balance'];
    
    $data['start_date'] = $start_date;
    $data['end_date'] = $end_date;
    $data['report_title'] = "Financial Summary Report";
    
    return $data;
}

function generateReportFile($data, $report_name, $report_type) {
    $reports_dir = __DIR__ . '/reports/';
    if (!is_dir($reports_dir)) {
        mkdir($reports_dir, 0777, true);
    }
    
    $filename = $report_name . '.txt';
    $file_path = $reports_dir . $filename;
    
    $content = "RUPAli BANK BANGLADESH\n";
    $content .= "========================\n";
    $content .= $data['report_title'] . "\n";
    $content .= "Period: " . $data['start_date'] . " to " . $data['end_date'] . "\n";
    $content .= "Generated on: " . date('Y-m-d H:i:s') . "\n";
    $content .= "========================\n\n";
    
    switch($report_type) {
        case 'user_summary':
            $content .= "Total Users: " . $data['total_users'] . "\n";
            $content .= "Active Users: " . $data['active_users'] . "\n";
            $content .= "New Users: " . $data['new_users'] . "\n";
            break;
            
        case 'transaction_summary':
            $content .= "Total Transactions: " . $data['total_transactions'] . "\n";
            $content .= "Total Amount: ৳" . number_format($data['total_amount'], 2) . "\n";
            break;
            
        case 'financial_summary':
            $content .= "Total Bank Balance: ৳" . number_format($data['total_balance'], 2) . "\n";
            break;
    }
    
    $content .= "\n\n--- END OF REPORT ---";
    
    if (file_put_contents($file_path, $content)) {
        return 'reports/' . $filename;
    }
    
    return false;
}

// Fetch Dashboard Statistics
$stats = [
    'total_accounts' => 0,
    'active_accounts' => 0,
    'inactive_accounts' => 0,
    'total_balance' => 0,
    'transactions_today' => 0,
    'transactions_monthly' => 0,
    'transactions_weekly' => 0,
    'transactions_yearly' => 0
];

$transaction_types = ['debit' => 0, 'credit' => 0, 'transfer' => 0];
$monthly_data = array_fill(0, 12, 0);
$weekly_data = array_fill(0, 7, 0);
$yearly_data = [];

// Fetch account statistics
$sql_accounts = "SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN account_status='active' THEN 1 ELSE 0 END) as active_count,
                    SUM(CASE WHEN account_status!='active' THEN 1 ELSE 0 END) as inactive_count
                 FROM users";
if ($result = $conn->query($sql_accounts)) {
    if ($row = $result->fetch_assoc()) {
        $stats['total_accounts'] = (int)$row['total'];
        $stats['active_accounts'] = (int)$row['active_count'];
        $stats['inactive_accounts'] = (int)$row['inactive_count'];
    }
    $result->free();
}

// Fetch other stats
$sql_balance = "SELECT COALESCE(SUM(balance), 0) as total_balance FROM users WHERE account_status='active'";
if ($result = $conn->query($sql_balance)) {
    $stats['total_balance'] = (float)$result->fetch_assoc()['total_balance'];
    $result->free();
}

$sql_today = "SELECT COUNT(*) as today FROM transactions WHERE DATE(date) = CURDATE()";
if ($result = $conn->query($sql_today)) {
    $stats['transactions_today'] = (int)$result->fetch_assoc()['today'];
    $result->free();
}

$sql_monthly = "SELECT COUNT(*) as monthly FROM transactions WHERE MONTH(date) = MONTH(CURDATE()) AND YEAR(date) = YEAR(CURDATE())";
if ($result = $conn->query($sql_monthly)) {
    $stats['transactions_monthly'] = (int)$result->fetch_assoc()['monthly'];
    $result->free();
}

$sql_weekly = "SELECT COUNT(*) as weekly FROM transactions WHERE YEARWEEK(date, 1) = YEARWEEK(CURDATE(), 1)";
if ($result = $conn->query($sql_weekly)) {
    $stats['transactions_weekly'] = (int)$result->fetch_assoc()['weekly'];
    $result->free();
}

$sql_types = "SELECT type, COUNT(*) as count FROM transactions GROUP BY type";
if ($result = $conn->query($sql_types)) {
    while ($row = $result->fetch_assoc()) {
        $transaction_types[$row['type']] = (int)$row['count'];
    }
    $result->free();
}

$sql_trend = "SELECT MONTH(date) as month, COUNT(*) as count FROM transactions WHERE YEAR(date) = YEAR(CURDATE()) GROUP BY MONTH(date)";
if ($result = $conn->query($sql_trend)) {
    while ($row = $result->fetch_assoc()) {
        $monthly_data[$row['month'] - 1] = (int)$row['count'];
    }
    $result->free();
}

$sql_weekly_trend = "SELECT DAYOFWEEK(date) as day, COUNT(*) as count FROM transactions WHERE YEARWEEK(date, 1) = YEARWEEK(CURDATE(), 1) GROUP BY DAYOFWEEK(date)";
if ($result = $conn->query($sql_weekly_trend)) {
    while ($row = $result->fetch_assoc()) {
        $weekly_data[$row['day'] - 1] = (int)$row['count'];
    }
    $result->free();
}

$sql_yearly_trend = "SELECT YEAR(date) as year, COUNT(*) as count FROM transactions GROUP BY YEAR(date) ORDER BY year DESC LIMIT 5";
if ($result = $conn->query($sql_yearly_trend)) {
    while ($row = $result->fetch_assoc()) {
        $yearly_data[$row['year']] = (int)$row['count'];
    }
    $result->free();
}

$conn->close();

// Helper functions
function formatCurrency($amount) {
    return '৳ ' . number_format($amount, 2);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Rupali Bank BD</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href=".assetes/css/admin_dashboard.css">
    <style>
        { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #f1f5f9; color: #1e293b; }
        .sidebar { background: linear-gradient(180deg, #0f172a 0%, #1e293b 100%); }
        .nav-item { transition: all 0.3s ease; }
        .nav-item:hover { background: rgba(255, 255, 255, 0.1); transform: translateX(5px); }
        .nav-item.active { background: rgba(59, 130, 246, 0.2); border-left: 4px solid #3b82f6; }
        .stat-card { background: white; border-radius: 16px; padding: 1.5rem; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1); transition: all 0.3s ease; border: 1px solid #e2e8f0; }
        .stat-card:hover { box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1); transform: translateY(-5px); }
        .chart-card { background: white; border-radius: 16px; padding: 2rem; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1); border: 1px solid #e2e8f0; }
        .icon-box { width: 48px; height: 48px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.25rem; }
        .user-avatar { width: 40px; height: 40px; border-radius: 50%; background: linear-gradient(135deg, #3b82f6, #1e40af); color: white; display: flex; align-items: center; justify-content: center; font-weight: 700; }
        .growth-badge { display: inline-flex; align-items: center; gap: 0.25rem; padding: 0.25rem 0.5rem; border-radius: 6px; font-size: 0.75rem; font-weight: 600; }
        .growth-positive { background: #dcfce7; color: #15803d; }
        .time-filter-btn { padding: 0.5rem 1rem; border-radius: 8px; font-size: 0.875rem; font-weight: 500; transition: all 0.3s ease; cursor: pointer; }
        .time-filter-btn.active { background: #3b82f6; color: white; }
        .time-filter-btn:not(.active) { background: #f8fafc; color: #64748b; }
        .modal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); }
        .modal-content { background-color: white; margin: 5% auto; padding: 2rem; border-radius: 16px; width: 90%; max-width: 500px; }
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
            <a href="admin_dashboard.php" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-white active">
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
        
        <div class="pt-4 border-t border-gray-700">
            <a href="?logout=1" class="nav-item px-4 py-3 rounded-lg flex items-center gap-3 text-red-400 hover:bg-red-900 hover:text-white">
                <i class="fas fa-sign-out-alt"></i><span>Logout</span>
            </a>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main-content ml-64 min-h-screen flex-1">
        <!-- Top Bar -->
        <header class="bg-white border-b border-gray-200 sticky top-0 z-30">
            <div class="px-8 py-4 flex items-center justify-between">
                <div>
                    <h2 class="text-2xl font-bold text-gray-800">Admin Panel</h2>
                    <p class="text-sm text-gray-500 mt-1">Welcome back, <?php echo htmlspecialchars($full_name); ?></p>
                </div>
                
                <div class="flex items-center gap-4">
                    <button class="relative p-2 text-gray-600 hover:text-gray-900 hover:bg-gray-100 rounded-lg transition">
                        <i class="fas fa-bell text-xl"></i>
                        <span class="absolute top-0 right-0 w-2 h-2 bg-red-500 rounded-full"></span>
                    </button>
                    
                    <div class="flex items-center gap-3 pl-4 border-l border-gray-200">
                        <div class="text-right">
                            <p class="text-sm font-semibold text-gray-800"><?php echo htmlspecialchars($full_name); ?></p>
                            <p class="text-xs text-gray-500"><?php echo htmlspecialchars($user_role); ?></p>
                        </div>
                        <div class="user-avatar">
                            <?php echo strtoupper(substr($full_name, 0, 1)); ?>
                        </div>
                    </div>
                </div>
            </div>
        </header>
        
        <!-- Content Area -->
        <div class="p-8">
            <!-- Success Messages -->
            <?php if (isset($_SESSION['report_success'])): ?>
                <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-6">
                    <?php echo $_SESSION['report_success']; ?>
                    <?php if (isset($_SESSION['report_file'])): ?>
                        <a href="<?php echo $_SESSION['report_file']; ?>" download class="ml-2 bg-green-600 text-white px-3 py-1 rounded text-sm hover:bg-green-700">Download Report</a>
                    <?php endif; ?>
                </div>
                <?php unset($_SESSION['report_success'], $_SESSION['report_file']); ?>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['notification_success'])): ?>
                <div class="bg-blue-100 border border-blue-400 text-blue-700 px-4 py-3 rounded mb-6">
                    <?php echo $_SESSION['notification_success']; ?>
                </div>
                <?php unset($_SESSION['notification_success']); ?>
            <?php endif; ?>

            <!-- Stats Grid -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                <div class="stat-card">
                    <div class="flex items-start justify-between mb-4">
                        <div class="icon-box" style="background: #dbeafe;"><i class="fas fa-users text-blue-600"></i></div>
                        <span class="growth-badge growth-positive"><i class="fas fa-arrow-up text-xs"></i>12.5%</span>
                    </div>
                    <h3 class="">Total Accounts</h3>
                    <p class="text-3xl font-bold text-gray-800 mb-2"><?php echo number_format($stats['total_accounts']); ?></p>
                    <div class="flex items-center gap-3 text-xs">
                        <span class="bg-green-100 text-green-800 px-2 py-1 rounded">Active: <?php echo $stats['active_accounts']; ?></span>
                        <span class="text-gray-400">Inactive: <?php echo $stats['inactive_accounts']; ?></span>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="flex items-start justify-between mb-4">
                        <div class="icon-box" style="background: #dcfce7;"><i class="fas fa-wallet text-green-600"></i></div>
                        <span class="growth-badge growth-positive"><i class="fas fa-arrow-up text-xs"></i>8.3%</span>
                    </div>
                    <h3 class="text-gray-500 font-medium text-sm mb-1">Total Balance</h3>
                    <p class="text-3xl font-bold text-gray-800 mb-2"><?php echo formatCurrency($stats['total_balance']); ?></p>
                    <p class="text-xs text-gray-500">Across all active accounts</p>
                </div>
                
                <div class="stat-card">
                    <div class="flex items-start justify-between mb-4">
                        <div class="icon-box" style="background: #fef3c7;"><i class="fas fa-exchange-alt text-yellow-600"></i></div>
                        <span class="growth-badge growth-positive"><i class="fas fa-arrow-up text-xs"></i>15.2%</span>
                    </div>
                    <h3 class="text-gray-500 font-medium text-sm mb-1">Today's Transactions</h3>
                    <p class="text-3xl font-bold text-gray-800 mb-2"><?php echo number_format($stats['transactions_today']); ?></p>
                    <p class="text-xs text-gray-500">This Week: <?php echo number_format($stats['transactions_weekly']); ?></p>
                </div>
                
                <div class="stat-card">
                    <div class="flex items-start justify-between mb-4">
                        <div class="icon-box" style="background: #fce7f3;"><i class="fas fa-chart-line text-pink-600"></i></div>
                        <span class="growth-badge growth-positive"><i class="fas fa-arrow-up text-xs"></i>18.7%</span>
                    </div>
                    <h3 class="text-gray-500 font-medium text-sm mb-1">Monthly Transactions</h3>
                    <p class="text-3xl font-bold text-gray-800 mb-2"><?php echo number_format($stats['transactions_monthly']); ?></p>
                    <p class="text-xs text-gray-500">This Year: <?php echo number_format($stats['transactions_yearly']); ?></p>
                </div>
            </div>
            
            <!-- Charts Section -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
                <div class="chart-card lg:col-span-2">
                    <div class="flex items-center justify-between mb-6">
                        <div>
                            <h3 class="text-lg font-bold text-gray-800">Transaction Trends</h3>
                            <p class="text-sm text-gray-500 mt-1">Overview for selected period</p>
                        </div>
                        <div class="flex gap-2">
                            <button class="time-filter-btn active" data-period="year">Year</button>
                            <button class="time-filter-btn" data-period="month">Month</button>
                            <button class="time-filter-btn" data-period="week">Week</button>
                        </div>
                    </div>
                    <canvas id="transactionTrendChart" height="80"></canvas>
                </div>
                
                <div class="chart-card">
                    <div class="mb-6">
                        <h3 class="text-lg font-bold text-gray-800">Transaction Types</h3>
                        <p class="text-sm text-gray-500 mt-1">Distribution by type</p>
                    </div>
                    <canvas id="transactionTypeChart"></canvas>
                    <div class="mt-6 space-y-3">
                        <?php foreach($transaction_types as $type => $count): ?>
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <div class="w-3 h-3 rounded-full bg-<?php echo $type == 'debit' ? 'orange' : ($type == 'credit' ? 'green' : 'blue'); ?>-500"></div>
                                <span class="text-sm text-gray-600"><?php echo ucfirst($type); ?></span>
                            </div>
                            <span class="text-sm font-semibold text-gray-800"><?php echo number_format($count); ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            
            <!-- Action Cards -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="chart-card">
                    <div class="flex items-center gap-4 mb-4">
                        <div class="icon-box" style="background: #dcfce7;"><i class="fas fa-file-invoice text-green-600"></i></div>
                        <div>
                            <h4 class="font-semibold text-gray-800">Generate Report</h4>
                            <p class="text-xs text-gray-500">Export detailed reports</p>
                        </div>
                    </div>
                    <button onclick="openReportModal()" class="w-full bg-green-600 text-white py-2 rounded-lg hover:bg-green-700 transition font-medium text-sm">
                        Generate Report
                    </button>
                </div>
                
                <div class="chart-card">
                    <div class="flex items-center gap-4 mb-4">
                        <div class="icon-box" style="background: #fef3c7;"><i class="fas fa-bell text-yellow-600"></i></div>
                        <div>
                            <h4 class="font-semibold text-gray-800">Send Notification</h4>
                            <p class="text-xs text-gray-500">Alert all customers</p>
                        </div>
                    </div>
                    <button onclick="openNotificationModal()" class="w-full bg-yellow-600 text-white py-2 rounded-lg hover:bg-yellow-700 transition font-medium text-sm">
                        Send Notification
                    </button>
                </div>
            </div>
        </div>
    </main>

    <!-- Report Modal -->
    <div id="reportModal" class="modal">
        <div class="modal-content">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-bold">Generate Report</h3>
                <button onclick="closeReportModal()" class="text-gray-500 hover:text-gray-700">&times;</button>
            </div>
            <form method="POST">
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Report Type</label>
                        <select name="report_type" class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                            <option value="user_summary">User Summary Report</option>
                            <option value="transaction_summary">Transaction Summary Report</option>
                            <option value="financial_summary">Financial Summary Report</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Date Range</label>
                        <div class="grid grid-cols-2 gap-3">
                            <input type="date" name="start_date" value="<?php echo date('Y-m-01'); ?>" class="p-3 border border-gray-300 rounded-lg">
                            <input type="date" name="end_date" value="<?php echo date('Y-m-d'); ?>" class="p-3 border border-gray-300 rounded-lg">
                        </div>
                    </div>
                    <button type="submit" name="generate_report" class="w-full bg-green-600 text-white py-3 rounded-lg hover:bg-green-700 font-semibold">
                        Generate Report
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Notification Modal -->
    <div id="notificationModal" class="modal">
        <div class="modal-content">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-bold">Send Notification</h3>
                <button onclick="closeNotificationModal()" class="text-gray-500 hover:text-gray-700">&times;</button>
            </div>
            <form method="POST">
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Notification Type</label>
                        <select name="notification_type" class="w-full p-3 border border-gray-300 rounded-lg">
                            <option value="info">Information</option>
                            <option value="warning">Warning</option>
                            <option value="success">Success</option>
                            <option value="error">Error</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Message</label>
                        <textarea name="notification_message" rows="4" class="w-full p-3 border border-gray-300 rounded-lg" placeholder="Enter notification message..."></textarea>
                    </div>
                    <button type="submit" name="send_notification" class="w-full bg-yellow-600 text-white py-3 rounded-lg hover:bg-yellow-700 font-semibold">
                        Send Notification
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Chart Data
        const chartData = {
            year: { labels: <?php echo json_encode(array_keys($yearly_data)); ?>, data: <?php echo json_encode(array_values($yearly_data)); ?>, label: 'Yearly Transactions' },
            month: { labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'], data: <?php echo json_encode($monthly_data); ?>, label: 'Monthly Transactions' },
            week: { labels: ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'], data: <?php echo json_encode($weekly_data); ?>, label: 'Weekly Transactions' }
        };

        let trendChart;

        function initTrendChart(period = 'year') {
            const ctx = document.getElementById('transactionTrendChart').getContext('2d');
            const data = chartData[period];
            
            if (trendChart) trendChart.destroy();
            
            trendChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: data.labels,
                    datasets: [{
                        label: data.label,
                        data: data.data,
                        borderColor: '#3b82f6',
                        backgroundColor: 'rgba(59, 130, 246, 0.1)',
                        borderWidth: 3,
                        fill: true,
                        tension: 0.4
                    }]
                },
                options: {
                    responsive: true,
                    plugins: { legend: { display: false } },
                    scales: {
                        y: { beginAtZero: true, grid: { color: '#f1f5f9' } },
                        x: { grid: { display: false } }
                    }
                }
            });
        }

        // Transaction Type Chart
        const typeChart = new Chart(document.getElementById('transactionTypeChart').getContext('2d'), {
            type: 'doughnut',
            data: {
                labels: ['Debit', 'Credit', 'Transfer'],
                datasets: [{
                    data: <?php echo json_encode(array_values($transaction_types)); ?>,
                    backgroundColor: ['#f97316', '#16a34a', '#3b82f6'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { display: false } },
                cutout: '70%'
            }
        });

        // Time Filter
        document.querySelectorAll('.time-filter-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                document.querySelectorAll('.time-filter-btn').forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                initTrendChart(this.dataset.period);
            });
        });

        // Modal Functions
        function openReportModal() { document.getElementById('reportModal').style.display = 'block'; }
        function closeReportModal() { document.getElementById('reportModal').style.display = 'none'; }
        function openNotificationModal() { document.getElementById('notificationModal').style.display = 'block'; }
        function closeNotificationModal() { document.getElementById('notificationModal').style.display = 'none'; }

        // Close modals when clicking outside
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        }

        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            initTrendChart('year');
        });
    </script>
</body>
</html>