<?php
header('Content-Type: application/json');
require_once 'config.php';

session_start();

// Helper function for JSON responses
function jsonResponse($success, $data = null, $message = null) {
    $response = ['success' => $success];
    if ($data !== null) $response['data'] = $data;
    if ($message !== null) $response['message'] = $message;
    echo json_encode($response);
    exit;
}

// Helper function for prepared statement execution
function executeSecureQuery($conn, $sql, $types = '', $params = []) {
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        error_log("SQL Error: " . $conn->error);
        throw new Exception("Database error");
    }
    if ($types && $params) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt;
}

// Get a single item with lock check
function getLockedItem($conn, $table, $id) {
    $allowedTables = ['todos', 'notes', 'gallery'];
    if (!in_array($table, $allowedTables)) {
        throw new Exception("Invalid table");
    }
    $stmt = $conn->prepare("SELECT * FROM $table WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

$action = $_POST['action'] ?? '';

try {
    $conn = getDB();
    
    switch ($action) {
        case 'unlock_item':
            $type = $_POST['type'] ?? '';
            $id = (int)($_POST['id'] ?? 0);
            $pass = $_POST['password'] ?? '';
            
            $table = match($type) {
                'todos' => 'todos',
                'notes' => 'notes',
                'gallery' => 'gallery',
                default => null
            };
            
            if (!$table) {
                jsonResponse(false, null, 'Invalid type');
            }
            
            $item = getLockedItem($conn, $table, $id);
            if (!$item) {
                jsonResponse(false, null, 'Item not found');
            }
            
            // Use password_verify for secure comparison
            if (password_verify($pass, $item['lock_password'] ?? '')) {
                jsonResponse(true, $item, null);
            } else {
                jsonResponse(false, null, 'Wrong password');
            }
            break;
            
        case 'lock_item':
            $type = $_POST['type'] ?? '';
            $id = (int)($_POST['id'] ?? 0);
            $pass = $_POST['password'] ?? '';
            
            if (strlen($pass) < 4) {
                jsonResponse(false, null, 'Password must be at least 4 characters');
            }
            
            $table = match($type) {
                'todos' => 'todos',
                'notes' => 'notes',
                'gallery' => 'gallery',
                default => null
            };
            
            if (!$table || !in_array($table, ['todos', 'notes', 'gallery'])) {
                jsonResponse(false, null, 'Invalid type');
            }
            
            $hashedPassword = password_hash($pass, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE $table SET is_locked = 1, lock_password = ? WHERE id = ?");
            $stmt->bind_param('si', $hashedPassword, $id);
            $stmt->execute();
            jsonResponse(true);
            break;
            
        case 'remove_lock':
            $type = $_POST['type'] ?? '';
            $id = (int)($_POST['id'] ?? 0);
            $pass = $_POST['password'] ?? '';
            
            $table = match($type) {
                'todos' => 'todos',
                'notes' => 'notes',
                'gallery' => 'gallery',
                default => null
            };
            
            if (!$table || !in_array($table, ['todos', 'notes', 'gallery'])) {
                jsonResponse(false, null, 'Invalid type');
            }
            
            $item = getLockedItem($conn, $table, $id);
            if (!$item) {
                jsonResponse(false, null, 'Item not found');
            }
            
            if (password_verify($pass, $item['lock_password'] ?? '')) {
                $stmt = $conn->prepare("UPDATE $table SET is_locked = 0, lock_password = NULL WHERE id = ?");
                $stmt->bind_param('i', $id);
                $stmt->execute();
                jsonResponse(true);
            } else {
                jsonResponse(false, null, 'Wrong password');
            }
            break;
            
        case 'get_todos':
            $filter = $_POST['filter'] ?? 'all';
            $search = $_POST['search'] ?? '';
            $category = $_POST['category'] ?? '';
            
            $sql = "SELECT * FROM todos WHERE 1=1";
            $types = '';
            $params = [];
            
            if ($filter === 'active') {
                $sql .= " AND completed = 0";
            } elseif ($filter === 'completed') {
                $sql .= " AND completed = 1";
            }
            
            if (!empty($search)) {
                $sql .= " AND (task LIKE ? OR description LIKE ? OR notes LIKE ?)";
                $searchTerm = "%$search%";
                $types .= 'sss';
                $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm]);
            }
            
            if (!empty($category)) {
                $sql .= " AND category = ?";
                $types .= 's';
                $params[] = $category;
            }
            
            $sql .= " ORDER BY 
                CASE priority 
                    WHEN 'high' THEN 1 
                    WHEN 'medium' THEN 2 
                    WHEN 'low' THEN 3 
                END, 
                due_date ASC, 
                created_at DESC";
            
            $stmt = $conn->prepare($sql);
            if (!empty($params)) {
                $stmt->bind_param($types, ...$params);
            }
            $stmt->execute();
            $data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            jsonResponse(true, $data);
            break;
            
        case 'get_todo':
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                jsonResponse(false, null, 'Invalid ID');
            }
            $stmt = $conn->prepare("SELECT * FROM todos WHERE id = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $data = $stmt->get_result()->fetch_assoc();
            jsonResponse(true, $data);
            break;
            
        case 'get_notes':
            $search = $_POST['search'] ?? '';
            $sql = "SELECT * FROM notes WHERE 1=1";
            $types = '';
            $params = [];
            
            if (!empty($search)) {
                $sql .= " AND (title LIKE ? OR content LIKE ?)";
                $searchTerm = "%$search%";
                $types .= 'ss';
                $params = [$searchTerm, $searchTerm];
            }
            
            $sql .= " ORDER BY is_pinned DESC, id DESC";
            
            $stmt = $conn->prepare($sql);
            if (!empty($params)) {
                $stmt->bind_param($types, ...$params);
            }
            $stmt->execute();
            $data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            jsonResponse(true, $data);
            break;
            
        case 'get_note':
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                jsonResponse(false, null, 'Invalid ID');
            }
            $stmt = $conn->prepare("SELECT * FROM notes WHERE id = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $data = $stmt->get_result()->fetch_assoc();
            jsonResponse(true, $data);
            break;
            
        case 'get_gallery':
            $stmt = $conn->prepare("SELECT * FROM gallery ORDER BY id DESC");
            $stmt->execute();
            $data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            jsonResponse(true, $data);
            break;
            
        case 'get_stats':
            $stats = getStats();
            jsonResponse(true, $stats);
            break;
            
        case 'get_categories':
            $data = getCategories();
            jsonResponse(true, $data);
            break;
            
        case 'add_todo':
            $task = trim($_POST['task'] ?? '');
            if (empty($task)) {
                jsonResponse(false, null, 'Task title is required');
            }
            
            $description = trim($_POST['description'] ?? '');
            $priority = $_POST['priority'] ?? 'medium';
            $category = trim($_POST['category'] ?? 'general');
            $due_date = $_POST['due_date'] ?? null;
            $notes = trim($_POST['notes'] ?? '');
            
            $validPriorities = ['low', 'medium', 'high'];
            if (!in_array($priority, $validPriorities)) {
                $priority = 'medium';
            }
            
            $stmt = $conn->prepare("INSERT INTO todos (task, description, priority, category, due_date, notes) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('ssssss', $task, $description, $priority, $category, $due_date, $notes);
            $stmt->execute();
            jsonResponse(true);
            break;
            
        case 'update_todo':
            $id = (int)($_POST['id'] ?? 0);
            $task = trim($_POST['task'] ?? '');
            
            if ($id <= 0 || empty($task)) {
                jsonResponse(false, null, 'Invalid data');
            }
            
            $description = trim($_POST['description'] ?? '');
            $priority = $_POST['priority'] ?? 'medium';
            $category = trim($_POST['category'] ?? 'general');
            $due_date = $_POST['due_date'] ?? null;
            $notes = trim($_POST['notes'] ?? '');
            
            $stmt = $conn->prepare("UPDATE todos SET task = ?, description = ?, priority = ?, category = ?, due_date = ?, notes = ? WHERE id = ?");
            $stmt->bind_param('ssssssi', $task, $description, $priority, $category, $due_date, $notes, $id);
            $stmt->execute();
            jsonResponse(true);
            break;
            
        case 'toggle_todo':
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                jsonResponse(false, null, 'Invalid ID');
            }
            $stmt = $conn->prepare("UPDATE todos SET completed = NOT completed WHERE id = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            jsonResponse(true);
            break;
            
        case 'delete_todo':
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                jsonResponse(false, null, 'Invalid ID');
            }
            $stmt = $conn->prepare("DELETE FROM todos WHERE id = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            jsonResponse(true);
            break;
            
        case 'add_note':
            $title = trim($_POST['title'] ?? '');
            if (empty($title)) {
                jsonResponse(false, null, 'Note title is required');
            }
            
            $content = trim($_POST['content'] ?? '');
            $bg_color = $_POST['bg_color'] ?? '#fbbf24';
            $text_color = $_POST['text_color'] ?? '#1e293b';
            $font_family = $_POST['font_family'] ?? 'Inter';
            $font_size = $_POST['font_size'] ?? '14px';
            $is_pinned = isset($_POST['is_pinned']) ? 1 : 0;
            
            $stmt = $conn->prepare("INSERT INTO notes (title, content, bg_color, text_color, font_family, font_size, is_pinned) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('ssssssi', $title, $content, $bg_color, $text_color, $font_family, $font_size, $is_pinned);
            $stmt->execute();
            jsonResponse(true);
            break;
            
        case 'update_note':
            $id = (int)($_POST['id'] ?? 0);
            $title = trim($_POST['title'] ?? '');
            
            if ($id <= 0 || empty($title)) {
                jsonResponse(false, null, 'Invalid data');
            }
            
            $content = trim($_POST['content'] ?? '');
            $bg_color = $_POST['bg_color'] ?? '#fbbf24';
            $text_color = $_POST['text_color'] ?? '#1e293b';
            $font_family = $_POST['font_family'] ?? 'Inter';
            $font_size = $_POST['font_size'] ?? '14px';
            
            $stmt = $conn->prepare("UPDATE notes SET title = ?, content = ?, bg_color = ?, text_color = ?, font_family = ?, font_size = ? WHERE id = ?");
            $stmt->bind_param('ssssssi', $title, $content, $bg_color, $text_color, $font_family, $font_size, $id);
            $stmt->execute();
            jsonResponse(true);
            break;
            
        case 'toggle_pin':
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                jsonResponse(false, null, 'Invalid ID');
            }
            $stmt = $conn->prepare("UPDATE notes SET is_pinned = NOT is_pinned WHERE id = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            jsonResponse(true);
            break;
            
        case 'delete_note':
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                jsonResponse(false, null, 'Invalid ID');
            }
            $stmt = $conn->prepare("DELETE FROM notes WHERE id = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            jsonResponse(true);
            break;
            
        case 'upload_image':
            if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
                jsonResponse(false, null, 'No file uploaded');
            }
            
            $file = $_FILES['image'];
            
            // Validate file size
            if ($file['size'] > MAX_FILE_SIZE) {
                jsonResponse(false, null, 'File is too large (max ' . (MAX_FILE_SIZE / 1024 / 1024) . 'MB)');
            }
            
            // Validate file type
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            
            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            if (!in_array($mimeType, $allowedMimeTypes)) {
                jsonResponse(false, null, 'Invalid file type');
            }
            
            // Validate extension
            $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($extension, ALLOWED_EXTENSIONS)) {
                jsonResponse(false, null, 'Invalid file extension');
            }
            
            // Generate secure filename
            $filename = bin2hex(random_bytes(16)) . '.' . $extension;
            $uploadPath = UPLOAD_DIR . $filename;
            
            // Ensure upload directory exists
            if (!is_dir(UPLOAD_DIR)) {
                mkdir(UPLOAD_DIR, 0755, true);
            }
            
            // Move file
            if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
                $caption = trim($_POST['caption'] ?? '');
                $originalName = $conn->real_escape_string($file['name']);
                
                $stmt = $conn->prepare("INSERT INTO gallery (image_name, image_path, caption, file_size, mime_type) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param('sssis', $originalName, $uploadPath, $caption, $file['size'], $mimeType);
                $stmt->execute();
                
                jsonResponse(true);
            } else {
                jsonResponse(false, null, 'Failed to upload file');
            }
            break;
            
        case 'delete_image':
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                jsonResponse(false, null, 'Invalid ID');
            }
            
            $stmt = $conn->prepare("SELECT image_path FROM gallery WHERE id = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result->fetch_assoc();
            
            if ($row) {
                if (file_exists($row['image_path'])) {
                    unlink($row['image_path']);
                }
                $stmt = $conn->prepare("DELETE FROM gallery WHERE id = ?");
                $stmt->bind_param('i', $id);
                $stmt->execute();
            }
            
            jsonResponse(true);
            break;
            
        default:
            jsonResponse(false, null, 'Invalid action');
    }
} catch (Exception $e) {
    error_log("API Error: " . $e->getMessage());
    jsonResponse(false, null, 'An error occurred');
}
?>