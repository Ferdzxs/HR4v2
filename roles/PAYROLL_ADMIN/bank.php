<?php
// Payroll Administrator - Bank Disbursements
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'bank';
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

// Get bank disbursements for current period
$bankDisbursements = [];
if ($currentPeriod) {
    $bankDisbursements = $db->fetchAll("
        SELECT 
            ba.id as bank_account_id,
            ba.bank_name,
            ba.account_number,
            pe.net_pay as amount,
            CONCAT(DATE_FORMAT(pp.period_start, '%M %d'), ' - ', DATE_FORMAT(pp.period_end, '%M %d, %Y')) as period_name,
            pe.created_at as entry_date,
            e.employee_number,
            CONCAT(e.first_name, ' ', e.last_name) as employee_name,
            d.department_name as department,
            p.position_title as job_title
        FROM payroll_entries pe
        JOIN employees e ON pe.employee_id = e.id
        JOIN payroll_periods pp ON pe.period_id = pp.id
        LEFT JOIN bank_accounts ba ON e.id = ba.employee_id
        LEFT JOIN departments d ON e.department_id = d.id
        LEFT JOIN positions p ON e.position_id = p.id
        WHERE pe.period_id = ?
        ORDER BY pe.created_at DESC
    ", [$currentPeriod['id']]);
}

// Get disbursement summary
$disbursementSummary = $db->fetchOne("
    SELECT 
        COUNT(pe.id) as total_disbursements,
        SUM(pe.net_pay) as total_amount,
        COUNT(CASE WHEN ba.id IS NULL THEN 1 END) as pending_count,
        COUNT(CASE WHEN ba.id IS NOT NULL THEN 1 END) as processed_count,
        0 as failed_count
    FROM payroll_entries pe
    LEFT JOIN bank_accounts ba ON pe.employee_id = ba.employee_id
    WHERE pe.period_id = ?
", [$currentPeriod['id'] ?? 0]);

// Get bank summary
$bankSummary = $db->fetchAll("
    SELECT 
        ba.bank_name,
        COUNT(pe.id) as count,
        SUM(pe.net_pay) as total_amount,
        AVG(pe.net_pay) as avg_amount
    FROM payroll_entries pe
    JOIN bank_accounts ba ON pe.employee_id = ba.employee_id
    WHERE pe.period_id = ?
    GROUP BY ba.bank_name
    ORDER BY total_amount DESC
", [$currentPeriod['id'] ?? 0]);

// Get disbursement trends
$disbursementTrends = $db->fetchAll("
    SELECT 
        DATE_FORMAT(pe.created_at, '%Y-%m') as month,
        COUNT(pe.id) as disbursement_count,
        SUM(pe.net_pay) as total_amount,
        COUNT(CASE WHEN ba.id IS NOT NULL THEN 1 END) as processed_count,
        0 as failed_count
    FROM payroll_entries pe
    LEFT JOIN bank_accounts ba ON pe.employee_id = ba.employee_id
    WHERE pe.created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(pe.created_at, '%Y-%m')
    ORDER BY month DESC
    LIMIT 12
");

// Get disbursement performance metrics
$disbursementPerformance = $db->fetchOne("
    SELECT 
        COUNT(CASE WHEN ba.id IS NOT NULL THEN 1 END) as successful_disbursements,
        0 as failed_disbursements,
        COUNT(CASE WHEN ba.id IS NULL THEN 1 END) as pending_disbursements,
        0 as avg_processing_hours,
        SUM(CASE WHEN ba.id IS NOT NULL THEN pe.net_pay ELSE 0 END) as total_processed_amount
    FROM payroll_entries pe
    LEFT JOIN bank_accounts ba ON pe.employee_id = ba.employee_id
    WHERE pe.period_id = ?
", [$currentPeriod['id'] ?? 0]);

// Get department disbursement breakdown
$departmentDisbursementBreakdown = $db->fetchAll("
    SELECT 
        d.department_name as department,
        COUNT(pe.id) as disbursement_count,
        SUM(pe.net_pay) as total_amount,
        AVG(pe.net_pay) as avg_amount,
        COUNT(CASE WHEN ba.id IS NOT NULL THEN 1 END) as processed_count,
        0 as failed_count
    FROM employees e
    JOIN departments d ON e.department_id = d.id
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id AND pe.period_id = ?
    LEFT JOIN bank_accounts ba ON e.id = ba.employee_id
    WHERE e.status = 'Active'
    GROUP BY d.department_name
    HAVING disbursement_count > 0
    ORDER BY total_amount DESC
", [$currentPeriod['id'] ?? 0]);

// Get disbursement reconciliation
$disbursementReconciliation = $db->fetchOne("
    SELECT 
        SUM(pe.net_pay) as total_net_pay,
        SUM(CASE WHEN ba.id IS NOT NULL THEN pe.net_pay ELSE 0 END) as total_disbursed,
        SUM(pe.net_pay) - SUM(CASE WHEN ba.id IS NOT NULL THEN pe.net_pay ELSE 0 END) as reconciliation_difference,
        COUNT(pe.id) as total_payroll_entries,
        COUNT(CASE WHEN ba.id IS NOT NULL THEN pe.id END) as total_disbursements
    FROM payroll_entries pe
    LEFT JOIN bank_accounts ba ON pe.employee_id = ba.employee_id
    WHERE pe.period_id = ?
", [$currentPeriod['id'] ?? 0]);

// Get failed disbursements (employees without bank accounts)
$failedDisbursements = $db->fetchAll("
    SELECT 
        pe.id as entry_id,
        'No Bank Account' as bank_name,
        'N/A' as account_number,
        pe.net_pay as amount,
        'Failed' as status,
        pe.created_at as entry_date,
        pe.created_at as updated_at,
        e.employee_number,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        pe.net_pay
    FROM payroll_entries pe
    JOIN employees e ON pe.employee_id = e.id
    LEFT JOIN bank_accounts ba ON e.id = ba.employee_id
    WHERE pe.period_id = ? AND ba.id IS NULL
    ORDER BY pe.created_at DESC
    LIMIT 10
", [$currentPeriod['id'] ?? 0]);

// Get disbursement audit logs
$disbursementAuditLogs = $db->fetchAll("
    SELECT 
        al.action_type,
        al.table_affected,
        al.new_values,
        al.timestamp,
        u.username
    FROM audit_logs al
    LEFT JOIN users u ON al.user_id = u.id
    WHERE al.table_affected IN ('bank_accounts', 'payroll_entries')
    ORDER BY al.timestamp DESC
    LIMIT 20
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Bank Disbursements</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Bank Disbursements</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                Generate salary disbursement files for banks, reconcile payments
                            </p>
                        </div>

                        <!-- Disbursement Summary -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total
                                            Disbursements</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $disbursementSummary['total_disbursements'] ?? 0; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Amount
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($disbursementSummary['total_amount'] ?? 0, 0); ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Pending</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $disbursementSummary['pending_count'] ?? 0; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Processed</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $disbursementSummary['processed_count'] ?? 0; ?>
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

                        <!-- Bank Summary -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Bank Summary</h3>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <?php foreach ($bankSummary as $bank): ?>
                                    <div class="p-4 rounded-lg bg-[hsl(var(--muted))]">
                                        <div class="flex items-center justify-between">
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($bank['bank_name']); ?>
                                                </p>
                                                <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($bank['total_amount'], 0); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo $bank['count']; ?> disbursements
                                                </p>
                                            </div>
                                            <div
                                                class="h-8 w-8 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                                <svg class="h-4 w-4 text-blue-600 dark:text-blue-400" fill="none"
                                                    stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z">
                                                    </path>
                                                </svg>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Disbursement Performance Metrics -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Disbursement
                                Performance</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Successful</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $disbursementPerformance['successful_disbursements']; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Failed</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $disbursementPerformance['failed_disbursements']; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Pending</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $disbursementPerformance['pending_disbursements']; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Avg Processing (Hrs)</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo number_format($disbursementPerformance['avg_processing_hours'], 1); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Processed Amount</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($disbursementPerformance['total_processed_amount'], 0); ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Disbursement Reconciliation -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Disbursement
                                Reconciliation</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Total Net Pay</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($disbursementReconciliation['total_net_pay'], 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Total Disbursed</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($disbursementReconciliation['total_disbursed'], 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Difference</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($disbursementReconciliation['reconciliation_difference'], 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Coverage</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $disbursementReconciliation['total_disbursements']; ?>/<?php echo $disbursementReconciliation['total_payroll_entries']; ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Disbursements Table -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Disbursements
                                    (<?php echo count($bankDisbursements); ?>)</h3>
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
                                                Bank</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Account</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Department</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Amount</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Status</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($bankDisbursements as $disbursement): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <div class="flex items-center">
                                                        <div
                                                            class="h-10 w-10 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                                            <span
                                                                class="text-sm font-medium text-blue-600 dark:text-blue-400">
                                                                <?php echo strtoupper(substr($disbursement['employee_name'], 0, 1)); ?>
                                                            </span>
                                                        </div>
                                                        <div class="ml-4">
                                                            <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                                <?php echo htmlspecialchars($disbursement['employee_name']); ?>
                                                            </div>
                                                            <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                                <?php echo htmlspecialchars($disbursement['employee_number']); ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($disbursement['bank_name']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($disbursement['account_number'] ?? 'N/A'); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($disbursement['department'] ?? 'Unknown'); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($disbursement['amount'], 0); ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <?php
                                                    $status = $disbursement['bank_account_id'] ? 'Processed' : 'Pending';
                                                    $statusClass = match ($status) {
                                                        'Pending' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                        'Processed' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                        'Failed' => 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400',
                                                        default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                                    };
                                                    ?>
                                                    <span
                                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                        <?php echo htmlspecialchars($status); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Department Disbursement Breakdown -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Department Disbursement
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
                                                Entries</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Total Amount</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Avg Amount</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Processed</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Failed</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($departmentDisbursementBreakdown as $dept): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($dept['department']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $dept['disbursement_count']; ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($dept['total_amount'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($dept['avg_amount'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $dept['processed_count']; ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $dept['failed_count']; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Failed Disbursements -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Failed Disbursements
                            </h3>
                            <div class="space-y-3">
                                <?php if (empty($failedDisbursements)): ?>
                                    <div class="text-center text-[hsl(var(--muted-foreground))] py-4">
                                        <svg class="mx-auto h-8 w-8 text-gray-400" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                        <p class="mt-2 text-sm">No failed disbursements found</p>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($failedDisbursements as $failed): ?>
                                        <div
                                            class="flex items-center space-x-4 p-4 rounded-lg border border-[hsl(var(--border))] bg-red-50 dark:bg-red-900/10">
                                            <div class="flex-shrink-0">
                                                <div
                                                    class="h-10 w-10 rounded-full bg-red-100 dark:bg-red-900/20 flex items-center justify-center">
                                                    <span class="text-sm font-medium text-red-600 dark:text-red-400">
                                                        <?php echo strtoupper(substr($failed['employee_name'], 0, 1)); ?>
                                                    </span>
                                                </div>
                                            </div>
                                            <div class="flex-1 min-w-0">
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($failed['employee_name']); ?>
                                                </p>
                                                <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($failed['bank_name']); ?> •
                                                    <?php echo htmlspecialchars($failed['account_number']); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    Failed:
                                                    <?php echo date('M j, Y g:i A', strtotime($failed['updated_at'])); ?>
                                                </p>
                                            </div>
                                            <div class="flex-shrink-0">
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($failed['amount'], 0); ?>
                                                </p>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Disbursement Audit Logs -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Disbursement Audit Logs
                            </h3>
                            <div class="space-y-3">
                                <?php foreach ($disbursementAuditLogs as $log): ?>
                                    <div class="flex items-center space-x-3 p-3 rounded-lg bg-[hsl(var(--muted))]">
                                        <div class="flex-shrink-0">
                                            <div class="h-2 w-2 bg-blue-500 rounded-full"></div>
                                        </div>
                                        <div class="flex-1 min-w-0">
                                            <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                <?php echo htmlspecialchars($log['action_type']); ?> -
                                                <?php echo htmlspecialchars($log['table_affected']); ?>
                                            </p>
                                            <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                                User: <?php echo htmlspecialchars($log['username']); ?>
                                            </p>
                                            <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                <?php echo date('M j, Y g:i A', strtotime($log['timestamp'])); ?>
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