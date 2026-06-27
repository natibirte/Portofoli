// ============================================
// FLOW PRO - Advanced Todo App JavaScript
// ============================================

// Modal Functions
function openModal(mode, task = null) {
    const modal = document.getElementById('taskModal');
    const form = document.getElementById('taskForm');
    
    modal.classList.add('active');
    document.body.style.overflow = 'hidden';
    
    if (mode === 'add') {
        document.getElementById('modalTitle').textContent = '✨ Add New Task';
        document.getElementById('formAction').value = 'add';
        document.getElementById('taskId').value = '';
        form.reset();
        document.getElementById('taskPriority').value = 'medium';
    } else if (mode === 'edit' && task) {
        document.getElementById('modalTitle').textContent = '✏️ Edit Task';
        document.getElementById('formAction').value = 'update';
        document.getElementById('taskId').value = task.id;
        document.getElementById('taskTitle').value = task.task;
        document.getElementById('taskDescription').value = task.description || '';
        document.getElementById('taskPriority').value = task.priority;
        document.getElementById('taskCategory').value = task.category;
        document.getElementById('taskDueDate').value = task.due_date || '';
        document.getElementById('taskNotes').value = task.notes || '';
        document.getElementById('taskIsFuture').checked = task.is_future == 1;
    }
    
    // Focus on title input
    setTimeout(() => {
        document.getElementById('taskTitle').focus();
    }, 100);
}

function closeModal() {
    const modal = document.getElementById('taskModal');
    modal.classList.remove('active');
    document.body.style.overflow = 'auto';
}

function editTask(taskData) {
    openModal('edit', taskData);
}

// Search Functionality
function searchTasks() {
    const query = document.getElementById('searchInput').value.toLowerCase().trim();
    const cards = document.querySelectorAll('.todo-card');
    let visibleCount = 0;
    
    cards.forEach(card => {
        const searchData = card.getAttribute('data-search');
        if (!query || (searchData && searchData.includes(query))) {
            card.style.display = '';
            card.style.animation = 'fadeInUp 0.5s ease';
            visibleCount++;
        } else {
            card.style.display = 'none';
        }
    });
    
    // Show/hide empty state
    const emptyState = document.querySelector('.empty-state');
    const todoGrid = document.querySelector('.todo-grid');
    
    if (visibleCount === 0 && !emptyState) {
        const emptyDiv = document.createElement('div');
        emptyDiv.className = 'empty-state';
        emptyDiv.innerHTML = '<i class="fas fa-search"></i><p>No tasks match your search</p>';
        todoGrid.appendChild(emptyDiv);
    } else if (visibleCount > 0 && emptyState) {
        emptyState.remove();
    }
}

// Close modal on escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeModal();
    }
});

// Close modal on outside click
document.addEventListener('click', function(e) {
    const modal = document.getElementById('taskModal');
    if (e.target === modal) {
        closeModal();
    }
});

// Form validation
document.getElementById('taskForm').addEventListener('submit', function(e) {
    const title = document.getElementById('taskTitle').value.trim();
    if (!title) {
        e.preventDefault();
        document.getElementById('taskTitle').style.borderColor = '#ef4444';
        document.getElementById('taskTitle').focus();
        setTimeout(() => {
            document.getElementById('taskTitle').style.borderColor = '';
        }, 2000);
    }
});

// Real-time search
document.getElementById('searchInput').addEventListener('input', function() {
    searchTasks();
});

// Animate stats on load
function animateStats() {
    const statValues = document.querySelectorAll('.stat-value');
    statValues.forEach(stat => {
        stat.style.opacity = '0';
        stat.style.transform = 'translateY(10px)';
        stat.style.transition = 'all 0.5s ease';
        
        setTimeout(() => {
            stat.style.opacity = '1';
            stat.style.transform = 'translateY(0)';
        }, 200);
    });
}

// Add task button keyboard shortcut
document.addEventListener('keydown', function(e) {
    if ((e.ctrlKey || e.metaKey) && e.key === 'n') {
        e.preventDefault();
        openModal('add');
    }
});

// Initialize on page load
document.addEventListener('DOMContentLoaded', function() {
    animateStats();
    
    // Add hover effects to stat cards
    const statCards = document.querySelectorAll('.stat-card');
    statCards.forEach(card => {
        card.addEventListener('mouseenter', function() {
            this.style.transform = 'translateY(-5px)';
        });
        card.addEventListener('mouseleave', function() {
            this.style.transform = 'translateY(0)';
        });
    });
});

// Smooth scroll for sidebar links
document.querySelectorAll('.filter-btn, .category-btn').forEach(btn => {
    btn.addEventListener('click', function(e) {
        // Add loading effect
        this.style.opacity = '0.7';
        setTimeout(() => {
            this.style.opacity = '1';
        }, 300);
    });
});

// Confirm before delete
document.querySelectorAll('form .btn-icon.delete').forEach(btn => {
    btn.addEventListener('click', function(e) {
        if (!confirm('Are you sure you want to delete this task?')) {
            e.preventDefault();
        }
    });
});

// Auto-resize textarea
document.querySelectorAll('textarea').forEach(textarea => {
    textarea.addEventListener('input', function() {
        this.style.height = 'auto';
        this.style.height = this.scrollHeight + 'px';
    });
});