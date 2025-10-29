<?php
session_start();
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: login.php");
    exit();
}

$full_name = $_SESSION['user_name'] ?? "User";
$account_number = $_SESSION['account_number'] ?? "N/A";
$email = $_SESSION['user_email'] ?? "N/A";
$user_id = $_SESSION['user_id'] ?? null;

if (isset($_GET['logout'])) {
    session_unset();
    session_destroy();
    header("Location: login.php");
    exit();
}

// Database connection
$servername = "localhost";
$db_username = "root";
$db_password = "";
$database = "rupali_bank_bd";

$conn = new mysqli($servername, $db_username, $db_password, $database);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Fetch user account balance
$balance = 0;
$account_type = 'N/A';
$sql_balance = "SELECT balance, account_type FROM users WHERE id = ?";
$stmt_balance = $conn->prepare($sql_balance);
$stmt_balance->bind_param("i", $user_id);
$stmt_balance->execute();
$stmt_balance->bind_result($balance, $account_type);
$stmt_balance->fetch();
$stmt_balance->close();

// Fetch user's applied offers from database
$applied_offers = [];
$sql_applied = "SELECT id, offer_id, offer_title, discount_percent, status FROM applied_offers 
                WHERE user_id = ? AND status = 'active' 
                ORDER BY applied_at DESC";
$stmt_applied = $conn->prepare($sql_applied);
$stmt_applied->bind_param("i", $user_id);
$stmt_applied->execute();
$result_applied = $stmt_applied->get_result();
while ($row = $result_applied->fetch_assoc()) {
    $applied_offers[] = $row;
}
$stmt_applied->close();

$message = "";
$message_type = "";

