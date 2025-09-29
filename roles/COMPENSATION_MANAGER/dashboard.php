<?php
// Compensation Manager - Dashboard
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'dashboard';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Get compensation cycle overview
$activeCycles = $db->fetchAll("
    SELECT 
        cp.id,
        cp.plan_name,
        cp.cycle_start,
        cp.cycle_end,
        cp.budget_allocated,
        cp.budget_utilized,
        ROUND((cp.budget_utilized / cp.budget_allocated) * 100, 2) as utilization_percentage,
        CASE 
            WHEN CURDATE() BETWEEN cp.cycle_start AND cp.cycle_end THEN 'Active'
            WHEN CURDATE() < cp.cycle_start THEN 'Upcoming'
            ELSE 'Completed'
        END as cycle_status
    FROM compensation_plans cp
    ORDER BY cp.cycle_start DESC
    LIMIT 5
");

// Get pending approvals
$pendingApprovals = $db->fetchAll("
    SELECT 
        mi.id,
        mi.recommended_amount,
        mi.approved_amount,
        mi.status,
        mi.created_at,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        e.employee_number,
        d.department_name,
        p.position_title,
        cp.plan_name
    FROM merit_increases mi
    JOIN employees e ON mi.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN positions p ON e.position_id = p.id
    LEFT JOIN compensation_plans cp ON mi.plan_id = cp.id
    WHERE mi.status = 'Pending'
    ORDER BY mi.created_at DESC
    LIMIT 10
");

// Get budget utilization by department
$budgetUtilization = $db->fetchAll("
    SELECT 
        d.department_name,
        d.budget_allocation,
        COALESCE(SUM(mi.approved_amount), 0) as utilized_amount,
        ROUND((COALESCE(SUM(mi.approved_amount), 0) / d.budget_allocation) * 100, 2) as utilization_percentage
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id
    LEFT JOIN merit_increases mi ON e.id = mi.employee_id AND mi.status = 'Approved'
    GROUP BY d.id, d.department_name, d.budget_allocation
    ORDER BY utilization_percentage DESC
");

// Get compensation statistics
$compensationStats = $db->fetchOne("
    SELECT 
        COUNT(DISTINCT cp.id) as active_cycles,
        COUNT(DISTINCT mi.id) as pending_approvals,
        COUNT(DISTINCT mi.id) as total_merit_requests,
        SUM(cp.budget_allocated) as total_budget,
        SUM(cp.budget_utilized) as utilized_budget,
        ROUND((SUM(cp.budget_utilized) / SUM(cp.budget_allocated)) * 100, 2) as overall_utilization
    FROM compensation_plans cp
    LEFT JOIN merit_increases mi ON cp.id = mi.plan_id
    WHERE cp.cycle_start <= CURDATE() AND cp.cycle_end >= CURDATE()
");

// Get recent compensation activities
$recentActivities = $db->fetchAll("
    SELECT 
        al.action_type,
        al.table_affected,
        al.new_values,
        al.timestamp,
        CONCAT(e.first_name, ' ', e.last_name) as user_name
    FROM audit_logs al
    JOIN employees e ON al.user_id = e.id
    WHERE al.table_affected IN ('merit_increases', 'compensation_plans', 'pay_equity_reports')
    ORDER BY al.timestamp DESC
    LIMIT 15
");

// Get compensation trends
$compensationTrends = $db->fetchAll("
    SELECT 
        MONTH(cp.cycle_start) as month,
        YEAR(cp.cycle_start) as year,
        SUM(cp.budget_allocated) as budget_allocated,
        SUM(cp.budget_utilized) as budget_utilized
    FROM compensation_plans cp
    WHERE cp.cycle_start >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY YEAR(cp.cycle_start), MONTH(cp.cycle_start)
    ORDER BY year, month
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Compensation Dashboard</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Compensation Dashboard</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                Snapshot of active compensation cycles, pending approvals, and budget utilization
                            </p>
                        </div>

                        <!-- Key Metrics -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Active Cycles
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $compensationStats['active_cycles'] ?? 0; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-blue-600 dark:text-blue-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Pending
                                            Approvals</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $compensationStats['pending_approvals'] ?? 0; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Budget
                                            Utilization</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $compensationStats['overall_utilization'] ?? 0; ?>%
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-green-100 dark:bg-green-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-green-600 dark:text-green-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Budget
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($compensationStats['total_budget'] ?? 0, 0); ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-purple-100 dark:bg-purple-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-purple-600 dark:text-purple-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Active Compensation Cycles -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Active Compensation
                                    Cycles</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Plan Name</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Period</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Budget</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Utilized</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Status</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($activeCycles as $cycle): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($cycle['plan_name']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo date('M d', strtotime($cycle['cycle_start'])); ?> -
                                                    <?php echo date('M d, Y', strtotime($cycle['cycle_end'])); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($cycle['budget_allocated'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($cycle['budget_utilized'], 0); ?>
                                                    <span class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        (<?php echo $cycle['utilization_percentage']; ?>%)
                                                    </span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                                                    <?php
                                                    switch ($cycle['cycle_status']) {
                                                        case 'Active':
                                                            echo 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400';
                                                            break;
                                                        case 'Upcoming':
                                                            echo 'bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400';
                                                            break;
                                                        case 'Completed':
                                                            echo 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
                                                            break;
                                                    }
                                                    ?>">
                                                        <?php echo $cycle['cycle_status']; ?>
                                                    </span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                    <button onclick="viewCycle('<?php echo $cycle['id']; ?>')"
                                                        class="text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300">
                                                        View
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Pending Approvals -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Pending Approvals</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Employee</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Department</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Position</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Recommended</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Plan</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($pendingApprovals as $approval): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($approval['employee_name']); ?>
                                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($approval['employee_number']); ?>
                                                    </div>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($approval['department_name']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($approval['position_title']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($approval['recommended_amount'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($approval['plan_name']); ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                    <div class="flex space-x-2">
                                                        <button onclick="approveMerit('<?php echo $approval['id']; ?>')"
                                                            class="text-green-600 hover:text-green-900 dark:text-green-400 dark:hover:text-green-300">
                                                            Approve
                                                        </button>
                                                        <button onclick="rejectMerit('<?php echo $approval['id']; ?>')"
                                                            class="text-red-600 hover:text-red-900 dark:text-red-400 dark:hover:text-red-300">
                                                            Reject
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Budget Utilization Chart -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Budget Utilization
                                    by Department</h3>
                                <div class="space-y-4">
                                    <?php foreach ($budgetUtilization as $dept): ?>
                                        <div class="flex items-center justify-between">
                                            <div class="flex-1">
                                                <div class="flex items-center justify-between mb-1">
                                                    <span class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($dept['department_name']); ?>
                                                    </span>
                                                    <span class="text-sm text-[hsl(var(--muted-foreground))]">
                                                        <?php echo $dept['utilization_percentage']; ?>%
                                                    </span>
                                                </div>
                                                <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-2">
                                                    <div class="bg-blue-600 h-2 rounded-full"
                                                        style="width: <?php echo min($dept['utilization_percentage'], 100); ?>%">
                                                    </div>
                                                </div>
                                                <div
                                                    class="flex justify-between text-xs text-[hsl(var(--muted-foreground))] mt-1">
                                                    <span>₱<?php echo number_format($dept['utilized_amount'], 0); ?></span>
                                                    <span>₱<?php echo number_format($dept['budget_allocation'], 0); ?></span>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Compensation Trends
                                </h3>
                                <canvas id="compensationTrendsChart" width="400" height="200"></canvas>
                            </div>
                        </div>

                        <!-- Recent Activities -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Recent Activities</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Action</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Table</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Changes</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                User</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Time</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($recentActivities as $activity): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($activity['action_type']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($activity['table_affected']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($activity['new_values']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($activity['user_name']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo date('M d, Y H:i', strtotime($activity['timestamp'])); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </section>
                </main>
            </div>
        </div>
    </div>

    <script src="/HR4_COMPEN&INTELLI/shared/scripts.js"></script>
    <script>
        // Compensation Trends Chart
        const trendsData = <?php echo json_encode($compensationTrends); ?>;
        const ctx = document.getElementById('compensationTrendsChart').getContext('2d');
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: trendsData.map(item => {
                    const date = new Date(item.year, item.month - 1);
                    return date.toLocaleDateString('en-US', { month: 'short', year: 'numeric' });
                }),
                datasets: [{
                    label: 'Budget Allocated',
                    data: trendsData.map(item => item.budget_allocated),
                    borderColor: 'rgb(59, 130, 246)',
                    backgroundColor: 'rgba(59, 130, 246, 0.1)',
                    tension: 0.1
                }, {
                    label: 'Budget Utilized',
                    data: trendsData.map(item => item.budget_utilized),
                    borderColor: 'rgb(16, 185, 129)',
                    backgroundColor: 'rgba(16, 185, 129, 0.1)',
                    tension: 0.1
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        labels: {
                            color: getComputedStyle(document.documentElement).getPropertyValue('--foreground')
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            color: getComputedStyle(document.documentElement).getPropertyValue('--muted-foreground')
                        },
                        grid: {
                            color: getComputedStyle(document.documentElement).getPropertyValue('--border')
                        }
                    },
                    x: {
                        ticks: {
                            color: getComputedStyle(document.documentElement).getPropertyValue('--muted-foreground')
                        },
                        grid: {
                            color: getComputedStyle(document.documentElement).getPropertyValue('--border')
                        }
                    }
                }
            }
        });

        function viewCycle(cycleId) {
            // Create modal for cycle details with real data
            const modal = document.createElement('div');
            modal.className = 'fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50';
            modal.innerHTML = `
                <div class="bg-white dark:bg-gray-800 rounded-lg p-6 max-w-4xl w-full mx-4 max-h-[90vh] overflow-y-auto">
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Compensation Cycle Details</h3>
                        <button onclick="this.closest('.fixed').remove()" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                        </button>
                    </div>
                    <div id="cycleDetailsContent" class="space-y-4">
                        <div class="flex items-center justify-center py-8">
                            <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div>
                            <span class="ml-2 text-gray-600 dark:text-gray-300">Loading cycle details...</span>
                        </div>
                    </div>
                </div>
            `;
            document.body.appendChild(modal);

            // Load cycle details via AJAX
            fetch(`/HR4_COMPEN&INTELLI/api/compensation_cycle_details.php?id=${cycleId}`)
                .then(response => response.json())
                .then(data => {
                    const content = document.getElementById('cycleDetailsContent');
                    if (data.success) {
                        content.innerHTML = `
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div class="space-y-4">
                                    <div class="bg-gray-50 dark:bg-gray-700 p-4 rounded-lg">
                                        <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Plan Information</h4>
                                        <p class="text-sm text-gray-600 dark:text-gray-300"><strong>Name:</strong> ${data.cycle.plan_name}</p>
                                        <p class="text-sm text-gray-600 dark:text-gray-300"><strong>Period:</strong> ${data.cycle.cycle_start} to ${data.cycle.cycle_end}</p>
                                        <p class="text-sm text-gray-600 dark:text-gray-300"><strong>Status:</strong> <span class="px-2 py-1 rounded-full text-xs ${data.cycle.cycle_status === 'Active' ? 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400' : 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'}">${data.cycle.cycle_status}</span></p>
                                    </div>
                                    <div class="bg-gray-50 dark:bg-gray-700 p-4 rounded-lg">
                                        <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Budget Information</h4>
                                        <p class="text-sm text-gray-600 dark:text-gray-300"><strong>Allocated:</strong> ₱${Number(data.cycle.budget_allocated).toLocaleString()}</p>
                                        <p class="text-sm text-gray-600 dark:text-gray-300"><strong>Utilized:</strong> ₱${Number(data.cycle.budget_utilized).toLocaleString()}</p>
                                        <p class="text-sm text-gray-600 dark:text-gray-300"><strong>Remaining:</strong> ₱${Number(data.cycle.budget_allocated - data.cycle.budget_utilized).toLocaleString()}</p>
                                        <div class="mt-2">
                                            <div class="w-full bg-gray-200 dark:bg-gray-600 rounded-full h-2">
                                                <div class="bg-blue-600 h-2 rounded-full" style="width: ${data.cycle.utilization_percentage}%"></div>
                                            </div>
                                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">${data.cycle.utilization_percentage}% utilized</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="space-y-4">
                                    <div class="bg-gray-50 dark:bg-gray-700 p-4 rounded-lg">
                                        <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Merit Requests</h4>
                                        <p class="text-sm text-gray-600 dark:text-gray-300"><strong>Total Requests:</strong> ${data.merit_requests.total}</p>
                                        <p class="text-sm text-gray-600 dark:text-gray-300"><strong>Approved:</strong> ${data.merit_requests.approved}</p>
                                        <p class="text-sm text-gray-600 dark:text-gray-300"><strong>Pending:</strong> ${data.merit_requests.pending}</p>
                                        <p class="text-sm text-gray-600 dark:text-gray-300"><strong>Rejected:</strong> ${data.merit_requests.rejected}</p>
                                    </div>
                                    <div class="bg-gray-50 dark:bg-gray-700 p-4 rounded-lg">
                                        <h4 class="font-semibold text-gray-900 dark:text-white mb-2">Recent Activities</h4>
                                        <div class="space-y-2 max-h-32 overflow-y-auto">
                                            ${data.recent_activities.map(activity => `
                                                <div class="text-xs text-gray-600 dark:text-gray-300 border-l-2 border-blue-500 pl-2">
                                                    <strong>${activity.action_type}</strong> - ${activity.timestamp}
                                                </div>
                                            `).join('')}
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="flex justify-end space-x-2 mt-6">
                                <button onclick="exportCycleReport('${cycleId}')" class="px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500">
                                    Export Report
                                </button>
                                <button onclick="this.closest('.fixed').remove()" class="px-4 py-2 bg-gray-300 dark:bg-gray-600 text-gray-700 dark:text-gray-200 rounded-md hover:bg-gray-400 dark:hover:bg-gray-500">
                                    Close
                                </button>
                            </div>
                        `;
                    } else {
                        content.innerHTML = `
                            <div class="text-center py-8">
                                <p class="text-red-600 dark:text-red-400">Error loading cycle details: ${data.message}</p>
                                <button onclick="this.closest('.fixed').remove()" class="mt-4 px-4 py-2 bg-gray-300 dark:bg-gray-600 text-gray-700 dark:text-gray-200 rounded-md hover:bg-gray-400 dark:hover:bg-gray-500">
                                    Close
                                </button>
                            </div>
                        `;
                    }
                })
                .catch(error => {
                    const content = document.getElementById('cycleDetailsContent');
                    content.innerHTML = `
                        <div class="text-center py-8">
                            <p class="text-red-600 dark:text-red-400">Error loading cycle details. Please try again.</p>
                            <button onclick="this.closest('.fixed').remove()" class="mt-4 px-4 py-2 bg-gray-300 dark:bg-gray-600 text-gray-700 dark:text-gray-200 rounded-md hover:bg-gray-400 dark:hover:bg-gray-500">
                                Close
                            </button>
                        </div>
                    `;
                });
        }

        function approveMerit(meritId) {
            // Create enhanced approval modal
            const modal = document.createElement('div');
            modal.className = 'fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50';
            modal.innerHTML = `
                <div class="bg-white dark:bg-gray-800 rounded-lg p-6 max-w-md w-full mx-4">
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Approve Merit Increase</h3>
                        <button onclick="this.closest('.fixed').remove()" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                        </button>
                    </div>
                    <form id="approveMeritForm" class="space-y-4">
                        <input type="hidden" name="action" value="approve_merit">
                        <input type="hidden" name="merit_id" value="${meritId}">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Approved Amount</label>
                            <input type="number" name="approved_amount" required placeholder="Enter approved amount"
                                class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Comments (Optional)</label>
                            <textarea name="comments" rows="3" placeholder="Enter approval comments..."
                                class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
                        </div>
                        <div class="flex justify-end space-x-2">
                            <button type="button" onclick="this.closest('.fixed').remove()" 
                                class="px-4 py-2 bg-gray-300 dark:bg-gray-600 text-gray-700 dark:text-gray-200 rounded-md hover:bg-gray-400 dark:hover:bg-gray-500">
                                Cancel
                            </button>
                            <button type="submit" 
                                class="px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500">
                                Approve
                            </button>
                        </div>
                    </form>
                </div>
            `;
            document.body.appendChild(modal);

            // Handle form submission
            modal.querySelector('#approveMeritForm').addEventListener('submit', function (e) {
                e.preventDefault();
                const formData = new FormData(this);
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="approve_merit">
                    <input type="hidden" name="merit_id" value="${meritId}">
                    <input type="hidden" name="approved_amount" value="${formData.get('approved_amount')}">
                    <input type="hidden" name="comments" value="${formData.get('comments')}">
                `;
                document.body.appendChild(form);
                form.submit();
            });
        }

        function rejectMerit(meritId) {
            // Create enhanced rejection modal
            const modal = document.createElement('div');
            modal.className = 'fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50';
            modal.innerHTML = `
                <div class="bg-white dark:bg-gray-800 rounded-lg p-6 max-w-md w-full mx-4">
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Reject Merit Increase</h3>
                        <button onclick="this.closest('.fixed').remove()" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                        </button>
                    </div>
                    <form id="rejectMeritForm" class="space-y-4">
                        <input type="hidden" name="action" value="reject_merit">
                        <input type="hidden" name="merit_id" value="${meritId}">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Rejection Reason</label>
                            <textarea name="rejection_reason" rows="3" required placeholder="Enter reason for rejection..."
                                class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
                        </div>
                        <div class="flex justify-end space-x-2">
                            <button type="button" onclick="this.closest('.fixed').remove()" 
                                class="px-4 py-2 bg-gray-300 dark:bg-gray-600 text-gray-700 dark:text-gray-200 rounded-md hover:bg-gray-400 dark:hover:bg-gray-500">
                                Cancel
                            </button>
                            <button type="submit" 
                                class="px-4 py-2 bg-red-600 text-white rounded-md hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-500">
                                Reject
                            </button>
                        </div>
                    </form>
                </div>
            `;
            document.body.appendChild(modal);

            // Handle form submission
            modal.querySelector('#rejectMeritForm').addEventListener('submit', function (e) {
                e.preventDefault();
                const formData = new FormData(this);
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="reject_merit">
                    <input type="hidden" name="merit_id" value="${meritId}">
                    <input type="hidden" name="rejection_reason" value="${formData.get('rejection_reason')}">
                `;
                document.body.appendChild(form);
                form.submit();
            });
        }

        function exportCycleReport(cycleId) {
            // Export cycle report to PDF
            window.open(`/HR4_COMPEN&INTELLI/api/export_cycle_report.php?id=${cycleId}`, '_blank');
        }

        // Add real-time updates
        function refreshDashboard() {
            location.reload();
        }

        // Auto-refresh every 5 minutes
        setInterval(refreshDashboard, 300000);
    </script>
</body>

</html>