<?php
// Employee - Payslips
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'payslips';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Get payslips for the employee
$payslips = $db->fetchAll("
    SELECT 
        pe.id,
        pe.basic_salary,
        pe.overtime,
        pe.bonuses,
        pe.deductions,
        pe.net_pay,
        pp.period_start,
        pp.period_end,
        pp.status as period_status,
        ps.file_path,
        ps.issue_date
    FROM payroll_entries pe
    LEFT JOIN payroll_periods pp ON pe.period_id = pp.id
    LEFT JOIN payslips ps ON pe.id = ps.payroll_entry_id
    WHERE pe.employee_id = ?
    ORDER BY pp.period_start DESC
", [$user['employee_id']]);

// Get payslip summary
$payslipSummary = $db->fetchOne("
    SELECT 
        COUNT(pe.id) as total_payslips,
        SUM(pe.basic_salary) as total_basic_salary,
        SUM(pe.overtime) as total_overtime,
        SUM(pe.bonuses) as total_bonuses,
        SUM(pe.deductions) as total_deductions,
        SUM(pe.net_pay) as total_net_pay,
        AVG(pe.net_pay) as avg_net_pay
    FROM payroll_entries pe
    WHERE pe.employee_id = ?
", [$user['employee_id']]);

// Get salary components
$salaryComponents = $db->fetchAll("
    SELECT 
        sc.component_type,
        sc.amount,
        sc.effective_date
    FROM salary_components sc
    WHERE sc.employee_id = ?
    ORDER BY sc.effective_date DESC
", [$user['employee_id']]);

// Get government contributions
$governmentContributions = $db->fetchAll("
    SELECT 
        gc.contribution_type,
        gc.amount,
        pp.period_start,
        pp.period_end
    FROM government_contributions gc
    LEFT JOIN payroll_periods pp ON gc.period_id = pp.id
    WHERE gc.employee_id = ?
    ORDER BY pp.period_start DESC
    LIMIT 6
", [$user['employee_id']]);

// Get tax calculations
$taxCalculations = $db->fetchAll("
    SELECT 
        tc.taxable_income,
        tc.withholding_tax,
        tc.tax_period
    FROM tax_calculations tc
    LEFT JOIN payroll_entries pe ON tc.payroll_entry_id = pe.id
    WHERE pe.employee_id = ?
    ORDER BY tc.tax_period DESC
    LIMIT 6
", [$user['employee_id']]);

// Get employee loans
$employeeLoans = $db->fetchAll("
    SELECT 
        el.loan_type,
        el.loan_amount,
        el.balance,
        el.monthly_deduction,
        el.start_date,
        el.end_date,
        el.status
    FROM employee_loans el
    WHERE el.employee_id = ? AND el.status = 'Active'
    ORDER BY el.start_date DESC
", [$user['employee_id']]);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Payslips</title>
    <script src="https://cdn.tailwindcss.com"></script>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Payslips</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                View, download, or print salary payslips with breakdown
                            </p>
                        </div>

                        <!-- Payslip Summary -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total
                                            Payslips</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $payslipSummary['total_payslips'] ?? 0; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Net Pay
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($payslipSummary['total_net_pay'] ?? 0, 0); ?>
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
                                            Deductions</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($payslipSummary['total_deductions'] ?? 0, 0); ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Average Net
                                            Pay</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($payslipSummary['avg_net_pay'] ?? 0, 0); ?>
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

                        <!-- Additional Summary -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Basic
                                            Salary</p>
                                        <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($payslipSummary['total_basic_salary'] ?? 0, 0); ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-10 w-10 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                        <svg class="h-5 w-5 text-blue-600 dark:text-blue-400" fill="none"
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
                                        <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($payslipSummary['total_overtime'] ?? 0, 0); ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-10 w-10 rounded-full bg-yellow-100 dark:bg-yellow-900/20 flex items-center justify-center">
                                        <svg class="h-5 w-5 text-yellow-600 dark:text-yellow-400" fill="none"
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Bonuses
                                        </p>
                                        <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($payslipSummary['total_bonuses'] ?? 0, 0); ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-10 w-10 rounded-full bg-green-100 dark:bg-green-900/20 flex items-center justify-center">
                                        <svg class="h-5 w-5 text-green-600 dark:text-green-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Salary Components -->
                        <?php if (!empty($salaryComponents)): ?>
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Current Salary
                                        Components</h3>
                                </div>
                                <div class="p-6">
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <?php foreach ($salaryComponents as $component): ?>
                                            <div
                                                class="flex items-center justify-between p-3 border border-[hsl(var(--border))] rounded-lg">
                                                <div>
                                                    <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($component['component_type']); ?>
                                                    </p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        Effective:
                                                        <?php echo date('M d, Y', strtotime($component['effective_date'])); ?>
                                                    </p>
                                                </div>
                                                <div class="text-right">
                                                    <p class="text-sm font-semibold text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($component['amount'], 2); ?>
                                                    </p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        <?php echo ucfirst($component['component_type']); ?>
                                                    </p>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Government Contributions -->
                        <?php if (!empty($governmentContributions)): ?>
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Government Contributions
                                    </h3>
                                </div>
                                <div class="p-6">
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <?php foreach ($governmentContributions as $contribution): ?>
                                            <div
                                                class="flex items-center justify-between p-3 border border-[hsl(var(--border))] rounded-lg">
                                                <div>
                                                    <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($contribution['contribution_type']); ?>
                                                    </p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        <?php echo date('M d', strtotime($contribution['period_start'])); ?> -
                                                        <?php echo date('M d, Y', strtotime($contribution['period_end'])); ?>
                                                    </p>
                                                </div>
                                                <div class="text-right">
                                                    <p class="text-sm font-semibold text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($contribution['amount'], 2); ?>
                                                    </p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        <?php echo ucfirst($contribution['contribution_type']); ?>
                                                    </p>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Active Loans -->
                        <?php if (!empty($employeeLoans)): ?>
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Active Loans</h3>
                                </div>
                                <div class="p-6">
                                    <div class="space-y-4">
                                        <?php foreach ($employeeLoans as $loan): ?>
                                            <div class="p-4 border border-[hsl(var(--border))] rounded-lg">
                                                <div class="flex items-center justify-between mb-2">
                                                    <h4 class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($loan['loan_type']); ?>
                                                    </h4>
                                                    <span
                                                        class="text-xs px-2 py-1 rounded-full bg-yellow-100 dark:bg-yellow-900/20 text-yellow-800 dark:text-yellow-200">
                                                        Active
                                                    </span>
                                                </div>
                                                <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
                                                    <div>
                                                        <p class="text-[hsl(var(--muted-foreground))]">Original Amount</p>
                                                        <p class="font-semibold text-[hsl(var(--foreground))]">
                                                            ₱<?php echo number_format($loan['loan_amount'], 2); ?></p>
                                                    </div>
                                                    <div>
                                                        <p class="text-[hsl(var(--muted-foreground))]">Monthly Payment</p>
                                                        <p class="font-semibold text-[hsl(var(--foreground))]">
                                                            ₱<?php echo number_format($loan['monthly_deduction'], 2); ?></p>
                                                    </div>
                                                    <div>
                                                        <p class="text-[hsl(var(--muted-foreground))]">Remaining Balance</p>
                                                        <p class="font-semibold text-[hsl(var(--foreground))]">
                                                            ₱<?php echo number_format($loan['balance'], 2); ?></p>
                                                    </div>
                                                    <div>
                                                        <p class="text-[hsl(var(--muted-foreground))]">Next Payment</p>
                                                        <p class="font-semibold text-[hsl(var(--foreground))]">
                                                            <?php echo date('M d, Y', strtotime($loan['end_date'])); ?>
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Payslips List -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Payslips
                                    (<?php echo count($payslips); ?>)</h3>
                            </div>

                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Period</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Gross Pay</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Deductions</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Net Pay</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Status</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($payslips as $payslip): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <div>
                                                        <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo date('M d', strtotime($payslip['period_start'])); ?>
                                                            -
                                                            <?php echo date('M d, Y', strtotime($payslip['period_end'])); ?>
                                                        </div>
                                                        <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                            <?php echo date('M d, Y', strtotime($payslip['issue_date'] ?? $payslip['period_end'])); ?>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format(($payslip['basic_salary'] + $payslip['overtime'] + $payslip['bonuses']), 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($payslip['deductions'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($payslip['net_pay'], 0); ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <?php
                                                    $statusClass = match ($payslip['period_status']) {
                                                        'Generated' => 'bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400',
                                                        'Distributed' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                        'Pending' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                        default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                                    };
                                                    ?>
                                                    <span
                                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                        <?php echo htmlspecialchars($payslip['period_status']); ?>
                                                    </span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                    <div class="flex space-x-2">
                                                        <button onclick="viewPayslip(<?php echo $payslip['id']; ?>)"
                                                            class="text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300">
                                                            View
                                                        </button>
                                                        <?php if ($payslip['file_path']): ?>
                                                            <a href="<?php echo htmlspecialchars($payslip['file_path']); ?>"
                                                                target="_blank"
                                                                class="text-green-600 hover:text-green-900 dark:text-green-400 dark:hover:text-green-300">
                                                                Download
                                                            </a>
                                                        <?php endif; ?>
                                                    </div>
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
        function viewPayslip(payslipId) {
            alert('Viewing payslip #' + payslipId);
        }

        function downloadPayslip(filePath) {
            // Create a temporary link to download the file
            const link = document.createElement('a');
            link.href = filePath;
            link.download = filePath.split('/').pop();
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }
    </script>
</body>

</html>