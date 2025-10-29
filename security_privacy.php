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

// Create security settings table if not exists
$check_table = $conn->query("SHOW TABLES LIKE 'user_security_settings'");
if ($check_table->num_rows == 0) {
    $create_table_sql = "CREATE TABLE user_security_settings (
        id INT PRIMARY KEY AUTO_INCREMENT,
        user_id INT NOT NULL UNIQUE,
        two_factor_auth BOOLEAN DEFAULT FALSE,
        login_alerts BOOLEAN DEFAULT TRUE,
        transaction_alerts BOOLEAN DEFAULT TRUE,
        biometric_login BOOLEAN DEFAULT FALSE,
        last_password_change TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        failed_login_attempts INT DEFAULT 0,
        account_locked_until TIMESTAMP NULL,
        last_login TIMESTAMP NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )";
    $conn->query($create_table_sql);
}

// Create login history table if not exists (with location columns)
$check_table = $conn->query("SHOW TABLES LIKE 'login_history'");
if ($check_table->num_rows == 0) {
    $create_table_sql = "CREATE TABLE login_history (
        id INT PRIMARY KEY AUTO_INCREMENT,
        user_id INT NOT NULL,
        ip_address VARCHAR(45),
        user_agent VARCHAR(255),
        login_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        status ENUM('success', 'failed') DEFAULT 'success',
        location VARCHAR(100),
        latitude DECIMAL(10, 8) NULL,
        longitude DECIMAL(11, 8) NULL,
        map_location VARCHAR(255) NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )";
    $conn->query($create_table_sql);
}

// Check if location columns exist, if not add them
$check_columns = $conn->query("SHOW COLUMNS FROM login_history LIKE 'latitude'");
if ($check_columns->num_rows == 0) {
    $conn->query("ALTER TABLE login_history ADD COLUMN latitude DECIMAL(10, 8) NULL");
    $conn->query("ALTER TABLE login_history ADD COLUMN longitude DECIMAL(11, 8) NULL");
    $conn->query("ALTER TABLE login_history ADD COLUMN map_location VARCHAR(255) NULL");
}

// Function to get location from IP (fallback method)
function getLocationFromIP($ip) {
    if ($ip === '127.0.0.1' || $ip === '::1') {
        return [
            'city' => 'Localhost',
            'country' => 'Local Development',
            'latitude' => 23.8103,
            'longitude' => 90.4125,
            'map_location' => 'Dhaka, Bangladesh (Local)'
        ];
    }
    
    // Using free IP API
    $url = "http://ip-api.com/json/{$ip}";
    $response = @file_get_contents($url);
    
    if ($response) {
        $data = json_decode($response, true);
        if ($data['status'] === 'success') {
            return [
                'city' => $data['city'] ?? 'Unknown',
                'country' => $data['country'] ?? 'Unknown',
                'latitude' => $data['lat'] ?? null,
                'longitude' => $data['lon'] ?? null,
                'map_location' => ($data['city'] ?? 'Unknown') . ', ' . ($data['country'] ?? 'Unknown')
            ];
        }
    }
    
    return [
        'city' => 'Unknown',
        'country' => 'Unknown',
        'latitude' => null,
        'longitude' => null,
        'map_location' => 'Location unavailable'
    ];
}

// Handle AJAX request for saving live location
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_live_location'])) {
    $latitude = $_POST['latitude'] ?? null;
    $longitude = $_POST['longitude'] ?? null;
    $map_location = $_POST['map_location'] ?? 'Current Location';
    
    if ($latitude && $longitude) {
        // Update the most recent login record with live location
        $update_sql = "UPDATE login_history 
                      SET latitude = ?, longitude = ?, map_location = ? 
                      WHERE user_id = ? 
                      ORDER BY login_time DESC 
                      LIMIT 1";
        $stmt = $conn->prepare($update_sql);
        $stmt->bind_param("ddsi", $latitude, $longitude, $map_location, $user_id);
        $stmt->execute();
        $stmt->close();
        
        echo json_encode(['success' => true, 'message' => 'Location saved']);
        exit;
    }
}

