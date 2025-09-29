<?php
// Executive - Dashboard
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'dashboard';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Get workforce cost overview
$workforceCost = $db->fetchOne("
    SELECT 
        COUNT(e.id) as total_employees,
        SUM(pe.basic_salary) as total_basic_salary,
        SUM(pe.overtime) as total_overtime,
        SUM(pe.net_pay) as total_net_pay,
        AVG(pe.net_pay) as avg_net_pay,
        SUM(sc.amount) as total_allowances
    FROM employees e
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    LEFT JOIN salary_components sc ON e.id = sc.employee_id
    WHERE e.status = 'Active'
");

// Get headcount by department
$headcountByDept = $db->fetchAll("
    SELECT 
        d.department_name,
        COUNT(e.id) as headcount,
        SUM(pe.net_pay) as total_cost,
        AVG(pe.net_pay) as avg_salary
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id AND e.status = 'Active'
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    GROUP BY d.id, d.department_name
    ORDER BY headcount DESC
");

// Get attrition data
$attritionData = $db->fetchOne("
    SELECT 
        COUNT(CASE WHEN e.status = 'Resigned' THEN 1 END) as resigned_count,
        COUNT(CASE WHEN e.status = 'Terminated' THEN 1 END) as terminated_count,
        COUNT(CASE WHEN e.status = 'Retired' THEN 1 END) as retired_count,
        COUNT(e.id) as total_employees,
        ROUND(
            (COUNT(CASE WHEN e.status IN ('Resigned', 'Terminated', 'Retired') THEN 1 END) * 100.0 / COUNT(e.id)), 2
        ) as attrition_rate
    FROM employees e
");

// Get compliance flags
$complianceFlags = $db->fetchAll("
    SELECT 
        'Missing Government IDs' as flag_type,
        COUNT(CASE WHEN ed.sss_no IS NULL OR ed.philhealth_no IS NULL OR ed.pagibig_no IS NULL OR ed.tin_no IS NULL THEN 1 END) as count,
        'High' as severity
    FROM employees e
    LEFT JOIN employee_details ed ON e.id = ed.employee_id
    WHERE e.status = 'Active'
    
    UNION ALL
    
    SELECT 
        'Incomplete Employee Records' as flag_type,
        COUNT(CASE WHEN ed.birth_date IS NULL OR ed.gender IS NULL OR ed.contact_number IS NULL THEN 1 END) as count,
        'Medium' as severity
    FROM employees e
    LEFT JOIN employee_details ed ON e.id = ed.employee_id
    WHERE e.status = 'Active'
    
    UNION ALL
    
    SELECT 
        'Pending Leave Requests' as flag_type,
        COUNT(lr.id) as count,
        'Low' as severity
    FROM leave_requests lr
    WHERE lr.status = 'Pending'
    
    ORDER BY severity DESC, count DESC
");

// Get recent activities
$recentActivities = $db->fetchAll("
    SELECT 
        al.action_type,
        al.table_affected,
        al.timestamp,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name
    FROM audit_logs al
    LEFT JOIN employees e ON JSON_EXTRACT(al.new_values, '$.employee_id') = e.id
    ORDER BY al.timestamp DESC
    LIMIT 10
");

// Get performance metrics
$performanceMetrics = $db->fetchOne("
    SELECT 
        AVG(pr.rating) as avg_performance_rating,
        COUNT(pr.id) as total_reviews,
        COUNT(CASE WHEN pr.rating >= 4.0 THEN 1 END) as high_performers,
        COUNT(CASE WHEN pr.rating < 3.0 THEN 1 END) as low_performers
    FROM performance_reviews pr
    WHERE pr.review_period_start >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)
");

// Get workforce cost trends
$workforceCostTrends = $db->fetchAll("
    SELECT 
        DATE_FORMAT(pp.period_start, '%Y-%m') as period,
        SUM(pe.net_pay) as total_payroll_cost,
        COUNT(DISTINCT pe.employee_id) as employee_count,
        AVG(pe.net_pay) as avg_salary
    FROM payroll_periods pp
    LEFT JOIN payroll_entries pe ON pp.id = pe.period_id
    WHERE pp.period_start >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(pp.period_start, '%Y-%m')
    ORDER BY period DESC
    LIMIT 6
");

// Get benefits cost overview
$benefitsCostOverview = $db->fetchOne("
    SELECT 
        COUNT(DISTINCT be.id) as total_enrollments,
        SUM(hp.premium_amount) as total_premium_cost,
        AVG(hp.premium_amount) as avg_premium_cost,
        COUNT(bc.id) as total_claims,
        SUM(bc.claim_amount) as total_claim_amount
    FROM benefit_enrollments be
    LEFT JOIN hmo_plans hp ON be.plan_id = hp.id
    LEFT JOIN benefit_claims bc ON be.id = bc.enrollment_id
    WHERE be.status = 'Active'
");

// Get workforce demographics
$workforceDemographics = $db->fetchAll("
    SELECT 
        ed.gender,
        COUNT(e.id) as count,
        ROUND((COUNT(e.id) * 100.0 / (SELECT COUNT(*) FROM employees WHERE status = 'Active')), 2) as percentage
    FROM employees e
    LEFT JOIN employee_details ed ON e.id = ed.employee_id
    WHERE e.status = 'Active' AND ed.gender IS NOT NULL
    GROUP BY ed.gender
    ORDER BY count DESC
");

// Get top performing departments
$topPerformingDepts = $db->fetchAll("
    SELECT 
        d.department_name,
        COUNT(DISTINCT e.id) as employee_count,
        AVG(pr.rating) as avg_performance,
        SUM(pe.net_pay) as total_cost,
        ROUND((SUM(pe.net_pay) / COUNT(DISTINCT e.id)), 2) as cost_per_employee
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id AND e.status = 'Active'
    LEFT JOIN performance_reviews pr ON e.id = pr.employee_id
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    WHERE pr.review_period_start >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)
    GROUP BY d.id, d.department_name
    HAVING employee_count > 0
    ORDER BY avg_performance DESC, cost_per_employee ASC
    LIMIT 5
");

// Get risk indicators
$riskIndicators = $db->fetchAll("
    SELECT 
        'High Attrition Risk' as risk_type,
        COUNT(CASE WHEN e.status IN ('Resigned', 'Terminated') AND e.last_working_date >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH) THEN 1 END) as count,
        'High' as severity
    FROM employees e
    
    UNION ALL
    
    SELECT 
        'Low Performance' as risk_type,
        COUNT(CASE WHEN pr.rating < 3.0 THEN 1 END) as count,
        'Medium' as severity
    FROM performance_reviews pr
    WHERE pr.review_period_start >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    
    UNION ALL
    
    SELECT 
        'High Leave Usage' as risk_type,
        COUNT(CASE WHEN lr.status = 'Approved' AND DATEDIFF(lr.end_date, lr.start_date) > 14 THEN 1 END) as count,
        'Low' as severity
    FROM leave_requests lr
    WHERE lr.start_date >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH)
    
    ORDER BY severity DESC, count DESC
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Executive Dashboard</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Executive Dashboard</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                High-level HR KPIs (workforce cost, headcount, attrition, compliance flags)
                            </p>
                        </div>

                        <!-- Key Metrics -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total
                                            Workforce</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $workforceCost['total_employees'] ?? 0; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Payroll
                                            Cost</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($workforceCost['total_net_pay'] ?? 0, 0); ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Attrition
                                            Rate</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $attritionData['attrition_rate'] ?? 0; ?>%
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

                        <!-- Workforce Overview -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Headcount by Department -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Headcount by
                                        Department</h3>
                                </div>
                                <div class="p-6">
                                    <div class="space-y-4">
                                        <?php foreach ($headcountByDept as $dept): ?>
                                            <div
                                                class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                                <div>
                                                    <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($dept['department_name']); ?>
                                                    </p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        ₱<?php echo number_format($dept['total_cost'], 0); ?> total cost</p>
                                                </div>
                                                <div class="text-right">
                                                    <p class="text-sm font-bold text-[hsl(var(--foreground))]">
                                                        <?php echo $dept['headcount']; ?>
                                                    </p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        ₱<?php echo number_format($dept['avg_salary'], 0); ?> avg</p>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>

                            <!-- Compliance Flags -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Compliance Flags
                                    </h3>
                                </div>
                                <div class="p-6">
                                    <div class="space-y-4">
                                        <?php foreach ($complianceFlags as $flag): ?>
                                            <div
                                                class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                                <div>
                                                    <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($flag['flag_type']); ?>
                                                    </p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        <?php echo $flag['count']; ?> issues
                                                    </p>
                                                </div>
                                                <div class="text-right">
                                                    <?php
                                                    $severityClass = match ($flag['severity']) {
                                                        'High' => 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400',
                                                        'Medium' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                        'Low' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                        default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                                    };
                                                    ?>
                                                    <span
                                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $severityClass; ?>">
                                                        <?php echo htmlspecialchars($flag['severity']); ?>
                                                    </span>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Workforce Cost Trends -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Cost Trends Chart -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Workforce Cost
                                        Trends</h3>
                                </div>
                                <div class="p-6">
                                    <canvas id="costTrendsChart" width="400" height="200"></canvas>
                                </div>
                            </div>

                            <!-- Benefits Cost Overview -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Benefits Cost
                                        Overview</h3>
                                </div>
                                <div class="p-6">
                                    <div class="space-y-4">
                                        <div
                                            class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">Total
                                                    Enrollments</p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">Active benefit
                                                    plans</p>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-lg font-bold text-[hsl(var(--foreground))]">
                                                    <?= $benefitsCostOverview['total_enrollments'] ?? 0 ?></p>
                                            </div>
                                        </div>
                                        <div
                                            class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">Total
                                                    Premium Cost</p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">Monthly premium
                                                </p>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-lg font-bold text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($benefitsCostOverview['total_premium_cost'] ?? 0, 0) ?>
                                                </p>
                                            </div>
                                        </div>
                                        <div
                                            class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">Total
                                                    Claims</p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">Claim amount</p>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-lg font-bold text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($benefitsCostOverview['total_claim_amount'] ?? 0, 0) ?>
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Workforce Demographics & Performance -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Workforce Demographics -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Workforce
                                        Demographics</h3>
                                </div>
                                <div class="p-6">
                                    <div class="space-y-4">
                                        <?php foreach ($workforceDemographics as $demo): ?>
                                            <div
                                                class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                                <div>
                                                    <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?= htmlspecialchars($demo['gender']) ?></p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        <?= $demo['percentage'] ?>% of workforce</p>
                                                </div>
                                                <div class="text-right">
                                                    <p class="text-lg font-bold text-[hsl(var(--foreground))]">
                                                        <?= $demo['count'] ?></p>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>

                            <!-- Top Performing Departments -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Top Performing
                                        Departments</h3>
                                </div>
                                <div class="p-6">
                                    <div class="space-y-4">
                                        <?php foreach ($topPerformingDepts as $dept): ?>
                                            <div
                                                class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                                <div>
                                                    <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?= htmlspecialchars($dept['department_name']) ?></p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        <?= $dept['employee_count'] ?> employees</p>
                                                </div>
                                                <div class="text-right">
                                                    <p class="text-lg font-bold text-[hsl(var(--foreground))]">
                                                        <?= number_format($dept['avg_performance'], 1) ?></p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        ₱<?= number_format($dept['cost_per_employee'], 0) ?> per employee
                                                    </p>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Risk Indicators -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Risk Indicators</h3>
                            </div>
                            <div class="p-6">
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <?php foreach ($riskIndicators as $risk): ?>
                                        <div
                                            class="flex items-center justify-between p-4 rounded-lg bg-[hsl(var(--muted))]">
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($risk['risk_type']) ?></p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]"><?= $risk['count'] ?>
                                                    cases</p>
                                            </div>
                                            <div class="text-right">
                                                <?php
                                                $severityClass = match ($risk['severity']) {
                                                    'High' => 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400',
                                                    'Medium' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                    'Low' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                    default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                                };
                                                ?>
                                                <span
                                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= $severityClass ?>">
                                                    <?= htmlspecialchars($risk['severity']) ?>
                                                </span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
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
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Action</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Employee</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Table</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Time</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($recentActivities as $activity): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($activity['action_type']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($activity['employee_name'] ?? 'System'); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($activity['table_affected']); ?>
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
        // Cost Trends Chart
        const costTrendsData = <?php echo json_encode($workforceCostTrends); ?>;
        const ctx = document.getElementById('costTrendsChart').getContext('2d');

        new Chart(ctx, {
            type: 'line',
            data: {
                labels: costTrendsData.map(item => item.period).reverse(),
                datasets: [{
                    label: 'Payroll Cost (₱)',
                    data: costTrendsData.map(item => item.total_payroll_cost).reverse(),
                    borderColor: 'rgb(59, 130, 246)',
                    backgroundColor: 'rgba(59, 130, 246, 0.1)',
                    tension: 0.4,
                    fill: true
                }, {
                    label: 'Employee Count',
                    data: costTrendsData.map(item => item.employee_count).reverse(),
                    borderColor: 'rgb(16, 185, 129)',
                    backgroundColor: 'rgba(16, 185, 129, 0.1)',
                    tension: 0.4,
                    yAxisID: 'y1'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        labels: {
                            color: getComputedStyle(document.documentElement).getPropertyValue('--foreground').trim()
                        }
                    }
                },
                scales: {
                    y: {
                        type: 'linear',
                        display: true,
                        position: 'left',
                        ticks: {
                            color: getComputedStyle(document.documentElement).getPropertyValue('--muted-foreground').trim(),
                            callback: function (value) {
                                return '₱' + value.toLocaleString();
                            }
                        },
                        grid: {
                            color: getComputedStyle(document.documentElement).getPropertyValue('--border').trim()
                        }
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        ticks: {
                            color: getComputedStyle(document.documentElement).getPropertyValue('--muted-foreground').trim()
                        },
                        grid: {
                            drawOnChartArea: false,
                        },
                    },
                    x: {
                        ticks: {
                            color: getComputedStyle(document.documentElement).getPropertyValue('--muted-foreground').trim()
                        },
                        grid: {
                            color: getComputedStyle(document.documentElement).getPropertyValue('--border').trim()
                        }
                    }
                }
            }
        });
    </script>
</body>

</html>