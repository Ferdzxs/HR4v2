<?php
// HR Manager Settings Page
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../shared/database_helper.php';
include_once __DIR__ . '/../../shared/table_helper.php';
include_once __DIR__ . '/../../routing/rbac.php';

$activeId = 'settings';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper and table helper
$dbHelper = new DatabaseHelper();
$tableHelper = new TableHelper($dbHelper);

// Handle CRUD operations
$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_user') {
        try {
            $username = $_POST['username'] ?? '';
            $password = $_POST['password'] ?? '';
            $roleId = intval($_POST['role_id'] ?? 0);
            $employeeId = intval($_POST['employee_id'] ?? 0);

            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

            $dbHelper->query("
                INSERT INTO users (username, password, role_id, employee_id) 
                VALUES (?, ?, ?, ?)
            ", [$username, $hashedPassword, $roleId, $employeeId]);

            $message = 'User created successfully!';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Error creating user: ' . $e->getMessage();
            $messageType = 'error';
        }
    } elseif ($action === 'update_user') {
        try {
            $userId = intval($_POST['user_id'] ?? 0);
            $username = $_POST['username'] ?? '';
            $roleId = intval($_POST['role_id'] ?? 0);
            $employeeId = intval($_POST['employee_id'] ?? 0);

            $updateQuery = "UPDATE users SET username = ?, role_id = ?, employee_id = ?";
            $params = [$username, $roleId, $employeeId];

            // Update password if provided
            if (!empty($_POST['password'])) {
                $hashedPassword = password_hash($_POST['password'], PASSWORD_DEFAULT);
                $updateQuery .= ", password = ?";
                $params[] = $hashedPassword;
            }

            $updateQuery .= " WHERE id = ?";
            $params[] = $userId;

            $dbHelper->query($updateQuery, $params);

            $message = 'User updated successfully!';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Error updating user: ' . $e->getMessage();
            $messageType = 'error';
        }
    } elseif ($action === 'delete_user') {
        try {
            $userId = intval($_POST['user_id'] ?? 0);
            $dbHelper->query("DELETE FROM users WHERE id = ?", [$userId]);
            $message = 'User deleted successfully!';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Error deleting user: ' . $e->getMessage();
            $messageType = 'error';
        }
    } elseif ($action === 'create_role') {
        try {
            $roleName = $_POST['role_name'] ?? '';
            $description = $_POST['description'] ?? '';

            $dbHelper->query("
                INSERT INTO roles (role_name, description) 
                VALUES (?, ?)
            ", [$roleName, $description]);

            $message = 'Role created successfully!';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Error creating role: ' . $e->getMessage();
            $messageType = 'error';
        }
    } elseif ($action === 'update_role') {
        try {
            $roleId = intval($_POST['role_id'] ?? 0);
            $roleName = $_POST['role_name'] ?? '';
            $description = $_POST['description'] ?? '';

            $dbHelper->query("
                UPDATE roles 
                SET role_name = ?, description = ?
                WHERE id = ?
            ", [$roleName, $description, $roleId]);

            $message = 'Role updated successfully!';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Error updating role: ' . $e->getMessage();
            $messageType = 'error';
        }
    } elseif ($action === 'delete_role') {
        try {
            $roleId = intval($_POST['role_id'] ?? 0);
            $dbHelper->query("DELETE FROM roles WHERE id = ?", [$roleId]);
            $message = 'Role deleted successfully!';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Error deleting role: ' . $e->getMessage();
            $messageType = 'error';
        }
    }
}

// Get users and roles data
$users = $dbHelper->fetchAll("
    SELECT 
        u.id, u.username, u.created_at,
        r.role_name,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name
    FROM users u
    LEFT JOIN roles r ON u.role_id = r.id
    LEFT JOIN employees e ON u.employee_id = e.id
    ORDER BY u.username
");

$roles = $dbHelper->fetchAll("SELECT * FROM roles ORDER BY role_name");
$departments = $dbHelper->fetchAll("SELECT * FROM departments ORDER BY department_name");

// Get all employees for user management
$allEmployees = $dbHelper->getEmployees(1000);

// Get system statistics
$systemStats = $dbHelper->getSystemStats();

// Calculate stats
$totalUsers = count($users);
$activeUsers = $systemStats['active_sessions'] ?? 0;
$totalRoles = count($roles);
$totalDepartments = count($departments);

// Get recent audit logs
$recentLogs = $dbHelper->getAuditLogs(10);

// Get user sessions
$activeSessions = $dbHelper->getUserSessions();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Settings</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/HR4_COMPEN&INTELLI/shared/styles.css">
    <style>
        .virtual-scroll-container {
            max-height: 60vh;
            overflow-y: auto;
        }

        .sticky-header {
            position: sticky;
            top: 0;
            z-index: 10;
            background: hsl(var(--card));
        }

        .compact-table {
            font-size: 0.875rem;
        }

        .compact-table th,
        .compact-table td {
            padding: 0.5rem 0.75rem;
        }

        @media (max-width: 768px) {
            .virtual-scroll-container {
                max-height: 50vh;
            }

            .compact-table {
                font-size: 0.75rem;
            }

            .compact-table th,
            .compact-table td {
                padding: 0.375rem 0.5rem;
            }
        }
    </style>
</head>

<body>
    <div id="app" class="h-screen">
        <div class="h-full flex flex-col">
            <?php echo renderHeader($user, $sidebarCollapsed); ?>
            <div
                class="flex-1 grid <?php echo $sidebarCollapsed ? 'lg:grid-cols-[72px_1fr]' : 'lg:grid-cols-[260px_1fr]'; ?>">
                <?php echo renderSidebar($sidebarItems, $activeId, $sidebarCollapsed); ?>
                <main class="overflow-y-auto">

                    <section class="p-4 lg:p-6">
                        <div class="mb-6">
                            <h1 class="text-2xl font-bold text-slate-900 dark:text-slate-100">Settings</h1>
                            <p class="text-sm text-slate-500 mt-1">Manage users, roles, permissions, and system
                                configuration</p>
                        </div>

                        <!-- Message Display -->
                        <?php if ($message): ?>
                            <div
                                class="mb-6 rounded-lg border border-[hsl(var(--border))] p-4 <?php echo $messageType === 'success' ? 'bg-green-50 dark:bg-green-900/20 border-green-200 dark:border-green-800' : 'bg-red-50 dark:bg-red-900/20 border-red-200 dark:border-red-800'; ?>">
                                <div class="flex items-center gap-2">
                                    <svg class="w-5 h-5 <?php echo $messageType === 'success' ? 'text-green-600 dark:text-green-400' : 'text-red-600 dark:text-red-400'; ?>"
                                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <?php if ($messageType === 'success'): ?>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M5 13l4 4L19 7"></path>
                                        <?php else: ?>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M6 18L18 6M6 6l12 12"></path>
                                        <?php endif; ?>
                                    </svg>
                                    <span
                                        class="text-sm font-medium <?php echo $messageType === 'success' ? 'text-green-800 dark:text-green-200' : 'text-red-800 dark:text-red-200'; ?>">
                                        <?php echo htmlspecialchars($message); ?>
                                    </span>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- System Statistics -->
                        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-3 hover:shadow-md transition-shadow">
                                <div class="flex items-center justify-between">
                                    <div class="min-w-0 flex-1">
                                        <div class="text-xs text-slate-500 mb-1">Total Users</div>
                                        <div class="text-lg font-semibold truncate"><?php echo $totalUsers; ?></div>
                                        <div class="text-xs text-green-600"><?php echo $activeUsers; ?> active</div>
                                    </div>
                                    <div
                                        class="w-8 h-8 bg-blue-100 dark:bg-blue-900/20 rounded-lg flex items-center justify-center flex-shrink-0">
                                        <svg class="w-4 h-4 text-blue-600 dark:text-blue-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-3 hover:shadow-md transition-shadow">
                                <div class="flex items-center justify-between">
                                    <div class="min-w-0 flex-1">
                                        <div class="text-xs text-slate-500 mb-1">Active Sessions</div>
                                        <div class="text-lg font-semibold truncate">
                                            <?php echo $systemStats['active_sessions']; ?>
                                        </div>
                                        <div class="text-xs text-slate-500">Online</div>
                                    </div>
                                    <div
                                        class="w-8 h-8 bg-green-100 dark:bg-green-900/20 rounded-lg flex items-center justify-center flex-shrink-0">
                                        <svg class="w-4 h-4 text-green-600 dark:text-green-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-3 hover:shadow-md transition-shadow">
                                <div class="flex items-center justify-between">
                                    <div class="min-w-0 flex-1">
                                        <div class="text-xs text-slate-500 mb-1">Documents</div>
                                        <div class="text-lg font-semibold truncate">
                                            <?php echo $systemStats['total_documents']; ?>
                                        </div>
                                        <div class="text-xs text-slate-500">
                                            <?php echo (int) ($systemStats['recent_documents'] ?? 0); ?> recent
                                        </div>
                                    </div>
                                    <div
                                        class="w-8 h-8 bg-purple-100 dark:bg-purple-900/20 rounded-lg flex items-center justify-center flex-shrink-0">
                                        <svg class="w-4 h-4 text-purple-600 dark:text-purple-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-3 hover:shadow-md transition-shadow">
                                <div class="flex items-center justify-between">
                                    <div class="min-w-0 flex-1">
                                        <div class="text-xs text-slate-500 mb-1">Active Loans</div>
                                        <div class="text-lg font-semibold truncate">
                                            <?php echo $systemStats['total_loans']; ?>
                                        </div>
                                        <div class="text-xs text-slate-500">
                                            ₱<?php echo number_format($systemStats['total_loan_amount'], 0); ?></div>
                                    </div>
                                    <div
                                        class="w-8 h-8 bg-orange-100 dark:bg-orange-900/20 rounded-lg flex items-center justify-center flex-shrink-0">
                                        <svg class="w-4 h-4 text-orange-600 dark:text-orange-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Tab Navigation -->
                        <div class="border-b border-[hsl(var(--border))] mb-6">
                            <nav class="-mb-px flex flex-wrap gap-2 sm:gap-4 lg:gap-8">
                                <button onclick="switchTab('overview')" id="tab-overview"
                                    class="tab-button py-2 px-2 sm:px-4 border-b-2 font-medium text-xs sm:text-sm border-blue-500 text-blue-600 dark:text-blue-400 whitespace-nowrap">
                                    <div class="flex items-center gap-1 sm:gap-2">
                                        <svg class="w-3 h-3 sm:w-4 sm:h-4" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z">
                                            </path>
                                        </svg>
                                        <span class="hidden sm:inline">Overview</span>
                                        <span class="sm:hidden">Overview</span>
                                    </div>
                                </button>
                                <button onclick="switchTab('users')" id="tab-users"
                                    class="tab-button py-2 px-2 sm:px-4 border-b-2 font-medium text-xs sm:text-sm border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 dark:text-slate-400 dark:hover:text-slate-300 whitespace-nowrap">
                                    <div class="flex items-center gap-1 sm:gap-2">
                                        <svg class="w-3 h-3 sm:w-4 sm:h-4" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z">
                                            </path>
                                        </svg>
                                        <span class="hidden sm:inline">Users (<?php echo count($users); ?>)</span>
                                        <span class="sm:hidden">Users</span>
                                        <span
                                            class="sm:hidden text-xs bg-slate-100 dark:bg-slate-700 px-1 rounded"><?php echo count($users); ?></span>
                                    </div>
                                </button>
                                <button onclick="switchTab('roles')" id="tab-roles"
                                    class="tab-button py-2 px-2 sm:px-4 border-b-2 font-medium text-xs sm:text-sm border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 dark:text-slate-400 dark:hover:text-slate-300 whitespace-nowrap">
                                    <div class="flex items-center gap-1 sm:gap-2">
                                        <svg class="w-3 h-3 sm:w-4 sm:h-4" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z">
                                            </path>
                                        </svg>
                                        <span class="hidden sm:inline">Roles (<?php echo count($roles); ?>)</span>
                                        <span class="sm:hidden">Roles</span>
                                        <span
                                            class="sm:hidden text-xs bg-slate-100 dark:bg-slate-700 px-1 rounded"><?php echo count($roles); ?></span>
                                    </div>
                                </button>
                                <button onclick="switchTab('activity')" id="tab-activity"
                                    class="tab-button py-2 px-2 sm:px-4 border-b-2 font-medium text-xs sm:text-sm border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 dark:text-slate-400 dark:hover:text-slate-300 whitespace-nowrap">
                                    <div class="flex items-center gap-1 sm:gap-2">
                                        <svg class="w-3 h-3 sm:w-4 sm:h-4" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 5H7a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2">
                                            </path>
                                        </svg>
                                        <span class="hidden sm:inline">Activity</span>
                                        <span class="sm:hidden">Activity</span>
                                    </div>
                                </button>
                            </nav>
                        </div>

                        <!-- Tab Content -->
                        <div class="tab-content">
                            <!-- Overview Tab -->
                            <div id="content-overview" class="tab-panel">
                                <!-- System Configuration -->
                                <div class="grid lg:grid-cols-2 gap-6 mb-6">
                                    <div
                                        class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] text-[hsl(var(--card-foreground))] shadow-sm">
                                        <div class="p-4 border-b border-[hsl(var(--border))] font-semibold">Roles &
                                            Permissions
                                        </div>
                                        <div class="p-4">
                                            <div class="space-y-3">
                                                <?php foreach ($roles as $role): ?>
                                                    <div
                                                        class="flex items-center justify-between p-3 rounded-lg border border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))] transition-colors">
                                                        <div>
                                                            <div class="font-medium text-slate-900 dark:text-slate-100">
                                                                <?php echo htmlspecialchars($role['role_name']); ?>
                                                            </div>
                                                            <div class="text-xs text-slate-500">
                                                                <?php echo count(array_filter($users, function ($u) use ($role) {
                                                                    return $u['role_name'] === $role['role_name'];
                                                                })); ?>
                                                                users
                                                            </div>
                                                        </div>
                                                        <button
                                                            class="p-1 text-slate-400 hover:text-blue-600 transition-colors"
                                                            title="Edit Role">
                                                            <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                                viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2"
                                                                    d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z">
                                                                </path>
                                                            </svg>
                                                        </button>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </div>

                                    <div
                                        class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] text-[hsl(var(--card-foreground))] shadow-sm">
                                        <div class="p-4 border-b border-[hsl(var(--border))] font-semibold">Recent
                                            Activity
                                        </div>
                                        <div class="p-4">
                                            <?php if (empty($recentLogs)): ?>
                                                <div class="text-sm text-slate-500">No recent activity</div>
                                            <?php else: ?>
                                                <div class="space-y-3">
                                                    <?php foreach (array_slice($recentLogs, 0, 5) as $log): ?>
                                                        <div class="flex items-start gap-3">
                                                            <div class="w-2 h-2 bg-blue-500 rounded-full mt-2 flex-shrink-0">
                                                            </div>
                                                            <div class="flex-1 min-w-0">
                                                                <div class="text-sm text-slate-900 dark:text-slate-100">
                                                                    <?php echo htmlspecialchars($log['action_type']); ?> on
                                                                    <?php echo htmlspecialchars($log['table_affected']); ?>
                                                                </div>
                                                                <div class="text-xs text-slate-500">
                                                                    by
                                                                    <?php echo htmlspecialchars($log['username'] ?? 'System'); ?>
                                                                    •
                                                                    <?php echo date('M j, Y g:i A', strtotime($log['timestamp'])); ?>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Users Tab -->
                            <div id="content-users" class="tab-panel hidden">
                                <!-- User Management -->
                                <div class="rounded-lg border border-[hsl(var(--border))] overflow-hidden">
                                    <!-- Header -->
                                    <div
                                        class="sticky-header p-3 sm:p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                        <div class="flex flex-col lg:flex-row gap-3 lg:items-center justify-between">
                                            <div class="flex flex-col sm:flex-row gap-2 sm:items-center">
                                                <h3 class="font-semibold text-base sm:text-lg">User Management</h3>
                                                <div class="flex gap-2">
                                                    <span
                                                        class="px-2 py-1 bg-blue-100 dark:bg-blue-900/20 text-blue-800 dark:text-blue-400 text-xs rounded-full">
                                                        <?php echo count($users); ?> users
                                                    </span>
                                                    <span
                                                        class="px-2 py-1 bg-green-100 dark:bg-green-900/20 text-green-800 dark:text-green-400 text-xs rounded-full">
                                                        <?php echo count($roles); ?> roles
                                                    </span>
                                                </div>
                                            </div>
                                            <div class="flex flex-col sm:flex-row gap-2">
                                                <div class="relative">
                                                    <input type="text" id="userSearch" placeholder="Search users..."
                                                        class="w-full sm:w-64 px-3 py-2 pl-8 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] text-sm focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                                    <svg class="absolute left-2 top-2.5 w-4 h-4 text-slate-400"
                                                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2"
                                                            d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                                    </svg>
                                                </div>
                                                <button onclick="openCreateUserModal()"
                                                    class="bg-[hsl(var(--primary))] text-[hsl(var(--primary-foreground))] px-3 sm:px-4 py-2 rounded-md text-xs sm:text-sm hover:opacity-95 transition-opacity flex items-center gap-1 sm:gap-2">
                                                    <svg class="w-3 h-3 sm:w-4 sm:h-4" fill="none" stroke="currentColor"
                                                        viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2" d="M12 4v16m8-8H4"></path>
                                                    </svg>
                                                    <span class="hidden sm:inline">Add User</span>
                                                    <span class="sm:hidden">Add</span>
                                                </button>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Pagination Controls -->
                                    <div
                                        class="sticky-header px-3 sm:px-4 py-2 border-b border-[hsl(var(--border))] bg-[hsl(var(--muted))]">
                                        <div class="flex flex-col sm:flex-row gap-2 sm:items-center justify-between">
                                            <div class="text-xs sm:text-sm text-slate-600 dark:text-slate-400">
                                                Showing <span id="showingStart">1</span> to <span
                                                    id="showingEnd">10</span> of
                                                <span id="totalRecords"><?php echo count($users); ?></span> users
                                            </div>
                                            <div class="flex items-center gap-2">
                                                <select id="pageSize"
                                                    class="px-2 py-1 border border-[hsl(var(--border))] rounded text-xs sm:text-sm bg-[hsl(var(--background))] text-[hsl(var(--foreground))]">
                                                    <option value="10">10 per page</option>
                                                    <option value="25">25 per page</option>
                                                    <option value="50">50 per page</option>
                                                    <option value="100">100 per page</option>
                                                </select>
                                                <div class="flex items-center gap-1">
                                                    <button id="prevPage"
                                                        class="p-1 text-slate-400 hover:text-slate-600 disabled:opacity-50"
                                                        disabled>
                                                        <svg class="w-3 h-3 sm:w-4 sm:h-4" fill="none"
                                                            stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                stroke-width="2" d="M15 19l-7-7 7-7"></path>
                                                        </svg>
                                                    </button>
                                                    <span id="currentPage" class="px-2 py-1 text-xs sm:text-sm">1</span>
                                                    <button id="nextPage"
                                                        class="p-1 text-slate-400 hover:text-slate-600 disabled:opacity-50">
                                                        <svg class="w-3 h-3 sm:w-4 sm:h-4" fill="none"
                                                            stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                stroke-width="2" d="M9 5l7 7-7 7"></path>
                                                        </svg>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Virtual Scroll Container -->
                                    <div class="virtual-scroll-container">
                                        <table class="min-w-full compact-table" id="usersTable">
                                            <thead class="sticky-header bg-[hsl(var(--secondary))]">
                                                <tr>
                                                    <th
                                                        class="text-left px-2 sm:px-4 py-2 font-semibold text-slate-700 dark:text-slate-300">
                                                        <button
                                                            class="flex items-center gap-1 hover:text-slate-900 dark:hover:text-slate-100"
                                                            onclick="sortTable('username')">
                                                            <span class="hidden sm:inline">User</span>
                                                            <span class="sm:hidden">U</span>
                                                            <svg class="w-3 h-3" fill="none" stroke="currentColor"
                                                                viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2"
                                                                    d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4">
                                                                </path>
                                                            </svg>
                                                        </button>
                                                    </th>
                                                    <th
                                                        class="text-left px-2 sm:px-4 py-2 font-semibold text-slate-700 dark:text-slate-300">
                                                        <button
                                                            class="flex items-center gap-1 hover:text-slate-900 dark:hover:text-slate-100"
                                                            onclick="sortTable('role')">
                                                            <span class="hidden sm:inline">Role</span>
                                                            <span class="sm:hidden">R</span>
                                                            <svg class="w-3 h-3" fill="none" stroke="currentColor"
                                                                viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2"
                                                                    d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4">
                                                                </path>
                                                            </svg>
                                                        </button>
                                                    </th>
                                                    <th
                                                        class="text-left px-2 sm:px-4 py-2 font-semibold text-slate-700 dark:text-slate-300 hidden sm:table-cell">
                                                        <button
                                                            class="flex items-center gap-1 hover:text-slate-900 dark:hover:text-slate-100"
                                                            onclick="sortTable('employee')">
                                                            Employee
                                                            <svg class="w-3 h-3" fill="none" stroke="currentColor"
                                                                viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2"
                                                                    d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4">
                                                                </path>
                                                            </svg>
                                                        </button>
                                                    </th>
                                                    <th
                                                        class="text-left px-2 sm:px-4 py-2 font-semibold text-slate-700 dark:text-slate-300 hidden lg:table-cell">
                                                        <button
                                                            class="flex items-center gap-1 hover:text-slate-900 dark:hover:text-slate-100"
                                                            onclick="sortTable('created')">
                                                            Created
                                                            <svg class="w-3 h-3" fill="none" stroke="currentColor"
                                                                viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2"
                                                                    d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4">
                                                                </path>
                                                            </svg>
                                                        </button>
                                                    </th>
                                                    <th
                                                        class="text-left px-2 sm:px-4 py-2 font-semibold text-slate-700 dark:text-slate-300">
                                                        Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody id="usersTableBody">
                                                <?php if (empty($users)): ?>
                                                    <tr>
                                                        <td class="px-4 py-8 text-center text-slate-500" colspan="5">
                                                            <div class="text-center py-8">
                                                                <svg class="w-12 h-12 text-slate-300 dark:text-slate-600 mx-auto mb-4"
                                                                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                                        stroke-width="2"
                                                                        d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z">
                                                                    </path>
                                                                </svg>
                                                                <div
                                                                    class="text-sm font-medium text-slate-600 dark:text-slate-400">
                                                                    No users found</div>
                                                                <div class="text-xs text-slate-500 mt-1">Add users to get
                                                                    started</div>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                <?php else: ?>
                                                    <?php foreach ($users as $index => $user): ?>
                                                        <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))] transition-colors user-row"
                                                            data-username="<?php echo strtolower(htmlspecialchars($user['username'])); ?>"
                                                            data-role="<?php echo strtolower(htmlspecialchars($user['role_name'] ?? '')); ?>"
                                                            data-employee="<?php echo strtolower(htmlspecialchars($user['employee_name'] ?? '')); ?>"
                                                            data-created="<?php echo date('Y-m-d', strtotime($user['created_at'])); ?>"
                                                            style="display: <?php echo $index < 10 ? 'table-row' : 'none'; ?>">
                                                            <td class="px-2 sm:px-4 py-2">
                                                                <div class="flex items-center gap-2">
                                                                    <div
                                                                        class="w-6 h-6 sm:w-8 sm:h-8 bg-gradient-to-br from-blue-500 to-blue-600 rounded-full flex items-center justify-center flex-shrink-0">
                                                                        <span class="text-xs font-semibold text-white">
                                                                            <?php echo strtoupper(substr($user['username'], 0, 2)); ?>
                                                                        </span>
                                                                    </div>
                                                                    <div class="min-w-0 flex-1">
                                                                        <div
                                                                            class="font-medium text-slate-900 dark:text-slate-100 truncate">
                                                                            <?php echo htmlspecialchars($user['username']); ?>
                                                                        </div>
                                                                        <div class="text-xs text-slate-500 hidden sm:block">
                                                                            ID: <?php echo $user['id']; ?>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </td>
                                                            <td class="px-2 sm:px-4 py-2">
                                                                <span
                                                                    class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-blue-100 dark:bg-blue-900/20 text-blue-800 dark:text-blue-400">
                                                                    <?php echo htmlspecialchars($user['role_name'] ?? 'No Role'); ?>
                                                                </span>
                                                            </td>
                                                            <td
                                                                class="px-2 sm:px-4 py-2 text-slate-600 dark:text-slate-300 hidden sm:table-cell">
                                                                <div class="truncate max-w-32">
                                                                    <?php echo htmlspecialchars($user['employee_name'] ?? 'No Employee'); ?>
                                                                </div>
                                                            </td>
                                                            <td
                                                                class="px-2 sm:px-4 py-2 text-slate-600 dark:text-slate-300 hidden lg:table-cell">
                                                                <?php echo date('M j, Y', strtotime($user['created_at'])); ?>
                                                            </td>
                                                            <td class="px-2 sm:px-4 py-2">
                                                                <div class="flex items-center gap-1">
                                                                    <button
                                                                        onclick="openEditUserModal(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['username']); ?>', '<?php echo $user['role_name'] ?? ''; ?>', '<?php echo $user['employee_name'] ?? ''; ?>')"
                                                                        class="p-1 text-slate-400 hover:text-blue-600 hover:bg-blue-50 dark:hover:bg-blue-900/20 rounded transition-colors"
                                                                        title="Edit User">
                                                                        <svg class="w-3 h-3 sm:w-4 sm:h-4" fill="none"
                                                                            stroke="currentColor" viewBox="0 0 24 24">
                                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                                stroke-width="2"
                                                                                d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z">
                                                                            </path>
                                                                        </svg>
                                                                    </button>
                                                                    <button
                                                                        onclick="openDeleteUserModal(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['username']); ?>')"
                                                                        class="p-1 text-slate-400 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20 rounded transition-colors"
                                                                        title="Delete User">
                                                                        <svg class="w-3 h-3 sm:w-4 sm:h-4" fill="none"
                                                                            stroke="currentColor" viewBox="0 0 24 24">
                                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                                stroke-width="2"
                                                                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                                                            </path>
                                                                        </svg>
                                                                    </button>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                            <!-- Roles Tab -->
                            <div id="content-roles" class="tab-panel hidden">
                                <!-- Roles Management -->
                                <div class="rounded-lg border border-[hsl(var(--border))] overflow-hidden">
                                    <!-- Header -->
                                    <div
                                        class="sticky-header p-3 sm:p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                        <div class="flex flex-col lg:flex-row gap-3 lg:items-center justify-between">
                                            <div class="flex flex-col sm:flex-row gap-2 sm:items-center">
                                                <h3 class="font-semibold text-base sm:text-lg">Roles Management</h3>
                                                <span
                                                    class="px-2 py-1 bg-green-100 dark:bg-green-900/20 text-green-800 dark:text-green-400 text-xs rounded-full">
                                                    <?php echo count($roles); ?> roles
                                                </span>
                                            </div>
                                            <button onclick="openCreateRoleModal()"
                                                class="bg-[hsl(var(--primary))] text-[hsl(var(--primary-foreground))] px-3 sm:px-4 py-2 rounded-md text-xs sm:text-sm hover:opacity-95 transition-opacity flex items-center gap-1 sm:gap-2">
                                                <svg class="w-3 h-3 sm:w-4 sm:h-4" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2" d="M12 4v16m8-8H4"></path>
                                                </svg>
                                                <span class="hidden sm:inline">Add Role</span>
                                                <span class="sm:hidden">Add</span>
                                            </button>
                                        </div>
                                    </div>

                                    <!-- Virtual Scroll Container -->
                                    <div class="virtual-scroll-container">
                                        <table class="min-w-full compact-table">
                                            <thead class="sticky-header bg-[hsl(var(--secondary))]">
                                                <tr>
                                                    <th
                                                        class="text-left px-2 sm:px-4 py-2 font-semibold text-slate-700 dark:text-slate-300">
                                                        Role Name
                                                    </th>
                                                    <th
                                                        class="text-left px-2 sm:px-4 py-2 font-semibold text-slate-700 dark:text-slate-300 hidden sm:table-cell">
                                                        Description
                                                    </th>
                                                    <th
                                                        class="text-left px-2 sm:px-4 py-2 font-semibold text-slate-700 dark:text-slate-300">
                                                        Users
                                                    </th>
                                                    <th
                                                        class="text-left px-2 sm:px-4 py-2 font-semibold text-slate-700 dark:text-slate-300">
                                                        Actions
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($roles as $role): ?>
                                                    <tr
                                                        class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))] transition-colors">
                                                        <td class="px-2 sm:px-4 py-2">
                                                            <div class="flex items-center gap-2">
                                                                <div
                                                                    class="w-6 h-6 sm:w-8 sm:h-8 bg-gradient-to-br from-green-500 to-green-600 rounded-full flex items-center justify-center flex-shrink-0">
                                                                    <span class="text-xs font-semibold text-white">
                                                                        <?php echo strtoupper(substr($role['role_name'], 0, 2)); ?>
                                                                    </span>
                                                                </div>
                                                                <div class="min-w-0 flex-1">
                                                                    <div
                                                                        class="font-medium text-slate-900 dark:text-slate-100 truncate">
                                                                        <?php echo htmlspecialchars($role['role_name']); ?>
                                                                    </div>
                                                                    <div class="text-xs text-slate-500 hidden sm:block">
                                                                        ID: <?php echo $role['id']; ?>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </td>
                                                        <td
                                                            class="px-2 sm:px-4 py-2 text-slate-600 dark:text-slate-300 hidden sm:table-cell">
                                                            <div class="truncate max-w-48">
                                                                <?php echo htmlspecialchars($role['description'] ?? 'No description'); ?>
                                                            </div>
                                                        </td>
                                                        <td class="px-2 sm:px-4 py-2">
                                                            <span
                                                                class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-blue-100 dark:bg-blue-900/20 text-blue-800 dark:text-blue-400">
                                                                <?php
                                                                $userCount = count(array_filter($users, function ($u) use ($role) {
                                                                    return $u['role_name'] === $role['role_name'];
                                                                }));
                                                                echo $userCount . ' user' . ($userCount !== 1 ? 's' : '');
                                                                ?>
                                                            </span>
                                                        </td>
                                                        <td class="px-2 sm:px-4 py-2">
                                                            <div class="flex items-center gap-1">
                                                                <button
                                                                    onclick="openEditRoleModal(<?php echo $role['id']; ?>, '<?php echo htmlspecialchars($role['role_name']); ?>', '<?php echo htmlspecialchars($role['description'] ?? ''); ?>')"
                                                                    class="p-1 text-slate-400 hover:text-green-600 hover:bg-green-50 dark:hover:bg-green-900/20 rounded transition-colors"
                                                                    title="Edit Role">
                                                                    <svg class="w-3 h-3 sm:w-4 sm:h-4" fill="none"
                                                                        stroke="currentColor" viewBox="0 0 24 24">
                                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                                            stroke-width="2"
                                                                            d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z">
                                                                        </path>
                                                                    </svg>
                                                                </button>
                                                                <button
                                                                    onclick="openDeleteRoleModal(<?php echo $role['id']; ?>, '<?php echo htmlspecialchars($role['role_name']); ?>')"
                                                                    class="p-1 text-slate-400 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20 rounded transition-colors"
                                                                    title="Delete Role">
                                                                    <svg class="w-3 h-3 sm:w-4 sm:h-4" fill="none"
                                                                        stroke="currentColor" viewBox="0 0 24 24">
                                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                                            stroke-width="2"
                                                                            d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                                                        </path>
                                                                    </svg>
                                                                </button>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                            <!-- Activity Tab -->
                            <div id="content-activity" class="tab-panel hidden">
                                <div class="grid lg:grid-cols-2 gap-4 lg:gap-6">
                                    <!-- Recent Activity -->
                                    <div
                                        class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] text-[hsl(var(--card-foreground))] shadow-sm">
                                        <div
                                            class="p-3 sm:p-4 border-b border-[hsl(var(--border))] font-semibold text-sm sm:text-base">
                                            Recent Activity
                                        </div>
                                        <div class="p-3 sm:p-4 max-h-80 overflow-y-auto">
                                            <?php if (empty($recentLogs)): ?>
                                                <div class="text-sm text-slate-500 text-center py-4">No recent activity
                                                </div>
                                            <?php else: ?>
                                                <div class="space-y-2 sm:space-y-3">
                                                    <?php foreach (array_slice($recentLogs, 0, 10) as $log): ?>
                                                        <div class="flex items-start gap-2 sm:gap-3">
                                                            <div class="w-2 h-2 bg-blue-500 rounded-full mt-2 flex-shrink-0">
                                                            </div>
                                                            <div class="flex-1 min-w-0">
                                                                <div
                                                                    class="text-xs sm:text-sm text-slate-900 dark:text-slate-100 truncate">
                                                                    <?php echo htmlspecialchars($log['action_type']); ?> on
                                                                    <?php echo htmlspecialchars($log['table_affected']); ?>
                                                                </div>
                                                                <div class="text-xs text-slate-500 truncate">
                                                                    by
                                                                    <?php echo htmlspecialchars($log['username'] ?? 'System'); ?>
                                                                    •
                                                                    <?php echo date('M j, g:i A', strtotime($log['timestamp'])); ?>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <!-- Active Sessions -->
                                    <div
                                        class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] text-[hsl(var(--card-foreground))] shadow-sm">
                                        <div
                                            class="p-3 sm:p-4 border-b border-[hsl(var(--border))] font-semibold text-sm sm:text-base">
                                            Active Sessions
                                        </div>
                                        <div class="p-3 sm:p-4 max-h-80 overflow-y-auto">
                                            <?php if (empty($activeSessions)): ?>
                                                <div class="text-sm text-slate-500 text-center py-4">No active sessions
                                                </div>
                                            <?php else: ?>
                                                <div class="space-y-2 sm:space-y-3">
                                                    <?php foreach (array_slice($activeSessions, 0, 10) as $session): ?>
                                                        <div class="flex items-center justify-between">
                                                            <div class="flex items-center gap-2 sm:gap-3 min-w-0 flex-1">
                                                                <div class="w-2 h-2 bg-green-500 rounded-full flex-shrink-0">
                                                                </div>
                                                                <div class="min-w-0 flex-1">
                                                                    <div
                                                                        class="text-xs sm:text-sm font-medium text-slate-900 dark:text-slate-100 truncate">
                                                                        <?php echo htmlspecialchars($session['username'] ?? 'Unknown'); ?>
                                                                    </div>
                                                                    <div class="text-xs text-slate-500 truncate">
                                                                        Last seen:
                                                                        <?php echo date('M j, g:i A', strtotime($session['last_activity'] ?? 'now')); ?>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <span
                                                                class="text-xs text-green-600 dark:text-green-400 flex-shrink-0 ml-2">Online</span>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>

                </main>
            </div>
        </div>
    </div>

    <!-- Create User Modal -->
    <div id="createUserModal"
        class="fixed inset-0 bg-black bg-opacity-50 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-[hsl(var(--card))] rounded-lg shadow-xl max-w-md w-full">
            <div class="p-6 border-b border-[hsl(var(--border))]">
                <div class="flex items-center justify-between">
                    <h3 class="text-lg font-semibold">Add User</h3>
                    <button onclick="closeCreateUserModal()"
                        class="text-slate-400 hover:text-slate-600 transition-colors">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>
            </div>
            <form method="POST" class="p-6 space-y-4">
                <input type="hidden" name="action" value="create_user">

                <div>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Username *</label>
                    <input type="text" name="username" required
                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Password *</label>
                    <input type="password" name="password" required
                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Role *</label>
                    <select name="role_id" required
                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                        <option value="">Select Role</option>
                        <?php foreach ($roles as $role): ?>
                            <option value="<?php echo $role['id']; ?>"><?php echo htmlspecialchars($role['role_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Employee</label>
                    <select name="employee_id"
                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                        <option value="">Select Employee (Optional)</option>
                        <?php foreach ($allEmployees as $employee): ?>
                            <option value="<?php echo $employee['id']; ?>">
                                <?php echo htmlspecialchars($employee['first_name'] . ' ' . $employee['last_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="flex justify-end gap-3 pt-4">
                    <button type="button" onclick="closeCreateUserModal()"
                        class="px-4 py-2 border border-[hsl(var(--border))] text-[hsl(var(--foreground))] rounded-md hover:bg-[hsl(var(--accent))] transition-colors">
                        Cancel
                    </button>
                    <button type="submit"
                        class="px-4 py-2 bg-[hsl(var(--primary))] text-[hsl(var(--primary-foreground))] rounded-md hover:opacity-95 transition-opacity">
                        Create User
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit User Modal -->
    <div id="editUserModal"
        class="fixed inset-0 bg-black bg-opacity-50 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-[hsl(var(--card))] rounded-lg shadow-xl max-w-md w-full">
            <div class="p-6 border-b border-[hsl(var(--border))]">
                <div class="flex items-center justify-between">
                    <h3 class="text-lg font-semibold">Edit User</h3>
                    <button onclick="closeEditUserModal()"
                        class="text-slate-400 hover:text-slate-600 transition-colors">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>
            </div>
            <form method="POST" class="p-6 space-y-4">
                <input type="hidden" name="action" value="update_user">
                <input type="hidden" name="user_id" id="edit_user_id">

                <div>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Username *</label>
                    <input type="text" name="username" id="edit_username" required
                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">New
                        Password</label>
                    <input type="password" name="password" placeholder="Leave blank to keep current password"
                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Role *</label>
                    <select name="role_id" id="edit_role_id" required
                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                        <option value="">Select Role</option>
                        <?php foreach ($roles as $role): ?>
                            <option value="<?php echo $role['id']; ?>"><?php echo htmlspecialchars($role['role_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Employee</label>
                    <select name="employee_id" id="edit_employee_id"
                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                        <option value="">Select Employee (Optional)</option>
                        <?php foreach ($allEmployees as $employee): ?>
                            <option value="<?php echo $employee['id']; ?>">
                                <?php echo htmlspecialchars($employee['first_name'] . ' ' . $employee['last_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="flex justify-end gap-3 pt-4">
                    <button type="button" onclick="closeEditUserModal()"
                        class="px-4 py-2 border border-[hsl(var(--border))] text-[hsl(var(--foreground))] rounded-md hover:bg-[hsl(var(--accent))] transition-colors">
                        Cancel
                    </button>
                    <button type="submit"
                        class="px-4 py-2 bg-[hsl(var(--primary))] text-[hsl(var(--primary-foreground))] rounded-md hover:opacity-95 transition-opacity">
                        Update User
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Delete User Confirmation Modal -->
    <div id="deleteUserModal"
        class="fixed inset-0 bg-black bg-opacity-50 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-[hsl(var(--card))] rounded-lg shadow-xl max-w-md w-full">
            <div class="p-6">
                <div class="flex items-center gap-3 mb-4">
                    <div class="w-10 h-10 bg-red-100 dark:bg-red-900/20 rounded-full flex items-center justify-center">
                        <svg class="w-6 h-6 text-red-600 dark:text-red-400" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.732 16.5c-.77.833.192 2.5 1.732 2.5z">
                            </path>
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-lg font-semibold">Confirm Deletion</h3>
                        <p class="text-sm text-slate-500">This action cannot be undone.</p>
                    </div>
                </div>
                <p class="text-sm text-slate-600 dark:text-slate-300 mb-6">
                    Are you sure you want to delete this user? This will permanently remove the user account.
                </p>
                <form method="POST" id="deleteUserForm">
                    <input type="hidden" name="action" value="delete_user">
                    <input type="hidden" name="user_id" id="delete_user_id">
                    <div class="flex justify-end gap-3">
                        <button type="button" onclick="closeDeleteUserModal()"
                            class="px-4 py-2 border border-[hsl(var(--border))] text-[hsl(var(--foreground))] rounded-md hover:bg-[hsl(var(--accent))] transition-colors">
                            Cancel
                        </button>
                        <button type="submit"
                            class="px-4 py-2 bg-red-600 text-white rounded-md hover:bg-red-700 transition-colors">
                            Delete User
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Create Role Modal -->
    <div id="createRoleModal"
        class="fixed inset-0 bg-black bg-opacity-50 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-[hsl(var(--card))] rounded-lg shadow-xl max-w-md w-full">
            <div class="p-6 border-b border-[hsl(var(--border))]">
                <div class="flex items-center justify-between">
                    <h3 class="text-lg font-semibold">Add Role</h3>
                    <button onclick="closeCreateRoleModal()"
                        class="text-slate-400 hover:text-slate-600 transition-colors">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>
            </div>
            <form method="POST" class="p-6 space-y-4">
                <input type="hidden" name="action" value="create_role">

                <div>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Role Name *</label>
                    <input type="text" name="role_name" required
                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Description</label>
                    <textarea name="description" rows="3"
                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]"></textarea>
                </div>

                <div class="flex justify-end gap-3 pt-4">
                    <button type="button" onclick="closeCreateRoleModal()"
                        class="px-4 py-2 border border-[hsl(var(--border))] text-[hsl(var(--foreground))] rounded-md hover:bg-[hsl(var(--accent))] transition-colors">
                        Cancel
                    </button>
                    <button type="submit"
                        class="px-4 py-2 bg-[hsl(var(--primary))] text-[hsl(var(--primary-foreground))] rounded-md hover:opacity-95 transition-opacity">
                        Create Role
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Role Modal -->
    <div id="editRoleModal"
        class="fixed inset-0 bg-black bg-opacity-50 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-[hsl(var(--card))] rounded-lg shadow-xl max-w-md w-full">
            <div class="p-6 border-b border-[hsl(var(--border))]">
                <div class="flex items-center justify-between">
                    <h3 class="text-lg font-semibold">Edit Role</h3>
                    <button onclick="closeEditRoleModal()"
                        class="text-slate-400 hover:text-slate-600 transition-colors">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>
            </div>
            <form method="POST" class="p-6 space-y-4">
                <input type="hidden" name="action" value="update_role">
                <input type="hidden" name="role_id" id="edit_role_id">

                <div>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Role Name *</label>
                    <input type="text" name="role_name" id="edit_role_name" required
                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Description</label>
                    <textarea name="description" id="edit_description" rows="3"
                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]"></textarea>
                </div>

                <div class="flex justify-end gap-3 pt-4">
                    <button type="button" onclick="closeEditRoleModal()"
                        class="px-4 py-2 border border-[hsl(var(--border))] text-[hsl(var(--foreground))] rounded-md hover:bg-[hsl(var(--accent))] transition-colors">
                        Cancel
                    </button>
                    <button type="submit"
                        class="px-4 py-2 bg-[hsl(var(--primary))] text-[hsl(var(--primary-foreground))] rounded-md hover:opacity-95 transition-opacity">
                        Update Role
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Delete Role Confirmation Modal -->
    <div id="deleteRoleModal"
        class="fixed inset-0 bg-black bg-opacity-50 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-[hsl(var(--card))] rounded-lg shadow-xl max-w-md w-full">
            <div class="p-6">
                <div class="flex items-center gap-3 mb-4">
                    <div class="w-10 h-10 bg-red-100 dark:bg-red-900/20 rounded-full flex items-center justify-center">
                        <svg class="w-6 h-6 text-red-600 dark:text-red-400" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.732 16.5c-.77.833.192 2.5 1.732 2.5z">
                            </path>
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-lg font-semibold">Confirm Deletion</h3>
                        <p class="text-sm text-slate-500">This action cannot be undone.</p>
                    </div>
                </div>
                <p class="text-sm text-slate-600 dark:text-slate-300 mb-6">
                    Are you sure you want to delete this role? This will affect all users assigned to this role.
                </p>
                <form method="POST" id="deleteRoleForm">
                    <input type="hidden" name="action" value="delete_role">
                    <input type="hidden" name="role_id" id="delete_role_id">
                    <div class="flex justify-end gap-3">
                        <button type="button" onclick="closeDeleteRoleModal()"
                            class="px-4 py-2 border border-[hsl(var(--border))] text-[hsl(var(--foreground))] rounded-md hover:bg-[hsl(var(--accent))] transition-colors">
                            Cancel
                        </button>
                        <button type="submit"
                            class="px-4 py-2 bg-red-600 text-white rounded-md hover:bg-red-700 transition-colors">
                            Delete Role
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="/HR4_COMPEN&INTELLI/shared/scripts.js"></script>
    <script>
        // User Modal functions
        function openCreateUserModal() {
            document.getElementById('createUserModal').classList.remove('hidden');
        }

        function closeCreateUserModal() {
            document.getElementById('createUserModal').classList.add('hidden');
        }

        function openEditUserModal(userId, username, roleName, employeeName) {
            document.getElementById('edit_user_id').value = userId;
            document.getElementById('edit_username').value = username;

            // Set role selection
            const roleSelect = document.getElementById('edit_role_id');
            for (let option of roleSelect.options) {
                if (option.text === roleName) {
                    option.selected = true;
                    break;
                }
            }

            // Set employee selection
            const employeeSelect = document.getElementById('edit_employee_id');
            for (let option of employeeSelect.options) {
                if (option.text === employeeName) {
                    option.selected = true;
                    break;
                }
            }

            document.getElementById('editUserModal').classList.remove('hidden');
        }

        function closeEditUserModal() {
            document.getElementById('editUserModal').classList.add('hidden');
        }

        function openDeleteUserModal(userId, username) {
            document.getElementById('delete_user_id').value = userId;
            document.getElementById('deleteUserModal').classList.remove('hidden');
        }

        function closeDeleteUserModal() {
            document.getElementById('deleteUserModal').classList.add('hidden');
        }

        // Role Modal functions
        function openCreateRoleModal() {
            document.getElementById('createRoleModal').classList.remove('hidden');
        }

        function closeCreateRoleModal() {
            document.getElementById('createRoleModal').classList.add('hidden');
        }

        function openEditRoleModal(roleId, roleName, description) {
            document.getElementById('edit_role_id').value = roleId;
            document.getElementById('edit_role_name').value = roleName;
            document.getElementById('edit_description').value = description;
            document.getElementById('editRoleModal').classList.remove('hidden');
        }

        function closeEditRoleModal() {
            document.getElementById('editRoleModal').classList.add('hidden');
        }

        function openDeleteRoleModal(roleId, roleName) {
            document.getElementById('delete_role_id').value = roleId;
            document.getElementById('deleteRoleModal').classList.remove('hidden');
        }

        function closeDeleteRoleModal() {
            document.getElementById('deleteRoleModal').classList.add('hidden');
        }

        // Pagination and Search functionality
        let currentPage = 1;
        let pageSize = 10;
        let allUsers = [];
        let filteredUsers = [];
        let sortColumn = '';
        let sortDirection = 'asc';

        // Initialize pagination
        function initializePagination() {
            const userRows = document.querySelectorAll('.user-row');
            allUsers = Array.from(userRows);
            filteredUsers = [...allUsers];
            updatePagination();
        }

        // Update pagination display
        function updatePagination() {
            const totalRecords = filteredUsers.length;
            const totalPages = Math.ceil(totalRecords / pageSize);
            const startIndex = (currentPage - 1) * pageSize;
            const endIndex = Math.min(startIndex + pageSize, totalRecords);

            // Update display
            document.getElementById('showingStart').textContent = totalRecords > 0 ? startIndex + 1 : 0;
            document.getElementById('showingEnd').textContent = endIndex;
            document.getElementById('totalRecords').textContent = totalRecords;
            document.getElementById('currentPage').textContent = currentPage;

            // Update button states
            document.getElementById('prevPage').disabled = currentPage <= 1;
            document.getElementById('nextPage').disabled = currentPage >= totalPages;

            // Show/hide rows
            allUsers.forEach((row, index) => {
                if (filteredUsers.includes(row)) {
                    const filteredIndex = filteredUsers.indexOf(row);
                    row.style.display = (filteredIndex >= startIndex && filteredIndex < endIndex) ? 'table-row' : 'none';
                } else {
                    row.style.display = 'none';
                }
            });
        }

        // Search functionality
        function setupSearch() {
            const searchInput = document.getElementById('userSearch');
            searchInput.addEventListener('input', function () {
                const searchTerm = this.value.toLowerCase();
                filteredUsers = allUsers.filter(row => {
                    const username = row.dataset.username || '';
                    const role = row.dataset.role || '';
                    const employee = row.dataset.employee || '';
                    return username.includes(searchTerm) ||
                        role.includes(searchTerm) ||
                        employee.includes(searchTerm);
                });
                currentPage = 1;
                updatePagination();
            });
        }

        // Sorting functionality
        function sortTable(column) {
            if (sortColumn === column) {
                sortDirection = sortDirection === 'asc' ? 'desc' : 'asc';
            } else {
                sortColumn = column;
                sortDirection = 'asc';
            }

            filteredUsers.sort((a, b) => {
                let aValue, bValue;

                switch (column) {
                    case 'username':
                        aValue = a.dataset.username || '';
                        bValue = b.dataset.username || '';
                        break;
                    case 'role':
                        aValue = a.dataset.role || '';
                        bValue = b.dataset.role || '';
                        break;
                    case 'employee':
                        aValue = a.dataset.employee || '';
                        bValue = b.dataset.employee || '';
                        break;
                    case 'created':
                        aValue = new Date(a.dataset.created || '');
                        bValue = new Date(b.dataset.created || '');
                        break;
                    default:
                        return 0;
                }

                if (aValue < bValue) return sortDirection === 'asc' ? -1 : 1;
                if (aValue > bValue) return sortDirection === 'asc' ? 1 : -1;
                return 0;
            });

            currentPage = 1;
            updatePagination();
        }

        // Page size change
        function setupPageSize() {
            const pageSizeSelect = document.getElementById('pageSize');
            pageSizeSelect.addEventListener('change', function () {
                pageSize = parseInt(this.value);
                currentPage = 1;
                updatePagination();
            });
        }

        // Navigation buttons
        function setupNavigation() {
            document.getElementById('prevPage').addEventListener('click', function () {
                if (currentPage > 1) {
                    currentPage--;
                    updatePagination();
                }
            });

            document.getElementById('nextPage').addEventListener('click', function () {
                const totalPages = Math.ceil(filteredUsers.length / pageSize);
                if (currentPage < totalPages) {
                    currentPage++;
                    updatePagination();
                }
            });
        }

        // Tab functionality
        function switchTab(tabName) {
            // Hide all tab panels
            document.querySelectorAll('.tab-panel').forEach(panel => {
                panel.classList.add('hidden');
            });

            // Remove active state from all tabs
            document.querySelectorAll('.tab-button').forEach(button => {
                button.classList.remove('border-blue-500', 'text-blue-600', 'dark:text-blue-400');
                button.classList.add('border-transparent', 'text-slate-500', 'hover:text-slate-700', 'hover:border-slate-300', 'dark:text-slate-400', 'dark:hover:text-slate-300');
            });

            // Show selected tab panel
            document.getElementById('content-' + tabName).classList.remove('hidden');

            // Add active state to selected tab
            const activeTab = document.getElementById('tab-' + tabName);
            activeTab.classList.remove('border-transparent', 'text-slate-500', 'hover:text-slate-700', 'hover:border-slate-300', 'dark:text-slate-400', 'dark:hover:text-slate-300');
            activeTab.classList.add('border-blue-500', 'text-blue-600', 'dark:text-blue-400');

            // Reinitialize pagination if switching to users tab
            if (tabName === 'users') {
                setTimeout(() => {
                    initializePagination();
                }, 100);
            }
        }

        // Virtual scrolling for better performance
        function setupVirtualScrolling() {
            const containers = document.querySelectorAll('.virtual-scroll-container');
            containers.forEach(container => {
                container.addEventListener('scroll', function () {
                    // Add any virtual scrolling logic here if needed
                    // For now, we're using CSS max-height for simple scrolling
                });
            });
        }

        // Responsive table handling
        function setupResponsiveTables() {
            const tables = document.querySelectorAll('.compact-table');
            tables.forEach(table => {
                // Add horizontal scroll on mobile if needed
                if (table.scrollWidth > table.clientWidth) {
                    table.parentElement.style.overflowX = 'auto';
                }
            });
        }

        // Initialize all functionality
        document.addEventListener('DOMContentLoaded', function () {
            initializePagination();
            setupSearch();
            setupPageSize();
            setupNavigation();
            setupVirtualScrolling();
            setupResponsiveTables();
        });

        // Close modals when clicking outside
        document.addEventListener('click', function (e) {
            if (e.target.classList.contains('fixed')) {
                closeCreateUserModal();
                closeEditUserModal();
                closeDeleteUserModal();
                closeCreateRoleModal();
                closeEditRoleModal();
                closeDeleteRoleModal();
            }
        });
    </script>
</body>

</html>