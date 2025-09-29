<?php
// Benefits Coordinator - Dashboard (Benefits Overview)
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

// Get benefits dashboard data
$activePlans = $db->fetchOne("SELECT COUNT(*) as count FROM hmo_plans")['count'] ?? 0;
$totalEmployees = $db->fetchOne("SELECT COUNT(*) as count FROM employees WHERE status = 'Active'")['count'] ?? 0;
$enrolledEmployees = $db->fetchOne("SELECT COUNT(DISTINCT employee_id) as count FROM benefit_enrollments WHERE status = 'Active'")['count'] ?? 0;
$enrollmentRate = $totalEmployees > 0 ? round(($enrolledEmployees / $totalEmployees) * 100, 1) : 0;

$pendingClaims = $db->fetchOne("SELECT COUNT(*) as count FROM benefit_claims WHERE status = 'Pending'")['count'] ?? 0;
$approvedClaims = $db->fetchOne("SELECT COUNT(*) as count FROM benefit_claims WHERE status = 'Approved'")['count'] ?? 0;
$paidClaims = $db->fetchOne("SELECT COUNT(*) as count FROM benefit_claims WHERE status = 'Paid'")['count'] ?? 0;

$monthlyCost = $db->fetchOne("
    SELECT SUM(hp.premium_amount) as total 
    FROM benefit_enrollments be 
    JOIN hmo_plans hp ON be.plan_id = hp.id 
    WHERE be.status = 'Active'
")['total'] ?? 0;

// Get recent claims
$recentClaims = $db->fetchAll("
    SELECT bc.*, e.employee_number, CONCAT(e.first_name, ' ', e.last_name) as employee_name,
           hp.plan_name, p.provider_name
    FROM benefit_claims bc
    JOIN employees e ON bc.employee_id = e.id
    JOIN hmo_plans hp ON bc.plan_id = hp.id
    JOIN providers p ON hp.provider_id = p.id
    ORDER BY bc.claim_date DESC
    LIMIT 5
");

// Get active benefit plans with enrollment counts
$benefitPlans = $db->fetchAll("
    SELECT hp.*, p.provider_name, 
           COUNT(be.id) as enrollment_count,
           SUM(hp.premium_amount) as total_premium
    FROM hmo_plans hp
    JOIN providers p ON hp.provider_id = p.id
    LEFT JOIN benefit_enrollments be ON hp.id = be.plan_id AND be.status = 'Active'
    GROUP BY hp.id
    ORDER BY enrollment_count DESC
");

// Get claims by status for chart data
$claimsByStatus = $db->fetchAll("
    SELECT status, COUNT(*) as count, SUM(claim_amount) as total_amount
    FROM benefit_claims
    GROUP BY status
");

// Get monthly claims trend (last 6 months)
$monthlyClaimsTrend = $db->fetchAll("
    SELECT 
        DATE_FORMAT(claim_date, '%Y-%m') as month,
        COUNT(*) as claim_count,
        SUM(claim_amount) as total_amount
    FROM benefit_claims
    WHERE claim_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(claim_date, '%Y-%m')
    ORDER BY month
");

// Get benefit utilization by department
$benefitUtilization = $db->fetchAll("
    SELECT d.department_name, 
           COUNT(DISTINCT be.employee_id) as enrolled_employees,
           COUNT(DISTINCT e.id) as total_employees,
           ROUND((COUNT(DISTINCT be.employee_id) / COUNT(DISTINCT e.id)) * 100, 1) as enrollment_rate
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id AND e.status = 'Active'
    LEFT JOIN benefit_enrollments be ON e.id = be.employee_id AND be.status = 'Active'
    GROUP BY d.id, d.department_name
    HAVING total_employees > 0
    ORDER BY enrollment_rate DESC
");

// Get recent benefit inquiries
$recentInquiries = $db->fetchAll("
    SELECT bi.*, e.employee_number, CONCAT(e.first_name, ' ', e.last_name) as employee_name
    FROM benefit_inquiries bi
    JOIN employees e ON bi.employee_id = e.id
    ORDER BY bi.created_at DESC
    LIMIT 5
");

// Get benefit cost analysis
$benefitCostAnalysis = $db->fetchOne("
    SELECT 
        SUM(hp.premium_amount) as total_monthly_premium,
        COUNT(DISTINCT be.employee_id) as total_enrolled,
        AVG(hp.premium_amount) as avg_premium_per_employee,
        SUM(bc.claim_amount) as total_claims_paid,
        COUNT(bc.id) as total_claims_count
    FROM benefit_enrollments be
    JOIN hmo_plans hp ON be.plan_id = hp.id
    LEFT JOIN benefit_claims bc ON be.employee_id = bc.employee_id AND bc.status = 'Paid'
    WHERE be.status = 'Active'
");

// Get top performing plans
$topPerformingPlans = $db->fetchAll("
    SELECT 
        hp.plan_name,
        p.provider_name,
        COUNT(be.id) as enrollment_count,
        SUM(hp.premium_amount) as total_premium,
        COUNT(bc.id) as claims_count,
        COALESCE(SUM(bc.claim_amount), 0) as total_claims_amount,
        ROUND(COALESCE(SUM(bc.claim_amount), 0) / COUNT(be.id), 2) as avg_claim_per_member
    FROM hmo_plans hp
    JOIN providers p ON hp.provider_id = p.id
    LEFT JOIN benefit_enrollments be ON hp.id = be.plan_id AND be.status = 'Active'
    LEFT JOIN benefit_claims bc ON be.employee_id = bc.employee_id AND bc.plan_id = hp.id
    GROUP BY hp.id, hp.plan_name, p.provider_name
    ORDER BY enrollment_count DESC
    LIMIT 5
");

// Get monthly enrollment trends
$enrollmentTrends = $db->fetchAll("
    SELECT 
        DATE_FORMAT(be.enrollment_date, '%Y-%m') as month,
        COUNT(be.id) as new_enrollments,
        COUNT(CASE WHEN be.status = 'Active' THEN 1 END) as active_enrollments
    FROM benefit_enrollments be
    WHERE be.enrollment_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(be.enrollment_date, '%Y-%m')
    ORDER BY month
");

// Get claims processing metrics
$claimsProcessingMetrics = $db->fetchOne("
    SELECT 
        COUNT(*) as total_claims,
        COUNT(CASE WHEN status = 'Pending' THEN 1 END) as pending_claims,
        COUNT(CASE WHEN status = 'Approved' THEN 1 END) as approved_claims,
        COUNT(CASE WHEN status = 'Paid' THEN 1 END) as paid_claims,
        COUNT(CASE WHEN status = 'Rejected' THEN 1 END) as rejected_claims,
        AVG(CASE WHEN status = 'Paid' THEN DATEDIFF(updated_at, created_at) END) as avg_processing_days
    FROM benefit_claims
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH)
");

// Get provider performance
$providerPerformance = $db->fetchAll("
    SELECT 
        p.provider_name,
        COUNT(hp.id) as plan_count,
        COUNT(be.id) as total_enrollments,
        COUNT(bc.id) as total_claims,
        COALESCE(SUM(bc.claim_amount), 0) as total_claims_amount,
        ROUND(COUNT(bc.id) / COUNT(be.id), 2) as claims_per_enrollment
    FROM providers p
    LEFT JOIN hmo_plans hp ON p.id = hp.provider_id
    LEFT JOIN benefit_enrollments be ON hp.id = be.plan_id AND be.status = 'Active'
    LEFT JOIN benefit_claims bc ON be.employee_id = bc.employee_id AND bc.plan_id = hp.id
    GROUP BY p.id, p.provider_name
    ORDER BY total_enrollments DESC
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Benefits Overview</title>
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
                        <div>
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Benefits Overview</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">Quick view of active plans,
                                enrollment status, and claim volumes</p>
                        </div>

                        <!-- Key Metrics Cards -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6 hover:shadow-md transition-shadow">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Active Plans
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $activePlans; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-blue-600 dark:text-blue-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6 hover:shadow-md transition-shadow">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Enrollment
                                            Rate</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $enrollmentRate; ?>%
                                        </p>
                                        <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                            <?php echo $enrolledEmployees; ?> of <?php echo $totalEmployees; ?>
                                            employees
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-green-100 dark:bg-green-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-green-600 dark:text-green-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6 hover:shadow-md transition-shadow">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Pending
                                            Claims</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $pendingClaims; ?>
                                        </p>
                                        <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                            <?php echo $approvedClaims; ?> approved, <?php echo $paidClaims; ?> paid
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

                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6 hover:shadow-md transition-shadow">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Monthly Cost
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($monthlyCost, 0); ?></p>
                                        <p class="text-xs text-[hsl(var(--muted-foreground))]">Total premiums</p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-purple-100 dark:bg-purple-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-purple-600 dark:text-purple-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Charts Row -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Claims Status Chart -->
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Claims Status
                                    Distribution</h3>
                                <div class="h-64">
                                    <canvas id="claimsStatusChart"></canvas>
                                </div>
                            </div>

                            <!-- Monthly Claims Trend -->
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Monthly Claims
                                    Trend</h3>
                                <div class="h-64">
                                    <canvas id="monthlyTrendChart"></canvas>
                                </div>
                            </div>
                        </div>

                        <!-- Active Benefit Plans -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Active Benefit Plans
                                </h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Current HMO plans and enrollment
                                    statistics</p>
                            </div>
                            <div class="overflow-x-auto max-h-96">
                                <table class="w-full text-sm">
                                    <thead class="bg-[hsl(var(--secondary))] sticky top-0 z-10">
                                        <tr>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Plan Name</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Provider</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Premium</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Enrollments</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Total Cost</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($benefitPlans)): ?>
                                            <tr>
                                                <td colspan="5"
                                                    class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                    No benefit plans available
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($benefitPlans as $plan): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3">
                                                        <div class="font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($plan['plan_name']); ?>
                                                        </div>
                                                        <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($plan['coverage_details']); ?>
                                                        </div>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($plan['provider_name']); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($plan['premium_amount'], 2); ?></td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400">
                                                            <?php echo $plan['enrollment_count']; ?> members
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($plan['total_premium'], 2); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Recent Claims -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Recent Claims</h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Latest benefit claims submitted
                                    by employees</p>
                            </div>
                            <div class="overflow-x-auto max-h-96">
                                <table class="w-full text-sm">
                                    <thead class="bg-[hsl(var(--secondary))] sticky top-0 z-10">
                                        <tr>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Employee</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Plan</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Amount</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Date</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($recentClaims)): ?>
                                            <tr>
                                                <td colspan="5"
                                                    class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                    No recent claims
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($recentClaims as $claim): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3">
                                                        <div class="font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($claim['employee_name']); ?>
                                                        </div>
                                                        <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($claim['employee_number']); ?>
                                                        </div>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($claim['plan_name']); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($claim['claim_amount'], 2); ?></td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                        <?php echo date('M j, Y', strtotime($claim['claim_date'])); ?>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <?php
                                                        $statusColors = [
                                                            'Pending' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                            'Approved' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                            'Paid' => 'bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400',
                                                            'Rejected' => 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400'
                                                        ];
                                                        $colorClass = $statusColors[$claim['status']] ?? 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
                                                        ?>
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $colorClass; ?>">
                                                            <?php echo $claim['status']; ?>
                                                        </span>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Benefit Cost Analysis -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Benefit Cost Analysis
                            </h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Total Monthly Premium</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        ₱<?php echo number_format($benefitCostAnalysis['total_monthly_premium'] ?? 0, 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Total Enrolled</p>
                                    <p class="text-2xl font-bold text-blue-600 dark:text-blue-400">
                                        <?php echo $benefitCostAnalysis['total_enrolled'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Avg Premium per Employee</p>
                                    <p class="text-2xl font-bold text-green-600 dark:text-green-400">
                                        ₱<?php echo number_format($benefitCostAnalysis['avg_premium_per_employee'] ?? 0, 0); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Total Claims Paid</p>
                                    <p class="text-2xl font-bold text-purple-600 dark:text-purple-400">
                                        ₱<?php echo number_format($benefitCostAnalysis['total_claims_paid'] ?? 0, 0); ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Claims Processing Metrics -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Claims Processing
                                Metrics (Last 3 Months)</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Total Claims</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $claimsProcessingMetrics['total_claims'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Pending</p>
                                    <p class="text-2xl font-bold text-yellow-600 dark:text-yellow-400">
                                        <?php echo $claimsProcessingMetrics['pending_claims'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Approved</p>
                                    <p class="text-2xl font-bold text-green-600 dark:text-green-400">
                                        <?php echo $claimsProcessingMetrics['approved_claims'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Paid</p>
                                    <p class="text-2xl font-bold text-blue-600 dark:text-blue-400">
                                        <?php echo $claimsProcessingMetrics['paid_claims'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Avg Processing Days</p>
                                    <p class="text-2xl font-bold text-purple-600 dark:text-purple-400">
                                        <?php echo number_format($claimsProcessingMetrics['avg_processing_days'] ?? 0, 1); ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Top Performing Plans -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Top Performing Plans
                            </h3>
                            <div class="space-y-4">
                                <?php foreach ($topPerformingPlans as $plan): ?>
                                    <div class="flex items-center justify-between p-4 rounded-lg bg-[hsl(var(--muted))]">
                                        <div class="flex items-center space-x-4">
                                            <div
                                                class="h-12 w-12 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                                <svg class="h-6 w-6 text-blue-600 dark:text-blue-400" fill="none"
                                                    stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                                </svg>
                                            </div>
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($plan['plan_name']); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($plan['provider_name']); ?>
                                                </p>
                                            </div>
                                        </div>
                                        <div class="text-right">
                                            <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                <?php echo $plan['enrollment_count']; ?> members
                                            </p>
                                            <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                ₱<?php echo number_format($plan['total_premium'], 0); ?> total
                                            </p>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Recent Benefit Inquiries -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Recent Benefit
                                Inquiries</h3>
                            <div class="space-y-3">
                                <?php foreach ($recentInquiries as $inquiry): ?>
                                    <div class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                        <div class="flex items-center space-x-3">
                                            <div
                                                class="h-8 w-8 rounded-full bg-orange-100 dark:bg-orange-900/20 flex items-center justify-center">
                                                <svg class="h-4 w-4 text-orange-600 dark:text-orange-400" fill="none"
                                                    stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z">
                                                    </path>
                                                </svg>
                                            </div>
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($inquiry['employee_name']); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($inquiry['subject']); ?>
                                                </p>
                                            </div>
                                        </div>
                                        <div class="text-right">
                                            <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium
                                            <?php
                                            switch ($inquiry['status']) {
                                                case 'Open':
                                                    echo 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400';
                                                    break;
                                                case 'In Progress':
                                                    echo 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400';
                                                    break;
                                                case 'Resolved':
                                                    echo 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400';
                                                    break;
                                                case 'Closed':
                                                    echo 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
                                                    break;
                                                default:
                                                    echo 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
                                            }
                                            ?>">
                                                <?php echo $inquiry['status']; ?>
                                            </span>
                                            <p class="text-xs text-[hsl(var(--muted-foreground))] mt-1">
                                                <?php echo date('M j, Y', strtotime($inquiry['created_at'])); ?>
                                            </p>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Department Enrollment Rates -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Department Enrollment
                                    Rates</h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Benefit enrollment by department
                                </p>
                            </div>
                            <div class="p-4">
                                <div class="space-y-4">
                                    <?php if (empty($benefitUtilization)): ?>
                                        <div class="text-center py-8 text-[hsl(var(--muted-foreground))]">
                                            No enrollment data available
                                        </div>
                                    <?php else: ?>
                                        <?php foreach ($benefitUtilization as $dept): ?>
                                            <div class="flex items-center justify-between">
                                                <div class="flex-1">
                                                    <div class="flex items-center justify-between mb-1">
                                                        <span
                                                            class="text-sm font-medium text-[hsl(var(--foreground))]"><?php echo htmlspecialchars($dept['department_name']); ?></span>
                                                        <span
                                                            class="text-sm text-[hsl(var(--muted-foreground))]"><?php echo $dept['enrollment_rate']; ?>%</span>
                                                    </div>
                                                    <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-2">
                                                        <div class="bg-blue-600 h-2 rounded-full transition-all duration-300"
                                                            style="width: <?php echo $dept['enrollment_rate']; ?>%"></div>
                                                    </div>
                                                    <div class="text-xs text-[hsl(var(--muted-foreground))] mt-1">
                                                        <?php echo $dept['enrolled_employees']; ?> of
                                                        <?php echo $dept['total_employees']; ?> employees
                                                    </div>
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

    <script>
        // Claims Status Chart
        const claimsStatusData = <?php echo json_encode($claimsByStatus); ?>;
        const claimsStatusCtx = document.getElementById('claimsStatusChart').getContext('2d');
        new Chart(claimsStatusCtx, {
            type: 'doughnut',
            data: {
                labels: claimsStatusData.map(item => item.status),
                datasets: [{
                    data: claimsStatusData.map(item => item.count),
                    backgroundColor: [
                        'rgb(251, 191, 36)', // yellow for pending
                        'rgb(34, 197, 94)',  // green for approved
                        'rgb(59, 130, 246)', // blue for paid
                        'rgb(239, 68, 68)'   // red for rejected
                    ],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            usePointStyle: true,
                            padding: 20
                        }
                    }
                }
            }
        });

        // Monthly Claims Trend Chart
        const monthlyTrendData = <?php echo json_encode($monthlyClaimsTrend); ?>;
        const monthlyTrendCtx = document.getElementById('monthlyTrendChart').getContext('2d');
        new Chart(monthlyTrendCtx, {
            type: 'line',
            data: {
                labels: monthlyTrendData.map(item => {
                    const date = new Date(item.month + '-01');
                    return date.toLocaleDateString('en-US', { month: 'short', year: 'numeric' });
                }),
                datasets: [{
                    label: 'Claims Count',
                    data: monthlyTrendData.map(item => item.claim_count),
                    borderColor: 'rgb(59, 130, 246)',
                    backgroundColor: 'rgba(59, 130, 246, 0.1)',
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 1
                        }
                    }
                },
                plugins: {
                    legend: {
                        display: false
                    }
                }
            }
        });
    </script>

    <script src="/HR4_COMPEN&INTELLI/shared/scripts.js"></script>
</body>

</html>