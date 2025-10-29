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

// Create offers table if not exists
$check_table = $conn->query("SHOW TABLES LIKE 'applied_offers'");
if ($check_table->num_rows == 0) {
    $create_table_sql = "CREATE TABLE applied_offers (
        id INT PRIMARY KEY AUTO_INCREMENT,
        user_id INT NOT NULL,
        offer_id INT NOT NULL,
        offer_title VARCHAR(255),
        discount_percent INT,
        applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        status ENUM('active', 'used', 'expired') DEFAULT 'active',
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )";
    $conn->query($create_table_sql);
}

// Fetch user account balance
$balance = 0;
$account_type = 'N/A';
$reward_points = 0;

$sql_user = "SELECT balance, account_type FROM users WHERE id = ?";
$stmt_user = $conn->prepare($sql_user);
$stmt_user->bind_param("i", $user_id);
$stmt_user->execute();
$stmt_user->bind_result($balance, $account_type);
$stmt_user->fetch();
$stmt_user->close();

// Calculate reward points
$sql_spent = "SELECT COALESCE(SUM(amount), 0) as total_spent FROM transactions WHERE user_id = ? AND type = 'debit'";
$stmt_spent = $conn->prepare($sql_spent);
$stmt_spent->bind_param("i", $user_id);
$stmt_spent->execute();
$stmt_spent->bind_result($total_spent);
$stmt_spent->fetch();
$stmt_spent->close();

$reward_points = floor($total_spent / 100);

// Available offers
$available_offers = [
    [
        'id' => 1,
        'title' => 'Bill Payment Bonanza',
        'description' => 'Get 15% cashback on all utility bill payments above 1000 BDT',
        'discount' => 15,
        'valid_till' => date('Y-m-d', strtotime('+30 days')),
        'category' => 'bill_payment',
        'icon' => 'fa-receipt',
        'color' => 'green',
        'min_amount' => 1000
    ],
    [
        'id' => 2,
        'title' => 'Mobile Recharge Magic',
        'description' => '20% discount on mobile recharges of 500 BDT or more',
        'discount' => 20,
        'valid_till' => date('Y-m-d', strtotime('+10 days')),
        'category' => 'mobile',
        'icon' => 'fa-mobile-alt',
        'color' => 'blue',
        'min_amount' => 500
    ],
    [
        'id' => 3,
        'title' => 'Weekend Special',
        'description' => 'Extra 10% discount on all payments made during weekends',
        'discount' => 10,
        'valid_till' => date('Y-m-d', strtotime('+60 days')),
        'category' => 'weekend',
        'icon' => 'fa-calendar-week',
        'color' => 'purple',
        'min_amount' => 0
    ],
    [
        'id' => 4,
        'title' => 'New User Welcome',
        'description' => '25% off on your first bill payment with us',
        'discount' => 25,
        'valid_till' => date('Y-m-d', strtotime('+90 days')),
        'category' => 'welcome',
        'icon' => 'fa-gift',
        'color' => 'red',
        'min_amount' => 0
    ]
];

// Check applied offers
$applied_offers = [];
$sql_applied = "SELECT offer_id FROM applied_offers WHERE user_id = ? AND status = 'active'";
$stmt_applied = $conn->prepare($sql_applied);
$stmt_applied->bind_param("i", $user_id);
$stmt_applied->execute();
$result_applied = $stmt_applied->get_result();
while ($row = $result_applied->fetch_assoc()) {
    $applied_offers[] = $row['offer_id'];
}
$stmt_applied->close();