// Update last login time if this is a fresh login session
if (!isset($_SESSION['login_tracked'])) {
    // Get client information
    $ip_address = $_SERVER['REMOTE_ADDR'];
    $user_agent = $_SERVER['HTTP_USER_AGENT'];
    
    // Get location from IP (fallback)
    $location_data = getLocationFromIP($ip_address);
    
    // Update last login in security settings
    $update_last_login = "UPDATE user_security_settings SET last_login = CURRENT_TIMESTAMP WHERE user_id = ?";
    $stmt_update_login = $conn->prepare($update_last_login);
    $stmt_update_login->bind_param("i", $user_id);
    $stmt_update_login->execute();
    $stmt_update_login->close();
    
    // Add to login history with location data
    $insert_history = "INSERT INTO login_history (user_id, ip_address, user_agent, location, latitude, longitude, map_location, status) 
                      VALUES (?, ?, ?, ?, ?, ?, ?, 'success')";
    $stmt_history = $conn->prepare($insert_history);
    $stmt_history->bind_param("isssdds", 
        $user_id, 
        $ip_address, 
        $user_agent, 
        $location_data['map_location'],
        $location_data['latitude'],
        $location_data['longitude'],
        $location_data['map_location']
    );
    $stmt_history->execute();
    $stmt_history->close();
    
    // Mark login as tracked for this session
    $_SESSION['login_tracked'] = true;
    $_SESSION['current_login_time'] = date('Y-m-d H:i:s');
    $_SESSION['needs_live_location'] = true; // Flag to capture live location
}

// Fetch user security settings
$security_settings = [
    'two_factor_auth' => false,
    'login_alerts' => true,
    'transaction_alerts' => true,
    'biometric_login' => false,
    'last_password_change' => date('Y-m-d H:i:s'),
    'failed_login_attempts' => 0,
    'last_login' => null
];

$sql_settings = "SELECT * FROM user_security_settings WHERE user_id = ?";
$stmt_settings = $conn->prepare($sql_settings);
$stmt_settings->bind_param("i", $user_id);
$stmt_settings->execute();
$result_settings = $stmt_settings->get_result();

if ($result_settings->num_rows > 0) {
    $security_settings = $result_settings->fetch_assoc();
} else {
    // Insert default settings
    $insert_sql = "INSERT INTO user_security_settings (user_id, last_login) VALUES (?, CURRENT_TIMESTAMP)";
    $stmt_insert = $conn->prepare($insert_sql);
    $stmt_insert->bind_param("i", $user_id);
    $stmt_insert->execute();
    $stmt_insert->close();
    
    // Set current time as last login for this session
    $security_settings['last_login'] = date('Y-m-d H:i:s');
}
$stmt_settings->close();

// Fetch login history with location data
$login_history = [];
$sql_history = "SELECT *, 
                CONCAT(DATE_FORMAT(login_time, '%M %e, %l:%i %p'), 
                       IF(latitude IS NOT NULL, ' • 📍 Live Location', ' • 🌐 IP Location')) as formatted_time 
                FROM login_history 
                WHERE user_id = ? 
                ORDER BY login_time DESC 
                LIMIT 10";
$stmt_history = $conn->prepare($sql_history);
$stmt_history->bind_param("i", $user_id);
$stmt_history->execute();
$result_history = $stmt_history->get_result();
while ($row = $result_history->fetch_assoc()) {
    $login_history[] = $row;
}
$stmt_history->close();

// Handle security settings update
$message = "";
$message_type = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_security_settings'])) {
        $two_factor = isset($_POST['two_factor_auth']) ? 1 : 0;
        $login_alerts = isset($_POST['login_alerts']) ? 1 : 0;
        $transaction_alerts = isset($_POST['transaction_alerts']) ? 1 : 0;
        $biometric_login = isset($_POST['biometric_login']) ? 1 : 0;
        
        $update_sql = "UPDATE user_security_settings SET 
                      two_factor_auth = ?, 
                      login_alerts = ?, 
                      transaction_alerts = ?, 
                      biometric_login = ? 
                      WHERE user_id = ?";
        $stmt_update = $conn->prepare($update_sql);
        $stmt_update->bind_param("iiiii", $two_factor, $login_alerts, $transaction_alerts, $biometric_login, $user_id);
        
        if ($stmt_update->execute()) {
            $message = "✅ Security settings updated successfully";
            $message_type = "success";
            $security_settings['two_factor_auth'] = $two_factor;
            $security_settings['login_alerts'] = $login_alerts;
            $security_settings['transaction_alerts'] = $transaction_alerts;
            $security_settings['biometric_login'] = $biometric_login;
        } else {
            $message = "❌ Failed to update security settings";
            $message_type = "error";
        }
        $stmt_update->close();
    }
    
    elseif (isset($_POST['change_password'])) {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        // Verify current password
        $sql_verify = "SELECT password FROM users WHERE id = ?";
        $stmt_verify = $conn->prepare($sql_verify);
        $stmt_verify->bind_param("i", $user_id);
        $stmt_verify->execute();
        $stmt_verify->bind_result($hashed_password);
        $stmt_verify->fetch();
        $stmt_verify->close();
        
        if (password_verify($current_password, $hashed_password)) {
            if ($new_password === $confirm_password) {
                if (strlen($new_password) >= 8) {
                    $new_hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $sql_update = "UPDATE users SET password = ? WHERE id = ?";
                    $stmt_update = $conn->prepare($sql_update);
                    $stmt_update->bind_param("si", $new_hashed_password, $user_id);
                    
                    if ($stmt_update->execute()) {
                        // Update last password change time
                        $conn->query("UPDATE user_security_settings SET last_password_change = CURRENT_TIMESTAMP WHERE user_id = $user_id");
                        
                        $message = "✅ Password changed successfully";
                        $message_type = "success";
                    } else {
                        $message = "❌ Failed to change password";
                        $message_type = "error";
                    }
                    $stmt_update->close();
                } else {
                    $message = "❌ Password must be at least 8 characters long";
                    $message_type = "error";
                }
            } else {
                $message = "❌ New passwords do not match";
                $message_type = "error";
            }
        } else {
            $message = "❌ Current password is incorrect";
            $message_type = "error";
        }
    }
}

