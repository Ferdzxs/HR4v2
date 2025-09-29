<?php
// Payroll Administrator - Dashboard (Payroll Status Overview)
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';
include_once __DIR__ . '/../../shared/table_helper.php';

$activeId = 'dashboard';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper and table helper
$db = new DatabaseHelper();
$tableHelper = new TableHelper($db);

// Get current payroll period status
$currentPeriod = $db->fetchOne("
    SELECT 
        pp.id,
        pp.period_start,
        pp.period_end,
        pp.status,
        pp.processed_date,
        COUNT(pe.id) as total_entries,
        COUNT(CASE WHEN pe.id IS NOT NULL THEN 1 END) as processed_entries,
        COALESCE(SUM(pe.net_pay), 0) as total_net_pay,
        COALESCE(SUM(pe.basic_salary), 0) as total_basic_salary,
        COALESCE(SUM(pe.overtime), 0) as total_overtime,
        COALESCE(SUM(pe.deductions), 0) as total_deductions
    FROM payroll_periods pp
    LEFT JOIN payroll_entries pe ON pp.id = pe.period_id
    WHERE pp.status IN ('Open', 'Processed')
    ORDER BY pp.period_start DESC
    LIMIT 1
");

// Get pending actions count
$pendingActions = $db->fetchOne("
    SELECT 
        COUNT(CASE WHEN lr.status = 'Pending' THEN 1 END) as pending_leave_requests,
        COUNT(CASE WHEN mi.status = 'Pending' THEN 1 END) as pending_merit_increases,
        COUNT(CASE WHEN bc.status = 'Pending' THEN 1 END) as pending_benefit_claims,
        COUNT(CASE WHEN pe.id IS NULL AND e.status = 'Active' THEN 1 END) as missing_payroll_entries
    FROM employees e
    LEFT JOIN leave_requests lr ON e.id = lr.employee_id
    LEFT JOIN merit_increases mi ON e.id = mi.employee_id
    LEFT JOIN benefit_claims bc ON e.id = bc.employee_id
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id AND pe.period_id = ?
    WHERE e.status = 'Active'
", [$currentPeriod['id'] ?? 0]);

// Get exceptions flagged
$exceptions = $db->fetchAll("
    SELECT 
        'Missing Payroll Entry' as exception_type,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        e.employee_number,
        'No payroll entry found for current period' as description,
        'High' as severity
    FROM employees e
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id AND pe.period_id = ?
    WHERE e.status = 'Active' AND pe.id IS NULL
    
    UNION ALL
    
    SELECT 
        'High Deduction' as exception_type,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        e.employee_number,
        CONCAT('Deductions exceed 30% of basic salary: ₱', FORMAT(pe.deductions, 0)) as description,
        'Medium' as severity
    FROM employees e
    JOIN payroll_entries pe ON e.id = pe.employee_id
    WHERE pe.period_id = ? AND pe.deductions > (pe.basic_salary * 0.3)
    
    UNION ALL
    
    SELECT 
        'Zero Net Pay' as exception_type,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        e.employee_number,
        'Employee has zero or negative net pay' as description,
        'High' as severity
    FROM employees e
    JOIN payroll_entries pe ON e.id = pe.employee_id
    WHERE pe.period_id = ? AND pe.net_pay <= 0
    
    ORDER BY severity DESC, employee_name
", [$currentPeriod['id'] ?? 0, $currentPeriod['id'] ?? 0, $currentPeriod['id'] ?? 0]);

// Get payroll summary statistics
$payrollStats = $db->fetchOne("
    SELECT 
        COUNT(DISTINCT pp.id) as total_periods,
        COUNT(CASE WHEN pp.status = 'Closed' THEN 1 END) as closed_periods,
        COUNT(CASE WHEN pp.status = 'Processed' THEN 1 END) as processed_periods,
        COUNT(CASE WHEN pp.status = 'Open' THEN 1 END) as open_periods,
        COALESCE(SUM(pe.net_pay), 0) as total_payroll_amount,
        COALESCE(AVG(pe.net_pay), 0) as avg_employee_pay,
        COUNT(DISTINCT pe.employee_id) as active_employees
    FROM payroll_periods pp
    LEFT JOIN payroll_entries pe ON pp.id = pe.period_id
    WHERE pp.period_start >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
");

// Get department payroll breakdown
$departmentBreakdown = $db->fetchAll("
    SELECT 
        d.department_name,
        COUNT(pe.id) as employee_count,
        COALESCE(SUM(pe.basic_salary), 0) as total_basic_salary,
        COALESCE(SUM(pe.overtime), 0) as total_overtime,
        COALESCE(SUM(pe.deductions), 0) as total_deductions,
        COALESCE(SUM(pe.net_pay), 0) as total_net_pay,
        COALESCE(AVG(pe.net_pay), 0) as avg_net_pay
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id AND e.status = 'Active'
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id AND pe.period_id = ?
    GROUP BY d.id, d.department_name
    ORDER BY total_net_pay DESC
", [$currentPeriod['id'] ?? 0]);

// Get government contributions summary
$govContributions = $db->fetchOne("
    SELECT 
        COALESCE(SUM(CASE WHEN gc.contribution_type = 'SSS' THEN gc.amount END), 0) as total_sss,
        COALESCE(SUM(CASE WHEN gc.contribution_type = 'PhilHealth' THEN gc.amount END), 0) as total_philhealth,
        COALESCE(SUM(CASE WHEN gc.contribution_type = 'PagIBIG' THEN gc.amount END), 0) as total_pagibig,
        COALESCE(SUM(gc.amount), 0) as total_contributions
    FROM government_contributions gc
    WHERE gc.period_id = ?
", [$currentPeriod['id'] ?? 0]);

// Get tax summary
$taxSummary = $db->fetchOne("
    SELECT 
        COALESCE(SUM(tc.taxable_income), 0) as total_taxable_income,
        COALESCE(SUM(tc.withholding_tax), 0) as total_withholding_tax,
        COALESCE(AVG(tc.withholding_tax), 0) as avg_withholding_tax
    FROM tax_calculations tc
    JOIN payroll_entries pe ON tc.payroll_entry_id = pe.id
    WHERE pe.period_id = ?
", [$currentPeriod['id'] ?? 0]);

// Get recent payroll activities
$recentActivities = $db->fetchAll("
    SELECT 
        'Payroll Entry Created' as activity_type,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        pe.created_at as activity_date,
        CONCAT('₱', FORMAT(pe.net_pay, 0), ' for period ', pp.period_start, ' - ', pp.period_end) as description
    FROM payroll_entries pe
    JOIN employees e ON pe.employee_id = e.id
    JOIN payroll_periods pp ON pe.period_id = pp.id
    WHERE pe.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAYS)
    
    UNION ALL
    
    SELECT 
        'Payroll Period Opened' as activity_type,
        'System' as employee_name,
        pp.created_at as activity_date,
        CONCAT('Period ', pp.period_start, ' - ', pp.period_end, ' opened') as description
    FROM payroll_periods pp
    WHERE pp.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAYS)
    
    ORDER BY activity_date DESC
    LIMIT 10
");

// Get payroll processing timeline
$processingTimeline = $db->fetchAll("
    SELECT 
        pp.period_start,
        pp.period_end,
        pp.status,
        pp.processed_date,
        COUNT(pe.id) as total_entries,
        COALESCE(SUM(pe.net_pay), 0) as total_amount
    FROM payroll_periods pp
    LEFT JOIN payroll_entries pe ON pp.id = pe.period_id
    WHERE pp.period_start >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY pp.id, pp.period_start, pp.period_end, pp.status, pp.processed_date
    ORDER BY pp.period_start DESC
    LIMIT 6
");

// Get payroll cost analysis
$payrollCostAnalysis = $db->fetchOne("
    SELECT 
        COALESCE(SUM(pe.basic_salary), 0) as total_basic_salary,
        COALESCE(SUM(pe.overtime), 0) as total_overtime,
        COALESCE(SUM(pe.bonuses), 0) as total_bonuses,
        COALESCE(SUM(pe.deductions), 0) as total_deductions,
        COALESCE(SUM(pe.net_pay), 0) as total_net_pay,
        COALESCE(SUM(gc.amount), 0) as total_gov_contributions,
        COALESCE(SUM(tc.withholding_tax), 0) as total_tax
    FROM payroll_entries pe
    LEFT JOIN government_contributions gc ON pe.id = gc.payroll_entry_id
    LEFT JOIN tax_calculations tc ON pe.id = tc.payroll_entry_id
    WHERE pe.period_id = ?
", [$currentPeriod['id'] ?? 0]);

// Get employee payroll summary
$employeePayrollSummary = $db->fetchAll("
    SELECT 
        e.employee_number,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        d.department_name,
        pe.basic_salary,
        pe.overtime,
        pe.bonuses,
        pe.deductions,
        pe.net_pay,
        pe.status as payroll_status
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id AND pe.period_id = ?
    WHERE e.status = 'Active'
    ORDER BY pe.net_pay DESC
    LIMIT 10
", [$currentPeriod['id'] ?? 0]);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Payroll Dashboard</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Payroll Status Overview</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                Current payroll run status, pending actions, exceptions flagged
                            </p>
                        </div>

                        <!-- Current Period Status -->
                        <?php if ($currentPeriod): ?>
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between mb-4">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Current Payroll Period
                                    </h3>
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium
                                    <?php
                                    switch ($currentPeriod['status']) {
                                        case 'Open':
                                            echo 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400';
                                            break;
                                        case 'Processed':
                                            echo 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400';
                                            break;
                                        case 'Closed':
                                            echo 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
                                            break;
                                        default:
                                            echo 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
                                    }
                                    ?>">
                                        <?php echo $currentPeriod['status']; ?>
                                    </span>
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                                    <div>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">Period</p>
                                        <p class="text-lg font-semibold text-[hsl(var(--foreground))]">
                                            <?php echo date('M j', strtotime($currentPeriod['period_start'])); ?> -
                                            <?php echo date('M j, Y', strtotime($currentPeriod['period_end'])); ?>
                                        </p>
                                    </div>
                                    <div>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">Entries</p>
                                        <p class="text-lg font-semibold text-[hsl(var(--foreground))]">
                                            <?php echo $currentPeriod['processed_entries']; ?>/<?php echo $currentPeriod['total_entries']; ?>
                                        </p>
                                    </div>
                                    <div>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">Total Net Pay</p>
                                        <p class="text-lg font-semibold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($currentPeriod['total_net_pay'], 0); ?>
                                        </p>
                                    </div>
                                    <div>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">Processed Date</p>
                                        <p class="text-lg font-semibold text-[hsl(var(--foreground))]">
                                            <?php echo $currentPeriod['processed_date'] ? date('M j, Y', strtotime($currentPeriod['processed_date'])) : 'Not Processed'; ?>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Key Metrics -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Payroll
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($payrollStats['total_payroll_amount'], 0); ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Active
                                            Employees</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $payrollStats['active_employees']; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Pending
                                            Actions</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo ($pendingActions['pending_leave_requests'] ?? 0) + ($pendingActions['pending_merit_increases'] ?? 0) + ($pendingActions['pending_benefit_claims'] ?? 0) + ($pendingActions['missing_payroll_entries'] ?? 0); ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Exceptions
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo count($exceptions); ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-red-100 dark:bg-red-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-red-600 dark:text-red-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.732 16.5c-.77.833.192 2.5 1.732 2.5z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Department Payroll Breakdown -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Department Payroll
                                Breakdown</h3>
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
                                                Basic Salary</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Overtime</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Deductions</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Net Pay</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($departmentBreakdown as $dept): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($dept['department_name']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $dept['employee_count']; ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($dept['total_basic_salary'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($dept['total_overtime'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($dept['total_deductions'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($dept['total_net_pay'], 0); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Payroll Cost Analysis -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Payroll Cost Analysis
                            </h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Basic Salary</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($payrollCostAnalysis['total_basic_salary'], 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Overtime</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($payrollCostAnalysis['total_overtime'], 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Bonuses</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($payrollCostAnalysis['total_bonuses'], 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Deductions</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($payrollCostAnalysis['total_deductions'], 0); ?>
                                    </p>
                                </div>
                            </div>
                            <div class="mt-4 grid grid-cols-1 md:grid-cols-3 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Government Contributions</p>
                                    <p class="text-xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($payrollCostAnalysis['total_gov_contributions'], 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Withholding Tax</p>
                                    <p class="text-xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($payrollCostAnalysis['total_tax'], 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Net Pay</p>
                                    <p class="text-xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($payrollCostAnalysis['total_net_pay'], 0); ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Employee Payroll Summary -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Top Employee Payroll
                                Summary</h3>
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
                                                Basic Salary</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Overtime</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Bonuses</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Deductions</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Net Pay</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($employeePayrollSummary as $emp): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($emp['employee_name']); ?>
                                                    <br><span
                                                        class="text-xs text-[hsl(var(--muted-foreground))]"><?php echo $emp['employee_number']; ?></span>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($emp['department_name']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($emp['basic_salary'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($emp['overtime'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($emp['bonuses'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($emp['deductions'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($emp['net_pay'], 0); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Recent Payroll Activities -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Recent Payroll
                                Activities</h3>
                            <div class="space-y-3">
                                <?php foreach ($recentActivities as $activity): ?>
                                    <div class="flex items-center space-x-3 p-3 rounded-lg bg-[hsl(var(--muted))]">
                                        <div class="flex-shrink-0">
                                            <div class="h-2 w-2 bg-blue-500 rounded-full"></div>
                                        </div>
                                        <div class="flex-1 min-w-0">
                                            <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                <?php echo htmlspecialchars($activity['activity_type']); ?>
                                            </p>
                                            <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                                <?php echo htmlspecialchars($activity['description']); ?>
                                            </p>
                                            <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                <?php echo date('M j, Y g:i A', strtotime($activity['activity_date'])); ?>
                                            </p>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Payroll Processing Timeline -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Payroll Processing
                                Timeline</h3>
                            <div class="space-y-4">
                                <?php foreach ($processingTimeline as $period): ?>
                                    <div
                                        class="flex items-center space-x-4 p-4 rounded-lg border border-[hsl(var(--border))]">
                                        <div class="flex-shrink-0">
                                            <?php
                                            $statusColor = match ($period['status']) {
                                                'Open' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                'Processed' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                'Closed' => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400',
                                                default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                            };
                                            ?>
                                            <span
                                                class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium <?php echo $statusColor; ?>">
                                                <?php echo $period['status']; ?>
                                            </span>
                                        </div>
                                        <div class="flex-1 min-w-0">
                                            <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                <?php echo date('M j', strtotime($period['period_start'])); ?> -
                                                <?php echo date('M j, Y', strtotime($period['period_end'])); ?>
                                            </p>
                                            <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                                <?php echo $period['total_entries']; ?> entries •
                                                ₱<?php echo number_format($period['total_amount'], 0); ?>
                                            </p>
                                            <?php if ($period['processed_date']): ?>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    Processed:
                                                    <?php echo date('M j, Y', strtotime($period['processed_date'])); ?>
                                                </p>
                                            <?php endif; ?>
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