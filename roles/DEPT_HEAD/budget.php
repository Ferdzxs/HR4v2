<?php
// Department Head - Staffing Cost Overview
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'budget';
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

// Get team salary data
$teamSalaries = $db->fetchAll("
    SELECT 
        e.id,
        e.employee_number,
        e.first_name,
        e.last_name,
        p.position_title,
        sg.grade_level,
        sg.min_salary,
        sg.max_salary,
        pe.basic_salary,
        pe.overtime,
        pe.deductions,
        pe.net_pay,
        sc.amount as allowance_amount,
        sc.component_type as allowance_type
    FROM employees e
    LEFT JOIN positions p ON e.position_id = p.id
    LEFT JOIN salary_grades sg ON p.salary_grade_id = sg.id
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    LEFT JOIN salary_components sc ON e.id = sc.employee_id
    WHERE e.department_id = ? AND e.status = 'Active'
    ORDER BY pe.basic_salary DESC, e.first_name, e.last_name
", [$departmentId]);

// Get department cost summary
$costSummary = $db->fetchOne("
    SELECT 
        COUNT(e.id) as total_employees,
        COALESCE(SUM(pe.basic_salary), 0) as total_basic_salary,
        COALESCE(SUM(pe.overtime), 0) as total_overtime,
        COALESCE(SUM(pe.deductions), 0) as total_deductions,
        COALESCE(SUM(pe.net_pay), 0) as total_net_pay,
        COALESCE(AVG(pe.basic_salary), 0) as avg_basic_salary,
        COALESCE(SUM(sc.amount), 0) as total_allowances
    FROM employees e
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    LEFT JOIN salary_components sc ON e.id = sc.employee_id
    WHERE e.department_id = ? AND e.status = 'Active'
", [$departmentId]);

// Get salary distribution by grade
$salaryDistribution = $db->fetchAll("
    SELECT 
        sg.grade_level,
        COUNT(e.id) as employee_count,
        COALESCE(SUM(pe.basic_salary), 0) as total_salary,
        COALESCE(AVG(pe.basic_salary), 0) as avg_salary,
        sg.min_salary,
        sg.max_salary
    FROM employees e
    LEFT JOIN positions p ON e.position_id = p.id
    LEFT JOIN salary_grades sg ON p.salary_grade_id = sg.id
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    WHERE e.department_id = ? AND e.status = 'Active'
    GROUP BY sg.id, sg.grade_level, sg.min_salary, sg.max_salary
    ORDER BY sg.grade_level
", [$departmentId]);

// Get monthly cost trends (last 6 months)
$monthlyTrends = $db->fetchAll("
    SELECT 
        DATE_FORMAT(pe.created_at, '%Y-%m') as month,
        COALESCE(SUM(pe.basic_salary), 0) as monthly_cost,
        COUNT(e.id) as employee_count
    FROM employees e
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    WHERE e.department_id = ? AND e.status = 'Active'
        AND pe.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(pe.created_at, '%Y-%m')
    ORDER BY month DESC
", [$departmentId]);

// Get cost breakdown by component
$costBreakdown = $db->fetchAll("
    SELECT 
        'Basic Salary' as component,
        COALESCE(SUM(pe.basic_salary), 0) as amount,
        COUNT(e.id) as employee_count
    FROM employees e
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    WHERE e.department_id = ? AND e.status = 'Active'
    UNION ALL
    SELECT 
        'Overtime' as component,
        COALESCE(SUM(pe.overtime), 0) as amount,
        COUNT(e.id) as employee_count
    FROM employees e
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    WHERE e.department_id = ? AND e.status = 'Active'
    UNION ALL
    SELECT 
        'Allowances' as component,
        COALESCE(SUM(sc.amount), 0) as amount,
        COUNT(DISTINCT e.id) as employee_count
    FROM employees e
    LEFT JOIN salary_components sc ON e.id = sc.employee_id
    WHERE e.department_id = ? AND e.status = 'Active'
    UNION ALL
    SELECT 
        'Deductions' as component,
        COALESCE(SUM(pe.deductions), 0) as amount,
        COUNT(e.id) as employee_count
    FROM employees e
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    WHERE e.department_id = ? AND e.status = 'Active'
", [$departmentId, $departmentId, $departmentId, $departmentId]);

// Get cost per employee analysis
$costPerEmployee = $db->fetchAll("
    SELECT 
        e.id,
        e.first_name,
        e.last_name,
        p.position_title,
        pe.basic_salary,
        pe.overtime,
        COALESCE(sc.amount, 0) as allowances,
        pe.deductions,
        pe.net_pay,
        (pe.basic_salary + pe.overtime + COALESCE(sc.amount, 0)) as total_cost
    FROM employees e
    LEFT JOIN positions p ON e.position_id = p.id
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    LEFT JOIN salary_components sc ON e.id = sc.employee_id
    WHERE e.department_id = ? AND e.status = 'Active'
    ORDER BY total_cost DESC
    LIMIT 10
", [$departmentId]);

// Get cost trends by position
$costByPosition = $db->fetchAll("
    SELECT 
        p.position_title,
        COUNT(e.id) as employee_count,
        COALESCE(SUM(pe.basic_salary), 0) as total_salary,
        COALESCE(AVG(pe.basic_salary), 0) as avg_salary,
        COALESCE(SUM(pe.overtime), 0) as total_overtime,
        COALESCE(SUM(sc.amount), 0) as total_allowances
    FROM employees e
    LEFT JOIN positions p ON e.position_id = p.id
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    LEFT JOIN salary_components sc ON e.id = sc.employee_id
    WHERE e.department_id = ? AND e.status = 'Active'
    GROUP BY p.id, p.position_title
    ORDER BY total_salary DESC
", [$departmentId]);

// Get budget variance analysis
$budgetVariance = $db->fetchOne("
    SELECT 
        COALESCE(SUM(pe.net_pay), 0) as actual_cost,
        ? as budget_allocation,
        (? - COALESCE(SUM(pe.net_pay), 0)) as variance,
        CASE 
            WHEN ? > 0 THEN ((? - COALESCE(SUM(pe.net_pay), 0)) / ?) * 100
            ELSE 0
        END as variance_percentage
    FROM employees e
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    WHERE e.department_id = ? AND e.status = 'Active'
", [$deptHead['budget_allocation'] ?? 0, $deptHead['budget_allocation'] ?? 0, $deptHead['budget_allocation'] ?? 0, $deptHead['budget_allocation'] ?? 0, $deptHead['budget_allocation'] ?? 0, $departmentId]);

// Get cost efficiency metrics
$costEfficiency = $db->fetchOne("
    SELECT 
        COUNT(e.id) as total_employees,
        COALESCE(SUM(pe.net_pay), 0) as total_cost,
        COALESCE(AVG(pe.net_pay), 0) as avg_cost_per_employee,
        COALESCE(SUM(pe.basic_salary), 0) as total_basic_salary,
        COALESCE(SUM(pe.overtime), 0) as total_overtime,
        COALESCE(SUM(sc.amount), 0) as total_allowances,
        COALESCE(SUM(pe.deductions), 0) as total_deductions
    FROM employees e
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    LEFT JOIN salary_components sc ON e.id = sc.employee_id
    WHERE e.department_id = ? AND e.status = 'Active'
", [$departmentId]);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Staffing Cost Overview</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Staffing Cost Overview</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                <?php echo htmlspecialchars($deptHead['department_name'] ?? 'Department'); ?> -
                                Aggregated salary totals of team members (no access to org-wide budgets)
                            </p>
                        </div>

                        <!-- Cost Summary Cards -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total
                                            Employees</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $costSummary['total_employees'] ?? 0; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Basic
                                            Salary</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($costSummary['total_basic_salary'] ?? 0, 0); ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total
                                            Overtime</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($costSummary['total_overtime'] ?? 0, 0); ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Average
                                            Salary</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($costSummary['avg_basic_salary'] ?? 0, 0); ?>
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

                        <!-- Budget Utilization -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Budget Utilization</h3>
                            <div class="space-y-4">
                                <div class="flex justify-between text-sm">
                                    <span class="text-[hsl(var(--muted-foreground))]">Utilized</span>
                                    <span class="font-medium text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($costSummary['total_net_pay'] ?? 0, 0); ?> /
                                        ₱<?php echo number_format($deptHead['budget_allocation'] ?? 0, 0); ?>
                                    </span>
                                </div>
                                <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-2">
                                    <?php
                                    $utilizationPercentage = 0;
                                    if ($deptHead['budget_allocation'] > 0) {
                                        $utilizationPercentage = (($costSummary['total_net_pay'] ?? 0) / $deptHead['budget_allocation']) * 100;
                                    }
                                    ?>
                                    <div class="bg-blue-600 h-2 rounded-full transition-all duration-300"
                                        style="width: <?php echo min($utilizationPercentage, 100); ?>%"></div>
                                </div>
                                <div class="text-right text-sm text-[hsl(var(--muted-foreground))]">
                                    <?php echo number_format($utilizationPercentage, 1); ?>% utilized
                                </div>
                            </div>
                        </div>

                        <!-- Salary Distribution Chart -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Salary Distribution by
                                Grade</h3>
                            <div class="h-64">
                                <canvas id="salaryChart"></canvas>
                            </div>
                        </div>

                        <!-- Cost Breakdown by Component -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Cost Breakdown by
                                Component</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                                <?php foreach ($costBreakdown as $component): ?>
                                    <div
                                        class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--secondary))] p-4">
                                        <div class="flex items-center justify-between">
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($component['component']); ?>
                                                </p>
                                                <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($component['amount'], 0); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo $component['employee_count']; ?> employees
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Budget Variance Analysis -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Budget Variance
                                Analysis</h3>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Actual Cost</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($budgetVariance['actual_cost'] ?? 0, 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Budget Allocation</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($budgetVariance['budget_allocation'] ?? 0, 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Variance</p>
                                    <p
                                        class="text-2xl font-bold <?php echo ($budgetVariance['variance'] ?? 0) >= 0 ? 'text-green-600' : 'text-red-600'; ?>">
                                        ₱<?php echo number_format($budgetVariance['variance'] ?? 0, 0); ?>
                                    </p>
                                    <p
                                        class="text-sm <?php echo ($budgetVariance['variance_percentage'] ?? 0) >= 0 ? 'text-green-600' : 'text-red-600'; ?>">
                                        <?php echo number_format($budgetVariance['variance_percentage'] ?? 0, 1); ?>%
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Cost Efficiency Metrics -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Cost Efficiency Metrics
                            </h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Total Employees</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $costEfficiency['total_employees'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Total Cost</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($costEfficiency['total_cost'] ?? 0, 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Avg Cost per Employee</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($costEfficiency['avg_cost_per_employee'] ?? 0, 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Overtime Ratio</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php
                                        $overtimeRatio = 0;
                                        if (($costEfficiency['total_basic_salary'] ?? 0) > 0) {
                                            $overtimeRatio = (($costEfficiency['total_overtime'] ?? 0) / $costEfficiency['total_basic_salary']) * 100;
                                        }
                                        echo number_format($overtimeRatio, 1);
                                        ?>%
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Cost by Position -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Cost by Position</h3>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Position
                                            </th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Employees
                                            </th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Total Salary
                                            </th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Avg Salary
                                            </th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Overtime
                                            </th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Allowances
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($costByPosition as $position): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($position['position_title'] ?? 'N/A'); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $position['employee_count']; ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($position['total_salary'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($position['avg_salary'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($position['total_overtime'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($position['total_allowances'], 0); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Top Cost Employees -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Top Cost Employees</h3>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Employee
                                            </th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Position
                                            </th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Basic Salary
                                            </th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Overtime
                                            </th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Allowances
                                            </th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Total Cost
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($costPerEmployee as $employee): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <div class="flex items-center">
                                                        <div
                                                            class="h-10 w-10 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                                            <span
                                                                class="text-sm font-medium text-blue-600 dark:text-blue-400">
                                                                <?php echo strtoupper(substr($employee['first_name'], 0, 1) . substr($employee['last_name'], 0, 1)); ?>
                                                            </span>
                                                        </div>
                                                        <div class="ml-4">
                                                            <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                                <?php echo htmlspecialchars($employee['first_name'] . ' ' . $employee['last_name']); ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($employee['position_title'] ?? 'N/A'); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($employee['basic_salary'] ?? 0, 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($employee['overtime'] ?? 0, 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($employee['allowances'] ?? 0, 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($employee['total_cost'] ?? 0, 0); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Team Salary Details -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Team Salary Details</h3>
                            </div>

                            <?php if (empty($teamSalaries)): ?>
                                <div class="p-8 text-center text-[hsl(var(--muted-foreground))]">
                                    <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1">
                                        </path>
                                    </svg>
                                    <p class="mt-2">No salary data available</p>
                                </div>
                            <?php else: ?>
                                <div class="overflow-x-auto">
                                    <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                        <thead class="bg-[hsl(var(--secondary))]">
                                            <tr>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Employee</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Position</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Grade</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Basic Salary</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Overtime</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Allowances</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Net Pay</th>
                                            </tr>
                                        </thead>
                                        <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                            <?php foreach ($teamSalaries as $employee): ?>
                                                <tr class="hover:bg-[hsl(var(--muted))]">
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <div class="flex items-center">
                                                            <div
                                                                class="h-10 w-10 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                                                <span
                                                                    class="text-sm font-medium text-blue-600 dark:text-blue-400">
                                                                    <?php echo strtoupper(substr($employee['first_name'], 0, 1) . substr($employee['last_name'], 0, 1)); ?>
                                                                </span>
                                                            </div>
                                                            <div class="ml-4">
                                                                <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                                    <?php echo htmlspecialchars($employee['first_name'] . ' ' . $employee['last_name']); ?>
                                                                </div>
                                                                <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                                    <?php echo htmlspecialchars($employee['employee_number']); ?>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td
                                                        class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($employee['position_title'] ?? 'N/A'); ?>
                                                    </td>
                                                    <td
                                                        class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($employee['grade_level'] ?? 'N/A'); ?>
                                                    </td>
                                                    <td
                                                        class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($employee['basic_salary'] ?? 0, 0); ?>
                                                    </td>
                                                    <td
                                                        class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($employee['overtime'] ?? 0, 0); ?>
                                                    </td>
                                                    <td
                                                        class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($employee['allowance_amount'] ?? 0, 0); ?>
                                                    </td>
                                                    <td
                                                        class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($employee['net_pay'] ?? 0, 0); ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </section>
                </main>
            </div>
        </div>
    </div>

    <script src="/HR4_COMPEN&INTELLI/shared/scripts.js"></script>
    <script>
        // Salary Distribution Chart
        const salaryData = <?php echo json_encode($salaryDistribution); ?>;
        const ctx = document.getElementById('salaryChart').getContext('2d');

        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: salaryData.map(item => item.grade_level || 'N/A'),
                datasets: [{
                    label: 'Average Salary',
                    data: salaryData.map(item => item.avg_salary || 0),
                    backgroundColor: 'rgba(59, 130, 246, 0.5)',
                    borderColor: 'rgba(59, 130, 246, 1)',
                    borderWidth: 1
                }, {
                    label: 'Employee Count',
                    data: salaryData.map(item => item.employee_count || 0),
                    backgroundColor: 'rgba(16, 185, 129, 0.5)',
                    borderColor: 'rgba(16, 185, 129, 1)',
                    borderWidth: 1,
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
                            text: 'Average Salary (₱)'
                        }
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        title: {
                            display: true,
                            text: 'Employee Count'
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