$conn->close();

// Security score calculation
$security_score = 40; // Base score

if ($security_settings['two_factor_auth']) $security_score += 25;
if ($security_settings['login_alerts']) $security_score += 15;
if ($security_settings['transaction_alerts']) $security_score += 10;
if ($security_settings['biometric_login']) $security_score += 10;

$security_level = $security_score >= 80 ? 'Excellent' : ($security_score >= 60 ? 'Good' : 'Needs Improvement');
$security_color = $security_score >= 80 ? 'green' : ($security_score >= 60 ? 'yellow' : 'red');

// Get current page for active navigation
$current_page = basename($_SERVER['PHP_SELF']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Security & Privacy - Rupali Smart eBanking BD</title>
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

        .security-level-excellent { background: linear-gradient(135deg, #10b981 0%, #059669 100%); }
        .security-level-good { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); }
        .security-level-poor { background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); }

        .progress-bar {
            transition: width 2s ease-in-out;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .fade-in {
            animation: fadeIn 0.5s ease forwards;
        }

        .toggle-switch {
            position: relative;
            display: inline-block;
            width: 60px;
            height: 30px;
        }

        .toggle-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .4s;
            border-radius: 34px;
        }

        .slider:before {
            position: absolute;
            content: "";
            height: 22px;
            width: 22px;
            left: 4px;
            bottom: 4px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }

        input:checked + .slider {
            background-color: #10b981;
        }

        input:checked + .slider:before {
            transform: translateX(30px);
        }

        .password-strength {
            height: 4px;
            border-radius: 2px;
            margin-top: 8px;
            transition: all 0.3s ease;
        }

        .strength-weak { background-color: #ef4444; width: 25%; }
        .strength-medium { background-color: #f59e0b; width: 50%; }
        .strength-strong { background-color: #10b981; width: 75%; }
        .strength-very-strong { background-color: #059669; width: 100%; }
        
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }
        
        .modal-content {
            background-color: white;
            margin: 10% auto;
            padding: 20px;
            border-radius: 10px;
            width: 90%;
            max-width: 500px;
        }

        .map-container {
            height: 400px;
            width: 100%;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .location-preview {
            height: 120px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .location-preview:hover {
            transform: scale(1.02);
            box-shadow: 0 8px 15px rgba(0, 0, 0, 0.2);
        }

        .location-preview::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.1);
            z-index: 1;
        }

        .location-preview-content {
            position: relative;
            z-index: 2;
            text-align: center;
        }

        .static-map {
            width: 100%;
            height: 120px;
            background: linear-gradient(45deg, #667eea, #764ba2);
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            cursor: pointer;
        }

       /* .logo {
            background: linear-gradient(135deg, #1557bb, #213f8a);
            box-shadow: 0 4px 15px rgba(21, 87, 187, 0.3);
            animation: pulse 2s infinite;
            color: white !important;
            font-weight: bold;
            width: 48px;
            height: 48px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            text-shadow: 0 1px 3px rgba(0, 0, 0, 0.5);
            border: 2px solid rgba(255, 255, 255, 0.3);
        } */

        @keyframes pulse {
            0% {
                box-shadow: 0 4px 15px rgba(21, 87, 187, 0.3);
            }
            50% {
                box-shadow: 0 4px 25px rgba(21, 87, 187, 0.6);
            }
            100% {
                box-shadow: 0 4px 15px rgba(21, 87, 187, 0.3);
            }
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
        <a href="offers_rewards.php" class="nav-item block py-3 px-4 rounded-lg">
            <i class="fas fa-gift mr-3 text-pink-400"></i>Offers & Rewards
        </a>
        <a href="card_management.php" class="nav-item block py-3 px-4 rounded-lg">
            <i class="fas fa-credit-card mr-3 text-indigo-400"></i>Card Management
        </a>
        <a href="security_privacy.php" class="nav-item block py-3 px-4 rounded-lg active">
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
                Security & Privacy
                <span class="inline-block"></span>
            </h2>
            <p class="text-slate-600">Manage your account security and privacy settings</p>
        </div>
        <div class="flex items-center space-x-4">
            <span class="user-avatar text-white px-4 py-2 rounded-full font-bold text-lg shadow-lg">
                <?php echo strtoupper(substr($full_name, 0, 1)); ?>
            </span>
            <span class="text-slate-700 font-medium"><?php echo htmlspecialchars($email); ?></span>
        </div>
    </div>

    <!-- Security Overview -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8">
        <!-- Security Score -->
        <div class="card rounded-2xl p-6 shadow-xl fade-in security-level-<?php echo $security_score >= 80 ? 'excellent' : ($security_score >= 60 ? 'good' : 'poor'); ?> text-white" style="animation-delay: 0.1s">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-xl font-bold">Security Score</h3>
                <i class="fas fa-shield-alt text-2xl opacity-80"></i>
            </div>
            <div class="text-center mb-4">
                <div class="text-5xl font-bold mb-2"><?php echo $security_score; ?>%</div>
                <div class="text-lg font-semibold opacity-90"><?php echo $security_level; ?></div>
            </div>
            <div class="w-full bg-white bg-opacity-20 rounded-full h-3">
                <div class="progress-bar h-3 rounded-full bg-white" style="width: <?php echo $security_score; ?>%"></div>
            </div>
        </div>

        <!-- Recent Activity -->
        <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.2s">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-xl font-bold text-gray-800">Recent Activity</h3>
                <i class="fas fa-history text-gray-500 text-xl"></i>
            </div>
            <div class="space-y-3">
                <div class="flex justify-between items-center">
                    <span class="text-gray-600">Last Login</span>
                    <span class="font-semibold">
                        <?php echo $login_history ? date('M j, g:i A', strtotime($login_history[0]['login_time'])) : 'Never'; ?>
                    </span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-gray-600">Password Changed</span>
                    <span class="font-semibold">
                        <?php echo date('M j, Y', strtotime($security_settings['last_password_change'])); ?>
                    </span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-gray-600">Failed Attempts</span>
                    <span class="font-semibold text-<?php echo $security_settings['failed_login_attempts'] > 0 ? 'red' : 'green'; ?>-600">
                        <?php echo $security_settings['failed_login_attempts']; ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.3s">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-xl font-bold text-gray-800">Quick Actions</h3>
                <i class="fas fa-bolt text-yellow-500 text-xl"></i>
            </div>
            <div class="space-y-3">
                <button onclick="openPasswordModal()" class="w-full bg-blue-600 hover:bg-blue-700 text-white py-2 px-4 rounded-lg text-sm font-medium transition duration-300">
                    <i class="fas fa-key mr-2"></i> Change Password
                </button>
                <a href="card_management.php" class="block w-full bg-red-600 hover:bg-red-700 text-white py-2 px-4 rounded-lg text-sm font-medium transition duration-300 text-center">
                    <i class="fas fa-credit-card mr-2"></i> Manage Cards
                </a>
                <a href="contact.php" class="block w-full bg-gray-600 hover:bg-gray-700 text-white py-2 px-4 rounded-lg text-sm font-medium transition duration-300 text-center">
                    <i class="fas fa-headset mr-2"></i> Report Issue
                </a>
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

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
        <!-- Security Settings -->
        <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.5s">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-2xl font-bold text-gray-800">
                    <i class="fas fa-cogs text-blue-500 mr-3"></i>
                    Security Settings
                </h3>
            </div>

            <form method="POST">
                <input type="hidden" name="update_security_settings" value="1">
                
                <div class="space-y-6">
                    <!-- Two-Factor Authentication -->
                    <div class="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                        <div>
                            <h4 class="font-semibold text-gray-800">Two-Factor Authentication</h4>
                            <p class="text-sm text-gray-600">Extra security layer for your account</p>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" name="two_factor_auth" <?php echo $security_settings['two_factor_auth'] ? 'checked' : ''; ?>>
                            <span class="slider"></span>
                        </label>
                    </div>

                    <!-- Login Alerts -->
                    <div class="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                        <div>
                            <h4 class="font-semibold text-gray-800">Login Alerts</h4>
                            <p class="text-sm text-gray-600">Get notified of new logins</p>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" name="login_alerts" <?php echo $security_settings['login_alerts'] ? 'checked' : ''; ?>>
                            <span class="slider"></span>
                        </label>
                    </div>

                    <!-- Transaction Alerts -->
                    <div class="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                        <div>
                            <h4 class="font-semibold text-gray-800">Transaction Alerts</h4>
                            <p class="text-sm text-gray-600">Real-time transaction notifications</p>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" name="transaction_alerts" <?php echo $security_settings['transaction_alerts'] ? 'checked' : ''; ?>>
                            <span class="slider"></span>
                        </label>
                    </div>

                    <!-- Biometric Login -->
                    <div class="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                        <div>
                            <h4 class="font-semibold text-gray-800">Biometric Login</h4>
                            <p class="text-sm text-gray-600">Use fingerprint or face ID</p>
                        </div>
                        <label class="toggle-switch">
                            <input type="checkbox" name="biometric_login" <?php echo $security_settings['biometric_login'] ? 'checked' : ''; ?>>
                            <span class="slider"></span>
                        </label>
                    </div>
                </div>

                <button type="submit" class="w-full bg-green-600 hover:bg-green-700 text-white font-semibold py-3 px-4 rounded-lg transition duration-300 mt-6">
                    <i class="fas fa-save mr-2"></i> Save Settings
                </button>
            </form>
        </div>

        <!-- Login History -->
        <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.6s">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-2xl font-bold text-gray-800">
                    <i class="fas fa-history text-purple-500 mr-3"></i>
                    Login History
                </h3>
                <span class="bg-purple-100 text-purple-800 px-3 py-1 rounded-full text-sm font-medium">
                    <?php echo count($login_history); ?> records
                </span>
            </div>

            <!-- Current Location Status -->
            <div id="locationStatus" class="mb-4 p-3 bg-blue-50 rounded-lg hidden">
                <div class="flex items-center">
                    <i class="fas fa-map-marker-alt text-blue-500 mr-2"></i>
                    <span id="statusText" class="text-blue-700"></span>
                </div>
            </div>

            <div class="space-y-4">
                <?php if(empty($login_history)): ?>
                    <div class="text-center py-8 text-gray-500">
                        <i class="fas fa-history text-4xl mb-3 text-gray-300"></i>
                        <p class="text-lg">No login history</p>
                        <p class="text-sm text-gray-400">Your login activity will appear here</p>
                    </div>
                <?php else: ?>
                    <?php foreach($login_history as $login): ?>
                    <div class="p-4 border border-gray-200 rounded-lg login-item">
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center">
                                <div class="w-3 h-3 rounded-full bg-<?php echo $login['status'] === 'success' ? 'green' : 'red'; ?>-500 mr-3"></div>
                                <div>
                                    <p class="font-semibold text-gray-800">
                                        <?php echo $login['status'] === 'success' ? 'Successful Login' : 'Failed Attempt'; ?>
                                    </p>
                                </div>
                            </div>
                            <div class="text-right">
                                <p class="text-sm font-mono text-gray-600"><?php echo $login['ip_address']; ?></p>
                                <p class="text-xs text-gray-400">IP Address</p>
                            </div>
                        </div>
                        
                        <div class="flex justify-between items-center mt-2">
                            <p class="text-sm text-gray-500">
                                <?php echo $login['formatted_time'] ?? date('M j, g:i A', strtotime($login['login_time'])); ?>
                            </p>
                            
                            <?php if(!empty($login['latitude']) && !empty($login['longitude'])): ?>
                            <button onclick="showLocationOnMap(<?php echo $login['latitude']; ?>, <?php echo $login['longitude']; ?>, '<?php echo htmlspecialchars($login['map_location'] ?? $login['location']); ?>', '<?php echo date('M j, g:i A', strtotime($login['login_time'])); ?>')" 
                                    class="text-blue-600 hover:text-blue-800 text-sm font-medium flex items-center">
                                <i class="fas fa-map-marked-alt mr-1"></i>
                                View Location
                            </button>
                            <?php else: ?>
                            <span class="text-gray-400 text-sm flex items-center">
                                <i class="fas fa-globe-asia mr-1"></i>
                                <?php echo $login['map_location'] ?? $login['location'] ?? 'Location unavailable'; ?>
                            </span>
                            <?php endif; ?>
                        </div>

                        <!-- Location Preview -->
                        <?php if(!empty($login['latitude']) && !empty($login['longitude'])): ?>
                        <div class="mt-3">
                            <div class="static-map" onclick="showLocationOnMap(<?php echo $login['latitude']; ?>, <?php echo $login['longitude']; ?>, '<?php echo htmlspecialchars($login['map_location'] ?? $login['location']); ?>', '<?php echo date('M j, g:i A', strtotime($login['login_time'])); ?>')">
                                <div class="location-preview-content">
                                    <i class="fas fa-map-marker-alt text-2xl mb-2"></i>
                                    <p class="text-sm">📍 Click to view location</p>
                                    <p class="text-xs opacity-80 mt-1"><?php echo $login['map_location'] ?? $login['location']; ?></p>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Security Recommendations -->
    <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.9s">
        <div class="flex items-center justify-between mb-6">
            <h3 class="text-2xl font-bold text-gray-800">
                <i class="fas fa-lightbulb text-yellow-500 mr-3"></i>
                Security Recommendations
            </h3>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
            <div class="text-center p-4 bg-blue-50 rounded-lg">
                <i class="fas fa-key text-blue-600 text-2xl mb-3"></i>
                <h4 class="font-semibold text-blue-800 mb-2">Strong Password</h4>
                <p class="text-sm text-blue-600">Use 8+ characters with mix of letters, numbers & symbols</p>
            </div>

            <div class="text-center p-4 bg-green-50 rounded-lg">
                <i class="fas fa-mobile-alt text-green-600 text-2xl mb-3"></i>
                <h4 class="font-semibold text-green-800 mb-2">App Updates</h4>
                <p class="text-sm text-green-600">Keep your banking app updated to latest version</p>
            </div>

            <div class="text-center p-4 bg-purple-50 rounded-lg">
                <i class="fas fa-wifi text-purple-600 text-2xl mb-3"></i>
                <h4 class="font-semibold text-purple-800 mb-2">Secure Network</h4>
                <p class="text-sm text-purple-600">Avoid public Wi-Fi for banking transactions</p>
            </div>

            <div class="text-center p-4 bg-red-50 rounded-lg">
                <i class="fas fa-envelope text-red-600 text-2xl mb-3"></i>
                <h4 class="font-semibold text-red-800 mb-2">Phishing Awareness</h4>
                <p class="text-sm text-red-600">Never share OTP or password via email or phone</p>
            </div>
        </div>
    </div>
</main>

<!-- Password Change Modal -->
<div id="passwordModal" class="modal">
    <div class="modal-content">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-xl font-bold text-gray-800">Change Password</h3>
            <button onclick="closePasswordModal()" class="text-gray-500 hover:text-gray-700">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form method="POST" id="passwordForm">
            <input type="hidden" name="change_password" value="1">
            
            <div class="space-y-4">
                <div>
                    <label for="current_password" class="block text-sm font-medium text-gray-700 mb-1">Current Password</label>
                    <input type="password" id="current_password" name="current_password" required 
                           class="w-full p-3 border rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
                
                <div>
                    <label for="new_password" class="block text-sm font-medium text-gray-700 mb-1">New Password</label>
                    <input type="password" id="new_password" name="new_password" required 
                           class="w-full p-3 border rounded-lg focus:ring-2 focus:ring-blue-500">
                    <div id="password-strength" class="password-strength"></div>
                </div>
                
                <div>
                    <label for="confirm_password" class="block text-sm font-medium text-gray-700 mb-1">Confirm New Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" required 
                           class="w-full p-3 border rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
            
            <div class="flex space-x-3 mt-6">
                <button type="button" onclick="closePasswordModal()" 
                        class="flex-1 bg-gray-300 hover:bg-gray-400 text-gray-800 font-semibold py-3 rounded-lg transition duration-300">
                    Cancel
                </button>
                <button type="submit" 
                        class="flex-1 bg-blue-600 hover:bg-blue-700 text-white font-semibold py-3 rounded-lg transition duration-300">
                    Change Password
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Map Modal -->
<div id="mapModal" class="modal">
    <div class="modal-content" style="max-width: 900px;">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-xl font-bold text-gray-800" id="mapTitle">Login Location</h3>
            <button onclick="closeMapModal()" class="text-gray-500 hover:text-gray-700">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div id="map" class="map-container"></div>
        <div class="mt-4 p-3 bg-blue-50 rounded-lg">
            <p id="locationDetails" class="text-blue-800"></p>
        </div>
        <div class="mt-4 flex justify-end">
            <button onclick="closeMapModal()" class="bg-gray-600 hover:bg-gray-700 text-white font-semibold py-2 px-4 rounded-lg transition duration-300">
                Close Map
            </button>
        </div>
    </div>
</div>

<!-- Live Location Capture Modal -->
<div id="locationCaptureModal" class="modal">
    <div class="modal-content" style="max-width: 500px;">
        <div class="text-center">
            <i class="fas fa-map-marker-alt text-blue-500 text-4xl mb-4"></i>
            <h3 class="text-xl font-bold text-gray-800 mb-2">Live Location Access</h3>
            <p class="text-gray-600 mb-4">We'd like to access your current location for enhanced security monitoring.</p>
            
            <div id="locationPermission" class="mb-4">
                <button onclick="captureLiveLocation()" class="bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2 px-6 rounded-lg transition duration-300 mr-2">
                    Allow Location
                </button>
                <button onclick="skipLocationCapture()" class="bg-gray-300 hover:bg-gray-400 text-gray-800 font-semibold py-2 px-6 rounded-lg transition duration-300">
                    Skip
                </button>
            </div>
            
            <div id="locationResult" class="hidden">
                <div id="successMessage" class="bg-green-50 p-3 rounded-lg mb-3 hidden">
                    <i class="fas fa-check-circle text-green-500 mr-2"></i>
                    <span class="text-green-700">Live location captured successfully!</span>
                </div>
                <div id="errorMessage" class="bg-red-50 p-3 rounded-lg mb-3 hidden">
                    <i class="fas fa-exclamation-triangle text-red-500 mr-2"></i>
                    <span class="text-red-700" id="errorText"></span>
                </div>
                <button onclick="closeLocationCaptureModal()" class="bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2 px-6 rounded-lg transition duration-300">
                    Continue
                </button>
            </div>
        </div>
    </div>
</div>

<script>
// OpenStreetMap implementation
function showLocationOnMap(lat, lng, locationName, loginTime) {
    initOpenStreetMap(lat, lng, locationName, loginTime);
}

function initOpenStreetMap(lat, lng, locationName, loginTime) {
    document.getElementById('mapTitle').textContent = `Login Location - ${loginTime}`;
    
    const mapElement = document.getElementById('map');
    mapElement.innerHTML = `
        <div style="width:100%;height:100%;background:linear-gradient(45deg,#667eea,#764ba2);display:flex;align-items:center;justify-content:center;color:white;flex-direction:column;">
            <i class="fas fa-map-marker-alt" style="font-size:48px;margin-bottom:16px;"></i>
            <h3 style="font-size:18px;margin-bottom:8px;">Exact Location Map</h3>
            <p style="font-size:14px;margin-bottom:4px;">${locationName}</p>
            <p style="font-size:12px;opacity:0.8;">Coordinates: ${parseFloat(lat).toFixed(6)}, ${parseFloat(lng).toFixed(6)}</p>
            <p style="font-size:12px;opacity:0.8;margin-top:8px;">Using OpenStreetMap</p>
            <div style="margin-top:16px;padding:8px 16px;background:rgba(255,255,255,0.2);border-radius:20px;font-size:12px;">
                <i class="fas fa-external-link-alt"></i>
                <a href="https://www.openstreetmap.org/?mlat=${lat}&mlon=${lng}#map=16/${lat}/${lng}" 
                   target="_blank" style="color:white;text-decoration:underline;margin-left:4px;">
                   Open in OpenStreetMap
                </a>
            </div>
        </div>
    `;
    
    document.getElementById('locationDetails').innerHTML = `
        <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
            <div><strong> Address:</strong> ${locationName}</div>
            <div><strong> Login Time:</strong> ${loginTime}</div>
            <div><strong> Coordinates:</strong> ${parseFloat(lat).toFixed(6)}, ${parseFloat(lng).toFixed(6)}</div>
            <div><strong> Map Provider:</strong> OpenStreetMap</div>
        </div>
    `;
    
    openMapModal();
}

let currentLocationCaptured = <?php echo isset($_SESSION['needs_live_location']) ? 'false' : 'true'; ?>;

// Password Modal Functions
function openPasswordModal() {
    document.getElementById('passwordModal').style.display = 'block';
}

function closePasswordModal() {
    document.getElementById('passwordModal').style.display = 'none';
}

// Close modal when clicking outside
document.getElementById('passwordModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closePasswordModal();
    }
});

// Password strength indicator
document.getElementById('new_password').addEventListener('input', function() {
    const password = this.value;
    const strengthBar = document.getElementById('password-strength');
    
    let strength = 0;
    if (password.length >= 8) strength += 25;
    if (password.match(/[a-z]/) && password.match(/[A-Z]/)) strength += 25;
    if (password.match(/\d/)) strength += 25;
    if (password.match(/[^a-zA-Z\d]/)) strength += 25;
    
    strengthBar.className = 'password-strength ';
    if (strength <= 25) {
        strengthBar.classList.add('strength-weak');
    } else if (strength <= 50) {
        strengthBar.classList.add('strength-medium');
    } else if (strength <= 75) {
        strengthBar.classList.add('strength-strong');
    } else {
        strengthBar.classList.add('strength-very-strong');
    }
});

// Show location capture modal on page load if needed
document.addEventListener('DOMContentLoaded', function() {
    const cards = document.querySelectorAll('.fade-in');
    cards.forEach((card, index) => {
        card.style.animationDelay = `${index * 0.1}s`;
    });
    
    // Show location capture modal if this is a fresh login
    if (!currentLocationCaptured) {
        setTimeout(() => {
            openLocationCaptureModal();
        }, 1000);
    }
});

// Location Capture Functions
function openLocationCaptureModal() {
    document.getElementById('locationCaptureModal').style.display = 'block';
}

function closeLocationCaptureModal() {
    document.getElementById('locationCaptureModal').style.display = 'none';
    currentLocationCaptured = true;
}

function skipLocationCapture() {
    closeLocationCaptureModal();
    showLocationStatus('Location capture skipped. Using IP-based location.', 'warning');
}

function captureLiveLocation() {
    if (!navigator.geolocation) {
        showLocationError('Geolocation is not supported by this browser.');
        return;
    }
    
    document.getElementById('locationPermission').classList.add('hidden');
    document.getElementById('locationResult').classList.remove('hidden');
    
    navigator.geolocation.getCurrentPosition(
        function(position) {
            const latitude = position.coords.latitude;
            const longitude = position.coords.longitude;
            
            // For localhost, use a simple address
            const address = `Lat: ${latitude.toFixed(6)}, Lng: ${longitude.toFixed(6)}`;
            saveLiveLocation(latitude, longitude, address);
        },
        function(error) {
            let errorMessage = 'Unable to retrieve your location. ';
            switch(error.code) {
                case error.PERMISSION_DENIED:
                    errorMessage += 'Location access was denied.';
                    break;
                case error.POSITION_UNAVAILABLE:
                    errorMessage += 'Location information is unavailable.';
                    break;
                case error.TIMEOUT:
                    errorMessage += 'Location request timed out.';
                    break;
                default:
                    errorMessage += 'An unknown error occurred.';
                    break;
            }
            showLocationError(errorMessage);
        },
        {
            enableHighAccuracy: true,
            timeout: 10000,
            maximumAge: 0
        }
    );
}

function saveLiveLocation(latitude, longitude, address) {
    fetch(window.location.href, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `save_live_location=1&latitude=${latitude}&longitude=${longitude}&map_location=${encodeURIComponent(address)}`
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            document.getElementById('successMessage').classList.remove('hidden');
            document.getElementById('errorMessage').classList.add('hidden');
            showLocationStatus('Live location captured successfully!', 'success');
            
            // Update the page to show live location
            setTimeout(() => {
                location.reload();
            }, 1500);
        } else {
            showLocationError('Failed to save location data.');
        }
    })
    .catch(error => {
        showLocationError('Error saving location data.');
    });
}

function showLocationStatus(message, type) {
    const statusDiv = document.getElementById('locationStatus');
    const statusText = document.getElementById('statusText');
    
    statusDiv.className = `mb-4 p-3 rounded-lg ${type === 'success' ? 'bg-green-50 text-green-700' : type === 'warning' ? 'bg-yellow-50 text-yellow-700' : 'bg-blue-50 text-blue-700'}`;
    statusText.textContent = message;
    statusDiv.classList.remove('hidden');
}

function showLocationError(message) {
    document.getElementById('errorText').textContent = message;
    document.getElementById('errorMessage').classList.remove('hidden');
    document.getElementById('successMessage').classList.add('hidden');
    showLocationStatus(message, 'warning');
}

// Map Modal Functions
function openMapModal() {
    document.getElementById('mapModal').style.display = 'block';
}

function closeMapModal() {
    document.getElementById('mapModal').style.display = 'none';
}

// Close modals when clicking outside
document.getElementById('mapModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeMapModal();
    }
});

document.getElementById('locationCaptureModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeLocationCaptureModal();
    }
});
</script>
</body>
</html>