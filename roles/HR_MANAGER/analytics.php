<?php
// HR Manager - HR Analytics Dashboard
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'analytics';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Get workforce metrics
$workforceMetrics = $db->fetchOne("
    SELECT 
        COUNT(e.id) as total_employees,
        COUNT(CASE WHEN e.status = 'Active' THEN 1 END) as active_employees,
        COUNT(CASE WHEN e.status = 'Resigned' THEN 1 END) as resigned_employees,
        COUNT(CASE WHEN e.status = 'Terminated' THEN 1 END) as terminated_employees,
        ROUND(
            (COUNT(CASE WHEN e.status IN ('Resigned', 'Terminated') THEN 1 END) * 100.0 / COUNT(e.id)), 2
        ) as attrition_rate
    FROM employees e
");

// Get payroll cost metrics
$payrollCostMetrics = $db->fetchOne("
    SELECT 
        SUM(pe.basic_salary) as total_basic_salary,
        SUM(pe.overtime) as total_overtime,
        SUM(pe.net_pay) as total_net_pay,
        AVG(pe.net_pay) as avg_employee_pay,
        COUNT(pe.id) as payroll_entries
    FROM payroll_entries pe
    JOIN payroll_periods pp ON pe.period_id = pp.id
    WHERE pp.period_start >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH)
");

// Get leave trends
$leaveTrends = $db->fetchAll("
    SELECT 
        lp.leave_type,
        COUNT(lr.id) as total_requests,
        COUNT(CASE WHEN lr.status = 'Approved' THEN 1 END) as approved_requests,
        COUNT(CASE WHEN lr.status = 'Rejected' THEN 1 END) as rejected_requests,
        AVG(DATEDIFF(lr.end_date, lr.start_date) + 1) as avg_days_requested
    FROM leave_policies lp
    LEFT JOIN leave_requests lr ON lp.id = lr.policy_id
    WHERE lr.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY lp.id, lp.leave_type
    ORDER BY total_requests DESC
");

// Get department headcount trends
$departmentTrends = $db->fetchAll("
    SELECT 
        d.department_name,
        COUNT(e.id) as total_employees,
        COUNT(CASE WHEN e.status = 'Active' THEN 1 END) as active_employees,
        COUNT(CASE WHEN e.status = 'Resigned' THEN 1 END) as resigned_employees,
        COUNT(CASE WHEN e.status = 'Terminated' THEN 1 END) as terminated_employees,
        ROUND(
            (COUNT(CASE WHEN e.status IN ('Resigned', 'Terminated') THEN 1 END) * 100.0 / COUNT(e.id)), 2
        ) as attrition_rate
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id
    GROUP BY d.id, d.department_name
    ORDER BY total_employees DESC
");

// Get performance analytics
$performanceAnalytics = $db->fetchAll("
    SELECT 
        d.department_name,
        COUNT(DISTINCT e.id) as total_employees,
        COUNT(pr.id) as total_reviews,
        AVG(pr.rating) as avg_rating,
        COUNT(CASE WHEN pr.rating >= 4 THEN 1 END) as high_performers,
        COUNT(CASE WHEN pr.rating <= 2 THEN 1 END) as low_performers,
        ROUND((COUNT(CASE WHEN pr.rating >= 4 THEN 1 END) * 100.0 / COUNT(pr.id)), 2) as high_performer_percentage
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id
    LEFT JOIN performance_reviews pr ON e.id = pr.employee_id
    WHERE pr.review_period_end >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)
    GROUP BY d.id, d.department_name
    ORDER BY avg_rating DESC
");

// Get compensation analytics (latest payroll basic salary vs grade ranges)
$compensationAnalytics = $db->fetchAll("
    SELECT
        d.department_name,
        COUNT(DISTINCT e.id) as employee_count,
        AVG(lp.basic_salary) as avg_salary,
        MIN(lp.basic_salary) as min_salary,
        MAX(lp.basic_salary) as max_salary,
        COUNT(CASE WHEN lp.basic_salary < sg.min_salary THEN 1 END) as below_min_count,
        COUNT(CASE WHEN lp.basic_salary > sg.max_salary THEN 1 END) as above_max_count
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id
    LEFT JOIN positions p ON e.position_id = p.id
    LEFT JOIN salary_grades sg ON p.salary_grade_id = sg.id
    LEFT JOIN (
        SELECT pe.employee_id, pe.basic_salary
        FROM payroll_entries pe
        JOIN (
            SELECT employee_id, MAX(id) as max_entry_id
            FROM payroll_entries
            GROUP BY employee_id
        ) pm ON pe.employee_id = pm.employee_id AND pe.id = pm.max_entry_id
    ) lp ON lp.employee_id = e.id
    WHERE e.status = 'Active'
    GROUP BY d.id, d.department_name
    ORDER BY avg_salary DESC
");

// Get benefits analytics (fix joins to benefit_claims)
$benefitsAnalytics = $db->fetchAll("
    SELECT 
        d.department_name,
        COUNT(DISTINCT e.id) as total_employees,
        COUNT(be.id) as enrollment_count,
        ROUND((COUNT(be.id) * 100.0 / NULLIF(COUNT(DISTINCT e.id), 0)), 2) as enrollment_rate,
        SUM(hp.premium_amount) as total_premium_cost,
        AVG(hp.premium_amount) as avg_premium_cost,
        COUNT(bc.id) as total_claims,
        SUM(bc.claim_amount) as total_claim_amount
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id
    LEFT JOIN benefit_enrollments be ON e.id = be.employee_id AND be.status = 'Active'
    LEFT JOIN hmo_plans hp ON be.plan_id = hp.id
    LEFT JOIN benefit_claims bc ON bc.employee_id = e.id AND bc.plan_id = be.plan_id
    WHERE e.status = 'Active'
    GROUP BY d.id, d.department_name
    ORDER BY enrollment_rate DESC
");

// Get workforce diversity analytics (join employee_details)
$diversityAnalytics = $db->fetchAll("
    SELECT 
        d.department_name,
        COUNT(e.id) as total_employees,
        COUNT(CASE WHEN ed.gender = 'M' THEN 1 END) as male_count,
        COUNT(CASE WHEN ed.gender = 'F' THEN 1 END) as female_count,
        ROUND((COUNT(CASE WHEN ed.gender = 'F' THEN 1 END) * 100.0 / NULLIF(COUNT(e.id), 0)), 2) as female_percentage,
        AVG(YEAR(CURDATE()) - YEAR(ed.birth_date)) as avg_age,
        COUNT(CASE WHEN YEAR(CURDATE()) - YEAR(ed.birth_date) < 30 THEN 1 END) as under_30,
        COUNT(CASE WHEN YEAR(CURDATE()) - YEAR(ed.birth_date) BETWEEN 30 AND 50 THEN 1 END) as age_30_50,
        COUNT(CASE WHEN YEAR(CURDATE()) - YEAR(ed.birth_date) > 50 THEN 1 END) as over_50
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id
    LEFT JOIN employee_details ed ON ed.employee_id = e.id
    WHERE e.status = 'Active'
    GROUP BY d.id, d.department_name
    ORDER BY total_employees DESC
");

// Get time-based trends
$timeBasedTrends = $db->fetchAll("
    SELECT 
        DATE_FORMAT(e.hire_date, '%Y-%m') as month,
        COUNT(e.id) as new_hires,
        COUNT(CASE WHEN e.status IN ('Resigned', 'Terminated') THEN 1 END) as departures,
        COUNT(e.id) - COUNT(CASE WHEN e.status IN ('Resigned', 'Terminated') THEN 1 END) as net_change
    FROM employees e
    WHERE e.hire_date >= DATE_SUB(CURDATE(), INTERVAL 24 MONTH)
    GROUP BY DATE_FORMAT(e.hire_date, '%Y-%m')
    ORDER BY month DESC
    LIMIT 12
");

// Get performance metrics
$performanceMetrics = $db->fetchOne("
    SELECT 
        AVG(pr.rating) as avg_performance_rating,
        COUNT(pr.id) as total_reviews,
        COUNT(CASE WHEN pr.rating >= 4.0 THEN 1 END) as high_performers,
        COUNT(CASE WHEN pr.rating < 3.0 THEN 1 END) as low_performers,
        COUNT(CASE WHEN pr.rating IS NULL THEN 1 END) as pending_reviews
    FROM performance_reviews pr
    WHERE pr.review_period_start >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)
");

// Get benefit utilization
$benefitUtilization = $db->fetchOne("
    SELECT 
        COUNT(be.id) as total_enrollments,
        COUNT(CASE WHEN be.status = 'Active' THEN 1 END) as active_enrollments,
        COUNT(bc.id) as total_claims,
        SUM(bc.claim_amount) as total_claim_amount,
        AVG(bc.claim_amount) as avg_claim_amount
    FROM benefit_enrollments be
    LEFT JOIN benefit_claims bc ON be.employee_id = bc.employee_id
    WHERE be.enrollment_date >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)
");

// Get recent hires vs departures (use employee_details.resignation_date)
$hiresVsDepartures = $db->fetchAll("
    SELECT 
        DATE_FORMAT(e.hire_date, '%Y-%m') as month,
        COUNT(CASE WHEN e.hire_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH) THEN 1 END) as new_hires,
        COUNT(CASE WHEN ed.resignation_date IS NOT NULL AND ed.resignation_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH) THEN 1 END) as departures
    FROM employees e
    LEFT JOIN employee_details ed ON ed.employee_id = e.id
    WHERE e.hire_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
       OR (ed.resignation_date IS NOT NULL AND ed.resignation_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH))
    GROUP BY DATE_FORMAT(e.hire_date, '%Y-%m')
    ORDER BY month DESC
    LIMIT 12
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - HR Analytics Dashboard</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">HR Analytics Dashboard</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                Real-time workforce metrics (attrition, headcount, payroll cost, leave trends)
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
                                            <?php echo $workforceMetrics['total_employees'] ?? 0; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Attrition
                                            Rate</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $workforceMetrics['attrition_rate'] ?? 0; ?>%
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-red-100 dark:bg-red-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-red-600 dark:text-red-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M20 12H4m16 0l-4-4m4 4l-4 4M4 12l4-4m-4 4l4 4"></path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Payroll
                                            Cost</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($payrollCostMetrics['total_net_pay'] ?? 0, 0); ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-green-100 dark:bg-green-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-green-600 dark:text-green-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Avg
                                            Performance</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo number_format($performanceMetrics['avg_performance_rating'] ?? 0, 1); ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-purple-100 dark:bg-purple-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-purple-600 dark:text-purple-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Department Trends -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Department Headcount
                                    Trends</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Department</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Total</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Active</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Resigned</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Terminated</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Attrition Rate</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($departmentTrends as $dept): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($dept['department_name']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $dept['total_employees']; ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $dept['active_employees']; ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $dept['resigned_employees']; ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $dept['terminated_employees']; ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <?php
                                                    $rateClass = $dept['attrition_rate'] > 10 ? 'text-red-600 dark:text-red-400' :
                                                        ($dept['attrition_rate'] > 5 ? 'text-yellow-600 dark:text-yellow-400' : 'text-green-600 dark:text-green-400');
                                                    ?>
                                                    <span class="text-sm font-medium <?php echo $rateClass; ?>">
                                                        <?php echo $dept['attrition_rate']; ?>%
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Leave Trends -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Leave Trends (Last 6
                                    Months)</h3>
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
                                                Total Requests</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Approved</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Rejected</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Avg Days</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Approval Rate</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($leaveTrends as $trend): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($trend['leave_type']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $trend['total_requests']; ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $trend['approved_requests']; ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $trend['rejected_requests']; ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo number_format($trend['avg_days_requested'], 1); ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <?php
                                                    $approvalRate = $trend['total_requests'] > 0 ? round(($trend['approved_requests'] / $trend['total_requests']) * 100, 1) : 0;
                                                    $rateClass = $approvalRate >= 80 ? 'text-green-600 dark:text-green-400' :
                                                        ($approvalRate >= 60 ? 'text-yellow-600 dark:text-yellow-400' : 'text-red-600 dark:text-red-400');
                                                    ?>
                                                    <span class="text-sm font-medium <?php echo $rateClass; ?>">
                                                        <?php echo $approvalRate; ?>%
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Performance Metrics -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Performance Metrics
                                    </h3>
                                </div>
                                <div class="p-6">
                                    <div class="space-y-4">
                                        <div
                                            class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">Total
                                                    Reviews</p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">Last 12 months
                                                </p>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                                    <?php echo $performanceMetrics['total_reviews'] ?? 0; ?></p>
                                            </div>
                                        </div>
                                        <div
                                            class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">High
                                                    Performers</p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">Rating ≥ 4.0</p>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                                    <?php echo $performanceMetrics['high_performers'] ?? 0; ?></p>
                                            </div>
                                        </div>
                                        <div
                                            class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">Low
                                                    Performers</p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">Rating < 3.0</p>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                                    <?php echo $performanceMetrics['low_performers'] ?? 0; ?></p>
                                            </div>
                                        </div>
                                        <div
                                            class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">Pending
                                                    Reviews</p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">Awaiting
                                                    completion</p>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                                    <?php echo $performanceMetrics['pending_reviews'] ?? 0; ?></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Benefit Utilization
                                    </h3>
                                </div>
                                <div class="p-6">
                                    <div class="space-y-4">
                                        <div
                                            class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">Active
                                                    Enrollments</p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">Current year</p>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                                    <?php echo $benefitUtilization['active_enrollments'] ?? 0; ?></p>
                                            </div>
                                        </div>
                                        <div
                                            class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">Total
                                                    Claims</p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">Current year</p>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                                    <?php echo $benefitUtilization['total_claims'] ?? 0; ?></p>
                                            </div>
                                        </div>
                                        <div
                                            class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">Total Claim
                                                    Amount</p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">Current year</p>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($benefitUtilization['total_claim_amount'] ?? 0, 0); ?>
                                                </p>
                                            </div>
                                        </div>
                                        <div
                                            class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">Avg Claim
                                                    Amount</p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">Per claim</p>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($benefitUtilization['avg_claim_amount'] ?? 0, 0); ?>
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Performance Analytics -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Performance Analytics by Department</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Department</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Employees</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Reviews</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Avg Rating</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">High Performers</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Low Performers</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">High Performer %</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--card))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($performanceAnalytics as $performance): ?>
                                            <tr>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($performance['department_name']) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $performance['total_employees'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $performance['total_reviews'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= number_format($performance['avg_rating'], 1) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200">
                                                        <?= $performance['high_performers'] ?>
                                                    </span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200">
                                                        <?= $performance['low_performers'] ?>
                                                    </span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= number_format($performance['high_performer_percentage'], 1) ?>%
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Compensation Analytics -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Compensation Analytics by Department</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Department</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Employees</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Avg Salary</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Min Salary</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Max Salary</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Below Min</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Above Max</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--card))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($compensationAnalytics as $compensation): ?>
                                            <tr>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($compensation['department_name']) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $compensation['employee_count'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($compensation['avg_salary'], 0) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($compensation['min_salary'], 0) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($compensation['max_salary'], 0) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium 
                                                        <?= $compensation['below_min_count'] > 0 ? 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200' : 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' ?>">
                                                        <?= $compensation['below_min_count'] ?>
                                                    </span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium 
                                                        <?= $compensation['above_max_count'] > 0 ? 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200' : 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' ?>">
                                                        <?= $compensation['above_max_count'] ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Workforce Diversity Analytics -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Workforce Diversity Analytics</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Department</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Total</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Male</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Female</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Female %</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Avg Age</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Under 30</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">30-50</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Over 50</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--card))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($diversityAnalytics as $diversity): ?>
                                            <tr>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($diversity['department_name']) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $diversity['total_employees'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $diversity['male_count'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $diversity['female_count'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= number_format($diversity['female_percentage'], 1) ?>%
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= number_format($diversity['avg_age'], 1) ?> years
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $diversity['under_30'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $diversity['age_30_50'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $diversity['over_50'] ?>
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
</body>

</html>