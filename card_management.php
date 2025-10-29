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

// Check if cards table exists, if not create it
$check_table = $conn->query("SHOW TABLES LIKE 'cards'");
if ($check_table->num_rows == 0) {
    $create_table_sql = "CREATE TABLE cards (
        id INT PRIMARY KEY AUTO_INCREMENT,
        user_id INT NOT NULL,
        card_number VARCHAR(16) NOT NULL,
        card_holder VARCHAR(100) NOT NULL,
        card_type ENUM('debit', 'credit') DEFAULT 'debit',
        card_brand ENUM('visa', 'mastercard', 'rupay') DEFAULT 'visa',
        expiry_date VARCHAR(7) NOT NULL,
        cvv VARCHAR(3) NOT NULL,
        status ENUM('active', 'blocked', 'expired') DEFAULT 'active',
        daily_limit DECIMAL(10,2) DEFAULT 50000.00,
        current_daily_spent DECIMAL(10,2) DEFAULT 0.00,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )";
    $conn->query($create_table_sql);
}

// Fetch user's cards
$user_cards = [];
$sql_cards = "SELECT * FROM cards WHERE user_id = ? ORDER BY created_at DESC";
$stmt_cards = $conn->prepare($sql_cards);
$stmt_cards->bind_param("i", $user_id);
$stmt_cards->execute();
$result_cards = $stmt_cards->get_result();
while ($row = $result_cards->fetch_assoc()) {
    $user_cards[] = $row;
}
$stmt_cards->close();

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

// Handle card actions
$message = "";
$message_type = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['block_card'])) {
        $card_id = intval($_POST['card_id']);
        $stmt = $conn->prepare("UPDATE cards SET status = 'blocked' WHERE id = ? AND user_id = ?");
        $stmt->bind_param("ii", $card_id, $user_id);
        if ($stmt->execute()) {
            $message = " Card has been blocked successfully";
            $message_type = "success";
        } else {
            $message = " Failed to block card";
            $message_type = "error";
        }
        $stmt->close();
    }
    
    elseif (isset($_POST['unblock_card'])) {
        $card_id = intval($_POST['card_id']);
        $stmt = $conn->prepare("UPDATE cards SET status = 'active' WHERE id = ? AND user_id = ?");
        $stmt->bind_param("ii", $card_id, $user_id);
        if ($stmt->execute()) {
            $message = " Card has been unblocked successfully";
            $message_type = "success";
        } else {
            $message = " Failed to unblock card";
            $message_type = "error";
        }
        $stmt->close();
    }
    
    elseif (isset($_POST['request_new_card'])) {
        // Generate random card number
        $card_number = '4' . str_pad(rand(0, 999999999999999), 15, '0', STR_PAD_LEFT); // Visa starts with 4
        $expiry_date = date('m/y', strtotime('+3 years'));
        $cvv = str_pad(rand(0, 999), 3, '0', STR_PAD_LEFT);
        
        $stmt = $conn->prepare("INSERT INTO cards (user_id, card_number, card_holder, card_type, card_brand, expiry_date, cvv, daily_limit) VALUES (?, ?, ?, 'debit', 'visa', ?, ?, 50000.00)");
        $stmt->bind_param("issss", $user_id, $card_number, $full_name, $expiry_date, $cvv);
        
        if ($stmt->execute()) {
            $message = " New debit card requested successfully! It will be delivered within 7-10 business days.";
            $message_type = "success";
        } else {
            $message = " Failed to request new card";
            $message_type = "error";
        }
        $stmt->close();
    }
    
    elseif (isset($_POST['update_limit'])) {
        $card_id = intval($_POST['card_id']);
        $new_limit = floatval($_POST['new_limit']);
        
        if ($new_limit >= 1000 && $new_limit <= 200000) {
            $stmt = $conn->prepare("UPDATE cards SET daily_limit = ? WHERE id = ? AND user_id = ?");
            $stmt->bind_param("dii", $new_limit, $card_id, $user_id);
            
            if ($stmt->execute()) {
                $message = " Daily limit updated successfully to BDT " . number_format($new_limit, 2);
                $message_type = "success";
            } else {
                $message = " Failed to update daily limit";
                $message_type = "error";
            }
            $stmt->close();
        } else {
            $message = " Daily limit must be between BDT 1,000 and BDT 200,000";
            $message_type = "error";
        }
    }
}

