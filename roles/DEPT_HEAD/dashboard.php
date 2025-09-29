<?php
// Department Head - Dashboard (Team Overview)
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'dashboard';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Get department head's department ID
$deptHead = $db->fetchOne("
    SELECT d.id as department_id, d.department_name, d.budget_allocation
    FROM departments d 
    WHERE d.department_head_id = ?
", [$user['employee_id']]);

if (!$deptHead) {
    // If no department assigned, get first department as fallback
    $deptHead = $db->fetchOne("SELECT id as department_id, department_name, budget_allocation FROM departments LIMIT 1");
}

$departmentId = $deptHead['department_id'] ?? 1;

// Get team statistics
$teamStats = $db->fetchOne("
    SELECT 
        COUNT(e.id) as headcount,
        COUNT(CASE WHEN lr.status = 'Pending' THEN 1 END) as pending_leave_requests,
        COUNT(CASE WHEN pr.id IS NOT NULL AND pr.review_period_end >= CURDATE() THEN 1 END) as open_reviews,
        COALESCE(SUM(pe.basic_salary), 0) as monthly_cost
    FROM employees e
    LEFT JOIN leave_requests lr ON e.id = lr.employee_id AND lr.status = 'Pending'
    LEFT JOIN performance_reviews pr ON e.id = pr.employee_id AND pr.review_period_end >= CURDATE()
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    WHERE e.department_id = ? AND e.status = 'Active'
", [$departmentId]);

// Get team members with recent activities
$teamMembers = $db->fetchAll("
    SELECT 
        e.id,
        e.employee_number,
        e.first_name,
        e.last_name,
        p.position_title,
        ed.email,
        ed.contact_number,
        pe.basic_salary,
        pe.net_pay,
        CASE 
            WHEN lr.id IS NOT NULL AND lr.status = 'Pending' THEN 'On Leave Request'
            WHEN lr.id IS NOT NULL AND lr.status = 'Approved' THEN 'On Leave'
            ELSE 'Active'
        END as status
    FROM employees e
    LEFT JOIN positions p ON e.position_id = p.id
    LEFT JOIN employee_details ed ON e.id = ed.employee_id
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    LEFT JOIN leave_requests lr ON e.id = lr.employee_id AND lr.status IN ('Pending', 'Approved')
    WHERE e.department_id = ? AND e.status = 'Active'
    ORDER BY e.first_name, e.last_name
    LIMIT 10
", [$departmentId]);

// Get recent leave requests
$recentLeaveRequests = $db->fetchAll("
    SELECT 
        lr.id,
        lr.start_date,
        lr.end_date,
        lr.status,
        lp.leave_type,
        e.employee_number,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name
    FROM leave_requests lr
    JOIN employees e ON lr.employee_id = e.id
    JOIN leave_policies lp ON lr.policy_id = lp.id
    WHERE e.department_id = ?
    ORDER BY lr.created_at DESC
    LIMIT 5
", [$departmentId]);

// Get performance review data
$performanceData = $db->fetchAll("
    SELECT 
        pr.id,
        pr.rating,
        pr.feedback,
        pr.review_period_start,
        pr.review_period_end,
        e.employee_number,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name
    FROM performance_reviews pr
    JOIN employees e ON pr.employee_id = e.id
    WHERE e.department_id = ?
    ORDER BY pr.review_period_end DESC
    LIMIT 5
", [$departmentId]);

// Get department budget utilization
$budgetUtilization = $db->fetchOne("
    SELECT 
        d.budget_allocation,
        COALESCE(SUM(pe.basic_salary), 0) as utilized_amount,
        CASE 
            WHEN d.budget_allocation > 0 THEN (COALESCE(SUM(pe.basic_salary), 0) / d.budget_allocation) * 100
            ELSE 0
        END as utilization_percentage
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id AND e.status = 'Active'
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    WHERE d.id = ?
    GROUP BY d.id, d.budget_allocation
", [$departmentId]);

// Get team performance summary
$teamPerformance = $db->fetchOne("
    SELECT 
        AVG(pr.rating) as avg_rating,
        COUNT(pr.id) as total_reviews,
        COUNT(CASE WHEN pr.rating >= 4.0 THEN 1 END) as high_performers,
        COUNT(CASE WHEN pr.rating < 3.0 THEN 1 END) as low_performers
    FROM employees e
    LEFT JOIN performance_reviews pr ON e.id = pr.employee_id
    WHERE e.department_id = ? AND e.status = 'Active'
", [$departmentId]);

// Get leave statistics
$leaveStats = $db->fetchOne("
    SELECT 
        COUNT(lr.id) as total_leave_requests,
        COUNT(CASE WHEN lr.status = 'Pending' THEN 1 END) as pending_requests,
        COUNT(CASE WHEN lr.status = 'Approved' THEN 1 END) as approved_requests,
        COUNT(CASE WHEN lr.status = 'Rejected' THEN 1 END) as rejected_requests,
        AVG(DATEDIFF(lr.end_date, lr.start_date) + 1) as avg_leave_duration
    FROM leave_requests lr
    JOIN employees e ON lr.employee_id = e.id
    WHERE e.department_id = ? AND lr.created_at >= DATE_SUB(NOW(), INTERVAL 3 MONTH)
", [$departmentId]);

// Get recent team activities
$recentActivities = $db->fetchAll("
    SELECT 
        'Leave Request' as activity_type,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        CONCAT('Submitted ', lp.leave_type, ' leave request') as description,
        lr.created_at as activity_date,
        lr.status as status
    FROM leave_requests lr
    JOIN employees e ON lr.employee_id = e.id
    JOIN leave_policies lp ON lr.policy_id = lp.id
    WHERE e.department_id = ?
    
    UNION ALL
    
    SELECT 
        'Performance Review' as activity_type,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        CONCAT('Performance review completed - Rating: ', pr.rating) as description,
        pr.updated_at as activity_date,
        'Completed' as status
    FROM performance_reviews pr
    JOIN employees e ON pr.employee_id = e.id
    WHERE e.department_id = ?
    
    ORDER BY activity_date DESC
    LIMIT 10
", [$departmentId, $departmentId]);

// Get team attendance summary
$attendanceSummary = $db->fetchOne("
    SELECT 
        COUNT(DISTINCT e.id) as total_employees,
        COUNT(CASE WHEN lr.status = 'Approved' AND CURDATE() BETWEEN lr.start_date AND lr.end_date THEN 1 END) as on_leave_today,
        COUNT(CASE WHEN lr.status = 'Pending' THEN 1 END) as pending_leave_today
    FROM employees e
    LEFT JOIN leave_requests lr ON e.id = lr.employee_id 
        AND (CURDATE() BETWEEN lr.start_date AND lr.end_date OR lr.status = 'Pending')
    WHERE e.department_id = ? AND e.status = 'Active'
", [$departmentId]);

// Get upcoming birthdays
$upcomingBirthdays = $db->fetchAll("
    SELECT 
        e.id,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        ed.birth_date,
        DATEDIFF(DATE_ADD(ed.birth_date, INTERVAL YEAR(CURDATE()) - YEAR(ed.birth_date) + (CASE WHEN MONTH(ed.birth_date) < MONTH(CURDATE()) OR (MONTH(ed.birth_date) = MONTH(CURDATE()) AND DAY(ed.birth_date) < DAY(CURDATE())) THEN 1 ELSE 0 END) YEAR), CURDATE()) as days_until_birthday
    FROM employees e
    JOIN employee_details ed ON e.id = ed.employee_id
    WHERE e.department_id = ? AND e.status = 'Active'
    HAVING days_until_birthday BETWEEN 0 AND 30
    ORDER BY days_until_birthday ASC
    LIMIT 5
", [$departmentId]);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Team Overview</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Team Overview</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                <?php echo htmlspecialchars($deptHead['department_name'] ?? 'Department'); ?> -
                                Snapshot of team headcount, leave status, performance tasks
                            </p>
                        </div>

                        <!-- Key Metrics -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Headcount</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $teamStats['headcount'] ?? 0; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Pending Leave
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $teamStats['pending_leave_requests'] ?? 0; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-orange-100 dark:bg-orange-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-orange-600 dark:text-orange-400" fill="none"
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Open Reviews
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $teamStats['open_reviews'] ?? 0; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Monthly Cost
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($teamStats['monthly_cost'] ?? 0, 0); ?>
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

                        <!-- Budget Utilization -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Budget Utilization</h3>
                            <div class="space-y-4">
                                <div class="flex justify-between text-sm">
                                    <span class="text-[hsl(var(--muted-foreground))]">Utilized</span>
                                    <span class="font-medium text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($budgetUtilization['utilized_amount'] ?? 0, 0); ?> /
                                        ₱<?php echo number_format($budgetUtilization['budget_allocation'] ?? 0, 0); ?>
                                    </span>
                                </div>
                                <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-2">
                                    <div class="bg-blue-600 h-2 rounded-full transition-all duration-300"
                                        style="width: <?php echo min($budgetUtilization['utilization_percentage'] ?? 0, 100); ?>%">
                                    </div>
                                </div>
                                <div class="text-right text-sm text-[hsl(var(--muted-foreground))]">
                                    <?php echo number_format($budgetUtilization['utilization_percentage'] ?? 0, 1); ?>%
                                    utilized
                                </div>
                            </div>
                        </div>

                        <!-- Team Members and Recent Activities -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Team Members -->
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between mb-4">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Team Members</h3>
                                    <a href="?page=team"
                                        class="text-sm text-blue-600 dark:text-blue-400 hover:underline">View All</a>
                                </div>
                                <div class="space-y-3">
                                    <?php foreach ($teamMembers as $member): ?>
                                        <div
                                            class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div class="flex items-center space-x-3">
                                                <div
                                                    class="h-8 w-8 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                                    <span class="text-xs font-medium text-blue-600 dark:text-blue-400">
                                                        <?php echo strtoupper(substr($member['first_name'], 0, 1) . substr($member['last_name'], 0, 1)); ?>
                                                    </span>
                                                </div>
                                                <div>
                                                    <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name']); ?>
                                                    </p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($member['position_title']); ?>
                                                    </p>
                                                </div>
                                            </div>
                                            <div class="text-right">
                                                <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium
                                                <?php
                                                switch ($member['status']) {
                                                    case 'On Leave Request':
                                                        echo 'bg-orange-100 text-orange-800 dark:bg-orange-900/20 dark:text-orange-400';
                                                        break;
                                                    case 'On Leave':
                                                        echo 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400';
                                                        break;
                                                    default:
                                                        echo 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400';
                                                }
                                                ?>">
                                                    <?php echo $member['status']; ?>
                                                </span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- Recent Leave Requests -->
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between mb-4">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Recent Leave
                                        Requests</h3>
                                    <a href="?page=leave"
                                        class="text-sm text-blue-600 dark:text-blue-400 hover:underline">View All</a>
                                </div>
                                <div class="space-y-3">
                                    <?php foreach ($recentLeaveRequests as $request): ?>
                                        <div
                                            class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($request['employee_name']); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($request['leave_type']); ?> -
                                                    <?php echo date('M j', strtotime($request['start_date'])); ?> to
                                                    <?php echo date('M j', strtotime($request['end_date'])); ?>
                                                </p>
                                            </div>
                                            <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium
                                            <?php
                                            switch ($request['status']) {
                                                case 'Pending':
                                                    echo 'bg-orange-100 text-orange-800 dark:bg-orange-900/20 dark:text-orange-400';
                                                    break;
                                                case 'Approved':
                                                    echo 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400';
                                                    break;
                                                case 'Rejected':
                                                    echo 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400';
                                                    break;
                                                default:
                                                    echo 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
                                            }
                                            ?>">
                                                <?php echo $request['status']; ?>
                                            </span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Team Performance Summary -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Team Performance
                                Summary</h3>
                            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Average Rating</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo number_format($teamPerformance['avg_rating'] ?? 0, 1); ?>/5.0
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Total Reviews</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $teamPerformance['total_reviews'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">High Performers</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $teamPerformance['high_performers'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Needs Improvement</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $teamPerformance['low_performers'] ?? 0; ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Leave Statistics -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Leave Statistics (Last
                                3 Months)</h3>
                            <div class="grid grid-cols-1 md:grid-cols-5 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Total Requests</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $leaveStats['total_leave_requests'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Pending</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $leaveStats['pending_requests'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Approved</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $leaveStats['approved_requests'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Rejected</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $leaveStats['rejected_requests'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Avg Duration</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo number_format($leaveStats['avg_leave_duration'] ?? 0, 1); ?> days
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Team Attendance Today -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Team Attendance Today
                            </h3>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Total Employees</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $attendanceSummary['total_employees'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">On Leave Today</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $attendanceSummary['on_leave_today'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Pending Leave</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $attendanceSummary['pending_leave_today'] ?? 0; ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Upcoming Birthdays -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Upcoming Birthdays
                                (Next 30 Days)</h3>
                            <div class="space-y-3">
                                <?php if (empty($upcomingBirthdays)): ?>
                                    <div class="text-center text-[hsl(var(--muted-foreground))] py-4">
                                        <svg class="mx-auto h-8 w-8 text-gray-400" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z">
                                            </path>
                                        </svg>
                                        <p class="mt-2 text-sm">No upcoming birthdays</p>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($upcomingBirthdays as $birthday): ?>
                                        <div class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div class="flex items-center space-x-3">
                                                <div
                                                    class="h-8 w-8 rounded-full bg-pink-100 dark:bg-pink-900/20 flex items-center justify-center">
                                                    <svg class="h-4 w-4 text-pink-600 dark:text-pink-400" fill="none"
                                                        stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                            d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z">
                                                        </path>
                                                    </svg>
                                                </div>
                                                <div>
                                                    <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($birthday['employee_name']); ?>
                                                    </p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        <?php echo date('M j', strtotime($birthday['birth_date'])); ?>
                                                    </p>
                                                </div>
                                            </div>
                                            <div class="text-right">
                                                <span class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo $birthday['days_until_birthday']; ?> days
                                                </span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Recent Team Activities -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Recent Team Activities
                            </h3>
                            <div class="space-y-3">
                                <?php foreach ($recentActivities as $activity): ?>
                                    <div class="flex items-start space-x-3 p-3 rounded-lg bg-[hsl(var(--muted))]">
                                        <div class="flex-shrink-0">
                                            <?php
                                            $activityIcon = match ($activity['activity_type']) {
                                                'Leave Request' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z',
                                                'Performance Review' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z',
                                                default => 'M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z'
                                            };
                                            $activityColor = match ($activity['activity_type']) {
                                                'Leave Request' => 'text-blue-600 dark:text-blue-400',
                                                'Performance Review' => 'text-green-600 dark:text-green-400',
                                                default => 'text-gray-600 dark:text-gray-400'
                                            };
                                            ?>
                                            <div
                                                class="h-6 w-6 rounded-full bg-gray-100 dark:bg-gray-800 flex items-center justify-center">
                                                <svg class="h-3 w-3 <?php echo $activityColor; ?>" fill="none"
                                                    stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="<?php echo $activityIcon; ?>"></path>
                                                </svg>
                                            </div>
                                        </div>
                                        <div class="flex-1 min-w-0">
                                            <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                <?php echo htmlspecialchars($activity['employee_name']); ?>
                                            </p>
                                            <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                                <?php echo htmlspecialchars($activity['description']); ?>
                                            </p>
                                            <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                <?php echo date('M j, Y g:i A', strtotime($activity['activity_date'])); ?>
                                            </p>
                                        </div>
                                        <div class="flex-shrink-0">
                                            <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium
                                            <?php
                                            switch ($activity['status']) {
                                                case 'Pending':
                                                    echo 'bg-orange-100 text-orange-800 dark:bg-orange-900/20 dark:text-orange-400';
                                                    break;
                                                case 'Approved':
                                                case 'Completed':
                                                    echo 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400';
                                                    break;
                                                case 'Rejected':
                                                    echo 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400';
                                                    break;
                                                default:
                                                    echo 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
                                            }
                                            ?>">
                                                <?php echo $activity['status']; ?>
                                            </span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Performance Reviews -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <div class="flex items-center justify-between mb-4">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Recent Performance
                                    Reviews</h3>
                                <a href="?page=performance"
                                    class="text-sm text-blue-600 dark:text-blue-400 hover:underline">View All</a>
                            </div>
                            <div class="space-y-3">
                                <?php foreach ($performanceData as $review): ?>
                                    <div class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                        <div>
                                            <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                <?php echo htmlspecialchars($review['employee_name']); ?>
                                            </p>
                                            <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                Period:
                                                <?php echo date('M j', strtotime($review['review_period_start'])); ?> -
                                                <?php echo date('M j, Y', strtotime($review['review_period_end'])); ?>
                                            </p>
                                        </div>
                                        <div class="text-right">
                                            <div class="flex items-center space-x-2">
                                                <span class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo number_format($review['rating'], 1); ?>/5.0
                                                </span>
                                                <div class="flex space-x-1">
                                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                                        <div
                                                            class="h-2 w-2 rounded-full <?php echo $i <= $review['rating'] ? 'bg-yellow-400' : 'bg-gray-200 dark:bg-gray-700'; ?>">
                                                        </div>
                                                    <?php endfor; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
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