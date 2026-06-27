<?php
header('Content-Type: application/json');
require_once 'config.php';

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$action = $_POST['action'] ?? '';
$userId = 1; // Default user ID for demo

try {
    $conn = getDB();
    
    switch ($action) {
        case 'get_preferences':
            $prefs = getUserPreferences($userId);
            echo json_encode(['success' => true, 'data' => $prefs]);
            break;
            
        case 'update_preferences':
            $preferences = [];
            
            // Map string values to appropriate types
            $fields = ['layout_mode', 'card_size', 'card_style'];
            foreach ($fields as $field) {
                if (isset($_POST[$field]) && $_POST[$field] !== '') {
                    $preferences[$field] = $_POST[$field];
                }
            }
            
            // Boolean fields
            $boolFields = ['show_metadata', 'show_priority', 'show_categories', 'animation_enabled', 'compact_mode'];
            foreach ($boolFields as $field) {
                if (isset($_POST[$field])) {
                    $preferences[$field] = (int)$_POST[$field];
                }
            }
            
            if (empty($preferences)) {
                echo json_encode(['success' => false, 'message' => 'No preferences to update']);
                break;
            }
            
            $result = updateUserPreferences($userId, $preferences);
            echo json_encode(['success' => $result]);
            break;
            
        default:
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
} catch (Exception $e) {
    error_log("Preferences API Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred: ' . $e->getMessage()]);
}
?>