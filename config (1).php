<?php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'todo_app');
define('UPLOAD_DIR', 'uploads/');
define('MAX_FILE_SIZE', 5 * 1024 * 1024); // 5MB
define('ALLOWED_EXTENSIONS', ['jpg', 'jpeg', 'png', 'gif', 'webp']);

// Session configuration
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    session_start();
}

function getDB() {
    static $conn = null;
    if ($conn === null) {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($conn->connect_error) {
            error_log("Database connection failed: " . $conn->connect_error);
            throw new Exception("Database connection failed");
        }
        $conn->set_charset("utf8mb4");
    }
    return $conn;
}

function getCategories() {
    try {
        $conn = getDB();
        $result = $conn->query("SELECT * FROM categories ORDER BY name");
        return $result->fetch_all(MYSQLI_ASSOC);
    } catch (Exception $e) {
        error_log("Error fetching categories: " . $e->getMessage());
        return [];
    }
}

function getStats() {
    try {
        $conn = getDB();
        $stats = [];
        
        $queries = [
            'total' => "SELECT COUNT(*) as total FROM todos",
            'completed' => "SELECT COUNT(*) as completed FROM todos WHERE completed = 1",
            'future' => "SELECT COUNT(*) as future FROM todos WHERE is_future = 1",
            'high_priority' => "SELECT COUNT(*) as high FROM todos WHERE priority = 'high' AND completed = 0",
            'overdue' => "SELECT COUNT(*) as overdue FROM todos WHERE due_date < CURDATE() AND completed = 0 AND due_date IS NOT NULL"
        ];
        
        foreach ($queries as $key => $sql) {
            $result = $conn->query($sql);
            if ($result) {
                $row = $result->fetch_assoc();
                $stats[$key] = $row ? (int)$row[key($row)] : 0;
            } else {
                $stats[$key] = 0;
            }
        }
        
        $stats['active'] = $stats['total'] - $stats['completed'];
        return $stats;
    } catch (Exception $e) {
        error_log("Error fetching stats: " . $e->getMessage());
        return [
            'total' => 0,
            'completed' => 0,
            'future' => 0,
            'high_priority' => 0,
            'overdue' => 0,
            'active' => 0
        ];
    }
}

// ===== USER PREFERENCES FUNCTIONS =====

function getUserPreferences($userId = 1) {
    try {
        $conn = getDB();
        
        // Check if preferences table exists
        $tableCheck = $conn->query("SHOW TABLES LIKE 'user_preferences'");
        if ($tableCheck->num_rows === 0) {
            // Create table if it doesn't exist
            createPreferencesTable($conn);
        }
        
        $stmt = $conn->prepare("SELECT * FROM user_preferences WHERE user_id = ?");
        if (!$stmt) {
            error_log("Prepare failed: " . $conn->error);
            return getDefaultPreferences();
        }
        
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            return $row;
        }
        
        // Create default preferences if none exist
        $stmt = $conn->prepare("INSERT INTO user_preferences (user_id) VALUES (?)");
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
        }
        
        return getDefaultPreferences();
    } catch (Exception $e) {
        error_log("Error fetching preferences: " . $e->getMessage());
        return getDefaultPreferences();
    }
}

function getDefaultPreferences() {
    return [
        'layout_mode' => 'grid',
        'card_size' => 'medium',
        'card_style' => 'modern',
        'show_metadata' => 1,
        'show_priority' => 1,
        'show_categories' => 1,
        'animation_enabled' => 1,
        'compact_mode' => 0,
        'user_id' => 1
    ];
}

function createPreferencesTable($conn) {
    $sql = "CREATE TABLE IF NOT EXISTS user_preferences (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT DEFAULT 1,
        layout_mode VARCHAR(20) DEFAULT 'grid',
        card_size VARCHAR(20) DEFAULT 'medium',
        card_style VARCHAR(20) DEFAULT 'modern',
        show_metadata TINYINT(1) DEFAULT 1,
        show_priority TINYINT(1) DEFAULT 1,
        show_categories TINYINT(1) DEFAULT 1,
        animation_enabled TINYINT(1) DEFAULT 1,
        compact_mode TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_user (user_id)
    )";
    
    $conn->query($sql);
    
    // Insert default preference
    $conn->query("INSERT INTO user_preferences (user_id) VALUES (1) ON DUPLICATE KEY UPDATE updated_at = CURRENT_TIMESTAMP");
}

function updateUserPreferences($userId, $preferences) {
    try {
        $conn = getDB();
        $sql = "UPDATE user_preferences SET ";
        $params = [];
        $types = '';
        
        $allowedFields = ['layout_mode', 'card_size', 'card_style', 'show_metadata', 
                         'show_priority', 'show_categories', 'animation_enabled', 'compact_mode'];
        
        foreach ($allowedFields as $field) {
            if (isset($preferences[$field])) {
                $sql .= "$field = ?, ";
                $params[] = $preferences[$field];
                $types .= 's';
            }
        }
        
        if (empty($params)) {
            return false;
        }
        
        $sql = rtrim($sql, ', ');
        $sql .= " WHERE user_id = ?";
        $params[] = $userId;
        $types .= 'i';
        
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            error_log("Update prepare failed: " . $conn->error);
            return false;
        }
        
        $stmt->bind_param($types, ...$params);
        return $stmt->execute();
    } catch (Exception $e) {
        error_log("Error updating preferences: " . $e->getMessage());
        return false;
    }
}

// CSRF Token functions
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validateCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}
?>