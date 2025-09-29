<?php
// Executive - Executive Reports
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'reports';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Get report templates
$reportTemplates = $db->fetchAll("
    SELECT 
        rt.id,
        rt.report_name,
        rt.report_type,
        rt.template_config,
        rt.created_at
    FROM report_templates rt
    ORDER BY rt.report_name
");

// Get recent reports
$recentReports = $db->fetchAll("
    SELECT 
        'Monthly Payroll Summary' as report_name,
        'Payroll' as report_type,
        '2024-09-01' as generated_date,
        'PDF' as format,
        'Completed' as status
    UNION ALL
    SELECT 
        'Departmental Headcount Report' as report_name,
        'Analytics' as report_type,
        '2024-09-15' as generated_date,
        'Excel' as format,
        'Completed' as status
    UNION ALL
    SELECT 
        'Benefits Enrollment Report' as report_name,
        'Benefits' as report_type,
        '2024-09-20' as generated_date,
        'CSV' as format,
        'In Progress' as status
    ORDER BY generated_date DESC
");

// Get report statistics
$reportStats = $db->fetchOne("
    SELECT 
        COUNT(rt.id) as total_templates,
        COUNT(CASE WHEN rt.report_type = 'Payroll' THEN 1 END) as payroll_reports,
        COUNT(CASE WHEN rt.report_type = 'Analytics' THEN 1 END) as analytics_reports,
        COUNT(CASE WHEN rt.report_type = 'Benefits' THEN 1 END) as benefits_reports,
        COUNT(CASE WHEN rt.report_type = 'Compensation' THEN 1 END) as compensation_reports
    FROM report_templates rt
");

// Get report generation trends
$reportGenerationTrends = $db->fetchAll("
    SELECT 
        DATE_FORMAT(pp.period_start, '%Y-%m') as period,
        COUNT(DISTINCT pe.employee_id) as employee_count,
        SUM(pe.net_pay) as total_payroll_cost,
        AVG(pe.net_pay) as avg_salary,
        COUNT(CASE WHEN e.status = 'Active' THEN 1 END) as active_employees,
        COUNT(CASE WHEN e.status IN ('Resigned', 'Terminated') THEN 1 END) as departures
    FROM payroll_periods pp
    LEFT JOIN payroll_entries pe ON pp.id = pe.period_id
    LEFT JOIN employees e ON pe.employee_id = e.id
    WHERE pp.period_start >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(pp.period_start, '%Y-%m')
    ORDER BY period DESC
    LIMIT 6
");

// Get department performance summary
$departmentPerformanceSummary = $db->fetchAll("
    SELECT 
        d.department_name,
        COUNT(DISTINCT e.id) as employee_count,
        AVG(pr.rating) as avg_performance_rating,
        COUNT(CASE WHEN pr.rating >= 4 THEN 1 END) as high_performers,
        COUNT(CASE WHEN pr.rating <= 2 THEN 1 END) as low_performers,
        SUM(pe.net_pay) as total_payroll_cost,
        AVG(pe.net_pay) as avg_salary
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id
    LEFT JOIN performance_reviews pr ON e.id = pr.employee_id
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    LEFT JOIN payroll_periods pp ON pe.period_id = pp.id
    WHERE pp.period_start >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH)
    GROUP BY d.id, d.department_name
    ORDER BY avg_performance_rating DESC
");

// Get benefits cost analysis
$benefitsCostAnalysis = $db->fetchAll("
    SELECT 
        hp.plan_name,
        COUNT(be.id) as enrollment_count,
        SUM(hp.premium_amount) as total_premium_cost,
        AVG(hp.premium_amount) as avg_premium_cost,
        COUNT(bc.id) as total_claims,
        SUM(bc.claim_amount) as total_claim_amount,
        ROUND((COUNT(bc.id) * 100.0 / COUNT(be.id)), 2) as claim_rate
    FROM hmo_plans hp
    LEFT JOIN benefit_enrollments be ON hp.id = be.plan_id AND be.status = 'Active'
    LEFT JOIN benefit_claims bc ON be.id = bc.enrollment_id
    GROUP BY hp.id, hp.plan_name
    ORDER BY total_premium_cost DESC
");

// Get compliance summary
$complianceSummary = $db->fetchAll("
    SELECT 
        d.department_name,
        COUNT(DISTINCT e.id) as total_employees,
        COUNT(CASE WHEN ed.sss_no IS NOT NULL AND ed.philhealth_no IS NOT NULL AND ed.pagibig_no IS NOT NULL AND ed.tin_no IS NOT NULL THEN 1 END) as compliant_employees,
        ROUND(
            (COUNT(CASE WHEN ed.sss_no IS NOT NULL AND ed.philhealth_no IS NOT NULL AND ed.pagibig_no IS NOT NULL AND ed.tin_no IS NOT NULL THEN 1 END) * 100.0 / COUNT(DISTINCT e.id)), 2
        ) as compliance_rate,
        COUNT(ed.id) as total_documents,
        COUNT(CASE WHEN ed.document_type = 'Contract' THEN 1 END) as contracts,
        COUNT(CASE WHEN ed.document_type = 'ID' THEN 1 END) as ids
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id
    LEFT JOIN employee_details ed ON e.id = ed.employee_id
    LEFT JOIN employee_documents edoc ON e.id = edoc.employee_id
    WHERE e.status = 'Active'
    GROUP BY d.id, d.department_name
    ORDER BY compliance_rate DESC
");

// Get workforce analytics
$workforceAnalytics = $db->fetchAll("
    SELECT 
        DATE_FORMAT(e.hire_date, '%Y-%m') as period,
        COUNT(e.id) as new_hires,
        COUNT(CASE WHEN e.status = 'Active' THEN 1 END) as active_employees,
        COUNT(CASE WHEN e.status IN ('Resigned', 'Terminated') THEN 1 END) as departures,
        ROUND(
            (COUNT(CASE WHEN e.status IN ('Resigned', 'Terminated') THEN 1 END) * 100.0 / COUNT(CASE WHEN e.status = 'Active' THEN 1 END)), 2
        ) as attrition_rate
    FROM employees e
    WHERE e.hire_date >= DATE_SUB(CURDATE(), INTERVAL 24 MONTH)
    GROUP BY DATE_FORMAT(e.hire_date, '%Y-%m')
    ORDER BY period DESC
    LIMIT 12
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Executive Reports</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Executive Reports</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                Download/generate strategic HR reports for decision-making
                            </p>
                        </div>

                        <!-- Report Statistics -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total
                                            Templates</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $reportStats['total_templates'] ?? 0; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Payroll
                                            Reports</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $reportStats['payroll_reports'] ?? 0; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Analytics
                                            Reports</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $reportStats['analytics_reports'] ?? 0; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-yellow-100 dark:bg-yellow-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-yellow-600 dark:text-yellow-400" fill="none"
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Benefits
                                            Reports</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $reportStats['benefits_reports'] ?? 0; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-purple-100 dark:bg-purple-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-purple-600 dark:text-purple-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Report Templates -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Available Report
                                    Templates</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Report Name</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Type</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Format</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Schedule</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($reportTemplates as $template): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($template['report_name']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($template['report_type']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php
                                                    $config = json_decode($template['template_config'], true);
                                                    echo htmlspecialchars($config['format'] ?? 'PDF');
                                                    ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php
                                                    $config = json_decode($template['template_config'], true);
                                                    echo htmlspecialchars($config['schedule'] ?? 'On Demand');
                                                    ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                    <div class="flex space-x-2">
                                                        <button onclick="generateReport(<?php echo $template['id']; ?>)"
                                                            class="text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300">
                                                            Generate
                                                        </button>
                                                        <button onclick="downloadReport(<?php echo $template['id']; ?>)"
                                                            class="text-green-600 hover:text-green-900 dark:text-green-400 dark:hover:text-green-300">
                                                            Download
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Recent Reports -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Recent Reports</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Report Name</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Type</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Generated Date</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Format</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Status</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($recentReports as $report): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($report['report_name']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($report['report_type']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo date('M d, Y', strtotime($report['generated_date'])); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($report['format']); ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <?php
                                                    $statusClass = match ($report['status']) {
                                                        'Completed' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                        'In Progress' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                        'Failed' => 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400',
                                                        default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                                    };
                                                    ?>
                                                    <span
                                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                        <?php echo htmlspecialchars($report['status']); ?>
                                                    </span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                    <div class="flex space-x-2">
                                                        <button
                                                            onclick="viewReport('<?php echo $report['report_name']; ?>')"
                                                            class="text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300">
                                                            View
                                                        </button>
                                                        <button
                                                            onclick="downloadReport('<?php echo $report['report_name']; ?>')"
                                                            class="text-green-600 hover:text-green-900 dark:text-green-400 dark:hover:text-green-300">
                                                            Download
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Report Generation Trends Chart -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Report Generation Trends -->
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Report Generation Trends</h3>
                                </div>
                                <div class="p-6">
                                    <canvas id="reportGenerationTrendsChart" width="400" height="200"></canvas>
                                </div>
                            </div>
                            <!-- Workforce Analytics -->
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Workforce Analytics</h3>
                                </div>
                                <div class="p-6">
                                    <canvas id="workforceAnalyticsChart" width="400" height="200"></canvas>
                                </div>
                            </div>
                        </div>

                        <!-- Department Performance Summary -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Department Performance Summary</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Department</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Employees</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Avg Performance</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">High Performers</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Low Performers</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Total Payroll</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Avg Salary</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--card))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($departmentPerformanceSummary as $dept): ?>
                                            <tr>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($dept['department_name']) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $dept['employee_count'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= number_format($dept['avg_performance_rating'], 1) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200">
                                                        <?= $dept['high_performers'] ?>
                                                    </span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200">
                                                        <?= $dept['low_performers'] ?>
                                                    </span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($dept['total_payroll_cost'], 0) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($dept['avg_salary'], 0) ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Benefits Cost Analysis -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Benefits Cost Analysis</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Plan Name</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Enrollments</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Total Premium</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Avg Premium</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Claims</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Claim Amount</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Claim Rate</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--card))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($benefitsCostAnalysis as $benefit): ?>
                                            <tr>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($benefit['plan_name']) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $benefit['enrollment_count'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($benefit['total_premium_cost'], 0) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($benefit['avg_premium_cost'], 0) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $benefit['total_claims'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($benefit['total_claim_amount'], 0) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $benefit['claim_rate'] ?>%
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Compliance Summary -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Compliance Summary by Department</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Department</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Total Employees</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Compliant</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Compliance Rate</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Total Documents</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Contracts</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">IDs</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--card))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($complianceSummary as $compliance): ?>
                                            <tr>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($compliance['department_name']) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $compliance['total_employees'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $compliance['compliant_employees'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium 
                                                        <?= $compliance['compliance_rate'] >= 90 ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' : 
                                                           ($compliance['compliance_rate'] >= 70 ? 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200' : 
                                                           'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200') ?>">
                                                        <?= $compliance['compliance_rate'] ?>%
                                                    </span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $compliance['total_documents'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $compliance['contracts'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $compliance['ids'] ?>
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
        function generateReport(templateId) {
            alert('Generating report for template #' + templateId);
        }

        function downloadReport(reportId) {
            alert('Downloading report: ' + reportId);
        }

        function viewReport(reportName) {
            alert('Viewing report: ' + reportName);
        }

        // Report Generation Trends Chart
        const reportGenerationTrendsData = <?php echo json_encode($reportGenerationTrends); ?>;
        const reportTrendsCtx = document.getElementById('reportGenerationTrendsChart').getContext('2d');
        
        new Chart(reportTrendsCtx, {
            type: 'line',
            data: {
                labels: reportGenerationTrendsData.map(item => item.period).reverse(),
                datasets: [{
                    label: 'Total Payroll Cost (₱)',
                    data: reportGenerationTrendsData.map(item => item.total_payroll_cost).reverse(),
                    borderColor: 'rgb(59, 130, 246)',
                    backgroundColor: 'rgba(59, 130, 246, 0.1)',
                    tension: 0.4,
                    fill: true,
                    yAxisID: 'y'
                }, {
                    label: 'Employee Count',
                    data: reportGenerationTrendsData.map(item => item.employee_count).reverse(),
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
                            callback: function(value) {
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

        // Workforce Analytics Chart
        const workforceAnalyticsData = <?php echo json_encode($workforceAnalytics); ?>;
        const workforceCtx = document.getElementById('workforceAnalyticsChart').getContext('2d');
        
        new Chart(workforceCtx, {
            type: 'line',
            data: {
                labels: workforceAnalyticsData.map(item => item.period).reverse(),
                datasets: [{
                    label: 'New Hires',
                    data: workforceAnalyticsData.map(item => item.new_hires).reverse(),
                    borderColor: 'rgb(34, 197, 94)',
                    backgroundColor: 'rgba(34, 197, 94, 0.1)',
                    tension: 0.4,
                    fill: true,
                    yAxisID: 'y'
                }, {
                    label: 'Active Employees',
                    data: workforceAnalyticsData.map(item => item.active_employees).reverse(),
                    borderColor: 'rgb(59, 130, 246)',
                    backgroundColor: 'rgba(59, 130, 246, 0.1)',
                    tension: 0.4,
                    yAxisID: 'y'
                }, {
                    label: 'Departures',
                    data: workforceAnalyticsData.map(item => item.departures).reverse(),
                    borderColor: 'rgb(239, 68, 68)',
                    backgroundColor: 'rgba(239, 68, 68, 0.1)',
                    tension: 0.4,
                    yAxisID: 'y'
                }, {
                    label: 'Attrition Rate (%)',
                    data: workforceAnalyticsData.map(item => item.attrition_rate).reverse(),
                    borderColor: 'rgb(245, 158, 11)',
                    backgroundColor: 'rgba(245, 158, 11, 0.1)',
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
                            color: getComputedStyle(document.documentElement).getPropertyValue('--muted-foreground').trim()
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
                            color: getComputedStyle(document.documentElement).getPropertyValue('--muted-foreground').trim(),
                            callback: function(value) {
                                return value + '%';
                            }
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