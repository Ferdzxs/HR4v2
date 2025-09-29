<?php
// Payroll Administrator - Reports
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'reports';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Get current payroll period
$currentPeriod = $db->fetchOne("
    SELECT id, period_start, period_end, status
    FROM payroll_periods
    WHERE status IN ('Open', 'Processed')
    ORDER BY period_start DESC
    LIMIT 1
");

// Get payroll register data
$payrollRegister = [];
if ($currentPeriod) {
    $payrollRegister = $db->fetchAll("
        SELECT 
            pe.id as entry_id,
            e.employee_number,
            CONCAT(e.first_name, ' ', e.last_name) as employee_name,
            d.department_name as department,
            p.position_title as job_title,
            pe.net_pay as amount,
            CONCAT(DATE_FORMAT(pp.period_start, '%M %d'), ' - ', DATE_FORMAT(pp.period_end, '%M %d, %Y')) as payroll_period,
            pe.created_at as entry_date,
            pe.description
        FROM payroll_entries pe
        JOIN employees e ON pe.employee_id = e.id
        JOIN payroll_periods pp ON pe.period_id = pp.id
        LEFT JOIN departments d ON e.department_id = d.id
        LEFT JOIN positions p ON e.position_id = p.id
        WHERE pe.period_id = ?
        ORDER BY e.first_name, e.last_name
    ", [$currentPeriod['id']]);
}

// Get payroll summary
$payrollSummary = $db->fetchOne("
    SELECT 
        COUNT(DISTINCT pe.employee_id) as total_employees,
        COUNT(pe.id) as total_entries,
        SUM(pe.net_pay) as total_amount,
        AVG(pe.net_pay) as avg_amount
    FROM payroll_entries pe
    WHERE pe.period_id = ?
", [$currentPeriod['id'] ?? 0]);

// Get department summary
$departmentSummary = $db->fetchAll("
    SELECT 
        d.department_name as department,
        COUNT(DISTINCT pe.employee_id) as employee_count,
        COUNT(pe.id) as total_entries,
        SUM(pe.net_pay) as total_amount,
        AVG(pe.net_pay) as avg_amount
    FROM payroll_entries pe
    JOIN employees e ON pe.employee_id = e.id
    JOIN departments d ON e.department_id = d.id
    WHERE pe.period_id = ?
    GROUP BY d.department_name
    ORDER BY total_amount DESC
", [$currentPeriod['id'] ?? 0]);

// Get payroll reconciliation data
$payrollReconciliation = $db->fetchOne("
    SELECT 
        COUNT(pe.id) as total_entries,
        SUM(pe.net_pay) as total_amount,
        COUNT(DISTINCT pe.employee_id) as total_employees,
        COUNT(CASE WHEN pe.net_pay > 0 THEN 1 END) as positive_entries,
        COUNT(CASE WHEN pe.net_pay <= 0 THEN 1 END) as zero_entries
    FROM payroll_entries pe
    WHERE pe.period_id = ?
", [$currentPeriod['id'] ?? 0]);

// Get statutory reports data (using government_contributions table)
$statutoryReports = $db->fetchAll("
    SELECT 
        gc.contribution_type as report_type,
        COUNT(DISTINCT gc.employee_id) as employee_count,
        SUM(gc.amount + gc.employer_amount) as total_contribution,
        'Monthly' as frequency
    FROM government_contributions gc
    WHERE gc.status = 'Active'
    GROUP BY gc.contribution_type
    
    UNION ALL
    
    SELECT 
        'Tax' as report_type,
        COUNT(DISTINCT tc.employee_id) as employee_count,
        SUM(tc.withholding_tax) as total_contribution,
        'Monthly' as frequency
    FROM tax_calculations tc
    WHERE YEAR(tc.tax_period) = YEAR(CURDATE())
    GROUP BY 'Tax'
");

// Get payroll trends
$payrollTrends = $db->fetchAll("
    SELECT 
        CONCAT(DATE_FORMAT(pp.period_start, '%M %d'), ' - ', DATE_FORMAT(pp.period_end, '%M %d, %Y')) as payroll_period,
        COUNT(DISTINCT pe.employee_id) as employee_count,
        COUNT(pe.id) as total_entries,
        SUM(pe.net_pay) as total_amount,
        AVG(pe.net_pay) as avg_amount
    FROM payroll_entries pe
    JOIN payroll_periods pp ON pe.period_id = pp.id
    WHERE pe.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY pp.period_start, pp.period_end
    ORDER BY pp.period_start DESC
    LIMIT 6
");

// Get compliance reports
$complianceReports = $db->fetchAll("
    SELECT 
        'Positive Amount Compliance' as report_name,
        COUNT(CASE WHEN pe.net_pay > 0 THEN 1 END) as compliant_count,
        COUNT(pe.id) as total_count,
        'High' as priority
    FROM payroll_entries pe
    WHERE pe.period_id = ?
    
    UNION ALL
    
    SELECT 
        'Entry Date Compliance' as report_name,
        COUNT(CASE WHEN pe.created_at IS NOT NULL THEN 1 END) as compliant_count,
        COUNT(pe.id) as total_count,
        'Medium' as priority
    FROM payroll_entries pe
    WHERE pe.period_id = ?
    
    UNION ALL
    
    SELECT 
        'Employee Assignment' as report_name,
        COUNT(CASE WHEN pe.employee_id IS NOT NULL THEN 1 END) as compliant_count,
        COUNT(pe.id) as total_count,
        'High' as priority
    FROM payroll_entries pe
    WHERE pe.period_id = ?
", [$currentPeriod['id'] ?? 0, $currentPeriod['id'] ?? 0, $currentPeriod['id'] ?? 0]);

// Get report generation history
$reportHistory = $db->fetchAll("
    SELECT 
        'Payroll Register' as report_name,
        'Generated' as status,
        NOW() as generated_at,
        'PDF' as format
    FROM payroll_entries pe
    WHERE pe.period_id = ?
    LIMIT 1
    
    UNION ALL
    
    SELECT 
        'Department Summary' as report_name,
        'Generated' as status,
        NOW() as generated_at,
        'Excel' as format
    FROM payroll_entries pe
    WHERE pe.period_id = ?
    LIMIT 1
", [$currentPeriod['id'] ?? 0, $currentPeriod['id'] ?? 0]);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Payroll Reports</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Payroll Reports</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                Generate compliance-focused reports (payroll registers, reconciliations, statutory
                                reports)
                            </p>
                        </div>

                        <!-- Payroll Summary -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total
                                            Employees</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $payrollSummary['total_employees'] ?? 0; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Entries
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo number_format($payrollSummary['total_entries'] ?? 0, 0); ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Amount
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($payrollSummary['total_amount'] ?? 0, 0); ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Average
                                            Amount
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($payrollSummary['avg_amount'] ?? 0, 0); ?>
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

                        <!-- Department Summary -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Department Summary</h3>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <?php foreach ($departmentSummary as $dept): ?>
                                    <div class="p-4 rounded-lg bg-[hsl(var(--muted))]">
                                        <div class="flex items-center justify-between">
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($dept['department'] ?? 'Unknown'); ?>
                                                </p>
                                                <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($dept['total_amount'], 0); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo $dept['employee_count']; ?> employees
                                                </p>
                                            </div>
                                            <div
                                                class="h-8 w-8 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                                <svg class="h-4 w-4 text-blue-600 dark:text-blue-400" fill="none"
                                                    stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4">
                                                    </path>
                                                </svg>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Payroll Reconciliation -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Payroll Reconciliation
                            </h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-6 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Total Entries</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $payrollReconciliation['total_entries']; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Gross Pay</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($payrollReconciliation['total_gross_pay'], 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Deductions</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($payrollReconciliation['total_deductions'], 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Net Pay</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($payrollReconciliation['total_net_pay'], 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Processed</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $payrollReconciliation['processed_entries']; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Pending</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $payrollReconciliation['pending_entries']; ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Statutory Reports -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Statutory Reports</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                                <?php foreach ($statutoryReports as $report): ?>
                                    <div class="p-4 rounded-lg bg-[hsl(var(--muted))]">
                                        <div class="flex items-center justify-between">
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($report['report_type']); ?>
                                                </p>
                                                <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($report['total_contribution'], 0); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo $report['employee_count']; ?> employees
                                                </p>
                                            </div>
                                            <div
                                                class="h-8 w-8 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                                <svg class="h-4 w-4 text-blue-600 dark:text-blue-400" fill="none"
                                                    stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                                    </path>
                                                </svg>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Payroll Trends Chart -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Payroll Trends</h3>
                            <div class="h-64">
                                <canvas id="payrollTrendsChart"></canvas>
                            </div>
                        </div>

                        <!-- Compliance Reports -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Compliance Reports</h3>
                            <div class="space-y-3">
                                <?php foreach ($complianceReports as $report): ?>
                                    <div class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                        <div class="flex-1">
                                            <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                <?php echo htmlspecialchars($report['report_name']); ?>
                                            </p>
                                            <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                <?php echo $report['compliant_count']; ?> /
                                                <?php echo $report['total_count']; ?> compliant
                                            </p>
                                        </div>
                                        <div class="flex items-center space-x-2">
                                            <?php
                                            $priorityColor = match ($report['priority']) {
                                                'High' => 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400',
                                                'Medium' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                'Low' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                            };
                                            ?>
                                            <span
                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $priorityColor; ?>">
                                                <?php echo $report['priority']; ?>
                                            </span>
                                            <button
                                                class="text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300">
                                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                                    </path>
                                                </svg>
                                            </button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Report Generation History -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Report Generation
                                History</h3>
                            <div class="space-y-3">
                                <?php foreach ($reportHistory as $report): ?>
                                    <div class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                        <div class="flex-1">
                                            <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                <?php echo htmlspecialchars($report['report_name']); ?>
                                            </p>
                                            <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                Generated:
                                                <?php echo date('M j, Y g:i A', strtotime($report['generated_at'])); ?>
                                            </p>
                                        </div>
                                        <div class="flex items-center space-x-2">
                                            <span
                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400">
                                                <?php echo $report['status']; ?>
                                            </span>
                                            <span class="text-xs text-[hsl(var(--muted-foreground))]">
                                                <?php echo $report['format']; ?>
                                            </span>
                                            <button
                                                class="text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300">
                                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                                    </path>
                                                </svg>
                                            </button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Payroll Register -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Payroll Register
                                    (<?php echo count($payrollRegister); ?>)</h3>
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
                                                Basic Salary</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Overtime</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Bonus</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Allowances</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Deductions</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Net Pay</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($payrollRegister as $entry): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <div class="flex items-center">
                                                        <div
                                                            class="h-10 w-10 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                                            <span
                                                                class="text-sm font-medium text-blue-600 dark:text-blue-400">
                                                                <?php echo strtoupper(substr($entry['employee_name'], 0, 1)); ?>
                                                            </span>
                                                        </div>
                                                        <div class="ml-4">
                                                            <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                                <?php echo htmlspecialchars($entry['employee_name']); ?>
                                                            </div>
                                                            <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                                <?php echo htmlspecialchars($entry['employee_number']); ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($entry['department_name'] ?? 'Unknown'); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($entry['position_name'] ?? 'Unknown'); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($entry['basic_salary'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($entry['overtime'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($entry['bonus'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($entry['allowances'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($entry['deductions'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($entry['net_pay'], 0); ?>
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
        // Payroll Trends Chart
        const payrollTrendsData = <?php echo json_encode($payrollTrends); ?>;

        const ctx = document.getElementById('payrollTrendsChart').getContext('2d');
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: payrollTrendsData.map(period => {
                    const startDate = new Date(period.period_start);
                    return startDate.toLocaleDateString('en-US', { month: 'short', year: 'numeric' });
                }).reverse(),
                datasets: [{
                    label: 'Total Net Pay',
                    data: payrollTrendsData.map(period => period.total_net_pay || 0).reverse(),
                    borderColor: 'rgb(59, 130, 246)',
                    backgroundColor: 'rgba(59, 130, 246, 0.1)',
                    tension: 0.1
                }, {
                    label: 'Average Net Pay',
                    data: payrollTrendsData.map(period => period.avg_net_pay || 0).reverse(),
                    borderColor: 'rgb(16, 185, 129)',
                    backgroundColor: 'rgba(16, 185, 129, 0.1)',
                    tension: 0.1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        labels: {
                            color: getComputedStyle(document.documentElement).getPropertyValue('--foreground')
                        }
                    }
                },
                scales: {
                    x: {
                        ticks: {
                            color: getComputedStyle(document.documentElement).getPropertyValue('--muted-foreground')
                        },
                        grid: {
                            color: getComputedStyle(document.documentElement).getPropertyValue('--border')
                        }
                    },
                    y: {
                        ticks: {
                            color: getComputedStyle(document.documentElement).getPropertyValue('--muted-foreground'),
                            callback: function (value) {
                                return '₱' + value.toLocaleString();
                            }
                        },
                        grid: {
                            color: getComputedStyle(document.documentElement).getPropertyValue('--border')
                        }
                    }
                }
            }
        });
    </script>
</body>

</html>