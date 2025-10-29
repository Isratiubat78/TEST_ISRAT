<?php
session_start();

// Redirect if not logged in
if (!isset($_SESSION['logged_in']) || $_SESSION['role'] !== 'user') {
    header("Location: login.php");
    exit();
}

$full_name = $_SESSION['user_name'] ?? "User";
$account_number = $_SESSION['account_number'] ?? "N/A";
$email = $_SESSION['user_email'] ?? "N/A";
$user_id = $_SESSION['user_id'] ?? 0;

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

// Get account type & current balance
$stmt = $conn->prepare("SELECT account_type, balance FROM users WHERE id=?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stmt->bind_result($account_type, $balance);
$stmt->fetch();
$stmt->close();

// Fetch last 5 transactions (include all types)
$transactions = [];
$limit = 5;
$stmt = $conn->prepare("
    SELECT date, description, amount, type 
    FROM transactions 
    WHERE user_id=? 
    ORDER BY date DESC 
    LIMIT ?
");
$stmt->bind_param("ii", $user_id, $limit);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $transactions[] = $row;
}
$stmt->close();
$conn->close();

// Most recent transaction for the card
$last_txn = $transactions[0] ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Dashboard - Rupali Smart eBanking BD</title>
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://kit.fontawesome.com/42d5adcbca.js" crossorigin="anonymous"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="./assetes/css/dashboard.css">
</head>
<body class="flex">

<!-- Sidebar -->
<aside class="sidebar w-64 min-h-screen text-white p-6 fixed z-50 bg-gray-900">
  <div class="logo-container flex items-center space-x-3 mb-10">
    <div class="logo bg-white text-blue-700 font-bold w-12 h-12 flex items-center justify-center rounded-full shadow-lg">RB</div>
    <h1 class="text-xl font-bold bg-gradient-to-r from-white to-blue-200 bg-clip-text text-transparent">Rupali Smart eBanking</h1>
  </div>
 <nav class="space-y-3">
    <a href="dashboard.php" class="nav-item block py-3 px-4 rounded-lg active">
        <i class="fas fa-home mr-3 text-blue-400"></i>Dashboard
    </a>
    <a href="accounts.php" class="nav-item block py-3 px-4 rounded-lg">
        <i class="fas fa-wallet mr-3 text-green-400"></i>Accounts
    </a>
    <a href="transactions.php" class="nav-item block py-3 px-4 rounded-lg">
        <i class="fas fa-exchange-alt mr-3 text-purple-400"></i>Transactions
    </a>
    <a href="bill_payments.php" class="nav-item block py-3 px-4 rounded-lg">
        <i class="fas fa-receipt mr-3 text-yellow-400"></i>Bill Payments
    </a>
    <a href="offers_rewards.php" class="nav-item block py-3 px-4 rounded-lg">
        <i class="fas fa-gift mr-3 text-pink-400"></i>Offers & Rewards
    </a>
    <a href="card_management.php" class="nav-item block py-3 px-4 rounded-lg">
        <i class="fas fa-credit-card mr-3 text-indigo-400"></i>Card Management
    </a>
    <a href="security_privacy.php" class="nav-item block py-3 px-4 rounded-lg">
        <i class="fas fa-shield-alt mr-3 text-red-400"></i>Security & Privacy
    </a>
    <a href="contact.php" class="nav-item block py-3 px-4 rounded-lg">
        <i class="fas fa-headset mr-3 text-teal-400"></i>Contact
    </a>
    <a href="?logout=1" class="nav-item block py-3 px-4 rounded-lg text-red-300 hover:bg-red-600 hover:text-white">
        <i class="fas fa-sign-out-alt mr-3"></i>Logout
    </a>
</nav>
</aside>

<!-- Main Content -->
<main class="flex-1 ml-64 p-8">
  <div class="header flex justify-between items-center mb-8">
    <div>
      <h2 class="text-3xl font-bold text-slate-800 mb-2">
        Welcome back, <?php echo htmlspecialchars($full_name); ?> 
      </h2>
      <p class="text-slate-600">Account No: <span class="font-semibold text-slate-800"><?php echo htmlspecialchars($account_number); ?></span></p>
    </div>
    <div class="flex items-center space-x-4">
      <span class="user-avatar text-white px-4 py-2 rounded-full font-bold text-lg shadow-lg">
        <?php echo strtoupper(substr($full_name,0,1)); ?>
      </span>
      <span class="text-slate-700 font-medium"><?php echo htmlspecialchars($email); ?></span>
    </div>
  </div>

  <!-- Balance, Last Transaction, Account Type Cards -->
  <div class="grid grid-cols-1 md:grid-cols-3 gap-8 mb-8">
    <!-- Live Balance -->
    <div class="card balance-card rounded-2xl p-6 shadow-xl bg-white">
      <div class="flex items-center justify-between mb-3">
        <h3 class="text-gray-600 font-medium">Account Balance</h3>
        <i class="fas fa-wallet text-green-500 text-xl"></i>
      </div>
      <p class="text-3xl font-bold text-green-600 amount-positive">৳ <?php echo number_format($balance, 2); ?></p>
      <div class="mt-2 text-sm text-gray-500">
        <i class="fas fa-trending-up text-green-500 mr-1"></i>
        Available Balance
      </div>
    </div>
    
    <!-- Last Transaction -->
    <div class="card transaction-card rounded-2xl p-6 shadow-xl bg-white">
      <div class="flex items-center justify-between mb-3">
        <h3 class="text-gray-600 font-medium">Last Transaction</h3>
        <i class="fas fa-exchange-alt text-blue-500 text-xl"></i>
      </div>
      <?php
      if($last_txn){
          $amt_class = ($last_txn['type']=='debit') ? 'text-red-500 amount-negative' : 'text-green-500 amount-positive';
          $sign = ($last_txn['type']=='debit') ? '-' : '+';
          $icon = ($last_txn['type']=='debit') ? 'fa-arrow-down' : 'fa-arrow-up';
          if($last_txn['type']=='transfer') {
              $amt_class = 'text-purple-500'; 
              $sign = '-'; 
              $icon = 'fa-exchange-alt';
          }
          echo "<p class='text-3xl font-bold $amt_class'>$sign ৳".number_format($last_txn['amount'],2)."</p>";
          echo "<div class='mt-2 text-sm text-gray-500'><i class='fas $icon mr-1'></i>".ucfirst($last_txn['type'])."</div>";
      } else { 
          echo "<p class='text-2xl text-gray-500'>No transactions</p>"; 
          echo "<div class='mt-2 text-sm text-gray-400'>No recent activity</div>";
      }
      ?>
    </div>
    
    <!-- Account Type -->
    <div class="card account-card rounded-2xl p-6 shadow-xl bg-white">
      <div class="flex items-center justify-between mb-3">
        <h3 class="text-gray-600 font-medium">Account Type</h3>
        <i class="fas fa-user-circle text-purple-500 text-xl"></i>
      </div>
      <p class="text-3xl font-bold text-purple-600"><?php echo htmlspecialchars($account_type ?? "N/A"); ?></p>
      <div class="mt-2 text-sm text-gray-500">
        <i class="fas fa-shield-alt text-purple-500 mr-1"></i>
        Active Account
      </div>
    </div>
  </div>

  <!-- Recent Transactions Table -->
  <div class="transactions-table shadow-2xl rounded-2xl p-8 bg-white">
    <div class="flex items-center justify-between mb-6">
      <h3 class="text-2xl font-bold text-gray-800">
        <i class="fas fa-history text-blue-500 mr-3"></i>
        Recent Transactions
      </h3>
      <div class="flex items-center space-x-2 text-gray-500">
        <i class="fas fa-filter"></i>
        <span class="text-sm">Last 5 transactions</span>
      </div>
    </div>
    
    <div class="overflow-x-auto">
      <table class="w-full border-collapse">
        <thead>
          <tr class="bg-gray-50 text-gray-700 text-left">
            <th class="p-4 font-semibold">Date</th>
            <th class="p-4 font-semibold">Description</th>
            <th class="p-4 font-semibold">Amount</th>
            <th class="p-4 font-semibold">Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach($transactions as $txn): 
            $amt_class = ($txn['type']=='debit') ? 'text-red-500' : (($txn['type']=='credit')?'text-green-500':'text-purple-500');
            $sign = ($txn['type']=='debit') ? '-' : '+';
            if($txn['type']=='transfer') $sign = '-';
          ?>
          <tr class="border-b border-gray-100 hover:bg-blue-50">
            <td class="p-4 text-gray-600"><?php echo htmlspecialchars($txn['date']); ?></td>
            <td class="p-4 text-gray-800 font-medium"><?php echo htmlspecialchars($txn['description']); ?></td>
            <td class="p-4 <?php echo $amt_class; ?> font-bold"><?php echo $sign; ?> ৳<?php echo number_format($txn['amount'],2); ?></td>
            <td class="p-4">
              <span class="px-3 py-1 rounded-full text-sm font-medium <?php 
                echo ($txn['type']=='debit')?'bg-red-100 text-red-700':(($txn['type']=='credit')?'bg-green-100 text-green-700':'bg-purple-100 text-purple-700'); ?>">
                <?php echo ucfirst($txn['type']); ?>
              </span>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php if(empty($transactions)): ?>
          <tr><td colspan="4" class="p-8 text-center text-gray-500">No transactions found.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>
</body>
</html>
