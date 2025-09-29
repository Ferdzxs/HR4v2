<?php
// Executive - Compensation Insights
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'cost';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Get total compensation cost
$totalCompensationCost = $db->fetchOne("
    SELECT 
        SUM(pe.basic_salary) as total_basic_salary,
        SUM(pe.overtime) as total_overtime,
        SUM(pe.bonus) as total_bonus,
        SUM(pe.allowances) as total_allowances,
        SUM(pe.net_pay) as total_net_pay,
        COUNT(e.id) as total_employees
    FROM employees e
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    WHERE e.status = 'Active'
");

// Get salary distribution
$salaryDistribution = $db->fetchAll("
    SELECT 
        sg.grade_level,
        COUNT(e.id) as employee_count,
        AVG(pe.basic_salary) as avg_salary,
        SUM(pe.basic_salary) as total_salary
    FROM salary_grades sg
    LEFT JOIN positions p ON sg.id = p.salary_grade_id
    LEFT JOIN employees e ON p.id = e.position_id AND e.status = 'Active'
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    GROUP BY sg.id, sg.grade_level
    ORDER BY sg.grade_level
");

// Get compensation by department
$compensationByDept = $db->fetchAll("
    SELECT 
        d.department_name,
        COUNT(e.id) as employee_count,
        SUM(pe.basic_salary) as total_basic_salary,
        SUM(pe.net_pay) as total_net_pay,
        AVG(pe.basic_salary) as avg_basic_salary
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id AND e.status = 'Active'
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    GROUP BY d.id, d.department_name
    ORDER BY total_net_pay DESC
");

// Get compensation trends
$compensationTrends = $db->fetchAll("
    SELECT 
        DATE_FORMAT(pp.period_start, '%Y-%m') as period,
        SUM(pe.basic_salary) as total_basic_salary,
        SUM(pe.overtime) as total_overtime,
        SUM(pe.bonuses) as total_bonuses,
        SUM(pe.net_pay) as total_net_pay,
        AVG(pe.net_pay) as avg_net_pay,
        COUNT(DISTINCT pe.employee_id) as employee_count
    FROM payroll_periods pp
    LEFT JOIN payroll_entries pe ON pp.id = pe.period_id
    WHERE pp.period_start >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(pp.period_start, '%Y-%m')
    ORDER BY period DESC
    LIMIT 6
");

// Get equity analysis
$equityAnalysis = $db->fetchAll("
    SELECT 
        d.department_name,
        ed.gender,
        COUNT(e.id) as employee_count,
        AVG(pe.net_pay) as avg_salary,
        MIN(pe.net_pay) as min_salary,
        MAX(pe.net_pay) as max_salary,
        ROUND((MAX(pe.net_pay) - MIN(pe.net_pay)) / MIN(pe.net_pay) * 100, 2) as salary_range_percentage
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id AND e.status = 'Active'
    LEFT JOIN employee_details ed ON e.id = ed.employee_id
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    WHERE ed.gender IS NOT NULL
    GROUP BY d.id, d.department_name, ed.gender
    HAVING employee_count > 0
    ORDER BY d.department_name, ed.gender
");

// Get compensation cost per employee
$compensationCostPerEmployee = $db->fetchAll("
    SELECT 
        d.department_name,
        COUNT(e.id) as employee_count,
        SUM(pe.net_pay) as total_compensation,
        AVG(pe.net_pay) as avg_compensation_per_employee,
        SUM(pe.basic_salary) as total_basic_salary,
        SUM(pe.overtime) as total_overtime,
        SUM(pe.bonuses) as total_bonuses,
        SUM(pe.allowances) as total_allowances,
        ROUND((SUM(pe.overtime) + SUM(pe.bonuses) + SUM(pe.allowances)) / SUM(pe.basic_salary) * 100, 2) as variable_pay_percentage
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id AND e.status = 'Active'
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    GROUP BY d.id, d.department_name
    HAVING employee_count > 0
    ORDER BY avg_compensation_per_employee DESC
");

// Get salary benchmarking
$salaryBenchmarking = $db->fetchAll("
    SELECT 
        p.position_title,
        sg.grade_level,
        COUNT(e.id) as employee_count,
        AVG(pe.net_pay) as avg_salary,
        sg.min_salary,
        sg.max_salary,
        ROUND((AVG(pe.net_pay) - sg.min_salary) / (sg.max_salary - sg.min_salary) * 100, 2) as salary_position_percentage,
        COUNT(CASE WHEN pe.net_pay < sg.min_salary THEN 1 END) as below_min_count,
        COUNT(CASE WHEN pe.net_pay > sg.max_salary THEN 1 END) as above_max_count
    FROM positions p
    LEFT JOIN salary_grades sg ON p.salary_grade_id = sg.id
    LEFT JOIN employees e ON p.id = e.position_id AND e.status = 'Active'
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    GROUP BY p.id, p.position_title, sg.grade_level, sg.min_salary, sg.max_salary
    HAVING employee_count > 0
    ORDER BY avg_salary DESC
");

// Get compensation risk indicators
$compensationRiskIndicators = $db->fetchAll("
    SELECT 
        'High Salary Disparity' as risk_type,
        COUNT(CASE WHEN (MAX(pe.net_pay) - MIN(pe.net_pay)) / MIN(pe.net_pay) > 0.5 THEN 1 END) as count,
        'Departments with >50% salary range' as description,
        'Medium' as severity
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id AND e.status = 'Active'
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    GROUP BY d.id
    HAVING COUNT(e.id) > 1
    
    UNION ALL
    
    SELECT 
        'Below Minimum Salary' as risk_type,
        COUNT(CASE WHEN pe.net_pay < sg.min_salary THEN 1 END) as count,
        'Employees below grade minimum' as description,
        'High' as severity
    FROM employees e
    LEFT JOIN positions p ON e.position_id = p.id
    LEFT JOIN salary_grades sg ON p.salary_grade_id = sg.id
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    WHERE e.status = 'Active'
    
    UNION ALL
    
    SELECT 
        'High Variable Pay' as risk_type,
        COUNT(CASE WHEN (pe.overtime + pe.bonuses + pe.allowances) / pe.basic_salary > 0.3 THEN 1 END) as count,
        'Employees with >30% variable pay' as description,
        'Low' as severity
    FROM employees e
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    WHERE e.status = 'Active' AND pe.basic_salary > 0
    
    ORDER BY severity DESC, count DESC
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Compensation Insights</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Compensation Insights</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                Salary distribution, total compensation cost, equity snapshots
                            </p>
                        </div>

                        <!-- Total Compensation Cost -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Basic
                                            Salary</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($totalCompensationCost['total_basic_salary'] ?? 0, 0); ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-blue-600 dark:text-blue-400" fill="none"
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Net Pay
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($totalCompensationCost['total_net_pay'] ?? 0, 0); ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total
                                            Overtime</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($totalCompensationCost['total_overtime'] ?? 0, 0); ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total
                                            Allowances</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($totalCompensationCost['total_allowances'] ?? 0, 0); ?>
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

                        <!-- Salary Distribution -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Salary Distribution by
                                    Grade</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Grade Level</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Employees</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Avg Salary</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Total Cost</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($salaryDistribution as $grade): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($grade['grade_level']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $grade['employee_count']; ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($grade['avg_salary'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($grade['total_salary'], 0); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Compensation Trends Chart -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Compensation Trends -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Compensation Trends
                                    </h3>
                                </div>
                                <div class="p-6">
                                    <canvas id="compensationTrendsChart" width="400" height="200"></canvas>
                                </div>
                            </div>

                            <!-- Salary Distribution Chart -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Salary Distribution
                                        by Grade</h3>
                                </div>
                                <div class="p-6">
                                    <canvas id="salaryDistributionChart" width="400" height="200"></canvas>
                                </div>
                            </div>
                        </div>

                        <!-- Compensation Cost Analysis -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Compensation Cost
                                    Analysis by Department</h3>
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
                                                Employees</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Total Compensation</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Avg per Employee</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Variable Pay %</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($compensationCostPerEmployee as $cost): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($cost['department_name']) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $cost['employee_count'] ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($cost['total_compensation'], 0) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($cost['avg_compensation_per_employee'], 0) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $cost['variable_pay_percentage'] ?>%
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Salary Benchmarking -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Salary Benchmarking by
                                    Position</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Position</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Grade</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Employees</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Avg Salary</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Grade Range</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Position %</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Below Min</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Above Max</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($salaryBenchmarking as $benchmark): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($benchmark['position_title']) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($benchmark['grade_level']) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $benchmark['employee_count'] ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($benchmark['avg_salary'], 0) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($benchmark['min_salary'], 0) ?> -
                                                    ₱<?= number_format($benchmark['max_salary'], 0) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $benchmark['salary_position_percentage'] ?>%
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span
                                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium 
                                                        <?= $benchmark['below_min_count'] > 0 ? 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200' : 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' ?>">
                                                        <?= $benchmark['below_min_count'] ?>
                                                    </span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span
                                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium 
                                                        <?= $benchmark['above_max_count'] > 0 ? 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200' : 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' ?>">
                                                        <?= $benchmark['above_max_count'] ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Equity Analysis -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Equity Analysis by
                                    Department & Gender</h3>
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
                                                Gender</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Employees</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Avg Salary</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Min Salary</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Max Salary</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Range %</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($equityAnalysis as $equity): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($equity['department_name']) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($equity['gender']) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $equity['employee_count'] ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($equity['avg_salary'], 0) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($equity['min_salary'], 0) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($equity['max_salary'], 0) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $equity['salary_range_percentage'] ?>%
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Compensation Risk Indicators -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Compensation Risk
                                    Indicators</h3>
                            </div>
                            <div class="p-6">
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <?php foreach ($compensationRiskIndicators as $risk): ?>
                                        <div
                                            class="flex items-center justify-between p-4 rounded-lg bg-[hsl(var(--muted))]">
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($risk['risk_type']) ?></p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?= htmlspecialchars($risk['description']) ?></p>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= $risk['count'] ?> cases</p>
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
                    </section>
                </main>
            </div>
        </div>
    </div>

    <script src="/HR4_COMPEN&INTELLI/shared/scripts.js"></script>
    <script>
        // Compensation Trends Chart
        const compensationTrendsData = <?php echo json_encode($compensationTrends); ?>;
        const compensationCtx = document.getElementById('compensationTrendsChart').getContext('2d');

        new Chart(compensationCtx, {
            type: 'line',
            data: {
                labels: compensationTrendsData.map(item => item.period).reverse(),
                datasets: [{
                    label: 'Total Net Pay (₱)',
                    data: compensationTrendsData.map(item => item.total_net_pay).reverse(),
                    borderColor: 'rgb(59, 130, 246)',
                    backgroundColor: 'rgba(59, 130, 246, 0.1)',
                    tension: 0.4,
                    fill: true,
                    yAxisID: 'y'
                }, {
                    label: 'Avg Net Pay (₱)',
                    data: compensationTrendsData.map(item => item.avg_net_pay).reverse(),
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
                            color: getComputedStyle(document.documentElement).getPropertyValue('--muted-foreground').trim(),
                            callback: function (value) {
                                return '₱' + value.toLocaleString();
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

        // Salary Distribution Chart
        const salaryDistributionData = <?php echo json_encode($salaryDistribution); ?>;
        const salaryCtx = document.getElementById('salaryDistributionChart').getContext('2d');

        new Chart(salaryCtx, {
            type: 'bar',
            data: {
                labels: salaryDistributionData.map(item => item.grade_level),
                datasets: [{
                    label: 'Employee Count',
                    data: salaryDistributionData.map(item => item.employee_count),
                    backgroundColor: 'rgba(59, 130, 246, 0.8)',
                    borderColor: 'rgb(59, 130, 246)',
                    borderWidth: 1,
                    yAxisID: 'y'
                }, {
                    label: 'Avg Salary (₱)',
                    data: salaryDistributionData.map(item => item.avg_salary),
                    backgroundColor: 'rgba(16, 185, 129, 0.8)',
                    borderColor: 'rgb(16, 185, 129)',
                    borderWidth: 1,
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
                            callback: function (value) {
                                return '₱' + value.toLocaleString();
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