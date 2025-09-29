<?php
// Employee - Dashboard (Home Page)
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'dashboard';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Get employee details
$employee = $db->fetchOne("
    SELECT 
        e.id,
        e.employee_number,
        e.first_name,
        e.last_name,
        e.hire_date,
        e.status,
        d.department_name,
        p.position_title,
        ed.email,
        ed.contact_number,
        ed.birth_date,
        ed.gender,
        ed.civil_status
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN positions p ON e.position_id = p.id
    LEFT JOIN employee_details ed ON e.id = ed.employee_id
    WHERE e.id = ?
", [$user['employee_id']]);

// Get recent payslips
$recentPayslips = $db->fetchAll("
    SELECT 
        pe.id,
        pe.basic_salary,
        pe.overtime,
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
    LIMIT 3
", [$user['employee_id']]);

// Get pending leave requests
$pendingLeaveRequests = $db->fetchAll("
    SELECT 
        lr.id,
        lr.start_date,
        lr.end_date,
        lr.status,
        lr.created_at,
        lp.policy_name,
        lp.leave_type
    FROM leave_requests lr
    JOIN leave_policies lp ON lr.policy_id = lp.id
    WHERE lr.employee_id = ? AND lr.status = 'Pending'
    ORDER BY lr.created_at DESC
    LIMIT 3
", [$user['employee_id']]);

// Get leave balances
$leaveBalances = $db->fetchAll("
    SELECT 
        lb.available_days,
        lb.used_days,
        lp.policy_name,
        lp.leave_type,
        lp.max_balance
    FROM leave_balances lb
    JOIN leave_policies lp ON lb.policy_id = lp.id
    WHERE lb.employee_id = ?
    ORDER BY lp.leave_type
", [$user['employee_id']]);

// Get active benefits
$activeBenefits = $db->fetchAll("
    SELECT 
        be.id,
        hp.plan_name,
        pr.provider_name,
        hp.premium_amount,
        be.enrollment_date,
        be.status
    FROM benefit_enrollments be
    JOIN hmo_plans hp ON be.plan_id = hp.id
    JOIN providers pr ON hp.provider_id = pr.id
    WHERE be.employee_id = ? AND be.status = 'Active'
    ORDER BY be.enrollment_date DESC
    LIMIT 3
", [$user['employee_id']]);

// Get recent benefit claims
$recentClaims = $db->fetchAll("
    SELECT 
        bc.id,
        bc.claim_amount,
        bc.claim_date,
        bc.status,
        hp.plan_name
    FROM benefit_claims bc
    JOIN hmo_plans hp ON bc.plan_id = hp.id
    WHERE bc.employee_id = ?
    ORDER BY bc.claim_date DESC
    LIMIT 3
", [$user['employee_id']]);

// Get recent documents
$recentDocuments = $db->fetchAll("
    SELECT 
        ed.id,
        ed.document_type,
        ed.upload_date,
        ed.file_path
    FROM employee_documents ed
    WHERE ed.employee_id = ?
    ORDER BY ed.upload_date DESC
    LIMIT 3
", [$user['employee_id']]);

// Get upcoming birthdays (colleagues)
$upcomingBirthdays = $db->fetchAll("
    SELECT 
        e.first_name,
        e.last_name,
        ed.birth_date,
        d.department_name
    FROM employees e
    LEFT JOIN employee_details ed ON e.id = ed.employee_id
    LEFT JOIN departments d ON e.department_id = d.id
    WHERE e.id != ? AND e.status = 'Active' 
    AND MONTH(ed.birth_date) = MONTH(CURDATE()) 
    AND DAY(ed.birth_date) >= DAY(CURDATE())
    ORDER BY DAY(ed.birth_date)
    LIMIT 3
", [$user['employee_id']]);

// Get performance review status
$performanceReview = $db->fetchOne("
    SELECT 
        pr.rating,
        pr.review_period_start,
        pr.review_period_end,
        pr.feedback
    FROM performance_reviews pr
    WHERE pr.employee_id = ?
    ORDER BY pr.review_period_end DESC
    LIMIT 1
", [$user['employee_id']]);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Employee Dashboard</title>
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
                        <!-- Welcome Header -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <div class="flex items-center justify-between">
                                <div>
                                    <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        Welcome back, <?php echo htmlspecialchars($employee['first_name']); ?>!
                                    </h1>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                        Employee #<?php echo htmlspecialchars($employee['employee_number']); ?> •
                                        <?php echo htmlspecialchars($employee['department_name'] ?? 'No Department'); ?>
                                        •
                                        <?php echo htmlspecialchars($employee['position_title'] ?? 'No Position'); ?>
                                    </p>
                                    <div class="flex items-center space-x-4 mt-2">
                                        <span class="text-xs text-[hsl(var(--muted-foreground))]">
                                            📧 <?php echo htmlspecialchars($employee['email'] ?? 'No email'); ?>
                                        </span>
                                        <span class="text-xs text-[hsl(var(--muted-foreground))]">
                                            📱
                                            <?php echo htmlspecialchars($employee['contact_number'] ?? 'No contact'); ?>
                                        </span>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div
                                        class="h-16 w-16 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center mb-2">
                                        <span class="text-2xl font-bold text-blue-600 dark:text-blue-400">
                                            <?php echo strtoupper(substr($employee['first_name'], 0, 1)); ?>
                                        </span>
                                    </div>
                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                        <?php
                                        $hireDate = new DateTime($employee['hire_date']);
                                        $now = new DateTime();
                                        $years = $now->diff($hireDate)->y;
                                        $months = $now->diff($hireDate)->m;
                                        echo $years . ' years, ' . $months . ' months';
                                        ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Quick Stats -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Leave Balance
                                        </p>
                                        <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                            <?php
                                            $totalLeave = array_sum(array_column($leaveBalances, 'available_days'));
                                            echo number_format($totalLeave, 1);
                                            ?> days
                                        </p>
                                    </div>
                                    <div
                                        class="h-10 w-10 rounded-full bg-green-100 dark:bg-green-900/20 flex items-center justify-center">
                                        <svg class="h-5 w-5 text-green-600 dark:text-green-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Active
                                            Benefits</p>
                                        <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo count($activeBenefits); ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-10 w-10 rounded-full bg-purple-100 dark:bg-purple-900/20 flex items-center justify-center">
                                        <svg class="h-5 w-5 text-purple-600 dark:text-purple-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Pending
                                            Requests</p>
                                        <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo count($pendingLeaveRequests); ?>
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

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Performance
                                        </p>
                                        <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $performanceReview ? number_format($performanceReview['rating'], 1) : 'N/A'; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-10 w-10 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                        <svg class="h-5 w-5 text-blue-600 dark:text-blue-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Quick Links -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                            <a href="profile.php"
                                class="flex items-center p-6 rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] hover:bg-[hsl(var(--muted))] transition-colors">
                                <div
                                    class="h-12 w-12 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center mr-4">
                                    <svg class="h-6 w-6 text-blue-600 dark:text-blue-400" fill="none"
                                        stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z">
                                        </path>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">My Profile</h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">View and update personal
                                        details</p>
                                </div>
                            </a>

                            <a href="payslips.php"
                                class="flex items-center p-6 rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] hover:bg-[hsl(var(--muted))] transition-colors">
                                <div
                                    class="h-12 w-12 rounded-full bg-green-100 dark:bg-green-900/20 flex items-center justify-center mr-4">
                                    <svg class="h-6 w-6 text-green-600 dark:text-green-400" fill="none"
                                        stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                        </path>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Payslips</h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">View and download salary
                                        payslips</p>
                                </div>
                            </a>

                            <a href="leave.php"
                                class="flex items-center p-6 rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] hover:bg-[hsl(var(--muted))] transition-colors">
                                <div
                                    class="h-12 w-12 rounded-full bg-yellow-100 dark:bg-yellow-900/20 flex items-center justify-center mr-4">
                                    <svg class="h-6 w-6 text-yellow-600 dark:text-yellow-400" fill="none"
                                        stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z">
                                        </path>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Leave Requests</h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Submit and track leave
                                        requests</p>
                                </div>
                            </a>

                            <a href="benefits-center.php"
                                class="flex items-center p-6 rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] hover:bg-[hsl(var(--muted))] transition-colors">
                                <div
                                    class="h-12 w-12 rounded-full bg-purple-100 dark:bg-purple-900/20 flex items-center justify-center mr-4">
                                    <svg class="h-6 w-6 text-purple-600 dark:text-purple-400" fill="none"
                                        stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z">
                                        </path>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Benefits Center</h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">View benefits and claims</p>
                                </div>
                            </a>

                            <a href="documents.php"
                                class="flex items-center p-6 rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] hover:bg-[hsl(var(--muted))] transition-colors">
                                <div
                                    class="h-12 w-12 rounded-full bg-red-100 dark:bg-red-900/20 flex items-center justify-center mr-4">
                                    <svg class="h-6 w-6 text-red-600 dark:text-red-400" fill="none"
                                        stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                        </path>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">My Documents</h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Access personal documents</p>
                                </div>
                            </a>

                            <a href="help.php"
                                class="flex items-center p-6 rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] hover:bg-[hsl(var(--muted))] transition-colors">
                                <div
                                    class="h-12 w-12 rounded-full bg-indigo-100 dark:bg-indigo-900/20 flex items-center justify-center mr-4">
                                    <svg class="h-6 w-6 text-indigo-600 dark:text-indigo-400" fill="none"
                                        stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z">
                                        </path>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Help Center</h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">FAQs and support</p>
                                </div>
                            </a>
                        </div>

                        <!-- Recent Activity -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Recent Payslips -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Recent Payslips</h3>
                                </div>
                                <div class="p-4 space-y-3">
                                    <?php if (empty($recentPayslips)): ?>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))] text-center py-4">No payslips
                                            available</p>
                                    <?php else: ?>
                                        <?php foreach ($recentPayslips as $payslip): ?>
                                            <div
                                                class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                                <div>
                                                    <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        Net Pay: ₱<?php echo number_format($payslip['net_pay'], 0); ?>
                                                    </p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        Period: <?php echo date('M d', strtotime($payslip['period_start'])); ?>
                                                        - <?php echo date('M d, Y', strtotime($payslip['period_end'])); ?>
                                                    </p>
                                                </div>
                                                <div class="text-right">
                                                    <span
                                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400">
                                                        <?php echo htmlspecialchars($payslip['period_status']); ?>
                                                    </span>
                                                    <?php if ($payslip['file_path']): ?>
                                                        <button
                                                            class="ml-2 text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300"
                                                            onclick="downloadPayslip('<?php echo $payslip['file_path']; ?>')">
                                                            <svg class="h-4 w-4" fill="none" stroke="currentColor"
                                                                viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2"
                                                                    d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                                                </path>
                                                            </svg>
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Pending Leave Requests -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Pending Leave
                                        Requests</h3>
                                </div>
                                <div class="p-4 space-y-3">
                                    <?php if (empty($pendingLeaveRequests)): ?>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))] text-center py-4">No pending
                                            requests</p>
                                    <?php else: ?>
                                        <?php foreach ($pendingLeaveRequests as $request): ?>
                                            <div
                                                class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                                <div>
                                                    <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($request['policy_name']); ?>
                                                    </p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        <?php echo date('M d', strtotime($request['start_date'])); ?> -
                                                        <?php echo date('M d, Y', strtotime($request['end_date'])); ?>
                                                    </p>
                                                </div>
                                                <span
                                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400">
                                                    <?php echo htmlspecialchars($request['status']); ?>
                                                </span>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Additional Information -->
                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                            <!-- Leave Balances -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Leave Balances</h3>
                                </div>
                                <div class="p-4 space-y-3">
                                    <?php foreach ($leaveBalances as $balance): ?>
                                        <div
                                            class="flex items-center justify-between p-2 rounded-lg bg-[hsl(var(--muted))]">
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($balance['policy_name']); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($balance['leave_type']); ?>
                                                </p>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-sm font-bold text-[hsl(var(--foreground))]">
                                                    <?php echo number_format($balance['available_days'], 1); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    of <?php echo number_format($balance['max_balance'], 1); ?>
                                                </p>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- Active Benefits -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Active Benefits</h3>
                                </div>
                                <div class="p-4 space-y-3">
                                    <?php foreach ($activeBenefits as $benefit): ?>
                                        <div
                                            class="flex items-center justify-between p-2 rounded-lg bg-[hsl(var(--muted))]">
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($benefit['plan_name']); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($benefit['provider_name']); ?>
                                                </p>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-sm font-bold text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($benefit['premium_amount'], 0); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">monthly</p>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- Upcoming Birthdays -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Upcoming Birthdays
                                    </h3>
                                </div>
                                <div class="p-4 space-y-3">
                                    <?php if (empty($upcomingBirthdays)): ?>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))] text-center py-4">No upcoming
                                            birthdays</p>
                                    <?php else: ?>
                                        <?php foreach ($upcomingBirthdays as $birthday): ?>
                                            <div
                                                class="flex items-center justify-between p-2 rounded-lg bg-[hsl(var(--muted))]">
                                                <div>
                                                    <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($birthday['first_name'] . ' ' . $birthday['last_name']); ?>
                                                    </p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($birthday['department_name']); ?>
                                                    </p>
                                                </div>
                                                <div class="text-right">
                                                    <p class="text-sm font-bold text-[hsl(var(--foreground))]">
                                                        <?php echo date('M d', strtotime($birthday['birth_date'])); ?>
                                                    </p>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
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