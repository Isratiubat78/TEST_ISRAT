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

// Handle contact form submission
$contact_success = "";
$contact_error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_contact'])) {
    $subject = $conn->real_escape_string($_POST['subject'] ?? '');
    $message = $conn->real_escape_string($_POST['message'] ?? '');
    $priority = $conn->real_escape_string($_POST['priority'] ?? 'medium');
    
    if (!empty($subject) && !empty($message) && $user_id) {
        // Insert user's contact message
        $sql_contact = "INSERT INTO contact_messages (user_id, subject, message, priority, status, is_admin_response) VALUES (?, ?, ?, ?, 'pending', 0)";
        $stmt = $conn->prepare($sql_contact);
        $stmt->bind_param("isss", $user_id, $subject, $message, $priority);
        
        if ($stmt->execute()) {
            $contact_id = $stmt->insert_id;
            
            // Create automatic admin confirmation message
            $confirmation_subject = "Request Received - Pending Review";
            $confirmation_message = "Thank you for contacting Rupali Bank support. Your request has been received and is currently pending. Our team will review your message and get back to you soon. Your ticket ID is: RB#" . str_pad($contact_id, 6, '0', STR_PAD_LEFT);
            
            $sql_confirmation = "INSERT INTO contact_messages (user_id, subject, message, priority, status, is_admin_response) VALUES (?, ?, ?, 'low', 'unread', 1)";
            $stmt_confirmation = $conn->prepare($sql_confirmation);
            $stmt_confirmation->bind_param("iss", $user_id, $confirmation_subject, $confirmation_message);
            
            if ($stmt_confirmation->execute()) {
                $contact_success = "Your message has been sent successfully! You'll receive a confirmation shortly.";
            } else {
                $contact_error = "Message sent but confirmation failed. Please check your message history.";
            }
            $stmt_confirmation->close();
        } else {
            $contact_error = "There was an error sending your message. Please try again.";
        }
        $stmt->close();
    } else {
        $contact_error = "Please fill in all required fields.";
    }
}

// Fetch user's contact messages
$contact_messages = [];
$message_count = 0;
$unread_count = 0;

