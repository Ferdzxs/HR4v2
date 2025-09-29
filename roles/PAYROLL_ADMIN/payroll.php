<?php
// Payroll Administrator - Payroll Processing
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'payroll';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Handle payroll processing actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $periodId = $_POST['period_id'] ?? 0;

    if ($action === 'process_payroll') {
        $db->query("
            UPDATE payroll_periods 
            SET status = 'Processed', processed_date = CURDATE() 
            WHERE id = ?
        ", [$periodId]);

        $db->query("
            INSERT INTO audit_logs (user_id, action_type, table_affected, new_values) 
            VALUES (?, 'UPDATE', 'payroll_periods', ?)
        ", [$user['id'], json_encode(['period_id' => $periodId, 'status' => 'Processed'])]);

        header('Location: ?page=payroll&success=processed');
        exit;
    } elseif ($action === 'close_payroll') {
        $db->query("
            UPDATE payroll_periods 
            SET status = 'Closed' 
            WHERE id = ?
        ", [$periodId]);

        header('Location: ?page=payroll&success=closed');
        exit;
    }
}

// Get payroll periods
$payrollPeriods = $db->fetchAll("
    SELECT 
        pp.id,
        pp.period_start,
        pp.period_end,
        pp.status,
        pp.processed_date,
        COUNT(pe.id) as total_entries,
        COALESCE(SUM(pe.net_pay), 0) as total_net_pay
    FROM payroll_periods pp
    LEFT JOIN payroll_entries pe ON pp.id = pe.period_id
    GROUP BY pp.id, pp.period_start, pp.period_end, pp.status, pp.processed_date
    ORDER BY pp.period_start DESC
");

// Get current period details
$currentPeriod = $db->fetchOne("
    SELECT 
        pp.id,
        pp.period_start,
        pp.period_end,
        pp.status,
        COUNT(pe.id) as total_entries,
        COUNT(CASE WHEN pe.id IS NOT NULL THEN 1 END) as processed_entries
    FROM payroll_periods pp
    LEFT JOIN payroll_entries pe ON pp.id = pe.period_id
    WHERE pp.status IN ('Open', 'Processed')
    ORDER BY pp.period_start DESC
    LIMIT 1
");

// Get exceptions
$exceptions = $db->fetchAll("
    SELECT 
        'Missing Entry' as issue_type,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        e.employee_number,
        'No payroll entry found' as description,
        'High' as priority
    FROM employees e
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id AND pe.period_id = ?
    WHERE e.status = 'Active' AND pe.id IS NULL
    ORDER BY employee_name
", [$currentPeriod['id'] ?? 0]);

// Get payroll processing statistics
$processingStats = $db->fetchOne("
    SELECT 
        COUNT(DISTINCT pp.id) as total_periods,
        COUNT(CASE WHEN pp.status = 'Open' THEN 1 END) as open_periods,
        COUNT(CASE WHEN pp.status = 'Processed' THEN 1 END) as processed_periods,
        COUNT(CASE WHEN pp.status = 'Closed' THEN 1 END) as closed_periods,
        COALESCE(SUM(pe.net_pay), 0) as total_payroll_amount,
        COUNT(DISTINCT pe.employee_id) as employees_processed
    FROM payroll_periods pp
    LEFT JOIN payroll_entries pe ON pp.id = pe.period_id
    WHERE pp.period_start >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
");

// Get payroll processing timeline
$processingTimeline = $db->fetchAll("
    SELECT 
        pp.period_start,
        pp.period_end,
        pp.status,
        pp.processed_date,
        COUNT(pe.id) as total_entries,
        COALESCE(SUM(pe.net_pay), 0) as total_amount,
        DATEDIFF(pp.period_end, pp.period_start) as period_days
    FROM payroll_periods pp
    LEFT JOIN payroll_entries pe ON pp.id = pe.period_id
    WHERE pp.period_start >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY pp.id, pp.period_start, pp.period_end, pp.status, pp.processed_date
    ORDER BY pp.period_start DESC
    LIMIT 10
");

// Get payroll processing performance
$processingPerformance = $db->fetchOne("
    SELECT 
        AVG(DATEDIFF(pp.processed_date, pp.period_end)) as avg_processing_delay,
        COUNT(CASE WHEN DATEDIFF(pp.processed_date, pp.period_end) <= 1 THEN 1 END) as on_time_processing,
        COUNT(CASE WHEN DATEDIFF(pp.processed_date, pp.period_end) > 1 THEN 1 END) as delayed_processing
    FROM payroll_periods pp
    WHERE pp.status = 'Processed' AND pp.processed_date IS NOT NULL
    AND pp.period_start >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
");

// Get payroll audit logs
$auditLogs = $db->fetchAll("
    SELECT 
        al.action_type,
        al.table_affected,
        al.new_values,
        al.created_at,
        u.username
    FROM audit_logs al
    LEFT JOIN users u ON al.user_id = u.id
    WHERE al.table_affected IN ('payroll_periods', 'payroll_entries')
    ORDER BY al.created_at DESC
    LIMIT 20
");

// Get payroll processing errors
$processingErrors = $db->fetchAll("
    SELECT 
        'High Deduction' as error_type,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        e.employee_number,
        CONCAT('Deductions exceed 30% of basic salary: ₱', FORMAT(pe.deductions, 0)) as description,
        'Medium' as severity
    FROM employees e
    JOIN payroll_entries pe ON e.id = pe.employee_id
    WHERE pe.period_id = ? AND pe.deductions > (pe.basic_salary * 0.3)
    
    UNION ALL
    
    SELECT 
        'Zero Net Pay' as error_type,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        e.employee_number,
        'Employee has zero or negative net pay' as description,
        'High' as severity
    FROM employees e
    JOIN payroll_entries pe ON e.id = pe.employee_id
    WHERE pe.period_id = ? AND pe.net_pay <= 0
    
    ORDER BY severity DESC, employee_name
", [$currentPeriod['id'] ?? 0, $currentPeriod['id'] ?? 0]);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Payroll Processing</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/HR4_COMPEN&INTELLI/shared/styles.css">
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js"></script>
    <link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/main.min.css" rel="stylesheet">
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Payroll Processing</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                Manage payroll runs with calendars, approvals, exception handling, and audit logs
                            </p>
                        </div>

                        <!-- Success Message -->
                        <?php if (isset($_GET['success'])): ?>
                            <div class="rounded-md bg-green-50 dark:bg-green-900/20 p-4">
                                <div class="flex">
                                    <div class="flex-shrink-0">
                                        <svg class="h-5 w-5 text-green-400" viewBox="0 0 20 20" fill="currentColor">
                                            <path fill-rule="evenodd"
                                                d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                                                clip-rule="evenodd" />
                                        </svg>
                                    </div>
                                    <div class="ml-3">
                                        <p class="text-sm font-medium text-green-800 dark:text-green-200">
                                            Payroll <?php echo htmlspecialchars($_GET['success']); ?> successfully!
                                        </p>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Current Period Status -->
                        <?php if ($currentPeriod): ?>
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between mb-4">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Current Payroll Period
                                    </h3>
                                    <div class="flex space-x-2">
                                        <?php if ($currentPeriod['status'] === 'Open'): ?>
                                            <form method="POST" class="inline">
                                                <input type="hidden" name="action" value="process_payroll">
                                                <input type="hidden" name="period_id"
                                                    value="<?php echo $currentPeriod['id']; ?>">
                                                <button type="submit"
                                                    class="px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500">
                                                    Process Payroll
                                                </button>
                                            </form>
                                        <?php elseif ($currentPeriod['status'] === 'Processed'): ?>
                                            <form method="POST" class="inline">
                                                <input type="hidden" name="action" value="close_payroll">
                                                <input type="hidden" name="period_id"
                                                    value="<?php echo $currentPeriod['id']; ?>">
                                                <button type="submit"
                                                    class="px-4 py-2 bg-gray-600 text-white rounded-md hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-gray-500">
                                                    Close Period
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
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
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">Status</p>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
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
                                    <div>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">Entries</p>
                                        <p class="text-lg font-semibold text-[hsl(var(--foreground))]">
                                            <?php echo $currentPeriod['processed_entries']; ?>/<?php echo $currentPeriod['total_entries']; ?>
                                        </p>
                                    </div>
                                    <div>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">Progress</p>
                                        <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-2">
                                            <?php
                                            $progress = $currentPeriod['total_entries'] > 0 ? ($currentPeriod['processed_entries'] / $currentPeriod['total_entries']) * 100 : 0;
                                            ?>
                                            <div class="bg-blue-600 h-2 rounded-full transition-all duration-300"
                                                style="width: <?php echo $progress; ?>%"></div>
                                        </div>
                                        <p class="text-xs text-[hsl(var(--muted-foreground))] mt-1">
                                            <?php echo number_format($progress, 1); ?>% complete
                                        </p>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Payroll Periods -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Payroll Periods</h3>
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
                                                Status</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Entries</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Total Net Pay</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Processed Date</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($payrollPeriods as $period): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo date('M j', strtotime($period['period_start'])); ?> -
                                                        <?php echo date('M j, Y', strtotime($period['period_end'])); ?>
                                                    </div>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                                                    <?php
                                                    switch ($period['status']) {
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
                                                        <?php echo $period['status']; ?>
                                                    </span>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $period['total_entries']; ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($period['total_net_pay'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo $period['processed_date'] ? date('M j, Y', strtotime($period['processed_date'])) : '-'; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Payroll Processing Statistics -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Periods
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $processingStats['total_periods']; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-blue-600 dark:text-blue-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Processed</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $processingStats['processed_periods']; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Amount
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($processingStats['total_payroll_amount'], 0); ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-yellow-100 dark:bg-yellow-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-yellow-600 dark:text-yellow-400" fill="none"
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Employees</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $processingStats['employees_processed']; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-purple-100 dark:bg-purple-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-purple-600 dark:text-purple-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Payroll Processing Performance -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Processing Performance
                            </h3>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Average Delay</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo number_format($processingPerformance['avg_processing_delay'], 1); ?>
                                        days
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">On Time</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $processingPerformance['on_time_processing']; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Delayed</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $processingPerformance['delayed_processing']; ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Payroll Calendar -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Payroll Calendar
                            </h3>
                            <div id="payroll-calendar" class="h-96"></div>
                        </div>

                        <!-- Payroll Processing Timeline -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Processing Timeline
                            </h3>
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

                        <!-- Exceptions and Issues -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Exceptions & Issues
                            </h3>
                            <div class="space-y-3">
                                <?php if (empty($exceptions)): ?>
                                    <div class="text-center text-[hsl(var(--muted-foreground))] py-4">
                                        <svg class="mx-auto h-8 w-8 text-gray-400" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                        <p class="mt-2 text-sm">No exceptions found</p>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($exceptions as $exception): ?>
                                        <div class="flex items-start space-x-3 p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div
                                                class="h-6 w-6 rounded-full bg-red-100 dark:bg-red-900/20 flex items-center justify-center">
                                                <div class="h-2 w-2 rounded-full bg-red-500"></div>
                                            </div>
                                            <div class="flex-1 min-w-0">
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($exception['employee_name']); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($exception['description']); ?>
                                                </p>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Payroll Processing Errors -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Processing Errors</h3>
                            <div class="space-y-3">
                                <?php if (empty($processingErrors)): ?>
                                    <div class="text-center text-[hsl(var(--muted-foreground))] py-4">
                                        <svg class="mx-auto h-8 w-8 text-gray-400" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                        <p class="mt-2 text-sm">No processing errors found</p>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($processingErrors as $error): ?>
                                        <div class="flex items-start space-x-3 p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div class="flex-shrink-0">
                                                <?php
                                                $errorColor = match ($error['severity']) {
                                                    'High' => 'bg-red-100 dark:bg-red-900/20',
                                                    'Medium' => 'bg-yellow-100 dark:bg-yellow-900/20',
                                                    'Low' => 'bg-blue-100 dark:bg-blue-900/20',
                                                    default => 'bg-gray-100 dark:bg-gray-900/20'
                                                };
                                                ?>
                                                <div
                                                    class="h-6 w-6 rounded-full <?php echo $errorColor; ?> flex items-center justify-center">
                                                    <div class="h-2 w-2 rounded-full bg-red-500"></div>
                                                </div>
                                            </div>
                                            <div class="flex-1 min-w-0">
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($error['employee_name']); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($error['description']); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    Severity: <?php echo $error['severity']; ?>
                                                </p>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Payroll Audit Logs -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Audit Logs</h3>
                            <div class="space-y-3">
                                <?php foreach ($auditLogs as $log): ?>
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
                                                <?php echo date('M j, Y g:i A', strtotime($log['created_at'])); ?>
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
    <script>
        // Initialize FullCalendar
        document.addEventListener('DOMContentLoaded', function () {
            const calendarEl = document.getElementById('payroll-calendar');
            const payrollData = <?php echo json_encode($processingTimeline); ?>;

            const calendar = new FullCalendar.Calendar(calendarEl, {
                initialView: 'dayGridMonth',
                headerToolbar: {
                    left: 'prev,next today',
                    center: 'title',
                    right: 'dayGridMonth,listWeek'
                },
                events: payrollData.map(period => ({
                    title: `Payroll ${period.status}`,
                    start: period.period_start,
                    end: period.period_end,
                    color: period.status === 'Open' ? '#f59e0b' :
                        period.status === 'Processed' ? '#10b981' : '#6b7280',
                    extendedProps: {
                        entries: period.total_entries,
                        amount: period.total_amount,
                        processedDate: period.processed_date
                    }
                })),
                eventClick: function (info) {
                    const event = info.event;
                    const props = event.extendedProps;
                    alert(`Payroll Period: ${event.title}\n` +
                        `Entries: ${props.entries}\n` +
                        `Amount: ₱${props.amount.toLocaleString()}\n` +
                        `Processed: ${props.processedDate || 'Not processed'}`);
                },
                height: 'auto',
                dayMaxEvents: 2,
                moreLinkClick: 'popover'
            });

            calendar.render();
        });
    </script>
</body>

</html>