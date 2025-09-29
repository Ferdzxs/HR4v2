<?php
// Executive - Workforce Analytics
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'workforce';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Get demographics
$demographics = $db->fetchOne("
    SELECT 
        COUNT(CASE WHEN ed.gender = 'M' THEN 1 END) as male_count,
        COUNT(CASE WHEN ed.gender = 'F' THEN 1 END) as female_count,
        AVG(YEAR(CURDATE()) - YEAR(ed.birth_date)) as avg_age,
        COUNT(CASE WHEN ed.civil_status = 'Married' THEN 1 END) as married_count
    FROM employees e
    LEFT JOIN employee_details ed ON e.id = ed.employee_id
    WHERE e.status = 'Active'
");

// Get attrition analysis
$attritionAnalysis = $db->fetchAll("
    SELECT 
        d.department_name,
        COUNT(e.id) as total_employees,
        COUNT(CASE WHEN e.status = 'Resigned' THEN 1 END) as resigned,
        COUNT(CASE WHEN e.status = 'Terminated' THEN 1 END) as terminated,
        ROUND(
            (COUNT(CASE WHEN e.status IN ('Resigned', 'Terminated') THEN 1 END) * 100.0 / COUNT(e.id)), 2
        ) as attrition_rate
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id
    GROUP BY d.id, d.department_name
    HAVING total_employees > 0
    ORDER BY attrition_rate DESC
");

// Get workforce risks
$workforceRisks = $db->fetchAll("
    SELECT 
        'High Attrition Risk' as risk_type,
        COUNT(CASE WHEN e.status IN ('Resigned', 'Terminated') THEN 1 END) as count,
        'Departments with high turnover' as description,
        'High' as severity
    FROM employees e
    JOIN departments d ON e.department_id = d.id
    WHERE e.status IN ('Resigned', 'Terminated')
    GROUP BY d.department_name
    HAVING count > 2
    
    UNION ALL
    
    SELECT 
        'Skills Gap Risk' as risk_type,
        COUNT(CASE WHEN e.status = 'Active' THEN 1 END) as count,
        'Active employees without performance reviews' as description,
        'Medium' as severity
    FROM employees e
    LEFT JOIN performance_reviews pr ON e.id = pr.employee_id
    WHERE e.status = 'Active' AND pr.id IS NULL
    
    ORDER BY severity DESC, count DESC
");

// Get headcount trends
$headcountTrends = $db->fetchAll("
    SELECT 
        DATE_FORMAT(e.hire_date, '%Y-%m') as period,
        COUNT(e.id) as new_hires,
        COUNT(CASE WHEN e.status = 'Active' THEN 1 END) as active_employees,
        COUNT(CASE WHEN e.status IN ('Resigned', 'Terminated') THEN 1 END) as departures
    FROM employees e
    WHERE e.hire_date >= DATE_SUB(CURDATE(), INTERVAL 24 MONTH)
    GROUP BY DATE_FORMAT(e.hire_date, '%Y-%m')
    ORDER BY period DESC
    LIMIT 12
");

// Get age distribution
$ageDistribution = $db->fetchAll("
    SELECT 
        CASE 
            WHEN YEAR(CURDATE()) - YEAR(ed.birth_date) < 25 THEN 'Under 25'
            WHEN YEAR(CURDATE()) - YEAR(ed.birth_date) BETWEEN 25 AND 34 THEN '25-34'
            WHEN YEAR(CURDATE()) - YEAR(ed.birth_date) BETWEEN 35 AND 44 THEN '35-44'
            WHEN YEAR(CURDATE()) - YEAR(ed.birth_date) BETWEEN 45 AND 54 THEN '45-54'
            WHEN YEAR(CURDATE()) - YEAR(ed.birth_date) BETWEEN 55 AND 64 THEN '55-64'
            ELSE '65+'
        END as age_group,
        COUNT(e.id) as count,
        ROUND((COUNT(e.id) * 100.0 / (SELECT COUNT(*) FROM employees WHERE status = 'Active')), 2) as percentage
    FROM employees e
    LEFT JOIN employee_details ed ON e.id = ed.employee_id
    WHERE e.status = 'Active' AND ed.birth_date IS NOT NULL
    GROUP BY age_group
    ORDER BY 
        CASE 
            WHEN age_group = 'Under 25' THEN 1
            WHEN age_group = '25-34' THEN 2
            WHEN age_group = '35-44' THEN 3
            WHEN age_group = '45-54' THEN 4
            WHEN age_group = '55-64' THEN 5
            ELSE 6
        END
");

// Get tenure analysis
$tenureAnalysis = $db->fetchAll("
    SELECT 
        CASE 
            WHEN DATEDIFF(CURDATE(), e.hire_date) < 365 THEN 'Less than 1 year'
            WHEN DATEDIFF(CURDATE(), e.hire_date) BETWEEN 365 AND 1095 THEN '1-3 years'
            WHEN DATEDIFF(CURDATE(), e.hire_date) BETWEEN 1096 AND 1825 THEN '3-5 years'
            WHEN DATEDIFF(CURDATE(), e.hire_date) BETWEEN 1826 AND 3650 THEN '5-10 years'
            ELSE 'More than 10 years'
        END as tenure_group,
        COUNT(e.id) as count,
        ROUND((COUNT(e.id) * 100.0 / (SELECT COUNT(*) FROM employees WHERE status = 'Active')), 2) as percentage,
        AVG(pe.net_pay) as avg_salary
    FROM employees e
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    WHERE e.status = 'Active'
    GROUP BY tenure_group
    ORDER BY 
        CASE 
            WHEN tenure_group = 'Less than 1 year' THEN 1
            WHEN tenure_group = '1-3 years' THEN 2
            WHEN tenure_group = '3-5 years' THEN 3
            WHEN tenure_group = '5-10 years' THEN 4
            ELSE 5
        END
");

// Get performance distribution
$performanceDistribution = $db->fetchAll("
    SELECT 
        CASE 
            WHEN pr.rating >= 4.5 THEN 'Excellent (4.5+)'
            WHEN pr.rating >= 4.0 THEN 'Very Good (4.0-4.4)'
            WHEN pr.rating >= 3.5 THEN 'Good (3.5-3.9)'
            WHEN pr.rating >= 3.0 THEN 'Satisfactory (3.0-3.4)'
            ELSE 'Needs Improvement (<3.0)'
        END as performance_level,
        COUNT(pr.id) as count,
        ROUND((COUNT(pr.id) * 100.0 / (SELECT COUNT(*) FROM performance_reviews WHERE review_period_start >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR))), 2) as percentage
    FROM performance_reviews pr
    WHERE pr.review_period_start >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)
    GROUP BY performance_level
    ORDER BY 
        CASE 
            WHEN performance_level = 'Excellent (4.5+)' THEN 1
            WHEN performance_level = 'Very Good (4.0-4.4)' THEN 2
            WHEN performance_level = 'Good (3.5-3.9)' THEN 3
            WHEN performance_level = 'Satisfactory (3.0-3.4)' THEN 4
            ELSE 5
        END
");

// Get workforce planning insights
$workforcePlanningInsights = $db->fetchAll("
    SELECT 
        d.department_name,
        COUNT(CASE WHEN e.status = 'Active' THEN 1 END) as current_headcount,
        COUNT(CASE WHEN e.status = 'Active' AND DATEDIFF(CURDATE(), e.hire_date) < 365 THEN 1 END) as new_hires_ytd,
        COUNT(CASE WHEN e.status IN ('Resigned', 'Terminated') AND e.last_working_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH) THEN 1 END) as departures_ytd,
        AVG(CASE WHEN e.status = 'Active' THEN pe.net_pay END) as avg_salary,
        COUNT(CASE WHEN e.status = 'Active' AND pr.rating >= 4.0 THEN 1 END) as high_performers
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    LEFT JOIN performance_reviews pr ON e.id = pr.employee_id AND pr.review_period_start >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)
    GROUP BY d.id, d.department_name
    HAVING current_headcount > 0
    ORDER BY current_headcount DESC
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Workforce Analytics</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Workforce Analytics</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                Trends in headcount, demographics, attrition, and workforce risks
                            </p>
                        </div>

                        <!-- Demographics Overview -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Male
                                            Employees</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $demographics['male_count'] ?? 0; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-blue-600 dark:text-blue-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Female
                                            Employees</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $demographics['female_count'] ?? 0; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-pink-100 dark:bg-pink-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-pink-600 dark:text-pink-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Average Age
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo number_format($demographics['avg_age'] ?? 0, 1); ?> years
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-green-100 dark:bg-green-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-green-600 dark:text-green-400" fill="none"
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Married</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $demographics['married_count'] ?? 0; ?>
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

                        <!-- Attrition Analysis -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Attrition Analysis by
                                    Department</h3>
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
                                                Total Employees</th>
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
                                        <?php foreach ($attritionAnalysis as $dept): ?>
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
                                                    <?php echo $dept['resigned']; ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $dept['terminated']; ?>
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

                        <!-- Headcount Trends Chart -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Headcount Trends -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Headcount Trends
                                    </h3>
                                </div>
                                <div class="p-6">
                                    <canvas id="headcountTrendsChart" width="400" height="200"></canvas>
                                </div>
                            </div>

                            <!-- Age Distribution -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Age Distribution
                                    </h3>
                                </div>
                                <div class="p-6">
                                    <canvas id="ageDistributionChart" width="400" height="200"></canvas>
                                </div>
                            </div>
                        </div>

                        <!-- Tenure Analysis & Performance Distribution -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Tenure Analysis -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Tenure Analysis</h3>
                                </div>
                                <div class="p-6">
                                    <div class="space-y-4">
                                        <?php foreach ($tenureAnalysis as $tenure): ?>
                                            <div
                                                class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                                <div>
                                                    <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?= htmlspecialchars($tenure['tenure_group']) ?></p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        <?= $tenure['percentage'] ?>% of workforce</p>
                                                </div>
                                                <div class="text-right">
                                                    <p class="text-lg font-bold text-[hsl(var(--foreground))]">
                                                        <?= $tenure['count'] ?></p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        ₱<?= number_format($tenure['avg_salary'], 0) ?> avg salary</p>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>

                            <!-- Performance Distribution -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Performance
                                        Distribution</h3>
                                </div>
                                <div class="p-6">
                                    <div class="space-y-4">
                                        <?php foreach ($performanceDistribution as $performance): ?>
                                            <div
                                                class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                                <div>
                                                    <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?= htmlspecialchars($performance['performance_level']) ?></p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        <?= $performance['percentage'] ?>% of reviews</p>
                                                </div>
                                                <div class="text-right">
                                                    <p class="text-lg font-bold text-[hsl(var(--foreground))]">
                                                        <?= $performance['count'] ?></p>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Workforce Planning Insights -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Workforce Planning
                                    Insights</h3>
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
                                                Current Headcount</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                New Hires YTD</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Departures YTD</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Avg Salary</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                High Performers</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($workforcePlanningInsights as $insight): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($insight['department_name']) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $insight['current_headcount'] ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $insight['new_hires_ytd'] ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $insight['departures_ytd'] ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($insight['avg_salary'], 0) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $insight['high_performers'] ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Workforce Risks -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Workforce Risks</h3>
                            </div>
                            <div class="p-6">
                                <div class="space-y-4">
                                    <?php foreach ($workforceRisks as $risk): ?>
                                        <div
                                            class="flex items-center justify-between p-4 rounded-lg bg-[hsl(var(--muted))]">
                                            <div class="flex-1">
                                                <div class="flex items-center space-x-3">
                                                    <div>
                                                        <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($risk['risk_type']); ?>
                                                        </p>
                                                        <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($risk['description']); ?>
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="flex items-center space-x-3">
                                                <span
                                                    class="text-sm font-medium text-[hsl(var(--foreground))]"><?php echo $risk['count']; ?>
                                                    cases</span>
                                                <?php
                                                $severityClass = match ($risk['severity']) {
                                                    'High' => 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400',
                                                    'Medium' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                    'Low' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                    default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                                };
                                                ?>
                                                <span
                                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $severityClass; ?>">
                                                    <?php echo htmlspecialchars($risk['severity']); ?>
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
        // Headcount Trends Chart
        const headcountTrendsData = <?php echo json_encode($headcountTrends); ?>;
        const headcountCtx = document.getElementById('headcountTrendsChart').getContext('2d');

        new Chart(headcountCtx, {
            type: 'line',
            data: {
                labels: headcountTrendsData.map(item => item.period).reverse(),
                datasets: [{
                    label: 'New Hires',
                    data: headcountTrendsData.map(item => item.new_hires).reverse(),
                    borderColor: 'rgb(34, 197, 94)',
                    backgroundColor: 'rgba(34, 197, 94, 0.1)',
                    tension: 0.4,
                    fill: true
                }, {
                    label: 'Active Employees',
                    data: headcountTrendsData.map(item => item.active_employees).reverse(),
                    borderColor: 'rgb(59, 130, 246)',
                    backgroundColor: 'rgba(59, 130, 246, 0.1)',
                    tension: 0.4,
                    yAxisID: 'y1'
                }, {
                    label: 'Departures',
                    data: headcountTrendsData.map(item => item.departures).reverse(),
                    borderColor: 'rgb(239, 68, 68)',
                    backgroundColor: 'rgba(239, 68, 68, 0.1)',
                    tension: 0.4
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

        // Age Distribution Chart
        const ageDistributionData = <?php echo json_encode($ageDistribution); ?>;
        const ageCtx = document.getElementById('ageDistributionChart').getContext('2d');

        new Chart(ageCtx, {
            type: 'doughnut',
            data: {
                labels: ageDistributionData.map(item => item.age_group),
                datasets: [{
                    data: ageDistributionData.map(item => item.count),
                    backgroundColor: [
                        'rgba(59, 130, 246, 0.8)',
                        'rgba(16, 185, 129, 0.8)',
                        'rgba(245, 158, 11, 0.8)',
                        'rgba(239, 68, 68, 0.8)',
                        'rgba(139, 92, 246, 0.8)',
                        'rgba(236, 72, 153, 0.8)'
                    ],
                    borderColor: [
                        'rgb(59, 130, 246)',
                        'rgb(16, 185, 129)',
                        'rgb(245, 158, 11)',
                        'rgb(239, 68, 68)',
                        'rgb(139, 92, 246)',
                        'rgb(236, 72, 153)'
                    ],
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: getComputedStyle(document.documentElement).getPropertyValue('--foreground').trim(),
                            padding: 20
                        }
                    }
                }
            }
        });
    </script>
</body>

</html>