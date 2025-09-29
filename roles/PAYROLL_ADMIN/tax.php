<?php
// Payroll Administrator - Tax & Compliance
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'tax';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Get current payroll period
$currentPeriod = $db->fetchOne("
    SELECT 
        pp.id,
        pp.period_start,
        pp.period_end,
        pp.status
    FROM payroll_periods pp
    WHERE pp.status IN ('Open', 'Processed')
    ORDER BY pp.period_start DESC
    LIMIT 1
");

$taxCalculations = [];
if ($currentPeriod) {
    $taxCalculations = $db->fetchAll("
        SELECT 
            tc.id as tax_calculation_id,
            tc.taxable_income,
            tc.withholding_tax as tax_amount,
            YEAR(tc.tax_period) as tax_year,
            e.employee_number,
            CONCAT(e.first_name, ' ', e.last_name) as employee_name,
            d.department_name as department,
            p.position_title as job_title,
            pe.basic_salary,
            pe.overtime,
            pe.deductions
        FROM tax_calculations tc
        JOIN payroll_entries pe ON tc.payroll_entry_id = pe.id
        JOIN employees e ON pe.employee_id = e.id
        LEFT JOIN departments d ON e.department_id = d.id
        LEFT JOIN positions p ON e.position_id = p.id
        WHERE pe.period_id = ?
        ORDER BY e.first_name, e.last_name
    ", [$currentPeriod['id']]);
}

// Get tax summary
$taxSummary = $db->fetchOne("
    SELECT 
        COUNT(tc.id) as total_employees,
        SUM(tc.taxable_income) as total_taxable_income,
        SUM(tc.withholding_tax) as total_tax_amount,
        AVG(tc.withholding_tax) as avg_tax_amount
    FROM tax_calculations tc
    JOIN payroll_entries pe ON tc.payroll_entry_id = pe.id
    WHERE pe.period_id = ?
", [$currentPeriod['id'] ?? 0]);

// Get government contributions summary
$govContributionsSummary = $db->fetchOne("
    SELECT 
        COUNT(gc.id) as total_contributions,
        SUM(CASE WHEN gc.contribution_type = 'SSS' THEN gc.amount ELSE 0 END) as total_sss,
        SUM(CASE WHEN gc.contribution_type = 'PhilHealth' THEN gc.amount ELSE 0 END) as total_philhealth,
        SUM(CASE WHEN gc.contribution_type = 'PagIBIG' THEN gc.amount ELSE 0 END) as total_pagibig,
        SUM(gc.amount) as total_contributions_amount
    FROM government_contributions gc
    JOIN payroll_entries pe ON gc.payroll_entry_id = pe.id
    WHERE pe.period_id = ?
", [$currentPeriod['id'] ?? 0]);

// Get tax compliance status
$taxComplianceStatus = $db->fetchOne("
    SELECT 
        COUNT(CASE WHEN tc.withholding_tax > 0 THEN 1 END) as employees_with_tax,
        COUNT(CASE WHEN tc.withholding_tax = 0 THEN 1 END) as employees_no_tax,
        COUNT(CASE WHEN tc.taxable_income > 250000 THEN 1 END) as high_income_employees,
        COUNT(CASE WHEN tc.taxable_income <= 250000 THEN 1 END) as low_income_employees
    FROM tax_calculations tc
    JOIN payroll_entries pe ON tc.payroll_entry_id = pe.id
    WHERE pe.period_id = ?
", [$currentPeriod['id'] ?? 0]);

// Get department tax breakdown
$departmentTaxBreakdown = $db->fetchAll("
    SELECT 
        d.department_name as department,
        COUNT(tc.id) as employee_count,
        SUM(tc.taxable_income) as total_taxable_income,
        SUM(tc.withholding_tax) as total_tax_amount,
        AVG(tc.withholding_tax) as avg_tax_amount
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id AND pe.period_id = ?
    LEFT JOIN tax_calculations tc ON pe.id = tc.payroll_entry_id
    WHERE e.status = 'Active'
    GROUP BY d.id, d.department_name
    HAVING employee_count > 0
    ORDER BY total_tax_amount DESC
", [$currentPeriod['id'] ?? 0]);

// Get tax trends
$taxTrends = $db->fetchAll("
    SELECT 
        YEAR(tc.tax_period) as year,
        COUNT(tc.id) as employee_count,
        SUM(tc.taxable_income) as total_taxable_income,
        SUM(tc.withholding_tax) as total_tax_amount
    FROM tax_calculations tc
    WHERE YEAR(tc.tax_period) >= YEAR(CURDATE()) - 2
    GROUP BY YEAR(tc.tax_period)
    ORDER BY year DESC
    LIMIT 6
");

// Get tax brackets analysis
$taxBracketsAnalysis = $db->fetchAll("
    SELECT 
        CASE 
            WHEN tc.taxable_income <= 250000 THEN '0-250k'
            WHEN tc.taxable_income <= 400000 THEN '250k-400k'
            WHEN tc.taxable_income <= 800000 THEN '400k-800k'
            WHEN tc.taxable_income <= 2000000 THEN '800k-2M'
            ELSE '2M+'
        END as tax_bracket,
        COUNT(tc.id) as employee_count,
        SUM(tc.taxable_income) as total_taxable_income,
        SUM(tc.withholding_tax) as total_tax_amount,
        AVG(tc.withholding_tax) as avg_tax_amount
    FROM tax_calculations tc
    JOIN payroll_entries pe ON tc.payroll_entry_id = pe.id
    WHERE pe.period_id = ?
    GROUP BY tax_bracket
    ORDER BY 
        CASE 
            WHEN tc.taxable_income <= 250000 THEN 1
            WHEN tc.taxable_income <= 400000 THEN 2
            WHEN tc.taxable_income <= 800000 THEN 3
            WHEN tc.taxable_income <= 2000000 THEN 4
            ELSE 5
        END
", [$currentPeriod['id'] ?? 0]);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Tax & Compliance</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Tax & Compliance</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                Handle government withholding, reporting, and compliance filings
                            </p>
                        </div>

                        <!-- Tax Summary -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total
                                            Employees</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $taxSummary['total_employees'] ?? 0; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Taxable
                                            Income</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($taxSummary['total_taxable_income'] ?? 0, 0); ?>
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
                                            Tax Amount</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($taxSummary['total_tax_amount'] ?? 0, 0); ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-red-100 dark:bg-red-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-red-600 dark:text-red-400" fill="none"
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Average Tax
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($taxSummary['avg_tax_amount'] ?? 0, 0); ?>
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

                        <!-- Government Contributions Summary -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Government
                                Contributions Summary</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">SSS</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($govContributionsSummary['total_sss'], 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">PhilHealth</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($govContributionsSummary['total_philhealth'], 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">PagIBIG</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($govContributionsSummary['total_pagibig'], 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Total</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($govContributionsSummary['total_contributions_amount'], 0); ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Tax Compliance Status -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Tax Compliance Status
                            </h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">With Tax</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $taxComplianceStatus['employees_with_tax']; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">No Tax</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $taxComplianceStatus['employees_no_tax']; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">High Income</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $taxComplianceStatus['high_income_employees']; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Low Income</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $taxComplianceStatus['low_income_employees']; ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Tax Calculations Table -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Tax Calculations
                                    (<?php echo count($taxCalculations); ?>)</h3>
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
                                                Basic Salary</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Overtime</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Deductions</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Taxable Income</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Withholding Tax</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($taxCalculations as $tax): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <div class="flex items-center">
                                                        <div
                                                            class="h-10 w-10 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                                            <span
                                                                class="text-sm font-medium text-blue-600 dark:text-blue-400">
                                                                <?php echo strtoupper(substr($tax['employee_name'], 0, 1)); ?>
                                                            </span>
                                                        </div>
                                                        <div class="ml-4">
                                                            <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                                <?php echo htmlspecialchars($tax['employee_name']); ?>
                                                            </div>
                                                            <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                                <?php echo htmlspecialchars($tax['employee_number']); ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($tax['basic_salary'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($tax['overtime'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($tax['deductions'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($tax['taxable_income'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($tax['withholding_tax'], 0); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Department Tax Breakdown -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Department Tax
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
                                                Taxable Income</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Withholding Tax</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Avg Tax</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($departmentTaxBreakdown as $dept): ?>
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
                                                    ₱<?php echo number_format($dept['total_taxable_income'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($dept['total_withholding_tax'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($dept['avg_withholding_tax'], 0); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Tax Brackets Analysis -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Tax Brackets Analysis
                            </h3>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Tax Bracket</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Employees</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Taxable Income</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Withholding Tax</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Avg Tax</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($taxBracketsAnalysis as $bracket): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($bracket['tax_bracket']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $bracket['employee_count']; ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($bracket['total_taxable_income'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($bracket['total_withholding_tax'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($bracket['avg_withholding_tax'], 0); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Compliance Reports -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Compliance Reports</h3>
                            <div class="space-y-3">
                                <?php foreach ($complianceReports as $report): ?>
                                    <div
                                        class="flex items-center space-x-4 p-4 rounded-lg border border-[hsl(var(--border))]">
                                        <div class="flex-shrink-0">
                                            <?php
                                            $statusColor = match ($report['status']) {
                                                'Submitted' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                'Pending' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                'Overdue' => 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400',
                                                default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                            };
                                            ?>
                                            <span
                                                class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium <?php echo $statusColor; ?>">
                                                <?php echo $report['status']; ?>
                                            </span>
                                        </div>
                                        <div class="flex-1 min-w-0">
                                            <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                <?php echo htmlspecialchars($report['report_type']); ?>
                                            </p>
                                            <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                                Period: <?php echo htmlspecialchars($report['reporting_period']); ?>
                                            </p>
                                            <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                Due: <?php echo date('M j, Y', strtotime($report['due_date'])); ?>
                                                <?php if ($report['submitted_date']): ?>
                                                    • Submitted:
                                                    <?php echo date('M j, Y', strtotime($report['submitted_date'])); ?>
                                                <?php endif; ?>
                                            </p>
                                        </div>
                                        <div class="flex-shrink-0">
                                            <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                ₱<?php echo number_format($report['amount'], 0); ?>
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
</body>

</html>