// Handle offer application
$message = "";
$message_type = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['apply_offer'])) {
    $offer_id = intval($_POST['offer_id']);
    
    // Check if already applied
    $check_sql = "SELECT id FROM applied_offers WHERE user_id = ? AND offer_id = ? AND status = 'active'";
    $stmt_check = $conn->prepare($check_sql);
    $stmt_check->bind_param("ii", $user_id, $offer_id);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();
    
    if ($result_check->num_rows > 0) {
        $message = "This offer is already applied to your account!";
        $message_type = "warning";
    } else {
        // Find offer details
        $selected_offer = null;
        foreach ($available_offers as $offer) {
            if ($offer['id'] == $offer_id) {
                $selected_offer = $offer;
                break;
            }
        }
        
        if ($selected_offer) {
            $insert_sql = "INSERT INTO applied_offers (user_id, offer_id, offer_title, discount_percent) VALUES (?, ?, ?, ?)";
            $stmt_insert = $conn->prepare($insert_sql);
            $stmt_insert->bind_param("iisi", $user_id, $offer_id, $selected_offer['title'], $selected_offer['discount']);
            
            if ($stmt_insert->execute()) {
                $message = " Offer applied successfully! Use code OFFER" . $offer_id . " at checkout to get " . $selected_offer['discount'] . "% discount.";
                $message_type = "success";
                $applied_offers[] = $offer_id;
            } else {
                $message = " Failed to apply offer. Please try again.";
                $message_type = "error";
            }
            $stmt_insert->close();
        }
    }
    $stmt_check->close();
}

// Handle reward redemption
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['redeem_rewards'])) {
    $redeem_points = intval($_POST['points'] ?? 0);
    $redemption_type = $_POST['redemption_type'] ?? '';
    
    if ($redeem_points <= 0) {
        $message = "Please enter a valid number of points to redeem.";
        $message_type = "error";
    } elseif ($redeem_points > $reward_points) {
        $message = "You don't have enough reward points. Available points: " . $reward_points;
        $message_type = "error";
    } elseif ($redeem_points < 100) {
        $message = "Minimum redemption is 100 points.";
        $message_type = "error";
    } else {
        $redemption_value = ($redeem_points / 100) * 10;
        
        $conn->begin_transaction();
        try {
            $description = "Reward points redemption - " . $redemption_type . " (" . $redeem_points . " points)";
            $stmt = $conn->prepare("INSERT INTO transactions (user_id, from_account, to_account, account_number, description, amount, type) VALUES (?, 'Reward System', ?, ?, ?, ?, 'credit')");
            $stmt->bind_param("isssd", $user_id, $account_number, $account_number, $description, $redemption_value);
            $stmt->execute();
            $stmt->close();

            $new_balance = $balance + $redemption_value;
            $stmt_update = $conn->prepare("UPDATE users SET balance = ? WHERE id = ?");
            $stmt_update->bind_param("di", $new_balance, $user_id);
            $stmt_update->execute();
            $stmt_update->close();

            $conn->commit();
            
            $message = "✅ Successfully redeemed " . $redeem_points . " points for BDT " . number_format($redemption_value, 2);
            $message_type = "success";
            $balance = $new_balance;
            $reward_points -= $redeem_points;
        } catch (Exception $e) {
            $conn->rollback();
            $message = " Redemption failed. Please try again.";
            $message_type = "error";
        }
    }
}

// Fetch redemption history
$redemption_history = [];
$sql_redemption = "SELECT description, amount, created_at FROM transactions 
                  WHERE user_id = ? AND type = 'credit' AND description LIKE '%reward%' 
                  ORDER BY created_at DESC LIMIT 5";
