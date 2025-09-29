<?php
// Payroll Administrator - Deductions & Contributions
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'deductions';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Get employee loans
$employeeLoans = $db->fetchAll("
    SELECT 
        el.id as loan_id,
        el.loan_type,
        el.loan_amount,
        el.balance as remaining_balance,
        el.monthly_deduction as monthly_payment,
        el.start_date,
        el.end_date,
        el.status,
        e.employee_number,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        d.department_name as department
    FROM employee_loans el
    JOIN employees e ON el.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    ORDER BY el.start_date DESC
");

// Get salary components
$salaryComponents = $db->fetchAll("
    SELECT 
        sc.id as component_id,
        sc.component_type,
        sc.amount,
        sc.effective_date,
        e.employee_number,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        d.department_name as department
    FROM salary_components sc
    JOIN employees e ON sc.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    ORDER BY sc.effective_date DESC
");

// Get deduction summary
$deductionSummary = $db->fetchOne("
    SELECT 
        COUNT(el.id) as total_loans,
        SUM(el.balance) as total_loan_balance,
        SUM(el.monthly_deduction) as total_monthly_deductions,
        COUNT(sc.id) as total_components,
        SUM(sc.amount) as total_component_amount
    FROM employee_loans el
    LEFT JOIN salary_components sc ON el.employee_id = sc.employee_id
    WHERE el.status = 'Active'
");

// Get government contributions
$govContributions = $db->fetchAll("
    SELECT 
        gc.id as contribution_id,
        gc.contribution_type,
        gc.amount as employee_contribution,
        0 as employer_contribution,
        gc.created_at as effective_date,
        'Active' as status,
        e.employee_number,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        d.department_name as department
    FROM government_contributions gc
    JOIN employees e ON gc.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    ORDER BY gc.created_at DESC
");

// Get deduction analytics
$deductionAnalytics = $db->fetchOne("
    SELECT 
        COUNT(DISTINCT el.employee_id) as employees_with_loans,
        AVG(el.loan_amount) as avg_loan_amount,
        AVG(el.monthly_deduction) as avg_monthly_deduction,
        COUNT(CASE WHEN el.balance > 0 THEN 1 END) as active_loans,
        COUNT(CASE WHEN el.balance = 0 THEN 1 END) as completed_loans
    FROM employee_loans el
    WHERE el.status = 'Active'
");

// Get department deduction breakdown
$departmentDeductionBreakdown = $db->fetchAll("
    SELECT 
        d.department_name as department,
        COUNT(el.id) as total_loans,
        SUM(el.balance) as total_balance,
        SUM(el.monthly_deduction) as total_monthly_deductions,
        COUNT(sc.id) as total_components,
        SUM(sc.amount) as total_component_amount
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN employee_loans el ON e.id = el.employee_id AND el.status = 'Active'
    LEFT JOIN salary_components sc ON e.id = sc.employee_id
    WHERE e.status = 'Active'
    GROUP BY d.id, d.department_name
    HAVING total_loans > 0 OR total_components > 0
    ORDER BY total_balance DESC
");

// Get deduction trends
$deductionTrends = $db->fetchAll("
    SELECT 
        DATE_FORMAT(el.start_date, '%Y-%m') as month,
        COUNT(el.id) as new_loans,
        SUM(el.loan_amount) as total_loan_amount,
        SUM(el.monthly_deduction) as total_monthly_deductions
    FROM employee_loans el
    WHERE el.start_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(el.start_date, '%Y-%m')
    ORDER BY month DESC
    LIMIT 12
");

// Get loan performance metrics
$loanPerformanceMetrics = $db->fetchOne("
    SELECT 
        COUNT(CASE WHEN el.balance = 0 THEN 1 END) as completed_loans,
        COUNT(CASE WHEN el.balance > 0 AND el.balance < el.loan_amount THEN 1 END) as in_progress_loans,
        COUNT(CASE WHEN el.balance = el.loan_amount THEN 1 END) as new_loans,
        AVG(DATEDIFF(el.end_date, el.start_date)) as avg_loan_duration_days,
        AVG(el.loan_amount / el.monthly_deduction) as avg_payment_periods
    FROM employee_loans el
    WHERE el.status = 'Active'
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Deductions & Contributions</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Deductions & Contributions</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                Configure/manage deductions (loans, voluntary contributions, benefits)
                            </p>
                        </div>

                        <!-- Summary Cards -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Active Loans
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $deductionSummary['total_loans'] ?? 0; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Loan
                                            Balance</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($deductionSummary['total_loan_balance'] ?? 0, 0); ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Monthly
                                            Deductions</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($deductionSummary['total_monthly_deductions'] ?? 0, 0); ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Salary
                                            Components</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $deductionSummary['total_components'] ?? 0; ?>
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
                        </div>

                        <!-- Employee Loans -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Employee Loans
                                    (<?php echo count($employeeLoans); ?>)</h3>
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
                                                Loan Type</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Loan Amount</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Remaining Balance</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Monthly Payment</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Status</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($employeeLoans as $loan): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <div class="flex items-center">
                                                        <div
                                                            class="h-10 w-10 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                                            <span
                                                                class="text-sm font-medium text-blue-600 dark:text-blue-400">
                                                                <?php echo strtoupper(substr($loan['employee_name'], 0, 1)); ?>
                                                            </span>
                                                        </div>
                                                        <div class="ml-4">
                                                            <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                                <?php echo htmlspecialchars($loan['employee_name']); ?>
                                                            </div>
                                                            <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                                <?php echo htmlspecialchars($loan['employee_number']); ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($loan['loan_type']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($loan['loan_amount'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($loan['remaining_balance'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($loan['monthly_payment'], 0); ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <?php
                                                    $statusClass = $loan['status'] === 'Active'
                                                        ? 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400'
                                                        : 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
                                                    ?>
                                                    <span
                                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                        <?php echo htmlspecialchars($loan['status']); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Salary Components -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Salary Components
                                    (<?php echo count($salaryComponents); ?>)</h3>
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
                                                Component Type</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Amount</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Effective Date</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($salaryComponents as $component): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <div class="flex items-center">
                                                        <div
                                                            class="h-10 w-10 rounded-full bg-green-100 dark:bg-green-900/20 flex items-center justify-center">
                                                            <span
                                                                class="text-sm font-medium text-green-600 dark:text-green-400">
                                                                <?php echo strtoupper(substr($component['employee_name'], 0, 1)); ?>
                                                            </span>
                                                        </div>
                                                        <div class="ml-4">
                                                            <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                                <?php echo htmlspecialchars($component['employee_name']); ?>
                                                            </div>
                                                            <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                                <?php echo htmlspecialchars($component['employee_number']); ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($component['component_type']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($component['amount'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo date('M d, Y', strtotime($component['effective_date'])); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Government Contributions -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Government Contributions
                                    (<?php echo count($govContributions); ?>)</h3>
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
                                                Contribution Type</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Employee Share</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Employer Share</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Effective Date</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Status</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($govContributions as $contribution): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <div class="flex items-center">
                                                        <div
                                                            class="h-10 w-10 rounded-full bg-purple-100 dark:bg-purple-900/20 flex items-center justify-center">
                                                            <span
                                                                class="text-sm font-medium text-purple-600 dark:text-purple-400">
                                                                <?php echo strtoupper(substr($contribution['employee_name'], 0, 1)); ?>
                                                            </span>
                                                        </div>
                                                        <div class="ml-4">
                                                            <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                                <?php echo htmlspecialchars($contribution['employee_name']); ?>
                                                            </div>
                                                            <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                                <?php echo htmlspecialchars($contribution['employee_number']); ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($contribution['contribution_type']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($contribution['employee_contribution'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($contribution['employer_contribution'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo date('M d, Y', strtotime($contribution['effective_date'])); ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <?php
                                                    $statusClass = $contribution['status'] === 'Active'
                                                        ? 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400'
                                                        : 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
                                                    ?>
                                                    <span
                                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                        <?php echo htmlspecialchars($contribution['status']); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>


                        <!-- Deduction Analytics -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Deduction Analytics
                            </h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Employees with Loans</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $deductionAnalytics['employees_with_loans']; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Average Loan Amount</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($deductionAnalytics['avg_loan_amount'], 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Average Monthly Deduction</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($deductionAnalytics['avg_monthly_deduction'], 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Active Loans</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $deductionAnalytics['active_loans']; ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Department Deduction Breakdown -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Department Deduction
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
                                                Total Loans</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Total Balance</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Monthly Deductions</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Components</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($departmentDeductionBreakdown as $dept): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($dept['department']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $dept['total_loans']; ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($dept['total_balance'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($dept['total_monthly_deductions'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $dept['total_components']; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Loan Performance Metrics -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Loan Performance
                                Metrics</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Completed Loans</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $loanPerformanceMetrics['completed_loans']; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">In Progress</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $loanPerformanceMetrics['in_progress_loans']; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">New Loans</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $loanPerformanceMetrics['new_loans']; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Avg Duration (Days)</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo number_format($loanPerformanceMetrics['avg_loan_duration_days'], 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Avg Payment Periods</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo number_format($loanPerformanceMetrics['avg_payment_periods'], 1); ?>
                                    </p>
                                </div>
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