// Handle payment form submit
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_payment'])) {
    $service = $conn->real_escape_string($_POST['service_type'] ?? '');
    $provider = $conn->real_escape_string($_POST['provider'] ?? '');
    $account_no = $conn->real_escape_string($_POST['account_number'] ?? '');
    $amount = floatval($_POST['amount'] ?? 0);
    $selected_offer_id = intval($_POST['selected_offer'] ?? 0);
    
    // Validate inputs
    if (empty($service) || empty($provider)) {
        $message = "Please select both service type and provider.";
        $message_type = "error";
    } elseif ($amount <= 0) {
        $message = "Please enter a valid amount.";
        $message_type = "error";
    } elseif ($amount > $balance) {
        $message = "Insufficient balance. Your current balance is BDT " . number_format($balance, 2);
        $message_type = "error";
    } else {
        $discount = 0;
        $discount_percent = 0;
        $final_amount = $amount;
        $offer_title = null;
        $applied_offer_db_id = null;

        // If offer selected, fetch details and calculate discount
        if ($selected_offer_id > 0) {
            $sql_offer = "SELECT id, offer_title, discount_percent FROM applied_offers 
                         WHERE id = ? AND user_id = ? AND status = 'active'";
            $stmt_offer = $conn->prepare($sql_offer);
            $stmt_offer->bind_param("ii", $selected_offer_id, $user_id);
            $stmt_offer->execute();
            $result_offer = $stmt_offer->get_result();
            
            if ($row_offer = $result_offer->fetch_assoc()) {
                $discount_percent = $row_offer['discount_percent'];
                $offer_title = $row_offer['offer_title'];
                $applied_offer_db_id = $row_offer['id'];
                $discount = ($amount * $discount_percent) / 100;
                $final_amount = $amount - $discount;
            }
            $stmt_offer->close();
        }

        $description = "$service bill payment to $provider";
        if ($discount > 0) {
            $description .= " (Offer: $offer_title - {$discount_percent}% OFF, Saved: BDT " . number_format($discount, 2) . ")";
        }

        // Start transaction
        $conn->begin_transaction();

        try {
            // Create bill_payments table if not exists
            $check_table = $conn->query("SHOW TABLES LIKE 'bill_payments'");
            if ($check_table->num_rows == 0) {
                $create_table_sql = "CREATE TABLE bill_payments (
                    id INT PRIMARY KEY AUTO_INCREMENT,
                    user_id INT NOT NULL,
                    account_number VARCHAR(50),
                    service_type VARCHAR(100),
                    provider VARCHAR(100),
                    original_amount DECIMAL(10,2),
                    discount_percent INT DEFAULT 0,
                    discount_amount DECIMAL(10,2) DEFAULT 0,
                    final_amount DECIMAL(10,2),
                    offer_title VARCHAR(255),
                    description TEXT,
                    payment_status ENUM('completed', 'pending', 'failed') DEFAULT 'completed',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
                )";
                $conn->query($create_table_sql);
            }
            
            // Insert into bill_payments table
            $stmt_bill = $conn->prepare("INSERT INTO bill_payments (user_id, account_number, service_type, provider, original_amount, discount_percent, discount_amount, final_amount, offer_title, description, payment_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'completed')");
            $stmt_bill->bind_param("isssdiidss", $user_id, $account_no, $service, $provider, $amount, $discount_percent, $discount, $final_amount, $offer_title, $description);
            
            if (!$stmt_bill->execute()) {
                throw new Exception("Bill payment insert failed: " . $stmt_bill->error);
            }
            
            $payment_id = $stmt_bill->insert_id;
            $stmt_bill->close();

            // Update user balance
            $new_balance = $balance - $final_amount;
            $stmt_update = $conn->prepare("UPDATE users SET balance = ? WHERE id = ?");
            $stmt_update->bind_param("di", $new_balance, $user_id);
            
            if (!$stmt_update->execute()) {
                throw new Exception("Balance update failed: " . $stmt_update->error);
            }
            $stmt_update->close();

            // If offer was used, update its status to 'used'
            if ($applied_offer_db_id) {
                $stmt_offer_update = $conn->prepare("UPDATE applied_offers SET status = 'used' WHERE id = ?");
                $stmt_offer_update->bind_param("i", $applied_offer_db_id);
                $stmt_offer_update->execute();
                $stmt_offer_update->close();
            }

            // Calculate reward points
            $reward_points = floor($final_amount / 100);

            $conn->commit();
            
            // Success message
            $message = " Payment Successful!<br>";
            $message .= "• Original Amount: BDT " . number_format($amount, 2) . "<br>";
            if ($discount > 0) {
                $message .= "• Discount Applied: BDT " . number_format($discount, 2) . " ({$discount_percent}% OFF)<br>";
                $message .= "• Final Amount Paid: BDT " . number_format($final_amount, 2) . "<br>";
            } else {
                $message .= "• Amount Paid: BDT " . number_format($final_amount, 2) . "<br>";
            }
            $message .= "• Reward Points Earned: +" . $reward_points . "<br>";
            $message .= "• Payment ID: BP" . str_pad($payment_id, 8, '0', STR_PAD_LEFT);
            $message_type = "success";
            
            // Refresh balance and applied offers
            $balance = $new_balance;
            
            // Refresh applied offers list
            $applied_offers = [];
            $sql_applied = "SELECT id, offer_id, offer_title, discount_percent, status FROM applied_offers 
                           WHERE user_id = ? AND status = 'active' 
                           ORDER BY applied_at DESC";
            $stmt_applied = $conn->prepare($sql_applied);
            $stmt_applied->bind_param("i", $user_id);
            $stmt_applied->execute();
            $result_applied = $stmt_applied->get_result();
            while ($row = $result_applied->fetch_assoc()) {
                $applied_offers[] = $row;
            }
            $stmt_applied->close();
            
        } catch (Exception $e) {
            $conn->rollback();
            $message = " Payment failed: " . $e->getMessage();
            $message_type = "error";
        }
    }
}