$stmt_redemption = $conn->prepare($sql_redemption);
if ($stmt_redemption) {
    $stmt_redemption->bind_param("i", $user_id);
    $stmt_redemption->execute();
    $result_redemption = $stmt_redemption->get_result();
    while ($row = $result_redemption->fetch_assoc()) {
        preg_match('/(\d+) points/', $row['description'], $matches);
        $points_used = $matches[1] ?? 0;
        $row['points_used'] = $points_used;
        $redemption_history[] = $row;
    }
    $stmt_redemption->close();
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Offers & Rewards - Rupali Smart eBanking BD</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://kit.fontawesome.com/42d5adcbca.js" crossorigin="anonymous"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #1a4b8c;
            --secondary: #f8b739;
            --accent: #2e7d32;
            --light: #f5f7fa;
            --dark: #2c3e50;
            --text: #333;
        }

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

        .offer-card {
            transition: all 0.3s ease;
            position: relative;
        }

        .offer-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15);
        }

        .offer-applied {
            background: linear-gradient(135deg, #dcfce7 0%, #bbf7d0 100%);
            border: 2px solid #22c55e;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .fade-in {
            animation: fadeIn 0.5s ease forwards;
        }

        .progress-bar {
            transition: width 2s ease-in-out;
        }
    </style>
</head>
<body class="flex">

<!-- Sidebar Navigation -->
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
        <a href="bill_payments.php" class="nav-item block py-3 px-4 rounded-lg">
            <i class="fas fa-receipt mr-3 text-yellow-400"></i>Bill Payments
        </a>
        <a href="offers_rewards.php" class="nav-item block py-3 px-4 rounded-lg active">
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
                Offers & Rewards
                <span class="inline-block"></span>
            </h2>
            <p class="text-slate-600">Discover amazing offers and redeem your reward points</p>
        </div>
        <div class="flex items-center space-x-4">
            <span class="user-avatar text-white px-4 py-2 rounded-full font-bold text-lg shadow-lg">
                <?php echo strtoupper(substr($full_name, 0, 1)); ?>
            </span>
            <span class="text-slate-700 font-medium"><?php echo htmlspecialchars($email); ?></span>
        </div>
    </div>

    <!-- Message Display -->
    <?php if($message): ?>
        <div class="card rounded-2xl p-6 mb-8 fade-in <?php echo $message_type === 'success' ? 'bg-green-50 border-2 border-green-200' : ($message_type === 'warning' ? 'bg-yellow-50 border-2 border-yellow-200' : 'bg-red-50 border-2 border-red-200'); ?>">
            <div class="flex items-center">
                <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : ($message_type === 'warning' ? 'exclamation-triangle' : 'exclamation-circle'); ?> mr-3 text-<?php echo $message_type === 'success' ? 'green' : ($message_type === 'warning' ? 'yellow' : 'red'); ?>-500 text-xl"></i>
                <span class="text-<?php echo $message_type === 'success' ? 'green' : ($message_type === 'warning' ? 'yellow' : 'red'); ?>-700 font-medium"><?php echo $message; ?></span>
            </div>
        </div>
    <?php endif; ?>

    <!-- Stats Cards -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-8 mb-8">
        <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.1s">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-gray-600 font-medium">Reward Points</h3>
                <i class="fas fa-star text-yellow-500 text-xl"></i>
            </div>
            <p class="text-3xl font-bold text-yellow-600"><?php echo $reward_points; ?></p>
            <div class="mt-2 text-sm text-gray-500">
                <i class="fas fa-coins text-yellow-500 mr-1"></i>
                Available Points
            </div>
        </div>
        
        <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.2s">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-gray-600 font-medium">Applied Offers</h3>
                <i class="fas fa-check-circle text-green-500 text-xl"></i>
            </div>
            <p class="text-3xl font-bold text-green-600"><?php echo count($applied_offers); ?></p>
            <div class="mt-2 text-sm text-gray-500">
                <i class="fas fa-tags text-green-500 mr-1"></i>
                Active Offers
            </div>
        </div>
        
        <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.3s">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-gray-600 font-medium">Total Spent</h3>
                <i class="fas fa-chart-line text-purple-500 text-xl"></i>
            </div>
            <p class="text-3xl font-bold text-purple-600">BDT <?php echo number_format($total_spent, 2); ?></p>
            <div class="mt-2 text-sm text-gray-500">
                <i class="fas fa-receipt text-purple-500 mr-1"></i>
                All Transactions
            </div>
        </div>
    </div>

    <!-- Available Offers -->
    <div class="card rounded-2xl p-6 shadow-xl fade-in mb-8" style="animation-delay: 0.4s">
        <div class="flex items-center justify-between mb-6">
            <h3 class="text-2xl font-bold text-gray-800">
                <i class="fas fa-tags text-green-500 mr-3"></i>
                Special Offers
            </h3>
            <span class="bg-green-100 text-green-800 px-3 py-1 rounded-full text-sm font-medium">
                Click to Apply
            </span>
        </div>
        
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <?php foreach($available_offers as $offer): 
                $is_applied = in_array($offer['id'], $applied_offers);
            ?>
            <div class="offer-card border-2 rounded-lg p-6 <?php echo $is_applied ? 'offer-applied' : 'border-gray-200'; ?>">
                <?php if($is_applied): ?>
                <div class="absolute top-2 right-2 bg-green-500 text-white px-3 py-1 rounded-full text-xs font-bold flex items-center">
                    <i class="fas fa-check mr-1"></i> Applied
                </div>
                <?php endif; ?>
                
                <div class="flex items-start justify-between mb-4">
                    <div class="flex items-center">
                        <div class="bg-<?php echo $offer['color']; ?>-100 p-3 rounded-full mr-4">
                            <i class="fas <?php echo $offer['icon']; ?> text-<?php echo $offer['color']; ?>-600 text-2xl"></i>
                        </div>
                        <div>
                            <h4 class="font-bold text-gray-800 text-lg mb-1"><?php echo $offer['title']; ?></h4>
                            <span class="bg-<?php echo $offer['color']; ?>-100 text-<?php echo $offer['color']; ?>-800 px-3 py-1 rounded-full text-sm font-bold">
                                <?php echo $offer['discount']; ?>% OFF
                            </span>
                        </div>
                    </div>
                </div>
                
                <p class="text-gray-600 mb-4"><?php echo $offer['description']; ?></p>
                
                <div class="flex items-center justify-between mb-4">
                    <span class="text-sm text-gray-500">
                        <i class="far fa-clock mr-1"></i>
                        Valid till: <?php echo date('M j, Y', strtotime($offer['valid_till'])); ?>
                    </span>
                    <?php if($offer['min_amount'] > 0): ?>
                    <span class="text-xs bg-gray-100 text-gray-700 px-2 py-1 rounded">
                        Min: BDT <?php echo $offer['min_amount']; ?>
                    </span>
                    <?php endif; ?>
                </div>
                
                <form method="POST" class="w-full">
                    <input type="hidden" name="apply_offer" value="1">
                    <input type="hidden" name="offer_id" value="<?php echo $offer['id']; ?>">
                    <button type="submit" 
                            class="w-full <?php echo $is_applied ? 'bg-gray-400 cursor-not-allowed' : 'bg-' . $offer['color'] . '-600 hover:bg-' . $offer['color'] . '-700'; ?> text-white px-4 py-3 rounded-lg font-semibold transition duration-300 flex items-center justify-center"
                            <?php echo $is_applied ? 'disabled' : ''; ?>>
                        <i class="fas fa-<?php echo $is_applied ? 'check' : 'plus-circle'; ?> mr-2"></i>
                        <?php echo $is_applied ? 'Already Applied' : 'Apply Offer'; ?>
                    </button>
                </form>
                
                <?php if($is_applied): ?>
                <p class="text-center text-xs text-green-700 mt-2">
                    <i class="fas fa-info-circle mr-1"></i>
                    Use code: <strong>OFFER<?php echo $offer['id']; ?></strong> at checkout
                </p>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
        <!-- Reward Redemption -->
        <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.5s">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-2xl font-bold text-gray-800">
                    <i class="fas fa-gift text-red-500 mr-3"></i>
                    Redeem Rewards
                </h3>
                <span class="bg-red-100 text-red-800 px-3 py-1 rounded-full text-sm font-medium">
                    <?php echo $reward_points; ?> pts
                </span>
            </div>
            
            <div class="mb-6 p-4 bg-gradient-to-r from-yellow-50 to-amber-50 rounded-lg border border-yellow-200">
                <h4 class="font-semibold text-yellow-800 mb-2">
                    <i class="fas fa-info-circle mr-2"></i>Reward Points System
                </h4>
                <ul class="text-sm text-yellow-700 space-y-1">
                    <li>• Earn 1 point for every 100 BDT spent</li>
                    <li>• 40 points = 10 BDT redemption value</li>
                    <li>• Points never expire</li>
                    <li>• Redeem anytime for account credit</li>
                </ul>
            </div>
            
            <form method="POST" class="space-y-4">
                <input type="hidden" name="redeem_rewards" value="1">
                
                <div>
                    <label for="points" class="block text-sm font-medium text-gray-700 mb-1">Points to Redeem</label>
                    <input type="number" id="points" name="points" min="100" max="<?php echo $reward_points; ?>" 
                           step="100" required class="w-full p-3 rounded-lg border focus:outline-none focus:ring-2 focus:ring-red-500"
                           placeholder="Enter points (min: 100)" value="100">
                    <p class="text-sm text-gray-500 mt-1">Minimum redemption: 100 points (10 BDT)</p>
                </div>
                
                <div>
                    <label for="redemption_type" class="block text-sm font-medium text-gray-700 mb-1">Redemption Type</label>
                    <select id="redemption_type" name="redemption_type" class="w-full p-3 rounded-lg border focus:outline-none focus:ring-2 focus:ring-red-500">
                        <option value="Account Credit">Account Credit</option>
                        <option value="Bill Payment">Bill Payment Discount</option>
                        <option value="Cashback">Cashback Offer</option>
                    </select>
                </div>
                
                <div class="p-4 bg-gray-50 rounded-lg">
                    <h4 class="font-semibold text-gray-800 mb-2">Redemption Preview</h4>
                    <div class="flex justify-between text-sm">
                        <span>Points to redeem:</span>
                        <span id="preview-points" class="font-semibold">20</span>
                    </div>
                    <div class="flex justify-between text-sm">
                        <span>Equivalent value:</span>
                        <span id="preview-value" class="font-semibold">BDT 10.00</span>
                    </div>
                </div>
                
                <button type="submit" 
                        class="w-full bg-red-600 hover:bg-red-700 text-white font-semibold py-3 px-4 rounded-lg transition duration-300 flex items-center justify-center <?php echo $reward_points < 100 ? 'opacity-50 cursor-not-allowed' : ''; ?>"
                        <?php echo $reward_points < 100 ? 'disabled' : ''; ?>>
                    <i class="fas fa-gift mr-2"></i> 
                    <?php echo $reward_points < 100 ? 'Insufficient Points' : 'Redeem Now'; ?>
                </button>
            </form>
        </div>
        
        <!-- Reward Tiers -->
        <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.6s">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-2xl font-bold text-gray-800">
                    <i class="fas fa-trophy text-purple-500 mr-3"></i>
                    Reward Tiers
                </h3>
            </div>
            
            <div class="space-y-6">
                <!-- Bronze Tier -->
                <div class="p-4 border-2 border-amber-200 rounded-lg bg-amber-50">
                    <div class="flex items-center justify-between mb-2">
                        <div class="flex items-center">
                            <i class="fas fa-medal text-amber-600 text-2xl mr-3"></i>
                            <div>
                                <h4 class="font-bold text-amber-800">Bronze Tier</h4>
                                <p class="text-sm text-amber-600">0 - 999 points</p>
                            </div>
                        </div>
                        <span class="bg-amber-100 text-amber-800 px-2 py-1 rounded text-xs font-medium">
                            <?php echo $reward_points < 1000 ? 'Current' : 'Achieved'; ?>
                        </span>
                    </div>
                    <div class="w-full bg-amber-200 rounded-full h-2">
                        <div class="bg-amber-600 h-2 rounded-full progress-bar" 
                             style="width: <?php echo min(($reward_points / 1000) * 100, 100); ?>%"></div>
                    </div>
                    <p class="text-xs text-amber-700 mt-2">Benefits: Basic rewards redemption</p>
                </div>
                
                <!-- Silver Tier -->
                <div class="p-4 border-2 border-gray-300 rounded-lg bg-gray-50">
                    <div class="flex items-center justify-between mb-2">
                        <div class="flex items-center">
                            <i class="fas fa-medal text-gray-500 text-2xl mr-3"></i>
                            <div>
                                <h4 class="font-bold text-gray-700">Silver Tier</h4>
                                <p class="text-sm text-gray-600">1,000 - 4,999 points</p>
                            </div>
                        </div>
                        <span class="bg-gray-100 text-gray-800 px-2 py-1 rounded text-xs font-medium">
                            <?php echo $reward_points >= 1000 && $reward_points < 5000 ? 'Current' : ($reward_points >= 5000 ? 'Achieved' : 'Locked'); ?>
                        </span>
                    </div>
                    <div class="w-full bg-gray-300 rounded-full h-2">
                        <div class="bg-gray-500 h-2 rounded-full progress-bar" 
                             style="width: <?php echo min(max(($reward_points - 1000) / 4000 * 100, 0), 100); ?>%"></div>
                    </div>
                    <p class="text-xs text-gray-600 mt-2">Benefits: +5% bonus on redemptions</p>
                </div>
                
                <!-- Gold Tier -->
                <div class="p-4 border-2 border-yellow-300 rounded-lg bg-yellow-50">
                    <div class="flex items-center justify-between mb-2">
                        <div class="flex items-center">
                            <i class="fas fa-medal text-yellow-600 text-2xl mr-3"></i>
                            <div>
                                <h4 class="font-bold text-yellow-800">Gold Tier</h4>
                                <p class="text-sm text-yellow-600">5,000+ points</p>
                            </div>
                        </div>
                        <span class="bg-yellow-100 text-yellow-800 px-2 py-1 rounded text-xs font-medium">
                            <?php echo $reward_points >= 5000 ? 'Current' : 'Locked'; ?>
                        </span>
                    </div>
                    <div class="w-full bg-yellow-200 rounded-full h-2">
                        <div class="bg-yellow-600 h-2 rounded-full progress-bar" 
                             style="width: <?php echo min(max(($reward_points - 5000) / 5000 * 100, 0), 100); ?>%"></div>
                    </div>
                    <p class="text-xs text-yellow-700 mt-2">Benefits: +10% bonus, priority support</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Redemption History -->
    <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.7s">
        <div class="flex items-center justify-between mb-6">
            <h3 class="text-2xl font-bold text-gray-800">
                <i class="fas fa-history text-purple-500 mr-3"></i>
                Redemption History
            </h3>
        </div>
        
        <div class="space-y-4">
            <?php if(empty($redemption_history)): ?>
                <div class="text-center py-8 text-gray-500">
                    <i class="fas fa-gift text-4xl mb-3 text-gray-300"></i>
                    <p class="text-lg">No redemption history</p>
                    <p class="text-sm text-gray-400">Your reward redemptions will appear here</p>
                </div>
            <?php else: ?>
                <?php foreach($redemption_history as $redemption): ?>
                <div class="border border-gray-200 rounded-lg p-4 hover:bg-gray-50 transition duration-300">
                    <div class="flex justify-between items-center">
                        <div>
                            <h4 class="font-semibold text-gray-800"><?php echo htmlspecialchars($redemption['description']); ?></h4>
                            <p class="text-sm text-gray-500">
                                <i class="far fa-clock mr-1"></i>
                                <?php echo date('M j, Y g:i A', strtotime($redemption['created_at'])); ?>
                            </p>
                        </div>
                        <div class="text-right">
                            <p class="font-bold text-green-600">+ BDT <?php echo number_format($redemption['amount'], 2); ?></p>
                            <p class="text-xs text-gray-500"><?php echo $redemption['points_used']; ?> points</p>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Points redemption preview
    const pointsInput = document.getElementById('points');
    const previewPoints = document.getElementById('preview-points');
    const previewValue = document.getElementById('preview-value');
    
    if (pointsInput) {
        pointsInput.addEventListener('input', function() {
            const points = parseInt(this.value) || 0;
            const value = (points / 100) * 10;
            
            previewPoints.textContent = points.toLocaleString() + ' points';
            previewValue.textContent = 'BDT ' + value.toFixed(2);
        });
        
        pointsInput.dispatchEvent(new Event('input'));
    }
    
    // Animate progress bars
    const progressBars = document.querySelectorAll('.progress-bar');
    progressBars.forEach(bar => {
        const width = bar.style.width;
        bar.style.width = '0%';
        setTimeout(() => {
            bar.style.width = width;
        }, 500);
    });
});
</script>
</body>
</html>