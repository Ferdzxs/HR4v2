<?php
// Payroll Administrator - Payslips
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';
include_once __DIR__ . '/../../shared/table_helper.php';

$activeId = 'payslips';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper and table helper
$db = new DatabaseHelper();
$tableHelper = new TableHelper($db);

// Get current payroll period (from URL parameter or default)
$selectedPeriodId = $_GET['period_id'] ?? null;
if ($selectedPeriodId) {
    $currentPeriod = $db->fetchOne("
        SELECT 
            pp.id,
            pp.period_start,
            pp.period_end,
            pp.status
        FROM payroll_periods pp
        WHERE pp.id = ?
    ", [$selectedPeriodId]);
} else {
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
}

// Get payslips for current period
$payslips = [];
if ($currentPeriod) {
    $payslips = $db->fetchAll("
        SELECT 
            p.id as payslip_id,
            p.payroll_entry_id,
            p.file_path as pdf_file_path,
            p.issue_date as generated_date,
            p.issue_date as distributed_date,
            'generated' as status,
            CONCAT(e.first_name, ' ', e.last_name) as employee_name,
            e.employee_number,
            p.position_title as job_title,
            d.department_name as department,
            pe.net_pay as total_amount,
            1 as entry_count
        FROM payslips p
        JOIN payroll_entries pe ON p.payroll_entry_id = pe.id
        JOIN employees e ON pe.employee_id = e.id
        LEFT JOIN departments d ON e.department_id = d.id
        LEFT JOIN positions p ON e.position_id = p.id
        WHERE pe.period_id = ?
        ORDER BY e.first_name, e.last_name
    ", [$currentPeriod['id']]);
}

// Get payslip summary
$payslipSummary = $db->fetchOne("
    SELECT 
        COUNT(p.id) as total_payslips,
        SUM(pe.net_pay) as total_amount,
        COUNT(pe.id) as total_entries
    FROM payslips p
    JOIN payroll_entries pe ON p.payroll_entry_id = pe.id
    WHERE pe.period_id = ?
", [$currentPeriod['id'] ?? 0]);

// Get payslip generation statistics
$payslipGenerationStats = $db->fetchOne("
    SELECT 
        COUNT(p.id) as generated_count,
        COUNT(p.id) as distributed_count,
        0 as pending_count,
        AVG(pe.net_pay) as avg_amount
    FROM payslips p
    JOIN payroll_entries pe ON p.payroll_entry_id = pe.id
    WHERE pe.period_id = ?
", [$currentPeriod['id'] ?? 0]);

// Get department payslip breakdown
$departmentPayslipBreakdown = $db->fetchAll("
    SELECT 
        d.department_name as department,
        COUNT(p.id) as payslip_count,
        SUM(pe.net_pay) as total_amount,
        AVG(pe.net_pay) as avg_amount
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id AND pe.period_id = ?
    LEFT JOIN payslips p ON pe.id = p.payroll_entry_id
    WHERE e.status = 'Active'
    GROUP BY d.id, d.department_name
    HAVING payslip_count > 0
    ORDER BY total_amount DESC
", [$currentPeriod['id'] ?? 0]);

// Get payslip generation trends
$payslipGenerationTrends = $db->fetchAll("
    SELECT 
        DATE_FORMAT(p.issue_date, '%Y-%m') as month,
        COUNT(p.id) as payslip_count,
        SUM(pe.net_pay) as total_amount,
        COUNT(p.id) as distributed_count
    FROM payslips p
    JOIN payroll_entries pe ON p.payroll_entry_id = pe.id
    WHERE p.issue_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(p.issue_date, '%Y-%m')
    ORDER BY month DESC
    LIMIT 12
");

// Get payslip distribution status
$payslipDistributionStatus = $db->fetchOne("
    SELECT 
        COUNT(p.id) as total_payslips,
        COUNT(p.id) as distributed_payslips,
        COUNT(p.id) as generated_payslips,
        0 as pending_payslips,
        100.0 as distribution_percentage
    FROM payslips p
    JOIN payroll_entries pe ON p.payroll_entry_id = pe.id
    WHERE pe.period_id = ?
", [$currentPeriod['id'] ?? 0]);

// Get payslip generation performance
$payslipGenerationPerformance = $db->fetchOne("
    SELECT 
        AVG(TIMESTAMPDIFF(MINUTE, pe.created_at, p.issue_date)) as avg_generation_delay_minutes,
        COUNT(CASE WHEN p.issue_date <= DATE_ADD(pe.created_at, INTERVAL 1 DAY) THEN 1 END) as on_time_generations,
        COUNT(CASE WHEN p.issue_date > DATE_ADD(pe.created_at, INTERVAL 1 DAY) THEN 1 END) as delayed_generations
    FROM payslips p
    JOIN payroll_entries pe ON p.payroll_entry_id = pe.id
    WHERE pe.period_id = ?
", [$currentPeriod['id'] ?? 0]);

// Get payslip audit logs
$payslipAuditLogs = $db->fetchAll("
    SELECT 
        al.action_type,
        al.table_affected,
        al.new_values,
        al.timestamp,
        u.username
    FROM audit_logs al
    LEFT JOIN users u ON al.user_id = u.id
    WHERE al.table_affected = 'payslips'
    ORDER BY al.timestamp DESC
    LIMIT 20
");

// Get payslip generation errors
$payslipGenerationErrors = $db->fetchAll("
    SELECT 
        'Missing Payroll Entry' as error_type,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        e.employee_number,
        'No payroll entry found for payslip generation' as description,
        'High' as severity
    FROM employees e
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id AND pe.period_id = ?
    LEFT JOIN payslips p ON pe.id = p.payroll_entry_id
    WHERE e.status = 'Active' AND pe.id IS NULL AND p.id IS NULL
    
    UNION ALL
    
    SELECT 
        'Zero Amount' as error_type,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        e.employee_number,
        'Employee has zero or negative amount' as description,
        'High' as severity
    FROM employees e
    JOIN payroll_entries pe ON e.id = pe.employee_id
    WHERE pe.period_id = ? AND pe.net_pay <= 0
    
    ORDER BY severity DESC, employee_name
", [$currentPeriod['id'] ?? 0, $currentPeriod['id'] ?? 0]);

// Handle payslip generation requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'generate_individual':
                $employee_id = $_POST['employee_id'] ?? null;
                $period_id = $_POST['period_id'] ?? null;

                if ($employee_id && $period_id) {
                    // Check if payroll entry exists
                    $payrollEntry = $db->fetchOne("
                        SELECT * FROM payroll_entries 
                        WHERE employee_id = ? AND period_id = ?
                    ", [$employee_id, $period_id]);

                    if ($payrollEntry) {
                        // Check if payslip already exists
                        $existingPayslip = $db->fetchOne("
                            SELECT * FROM payslips 
                            WHERE payroll_entry_id = ?
                        ", [$payrollEntry['id']]);

                        if (!$existingPayslip) {
                            // Generate new payslip
                            $filePath = "/payslips/" . date('Y/m') . "/emp" . str_pad($employee_id, 3, '0', STR_PAD_LEFT) . "_" . date('Ym') . ".pdf";

                            $stmt = $db->query("
                                INSERT INTO payslips (payroll_entry_id, file_path, issue_date) 
                                VALUES (?, ?, CURDATE())
                            ", [$payrollEntry['id'], $filePath]);

                            $payslipId = $stmt ? true : false;

                            if ($payslipId) {
                                $successMessage = "Payslip generated successfully for employee ID: $employee_id";
                            } else {
                                $errorMessage = "Failed to generate payslip for employee ID: $employee_id";
                            }
                        } else {
                            // Regenerate existing payslip
                            $newFilePath = "/payslips/" . date('Y/m') . "/emp" . str_pad($employee_id, 3, '0', STR_PAD_LEFT) . "_" . date('Ym') . "_regenerated_" . time() . ".pdf";

                            $stmt = $db->query("
                                UPDATE payslips 
                                SET file_path = ?, issue_date = CURDATE() 
                                WHERE payroll_entry_id = ?
                            ", [$newFilePath, $payrollEntry['id']]);

                            $updated = $stmt !== false;

                            if ($updated) {
                                $successMessage = "Payslip regenerated successfully for employee ID: $employee_id";
                            } else {
                                $errorMessage = "Failed to regenerate payslip for employee ID: $employee_id";
                            }
                        }
                    } else {
                        $errorMessage = "No payroll entry found for this employee and period";
                    }
                }
                break;

            case 'generate_bulk':
                $period_id = $_POST['period_id'] ?? null;

                if ($period_id) {
                    // Get all employees with payroll entries but no payslips
                    $employeesToProcess = $db->fetchAll("
                        SELECT pe.id as payroll_entry_id, pe.employee_id, e.employee_number
                        FROM payroll_entries pe
                        JOIN employees e ON pe.employee_id = e.id
                        LEFT JOIN payslips p ON pe.id = p.payroll_entry_id
                        WHERE pe.period_id = ? AND p.id IS NULL AND e.status = 'Active'
                    ", [$period_id]);

                    $generatedCount = 0;
                    $errors = [];

                    foreach ($employeesToProcess as $emp) {
                        $filePath = "/payslips/" . date('Y/m') . "/emp" . str_pad($emp['employee_id'], 3, '0', STR_PAD_LEFT) . "_" . date('Ym') . ".pdf";

                        $stmt = $db->query("
                            INSERT INTO payslips (payroll_entry_id, file_path, issue_date) 
                            VALUES (?, ?, CURDATE())
                        ", [$emp['payroll_entry_id'], $filePath]);

                        if ($stmt) {
                            $generatedCount++;
                        } else {
                            $errors[] = "Failed to generate payslip for employee: " . $emp['employee_number'];
                        }
                    }

                    if ($generatedCount > 0) {
                        $successMessage = "Bulk payslip generation completed. Generated $generatedCount payslips.";
                        if (!empty($errors)) {
                            $errorMessage = implode(', ', $errors);
                        }
                    } else {
                        $errorMessage = "No payslips were generated. " . implode(', ', $errors);
                    }
                }
                break;

            case 'regenerate_payslip':
                $payslip_id = $_POST['payslip_id'] ?? null;

                if ($payslip_id) {
                    // Get the payslip details
                    $payslip = $db->fetchOne("
                        SELECT p.*, pe.employee_id 
                        FROM payslips p
                        JOIN payroll_entries pe ON p.payroll_entry_id = pe.id
                        WHERE p.id = ?
                    ", [$payslip_id]);

                    if ($payslip) {
                        // Generate new file path with timestamp
                        $newFilePath = "/payslips/" . date('Y/m') . "/emp" . str_pad($payslip['employee_id'], 3, '0', STR_PAD_LEFT) . "_" . date('Ym') . "_regenerated_" . time() . ".pdf";

                        // Update the payslip with new file path and issue date
                        $stmt = $db->query("
                            UPDATE payslips 
                            SET file_path = ?, issue_date = CURDATE() 
                            WHERE id = ?
                        ", [$newFilePath, $payslip_id]);

                        $updated = $stmt !== false;

                        if ($updated) {
                            $successMessage = "Payslip regenerated successfully for employee ID: " . $payslip['employee_id'];
                        } else {
                            $errorMessage = "Failed to regenerate payslip";
                        }
                    } else {
                        $errorMessage = "Payslip not found";
                    }
                }
                break;
        }
    }
}

// Get employees without payslips for current period
$employeesWithoutPayslips = [];
if ($currentPeriod) {
    $employeesWithoutPayslips = $db->fetchAll("
        SELECT 
            e.id,
            e.employee_number,
            CONCAT(e.first_name, ' ', e.last_name) as employee_name,
            d.department_name,
            pe.net_pay,
            pe.status as payroll_status
        FROM employees e
        JOIN payroll_entries pe ON e.id = pe.employee_id
        LEFT JOIN departments d ON e.department_id = d.id
        LEFT JOIN payslips p ON pe.id = p.payroll_entry_id
        WHERE pe.period_id = ? AND p.id IS NULL AND e.status = 'Active'
        ORDER BY e.first_name, e.last_name
    ", [$currentPeriod['id']]);
}

// Get all employees with payroll entries for current period (for individual generation)
$allEmployeesWithPayroll = [];
if ($currentPeriod) {
    $allEmployeesWithPayroll = $db->fetchAll("
        SELECT 
            e.id,
            e.employee_number,
            CONCAT(e.first_name, ' ', e.last_name) as employee_name,
            d.department_name,
            pe.net_pay,
            pe.status as payroll_status,
            CASE WHEN p.id IS NOT NULL THEN 'Has Payslip' ELSE 'No Payslip' END as payslip_status
        FROM employees e
        JOIN payroll_entries pe ON e.id = pe.employee_id
        LEFT JOIN departments d ON e.department_id = d.id
        LEFT JOIN payslips p ON pe.id = p.payroll_entry_id
        WHERE pe.period_id = ? AND e.status = 'Active'
        ORDER BY e.first_name, e.last_name
    ", [$currentPeriod['id']]);
}

// Get all available payroll periods for selection
$allPayrollPeriods = $db->fetchAll("
    SELECT id, period_start, period_end, status
    FROM payroll_periods
    ORDER BY period_end DESC
");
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
                                Create and distribute payslips (individual or bulk)
                            </p>
                        </div>

                        <!-- Success/Error Messages -->
                        <?php if (isset($successMessage)): ?>
                            <div class="rounded-lg border border-green-200 bg-green-50 dark:bg-green-900/20 p-4">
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
                                            <?php echo htmlspecialchars($successMessage); ?>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if (isset($errorMessage)): ?>
                            <div class="rounded-lg border border-red-200 bg-red-50 dark:bg-red-900/20 p-4">
                                <div class="flex">
                                    <div class="flex-shrink-0">
                                        <svg class="h-5 w-5 text-red-400" viewBox="0 0 20 20" fill="currentColor">
                                            <path fill-rule="evenodd"
                                                d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z"
                                                clip-rule="evenodd" />
                                        </svg>
                                    </div>
                                    <div class="ml-3">
                                        <p class="text-sm font-medium text-red-800 dark:text-red-200">
                                            <?php echo htmlspecialchars($errorMessage); ?>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Payslip Generation Actions -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Payslip Generation</h3>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <!-- Individual Generation -->
                                <div class="space-y-4">
                                    <h4 class="text-md font-medium text-[hsl(var(--foreground))]">Individual Generation
                                    </h4>
                                    <form method="POST" class="space-y-3">
                                        <input type="hidden" name="action" value="generate_individual">

                                        <div>
                                            <label for="period_id"
                                                class="block text-sm font-medium text-[hsl(var(--foreground))] mb-1">
                                                Select Payroll Period
                                            </label>
                                            <select name="period_id" id="period_id" required
                                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-blue-500">
                                                <option value="">Choose a period...</option>
                                                <?php foreach ($allPayrollPeriods as $period): ?>
                                                    <option value="<?php echo $period['id']; ?>" <?php echo ($currentPeriod && $period['id'] == $currentPeriod['id']) ? 'selected' : ''; ?>>
                                                        <?php echo date('M d', strtotime($period['period_start'])); ?> -
                                                        <?php echo date('M d, Y', strtotime($period['period_end'])); ?>
                                                        (<?php echo $period['status']; ?>)
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>

                                        <div>
                                            <label for="employee_id"
                                                class="block text-sm font-medium text-[hsl(var(--foreground))] mb-1">
                                                Select Employee
                                            </label>
                                            <select name="employee_id" id="employee_id" required
                                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-blue-500">
                                                <option value="">Choose an employee...</option>
                                                <?php foreach ($allEmployeesWithPayroll as $emp): ?>
                                                    <option value="<?php echo $emp['id']; ?>">
                                                        <?php echo htmlspecialchars($emp['employee_name'] . ' (' . $emp['employee_number'] . ') - ' . $emp['department_name'] . ' [' . $emp['payslip_status'] . ']'); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>

                                        <button type="submit"
                                            class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium py-2 px-4 rounded-md transition-colors">
                                            Generate Individual Payslip
                                        </button>
                                    </form>
                                </div>

                                <!-- Bulk Generation -->
                                <div class="space-y-4">
                                    <h4 class="text-md font-medium text-[hsl(var(--foreground))]">Bulk Generation</h4>
                                    <div class="space-y-3">
                                        <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                            Generate payslips for all employees with payroll entries but no payslips for
                                            the current period.
                                        </div>
                                        <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                            Employees to process: <?php echo count($employeesWithoutPayslips); ?>
                                        </div>

                                        <form method="POST"
                                            onsubmit="return confirm('Are you sure you want to generate payslips for all <?php echo count($employeesWithoutPayslips); ?> employees?')">
                                            <input type="hidden" name="action" value="generate_bulk">
                                            <input type="hidden" name="period_id"
                                                value="<?php echo $currentPeriod['id'] ?? ''; ?>">

                                            <button type="submit"
                                                class="w-full bg-green-600 hover:bg-green-700 text-white font-medium py-2 px-4 rounded-md transition-colors"
                                                <?php echo count($employeesWithoutPayslips) == 0 ? 'disabled' : ''; ?>>
                                                Generate All Payslips (<?php echo count($employeesWithoutPayslips); ?>)
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Amount
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($payslipSummary['total_amount'] ?? 0, 0); ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Entries
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo number_format($payslipSummary['total_entries'] ?? 0, 0); ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Current
                                            Period</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $currentPeriod ? date('M j', strtotime($currentPeriod['period_start'])) . ' - ' . date('M j, Y', strtotime($currentPeriod['period_end'])) : 'N/A'; ?>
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

                        <!-- Payslip Generation Statistics -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Payslip Generation
                                Statistics</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Generated</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $payslipGenerationStats['generated_count']; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Distributed</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $payslipGenerationStats['distributed_count']; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Pending</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $payslipGenerationStats['pending_count']; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Avg Amount</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($payslipGenerationStats['avg_amount'] ?? 0, 0); ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Payslip Distribution Status -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Payslip Distribution
                                Status</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Total Payslips</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $payslipDistributionStatus['total_payslips']; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Distributed</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $payslipDistributionStatus['distributed_payslips']; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Generated</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $payslipDistributionStatus['generated_payslips']; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Pending</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $payslipDistributionStatus['pending_payslips']; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Distribution %</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $payslipDistributionStatus['distribution_percentage']; ?>%
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Payslip Generation Performance -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Payslip Generation
                                Performance</h3>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Avg Generation Delay</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo number_format($payslipGenerationPerformance['avg_generation_delay_minutes'], 0); ?>
                                        min
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">On Time</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $payslipGenerationPerformance['on_time_generations']; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Delayed</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $payslipGenerationPerformance['delayed_generations']; ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- All Employees with Payroll Entries -->
                        <?php if (!empty($allEmployeesWithPayroll)): ?>
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">All Employees with
                                        Payroll Entries
                                        (<?php echo count($allEmployeesWithPayroll); ?>)</h3>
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
                                                    Net Pay</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Payroll Status</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Payslip Status</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                            <?php foreach ($allEmployeesWithPayroll as $emp): ?>
                                                <tr class="hover:bg-[hsl(var(--muted))]">
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <div class="flex items-center">
                                                            <div
                                                                class="h-10 w-10 rounded-full <?php echo $emp['payslip_status'] == 'Has Payslip' ? 'bg-green-100 dark:bg-green-900/20' : 'bg-orange-100 dark:bg-orange-900/20'; ?> flex items-center justify-center">
                                                                <span
                                                                    class="text-sm font-medium <?php echo $emp['payslip_status'] == 'Has Payslip' ? 'text-green-600 dark:text-green-400' : 'text-orange-600 dark:text-orange-400'; ?>">
                                                                    <?php echo strtoupper(substr($emp['employee_name'], 0, 1)); ?>
                                                                </span>
                                                            </div>
                                                            <div class="ml-4">
                                                                <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                                    <?php echo htmlspecialchars($emp['employee_name']); ?>
                                                                </div>
                                                                <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                                    <?php echo htmlspecialchars($emp['employee_number']); ?>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td
                                                        class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($emp['department_name'] ?? 'Unknown'); ?>
                                                    </td>
                                                    <td
                                                        class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($emp['net_pay'] ?? 0, 0); ?>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <?php
                                                        $statusClass = match ($emp['payroll_status']) {
                                                            'Processed' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                            'Disbursed' => 'bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400',
                                                            'Pending' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                            default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                                        };
                                                        ?>
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                            <?php echo htmlspecialchars($emp['payroll_status']); ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <?php
                                                        $payslipStatusClass = $emp['payslip_status'] == 'Has Payslip'
                                                            ? 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400'
                                                            : 'bg-orange-100 text-orange-800 dark:bg-orange-900/20 dark:text-orange-400';
                                                        ?>
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $payslipStatusClass; ?>">
                                                            <?php echo htmlspecialchars($emp['payslip_status']); ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                        <form method="POST" style="display: inline;">
                                                            <input type="hidden" name="action" value="generate_individual">
                                                            <input type="hidden" name="employee_id"
                                                                value="<?php echo $emp['id']; ?>">
                                                            <input type="hidden" name="period_id"
                                                                value="<?php echo $currentPeriod['id']; ?>">
                                                            <button type="submit"
                                                                class="text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300">
                                                                <?php echo $emp['payslip_status'] == 'Has Payslip' ? 'Regenerate' : 'Generate'; ?>
                                                            </button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Employees Without Payslips -->
                        <?php if (!empty($employeesWithoutPayslips)): ?>
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Employees Without
                                        Payslips
                                        (<?php echo count($employeesWithoutPayslips); ?>)</h3>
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
                                                    Net Pay</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Payroll Status</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                            <?php foreach ($employeesWithoutPayslips as $emp): ?>
                                                <tr class="hover:bg-[hsl(var(--muted))]">
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <div class="flex items-center">
                                                            <div
                                                                class="h-10 w-10 rounded-full bg-orange-100 dark:bg-orange-900/20 flex items-center justify-center">
                                                                <span
                                                                    class="text-sm font-medium text-orange-600 dark:text-orange-400">
                                                                    <?php echo strtoupper(substr($emp['employee_name'], 0, 1)); ?>
                                                                </span>
                                                            </div>
                                                            <div class="ml-4">
                                                                <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                                    <?php echo htmlspecialchars($emp['employee_name']); ?>
                                                                </div>
                                                                <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                                    <?php echo htmlspecialchars($emp['employee_number']); ?>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td
                                                        class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($emp['department_name'] ?? 'Unknown'); ?>
                                                    </td>
                                                    <td
                                                        class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($emp['net_pay'] ?? 0, 0); ?>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <?php
                                                        $statusClass = match ($emp['payroll_status']) {
                                                            'Processed' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                            'Disbursed' => 'bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400',
                                                            'Pending' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                            default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                                        };
                                                        ?>
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                            <?php echo htmlspecialchars($emp['payroll_status']); ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                        <form method="POST" style="display: inline;">
                                                            <input type="hidden" name="action" value="generate_individual">
                                                            <input type="hidden" name="employee_id"
                                                                value="<?php echo $emp['id']; ?>">
                                                            <input type="hidden" name="period_id"
                                                                value="<?php echo $currentPeriod['id']; ?>">
                                                            <button type="submit"
                                                                class="text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300">
                                                                Generate Payslip
                                                            </button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Payslips Table -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Generated Payslips
                                    (<?php echo count($payslips); ?>)</h3>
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
                                                Job Title</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Total Amount</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Generated Date</th>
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
                                                    <div class="flex items-center">
                                                        <div
                                                            class="h-10 w-10 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                                            <span
                                                                class="text-sm font-medium text-blue-600 dark:text-blue-400">
                                                                <?php echo strtoupper(substr($payslip['employee_name'], 0, 1)); ?>
                                                            </span>
                                                        </div>
                                                        <div class="ml-4">
                                                            <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                                <?php echo htmlspecialchars($payslip['employee_name']); ?>
                                                            </div>
                                                            <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                                <?php echo htmlspecialchars($payslip['employee_number']); ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($payslip['department'] ?? 'Unknown'); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($payslip['job_title'] ?? 'Unknown'); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($payslip['total_amount'] ?? 0, 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo $payslip['generated_date'] ? date('M j, Y', strtotime($payslip['generated_date'])) : 'Not Generated'; ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <?php
                                                    $statusClass = match ($payslip['status']) {
                                                        'generated' => 'bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400',
                                                        'distributed' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                        'pending' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                        default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                                    };
                                                    ?>
                                                    <span
                                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                        <?php echo htmlspecialchars($payslip['status']); ?>
                                                    </span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                    <div class="flex space-x-2">
                                                        <button onclick="viewPayslip(<?php echo $payslip['payslip_id']; ?>)"
                                                            class="text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300">
                                                            View
                                                        </button>
                                                        <?php if ($payslip['pdf_file_path']): ?>
                                                            <a href="<?php echo htmlspecialchars($payslip['pdf_file_path']); ?>"
                                                                target="_blank"
                                                                class="text-green-600 hover:text-green-900 dark:text-green-400 dark:hover:text-green-300">
                                                                Download
                                                            </a>
                                                        <?php endif; ?>
                                                        <button
                                                            onclick="regeneratePayslip(<?php echo $payslip['payslip_id']; ?>)"
                                                            class="text-orange-600 hover:text-orange-900 dark:text-orange-400 dark:hover:text-orange-300">
                                                            Regenerate
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Department Payslip Breakdown -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Department Payslip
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
                                                Payslips</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Total Amount</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Avg Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($departmentPayslipBreakdown as $dept): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($dept['department_name']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $dept['payslip_count']; ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($dept['total_amount'] ?? 0, 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($dept['avg_amount'] ?? 0, 0); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Payslip Generation Errors -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Payslip Generation
                                Errors</h3>
                            <div class="space-y-3">
                                <?php if (empty($payslipGenerationErrors)): ?>
                                    <div class="text-center text-[hsl(var(--muted-foreground))] py-4">
                                        <svg class="mx-auto h-8 w-8 text-gray-400" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                        <p class="mt-2 text-sm">No generation errors found</p>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($payslipGenerationErrors as $error): ?>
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

                        <!-- Payslip Audit Logs -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Payslip Audit Logs</h3>
                            <div class="space-y-3">
                                <?php foreach ($payslipAuditLogs as $log): ?>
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
    <script>
        function viewPayslip(payslipId) {
            // Open payslip in a new window or modal
            window.open(`/HR4_COMPEN&INTELLI/payslip_viewer.php?id=${payslipId}`, '_blank', 'width=800,height=600');
        }

        function regeneratePayslip(payslipId) {
            if (confirm('Are you sure you want to regenerate this payslip? This will create a new version.')) {
                // Create a form to submit the regeneration request
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = '';

                const actionInput = document.createElement('input');
                actionInput.type = 'hidden';
                actionInput.name = 'action';
                actionInput.value = 'regenerate_payslip';

                const payslipInput = document.createElement('input');
                payslipInput.type = 'hidden';
                payslipInput.name = 'payslip_id';
                payslipInput.value = payslipId;

                form.appendChild(actionInput);
                form.appendChild(payslipInput);
                document.body.appendChild(form);
                form.submit();
            }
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

        // Simple period change handler - reload page with selected period
        document.getElementById('period_id').addEventListener('change', function () {
            const periodId = this.value;

            if (periodId) {
                // Reload page with period parameter
                const url = new URL(window.location);
                url.searchParams.set('period_id', periodId);
                window.location.href = url.toString();
            }
        });
    </script>
</body>

</html>