// Fetch recent transactions
$recent_transactions = [];
$sql_recent = "SELECT description, amount, created_at FROM transactions WHERE user_id = ? AND type = 'debit' ORDER BY created_at DESC LIMIT 5";
$stmt_recent = $conn->prepare($sql_recent);
if ($stmt_recent) {
    $stmt_recent->bind_param("i", $user_id);
    $stmt_recent->execute();
    $result_recent = $stmt_recent->get_result();
    while ($row = $result_recent->fetch_assoc()) {
        $recent_transactions[] = $row;
    }
    $stmt_recent->close();
}

// Calculate total reward points
$total_reward_points = 0;
$sql_total_spent = "SELECT COALESCE(SUM(final_amount), 0) as total_spent FROM bill_payments WHERE user_id = ?";
$stmt_total = $conn->prepare($sql_total_spent);
if ($stmt_total) {
    $stmt_total->bind_param("i", $user_id);
    $stmt_total->execute();
    $result_total = $stmt_total->get_result();
    if ($row = $result_total->fetch_assoc()) {
        $total_spent = $row['total_spent'] ?? 0;
        $total_reward_points = floor($total_spent / 100);
    }
    $stmt_total->close();
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bill Payments - Rupali Smart eBanking BD</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://kit.fontawesome.com/42d5adcbca.js" crossorigin="anonymous"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f8fafc;
            color: #334155;
        }

        .sidebar {
            background: linear-gradient(180deg, #1a4b8c 0%, #153a6d 100%);
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
        }

        .nav-item {
            transition: all 0.3s ease;
            color: #cbd5e1;
        }

        .nav-item:hover, .nav-item.active {
            background-color: rgba(255, 255, 255, 0.1);
            color: white;
            transform: translateX(5px);
        }

        .card {
            background: white;
            transition: all 0.3s ease;
            border: 1px solid #e2e8f0;
        }

        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }

        .user-avatar {
            background: linear-gradient(135deg, #1a4b8c 0%, #2c5da9 100%);
            box-shadow: 0 4px 10px rgba(26, 75, 140, 0.3);
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .fade-in {
            animation: fadeIn 0.5s ease forwards;
        }

        .discount-preview {
            transition: all 0.3s ease;
        }
    </style>
</head>
<body class="flex">

<!-- Sidebar -->
<aside class="sidebar w-64 min-h-screen text-white p-6 fixed z-50">
    <div class="logo-container flex items-center space-x-3 mb-10">
        <div class="logo bg-white text-blue-700 font-bold w-12 h-12 flex items-center justify-center rounded-full shadow-lg">RB</div>
        <h1 class="text-xl font-bold bg-gradient-to-r from-white to-blue-200 bg-clip-text text-transparent">Rupali Smart eBanking</h1>
    </div>
    
    <nav class="space-y-3">
        <a href="dashboard.php" class="nav-item block py-3 px-4 rounded-lg">
            <i class="fas fa-home mr-3 text-blue-400"></i>Dashboard
        </a>
        <a href="accounts.php" class="nav-item block py-3 px-4 rounded-lg">
            <i class="fas fa-wallet mr-3 text-green-400"></i>Accounts
        </a>
        <a href="transactions.php" class="nav-item block py-3 px-4 rounded-lg">
            <i class="fas fa-exchange-alt mr-3 text-purple-400"></i>Transactions
        </a>
        <a href="bill_payments.php" class="nav-item block py-3 px-4 rounded-lg active">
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
            <h2 class="text-3xl font-bold text-slate-800 mb-2">Bill Payments </h2>
            <p class="text-slate-600">Pay your bills quickly and securely</p>
        </div>
        <div class="flex items-center space-x-4">
            <span class="user-avatar text-white px-4 py-2 rounded-full font-bold text-lg shadow-lg">
                <?php echo strtoupper(substr($full_name, 0, 1)); ?>
            </span>
            <span class="text-slate-700 font-medium"><?php echo htmlspecialchars($email); ?></span>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-8 mb-8">
        <div class="card rounded-2xl p-6 shadow-xl fade-in">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-gray-600 font-medium">Account Balance</h3>
                <i class="fas fa-wallet text-blue-500 text-xl"></i>
            </div>
            <p class="text-3xl font-bold text-blue-600">BDT <?php echo number_format($balance, 2); ?></p>
            <div class="mt-2 text-sm text-gray-500">
                <?php echo htmlspecialchars($account_type); ?> Account
            </div>
        </div>
        
        <div class="card rounded-2xl p-6 shadow-xl fade-in">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-gray-600 font-medium">Applied Offers</h3>
                <i class="fas fa-tags text-green-500 text-xl"></i>
            </div>
            <p class="text-3xl font-bold text-green-600"><?php echo count($applied_offers); ?></p>
            <div class="mt-2 text-sm text-gray-500">
                Active Discounts
            </div>
        </div>
        
        <div class="card rounded-2xl p-6 shadow-xl fade-in">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-gray-600 font-medium">Reward Points</h3>
                <i class="fas fa-star text-purple-500 text-xl"></i>
            </div>
            <p class="text-3xl font-bold text-purple-600"><?php echo $total_reward_points; ?></p>
            <div class="mt-2 text-sm text-gray-500">
                Total Points Earned
            </div>
        </div>
    </div>

    <!-- Message Display -->
    <?php if($message): ?>
        <div class="card rounded-2xl p-6 mb-8 fade-in <?php echo $message_type === 'success' ? 'bg-green-50 border-2 border-green-200' : 'bg-red-50 border-2 border-red-200'; ?>">
            <div class="flex items-start">
                <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : 'exclamation-circle'; ?> mr-3 text-<?php echo $message_type === 'success' ? 'green' : 'red'; ?>-500 text-xl mt-1"></i>
                <span class="text-<?php echo $message_type === 'success' ? 'green' : 'red'; ?>-700 font-medium"><?php echo nl2br($message); ?></span>
            </div>
        </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
        <!-- Payment Form -->
        <div class="card rounded-2xl p-6 shadow-xl fade-in">
            <h3 class="text-2xl font-bold text-gray-800 mb-6">
                <i class="fas fa-credit-card text-blue-500 mr-3"></i>
                Make a Payment
            </h3>
            
            <form method="POST" class="space-y-4" id="paymentForm">
                <input type="hidden" name="submit_payment" value="1">
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Account Number</label>
                    <input type="text" name="account_number" required 
                           class="w-full p-3 rounded-lg border focus:ring-2 focus:ring-blue-500"
                           value="<?php echo htmlspecialchars($account_number); ?>" readonly>
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Service Type *</label>
                    <select name="service_type" required class="w-full p-3 rounded-lg border focus:ring-2 focus:ring-blue-500">
                        <option value="">-- Choose Service --</option>
                        <option value="Mobile Recharge">📱 Mobile Recharge</option>
                        <option value="Internet Bill">🌐 Internet Bill</option>
                        <option value="Electricity Bill">⚡ Electricity Bill</option>
                        <option value="Water Bill">💧 Water Bill</option>
                        <option value="Cable TV Bill">📺 Cable TV Bill</option>
                    </select>
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Service Provider *</label>
                    <select name="provider" id="providerSelect" required class="w-full p-3 rounded-lg border focus:ring-2 focus:ring-blue-500">
                        <option value="">-- Choose Provider --</option>
                        <optgroup label="Mobile Operators" data-service="Mobile Recharge">
                            <option value="Grameenphone">Grameenphone</option>
                            <option value="Robi">Robi</option>
                            <option value="Airtel">Airtel</option>
                            <option value="Banglalink">Banglalink</option>
                            <option value="Teletalk">Teletalk</option>
                        </optgroup>
                        <optgroup label="Internet Providers" data-service="Internet Bill">
                            <option value="Link3">Link3 Technologies</option>
                            <option value="AmberIT">Amber IT</option>
                            <option value="Carnival">Carnival Internet</option>
                            <option value="BDCom">BDCom Online</option>
                            <option value="Triangle">Triangle Communication</option>
                            <option value="Sam Online">Sam Online</option>
                        </optgroup>
                        <optgroup label="Electricity Providers" data-service="Electricity Bill">
                            <option value="DESCO">DESCO (Dhaka Electric Supply)</option>
                            <option value="DPDC">DPDC (Dhaka Power Distribution)</option>
                            <option value="BPDB">BPDB (Bangladesh Power Dev. Board)</option>
                            <option value="NESCO">NESCO (Northern Electricity)</option>
                            <option value="WZPDCL">WZPDCL (West Zone Power)</option>
                        </optgroup>
                        <optgroup label="Water Authorities" data-service="Water Bill">
                            <option value="DWASA">DWASA (Dhaka Water Supply)</option>
                            <option value="CWASA">CWASA (Chittagong Water Supply)</option>
                            <option value="KWASA">KWASA (Khulna Water Supply)</option>
                            <option value="RWASA">RWASA (Rajshahi Water Supply)</option>
                        </optgroup>
                        <optgroup label="Cable TV Providers" data-service="Cable TV Bill">
                            <option value="Akash DTH">Akash DTH</option>
                            <option value="Dish Home">Dish Home</option>
                            <option value="TeleSamad">TeleSamad Cable</option>
                            <option value="Jadoo Digital">Jadoo Digital</option>
                            <option value="Multi Choice">Multi Choice Cable</option>
                            <option value="SA TV">SA TV Cable Network</option>
                        </optgroup>
                    </select>
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Select Offer (Optional)</label>
                    <select name="selected_offer" id="offerSelect" class="w-full p-3 rounded-lg border focus:ring-2 focus:ring-green-500">
                        <option value="0" data-discount="0">No Offer</option>
                        <?php foreach($applied_offers as $offer): ?>
                        <option value="<?php echo $offer['id']; ?>" data-discount="<?php echo $offer['discount_percent']; ?>">
                            <?php echo htmlspecialchars($offer['offer_title']); ?> - <?php echo $offer['discount_percent']; ?>% OFF
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if(empty($applied_offers)): ?>
                    <p class="text-sm text-gray-500 mt-1">
                        <a href="offers_rewards.php" class="text-blue-600 hover:underline">Apply offers first</a> to get discounts
                    </p>
                    <?php endif; ?>
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Amount (BDT) *</label>
                    <input type="number" step="0.01" min="1" name="amount" id="amountInput" required 
                           class="w-full p-3 rounded-lg border focus:ring-2 focus:ring-blue-500"
                           placeholder="Enter amount">
                    <p class="text-sm text-gray-500 mt-1">Available: BDT <?php echo number_format($balance, 2); ?></p>
                </div>
                
                <!-- Discount Preview -->
                <div id="discountPreview" class="p-4 bg-green-50 border-2 border-green-200 rounded-lg discount-preview" style="display: none;">
                    <h4 class="font-semibold text-green-800 mb-2">Payment Summary</h4>
                    <div class="space-y-1 text-sm">
                        <div class="flex justify-between">
                            <span>Original Amount:</span>
                            <span id="originalAmount" class="font-semibold">BDT 0.00</span>
                        </div>
                        <div class="flex justify-between text-green-600">
                            <span>Discount (<span id="discountPercent">0</span>%):</span>
                            <span id="discountAmount" class="font-semibold">- BDT 0.00</span>
                        </div>
                        <div class="flex justify-between text-lg font-bold text-green-700 pt-2 border-t border-green-300">
                            <span>Final Amount:</span>
                            <span id="finalAmount">BDT 0.00</span>
                        </div>
                    </div>
                </div>
                
                <button type="submit" 
                        class="w-full bg-green-600 hover:bg-green-700 text-white font-semibold py-3 px-4 rounded-lg transition duration-300">
                    <i class="fas fa-paper-plane mr-2"></i> Pay Now
                </button>
            </form>
        </div>
        
        <!-- Your Applied Offers -->
        <div class="card rounded-2xl p-6 shadow-xl fade-in">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-2xl font-bold text-gray-800">
                    <i class="fas fa-tags text-green-500 mr-3"></i>
                    Your Applied Offers
                </h3>
                <span class="bg-green-100 text-green-800 px-3 py-1 rounded-full text-sm font-medium">
                    <?php echo count($applied_offers); ?> active
                </span>
            </div>
            
            <?php if(empty($applied_offers)): ?>
            <div class="text-center py-8">
                <i class="fas fa-gift text-6xl text-gray-300 mb-4"></i>
                <h4 class="text-lg font-semibold text-gray-600 mb-2">No Applied Offers</h4>
                <p class="text-gray-500 mb-4">Apply offers to get discounts on payments</p>
                <a href="offers_rewards.php" class="inline-block bg-green-600 text-white px-6 py-3 rounded-lg hover:bg-green-700 transition">
                    <i class="fas fa-plus-circle mr-2"></i>Browse Offers
                </a>
            </div>
            <?php else: ?>
            <div class="space-y-4">
                <?php foreach($applied_offers as $offer): ?>
                <div class="border-2 border-green-200 rounded-lg p-4 bg-green-50">
                    <div class="flex items-start justify-between">
                        <div class="flex-1">
                            <h4 class="font-bold text-gray-800"><?php echo htmlspecialchars($offer['offer_title']); ?></h4>
                            <p class="text-green-600 font-bold text-xl mt-1"><?php echo $offer['discount_percent']; ?>% OFF</p>
                            <p class="text-xs text-gray-500 mt-2">
                                Code: OFFER<?php echo $offer['offer_id']; ?>
                            </p>
                        </div>
                        <span class="bg-green-500 text-white px-3 py-1 rounded-full text-xs font-bold">
                            ACTIVE
                        </span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <div class="mt-6 p-4 bg-blue-50 rounded-lg">
                <h4 class="font-semibold text-blue-800 mb-2">
                    <i class="fas fa-lightbulb mr-2"></i>How to Use
                </h4>
                <ul class="text-sm text-blue-600 space-y-1">
                    <li>• Select an offer from dropdown above</li>
                    <li>• Discount will auto-calculate</li>
                    <li>• Offer becomes "used" after payment</li>
                    <li>• Browse more offers anytime</li>
                </ul>
            </div>
            <?php endif; ?>
        </div>
    </div>
</main>
<script>
const offerSelect = document.getElementById('offerSelect');
const amountInput = document.getElementById('amountInput');
const discountPreview = document.getElementById('discountPreview');

function updateDiscountPreview() {
    const amount = parseFloat(amountInput.value) || 0;
    const selectedOption = offerSelect.options[offerSelect.selectedIndex];
    const discountPercent = parseFloat(selectedOption.getAttribute('data-discount')) || 0;
    
    if (amount > 0 && discountPercent > 0) {
        const discountAmount = (amount * discountPercent) / 100;
        const finalAmount = amount - discountAmount;
        
        document.getElementById('originalAmount').textContent = 'BDT ' + amount.toFixed(2);
        document.getElementById('discountPercent').textContent = discountPercent;
        document.getElementById('discountAmount').textContent = '- BDT ' + discountAmount.toFixed(2);
        document.getElementById('finalAmount').textContent = 'BDT ' + finalAmount.toFixed(2);
        
        discountPreview.style.display = 'block';
    } else {
        discountPreview.style.display = 'none';
    }
}

offerSelect.addEventListener('change', updateDiscountPreview);
amountInput.addEventListener('input', updateDiscountPreview);

// Form validation
document.getElementById('paymentForm').addEventListener('submit', function(e) {
    const amount = parseFloat(amountInput.value);
    const balance = <?php echo $balance; ?>;
    
    if (amount > balance) {
        e.preventDefault();
        alert('Insufficient balance. Your available balance is BDT ' + balance.toFixed(2));
        return false;
    }
});
</script>
</body>
</html>