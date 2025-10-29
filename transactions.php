<?php
session_start();

// Redirect if user not logged in
if(!isset($_SESSION['user_id'])){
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

$servername = "localhost";
$db_username = "root";
$db_password = "";
$database = "rupali_bank_bd";

// DB connection
$conn = new mysqli($servername, $db_username, $db_password, $database);
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

$user_id = $_SESSION['user_id'];

// Function to fetch current user info
function fetch_user($conn, $user_id){
    $stmt = $conn->prepare("SELECT * FROM users WHERE id=?");
    $stmt->bind_param("i",$user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();
    return $user;
}

// Initial fetch
$user = fetch_user($conn, $user_id);
$current_balance = $user['balance'];

// Fetch all other accounts
$accounts = [];
$stmt = $conn->prepare("SELECT account_number, full_name FROM users WHERE id<>?");
$stmt->bind_param("i",$user_id);
$stmt->execute();
$result = $stmt->get_result();
while($row = $result->fetch_assoc()) $accounts[] = $row;
$stmt->close();

// ===== Handle Fund Transfer =====
if(isset($_POST['fund_transfer'])){
    $to_account = $_POST['to_account'];
    $amount = floatval($_POST['amount']);
    $description = $_POST['description'];

    if($current_balance < $amount){
        $_SESSION['msg_fund'] = "Insufficient balance!";
    } else {
        $conn->begin_transaction();
        try {
            // Debit sender
            $stmt = $conn->prepare("UPDATE users SET balance = balance - ? WHERE account_number=?");
            $stmt->bind_param("ds", $amount, $user['account_number']);
            $stmt->execute();
            $stmt->close();

            // Credit receiver
            $stmt = $conn->prepare("UPDATE users SET balance = balance + ? WHERE account_number=?");
            $stmt->bind_param("ds", $amount, $to_account);
            $stmt->execute();
            $stmt->close();

            // Insert transaction
            $stmt = $conn->prepare("INSERT INTO transactions(user_id, from_account, to_account, amount, type, description, date) VALUES(?,?,?,?,?,?,NOW())");
            $type = 'transfer';
            $stmt->bind_param("issdss",$user_id,$user['account_number'],$to_account,$amount,$type,$description);
            $stmt->execute();
            $stmt->close();

            $conn->commit();
            $_SESSION['msg_fund'] = "Fund transferred successfully!";

            // Refresh user balance
            $user = fetch_user($conn, $user_id);
            $current_balance = $user['balance'];
        } catch(Exception $e){
            $conn->rollback();
            $_SESSION['msg_fund'] = "Transaction failed!";
        }
    }
    header("Location: transactions.php");
    exit();
}

// ===== Handle Manual Debit =====
if(isset($_POST['manual_txn'])){
    $txn_account = $_POST['account'];
    $txn_type = $_POST['type'];
    $txn_amount = floatval($_POST['amount']);
    $txn_description = $_POST['description'];

    if($txn_type=='debit'){
        $stmt = $conn->prepare("SELECT balance FROM users WHERE account_number=?");
        $stmt->bind_param("s",$txn_account);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if($res['balance'] < $txn_amount){
            $_SESSION['msg_manual'] = "Insufficient balance for debit!";
            header("Location: transactions.php");
            exit();
        }
    }

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("INSERT INTO transactions(user_id, to_account, amount, type, description, date) VALUES(?,?,?,?,?,NOW())");
        $stmt->bind_param("isdss",$user_id,$txn_account,$txn_amount,$txn_type,$txn_description);
        $stmt->execute();
        $stmt->close();

        if($txn_type=='debit'){
            $stmt = $conn->prepare("UPDATE users SET balance = balance - ? WHERE account_number=?");
        } else {
            $stmt = $conn->prepare("UPDATE users SET balance = balance + ? WHERE account_number=?");
        }
        $stmt->bind_param("ds",$txn_amount,$txn_account);
        $stmt->execute();
        $stmt->close();

        $conn->commit();
        $_SESSION['msg_manual'] = "Transaction successful!";

        // Refresh user balance
        $user = fetch_user($conn, $user_id);
        $current_balance = $user['balance'];
    } catch(Exception $e){
        $conn->rollback();
        $_SESSION['msg_manual'] = "Transaction failed!";
    }

    header("Location: transactions.php");
    exit();
}

// ===== Fetch Transactions =====
$fund_txn = [];
$manual_txn = [];
$month = isset($_GET['month']) ? $_GET['month'] : null;

// Fetch transactions based on month
if($month){
    $stmt = $conn->prepare("
        SELECT t.*, u.full_name AS to_name 
        FROM transactions t 
        LEFT JOIN users u ON t.to_account = u.account_number 
        WHERE t.user_id=? AND t.type='transfer' AND DATE_FORMAT(t.date,'%Y-%m')=? 
        ORDER BY t.date DESC
    ");
    $stmt->bind_param("is",$user_id,$month);
    $stmt->execute();
    $result = $stmt->get_result();
    while($row = $result->fetch_assoc()) $fund_txn[] = $row;
    $stmt->close();

    $stmt = $conn->prepare("
        SELECT t.*, u.full_name AS account_holder 
        FROM transactions t 
        LEFT JOIN users u ON t.to_account = u.account_number 
        WHERE t.user_id=? AND (t.type='debit' OR t.type='credit') AND DATE_FORMAT(t.date,'%Y-%m')=? 
        ORDER BY t.date DESC
    ");
    $stmt->bind_param("is",$user_id,$month);
    $stmt->execute();
    $result = $stmt->get_result();
    while($row = $result->fetch_assoc()) $manual_txn[] = $row;
    $stmt->close();
} else {
    $stmt = $conn->prepare("
        SELECT t.*, u.full_name AS to_name 
        FROM transactions t 
        LEFT JOIN users u ON t.to_account = u.account_number 
        WHERE t.user_id=? AND t.type='transfer' 
        ORDER BY t.date DESC
    ");
    $stmt->bind_param("i",$user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while($row = $result->fetch_assoc()) $fund_txn[] = $row;
    $stmt->close();

    $stmt = $conn->prepare("
        SELECT t.*, u.full_name AS account_holder 
        FROM transactions t 
        LEFT JOIN users u ON t.to_account = u.account_number 
        WHERE t.user_id=? AND (t.type='debit' OR t.type='credit') 
        ORDER BY t.date DESC
    ");
    $stmt->bind_param("i",$user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while($row = $result->fetch_assoc()) $manual_txn[] = $row;
    $stmt->close();
}

$conn->close();
?>



<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Transactions - Rupali Bank BD</title>
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://kit.fontawesome.com/42d5adcbca.js" crossorigin="anonymous"></script>
<link rel="stylesheet" href="./assetes/css/transactions.css">
</head>
<body class="flex bg-gray-800 text-white">

<aside class="sidebar w-64 min-h-screen p-6 bg-gray-900 fixed">
  <div class="flex items-center space-x-3 mb-10">
    <div class="bg-white text-blue-700 font-bold w-12 h-12 flex items-center justify-center rounded-full">RB</div>
    <h1 class="text-xl font-bold">Rupali Smart eBanking</h1>
  </div>
  <nav class="space-y-3">
    <a href="dashboard.php" class="nav-item block py-3 px-4 rounded-lg">
        <i class="fas fa-home mr-3 text-blue-400"></i>Dashboard
    </a>
    <a href="accounts.php" class="nav-item block py-3 px-4 rounded-lg">
        <i class="fas fa-wallet mr-3 text-green-400"></i>Accounts
    </a>
    <a href="transactions.php" class="nav-item block py-3 px-4 rounded-lg active">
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

<main class="flex-1 ml-64 p-8 min-h-screen">

<h1 class="text-2xl font-bold mb-4">Welcome, <?php echo htmlspecialchars($user['full_name']); ?> | Balance: ৳<?php echo number_format($current_balance,2); ?></h1>

<!-- Flash Messages -->
<?php if(isset($_SESSION['msg_fund'])): ?>
<div class="flash-msg px-4 py-2 rounded mb-4 bg-green-600 text-white">
    <?php echo $_SESSION['msg_fund']; unset($_SESSION['msg_fund']); ?>
</div>
<?php endif; ?>
<?php if(isset($_SESSION['msg_manual'])): ?>
<div class="flash-msg px-4 py-2 rounded mb-4 bg-green-600 text-white">
    <?php echo $_SESSION['msg_manual']; unset($_SESSION['msg_manual']); ?>
</div>
<?php endif; ?>

<script>
setTimeout(() => {
    document.querySelectorAll('.flash-msg').forEach(el => el.style.display='none');
}, 5000);
</script>

<!-- Fund Transfer Form -->
<div class="glass-card shadow-md rounded-xl p-6 mb-6 bg-gray-700">
<h2 class="text-xl font-semibold mb-4">Fund Transfer</h2>
<form method="post">
<label>To Account</label>
<select name="to_account" class="w-full p-2 border rounded mb-2" required>
<option value="">Select Account</option>
<?php foreach($accounts as $acc){ ?>
<option value="<?php echo $acc['account_number']; ?>"><?php echo $acc['account_number'].' - '.$acc['full_name']; ?></option>
<?php } ?>
</select>
<label>Amount</label>
<input type="number" step="0.01" name="amount" class="w-full p-2 border rounded mb-2" required>
<label>Description</label>
<input type="text" name="description" class="w-full p-2 border rounded mb-4" required>
<button type="submit" name="fund_transfer" class="bg-gradient-to-r from-blue-600 to-purple-600 text-white px-6 py-2 rounded">Transfer</button>
</form>
</div>

<!-- Manual Debit Form -->
<div class="glass-card shadow-md rounded-xl p-6 mb-6 bg-gray-700">
<h2 class="text-xl font-semibold mb-4">Manual Debit </h2>
<form method="post" class="grid grid-cols-1 md:grid-cols-2 gap-4">
<div>
<label>Account</label>
<select name="account" class="w-full p-2 border rounded" required>
<option value="">Select Account</option>
<?php echo "<option value='".$user['account_number']."'>".$user['account_number']." - ".$user['full_name']."</option>";
foreach($accounts as $acc){ ?>
<option value="<?php echo $acc['account_number']; ?>"><?php echo $acc['account_number'].' - '.$acc['full_name']; ?></option>
<?php } ?>
</select>
</div>
<div>
<label>Type</label>
<select name="type" class="w-full p-2 border rounded" required>
<option value="debit">Debit</option>
<!-- <option value="credit">Credit</option> -->
</select>
</div>
<div>
<label>Amount</label>
<input type="number" step="0.01" name="amount" class="w-full p-2 border rounded" required>
</div>
<div>
<label>Description</label>
<input type="text" name="description" class="w-full p-2 border rounded" required>
</div>
<div class="col-span-2">
<button type="submit" name="manual_txn" class="bg-gradient-to-r from-green-600 to-blue-600 text-white px-6 py-2 rounded">Submit</button>
</div>
</form>
</div>

<!-- Month + Print Section -->
<div class="glass-card shadow-md rounded-xl p-6 mb-6 bg-gray-700">
<form method="get" class="flex flex-col md:flex-row items-center space-y-2 md:space-y-0 md:space-x-4">
<input type="month" name="month" class="p-2 border rounded" required
       value="<?php echo isset($_GET['month']) ? $_GET['month'] : ''; ?>">
<select name="print_section" class="p-2 border rounded">
<option value="both" <?php if(isset($_GET['print_section']) && $_GET['print_section']=='both') echo 'selected'; ?>>All Transactions</option>
<option value="fund" <?php if(isset($_GET['print_section']) && $_GET['print_section']=='fund') echo 'selected'; ?>>Fund Transfer Only</option>
<option value="manual" <?php if(isset($_GET['print_section']) && $_GET['print_section']=='manual') echo 'selected'; ?>>Debit/Credit Only</option>
</select>
<button type="submit" name="filter_month" class="bg-blue-600 px-4 py-2 rounded">Search</button>
<button type="button" onclick="printDiv('transaction-section')" class="bg-green-600 px-4 py-2 rounded">Print</button>
</form>
</div>

<div id="transaction-section">
<!-- Fund Transfer History -->
<div id="fund-section" class="glass-card shadow-md rounded-xl p-6 mb-6 bg-gray-700">
<h2 class="text-xl font-semibold mb-4">Fund Transfer History</h2>
<table class="w-full border-collapse">
<thead>
<tr>
<th class="p-3">Date</th>
<th class="p-3">From Account</th>
<th class="p-3">To Account</th>
<th class="p-3">To Name</th>
<th class="p-3">Amount</th>
<th class="p-3">Description</th>
</tr>
</thead>
<tbody>
<?php
if($fund_txn){
    foreach($fund_txn as $txn){
        echo "<tr><td class='p-3'>".$txn['date']."</td><td class='p-3'>".$txn['from_account']."</td><td class='p-3'>".$txn['to_account']."</td><td class='p-3'>".$txn['to_name']."</td><td class='p-3 text-green-400'>৳".number_format($txn['amount'],2)."</td><td class='p-3'>".$txn['description']."</td></tr>";
    }
}else{
    echo "<tr><td colspan='6' class='p-3 text-blue-300'>No fund transfers found.</td></tr>";
}
?>
</tbody>
</table>
</div>

<!-- Manual Debit History -->
<div id="manual-section" class="glass-card shadow-md rounded-xl p-6 mb-6 bg-gray-700">
<h2 class="text-xl font-semibold mb-4">Manual Debit History</h2>
<table class="w-full border-collapse">
<thead>
<tr>
<th class="p-3">Date</th>
<th class="p-3">Account</th>
<th class="p-3">Account Holder</th>
<th class="p-3">Type</th>
<th class="p-3">Amount</th>
<th class="p-3">Description</th>
</tr>
</thead>
<tbody>
<?php
if($manual_txn){
    foreach($manual_txn as $txn){
        $color = $txn['type']=='debit'?'text-red-400':'text-green-400';
        echo "<tr><td class='p-3'>".$txn['date']."</td><td class='p-3'>".$txn['to_account']."</td><td class='p-3'>".$txn['account_holder']."</td><td class='p-3'>".ucfirst($txn['type'])."</td><td class='p-3 $color'>৳".number_format($txn['amount'],2)."</td><td class='p-3'>".$txn['description']."</td></tr>";
    }
}else{
    echo "<tr><td colspan='6' class='p-3 text-blue-300'>No manual transactions found.</td></tr>";
}
?>
</tbody>
</table>
</div>
</div>

<script>
function printDiv(divId){
    const printSection = "<?php echo isset($_GET['print_section']) ? $_GET['print_section'] : 'both'; ?>";
    let printContents = '';

    if(printSection==='fund'){
        printContents = document.getElementById('fund-section').innerHTML;
    } else if(printSection==='manual'){
        printContents = document.getElementById('manual-section').innerHTML;
    } else {
        printContents = document.getElementById('transaction-section').innerHTML;
    }

    const printWindow = window.open('', '', 'height=600,width=800');
    printWindow.document.write('<html><head><title>Print Transactions</title>');
    printWindow.document.write('<style>body{color:black;font-family:Arial,sans-serif} table{width:100%;border-collapse:collapse} th,td{border:1px solid #000;padding:8px} th{background:#f0f0f0}</style>');
    printWindow.document.write('</head><body>');
    printWindow.document.write(printContents);
    printWindow.document.write('</body></html>');
    printWindow.document.close();
    printWindow.print();
}
</script>

</main>
</body>
</html>
