<?php
// Department Head - Leave Approvals
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'leave';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Get department head's department ID
$deptHead = $db->fetchOne("
    SELECT d.id as department_id, d.department_name
    FROM departments d 
    WHERE d.department_head_id = ?
", [$user['employee_id']]);

if (!$deptHead) {
    // If no department assigned, get first department as fallback
    $deptHead = $db->fetchOne("SELECT id as department_id, department_name FROM departments LIMIT 1");
}

$departmentId = $deptHead['department_id'] ?? 1;

// Handle leave request actions
if ($_POST['action'] ?? false) {
    $requestId = $_POST['request_id'] ?? 0;
    $action = $_POST['action'];
    $notes = $_POST['notes'] ?? '';
    
    if ($action === 'approve' || $action === 'reject') {
        $status = $action === 'approve' ? 'Approved' : 'Rejected';
        $db->query("
            UPDATE leave_requests 
            SET status = ?, approver_id = ?, updated_at = NOW() 
            WHERE id = ?
        ", [$status, $user['id'], $requestId]);
        
        // Add audit log
        $db->query("
            INSERT INTO audit_logs (user_id, action_type, table_affected, new_values) 
            VALUES (?, 'UPDATE', 'leave_requests', ?)
        ", [$user['id'], json_encode(['request_id' => $requestId, 'status' => $status, 'notes' => $notes])]);
        
        header('Location: ?page=leave&success=' . $action);
        exit;
    }
}

// Get filter parameters
$status = $_GET['status'] ?? 'Pending';
$leaveType = $_GET['leave_type'] ?? '';

// Build query conditions
$whereConditions = ["e.department_id = ?"];
$params = [$departmentId];

if ($status) {
    $whereConditions[] = "lr.status = ?";
    $params[] = $status;
}

if ($leaveType) {
    $whereConditions[] = "lp.leave_type = ?";
    $params[] = $leaveType;
}

$whereClause = implode(' AND ', $whereConditions);

// Get leave requests
$leaveRequests = $db->fetchAll("
    SELECT 
        lr.id,
        lr.start_date,
        lr.end_date,
        lr.status,
        lr.created_at,
        lr.updated_at,
        lp.leave_type,
        lp.policy_name,
        e.employee_number,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        ed.email,
        ed.contact_number,
        DATEDIFF(lr.end_date, lr.start_date) + 1 as days_requested
    FROM leave_requests lr
    JOIN employees e ON lr.employee_id = e.id
    JOIN leave_policies lp ON lr.policy_id = lp.id
    LEFT JOIN employee_details ed ON e.id = ed.employee_id
    WHERE $whereClause
    ORDER BY lr.created_at DESC
", $params);

// Get leave balances for department employees
$leaveBalances = $db->fetchAll("
    SELECT 
        e.id as employee_id,
        e.employee_number,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        lp.leave_type,
        lb.available_days,
        lb.used_days,
        (lb.available_days - lb.used_days) as remaining_days
    FROM employees e
    JOIN leave_balances lb ON e.id = lb.employee_id
    JOIN leave_policies lp ON lb.policy_id = lp.id
    WHERE e.department_id = ? AND e.status = 'Active'
    ORDER BY e.first_name, e.last_name, lp.leave_type
", [$departmentId]);

// Get leave type counts
$leaveTypeCounts = $db->fetchOne("
    SELECT 
        COUNT(CASE WHEN lr.status = 'Pending' THEN 1 END) as pending_count,
        COUNT(CASE WHEN lr.status = 'Approved' THEN 1 END) as approved_count,
        COUNT(CASE WHEN lr.status = 'Rejected' THEN 1 END) as rejected_count,
        COUNT(CASE WHEN lr.status = 'Cancelled' THEN 1 END) as cancelled_count
    FROM leave_requests lr
    JOIN employees e ON lr.employee_id = e.id
    WHERE e.department_id = ?
", [$departmentId]);

// Get leave types for filter
$leaveTypes = $db->fetchAll("
    SELECT DISTINCT lp.leave_type
    FROM leave_policies lp
    JOIN leave_requests lr ON lp.id = lr.policy_id
    JOIN employees e ON lr.employee_id = e.id
    WHERE e.department_id = ?
    ORDER BY lp.leave_type
", [$departmentId]);

// Get leave statistics by month
$leaveStatsByMonth = $db->fetchAll("
    SELECT 
        DATE_FORMAT(lr.created_at, '%Y-%m') as month,
        COUNT(*) as total_requests,
        COUNT(CASE WHEN lr.status = 'Approved' THEN 1 END) as approved_requests,
        COUNT(CASE WHEN lr.status = 'Rejected' THEN 1 END) as rejected_requests,
        AVG(DATEDIFF(lr.end_date, lr.start_date) + 1) as avg_duration
    FROM leave_requests lr
    JOIN employees e ON lr.employee_id = e.id
    WHERE e.department_id = ? AND lr.created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(lr.created_at, '%Y-%m')
    ORDER BY month DESC
    LIMIT 6
", [$departmentId]);

// Get leave trends by type
$leaveTrendsByType = $db->fetchAll("
    SELECT 
        lp.leave_type,
        COUNT(lr.id) as total_requests,
        COUNT(CASE WHEN lr.status = 'Approved' THEN 1 END) as approved_requests,
        COUNT(CASE WHEN lr.status = 'Rejected' THEN 1 END) as rejected_requests,
        AVG(DATEDIFF(lr.end_date, lr.start_date) + 1) as avg_duration,
        ROUND((COUNT(CASE WHEN lr.status = 'Approved' THEN 1 END) / COUNT(*)) * 100, 1) as approval_rate
    FROM leave_requests lr
    JOIN employees e ON lr.employee_id = e.id
    JOIN leave_policies lp ON lr.policy_id = lp.id
    WHERE e.department_id = ? AND lr.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY lp.leave_type
    ORDER BY total_requests DESC
", [$departmentId]);

// Get upcoming leave requests
$upcomingLeaveRequests = $db->fetchAll("
    SELECT 
        lr.id,
        lr.start_date,
        lr.end_date,
        lr.status,
        lp.leave_type,
        e.employee_number,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        DATEDIFF(lr.start_date, CURDATE()) as days_until_start
    FROM leave_requests lr
    JOIN employees e ON lr.employee_id = e.id
    JOIN leave_policies lp ON lr.policy_id = lp.id
    WHERE e.department_id = ? 
        AND lr.status = 'Approved' 
        AND lr.start_date >= CURDATE() 
        AND lr.start_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
    ORDER BY lr.start_date ASC
    LIMIT 10
", [$departmentId]);

// Get leave policy summary
$leavePolicySummary = $db->fetchAll("
    SELECT 
        lp.leave_type,
        lp.policy_name,
        lp.accrual_rate,
        lp.max_balance,
        COUNT(lb.id) as employees_with_balance,
        AVG(lb.available_days) as avg_available_days,
        AVG(lb.used_days) as avg_used_days
    FROM leave_policies lp
    LEFT JOIN leave_balances lb ON lp.id = lb.policy_id
    LEFT JOIN employees e ON lb.employee_id = e.id AND e.department_id = ?
    GROUP BY lp.id, lp.leave_type, lp.policy_name, lp.accrual_rate, lp.max_balance
    ORDER BY lp.leave_type
", [$departmentId]);

// Get leave request history
$leaveRequestHistory = $db->fetchAll("
    SELECT 
        lr.id,
        lr.start_date,
        lr.end_date,
        lr.status,
        lr.created_at,
        lr.updated_at,
        lp.leave_type,
        e.employee_number,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        u.username as approver_username,
        DATEDIFF(lr.end_date, lr.start_date) + 1 as days_requested
    FROM leave_requests lr
    JOIN employees e ON lr.employee_id = e.id
    JOIN leave_policies lp ON lr.policy_id = lp.id
    LEFT JOIN users u ON lr.approver_id = u.id
    WHERE e.department_id = ?
    ORDER BY lr.updated_at DESC
    LIMIT 20
", [$departmentId]);

// Get department leave calendar
$leaveCalendar = $db->fetchAll("
    SELECT 
        lr.start_date,
        lr.end_date,
        lp.leave_type,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        lr.status
    FROM leave_requests lr
    JOIN employees e ON lr.employee_id = e.id
    JOIN leave_policies lp ON lr.policy_id = lp.id
    WHERE e.department_id = ? 
        AND lr.status = 'Approved'
        AND lr.start_date >= CURDATE()
        AND lr.start_date <= DATE_ADD(CURDATE(), INTERVAL 90 DAY)
    ORDER BY lr.start_date ASC
", [$departmentId]);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Leave Approvals</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/HR4_COMPEN&INTELLI/shared/styles.css">
</head>

<body>
    <div id="app" class="h-screen">
        <div class="h-full flex flex-col">
            <?php echo renderHeader($user, $sidebarCollapsed); ?>
            <div
                class="flex-1 grid <?php echo $sidebarCollapsed ? 'lg:grid-cols-[72px_1fr]' : 'lg:grid-cols-[260px_1fr]'; ?>">
                <?php echo renderSidebar($sidebarItems, $activeId, $sidebarCollapsed); ?>
                <main class="overflow-y-auto">
                    <section class="p-4 lg:p-6 space-y-6">
                        <!-- Header -->
                        <div>
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Leave Approvals</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                <?php echo htmlspecialchars($deptHead['department_name'] ?? 'Department'); ?> - 
                                Approve/reject employee leave requests, track balances
                            </p>
                        </div>

                        <!-- Success Message -->
                        <?php if (isset($_GET['success'])): ?>
                            <div class="rounded-md bg-green-50 dark:bg-green-900/20 p-4">
                                <div class="flex">
                                    <div class="flex-shrink-0">
                                        <svg class="h-5 w-5 text-green-400" viewBox="0 0 20 20" fill="currentColor">
                                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                                        </svg>
                                    </div>
                                    <div class="ml-3">
                                        <p class="text-sm font-medium text-green-800 dark:text-green-200">
                                            Leave request <?php echo htmlspecialchars($_GET['success']); ?>d successfully!
                                        </p>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Status Summary -->
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-orange-600 dark:text-orange-400">
                                        <?php echo $leaveTypeCounts['pending_count'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Pending</div>
                                </div>
                            </div>
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-green-600 dark:text-green-400">
                                        <?php echo $leaveTypeCounts['approved_count'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Approved</div>
                                </div>
                            </div>
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-red-600 dark:text-red-400">
                                        <?php echo $leaveTypeCounts['rejected_count'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Rejected</div>
                                </div>
                            </div>
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-gray-600 dark:text-gray-400">
                                        <?php echo $leaveTypeCounts['cancelled_count'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Cancelled</div>
                                </div>
                            </div>
                        </div>

                        <!-- Filters -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                            <form method="GET" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <input type="hidden" name="page" value="leave">
                                
                                <div>
                                    <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Status</label>
                                    <select name="status" class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <option value="">All Status</option>
                                        <option value="Pending" <?php echo $status === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                                        <option value="Approved" <?php echo $status === 'Approved' ? 'selected' : ''; ?>>Approved</option>
                                        <option value="Rejected" <?php echo $status === 'Rejected' ? 'selected' : ''; ?>>Rejected</option>
                                        <option value="Cancelled" <?php echo $status === 'Cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                    </select>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Leave Type</label>
                                    <select name="leave_type" class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <option value="">All Types</option>
                                        <?php foreach ($leaveTypes as $type): ?>
                                            <option value="<?php echo htmlspecialchars($type['leave_type']); ?>" <?php echo $leaveType === $type['leave_type'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($type['leave_type']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div class="flex items-end">
                                    <button type="submit" class="w-full px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        Filter
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- Leave Requests -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">
                                    Leave Requests (<?php echo count($leaveRequests); ?>)
                                </h3>
                            </div>
                            
                            <?php if (empty($leaveRequests)): ?>
                                <div class="p-8 text-center text-[hsl(var(--muted-foreground))]">
                                    <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                    <p class="mt-2">No leave requests found</p>
                                </div>
                            <?php else: ?>
                            <div class="overflow-x-auto">
                                    <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                                <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Employee</th>
                                                <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Leave Type</th>
                                                <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Dates</th>
                                                <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Days</th>
                                                <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Status</th>
                                                <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Actions</th>
                                        </tr>
                                    </thead>
                                        <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                            <?php foreach ($leaveRequests as $request): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <div class="flex items-center">
                                                        <div class="h-10 w-10 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                                            <span class="text-sm font-medium text-blue-600 dark:text-blue-400">
                                                                <?php echo strtoupper(substr($request['employee_name'], 0, 1)); ?>
                                                            </span>
                                                        </div>
                                                        <div class="ml-4">
                                                            <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                                <?php echo htmlspecialchars($request['employee_name']); ?>
                                                            </div>
                                                            <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                                <?php echo htmlspecialchars($request['employee_number']); ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <div class="text-sm text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($request['leave_type']); ?>
                                                    </div>
                                                    <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($request['policy_name']); ?>
                                                    </div>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <div class="text-sm text-[hsl(var(--foreground))]">
                                                        <?php echo date('M j, Y', strtotime($request['start_date'])); ?>
                                                    </div>
                                                    <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                        to <?php echo date('M j, Y', strtotime($request['end_date'])); ?>
                                                    </div>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $request['days_requested']; ?> days
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                                                        <?php 
                                                        switch($request['status']) {
                                                            case 'Pending': echo 'bg-orange-100 text-orange-800 dark:bg-orange-900/20 dark:text-orange-400'; break;
                                                            case 'Approved': echo 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400'; break;
                                                            case 'Rejected': echo 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400'; break;
                                                            case 'Cancelled': echo 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'; break;
                                                            default: echo 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
                                                        }
                                                        ?>">
                                                        <?php echo $request['status']; ?>
                                                    </span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                    <?php if ($request['status'] === 'Pending'): ?>
                                                        <div class="flex space-x-2">
                                                            <button onclick="approveRequest(<?php echo $request['id']; ?>)" 
                                                                    class="text-green-600 hover:text-green-900 dark:text-green-400 dark:hover:text-green-300">
                                                                Approve
                                                            </button>
                                                            <button onclick="rejectRequest(<?php echo $request['id']; ?>)" 
                                                                    class="text-red-600 hover:text-red-900 dark:text-red-400 dark:hover:text-red-300">
                                                                Reject
                                                            </button>
                                                        </div>
                                                    <?php else: ?>
                                                        <span class="text-[hsl(var(--muted-foreground))]">No actions</span>
                                                    <?php endif; ?>
                                                </td>
                                        </tr>
                                            <?php endforeach; ?>
                                    </tbody>
                                </table>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Leave Trends by Type -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Leave Trends by Type (Last 6 Months)</h3>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Leave Type</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Total Requests</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Approved</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Rejected</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Approval Rate</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Avg Duration</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($leaveTrendsByType as $trend): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($trend['leave_type']); ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $trend['total_requests']; ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $trend['approved_requests']; ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $trend['rejected_requests']; ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $trend['approval_rate']; ?>%
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo number_format($trend['avg_duration'], 1); ?> days
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Upcoming Leave Requests -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Upcoming Leave (Next 30 Days)</h3>
                            <div class="space-y-3">
                                <?php if (empty($upcomingLeaveRequests)): ?>
                                    <div class="text-center text-[hsl(var(--muted-foreground))] py-4">
                                        <svg class="mx-auto h-8 w-8 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                        </svg>
                                        <p class="mt-2 text-sm">No upcoming leave requests</p>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($upcomingLeaveRequests as $upcoming): ?>
                                        <div class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div class="flex items-center space-x-3">
                                                <div class="h-8 w-8 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                                    <svg class="h-4 w-4 text-blue-600 dark:text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                                    </svg>
                                                </div>
                                                <div>
                                                    <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($upcoming['employee_name']); ?>
                                                    </p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($upcoming['leave_type']); ?> - 
                                                        <?php echo date('M j', strtotime($upcoming['start_date'])); ?> to 
                                                        <?php echo date('M j', strtotime($upcoming['end_date'])); ?>
                                                    </p>
                                                </div>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $upcoming['days_until_start']; ?> days
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    until start
                                                </p>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Leave Policy Summary -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Leave Policy Summary</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                                <?php foreach ($leavePolicySummary as $policy): ?>
                                    <div class="p-4 rounded-lg bg-[hsl(var(--muted))]">
                                        <div class="flex items-center justify-between mb-2">
                                            <h4 class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                <?php echo htmlspecialchars($policy['leave_type']); ?>
                                            </h4>
                                            <span class="text-xs text-[hsl(var(--muted-foreground))]">
                                                <?php echo $policy['employees_with_balance']; ?> employees
                                            </span>
                                        </div>
                                        <div class="space-y-1">
                                            <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                Accrual: <?php echo $policy['accrual_rate']; ?> days/month
                                            </div>
                                            <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                Max Balance: <?php echo $policy['max_balance']; ?> days
                                            </div>
                                            <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                Avg Available: <?php echo number_format($policy['avg_available_days'] ?? 0, 1); ?> days
                                            </div>
                                            <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                Avg Used: <?php echo number_format($policy['avg_used_days'] ?? 0, 1); ?> days
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Leave Request History -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Recent Leave Request History</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Employee</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Leave Type</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Dates</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Days</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Status</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Approver</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Updated</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($leaveRequestHistory as $history): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($history['employee_name']); ?>
                                                    </div>
                                                    <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($history['employee_number']); ?>
                                                    </div>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($history['leave_type']); ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo date('M j', strtotime($history['start_date'])); ?> - 
                                                    <?php echo date('M j, Y', strtotime($history['end_date'])); ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $history['days_requested']; ?> days
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                                                        <?php 
                                                        switch($history['status']) {
                                                            case 'Pending': echo 'bg-orange-100 text-orange-800 dark:bg-orange-900/20 dark:text-orange-400'; break;
                                                            case 'Approved': echo 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400'; break;
                                                            case 'Rejected': echo 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400'; break;
                                                            case 'Cancelled': echo 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'; break;
                                                            default: echo 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
                                                        }
                                                        ?>">
                                                        <?php echo $history['status']; ?>
                                                    </span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($history['approver_username'] ?? 'N/A'); ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo date('M j, Y g:i A', strtotime($history['updated_at'])); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Leave Balances -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Team Leave Balances</h3>
                            </div>
                            
                            <?php if (empty($leaveBalances)): ?>
                                <div class="p-8 text-center text-[hsl(var(--muted-foreground))]">
                                    <p>No leave balance data available</p>
                                </div>
                            <?php else: ?>
                                <div class="overflow-x-auto">
                                    <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                        <thead class="bg-[hsl(var(--secondary))]">
                                            <tr>
                                                <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Employee</th>
                                                <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Leave Type</th>
                                                <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Available</th>
                                                <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Used</th>
                                                <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Remaining</th>
                                            </tr>
                                        </thead>
                                        <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                            <?php foreach ($leaveBalances as $balance): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($balance['employee_name']); ?>
                                                    </div>
                                                    <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($balance['employee_number']); ?>
                                                    </div>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($balance['leave_type']); ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo number_format($balance['available_days'], 1); ?> days
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo number_format($balance['used_days'], 1); ?> days
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span class="text-sm font-medium <?php echo $balance['remaining_days'] > 0 ? 'text-green-600 dark:text-green-400' : 'text-red-600 dark:text-red-400'; ?>">
                                                        <?php echo number_format($balance['remaining_days'], 1); ?> days
                                                    </span>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </section>
                </main>
            </div>
        </div>
    </div>

    <!-- Approval Modal -->
    <div id="approvalModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 border w-11/12 md:w-1/2 lg:w-1/3 shadow-lg rounded-md bg-[hsl(var(--background))]">
            <div class="mt-3">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-medium text-[hsl(var(--foreground))]" id="modalTitle">Approve Leave Request</h3>
                    <button onclick="closeApprovalModal()" class="text-gray-400 hover:text-gray-600">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>
                <form id="approvalForm" method="POST">
                    <input type="hidden" name="action" id="actionType">
                    <input type="hidden" name="request_id" id="requestId">
                    
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Notes (Optional)</label>
                        <textarea name="notes" id="approvalNotes" rows="3" 
                                  class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-blue-500"
                                  placeholder="Add any notes about this decision..."></textarea>
                    </div>
                    
                    <div class="flex justify-end space-x-3">
                        <button type="button" onclick="closeApprovalModal()" 
                                class="px-4 py-2 border border-[hsl(var(--border))] text-[hsl(var(--foreground))] rounded-md hover:bg-[hsl(var(--muted))]">
                            Cancel
                        </button>
                        <button type="submit" id="submitButton" 
                                class="px-4 py-2 text-white rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2">
                            Submit
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="/HR4_COMPEN&INTELLI/shared/scripts.js"></script>
    <script>
        function approveRequest(requestId) {
            document.getElementById('modalTitle').textContent = 'Approve Leave Request';
            document.getElementById('actionType').value = 'approve';
            document.getElementById('requestId').value = requestId;
            document.getElementById('submitButton').textContent = 'Approve';
            document.getElementById('submitButton').className = 'px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2';
            document.getElementById('approvalModal').classList.remove('hidden');
        }

        function rejectRequest(requestId) {
            document.getElementById('modalTitle').textContent = 'Reject Leave Request';
            document.getElementById('actionType').value = 'reject';
            document.getElementById('requestId').value = requestId;
            document.getElementById('submitButton').textContent = 'Reject';
            document.getElementById('submitButton').className = 'px-4 py-2 bg-red-600 text-white rounded-md hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2';
            document.getElementById('approvalModal').classList.remove('hidden');
        }

        function closeApprovalModal() {
            document.getElementById('approvalModal').classList.add('hidden');
            document.getElementById('approvalNotes').value = '';
        }

        // Close modal when clicking outside
        document.getElementById('approvalModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeApprovalModal();
            }
        });
    </script>
</body>

</html>