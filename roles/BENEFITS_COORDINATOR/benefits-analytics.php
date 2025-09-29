<?php
// Benefits Coordinator - Benefits Analytics
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';
include_once __DIR__ . '/../../shared/table_helper.php';

$activeId = 'benefits-analytics';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper and table helper
$db = new DatabaseHelper();
$tableHelper = new TableHelper($db);

// Get date range filter
$dateFrom = $_GET['date_from'] ?? date('Y-m-01'); // First day of current month
$dateTo = $_GET['date_to'] ?? date('Y-m-t'); // Last day of current month

// Overall Statistics
$totalEmployees = $db->fetchOne("SELECT COUNT(*) as count FROM employees WHERE status = 'Active'")['count'] ?? 0;
$totalEnrollments = $db->fetchOne("SELECT COUNT(*) as count FROM benefit_enrollments WHERE status = 'Active'")['count'] ?? 0;
$enrollmentRate = $totalEmployees > 0 ? round(($totalEnrollments / $totalEmployees) * 100, 1) : 0;

$totalPlans = $db->fetchOne("SELECT COUNT(*) as count FROM hmo_plans")['count'] ?? 0;
$totalProviders = $db->fetchOne("SELECT COUNT(*) as count FROM providers")['count'] ?? 0;

// Cost Analysis
$totalMonthlyCost = $db->fetchOne("
    SELECT SUM(hp.premium_amount) as total 
    FROM hmo_plans hp
    JOIN benefit_enrollments be ON hp.id = be.plan_id 
    WHERE be.status = 'Active'
")['total'] ?? 0;

$avgCostPerEmployee = $totalEnrollments > 0 ? round($totalMonthlyCost / $totalEnrollments, 2) : 0;

// Claims Analysis
$totalClaims = $db->fetchOne("
    SELECT COUNT(*) as count 
    FROM benefit_claims bc
    WHERE bc.claim_date BETWEEN ? AND ?
", [$dateFrom, $dateTo])['count'] ?? 0;

$totalClaimAmount = $db->fetchOne("
    SELECT SUM(claim_amount) as total 
    FROM benefit_claims bc
    WHERE bc.claim_date BETWEEN ? AND ?
", [$dateFrom, $dateTo])['total'] ?? 0;

$avgClaimAmount = $totalClaims > 0 ? round($totalClaimAmount / $totalClaims, 2) : 0;

// Utilization by Plan with pagination
$currentPage = (int) ($_GET['page'] ?? 1);
$utilizationQuery = "
    SELECT hp.plan_name, p.provider_name,
           COUNT(be.id) as enrollment_count,
           COUNT(bc.id) as claim_count,
           SUM(bc.claim_amount) as total_claim_amount,
           ROUND((COUNT(bc.id) / COUNT(be.id)) * 100, 1) as utilization_rate
    FROM hmo_plans hp
    JOIN providers p ON hp.provider_id = p.id
    LEFT JOIN benefit_enrollments be ON hp.id = be.plan_id AND be.status = 'Active'
    LEFT JOIN benefit_claims bc ON hp.id = bc.plan_id AND bc.claim_date BETWEEN ? AND ?
    GROUP BY hp.id, hp.plan_name, p.provider_name
    ORDER BY utilization_rate DESC
";
$utilizationData = $tableHelper->paginate($utilizationQuery, [$dateFrom, $dateTo], $currentPage, 8);

// Monthly Trends (Last 12 months)
$monthlyTrends = $db->fetchAll("
    SELECT 
        DATE_FORMAT(claim_date, '%Y-%m') as month,
        COUNT(*) as claim_count,
        SUM(claim_amount) as total_claim_amount,
        AVG(claim_amount) as avg_claim_amount
    FROM benefit_claims
    WHERE claim_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(claim_date, '%Y-%m')
    ORDER BY month
");

// Department Analysis with pagination
$deptPage = (int) ($_GET['dept_page'] ?? 1);
$departmentQuery = "
    SELECT d.department_name,
           COUNT(DISTINCT e.id) as total_employees,
           COUNT(DISTINCT be.employee_id) as enrolled_employees,
           ROUND((COUNT(DISTINCT be.employee_id) / COUNT(DISTINCT e.id)) * 100, 1) as enrollment_rate,
           COUNT(bc.id) as claim_count,
           SUM(bc.claim_amount) as total_claim_amount
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id AND e.status = 'Active'
    LEFT JOIN benefit_enrollments be ON e.id = be.employee_id AND be.status = 'Active'
    LEFT JOIN benefit_claims bc ON e.id = bc.employee_id AND bc.claim_date BETWEEN ? AND ?
    GROUP BY d.id, d.department_name
    HAVING total_employees > 0
    ORDER BY enrollment_rate DESC
";
$departmentData = $tableHelper->paginate($departmentQuery, [$dateFrom, $dateTo], $deptPage, 6);

// Provider Performance
$providerPerformance = $db->fetchAll("
    SELECT p.provider_name,
           COUNT(DISTINCT hp.id) as plan_count,
           COUNT(DISTINCT be.id) as enrollment_count,
           COUNT(bc.id) as claim_count,
           SUM(bc.claim_amount) as total_claim_amount,
           AVG(bc.claim_amount) as avg_claim_amount,
           ROUND((COUNT(bc.id) / COUNT(DISTINCT be.id)) * 100, 1) as utilization_rate
    FROM providers p
    LEFT JOIN hmo_plans hp ON p.id = hp.provider_id
    LEFT JOIN benefit_enrollments be ON hp.id = be.plan_id AND be.status = 'Active'
    LEFT JOIN benefit_claims bc ON hp.id = bc.plan_id AND bc.claim_date BETWEEN ? AND ?
    GROUP BY p.id, p.provider_name
    ORDER BY utilization_rate DESC
", [$dateFrom, $dateTo]);

// Claims by Status
$claimsByStatus = $db->fetchAll("
    SELECT status, COUNT(*) as count, SUM(claim_amount) as total_amount
    FROM benefit_claims
    WHERE claim_date BETWEEN ? AND ?
    GROUP BY status
", [$dateFrom, $dateTo]);

// Top Claimants with pagination
$claimantsPage = (int) ($_GET['claimants_page'] ?? 1);
$topClaimantsQuery = "
    SELECT CONCAT(e.first_name, ' ', e.last_name) as employee_name,
           e.employee_number, d.department_name,
           COUNT(bc.id) as claim_count,
           SUM(bc.claim_amount) as total_claim_amount,
           AVG(bc.claim_amount) as avg_claim_amount
    FROM benefit_claims bc
    JOIN employees e ON bc.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    WHERE bc.claim_date BETWEEN ? AND ?
    GROUP BY bc.employee_id, e.first_name, e.last_name, e.employee_number, d.department_name
    ORDER BY total_claim_amount DESC
";
$topClaimantsData = $tableHelper->paginate($topClaimantsQuery, [$dateFrom, $dateTo], $claimantsPage, 8);

// Additional Analytics
$costTrends = $db->fetchAll("
    SELECT DATE_FORMAT(be.enrollment_date, '%Y-%m') as month,
           COUNT(be.id) as new_enrollments,
           SUM(hp.premium_amount) as monthly_cost
    FROM benefit_enrollments be
    JOIN hmo_plans hp ON be.plan_id = hp.id
    WHERE be.enrollment_date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(be.enrollment_date, '%Y-%m')
    ORDER BY month
");

$planCostAnalysis = $db->fetchAll("
    SELECT hp.plan_name, p.provider_name,
           COUNT(be.id) as enrollment_count,
           hp.premium_amount,
           (hp.premium_amount * COUNT(be.id)) as total_monthly_cost,
           AVG(hp.premium_amount) as avg_premium,
           SUM(bc.claim_amount) as total_claims_paid
    FROM hmo_plans hp
    JOIN providers p ON hp.provider_id = p.id
    LEFT JOIN benefit_enrollments be ON hp.id = be.plan_id AND be.status = 'Active'
    LEFT JOIN benefit_claims bc ON hp.id = bc.plan_id AND bc.status = 'Paid' AND bc.claim_date BETWEEN ? AND ?
    GROUP BY hp.id, hp.plan_name, p.provider_name, hp.premium_amount
    ORDER BY total_monthly_cost DESC
", [$dateFrom, $dateTo]);

$enrollmentTrends = $db->fetchAll("
    SELECT DATE_FORMAT(be.enrollment_date, '%Y-%m') as month,
           COUNT(be.id) as enrollment_count,
           COUNT(DISTINCT be.employee_id) as unique_employees
    FROM benefit_enrollments be
    WHERE be.enrollment_date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(be.enrollment_date, '%Y-%m')
    ORDER BY month
");

$providerCostAnalysis = $db->fetchAll("
    SELECT p.provider_name,
           COUNT(DISTINCT hp.id) as plan_count,
           COUNT(be.id) as enrollment_count,
           SUM(hp.premium_amount) as total_premium,
           SUM(bc.claim_amount) as total_claims_paid,
           AVG(hp.premium_amount) as avg_premium_per_plan,
           ROUND((SUM(bc.claim_amount) / SUM(hp.premium_amount)) * 100, 2) as cost_ratio
    FROM providers p
    LEFT JOIN hmo_plans hp ON p.id = hp.provider_id
    LEFT JOIN benefit_enrollments be ON hp.id = be.plan_id AND be.status = 'Active'
    LEFT JOIN benefit_claims bc ON hp.id = bc.plan_id AND bc.status = 'Paid' AND bc.claim_date BETWEEN ? AND ?
    GROUP BY p.id, p.provider_name
    ORDER BY total_premium DESC
", [$dateFrom, $dateTo]);

$claimProcessingMetrics = $db->fetchAll("
    SELECT 
        status,
        COUNT(*) as count,
        AVG(DATEDIFF(COALESCE(updated_at, NOW()), claim_date)) as avg_processing_days,
        MIN(DATEDIFF(COALESCE(updated_at, NOW()), claim_date)) as min_processing_days,
        MAX(DATEDIFF(COALESCE(updated_at, NOW()), claim_date)) as max_processing_days
    FROM benefit_claims
    WHERE claim_date BETWEEN ? AND ?
    GROUP BY status
    ORDER BY count DESC
", [$dateFrom, $dateTo]);

$benefitROI = $db->fetchAll("
    SELECT hp.plan_name, p.provider_name,
           COUNT(be.id) as enrollment_count,
           SUM(hp.premium_amount) as total_premium_cost,
           SUM(bc.claim_amount) as total_claims_paid,
           ROUND((SUM(bc.claim_amount) / SUM(hp.premium_amount)) * 100, 2) as roi_percentage,
           COUNT(bc.id) as claim_count,
           ROUND(COUNT(bc.id) / COUNT(be.id), 2) as claims_per_enrollment
    FROM hmo_plans hp
    JOIN providers p ON hp.provider_id = p.id
    LEFT JOIN benefit_enrollments be ON hp.id = be.plan_id AND be.status = 'Active'
    LEFT JOIN benefit_claims bc ON hp.id = bc.plan_id AND bc.status = 'Paid' AND bc.claim_date BETWEEN ? AND ?
    GROUP BY hp.id, hp.plan_name, p.provider_name
    HAVING enrollment_count > 0
    ORDER BY roi_percentage DESC
", [$dateFrom, $dateTo]);

$monthlyEnrollmentCosts = $db->fetchAll("
    SELECT DATE_FORMAT(be.enrollment_date, '%Y-%m') as month,
           COUNT(be.id) as new_enrollments,
           SUM(hp.premium_amount) as monthly_premium_cost,
           COUNT(bc.id) as claims_count,
           SUM(bc.claim_amount) as monthly_claims_cost
    FROM benefit_enrollments be
    JOIN hmo_plans hp ON be.plan_id = hp.id
    LEFT JOIN benefit_claims bc ON hp.id = bc.plan_id AND bc.claim_date BETWEEN ? AND ?
    WHERE be.enrollment_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(be.enrollment_date, '%Y-%m')
    ORDER BY month
", [$dateFrom, $dateTo]);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Benefits Analytics</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Benefits Analytics</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">Real-time reports on benefit
                                utilization, participation, and cost impact</p>
                        </div>

                        <!-- Date Range Filter -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Report Period</h3>
                            <form method="GET" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <input type="hidden" name="page" value="benefits-analytics">
                                <div>
                                    <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">From
                                        Date</label>
                                    <input type="date" name="date_from" value="<?php echo $dateFrom; ?>"
                                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">To
                                        Date</label>
                                    <input type="date" name="date_to" value="<?php echo $dateTo; ?>"
                                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                </div>
                                <div class="flex items-end">
                                    <button type="submit"
                                        class="w-full bg-[hsl(var(--primary))] text-[hsl(var(--primary-foreground))] h-10 px-4 rounded-md text-sm font-medium hover:bg-[hsl(var(--primary))]/90 transition-colors">
                                        Update Report
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- Key Metrics -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Enrollment
                                            Rate</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $enrollmentRate; ?>%
                                        </p>
                                        <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                            <?php echo $totalEnrollments; ?> of <?php echo $totalEmployees; ?> employees
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-blue-600 dark:text-blue-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Monthly Cost
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($totalMonthlyCost, 0); ?></p>
                                        <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                            ₱<?php echo number_format($avgCostPerEmployee, 2); ?> per employee</p>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Claims
                                            (Period)</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $totalClaims; ?>
                                        </p>
                                        <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                            ₱<?php echo number_format($totalClaimAmount, 0); ?> total</p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-purple-100 dark:bg-purple-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-purple-600 dark:text-purple-400" fill="none"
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Avg Claim</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($avgClaimAmount, 0); ?></p>
                                        <p class="text-xs text-[hsl(var(--muted-foreground))]">per claim</p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-orange-100 dark:bg-orange-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-orange-600 dark:text-orange-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Charts Row -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Monthly Trends Chart -->
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Monthly Claims
                                    Trend</h3>
                                <div class="h-64">
                                    <canvas id="monthlyTrendsChart"></canvas>
                                </div>
                            </div>

                            <!-- Claims by Status Chart -->
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Claims by Status
                                </h3>
                                <div class="h-64">
                                    <canvas id="claimsByStatusChart"></canvas>
                                </div>
                            </div>
                        </div>

                        <!-- Utilization by Plan -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Plan Utilization
                                    Analysis</h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Benefit plan utilization rates
                                    and performance metrics</p>
                            </div>
                            <div class="overflow-hidden">
                                <div class="overflow-x-auto max-h-96">
                                    <table class="w-full text-sm">
                                        <thead class="bg-[hsl(var(--secondary))] sticky top-0 z-10">
                                            <tr>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Plan</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Provider</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Enrollments</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Claims</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Utilization Rate</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Total Claims</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($utilizationData['records'])): ?>
                                                <tr>
                                                    <td colspan="6"
                                                        class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                        No utilization data available
                                                    </td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($utilizationData['records'] as $plan): ?>
                                                    <tr
                                                        class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                        <td class="px-4 py-3 font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($plan['plan_name']); ?>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($plan['provider_name']); ?>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                            <?php echo $plan['enrollment_count']; ?>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                            <?php echo $plan['claim_count']; ?>
                                                        </td>
                                                        <td class="px-4 py-3">
                                                            <div class="flex items-center">
                                                                <div
                                                                    class="w-16 bg-gray-200 rounded-full h-2 mr-2 dark:bg-gray-700">
                                                                    <div class="bg-blue-600 h-2 rounded-full"
                                                                        style="width: <?php echo min($plan['utilization_rate'], 100); ?>%">
                                                                    </div>
                                                                </div>
                                                                <span
                                                                    class="text-sm text-[hsl(var(--foreground))]"><?php echo $plan['utilization_rate']; ?>%</span>
                                                            </div>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                            ₱<?php echo number_format($plan['total_claim_amount'], 2); ?>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php
                                $baseUrl = "?page=benefits-analytics&date_from=" . urlencode($dateFrom) . "&date_to=" . urlencode($dateTo);
                                echo $tableHelper->renderPagination($utilizationData['pagination'], $baseUrl);
                                ?>
                            </div>
                        </div>

                        <!-- Department Analysis -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Department Analysis</h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Department-wise benefit
                                    enrollment and claims analysis</p>
                            </div>
                            <div class="overflow-hidden">
                                <div class="overflow-x-auto max-h-96">
                                    <table class="w-full text-sm">
                                        <thead class="bg-[hsl(var(--secondary))] sticky top-0 z-10">
                                            <tr>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Department</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Total Employees</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Enrolled</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Enrollment Rate</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Claims</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Total Claims</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($departmentData['records'])): ?>
                                                <tr>
                                                    <td colspan="6"
                                                        class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                        No department data available
                                                    </td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($departmentData['records'] as $dept): ?>
                                                    <tr
                                                        class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                        <td class="px-4 py-3 font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($dept['department_name']); ?>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                            <?php echo $dept['total_employees']; ?>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                            <?php echo $dept['enrolled_employees']; ?>
                                                        </td>
                                                        <td class="px-4 py-3">
                                                            <div class="flex items-center">
                                                                <div
                                                                    class="w-16 bg-gray-200 rounded-full h-2 mr-2 dark:bg-gray-700">
                                                                    <div class="bg-green-600 h-2 rounded-full"
                                                                        style="width: <?php echo min($dept['enrollment_rate'], 100); ?>%">
                                                                    </div>
                                                                </div>
                                                                <span
                                                                    class="text-sm text-[hsl(var(--foreground))]"><?php echo $dept['enrollment_rate']; ?>%</span>
                                                            </div>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                            <?php echo $dept['claim_count']; ?>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                            ₱<?php echo number_format($dept['total_claim_amount'], 2); ?>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php
                                $deptBaseUrl = "?page=benefits-analytics&date_from=" . urlencode($dateFrom) . "&date_to=" . urlencode($dateTo);
                                echo $tableHelper->renderPagination($departmentData['pagination'], $deptBaseUrl . "&dept_page=");
                                ?>
                            </div>
                        </div>

                        <!-- Top Claimants -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Top Claimants (Period)
                                </h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Employees with highest claim
                                    amounts in the selected period</p>
                            </div>
                            <div class="overflow-hidden">
                                <div class="overflow-x-auto max-h-96">
                                    <table class="w-full text-sm">
                                        <thead class="bg-[hsl(var(--secondary))] sticky top-0 z-10">
                                            <tr>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Employee</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Department</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Claims Count</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Total Amount</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Avg Claim</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($topClaimantsData['records'])): ?>
                                                <tr>
                                                    <td colspan="5"
                                                        class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                        No claims data for the selected period
                                                    </td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($topClaimantsData['records'] as $claimant): ?>
                                                    <tr
                                                        class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                        <td class="px-4 py-3">
                                                            <div class="font-medium text-[hsl(var(--foreground))]">
                                                                <?php echo htmlspecialchars($claimant['employee_name']); ?>
                                                            </div>
                                                            <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                                <?php echo htmlspecialchars($claimant['employee_number']); ?>
                                                            </div>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($claimant['department_name']); ?>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                            <?php echo $claimant['claim_count']; ?>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--foreground))] font-medium">
                                                            ₱<?php echo number_format($claimant['total_claim_amount'], 2); ?>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                            ₱<?php echo number_format($claimant['avg_claim_amount'], 2); ?>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php
                                $claimantsBaseUrl = "?page=benefits-analytics&date_from=" . urlencode($dateFrom) . "&date_to=" . urlencode($dateTo);
                                echo $tableHelper->renderPagination($topClaimantsData['pagination'], $claimantsBaseUrl . "&claimants_page=");
                                ?>
                            </div>
                        </div>

                        <!-- Cost Analysis -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Plan Cost Analysis -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Plan Cost Analysis
                                    </h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Cost breakdown by benefit
                                        plan</p>
                                </div>
                                <div class="overflow-x-auto">
                                    <table class="w-full text-sm">
                                        <thead class="bg-[hsl(var(--secondary))]">
                                            <tr>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Plan</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Provider</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Enrollments</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Monthly Cost</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Claims Paid</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($planCostAnalysis)): ?>
                                                <tr>
                                                    <td colspan="5"
                                                        class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                        No cost data available
                                                    </td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($planCostAnalysis as $plan): ?>
                                                    <tr
                                                        class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                        <td class="px-4 py-3 font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($plan['plan_name']); ?>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($plan['provider_name']); ?>
                                                        </td>
                                                        <td class="px-4 py-3">
                                                            <span
                                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400">
                                                                <?php echo $plan['enrollment_count']; ?>
                                                            </span>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                            ₱<?php echo number_format($plan['total_monthly_cost'], 2); ?>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                            ₱<?php echo number_format($plan['total_claims_paid'] ?? 0, 2); ?>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- Provider Cost Analysis -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Provider Cost
                                        Analysis</h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Cost analysis by provider</p>
                                </div>
                                <div class="overflow-x-auto">
                                    <table class="w-full text-sm">
                                        <thead class="bg-[hsl(var(--secondary))]">
                                            <tr>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Provider</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Plans</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Enrollments</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Total Premium</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Cost Ratio</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($providerCostAnalysis)): ?>
                                                <tr>
                                                    <td colspan="5"
                                                        class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                        No provider cost data available
                                                    </td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($providerCostAnalysis as $provider): ?>
                                                    <tr
                                                        class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                        <td class="px-4 py-3 font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($provider['provider_name']); ?>
                                                        </td>
                                                        <td class="px-4 py-3">
                                                            <span
                                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-800 dark:bg-purple-900/20 dark:text-purple-400">
                                                                <?php echo $provider['plan_count']; ?>
                                                            </span>
                                                        </td>
                                                        <td class="px-4 py-3">
                                                            <span
                                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400">
                                                                <?php echo $provider['enrollment_count']; ?>
                                                            </span>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                            ₱<?php echo number_format($provider['total_premium'] ?? 0, 2); ?>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                            <?php echo $provider['cost_ratio'] ?? 0; ?>%
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- ROI Analysis -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Benefit ROI Analysis
                                </h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Return on investment analysis for
                                    benefit plans</p>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Plan</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Provider</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Enrollments</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Premium Cost</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Claims Paid</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                ROI %</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Claims/Enrollment</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($benefitROI)): ?>
                                            <tr>
                                                <td colspan="7"
                                                    class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                    No ROI data available
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($benefitROI as $roi): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3 font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($roi['plan_name']); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($roi['provider_name']); ?>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400">
                                                            <?php echo $roi['enrollment_count']; ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($roi['total_premium_cost'], 2); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($roi['total_claims_paid'] ?? 0, 2); ?>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <?php
                                                        $roiColor = $roi['roi_percentage'] > 100 ? 'text-green-600' : ($roi['roi_percentage'] > 50 ? 'text-yellow-600' : 'text-red-600');
                                                        ?>
                                                        <span class="font-semibold <?php echo $roiColor; ?>">
                                                            <?php echo $roi['roi_percentage']; ?>%
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                        <?php echo $roi['claims_per_enrollment']; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Claim Processing Metrics -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Claim Processing Metrics
                                </h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Processing time analysis by claim
                                    status</p>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Status</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Count</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Avg Days</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Min Days</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Max Days</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($claimProcessingMetrics)): ?>
                                            <tr>
                                                <td colspan="5"
                                                    class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                    No processing metrics available
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($claimProcessingMetrics as $metric): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3 font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($metric['status']); ?>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-800 dark:bg-purple-900/20 dark:text-purple-400">
                                                            <?php echo $metric['count']; ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        <?php echo number_format($metric['avg_processing_days'], 1); ?> days
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                        <?php echo $metric['min_processing_days']; ?> days
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                        <?php echo $metric['max_processing_days']; ?> days
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </section>
                </main>
            </div>
        </div>
    </div>

    <script>
        // Monthly Trends Chart
        const monthlyTrendsData = <?php echo json_encode($monthlyTrends); ?>;
        const monthlyTrendsCtx = document.getElementById('monthlyTrendsChart').getContext('2d');
        new Chart(monthlyTrendsCtx, {
            type: 'line',
            data: {
                labels: monthlyTrendsData.map(item => {
                    const date = new Date(item.month + '-01');
                    return date.toLocaleDateString('en-US', { month: 'short', year: 'numeric' });
                }),
                datasets: [{
                    label: 'Claims Count',
                    data: monthlyTrendsData.map(item => item.claim_count),
                    borderColor: 'rgb(59, 130, 246)',
                    backgroundColor: 'rgba(59, 130, 246, 0.1)',
                    tension: 0.4,
                    fill: true
                }, {
                    label: 'Total Amount (₱)',
                    data: monthlyTrendsData.map(item => item.total_claim_amount),
                    borderColor: 'rgb(34, 197, 94)',
                    backgroundColor: 'rgba(34, 197, 94, 0.1)',
                    tension: 0.4,
                    fill: false,
                    yAxisID: 'y1'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        type: 'linear',
                        display: true,
                        position: 'left',
                        beginAtZero: true
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        beginAtZero: true,
                        grid: {
                            drawOnChartArea: false,
                        },
                    }
                }
            }
        });

        // Claims by Status Chart
        const claimsByStatusData = <?php echo json_encode($claimsByStatus); ?>;
        const claimsByStatusCtx = document.getElementById('claimsByStatusChart').getContext('2d');
        new Chart(claimsByStatusCtx, {
            type: 'doughnut',
            data: {
                labels: claimsByStatusData.map(item => item.status),
                datasets: [{
                    data: claimsByStatusData.map(item => item.count),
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
    </script>

    <script src="/HR4_COMPEN&INTELLI/shared/scripts.js"></script>
</body>

</html>