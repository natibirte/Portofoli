<?php
require_once 'config.php';


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $conn = getDB();
    
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add':
                $task = trim($_POST['task']);
                $description = trim($_POST['description'] ?? '');
                $priority = $_POST['priority'] ?? 'medium';
                $category = $_POST['category'] ?? 'general';
                $due_date = !empty($_POST['due_date']) ? $_POST['due_date'] : null;
                $notes = trim($_POST['notes'] ?? '');
                $is_future = isset($_POST['is_future']) ? 1 : 0;
                
                $stmt = $conn->prepare("INSERT INTO todos (task, description, priority, category, due_date, notes, is_future) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("ssssssi", $task, $description, $priority, $category, $due_date, $notes, $is_future);
                $stmt->execute();
                break;
                
            case 'toggle':
                $id = (int)$_POST['id'];
                $conn->query("UPDATE todos SET completed = NOT completed WHERE id = $id");
                break;
                
            case 'delete':
                $id = (int)$_POST['id'];
                $conn->query("DELETE FROM todos WHERE id = $id");
                break;
                
            case 'update':
                $id = (int)$_POST['id'];
                $task = trim($_POST['task']);
                $description = trim($_POST['description'] ?? '');
                $priority = $_POST['priority'] ?? 'medium';
                $category = $_POST['category'] ?? 'general';
                $due_date = !empty($_POST['due_date']) ? $_POST['due_date'] : null;
                $notes = trim($_POST['notes'] ?? '');
                
                $stmt = $conn->prepare("UPDATE todos SET task=?, description=?, priority=?, category=?, due_date=?, notes=? WHERE id=?");
                $stmt->bind_param("ssssssi", $task, $description, $priority, $category, $due_date, $notes, $id);
                $stmt->execute();
                break;
        }
    }
    
    $conn->close();
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

$conn = getDB();
$filter = $_GET['filter'] ?? 'all';
$category = $_GET['category'] ?? '';
$userId = 1; // Default user

$preferences = getUserPreferences($userId);


$query = "SELECT * FROM todos";
$conditions = [];

if ($filter === 'active') {
    $conditions[] = "completed = 0 AND is_future = 0";
} elseif ($filter === 'completed') {
    $conditions[] = "completed = 1";
} elseif ($filter === 'future') {
    $conditions[] = "is_future = 1";
} elseif ($filter === 'high') {
    $conditions[] = "priority = 'high' AND completed = 0";
}

if ($category) {
    $conditions[] = "category = '" . $conn->real_escape_string($category) . "'";
}

if (!empty($conditions)) {
    $query .= " WHERE " . implode(" AND ", $conditions);
}

$query .= " ORDER BY 
    CASE priority 
        WHEN 'high' THEN 1 
        WHEN 'medium' THEN 2 
        WHEN 'low' THEN 3 
    END, 
    due_date ASC, 
    created_at DESC";

$todos = $conn->query($query)->fetch_all(MYSQLI_ASSOC);
$categories = getCategories();
$stats = getStats();
$conn->close();