if ($user_id) {
    // Get message count for stats
    $sql_count = "SELECT COUNT(*) as total FROM contact_messages WHERE user_id = ?";
    $stmt_count = $conn->prepare($sql_count);
    $stmt_count->bind_param("i", $user_id);
    $stmt_count->execute();
    $result_count = $stmt_count->get_result();
    if ($row_count = $result_count->fetch_assoc()) {
        $message_count = $row_count['total'];
    }
    $stmt_count->close();
    
    // Get unread admin responses count
    $sql_unread = "SELECT COUNT(*) as unread FROM contact_messages WHERE user_id = ? AND is_admin_response = 1 AND status = 'unread'";
    $stmt_unread = $conn->prepare($sql_unread);
    $stmt_unread->bind_param("i", $user_id);
    $stmt_unread->execute();
    $result_unread = $stmt_unread->get_result();
    if ($row_unread = $result_unread->fetch_assoc()) {
        $unread_count = $row_unread['unread'];
    }
    $stmt_unread->close();
    
    // Fetch latest messages
    $sql_messages = "SELECT id, subject, message, priority, status, is_admin_response, created_at 
                    FROM contact_messages 
                    WHERE user_id = ? 
                    ORDER BY created_at DESC 
                    LIMIT 10";
    $stmt_messages = $conn->prepare($sql_messages);
    $stmt_messages->bind_param("i", $user_id);
    $stmt_messages->execute();
    $result_messages = $stmt_messages->get_result();
    
    while ($row = $result_messages->fetch_assoc()) {
        $contact_messages[] = $row;
    }
    $stmt_messages->close();
    
    // Mark admin responses as read when viewing
    if ($unread_count > 0) {
        $sql_mark_read = "UPDATE contact_messages SET status = 'read' WHERE user_id = ? AND is_admin_response = 1 AND status = 'unread'";
        $stmt_mark = $conn->prepare($sql_mark_read);
        $stmt_mark->bind_param("i", $user_id);
        $stmt_mark->execute();
        $stmt_mark->close();
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact - Rupali Smart eBanking BD</title>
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

        .status-badge {
            display: inline-flex;
            align-items: center;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .contact-form input, .contact-form textarea, .contact-form select {
            border: 1px solid #cbd5e1;
            transition: all 0.3s ease;
        }

        .contact-form input:focus, .contact-form textarea:focus, .contact-form select:focus {
            border-color: #1a4b8c;
            box-shadow: 0 0 0 3px rgba(26, 75, 140, 0.1);
        }

        .priority-high { background-color: #fee2e2; color: #dc2626; }
        .priority-medium { background-color: #fef3c7; color: #d97706; }
        .priority-low { background-color: #d1fae5; color: #065f46; }

        .status-pending { background-color: #fef3c7; color: #d97706; }
        .status-resolved { background-color: #d1fae5; color: #065f46; }
        .status-in-progress { background-color: #dbeafe; color: #1e40af; }
        .status-unread { background-color: #dbeafe; color: #1e40af; border-left: 3px solid #1e40af; }
        .status-read { background-color: #f1f5f9; color: #64748b; }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .fade-in {
            animation: fadeIn 0.5s ease forwards;
        }

        .message-item {
            transition: all 0.3s ease;
        }

        .message-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        }

        .admin-message {
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            border-left: 4px solid #1a4b8c;
        }

        .user-message {
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            border-left: 4px solid #94a3b8;
        }

        .notification-badge {
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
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
    <a href="card_management.php" class="nav-item block py-3 px-4 rounded-lg ">
        <i class="fas fa-credit-card mr-3 text-indigo-400"></i>Card Management
    </a>
    <a href="security_privacy.php" class="nav-item block py-3 px-4 rounded-lg">
        <i class="fas fa-shield-alt mr-3 text-red-400"></i>Security & Privacy
    </a>
    <a href="contact.php" class="nav-item block py-3 px-4 rounded-lg active">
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
                Contact Support
                <span class="inline-block animate-pulse"></span>
            </h2>
            <p class="text-slate-600">Get in touch with our support team for assistance</p>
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
        <div class="card balance-card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.1s">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-gray-600 font-medium">Support Availability</h3>
                <i class="fas fa-clock text-blue-500 text-xl"></i>
            </div>
            <p class="text-3xl font-bold text-blue-600">24/7</p>
            <div class="mt-2 text-sm text-gray-500">
                <i class="fas fa-check-circle text-green-500 mr-1"></i>
                Always Available
            </div>
        </div>
        
        <div class="card transaction-card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.2s">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-gray-600 font-medium">Response Time</h3>
                <i class="fas fa-bolt text-yellow-500 text-xl"></i>
            </div>
            <p class="text-3xl font-bold text-yellow-600">< 24h</p>
            <div class="mt-2 text-sm text-gray-500">
                <i class="fas fa-tachometer-alt text-yellow-500 mr-1"></i>
                Average Response
            </div>
        </div>
        
        <div class="card account-card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.3s">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-gray-600 font-medium">Your Messages</h3>
                <i class="fas fa-envelope text-purple-500 text-xl"></i>
            </div>
            <p class="text-3xl font-bold text-purple-600"><?php echo $message_count; ?></p>
            <div class="mt-2 text-sm text-gray-500">
                <i class="fas fa-history text-purple-500 mr-1"></i>
                Total Sent
            </div>
        </div>
    </div>

    <!-- Contact Form and Information -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
        <!-- Contact Form -->
        <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.4s">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-2xl font-bold text-gray-800">
                    <i class="fas fa-paper-plane text-blue-500 mr-3"></i>
                    Send us a Message
                </h3>
            </div>
            
            <?php if(!empty($contact_success)): ?>
                <div class="mb-4 p-4 bg-green-100 text-green-700 rounded-lg flex items-center">
                    <i class="fas fa-check-circle mr-2"></i>
                    <?php echo $contact_success; ?>
                </div>
            <?php endif; ?>
            
            <?php if(!empty($contact_error)): ?>
                <div class="mb-4 p-4 bg-red-100 text-red-700 rounded-lg flex items-center">
                    <i class="fas fa-exclamation-circle mr-2"></i>
                    <?php echo $contact_error; ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" class="contact-form space-y-4">
                <div>
                    <label for="subject" class="block text-sm font-medium text-gray-700 mb-1">Subject *</label>
                    <input type="text" id="subject" name="subject" required 
                           class="w-full p-3 rounded-lg border focus:outline-none focus:ring-2 focus:ring-blue-500"
                           value="<?php echo isset($_POST['subject']) ? htmlspecialchars($_POST['subject']) : ''; ?>">
                </div>
                
                <div>
                    <label for="priority" class="block text-sm font-medium text-gray-700 mb-1">Priority *</label>
                    <select id="priority" name="priority" required 
                            class="w-full p-3 rounded-lg border focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="low" <?php echo (isset($_POST['priority']) && $_POST['priority'] == 'low') ? 'selected' : ''; ?>>Low</option>
                        <option value="medium" <?php echo (!isset($_POST['priority']) || (isset($_POST['priority']) && $_POST['priority'] == 'medium')) ? 'selected' : ''; ?>>Medium</option>
                        <option value="high" <?php echo (isset($_POST['priority']) && $_POST['priority'] == 'high') ? 'selected' : ''; ?>>High</option>
                    </select>
                </div>
                
                <div>
                    <label for="message" class="block text-sm font-medium text-gray-700 mb-1">Message *</label>
                    <textarea id="message" name="message" rows="5" required 
                              class="w-full p-3 rounded-lg border focus:outline-none focus:ring-2 focus:ring-blue-500"
                              placeholder="Please describe your issue in detail..."><?php echo isset($_POST['message']) ? htmlspecialchars($_POST['message']) : ''; ?></textarea>
                </div>
                
                <button type="submit" name="submit_contact"
                        class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-3 px-4 rounded-lg transition duration-300 flex items-center justify-center">
                    <i class="fas fa-paper-plane mr-2"></i> Send Message
                </button>
            </form>
        </div>
        
        <!-- Contact Information -->
        <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.5s">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-2xl font-bold text-gray-800">
                    <i class="fas fa-info-circle text-green-500 mr-3"></i>
                    Contact Information
                </h3>
            </div>
            
            <div class="space-y-4">
                <div class="flex items-start p-4 bg-blue-50 rounded-lg">
                    <i class="fas fa-phone-alt text-blue-500 mt-1 mr-3"></i>
                    <div>
                        <h4 class="font-semibold text-gray-800">Phone Support</h4>
                        <p class="text-gray-600">+880 2 956 1201</p>
                        <p class="text-sm text-gray-500">Available 24/7 for urgent matters</p>
                    </div>
                </div>
                
                <div class="flex items-start p-4 bg-green-50 rounded-lg">
                    <i class="fas fa-envelope text-green-500 mt-1 mr-3"></i>
                    <div>
                        <h4 class="font-semibold text-gray-800">Email Support</h4>
                        <p class="text-gray-600">support@rupalibank.edu.bd</p>
                        <p class="text-sm text-gray-500">Typically respond within 24 hours</p>
                    </div>
                </div>
                
                <div class="flex items-start p-4 bg-purple-50 rounded-lg">
                    <i class="fas fa-map-marker-alt text-purple-500 mt-1 mr-3"></i>
                    <div>
                        <h4 class="font-semibold text-gray-800">Head Office</h4>
                        <p class="text-gray-600">34 Dilkusha C/A, Dhaka-1000, Bangladesh</p>
                        <p class="text-sm text-gray-500">Visit us during business hours</p>
                    </div>
                </div>
                
                <div class="flex items-start p-4 bg-yellow-50 rounded-lg">
                    <i class="fas fa-clock text-yellow-500 mt-1 mr-3"></i>
                    <div>
                        <h4 class="font-semibold text-gray-800">Business Hours</h4>
                        <p class="text-gray-600">Sunday - Thursday: 9:00 AM - 5:00 PM</p>
                        <p class="text-sm text-gray-500">Extended support for digital banking</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Message History -->
    <div class="card rounded-2xl p-6 shadow-xl fade-in" style="animation-delay: 0.6s">
        <div class="flex items-center justify-between mb-6">
            <h3 class="text-2xl font-bold text-gray-800">
                <i class="fas fa-history text-purple-500 mr-3"></i>
                Your Message History
                <?php if($unread_count > 0): ?>
                    <span id="unreadBadge" class="ml-2 bg-red-500 text-white text-sm px-2 py-1 rounded-full notification-badge">
                        <?php echo $unread_count; ?> new
                    </span>
                <?php endif; ?>
            </h3>
            <div class="flex items-center space-x-2 text-gray-500">
                <i class="fas fa-filter"></i>
                <span class="text-sm">Last 10 messages</span>
            </div>
        </div>
        
        <div id="messageHistory" class="space-y-4">
            <?php if(empty($contact_messages)): ?>
                <div class="text-center py-8 text-gray-500">
                    <i class="fas fa-inbox text-4xl mb-3 text-gray-300"></i>
                    <p class="text-lg">No messages found.</p>
                    <p class="text-sm text-gray-400">Your message history will appear here.</p>
                </div>
            <?php else: ?>
                <?php foreach($contact_messages as $index => $message): ?>
                <div class="message-item border border-gray-200 rounded-lg p-4 <?php echo $message['is_admin_response'] ? 'admin-message' : 'user-message'; ?> <?php echo $message['status'] == 'unread' ? 'status-unread' : ''; ?>">
                    <div class="flex justify-between items-start mb-2">
                        <div class="flex items-center space-x-3">
                            <?php if($message['is_admin_response']): ?>
                                <span class="bg-blue-100 text-blue-800 px-2 py-1 rounded-full text-xs font-medium">
                                    <i class="fas fa-user-shield mr-1"></i> Admin Response
                                </span>
                            <?php else: ?>
                                <span class="bg-gray-100 text-gray-800 px-2 py-1 rounded-full text-xs font-medium">
                                    <i class="fas fa-user mr-1"></i> Your Message
                                </span>
                            <?php endif; ?>
                            
                            <span class="status-badge priority-<?php echo $message['priority']; ?>">
                                <i class="fas fa-<?php echo $message['priority'] == 'high' ? 'exclamation-triangle' : ($message['priority'] == 'medium' ? 'minus-circle' : 'info-circle'); ?> mr-1"></i>
                                <?php echo ucfirst($message['priority']); ?>
                            </span>
                        </div>
                        
                        <span class="text-sm text-gray-500">
                            <i class="far fa-clock mr-1"></i>
                            <?php echo date('M j, Y g:i A', strtotime($message['created_at'])); ?>
                        </span>
                    </div>
                    
                    <h4 class="font-semibold text-gray-800 mb-2">
                        <?php if($message['is_admin_response']): ?>
                            <i class="fas fa-reply text-green-500 mr-2"></i>
                        <?php endif; ?>
                        <?php echo htmlspecialchars($message['subject']); ?>
                    </h4>
                    
                    <div class="text-gray-600 mb-3">
                        <?php echo nl2br(htmlspecialchars($message['message'])); ?>
                    </div>
                    
                    <div class="flex justify-between items-center">
                        <span class="status-badge status-<?php echo $message['status']; ?>">
                            <i class="fas fa-<?php echo $message['status'] == 'resolved' ? 'check' : ($message['status'] == 'in-progress' ? 'sync' : 'clock'); ?> mr-1"></i>
                            <?php echo ucfirst($message['status']); ?>
                        </span>
                        
                        <?php if($message['is_admin_response'] && $message['status'] == 'unread'): ?>
                            <span class="text-xs bg-blue-100 text-blue-800 px-2 py-1 rounded-full animate-pulse">
                                <i class="fas fa-eye-slash mr-1"></i> New
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</main>

<script>
// Add some interactive animations
document.addEventListener('DOMContentLoaded', function() {
    // Animate cards on scroll
    const cards = document.querySelectorAll('.card');
    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.style.animationPlayState = 'running';
            }
        });
    });
    
    cards.forEach(card => observer.observe(card));
    
    // Add click ripple effect
    document.querySelectorAll('.nav-item, button').forEach(item => {
        item.addEventListener('click', function(e) {
            const ripple = document.createElement('span');
            const rect = this.getBoundingClientRect();
            const size = Math.max(rect.width, rect.height);
            const x = e.clientX - rect.left - size / 2;
            const y = e.clientY - rect.top - size / 2;
            
            ripple.style.cssText = `
                position: absolute;
                width: ${size}px;
                height: ${size}px;
                left: ${x}px;
                top: ${y}px;
                background: rgba(255, 255, 255, 0.3);
                border-radius: 50%;
                transform: scale(0);
                animation: ripple 0.6s linear;
                pointer-events: none;
            `;
            
            this.style.position = 'relative';
            this.style.overflow = 'hidden';
            this.appendChild(ripple);
            
            setTimeout(() => ripple.remove(), 600);
        });
    });
    
    // Add CSS for ripple animation
    const style = document.createElement('style');
    style.textContent = `
        @keyframes ripple {
            to {
                transform: scale(4);
                opacity: 0;
            }
        }
    `;
    document.head.appendChild(style);
    
    // Form validation enhancement
    const contactForm = document.querySelector('.contact-form');
    if (contactForm) {
        contactForm.addEventListener('submit', function(e) {
            const subject = document.getElementById('subject').value.trim();
            const message = document.getElementById('message').value.trim();
            
            if (!subject || !message) {
                e.preventDefault();
                alert('Please fill in all required fields.');
                return false;
            }
        });
    }
});
</script>
</body>
</html>