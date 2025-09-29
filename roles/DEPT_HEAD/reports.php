<?php
// Department Head - Department Reports
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'reports';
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

// Get report parameters
$reportType = $_GET['report_type'] ?? 'headcount';
$dateFrom = $_GET['date_from'] ?? date('Y-m-01'); // First day of current month
$dateTo = $_GET['date_to'] ?? date('Y-m-t'); // Last day of current month

// Generate reports based on type
$reportData = [];
$reportTitle = '';

switch ($reportType) {
    case 'headcount':
        $reportTitle = 'Team Headcount Report';
        $reportData = $db->fetchAll("
            SELECT 
                e.id,
                e.employee_number,
                CONCAT(e.first_name, ' ', e.last_name) as employee_name,
                p.position_title,
                e.hire_date,
                e.status,
                ed.email,
                ed.contact_number,
                pe.basic_salary,
                pe.net_pay
            FROM employees e
            LEFT JOIN positions p ON e.position_id = p.id
            LEFT JOIN employee_details ed ON e.id = ed.employee_id
            LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
            WHERE e.department_id = ?
            ORDER BY e.first_name, e.last_name
        ", [$departmentId]);
        break;

    case 'leave_history':
        $reportTitle = 'Leave History Report';
        $reportData = $db->fetchAll("
            SELECT 
                lr.id,
                lr.start_date,
                lr.end_date,
                lr.status,
                lr.created_at,
                lp.leave_type,
                lp.policy_name,
                e.employee_number,
                CONCAT(e.first_name, ' ', e.last_name) as employee_name,
                DATEDIFF(lr.end_date, lr.start_date) + 1 as days_requested
            FROM leave_requests lr
            JOIN employees e ON lr.employee_id = e.id
            JOIN leave_policies lp ON lr.policy_id = lp.id
            WHERE e.department_id = ? 
            AND lr.start_date BETWEEN ? AND ?
            ORDER BY lr.start_date DESC
        ", [$departmentId, $dateFrom, $dateTo]);
        break;

    case 'performance_outcomes':
        $reportTitle = 'Performance Outcomes Report';
        $reportData = $db->fetchAll("
            SELECT 
                pr.id,
                pr.review_period_start,
                pr.review_period_end,
                pr.rating,
                pr.feedback,
                e.employee_number,
                CONCAT(e.first_name, ' ', e.last_name) as employee_name,
                CONCAT(r.first_name, ' ', r.last_name) as reviewer_name
            FROM performance_reviews pr
            JOIN employees e ON pr.employee_id = e.id
            LEFT JOIN users u ON pr.reviewer_id = u.id
            LEFT JOIN employees r ON u.employee_id = r.id
            WHERE e.department_id = ?
            AND pr.review_period_start BETWEEN ? AND ?
            ORDER BY pr.review_period_end DESC
        ", [$departmentId, $dateFrom, $dateTo]);
        break;

    case 'attendance_summary':
        $reportTitle = 'Attendance Summary Report';
        $reportData = $db->fetchAll("
            SELECT 
                e.id,
                e.employee_number,
                CONCAT(e.first_name, ' ', e.last_name) as employee_name,
                p.position_title,
                COUNT(ar.id) as total_days,
                COUNT(CASE WHEN ar.status = 'Present' THEN 1 END) as present_days,
                COUNT(CASE WHEN ar.status = 'Absent' THEN 1 END) as absent_days,
                COUNT(CASE WHEN ar.status = 'Late' THEN 1 END) as late_days,
                ROUND((COUNT(CASE WHEN ar.status = 'Present' THEN 1 END) / COUNT(ar.id)) * 100, 2) as attendance_rate
            FROM employees e
            LEFT JOIN positions p ON e.position_id = p.id
            LEFT JOIN attendance_records ar ON e.id = ar.employee_id 
                AND ar.attendance_date BETWEEN ? AND ?
            WHERE e.department_id = ? AND e.status = 'Active'
            GROUP BY e.id, e.employee_number, e.first_name, e.last_name, p.position_title
            ORDER BY e.first_name, e.last_name
        ", [$dateFrom, $dateTo, $departmentId]);
        break;
}

// Get department summary statistics
$deptSummary = $db->fetchOne("
    SELECT 
        COUNT(e.id) as total_employees,
        COUNT(CASE WHEN e.status = 'Active' THEN 1 END) as active_employees,
        COUNT(CASE WHEN e.status = 'Inactive' THEN 1 END) as inactive_employees,
        COUNT(CASE WHEN e.status = 'Resigned' THEN 1 END) as resigned_employees,
        COUNT(CASE WHEN e.status = 'Terminated' THEN 1 END) as terminated_employees,
        COUNT(CASE WHEN e.status = 'Retired' THEN 1 END) as retired_employees,
        COALESCE(AVG(pe.basic_salary), 0) as avg_salary,
        COALESCE(SUM(pe.basic_salary), 0) as total_salary_cost
    FROM employees e
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    WHERE e.department_id = ?
", [$departmentId]);

// Get recent activities for context
$recentActivities = $db->fetchAll("
    SELECT 
        'Leave Request' as activity_type,
        lr.created_at as activity_date,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        lp.leave_type as description,
        lr.status as status
    FROM leave_requests lr
    JOIN employees e ON lr.employee_id = e.id
    JOIN leave_policies lp ON lr.policy_id = lp.id
    WHERE e.department_id = ?
    AND lr.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    
    UNION ALL
    
    SELECT 
        'Performance Review' as activity_type,
        pr.created_at as activity_date,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        CONCAT('Review Period: ', DATE_FORMAT(pr.review_period_start, '%M %Y')) as description,
        CASE WHEN pr.rating IS NOT NULL THEN 'Completed' ELSE 'Pending' END as status
    FROM performance_reviews pr
    JOIN employees e ON pr.employee_id = e.id
    WHERE e.department_id = ?
    AND pr.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    
    ORDER BY activity_date DESC
    LIMIT 10
", [$departmentId, $departmentId]);

// Get department performance metrics
$performanceMetrics = $db->fetchOne("
    SELECT 
        COUNT(pr.id) as total_reviews,
        COUNT(CASE WHEN pr.rating >= 4.0 THEN 1 END) as high_performers,
        COUNT(CASE WHEN pr.rating BETWEEN 3.0 AND 3.9 THEN 1 END) as average_performers,
        COUNT(CASE WHEN pr.rating < 3.0 THEN 1 END) as low_performers,
        COALESCE(AVG(pr.rating), 0) as avg_rating,
        COUNT(CASE WHEN pr.rating IS NULL THEN 1 END) as pending_reviews
    FROM performance_reviews pr
    JOIN employees e ON pr.employee_id = e.id
    WHERE e.department_id = ?
    AND pr.review_period_start >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
", [$departmentId]);

// Get leave statistics
$leaveStats = $db->fetchOne("
    SELECT 
        COUNT(lr.id) as total_requests,
        COUNT(CASE WHEN lr.status = 'Approved' THEN 1 END) as approved_requests,
        COUNT(CASE WHEN lr.status = 'Pending' THEN 1 END) as pending_requests,
        COUNT(CASE WHEN lr.status = 'Rejected' THEN 1 END) as rejected_requests,
        COALESCE(SUM(CASE WHEN lr.status = 'Approved' THEN DATEDIFF(lr.end_date, lr.start_date) + 1 END), 0) as total_leave_days,
        COALESCE(AVG(CASE WHEN lr.status = 'Approved' THEN DATEDIFF(lr.end_date, lr.start_date) + 1 END), 0) as avg_leave_days
    FROM leave_requests lr
    JOIN employees e ON lr.employee_id = e.id
    WHERE e.department_id = ?
    AND lr.start_date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
", [$departmentId]);

// Get attendance statistics
$attendanceStats = $db->fetchOne("
    SELECT 
        COUNT(ar.id) as total_records,
        COUNT(CASE WHEN ar.status = 'Present' THEN 1 END) as present_days,
        COUNT(CASE WHEN ar.status = 'Absent' THEN 1 END) as absent_days,
        COUNT(CASE WHEN ar.status = 'Late' THEN 1 END) as late_days,
        ROUND((COUNT(CASE WHEN ar.status = 'Present' THEN 1 END) / COUNT(ar.id)) * 100, 2) as overall_attendance_rate
    FROM attendance_records ar
    JOIN employees e ON ar.employee_id = e.id
    WHERE e.department_id = ?
    AND ar.attendance_date >= DATE_SUB(NOW(), INTERVAL 3 MONTH)
", [$departmentId]);

// Get cost analysis
$costAnalysis = $db->fetchOne("
    SELECT 
        COALESCE(SUM(pe.basic_salary), 0) as total_salary_cost,
        COALESCE(SUM(pe.overtime), 0) as total_overtime_cost,
        COALESCE(SUM(sc.amount), 0) as total_allowance_cost,
        COALESCE(SUM(pe.net_pay), 0) as total_net_pay,
        COALESCE(AVG(pe.basic_salary), 0) as avg_salary,
        COUNT(e.id) as total_employees
    FROM employees e
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    LEFT JOIN salary_components sc ON e.id = sc.employee_id
    WHERE e.department_id = ? AND e.status = 'Active'
", [$departmentId]);

// Get department trends (last 6 months)
$departmentTrends = $db->fetchAll("
    SELECT 
        DATE_FORMAT(pr.review_period_start, '%Y-%m') as month,
        COUNT(pr.id) as review_count,
        COALESCE(AVG(pr.rating), 0) as avg_rating
    FROM performance_reviews pr
    JOIN employees e ON pr.employee_id = e.id
    WHERE e.department_id = ?
    AND pr.review_period_start >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(pr.review_period_start, '%Y-%m')
    ORDER BY month DESC
", [$departmentId]);

// Get top performers
$topPerformers = $db->fetchAll("
    SELECT 
        e.id,
        e.first_name,
        e.last_name,
        p.position_title,
        pr.rating,
        pr.review_period_start,
        pr.review_period_end
    FROM performance_reviews pr
    JOIN employees e ON pr.employee_id = e.id
    LEFT JOIN positions p ON e.position_id = p.id
    WHERE e.department_id = ?
    AND pr.rating >= 4.0
    AND pr.review_period_start >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    ORDER BY pr.rating DESC, pr.review_period_end DESC
    LIMIT 5
", [$departmentId]);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Department Reports</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Department Reports</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                <?php echo htmlspecialchars($deptHead['department_name'] ?? 'Department'); ?> -
                                Generate reports (team headcount, leave history, performance outcomes)
                            </p>
                        </div>

                        <!-- Department Summary -->
                        <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-6 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-blue-600 dark:text-blue-400">
                                        <?php echo $deptSummary['total_employees'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Total</div>
                                </div>
                            </div>
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-green-600 dark:text-green-400">
                                        <?php echo $deptSummary['active_employees'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Active</div>
                                </div>
                            </div>
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-gray-600 dark:text-gray-400">
                                        <?php echo $deptSummary['inactive_employees'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Inactive</div>
                                </div>
                            </div>
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-blue-600 dark:text-blue-400">
                                        <?php echo $deptSummary['resigned_employees'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Resigned</div>
                                </div>
                            </div>
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-red-600 dark:text-red-400">
                                        <?php echo $deptSummary['terminated_employees'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Terminated</div>
                                </div>
                            </div>
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-purple-600 dark:text-purple-400">
                                        <?php echo $deptSummary['retired_employees'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Retired</div>
                                </div>
                            </div>
                        </div>

                        <!-- Report Controls -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                            <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                                <input type="hidden" name="page" value="reports">

                                <div>
                                    <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Report
                                        Type</label>
                                    <select name="report_type"
                                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <option value="headcount" <?php echo $reportType === 'headcount' ? 'selected' : ''; ?>>Team Headcount</option>
                                        <option value="leave_history" <?php echo $reportType === 'leave_history' ? 'selected' : ''; ?>>Leave History</option>
                                        <option value="performance_outcomes" <?php echo $reportType === 'performance_outcomes' ? 'selected' : ''; ?>>Performance
                                            Outcomes</option>
                                        <option value="attendance_summary" <?php echo $reportType === 'attendance_summary' ? 'selected' : ''; ?>>Attendance Summary</option>
                                    </select>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">From
                                        Date</label>
                                    <input type="date" name="date_from"
                                        value="<?php echo htmlspecialchars($dateFrom); ?>"
                                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-blue-500">
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">To
                                        Date</label>
                                    <input type="date" name="date_to" value="<?php echo htmlspecialchars($dateTo); ?>"
                                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-blue-500">
                                </div>

                                <div class="flex items-end">
                                    <button type="submit"
                                        class="w-full px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        Generate Report
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- Report Results -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <div class="flex items-center justify-between">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">
                                        <?php echo $reportTitle; ?> (<?php echo count($reportData); ?> records)
                                    </h3>
                                    <div class="flex space-x-2">
                                        <button onclick="exportToCSV()"
                                            class="px-3 py-1 text-sm bg-green-600 text-white rounded hover:bg-green-700">
                                            Export CSV
                                        </button>
                                        <button onclick="printReport()"
                                            class="px-3 py-1 text-sm bg-blue-600 text-white rounded hover:bg-blue-700">
                                            Print
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <?php if (empty($reportData)): ?>
                                <div class="p-8 text-center text-[hsl(var(--muted-foreground))]">
                                    <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                        </path>
                                    </svg>
                                    <p class="mt-2">No data found for the selected criteria</p>
                                </div>
                            <?php else: ?>
                                <div class="overflow-x-auto">
                                    <table class="min-w-full divide-y divide-[hsl(var(--border))]" id="reportTable">
                                        <thead class="bg-[hsl(var(--secondary))]">
                                            <tr>
                                                <?php if ($reportType === 'headcount'): ?>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Employee</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Position</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Hire Date</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Status</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Salary</th>
                                                <?php elseif ($reportType === 'leave_history'): ?>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Employee</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Leave Type</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Dates</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Days</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Status</th>
                                                <?php elseif ($reportType === 'performance_outcomes'): ?>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Employee</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Review Period</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Rating</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Reviewer</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Feedback</th>
                                                <?php elseif ($reportType === 'attendance_summary'): ?>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Employee</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Position</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Present</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Absent</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Late</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Rate</th>
                                                <?php endif; ?>
                                            </tr>
                                        </thead>
                                        <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                            <?php foreach ($reportData as $row): ?>
                                                <tr class="hover:bg-[hsl(var(--muted))]">
                                                    <?php if ($reportType === 'headcount'): ?>
                                                        <td class="px-6 py-4 whitespace-nowrap">
                                                            <div class="flex items-center">
                                                                <div
                                                                    class="h-8 w-8 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                                                    <span
                                                                        class="text-xs font-medium text-blue-600 dark:text-blue-400">
                                                                        <?php echo strtoupper(substr($row['employee_name'], 0, 1)); ?>
                                                                    </span>
                                                                </div>
                                                                <div class="ml-3">
                                                                    <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                                        <?php echo htmlspecialchars($row['employee_name']); ?>
                                                                    </div>
                                                                    <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                                        <?php echo htmlspecialchars($row['employee_number']); ?>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </td>
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($row['position_title'] ?? 'N/A'); ?>
                                                        </td>
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                            <?php echo date('M j, Y', strtotime($row['hire_date'])); ?>
                                                        </td>
                                                        <td class="px-6 py-4 whitespace-nowrap">
                                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                                                            <?php
                                                            switch ($row['status']) {
                                                                case 'Active':
                                                                    echo 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400';
                                                                    break;
                                                                case 'Inactive':
                                                                    echo 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
                                                                    break;
                                                                case 'Resigned':
                                                                    echo 'bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400';
                                                                    break;
                                                                case 'Terminated':
                                                                    echo 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400';
                                                                    break;
                                                                case 'Retired':
                                                                    echo 'bg-purple-100 text-purple-800 dark:bg-purple-900/20 dark:text-purple-400';
                                                                    break;
                                                                default:
                                                                    echo 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
                                                            }
                                                            ?>">
                                                                <?php echo $row['status']; ?>
                                                            </span>
                                                        </td>
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                            ₱<?php echo number_format($row['basic_salary'] ?? 0, 0); ?>
                                                        </td>
                                                    <?php elseif ($reportType === 'leave_history'): ?>
                                                        <td class="px-6 py-4 whitespace-nowrap">
                                                            <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                                <?php echo htmlspecialchars($row['employee_name']); ?>
                                                            </div>
                                                            <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                                <?php echo htmlspecialchars($row['employee_number']); ?>
                                                            </div>
                                                        </td>
                                                        <td class="px-6 py-4 whitespace-nowrap">
                                                            <div class="text-sm text-[hsl(var(--foreground))]">
                                                                <?php echo htmlspecialchars($row['leave_type']); ?>
                                                            </div>
                                                            <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                                <?php echo htmlspecialchars($row['policy_name']); ?>
                                                            </div>
                                                        </td>
                                                        <td class="px-6 py-4 whitespace-nowrap">
                                                            <div class="text-sm text-[hsl(var(--foreground))]">
                                                                <?php echo date('M j, Y', strtotime($row['start_date'])); ?>
                                                            </div>
                                                            <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                                to <?php echo date('M j, Y', strtotime($row['end_date'])); ?>
                                                            </div>
                                                        </td>
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                            <?php echo $row['days_requested']; ?> days
                                                        </td>
                                                        <td class="px-6 py-4 whitespace-nowrap">
                                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                                                            <?php
                                                            switch ($row['status']) {
                                                                case 'Pending':
                                                                    echo 'bg-orange-100 text-orange-800 dark:bg-orange-900/20 dark:text-orange-400';
                                                                    break;
                                                                case 'Approved':
                                                                    echo 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400';
                                                                    break;
                                                                case 'Rejected':
                                                                    echo 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400';
                                                                    break;
                                                                case 'Cancelled':
                                                                    echo 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
                                                                    break;
                                                                default:
                                                                    echo 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
                                                            }
                                                            ?>">
                                                                <?php echo $row['status']; ?>
                                                            </span>
                                                        </td>
                                                    <?php elseif ($reportType === 'performance_outcomes'): ?>
                                                        <td class="px-6 py-4 whitespace-nowrap">
                                                            <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                                <?php echo htmlspecialchars($row['employee_name']); ?>
                                                            </div>
                                                            <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                                <?php echo htmlspecialchars($row['employee_number']); ?>
                                                            </div>
                                                        </td>
                                                        <td class="px-6 py-4 whitespace-nowrap">
                                                            <div class="text-sm text-[hsl(var(--foreground))]">
                                                                <?php echo date('M j', strtotime($row['review_period_start'])); ?> -
                                                                <?php echo date('M j, Y', strtotime($row['review_period_end'])); ?>
                                                            </div>
                                                        </td>
                                                        <td class="px-6 py-4 whitespace-nowrap">
                                                            <div class="flex items-center">
                                                                <div class="flex space-x-1">
                                                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                                                        <div
                                                                            class="h-2 w-2 rounded-full <?php echo $i <= ($row['rating'] ?? 0) ? 'bg-yellow-400' : 'bg-gray-200 dark:bg-gray-700'; ?>">
                                                                        </div>
                                                                    <?php endfor; ?>
                                                                </div>
                                                                <span class="ml-2 text-sm text-[hsl(var(--muted-foreground))]">
                                                                    <?php echo number_format($row['rating'] ?? 0, 1); ?>/5.0
                                                                </span>
                                                            </div>
                                                        </td>
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($row['reviewer_name'] ?? 'N/A'); ?>
                                                        </td>
                                                        <td class="px-6 py-4 text-sm text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars(substr($row['feedback'] ?? 'No feedback', 0, 50)) . (strlen($row['feedback'] ?? '') > 50 ? '...' : ''); ?>
                                                        </td>
                                                    <?php elseif ($reportType === 'attendance_summary'): ?>
                                                        <td class="px-6 py-4 whitespace-nowrap">
                                                            <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                                <?php echo htmlspecialchars($row['employee_name']); ?>
                                                            </div>
                                                            <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                                <?php echo htmlspecialchars($row['employee_number']); ?>
                                                            </div>
                                                        </td>
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($row['position_title'] ?? 'N/A'); ?>
                                                        </td>
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                            <?php echo $row['present_days'] ?? 0; ?>
                                                        </td>
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                            <?php echo $row['absent_days'] ?? 0; ?>
                                                        </td>
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                            <?php echo $row['late_days'] ?? 0; ?>
                                                        </td>
                                                        <td class="px-6 py-4 whitespace-nowrap">
                                                            <span
                                                                class="text-sm font-medium <?php echo ($row['attendance_rate'] ?? 0) >= 90 ? 'text-green-600 dark:text-green-400' : (($row['attendance_rate'] ?? 0) >= 80 ? 'text-yellow-600 dark:text-yellow-400' : 'text-red-600 dark:text-red-400'); ?>">
                                                                <?php echo number_format($row['attendance_rate'] ?? 0, 1); ?>%
                                                            </span>
                                                        </td>
                                                    <?php endif; ?>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Department Performance Metrics -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Department Performance
                                Metrics</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Total Reviews</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $performanceMetrics['total_reviews'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">High Performers</p>
                                    <p class="text-2xl font-bold text-green-600 dark:text-green-400">
                                        <?php echo $performanceMetrics['high_performers'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Average Rating</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo number_format($performanceMetrics['avg_rating'] ?? 0, 1); ?>/5.0
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Pending Reviews</p>
                                    <p class="text-2xl font-bold text-orange-600 dark:text-orange-400">
                                        <?php echo $performanceMetrics['pending_reviews'] ?? 0; ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Leave Statistics -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Leave Statistics (Last
                                12 Months)</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Total Requests</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $leaveStats['total_requests'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Approved</p>
                                    <p class="text-2xl font-bold text-green-600 dark:text-green-400">
                                        <?php echo $leaveStats['approved_requests'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Pending</p>
                                    <p class="text-2xl font-bold text-orange-600 dark:text-orange-400">
                                        <?php echo $leaveStats['pending_requests'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Total Leave Days</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $leaveStats['total_leave_days'] ?? 0; ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Attendance Statistics -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Attendance Statistics
                                (Last 3 Months)</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Overall Rate</p>
                                    <p
                                        class="text-2xl font-bold <?php echo ($attendanceStats['overall_attendance_rate'] ?? 0) >= 90 ? 'text-green-600 dark:text-green-400' : (($attendanceStats['overall_attendance_rate'] ?? 0) >= 80 ? 'text-yellow-600 dark:text-yellow-400' : 'text-red-600 dark:text-red-400'); ?>">
                                        <?php echo number_format($attendanceStats['overall_attendance_rate'] ?? 0, 1); ?>%
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Present Days</p>
                                    <p class="text-2xl font-bold text-green-600 dark:text-green-400">
                                        <?php echo $attendanceStats['present_days'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Absent Days</p>
                                    <p class="text-2xl font-bold text-red-600 dark:text-red-400">
                                        <?php echo $attendanceStats['absent_days'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Late Days</p>
                                    <p class="text-2xl font-bold text-yellow-600 dark:text-yellow-400">
                                        <?php echo $attendanceStats['late_days'] ?? 0; ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Cost Analysis -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Cost Analysis</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Total Salary Cost</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($costAnalysis['total_salary_cost'] ?? 0, 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Overtime Cost</p>
                                    <p class="text-2xl font-bold text-orange-600 dark:text-orange-400">
                                        ₱<?php echo number_format($costAnalysis['total_overtime_cost'] ?? 0, 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Allowance Cost</p>
                                    <p class="text-2xl font-bold text-blue-600 dark:text-blue-400">
                                        ₱<?php echo number_format($costAnalysis['total_allowance_cost'] ?? 0, 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Average Salary</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($costAnalysis['avg_salary'] ?? 0, 0); ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Top Performers -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Top Performers (Last 12
                                Months)</h3>
                            <div class="space-y-3">
                                <?php foreach ($topPerformers as $performer): ?>
                                    <div class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                        <div class="flex items-center space-x-3">
                                            <div
                                                class="h-10 w-10 rounded-full bg-green-100 dark:bg-green-900/20 flex items-center justify-center">
                                                <span class="text-sm font-medium text-green-600 dark:text-green-400">
                                                    <?php echo strtoupper(substr($performer['first_name'], 0, 1) . substr($performer['last_name'], 0, 1)); ?>
                                                </span>
                                            </div>
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($performer['first_name'] . ' ' . $performer['last_name']); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($performer['position_title'] ?? 'N/A'); ?>
                                                </p>
                                            </div>
                                        </div>
                                        <div class="text-right">
                                            <div class="flex items-center space-x-1">
                                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                                    <div
                                                        class="h-2 w-2 rounded-full <?php echo $i <= ($performer['rating'] ?? 0) ? 'bg-yellow-400' : 'bg-gray-200 dark:bg-gray-700'; ?>">
                                                    </div>
                                                <?php endfor; ?>
                                                <span class="ml-2 text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo number_format($performer['rating'], 1); ?>
                                                </span>
                                            </div>
                                            <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                <?php echo date('M Y', strtotime($performer['review_period_end'])); ?>
                                            </p>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Performance Trends Chart -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Performance Trends
                                (Last 6 Months)</h3>
                            <div class="h-64">
                                <canvas id="performanceTrendsChart"></canvas>
                            </div>
                        </div>

                        <!-- Recent Activities -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Recent Activities (Last
                                30 Days)</h3>
                            <div class="space-y-3">
                                <?php foreach ($recentActivities as $activity): ?>
                                    <div class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                        <div class="flex items-center space-x-3">
                                            <div
                                                class="h-8 w-8 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                                <span class="text-xs font-medium text-blue-600 dark:text-blue-400">
                                                    <?php echo strtoupper(substr($activity['employee_name'], 0, 1)); ?>
                                                </span>
                                            </div>
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($activity['employee_name']); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($activity['description']); ?>
                                                </p>
                                            </div>
                                        </div>
                                        <div class="text-right">
                                            <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium
                                            <?php
                                            switch ($activity['status']) {
                                                case 'Pending':
                                                    echo 'bg-orange-100 text-orange-800 dark:bg-orange-900/20 dark:text-orange-400';
                                                    break;
                                                case 'Approved':
                                                    echo 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400';
                                                    break;
                                                case 'Rejected':
                                                    echo 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400';
                                                    break;
                                                case 'Completed':
                                                    echo 'bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400';
                                                    break;
                                                default:
                                                    echo 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
                                            }
                                            ?>">
                                                <?php echo $activity['status']; ?>
                                            </span>
                                            <p class="text-xs text-[hsl(var(--muted-foreground))] mt-1">
                                                <?php echo date('M j, Y', strtotime($activity['activity_date'])); ?>
                                            </p>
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
    <script>
        function exportToCSV() {
            const table = document.getElementById('reportTable');
            const rows = Array.from(table.querySelectorAll('tr'));

            let csv = [];
            rows.forEach(row => {
                const cells = Array.from(row.querySelectorAll('th, td'));
                const rowData = cells.map(cell => {
                    // Clean up the text content
                    let text = cell.textContent.trim();
                    // Remove extra whitespace and newlines
                    text = text.replace(/\s+/g, ' ');
                    // Escape quotes and wrap in quotes if contains comma
                    if (text.includes(',') || text.includes('"')) {
                        text = '"' + text.replace(/"/g, '""') + '"';
                    }
                    return text;
                });
                csv.push(rowData.join(','));
            });

            const csvContent = csv.join('\n');
            const blob = new Blob([csvContent], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = '<?php echo strtolower(str_replace(' ', '_', $reportTitle)); ?>_<?php echo date('Y-m-d'); ?>.csv';
            a.click();
            window.URL.revokeObjectURL(url);
        }

        function printReport() {
            const printContent = document.getElementById('reportTable').outerHTML;
            const printWindow = window.open('', '_blank');
            printWindow.document.write(`
                <html>
                    <head>
                        <title><?php echo $reportTitle; ?></title>
                        <style>
                            body { font-family: Arial, sans-serif; margin: 20px; }
                            table { border-collapse: collapse; width: 100%; }
                            th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
                            th { background-color: #f2f2f2; }
                            .no-print { display: none; }
                        </style>
                    </head>
                    <body>
                        <h1><?php echo $reportTitle; ?></h1>
                        <p>Generated on: <?php echo date('F j, Y \a\t g:i A'); ?></p>
                        <p>Department: <?php echo htmlspecialchars($deptHead['department_name'] ?? 'Department'); ?></p>
                        <p>Period: <?php echo date('M j, Y', strtotime($dateFrom)); ?> - <?php echo date('M j, Y', strtotime($dateTo)); ?></p>
                        ${printContent}
                    </body>
                </html>
            `);
            printWindow.document.close();
            printWindow.print();
        }

        // Performance Trends Chart
        const trendsData = <?php echo json_encode($departmentTrends); ?>;
        const ctx = document.getElementById('performanceTrendsChart').getContext('2d');

        new Chart(ctx, {
            type: 'line',
            data: {
                labels: trendsData.map(trend => {
                    const date = new Date(trend.month + '-01');
                    return date.toLocaleDateString('en-US', { month: 'short', year: 'numeric' });
                }).reverse(),
                datasets: [{
                    label: 'Average Rating',
                    data: trendsData.map(trend => trend.avg_rating || 0).reverse(),
                    borderColor: 'rgb(59, 130, 246)',
                    backgroundColor: 'rgba(59, 130, 246, 0.2)',
                    fill: true,
                    tension: 0.3
                }, {
                    label: 'Review Count',
                    data: trendsData.map(trend => trend.review_count || 0).reverse(),
                    borderColor: 'rgb(16, 185, 129)',
                    backgroundColor: 'rgba(16, 185, 129, 0.2)',
                    fill: false,
                    tension: 0.3,
                    yAxisID: 'y1'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        type: 'linear',
                        display: true,
                        position: 'left',
                        title: {
                            display: true,
                            text: 'Average Rating'
                        },
                        min: 0,
                        max: 5
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        title: {
                            display: true,
                            text: 'Review Count'
                        },
                        grid: {
                            drawOnChartArea: false,
                        },
                    }
                },
                plugins: {
                    legend: {
                        display: true,
                        position: 'top'
                    }
                }
            }
        });
    </script>
</body>

</html>