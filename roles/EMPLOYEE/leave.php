<?php
// Employee - Leave Requests
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'leave';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'submit_leave_request') {
        $policyId = $_POST['policy_id'];
        $startDate = $_POST['start_date'];
        $endDate = $_POST['end_date'];

        $db->query("
            INSERT INTO leave_requests (employee_id, policy_id, start_date, end_date, status, approver_id)
            VALUES (?, ?, ?, ?, 'Pending', NULL)
        ", [$user['employee_id'], $policyId, $startDate, $endDate]);

        header('Location: ?success=leave_request_submitted');
        exit;
    }
}

// Get leave policies
$leavePolicies = $db->fetchAll("
    SELECT id, policy_name, leave_type, accrual_rate, max_balance
    FROM leave_policies
    ORDER BY leave_type
");

// Get leave balances
$leaveBalances = $db->fetchAll("
    SELECT 
        lb.available_days,
        lb.used_days,
        lp.policy_name,
        lp.leave_type,
        lp.accrual_rate,
        lp.max_balance
    FROM leave_balances lb
    JOIN leave_policies lp ON lb.policy_id = lp.id
    WHERE lb.employee_id = ?
    ORDER BY lp.leave_type
", [$user['employee_id']]);

// Get leave requests
$leaveRequests = $db->fetchAll("
    SELECT 
        lr.id,
        lr.start_date,
        lr.end_date,
        lr.status,
        lr.created_at,
        lr.approved_at,
        lr.rejected_at,
        lr.reason,
        lr.approver_notes,
        lp.policy_name,
        lp.leave_type,
        e.first_name,
        e.last_name
    FROM leave_requests lr
    JOIN leave_policies lp ON lr.policy_id = lp.id
    LEFT JOIN employees e ON lr.approver_id = e.id
    WHERE lr.employee_id = ?
    ORDER BY lr.created_at DESC
", [$user['employee_id']]);

// Get leave summary statistics
$leaveSummary = $db->fetchOne("
    SELECT 
        COUNT(*) as total_requests,
        COUNT(CASE WHEN status = 'Pending' THEN 1 END) as pending_requests,
        COUNT(CASE WHEN status = 'Approved' THEN 1 END) as approved_requests,
        COUNT(CASE WHEN status = 'Rejected' THEN 1 END) as rejected_requests,
        SUM(CASE WHEN status = 'Approved' THEN DATEDIFF(end_date, start_date) + 1 ELSE 0 END) as total_days_approved,
        SUM(CASE WHEN status = 'Pending' THEN DATEDIFF(end_date, start_date) + 1 ELSE 0 END) as total_days_pending
    FROM leave_requests
    WHERE employee_id = ?
", [$user['employee_id']]);

// Get upcoming leave requests
$upcomingLeave = $db->fetchAll("
    SELECT 
        lr.id,
        lr.start_date,
        lr.end_date,
        lr.status,
        lp.policy_name,
        lp.leave_type
    FROM leave_requests lr
    JOIN leave_policies lp ON lr.policy_id = lp.id
    WHERE lr.employee_id = ? 
    AND lr.start_date >= CURDATE()
    AND lr.status IN ('Approved', 'Pending')
    ORDER BY lr.start_date ASC
    LIMIT 5
", [$user['employee_id']]);

// Get recent leave activity
$recentLeaveActivity = $db->fetchAll("
    SELECT 
        lr.id,
        lr.start_date,
        lr.end_date,
        lr.status,
        lr.created_at,
        lr.approved_at,
        lr.rejected_at,
        lp.policy_name,
        lp.leave_type
    FROM leave_requests lr
    JOIN leave_policies lp ON lr.policy_id = lp.id
    WHERE lr.employee_id = ?
    ORDER BY lr.created_at DESC
    LIMIT 10
", [$user['employee_id']]);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Leave Requests</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Leave Requests</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                Submit leave requests, check balances, track approvals
                            </p>
                        </div>

                        <!-- Leave Summary -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total
                                            Requests</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $leaveSummary['total_requests'] ?? 0; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-blue-600 dark:text-blue-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Pending</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $leaveSummary['pending_requests'] ?? 0; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-yellow-100 dark:bg-yellow-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-yellow-600 dark:text-yellow-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Approved</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $leaveSummary['approved_requests'] ?? 0; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-green-100 dark:bg-green-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-green-600 dark:text-green-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M5 13l4 4L19 7"></path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Days Approved
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $leaveSummary['total_days_approved'] ?? 0; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-purple-100 dark:bg-purple-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-purple-600 dark:text-purple-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Leave Balances -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Leave Balances</h3>
                            </div>
                            <div class="p-6">
                                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                                    <?php foreach ($leaveBalances as $balance): ?>
                                        <div class="p-4 rounded-lg bg-[hsl(var(--muted))]">
                                            <div class="flex items-center justify-between mb-2">
                                                <h4 class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($balance['policy_name']); ?>
                                                </h4>
                                                <span
                                                    class="text-xs text-[hsl(var(--muted-foreground))]"><?php echo htmlspecialchars($balance['leave_type']); ?></span>
                                            </div>
                                            <div class="space-y-1">
                                                <div class="flex justify-between text-sm">
                                                    <span class="text-[hsl(var(--muted-foreground))]">Available:</span>
                                                    <span
                                                        class="font-medium text-[hsl(var(--foreground))]"><?php echo $balance['available_days']; ?>
                                                        days</span>
                                                </div>
                                                <div class="flex justify-between text-sm">
                                                    <span class="text-[hsl(var(--muted-foreground))]">Used:</span>
                                                    <span
                                                        class="font-medium text-[hsl(var(--foreground))]"><?php echo $balance['used_days']; ?>
                                                        days</span>
                                                </div>
                                                <div class="flex justify-between text-sm">
                                                    <span class="text-[hsl(var(--muted-foreground))]">Max Balance:</span>
                                                    <span
                                                        class="font-medium text-[hsl(var(--foreground))]"><?php echo $balance['max_balance']; ?>
                                                        days</span>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Submit Leave Request -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Submit Leave Request
                                </h3>
                            </div>
                            <div class="p-6">
                                <form method="POST" class="space-y-4">
                                    <input type="hidden" name="action" value="submit_leave_request">
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div>
                                            <label
                                                class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Leave
                                                Type</label>
                                            <select name="policy_id" required
                                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                                <option value="">Select leave type</option>
                                                <?php foreach ($leavePolicies as $policy): ?>
                                                    <option value="<?php echo $policy['id']; ?>">
                                                        <?php echo htmlspecialchars($policy['policy_name']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div>
                                            <label
                                                class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Start
                                                Date</label>
                                            <input type="date" name="start_date" required
                                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        </div>
                                        <div>
                                            <label
                                                class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">End
                                                Date</label>
                                            <input type="date" name="end_date" required
                                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        </div>
                                        <div class="flex items-end">
                                            <button type="submit"
                                                class="w-full px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                                                Submit Request
                                            </button>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- Leave Requests History -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Leave Requests History
                                </h3>
                            </div>

                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Leave Type</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Start Date</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                End Date</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Status</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Submitted</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($leaveRequests as $request): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <div>
                                                        <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($request['policy_name']); ?>
                                                        </div>
                                                        <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($request['leave_type']); ?>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo date('M d, Y', strtotime($request['start_date'])); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo date('M d, Y', strtotime($request['end_date'])); ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <?php
                                                    $statusClass = match ($request['status']) {
                                                        'Pending' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                        'Approved' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                        'Rejected' => 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400',
                                                        'Cancelled' => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400',
                                                        default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                                    };
                                                    ?>
                                                    <span
                                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                        <?php echo htmlspecialchars($request['status']); ?>
                                                    </span>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo date('M d, Y', strtotime($request['created_at'])); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Upcoming Leave -->
                        <?php if (!empty($upcomingLeave)): ?>
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Upcoming Leave</h3>
                                </div>
                                <div class="p-6">
                                    <div class="space-y-4">
                                        <?php foreach ($upcomingLeave as $leave): ?>
                                            <div
                                                class="flex items-center justify-between p-4 border border-[hsl(var(--border))] rounded-lg">
                                                <div class="flex items-center space-x-4">
                                                    <div class="flex-shrink-0">
                                                        <div
                                                            class="h-10 w-10 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                                            <svg class="h-5 w-5 text-blue-600 dark:text-blue-400" fill="none"
                                                                stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2"
                                                                    d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z">
                                                                </path>
                                                            </svg>
                                                        </div>
                                                    </div>
                                                    <div class="flex-1 min-w-0">
                                                        <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($leave['policy_name']); ?>
                                                        </p>
                                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                                            <?php echo date('M d', strtotime($leave['start_date'])); ?> -
                                                            <?php echo date('M d, Y', strtotime($leave['end_date'])); ?>
                                                        </p>
                                                    </div>
                                                </div>
                                                <div class="flex items-center space-x-2">
                                                    <?php
                                                    $statusClass = match ($leave['status']) {
                                                        'Pending' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                        'Approved' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                        default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                                    };
                                                    ?>
                                                    <span
                                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                        <?php echo htmlspecialchars($leave['status']); ?>
                                                    </span>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Recent Leave Activity -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Recent Leave Activity
                                </h3>
                            </div>
                            <div class="p-6">
                                <div class="space-y-4">
                                    <?php foreach ($recentLeaveActivity as $activity): ?>
                                        <div
                                            class="flex items-center justify-between p-3 border border-[hsl(var(--border))] rounded-lg">
                                            <div class="flex items-center space-x-3">
                                                <div class="flex-shrink-0">
                                                    <?php
                                                    $iconClass = match ($activity['status']) {
                                                        'Approved' => 'text-green-600 dark:text-green-400',
                                                        'Rejected' => 'text-red-600 dark:text-red-400',
                                                        'Pending' => 'text-yellow-600 dark:text-yellow-400',
                                                        default => 'text-gray-600 dark:text-gray-400'
                                                    };
                                                    ?>
                                                    <div
                                                        class="h-8 w-8 rounded-full bg-gray-100 dark:bg-gray-800 flex items-center justify-center">
                                                        <svg class="h-4 w-4 <?php echo $iconClass; ?>" fill="none"
                                                            stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                stroke-width="2"
                                                                d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z">
                                                            </path>
                                                        </svg>
                                                    </div>
                                                </div>
                                                <div class="flex-1 min-w-0">
                                                    <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($activity['policy_name']); ?>
                                                    </p>
                                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                                        <?php echo date('M d', strtotime($activity['start_date'])); ?> -
                                                        <?php echo date('M d, Y', strtotime($activity['end_date'])); ?>
                                                    </p>
                                                </div>
                                            </div>
                                            <div class="flex items-center space-x-2">
                                                <?php
                                                $statusClass = match ($activity['status']) {
                                                    'Pending' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                    'Approved' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                    'Rejected' => 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400',
                                                    default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                                };
                                                ?>
                                                <span
                                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                    <?php echo htmlspecialchars($activity['status']); ?>
                                                </span>
                                                <span class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo date('M d', strtotime($activity['created_at'])); ?>
                                                </span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </section>
                </main>
            </div>
        </div>
    </div>

    <script src="/HR4_COMPEN&INTELLI/shared/scripts.js"></script>
</body>

</html>