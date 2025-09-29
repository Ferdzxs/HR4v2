<?php
// HR Manager - Dashboard
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'dashboard';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Get workforce summary
$workforceSummary = $db->fetchOne("
    SELECT 
        COUNT(e.id) as total_employees,
        COUNT(CASE WHEN e.status = 'Active' THEN 1 END) as active_employees,
        COUNT(CASE WHEN e.status = 'Resigned' THEN 1 END) as resigned_employees,
        COUNT(CASE WHEN e.status = 'Terminated' THEN 1 END) as terminated_employees,
        COUNT(CASE WHEN e.status = 'Retired' THEN 1 END) as retired_employees
    FROM employees e
");

// Get payroll cycles
$payrollCycles = $db->fetchAll("
    SELECT 
        pp.id,
        pp.period_start,
        pp.period_end,
        pp.status,
        pp.processed_date,
        COUNT(pe.id) as employee_count,
        SUM(pe.net_pay) as total_payroll
    FROM payroll_periods pp
    LEFT JOIN payroll_entries pe ON pp.id = pe.period_id
    GROUP BY pp.id, pp.period_start, pp.period_end, pp.status, pp.processed_date
    ORDER BY pp.period_start DESC
    LIMIT 5
");

// Get benefits summary
$benefitsSummary = $db->fetchOne("
    SELECT 
        COUNT(be.id) as total_enrollments,
        COUNT(CASE WHEN be.status = 'Active' THEN 1 END) as active_enrollments,
        COUNT(bc.id) as total_claims,
        SUM(bc.claim_amount) as total_claim_amount,
        COUNT(bd.id) as total_dependents
    FROM benefit_enrollments be
    LEFT JOIN benefit_claims bc ON be.employee_id = bc.employee_id
    LEFT JOIN benefit_dependents bd ON be.id = bd.enrollment_id
");

// Get pending tasks
$pendingTasks = $db->fetchAll("
    SELECT 
        'Leave Requests' as task_type,
        COUNT(lr.id) as count,
        'Pending' as status,
        'Approve or reject employee leave requests' as description
    FROM leave_requests lr
    WHERE lr.status = 'Pending'
    
    UNION ALL
    
    SELECT 
        'Performance Reviews' as task_type,
        COUNT(pr.id) as count,
        'Overdue' as status,
        'Complete pending performance reviews' as description
    FROM performance_reviews pr
    WHERE pr.rating IS NULL AND pr.review_period_end < CURDATE()
    
    UNION ALL
    
    SELECT 
        'Merit Increases' as task_type,
        COUNT(mi.id) as count,
        'Pending' as status,
        'Review and approve merit increase recommendations' as description
    FROM merit_increases mi
    WHERE mi.status = 'Pending'
    
    UNION ALL
    
    SELECT 
        'Benefit Claims' as task_type,
        COUNT(bc.id) as count,
        'Pending' as status,
        'Process pending benefit claims' as description
    FROM benefit_claims bc
    WHERE bc.status = 'Pending'
    
    ORDER BY count DESC
");

// Get recent activities
$recentActivities = $db->fetchAll("
    SELECT 
        al.action_type,
        al.table_affected,
        al.timestamp,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        u.username as user_name
    FROM audit_logs al
    LEFT JOIN users u ON al.user_id = u.id
    LEFT JOIN employees e ON JSON_EXTRACT(al.new_values, '$.employee_id') = e.id
    ORDER BY al.timestamp DESC
    LIMIT 10
");

// Get department headcount
$departmentHeadcount = $db->fetchAll("
    SELECT 
        d.department_name,
        COUNT(e.id) as headcount,
        COUNT(CASE WHEN e.status = 'Active' THEN 1 END) as active_count
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id
    GROUP BY d.id, d.department_name
    ORDER BY headcount DESC
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - HR Manager Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/HR4_COMPEN&INTELLI/shared/styles.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">HR Manager Dashboard</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                Summary of workforce, payroll cycles, benefits, and pending tasks
                            </p>
                        </div>

                        <!-- Key Metrics -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total
                                            Employees</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $workforceSummary['total_employees'] ?? 0; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-blue-600 dark:text-blue-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Active
                                            Employees</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $workforceSummary['active_employees'] ?? 0; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-green-100 dark:bg-green-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-green-600 dark:text-green-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Active
                                            Enrollments</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $benefitsSummary['active_enrollments'] ?? 0; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-yellow-100 dark:bg-yellow-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-yellow-600 dark:text-yellow-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Pending Tasks
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo array_sum(array_column($pendingTasks, 'count')); ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-red-100 dark:bg-red-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-red-600 dark:text-red-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Pending Tasks -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Pending Tasks</h3>
                            </div>
                            <div class="p-6">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <?php foreach ($pendingTasks as $task): ?>
                                        <div
                                            class="flex items-center justify-between p-4 rounded-lg bg-[hsl(var(--muted))]">
                                            <div class="flex-1">
                                                <div class="flex items-center space-x-3">
                                                    <div>
                                                        <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($task['task_type']); ?>
                                                        </p>
                                                        <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($task['description']); ?>
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="flex items-center space-x-3">
                                                <span
                                                    class="text-sm font-medium text-[hsl(var(--foreground))]"><?php echo $task['count']; ?>
                                                    items</span>
                                                <?php
                                                $statusClass = match ($task['status']) {
                                                    'Pending' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                    'Overdue' => 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400',
                                                    'Completed' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                    default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                                };
                                                ?>
                                                <span
                                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                    <?php echo htmlspecialchars($task['status']); ?>
                                                </span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Payroll Cycles -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Recent Payroll Cycles
                                </h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Period</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Status</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Employees</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Total Payroll</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Processed Date</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($payrollCycles as $cycle): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo date('M d', strtotime($cycle['period_start'])); ?> -
                                                    <?php echo date('M d, Y', strtotime($cycle['period_end'])); ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <?php
                                                    $statusClass = match ($cycle['status']) {
                                                        'Open' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                        'Processed' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                        'Closed' => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400',
                                                        default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                                    };
                                                    ?>
                                                    <span
                                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                        <?php echo htmlspecialchars($cycle['status']); ?>
                                                    </span>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $cycle['employee_count']; ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($cycle['total_payroll'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo $cycle['processed_date'] ? date('M d, Y', strtotime($cycle['processed_date'])) : 'Not processed'; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Department Headcount -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Department Headcount
                                </h3>
                            </div>
                            <div class="p-6">
                                <div class="space-y-4">
                                    <?php foreach ($departmentHeadcount as $dept): ?>
                                        <div
                                            class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($dept['department_name']); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo $dept['active_count']; ?> active employees
                                                </p>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-sm font-bold text-[hsl(var(--foreground))]">
                                                    <?php echo $dept['headcount']; ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">total</p>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Quick Actions -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Quick Actions Panel -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Quick Actions</h3>
                                </div>
                                <div class="p-6">
                                    <div class="grid grid-cols-2 gap-4">
                                        <button onclick="window.location.href='?page=employees'"
                                            class="flex flex-col items-center p-4 rounded-lg bg-[hsl(var(--muted))] hover:bg-[hsl(var(--accent))] transition-colors">
                                            <svg class="h-8 w-8 text-blue-600 dark:text-blue-400 mb-2" fill="none"
                                                stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z">
                                                </path>
                                            </svg>
                                            <span class="text-sm font-medium text-[hsl(var(--foreground))]">Add
                                                Employee</span>
                                        </button>
                                        <button onclick="window.location.href='?page=leave'"
                                            class="flex flex-col items-center p-4 rounded-lg bg-[hsl(var(--muted))] hover:bg-[hsl(var(--accent))] transition-colors">
                                            <svg class="h-8 w-8 text-green-600 dark:text-green-400 mb-2" fill="none"
                                                stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z">
                                                </path>
                                            </svg>
                                            <span class="text-sm font-medium text-[hsl(var(--foreground))]">Approve
                                                Leave</span>
                                        </button>
                                        <button onclick="window.location.href='?page=payroll'"
                                            class="flex flex-col items-center p-4 rounded-lg bg-[hsl(var(--muted))] hover:bg-[hsl(var(--accent))] transition-colors">
                                            <svg class="h-8 w-8 text-yellow-600 dark:text-yellow-400 mb-2" fill="none"
                                                stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1">
                                                </path>
                                            </svg>
                                            <span class="text-sm font-medium text-[hsl(var(--foreground))]">Process
                                                Payroll</span>
                                        </button>
                                        <button onclick="window.location.href='?page=compensation'"
                                            class="flex flex-col items-center p-4 rounded-lg bg-[hsl(var(--muted))] hover:bg-[hsl(var(--accent))] transition-colors">
                                            <svg class="h-8 w-8 text-purple-600 dark:text-purple-400 mb-2" fill="none"
                                                stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z">
                                                </path>
                                            </svg>
                                            <span class="text-sm font-medium text-[hsl(var(--foreground))]">Review
                                                Merits</span>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- Recent Activities -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Recent HR Activities
                                    </h3>
                                </div>
                                <div class="p-6">
                                    <div class="space-y-4">
                                        <?php foreach (array_slice($recentActivities, 0, 5) as $activity): ?>
                                            <div class="flex items-center space-x-3 p-3 rounded-lg bg-[hsl(var(--muted))]">
                                                <div class="flex-shrink-0">
                                                    <?php
                                                    $iconClass = match ($activity['action_type']) {
                                                        'INSERT' => 'text-green-600 dark:text-green-400',
                                                        'UPDATE' => 'text-blue-600 dark:text-blue-400',
                                                        'DELETE' => 'text-red-600 dark:text-red-400',
                                                        default => 'text-gray-600 dark:text-gray-400'
                                                    };
                                                    ?>
                                                    <svg class="h-5 w-5 <?php echo $iconClass; ?>" fill="none"
                                                        stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2"
                                                            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                                        </path>
                                                    </svg>
                                                </div>
                                                <div class="flex-1 min-w-0">
                                                    <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($activity['action_type']); ?> on
                                                        <?php echo htmlspecialchars($activity['table_affected']); ?>
                                                    </p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($activity['employee_name'] ?? 'System'); ?>
                                                        • <?php echo date('M d, H:i', strtotime($activity['timestamp'])); ?>
                                                    </p>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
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