// Refresh cards data after actions
$user_cards = [];
$sql_cards = "SELECT * FROM cards WHERE user_id = ? ORDER BY created_at DESC";
$stmt_cards = $conn->prepare($sql_cards);
$stmt_cards->bind_param("i", $user_id);
$stmt_cards->execute();
$result_cards = $stmt_cards->get_result();
while ($row = $result_cards->fetch_assoc()) {
    $user_cards[] = $row;
}
$stmt_cards->close();

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Card Management - Rupali Smart eBanking BD</title>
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

        .bank-card {
            transition: all 0.3s ease;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 15px;
            color: white;
        }

        .bank-card.mastercard {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
        }

        .bank-card.rupay {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
        }

        .bank-card:hover {
            transform: translateY(-5px) rotate(1deg);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.2);
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .fade-in {
            animation: fadeIn 0.5s ease forwards;
        }

        .chip {
            background: linear-gradient(135deg, #ffd89b 0%, #19547b 100%);
            border-radius: 5px;
        }

        .wave {
            animation: wave 3s ease-in-out infinite;
        }

        @keyframes wave {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-5px); }
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .status-active { background-color: #d1fae5; color: #065f46; }
        .status-blocked { background-color: #fee2e2; color: #dc2626; }
        .status-expired { background-color: #fef3c7; color: #d97706; }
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
    <a href="offers_rewards.php" class="nav-item block py-3 px-4 rounded-lg">
        <i class="fas fa-gift mr-3 text-pink-400"></i>Offers & Rewards
    </a>
    <a href="card_management.php" class="nav-item block py-3 px-4 rounded-lg active">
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
                Card Management
                <span class="inline-block wave"></span>
            </h2>
            <p class="text-slate-600">Manage your debit and credit cards securely</p>
        </div>
        <div class="flex items-center space-x-4">
            <span class="user-avatar text-white px-4 py-2 rounded-full font-bold text-lg shadow-lg">
                <?php echo strtoupper(substr($full_name, 0, 1)); ?>
            </span>
            <span class="text-slate-700 font-medium"><?php echo htmlspecialchars($email); ?></span>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
        <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.1s">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-gray-600 font-medium">Total Cards</h3>
                <i class="fas fa-credit-card text-blue-500 text-xl"></i>
            </div>
            <p class="text-3xl font-bold text-blue-600"><?php echo count($user_cards); ?></p>
            <div class="mt-2 text-sm text-gray-500">
                <i class="fas fa-wallet text-blue-500 mr-1"></i>
                Active & Blocked
            </div>
        </div>
        
        <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.2s">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-gray-600 font-medium">Active Cards</h3>
                <i class="fas fa-check-circle text-green-500 text-xl"></i>
            </div>
            <p class="text-3xl font-bold text-green-600">
                <?php echo count(array_filter($user_cards, function($card) { return $card['status'] === 'active'; })); ?>
            </p>
            <div class="mt-2 text-sm text-gray-500">
                <i class="fas fa-unlock text-green-500 mr-1"></i>
                Ready to use
            </div>
        </div>
        
        <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.3s">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-gray-600 font-medium">Account Balance</h3>
                <i class="fas fa-wallet text-purple-500 text-xl"></i>
            </div>
            <p class="text-3xl font-bold text-purple-600">BDT <?php echo number_format($balance, 2); ?></p>
            <div class="mt-2 text-sm text-gray-500">
                <i class="fas fa-credit-card text-purple-500 mr-1"></i>
                Available Balance
            </div>
        </div>
        
        <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.4s">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-gray-600 font-medium">Card Types</h3>
                <i class="fas fa-tags text-orange-500 text-xl"></i>
            </div>
            <p class="text-3xl font-bold text-orange-600">
                <?php echo count(array_unique(array_column($user_cards, 'card_brand'))); ?>
            </p>
            <div class="mt-2 text-sm text-gray-500">
                <i class="fas fa-network-wired text-orange-500 mr-1"></i>
                Different Networks
            </div>
        </div>
    </div>

    <!-- Message Display -->
    <?php if($message): ?>
        <div class="card rounded-2xl p-6 mb-8 fade-in <?php echo $message_type === 'success' ? 'bg-green-50 border border-green-200' : 'bg-red-50 border border-red-200'; ?>" style="animation-delay: 0.4s">
            <div class="flex items-center">
                <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : 'exclamation-circle'; ?> mr-3 text-<?php echo $message_type === 'success' ? 'green' : 'red'; ?>-500"></i>
                <span class="text-<?php echo $message_type === 'success' ? 'green' : 'red'; ?>-700"><?php echo $message; ?></span>
            </div>
        </div>
    <?php endif; ?>

    <!-- Quick Actions -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
        <!-- Request New Card -->
        <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.5s">
            <div class="flex items-center mb-4">
                <div class="bg-green-100 p-3 rounded-full mr-4">
                    <i class="fas fa-plus-circle text-green-600 text-xl"></i>
                </div>
                <div>
                    <h3 class="font-bold text-gray-800">Request New Card</h3>
                    <p class="text-sm text-gray-600">Get a new debit card</p>
                </div>
            </div>
            <form method="POST">
                <button type="submit" name="request_new_card" 
                        class="w-full bg-green-600 hover:bg-green-700 text-white font-semibold py-3 px-4 rounded-lg transition duration-300 flex items-center justify-center">
                    <i class="fas fa-credit-card mr-2"></i> Request New Card
                </button>
            </form>
        </div>

        <!-- Security Tips -->
        <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.6s">
            <div class="flex items-center mb-4">
                <div class="bg-blue-100 p-3 rounded-full mr-4">
                    <i class="fas fa-shield-alt text-blue-600 text-xl"></i>
                </div>
                <div>
                    <h3 class="font-bold text-gray-800">Security Tips</h3>
                    <p class="text-sm text-gray-600">Keep your cards safe</p>
                </div>
            </div>
            <ul class="text-sm text-gray-600 space-y-2">
                <li class="flex items-center"><i class="fas fa-check text-green-500 mr-2"></i> Never share your CVV</li>
                <li class="flex items-center"><i class="fas fa-check text-green-500 mr-2"></i> Enable transaction alerts</li>
                <li class="flex items-center"><i class="fas fa-check text-green-500 mr-2"></i> Report lost cards immediately</li>
            </ul>
        </div>

        <!-- Support -->
        <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.7s">
            <div class="flex items-center mb-4">
                <div class="bg-purple-100 p-3 rounded-full mr-4">
                    <i class="fas fa-headset text-purple-600 text-xl"></i>
                </div>
                <div>
                    <h3 class="font-bold text-gray-800">Need Help?</h3>
                    <p class="text-sm text-gray-600">24/7 customer support</p>
                </div>
            </div>
            <div class="space-y-2">
                <a href="contact.php" class="block w-full bg-purple-600 hover:bg-purple-700 text-white font-semibold py-3 px-4 rounded-lg transition duration-300 text-center">
                    <i class="fas fa-phone-alt mr-2"></i> Contact Support
                </a>
                <p class="text-xs text-gray-500 text-center">Quick block: +880 2 956 1201</p>
            </div>
        </div>
    </div>

    <!-- Your Cards Section -->
    <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.8s">
        <div class="flex items-center justify-between mb-6">
            <h3 class="text-2xl font-bold text-gray-800">
                <i class="fas fa-credit-card text-indigo-500 mr-3"></i>
                Your Cards
            </h3>
            <span class="bg-indigo-100 text-indigo-800 px-3 py-1 rounded-full text-sm font-medium">
                <?php echo count($user_cards); ?> cards
            </span>
        </div>

        <?php if(empty($user_cards)): ?>
            <div class="text-center py-12">
                <i class="fas fa-credit-card text-6xl text-gray-300 mb-4"></i>
                <h4 class="text-xl font-semibold text-gray-600 mb-2">No Cards Found</h4>
                <p class="text-gray-500 mb-6">You don't have any active cards yet.</p>
                <form method="POST">
                    <button type="submit" name="request_new_card" 
                            class="bg-indigo-600 hover:bg-indigo-700 text-white font-semibold py-3 px-6 rounded-lg transition duration-300">
                        <i class="fas fa-plus-circle mr-2"></i> Request Your First Card
                    </button>
                </form>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <?php foreach($user_cards as $card): ?>
                <div class="bank-card <?php echo $card['card_brand']; ?> p-6 relative overflow-hidden">
                    <!-- Card Background Waves -->
                    <div class="absolute top-0 right-0 w-32 h-32 bg-white opacity-10 rounded-full -mr-16 -mt-16"></div>
                    <div class="absolute bottom-0 left-0 w-24 h-24 bg-white opacity-10 rounded-full -ml-12 -mb-12"></div>
                    
                    <div class="relative z-10">
                        <!-- Card Header -->
                        <div class="flex justify-between items-start mb-6">
                            <div>
                                <div class="chip w-12 h-8 mb-2"></div>
                                <p class="text-sm opacity-90"><?php echo strtoupper($card['card_type']); ?> CARD</p>
                            </div>
                            <div class="text-right">
                                <div class="bg-white bg-opacity-20 px-3 py-1 rounded-full text-sm font-bold mb-2">
                                    <?php echo strtoupper($card['card_brand']); ?>
                                </div>
                                <span class="status-badge status-<?php echo $card['status']; ?>">
                                    <i class="fas fa-<?php echo $card['status'] === 'active' ? 'check-circle' : ($card['status'] === 'blocked' ? 'ban' : 'clock'); ?> mr-1"></i>
                                    <?php echo ucfirst($card['status']); ?>
                                </span>
                            </div>
                        </div>

                        <!-- Card Number -->
                        <div class="mb-6">
                            <p class="text-sm opacity-90 mb-1">Card Number</p>
                            <p class="text-xl font-mono font-bold tracking-widest">
                                •••• •••• •••• <?php echo substr($card['card_number'], -4); ?>
                            </p>
                        </div>

                        <!-- Card Details -->
                        <div class="flex justify-between items-end">
                            <div>
                                <p class="text-sm opacity-90 mb-1">Card Holder</p>
                                <p class="font-semibold"><?php echo htmlspecialchars($card['card_holder']); ?></p>
                            </div>
                            <div>
                                <p class="text-sm opacity-90 mb-1">Expires</p>
                                <p class="font-semibold"><?php echo $card['expiry_date']; ?></p>
                            </div>
                            <div>
                                <p class="text-sm opacity-90 mb-1">CVV</p>
                                <p class="font-semibold">•••</p>
                            </div>
                        </div>

                        <!-- Card Actions -->
                        <div class="mt-6 pt-4 border-t border-white border-opacity-20">
                            <div class="flex space-x-2">
                                <?php if($card['status'] === 'active'): ?>
                                    <form method="POST" class="flex-1">
                                        <input type="hidden" name="card_id" value="<?php echo $card['id']; ?>">
                                        <button type="submit" name="block_card" 
                                                class="w-full bg-red-500 hover:bg-red-600 text-white py-2 px-3 rounded text-sm font-medium transition duration-300">
                                            <i class="fas fa-ban mr-1"></i> Block Card
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <form method="POST" class="flex-1">
                                        <input type="hidden" name="card_id" value="<?php echo $card['id']; ?>">
                                        <button type="submit" name="unblock_card" 
                                                class="w-full bg-green-500 hover:bg-green-600 text-white py-2 px-3 rounded text-sm font-medium transition duration-300">
                                            <i class="fas fa-unlock mr-1"></i> Unblock Card
                                        </button>
                                    </form>
                                <?php endif; ?>
                                
                                <!-- Limit Update Form -->
                                <form method="POST" class="flex-1">
                                    <input type="hidden" name="card_id" value="<?php echo $card['id']; ?>">
                                    <button type="button" onclick="openLimitModal(<?php echo $card['id']; ?>, <?php echo $card['daily_limit']; ?>)" 
                                            class="w-full bg-blue-500 hover:bg-blue-600 text-white py-2 px-3 rounded text-sm font-medium transition duration-300">
                                        <i class="fas fa-chart-line mr-1"></i> Limit
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Card Limits & Usage -->
    <?php if(!empty($user_cards)): ?>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mt-8">
        <!-- Daily Limits -->
        <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.9s">
            <h3 class="text-xl font-bold text-gray-800 mb-6">
                <i class="fas fa-chart-bar text-orange-500 mr-3"></i>
                Daily Spending Limits
            </h3>
            <div class="space-y-4">
                <?php foreach($user_cards as $card): ?>
                <div class="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                    <div class="flex items-center">
                        <div class="w-3 h-3 rounded-full bg-<?php echo $card['status'] === 'active' ? 'green' : 'red'; ?>-500 mr-3"></div>
                        <div>
                            <p class="font-semibold">•••• <?php echo substr($card['card_number'], -4); ?></p>
                            <p class="text-sm text-gray-500">Daily Limit</p>
                        </div>
                    </div>
                    <div class="text-right">
                        <p class="font-bold text-gray-800">BDT <?php echo number_format($card['daily_limit'], 2); ?></p>
                        <p class="text-sm text-gray-500">Spent: BDT <?php echo number_format($card['current_daily_spent'], 2); ?></p>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Security Features -->
        <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 1.0s">
            <h3 class="text-xl font-bold text-gray-800 mb-6">
                <i class="fas fa-shield-alt text-green-500 mr-3"></i>
                Security Features
            </h3>
            <div class="space-y-4">
                <div class="flex items-center p-4 bg-green-50 rounded-lg">
                    <i class="fas fa-bell text-green-600 text-xl mr-4"></i>
                    <div>
                        <h4 class="font-semibold text-green-800">Transaction Alerts</h4>
                        <p class="text-sm text-green-600">Get instant SMS for every transaction</p>
                    </div>
                </div>
                <div class="flex items-center p-4 bg-blue-50 rounded-lg">
                    <i class="fas fa-mobile-alt text-blue-600 text-xl mr-4"></i>
                    <div>
                        <h4 class="font-semibold text-blue-800">Mobile Banking</h4>
                        <p class="text-sm text-blue-600">Block/unblock cards from mobile app</p>
                    </div>
                </div>
                <div class="flex items-center p-4 bg-purple-50 rounded-lg">
                    <i class="fas fa-lock text-purple-600 text-xl mr-4"></i>
                    <div>
                        <h4 class="font-semibold text-purple-800">Zero Liability</h4>
                        <p class="text-sm text-purple-600">Protected against unauthorized transactions</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</main>

<!-- Limit Update Modal -->
<div id="limitModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center hidden z-50">
    <div class="bg-white rounded-2xl p-6 w-full max-w-md">
        <h3 class="text-xl font-bold text-gray-800 mb-4">Update Daily Limit</h3>
        <form method="POST" id="limitForm">
            <input type="hidden" name="card_id" id="modalCardId">
            <div class="mb-4">
                <label for="new_limit" class="block text-sm font-medium text-gray-700 mb-2">New Daily Limit (BDT)</label>
                <input type="number" id="new_limit" name="new_limit" min="1000" max="200000" step="1000" 
                       class="w-full p-3 border rounded-lg focus:ring-2 focus:ring-blue-500" required>
                <p class="text-sm text-gray-500 mt-1">Min: 1,000 BDT | Max: 200,000 BDT</p>
            </div>
            <div class="flex space-x-3">
                <button type="button" onclick="closeLimitModal()" 
                        class="flex-1 bg-gray-300 hover:bg-gray-400 text-gray-800 font-semibold py-3 rounded-lg transition duration-300">
                    Cancel
                </button>
                <button type="submit" name="update_limit" 
                        class="flex-1 bg-blue-600 hover:bg-blue-700 text-white font-semibold py-3 rounded-lg transition duration-300">
                    Update Limit
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Limit Modal Functions
function openLimitModal(cardId, currentLimit) {
    document.getElementById('modalCardId').value = cardId;
    document.getElementById('new_limit').value = currentLimit;
    document.getElementById('limitModal').classList.remove('hidden');
}

function closeLimitModal() {
    document.getElementById('limitModal').classList.add('hidden');
}

// Close modal when clicking outside
document.getElementById('limitModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeLimitModal();
    }
});

// Add animations
document.addEventListener('DOMContentLoaded', function() {
    const cards = document.querySelectorAll('.fade-in');
    cards.forEach((card, index) => {
        card.style.animationDelay = `${index * 0.1}s`;
    });
});
</script>
</body>
</html>