// Apply layout classes
$layoutClass = 'layout-' . $preferences['layout_mode'];
$cardSizeClass = 'card-' . $preferences['card_size'];
$cardStyleClass = 'style-' . $preferences['card_style'];
$compactClass = $preferences['compact_mode'] ? 'compact-mode' : '';
$animationClass = $preferences['animation_enabled'] ? 'animations-enabled' : 'animations-disabled';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Flow Pro • Advanced Todo App</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="layout-styles.css">
</head>
<body class="<?php echo "$layoutClass $cardSizeClass $cardStyleClass $compactClass $animationClass"; ?>">
  
    <div class="layout-controls">
        <button class="layout-toggle" onclick="toggleLayoutPanel()" title="Layout Controls (Ctrl+L)">
            <i class="fas fa-th-large"></i>
        </button>
        
        <div class="layout-panel" id="layoutPanel">
            <h3 style="margin-bottom: 20px; font-weight: 700;">
                <i class="fas fa-sliders-h"></i> Layout Controls
            </h3>
            
            <div class="layout-section">
                <h4>Layout Mode</h4>
                <div class="layout-options">
                    <button class="layout-option <?php echo $preferences['layout_mode'] === 'grid' ? 'active' : ''; ?>" 
                            data-layout="grid" onclick="changeLayout('grid')">
                        <i class="fas fa-th"></i> Grid
                    </button>
                    <button class="layout-option <?php echo $preferences['layout_mode'] === 'list' ? 'active' : ''; ?>" 
                            data-layout="list" onclick="changeLayout('list')">
                        <i class="fas fa-list"></i> List
                    </button>
                    <button class="layout-option <?php echo $preferences['layout_mode'] === 'compact' ? 'active' : ''; ?>" 
                            data-layout="compact" onclick="changeLayout('compact')">
                        <i class="fas fa-compress"></i> Compact
                    </button>
                    <button class="layout-option <?php echo $preferences['layout_mode'] === 'kanban' ? 'active' : ''; ?>" 
                            data-layout="kanban" onclick="changeLayout('kanban')">
                        <i class="fas fa-columns"></i> Kanban
                    </button>
                </div>
            </div>
            
            <div class="layout-section">
                <h4>Card Size</h4>
                <div class="layout-options">
                    <button class="layout-option <?php echo $preferences['card_size'] === 'small' ? 'active' : ''; ?>" 
                            data-size="small" onclick="changeCardSize('small')">
                        <i class="fas fa-square"></i> Small
                    </button>
                    <button class="layout-option <?php echo $preferences['card_size'] === 'medium' ? 'active' : ''; ?>" 
                            data-size="medium" onclick="changeCardSize('medium')">
                        <i class="fas fa-square"></i> Medium
                    </button>
                    <button class="layout-option <?php echo $preferences['card_size'] === 'large' ? 'active' : ''; ?>" 
                            data-size="large" onclick="changeCardSize('large')">
                        <i class="fas fa-square"></i> Large
                    </button>
                </div>
            </div>
            
            <div class="layout-section">
                <h4>Card Style</h4>
                <div class="layout-options">
                    <button class="layout-option <?php echo $preferences['card_style'] === 'modern' ? 'active' : ''; ?>" 
                            data-style="modern" onclick="changeCardStyle('modern')">
                        <i class="fas fa-wand-magic"></i> Modern
                    </button>
                    <button class="layout-option <?php echo $preferences['card_style'] === 'minimal' ? 'active' : ''; ?>" 
                            data-style="minimal" onclick="changeCardStyle('minimal')">
                        <i class="fas fa-circle"></i> Minimal
                    </button>
                    <button class="layout-option <?php echo $preferences['card_style'] === 'glass' ? 'active' : ''; ?>" 
                            data-style="glass" onclick="changeCardStyle('glass')">
                        <i class="fas fa-glass"></i> Glass
                    </button>
                    <button class="layout-option <?php echo $preferences['card_style'] === 'neumorphic' ? 'active' : ''; ?>" 
                            data-style="neumorphic" onclick="changeCardStyle('neumorphic')">
                        <i class="fas fa-cube"></i> Neumorphic
                    </button>
                </div>
            </div>
            
            <div class="layout-section">
                <h4>Display Options</h4>
                <div class="toggle-options">
                    <label>
                        <input type="checkbox" <?php echo $preferences['show_metadata'] ? 'checked' : ''; ?> 
                               onchange="toggleDisplay('show_metadata', this.checked)">
                        <i class="fas fa-info-circle"></i> Metadata
                    </label>
                    <label>
                        <input type="checkbox" <?php echo $preferences['show_priority'] ? 'checked' : ''; ?> 
                               onchange="toggleDisplay('show_priority', this.checked)">
                        <i class="fas fa-flag"></i> Priority
                    </label>
                    <label>
                        <input type="checkbox" <?php echo $preferences['show_categories'] ? 'checked' : ''; ?> 
                               onchange="toggleDisplay('show_categories', this.checked)">
                        <i class="fas fa-folder"></i> Categories
                    </label>
                    <label>
                        <input type="checkbox" <?php echo $preferences['compact_mode'] ? 'checked' : ''; ?> 
                               onchange="toggleDisplay('compact_mode', this.checked)">
                        <i class="fas fa-compress-alt"></i> Compact
                    </label>
                    <label>
                        <input type="checkbox" <?php echo $preferences['animation_enabled'] ? 'checked' : ''; ?> 
                               onchange="toggleDisplay('animation_enabled', this.checked)">
                        <i class="fas fa-film"></i> Animations
                    </label>
                </div>
            </div>
            
            <div class="layout-actions">
                <button class="btn btn-secondary" onclick="resetLayout()">
                    <i class="fas fa-undo"></i> Reset Default
                </button>
            </div>
        </div>
    </div>

   
    <div class="container">
       
        <header class="header">
            <div class="header-top">
                <h1 class="logo"><img src="logo.png" alt=""></h1>
                <div class="current-date">
                    <i class="far fa-calendar-alt"></i>
                    <?php echo date('l, F j, Y'); ?>
                </div>
            </div>
            
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-value"><?php echo $stats['active']; ?></div>
                    <div class="stat-label">Active Tasks</div>
                </div>
                <div class="stat-card high">
                    <div class="stat-value"><?php echo $stats['high_priority']; ?></div>
                    <div class="stat-label">High Priority</div>
                </div>
                <div class="stat-card overdue">
                    <div class="stat-value"><?php echo $stats['overdue']; ?></div>
                    <div class="stat-label">Overdue</div>
                </div>
                <div class="stat-card future">
                    <div class="stat-value"><?php echo $stats['future']; ?></div>
                    <div class="stat-label">Future Plans</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value">
                        <?php echo $stats['total'] > 0 ? round(($stats['completed'] / $stats['total']) * 100) : 0; ?>%
                    </div>
                    <div class="stat-label">Completed</div>
                </div>
            </div>
        </header>

       
        <div class="main-content">
    
            <aside class="sidebar">
                <button class="add-task-btn" onclick="openModal('add')">
                    <i class="fas fa-plus-circle"></i> Create New Task
                </button>

                <div class="filter-section">
                    <h3><i class="fas fa-filter"></i> Filters</h3>
                    <button class="filter-btn <?php echo $filter === 'all' ? 'active' : ''; ?>" 
                            onclick="window.location='?filter=all'">
                        <i class="fas fa-layer-group"></i> All Tasks
                    </button>
                    <button class="filter-btn <?php echo $filter === 'active' ? 'active' : ''; ?>" 
                            onclick="window.location='?filter=active'">
                        <i class="fas fa-clock"></i> Active Tasks
                    </button>
                    <button class="filter-btn <?php echo $filter === 'high' ? 'active' : ''; ?>" 
                            onclick="window.location='?filter=high'">
                        <i class="fas fa-exclamation-triangle"></i> High Priority
                    </button>
                    <button class="filter-btn <?php echo $filter === 'future' ? 'active' : ''; ?>" 
                            onclick="window.location='?filter=future'">
                        <i class="fas fa-calendar-star"></i> Future Plans
                    </button>
                    <button class="filter-btn <?php echo $filter === 'completed' ? 'active' : ''; ?>" 
                            onclick="window.location='?filter=completed'">
                        <i class="fas fa-check-circle"></i> Completed
                    </button>
                </div>

                <div class="category-section">
                    <h3><i class="fas fa-folder-tree"></i> Categories</h3>
                    <?php foreach ($categories as $cat): ?>
                        <button class="category-btn <?php echo $category === $cat['name'] ? 'active' : ''; ?>" 
                                onclick="window.location='?category=<?php echo urlencode($cat['name']); ?>'">
                            <span class="color-dot" style="background: <?php echo $cat['color']; ?>; box-shadow: 0 0 10px <?php echo $cat['color']; ?>;"></span>
                            <?php echo htmlspecialchars($cat['name']); ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </aside>

            <!-- Content Area -->
            <main class="content-area">
                <input type="text" 
                       class="search-bar" 
                       placeholder="🔍 Search tasks by title or description..." 
                       id="searchInput" 
                       onkeyup="searchTasks()"
                       autocomplete="off">
                
                <div class="todo-grid" id="todoGrid">
                    <?php if (empty($todos)): ?>
                        <div class="empty-state">
                            <i class="fas fa-inbox"></i>
                            <p>No tasks found</p>
                            <small>Click "Create New Task" to get started!</small>
                        </div>
                    <?php else: ?>
                        <?php foreach ($todos as $todo): ?>
                            <article class="todo-card <?php echo $todo['completed'] ? 'completed' : ''; ?>" 
                                     data-search="<?php echo strtolower(htmlspecialchars($todo['task'] . ' ' . $todo['description'] . ' ' . $todo['notes'])); ?>"
                                     data-priority="<?php echo $todo['priority']; ?>">
                                
                                <div class="todo-header">
                                    <div class="todo-title">
                                        <form method="POST" style="display: contents;">
                                            <input type="hidden" name="action" value="toggle">
                                            <input type="hidden" name="id" value="<?php echo $todo['id']; ?>">
                                            <button type="submit" class="btn-icon complete" title="Toggle complete">
                                                <i class="fas <?php echo $todo['completed'] ? 'fa-check-circle' : 'fa-circle'; ?> fa-lg"></i>
                                            </button>
                                        </form>
                                        
                                        <span class="task-name"><?php echo htmlspecialchars($todo['task']); ?></span>
                                        
                                        <?php if ($preferences['show_priority']): ?>
                                            <span class="priority-badge priority-<?php echo $todo['priority']; ?>">
                                                <?php echo $todo['priority']; ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="todo-actions">
                                        <button class="btn-icon edit" 
                                                onclick='editTask(<?php echo json_encode($todo); ?>)' 
                                                title="Edit task">
                                            <i class="fas fa-pen-to-square"></i>
                                        </button>
                                        
                                        <form method="POST" style="display: contents;">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo $todo['id']; ?>">
                                            <button type="submit" class="btn-icon delete" title="Delete task" onclick="return confirm('Are you sure you want to delete this task?')">
                                                <i class="fas fa-trash-can"></i>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                                
                                <?php if ($todo['description']): ?>
                                    <div class="todo-description">
                                        📝 <?php echo htmlspecialchars($todo['description']); ?>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if ($todo['notes']): ?>
                                    <div class="todo-description">
                                        📌 <em><?php echo htmlspecialchars($todo['notes']); ?></em>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if ($preferences['show_metadata']): ?>
                                    <div class="todo-meta">
                                        <?php if ($preferences['show_categories'] && $todo['category']): ?>
                                            <span>
                                                <i class="fas fa-folder"></i>
                                                <?php echo htmlspecialchars($todo['category']); ?>
                                            </span>
                                        <?php endif; ?>
                                        
                                        <?php if ($todo['due_date']): ?>
                                            <span>
                                                <i class="fas fa-calendar-day"></i>
                                                <?php echo date('M j, Y', strtotime($todo['due_date'])); ?>
                                            </span>
                                        <?php endif; ?>
                                        
                                        <?php if ($todo['is_future']): ?>
                                            <span>
                                                <i class="fas fa-rocket"></i> Future Plan
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </main>
        </div>
    </div>

    <!-- Add/Edit Modal -->
    <div class="modal" id="taskModal">
        <div class="modal-content">
            <h2 id="modalTitle">✨ Add New Task</h2>
            
            <form method="POST" id="taskForm">
                <input type="hidden" name="action" id="formAction" value="add">
                <input type="hidden" name="id" id="taskId" value="">
                
                <div class="form-group">
                    <label>📋 Task Title *</label>
                    <input type="text" name="task" id="taskTitle" placeholder="Enter task title..." required>
                </div>
                
                <div class="form-group">
                    <label>📝 Description</label>
                    <textarea name="description" id="taskDescription" rows="3" placeholder="Add a description..."></textarea>
                </div>
                
                <div class="form-group">
                    <label>🚩 Priority</label>
                    <select name="priority" id="taskPriority">
                        <option value="low">🟢 Low</option>
                        <option value="medium" selected>🟠 Medium</option>
                        <option value="high">🔴 High</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>📁 Category</label>
                    <select name="category" id="taskCategory">
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat['name']); ?>">
                                <?php echo htmlspecialchars($cat['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>📅 Due Date</label>
                    <input type="date" name="due_date" id="taskDueDate">
                </div>
                
                <div class="form-group">
                    <label>📌 Notes</label>
                    <textarea name="notes" id="taskNotes" rows="2" placeholder="Additional notes or reminders..."></textarea>
                </div>
                
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="is_future" id="taskIsFuture">
                        🔮 Mark as Future Plan
                    </label>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeModal()">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Save Task
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="script.js"></script>
    <script src="layout-controls.js"></script>
</body>
</html>