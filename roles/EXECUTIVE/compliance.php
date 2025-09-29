<?php
// Executive - Compliance Summary
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'compliance';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Get compliance metrics
$complianceMetrics = $db->fetchOne("
    SELECT 
        COUNT(e.id) as total_employees,
        COUNT(CASE WHEN ed.sss_no IS NOT NULL AND ed.philhealth_no IS NOT NULL AND ed.pagibig_no IS NOT NULL AND ed.tin_no IS NOT NULL THEN 1 END) as complete_government_ids,
        COUNT(CASE WHEN ed.birth_date IS NOT NULL AND ed.gender IS NOT NULL AND ed.contact_number IS NOT NULL THEN 1 END) as complete_personal_info,
        COUNT(CASE WHEN e.status = 'Active' THEN 1 END) as active_employees
    FROM employees e
    LEFT JOIN employee_details ed ON e.id = ed.employee_id
");

// Get compliance flags
$complianceFlags = $db->fetchAll("
    SELECT 
        'Missing Government IDs' as flag_type,
        COUNT(CASE WHEN ed.sss_no IS NULL OR ed.philhealth_no IS NULL OR ed.pagibig_no IS NULL OR ed.tin_no IS NULL THEN 1 END) as count,
        'High' as severity
    FROM employees e
    LEFT JOIN employee_details ed ON e.id = ed.employee_id
    WHERE e.status = 'Active'
    
    UNION ALL
    
    SELECT 
        'Incomplete Personal Information' as flag_type,
        COUNT(CASE WHEN ed.birth_date IS NULL OR ed.gender IS NULL OR ed.contact_number IS NULL THEN 1 END) as count,
        'Medium' as severity
    FROM employees e
    LEFT JOIN employee_details ed ON e.id = ed.employee_id
    WHERE e.status = 'Active'
    
    UNION ALL
    
    SELECT 
        'Pending Leave Requests' as flag_type,
        COUNT(lr.id) as count,
        'Low' as severity
    FROM leave_requests lr
    WHERE lr.status = 'Pending'
    
    ORDER BY severity DESC, count DESC
");

// Get department compliance
$departmentCompliance = $db->fetchAll("
    SELECT 
        d.department_name,
        COUNT(e.id) as total_employees,
        COUNT(CASE WHEN ed.sss_no IS NOT NULL AND ed.philhealth_no IS NOT NULL AND ed.pagibig_no IS NOT NULL AND ed.tin_no IS NOT NULL THEN 1 END) as compliant_employees,
        ROUND(
            (COUNT(CASE WHEN ed.sss_no IS NOT NULL AND ed.philhealth_no IS NOT NULL AND ed.pagibig_no IS NOT NULL AND ed.tin_no IS NOT NULL THEN 1 END) * 100.0 / COUNT(e.id)), 2
        ) as compliance_rate
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id AND e.status = 'Active'
    LEFT JOIN employee_details ed ON e.id = ed.employee_id
    GROUP BY d.id, d.department_name
    ORDER BY compliance_rate DESC
");

// Get compliance trends
$complianceTrends = $db->fetchAll("
    SELECT 
        DATE_FORMAT(e.hire_date, '%Y-%m') as period,
        COUNT(e.id) as new_hires,
        COUNT(CASE WHEN ed.sss_no IS NOT NULL AND ed.philhealth_no IS NOT NULL AND ed.pagibig_no IS NOT NULL AND ed.tin_no IS NOT NULL THEN 1 END) as compliant_new_hires,
        ROUND(
            (COUNT(CASE WHEN ed.sss_no IS NOT NULL AND ed.philhealth_no IS NOT NULL AND ed.pagibig_no IS NOT NULL AND ed.tin_no IS NOT NULL THEN 1 END) * 100.0 / COUNT(e.id)), 2
        ) as compliance_rate
    FROM employees e
    LEFT JOIN employee_details ed ON e.id = ed.employee_id
    WHERE e.hire_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(e.hire_date, '%Y-%m')
    ORDER BY period DESC
    LIMIT 6
");

// Get document compliance
$documentCompliance = $db->fetchAll("
    SELECT 
        d.department_name,
        COUNT(e.id) as total_employees,
        COUNT(ed.id) as total_documents,
        COUNT(CASE WHEN ed.document_type = 'Contract' THEN 1 END) as contracts,
        COUNT(CASE WHEN ed.document_type = 'ID' THEN 1 END) as ids,
        COUNT(CASE WHEN ed.document_type = 'Certificate' THEN 1 END) as certificates,
        ROUND((COUNT(ed.id) * 100.0 / COUNT(e.id)), 2) as documents_per_employee
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id AND e.status = 'Active'
    LEFT JOIN employee_documents ed ON e.id = ed.employee_id
    GROUP BY d.id, d.department_name
    ORDER BY documents_per_employee DESC
");

// Get audit trail summary
$auditTrailSummary = $db->fetchAll("
    SELECT 
        al.action_type,
        al.table_affected,
        COUNT(al.id) as action_count,
        COUNT(DISTINCT al.user_id) as unique_users,
        MAX(al.timestamp) as last_action
    FROM audit_logs al
    WHERE al.timestamp >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    GROUP BY al.action_type, al.table_affected
    ORDER BY action_count DESC
    LIMIT 10
");

// Get policy compliance
$policyCompliance = $db->fetchAll("
    SELECT 
        'Leave Policy Compliance' as policy_type,
        COUNT(CASE WHEN lr.status = 'Approved' AND DATEDIFF(lr.end_date, lr.start_date) <= 30 THEN 1 END) as compliant_requests,
        COUNT(lr.id) as total_requests,
        ROUND((COUNT(CASE WHEN lr.status = 'Approved' AND DATEDIFF(lr.end_date, lr.start_date) <= 30 THEN 1 END) * 100.0 / COUNT(lr.id)), 2) as compliance_rate
    FROM leave_requests lr
    WHERE lr.start_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    
    UNION ALL
    
    SELECT 
        'Payroll Compliance' as policy_type,
        COUNT(CASE WHEN pe.net_pay > 0 AND pe.basic_salary > 0 THEN 1 END) as compliant_entries,
        COUNT(pe.id) as total_entries,
        ROUND((COUNT(CASE WHEN pe.net_pay > 0 AND pe.basic_salary > 0 THEN 1 END) * 100.0 / COUNT(pe.id)), 2) as compliance_rate
    FROM payroll_entries pe
    WHERE pe.created_at >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH)
    
    UNION ALL
    
    SELECT 
        'Performance Review Compliance' as policy_type,
        COUNT(CASE WHEN pr.rating IS NOT NULL AND pr.review_period_end IS NOT NULL THEN 1 END) as compliant_reviews,
        COUNT(pr.id) as total_reviews,
        ROUND((COUNT(CASE WHEN pr.rating IS NOT NULL AND pr.review_period_end IS NOT NULL THEN 1 END) * 100.0 / COUNT(pr.id)), 2) as compliance_rate
    FROM performance_reviews pr
    WHERE pr.review_period_start >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)
    
    ORDER BY compliance_rate DESC
");

// Get compliance risk indicators
$complianceRiskIndicators = $db->fetchAll("
    SELECT 
        'High Non-Compliance Rate' as risk_type,
        COUNT(CASE WHEN (COUNT(CASE WHEN ed.sss_no IS NOT NULL AND ed.philhealth_no IS NOT NULL AND ed.pagibig_no IS NOT NULL AND ed.tin_no IS NOT NULL THEN 1 END) * 100.0 / COUNT(e.id)) < 70 THEN 1 END) as count,
        'Departments with <70% compliance' as description,
        'High' as severity
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id AND e.status = 'Active'
    LEFT JOIN employee_details ed ON e.id = ed.employee_id
    GROUP BY d.id
    HAVING COUNT(e.id) > 0
    
    UNION ALL
    
    SELECT 
        'Missing Critical Documents' as risk_type,
        COUNT(CASE WHEN ed.id IS NULL OR (SELECT COUNT(*) FROM employee_documents WHERE employee_id = e.id) < 3 THEN 1 END) as count,
        'Employees missing essential documents' as description,
        'Medium' as severity
    FROM employees e
    LEFT JOIN employee_details ed ON e.id = ed.employee_id
    WHERE e.status = 'Active'
    
    UNION ALL
    
    SELECT 
        'Overdue Performance Reviews' as risk_type,
        COUNT(CASE WHEN pr.review_period_end < DATE_SUB(CURDATE(), INTERVAL 6 MONTH) THEN 1 END) as count,
        'Performance reviews overdue >6 months' as description,
        'Low' as severity
    FROM performance_reviews pr
    WHERE pr.review_period_end < DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    
    ORDER BY severity DESC, count DESC
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Compliance Summary</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Compliance Summary</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                High-level compliance metrics and risk alerts
                            </p>
                        </div>

                        <!-- Compliance Metrics -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total
                                            Employees</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $complianceMetrics['total_employees'] ?? 0; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Complete Gov
                                            IDs</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $complianceMetrics['complete_government_ids'] ?? 0; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Complete
                                            Personal Info</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $complianceMetrics['complete_personal_info'] ?? 0; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-yellow-100 dark:bg-yellow-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-yellow-600 dark:text-yellow-400" fill="none"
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Active
                                            Employees</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $complianceMetrics['active_employees'] ?? 0; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-purple-100 dark:bg-purple-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-purple-600 dark:text-purple-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Compliance Flags -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Compliance Risk Alerts
                                </h3>
                            </div>
                            <div class="p-6">
                                <div class="space-y-4">
                                    <?php foreach ($complianceFlags as $flag): ?>
                                        <div
                                            class="flex items-center justify-between p-4 rounded-lg bg-[hsl(var(--muted))]">
                                            <div class="flex-1">
                                                <div class="flex items-center space-x-3">
                                                    <div>
                                                        <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($flag['flag_type']); ?>
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="flex items-center space-x-3">
                                                <span
                                                    class="text-sm font-medium text-[hsl(var(--foreground))]"><?php echo $flag['count']; ?>
                                                    issues</span>
                                                <?php
                                                $severityClass = match ($flag['severity']) {
                                                    'High' => 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400',
                                                    'Medium' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                    'Low' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                    default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                                };
                                                ?>
                                                <span
                                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $severityClass; ?>">
                                                    <?php echo htmlspecialchars($flag['severity']); ?>
                                                </span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Compliance Trends Chart -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Compliance Trends -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Compliance Trends
                                    </h3>
                                </div>
                                <div class="p-6">
                                    <canvas id="complianceTrendsChart" width="400" height="200"></canvas>
                                </div>
                            </div>

                            <!-- Policy Compliance -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Policy Compliance
                                        Rates</h3>
                                </div>
                                <div class="p-6">
                                    <div class="space-y-4">
                                        <?php foreach ($policyCompliance as $policy): ?>
                                            <div
                                                class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                                <div>
                                                    <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?= htmlspecialchars($policy['policy_type']) ?></p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        <?= $policy['compliant_requests'] ?> /
                                                        <?= $policy['total_requests'] ?> compliant</p>
                                                </div>
                                                <div class="text-right">
                                                    <p class="text-lg font-bold text-[hsl(var(--foreground))]">
                                                        <?= $policy['compliance_rate'] ?>%</p>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Document Compliance -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Document Compliance by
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
                                                Employees</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Total Documents</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Contracts</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                IDs</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Certificates</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Docs per Employee</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($documentCompliance as $doc): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($doc['department_name']) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $doc['total_employees'] ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $doc['total_documents'] ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $doc['contracts'] ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $doc['ids'] ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $doc['certificates'] ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $doc['documents_per_employee'] ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Audit Trail Summary -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Audit Trail Summary
                                    (Last 30 Days)</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Action Type</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Table Affected</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Action Count</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Unique Users</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Last Action</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($auditTrailSummary as $audit): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($audit['action_type']) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($audit['table_affected']) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $audit['action_count'] ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $audit['unique_users'] ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?= date('M d, Y H:i', strtotime($audit['last_action'])) ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Department Compliance -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Department Compliance
                                    Rates</h3>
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
                                                Compliant</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Compliance Rate</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($departmentCompliance as $dept): ?>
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
                                                    <?php echo $dept['compliant_employees']; ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <?php
                                                    $rateClass = $dept['compliance_rate'] >= 90 ? 'text-green-600 dark:text-green-400' :
                                                        ($dept['compliance_rate'] >= 70 ? 'text-yellow-600 dark:text-yellow-400' : 'text-red-600 dark:text-red-400');
                                                    ?>
                                                    <span class="text-sm font-medium <?php echo $rateClass; ?>">
                                                        <?php echo $dept['compliance_rate']; ?>%
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Compliance Risk Indicators -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Compliance Risk
                                    Indicators</h3>
                            </div>
                            <div class="p-6">
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <?php foreach ($complianceRiskIndicators as $risk): ?>
                                        <div
                                            class="flex items-center justify-between p-4 rounded-lg bg-[hsl(var(--muted))]">
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($risk['risk_type']) ?></p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?= htmlspecialchars($risk['description']) ?></p>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= $risk['count'] ?> cases</p>
                                                <?php
                                                $severityClass = match ($risk['severity']) {
                                                    'High' => 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400',
                                                    'Medium' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                    'Low' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                    default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                                };
                                                ?>
                                                <span
                                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= $severityClass ?>">
                                                    <?= htmlspecialchars($risk['severity']) ?>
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
        // Compliance Trends Chart
        const complianceTrendsData = <?php echo json_encode($complianceTrends); ?>;
        const complianceCtx = document.getElementById('complianceTrendsChart').getContext('2d');

        new Chart(complianceCtx, {
            type: 'line',
            data: {
                labels: complianceTrendsData.map(item => item.period).reverse(),
                datasets: [{
                    label: 'New Hires',
                    data: complianceTrendsData.map(item => item.new_hires).reverse(),
                    borderColor: 'rgb(59, 130, 246)',
                    backgroundColor: 'rgba(59, 130, 246, 0.1)',
                    tension: 0.4,
                    fill: true,
                    yAxisID: 'y'
                }, {
                    label: 'Compliant New Hires',
                    data: complianceTrendsData.map(item => item.compliant_new_hires).reverse(),
                    borderColor: 'rgb(16, 185, 129)',
                    backgroundColor: 'rgba(16, 185, 129, 0.1)',
                    tension: 0.4,
                    yAxisID: 'y'
                }, {
                    label: 'Compliance Rate (%)',
                    data: complianceTrendsData.map(item => item.compliance_rate).reverse(),
                    borderColor: 'rgb(245, 158, 11)',
                    backgroundColor: 'rgba(245, 158, 11, 0.1)',
                    tension: 0.4,
                    yAxisID: 'y1'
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
                            color: getComputedStyle(document.documentElement).getPropertyValue('--muted-foreground').trim(),
                            callback: function (value) {
                                return value + '%';
                            }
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
    </script>
</body>

</html>