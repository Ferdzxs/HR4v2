<?php
// Executive - Benefits Overview
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'benefits';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Get benefits overview
$benefitsOverview = $db->fetchOne("
    SELECT 
        COUNT(be.id) as total_enrollments,
        COUNT(CASE WHEN be.status = 'Active' THEN 1 END) as active_enrollments,
        COUNT(bd.id) as total_dependents,
        COUNT(bc.id) as total_claims,
        SUM(bc.claim_amount) as total_claim_amount
    FROM benefit_enrollments be
    LEFT JOIN benefit_dependents bd ON be.id = bd.enrollment_id
    LEFT JOIN benefit_claims bc ON be.employee_id = bc.employee_id
");

// Get enrollment by plan
$enrollmentByPlan = $db->fetchAll("
    SELECT 
        hp.plan_name,
        p.provider_name,
        COUNT(be.id) as enrollment_count,
        AVG(hp.premium_amount) as avg_premium,
        SUM(hp.premium_amount) as total_premium_cost
    FROM hmo_plans hp
    JOIN providers p ON hp.provider_id = p.id
    LEFT JOIN benefit_enrollments be ON hp.id = be.plan_id AND be.status = 'Active'
    GROUP BY hp.id, hp.plan_name, p.provider_name
    ORDER BY enrollment_count DESC
");

// Get participation rates
$participationRates = $db->fetchAll("
    SELECT 
        d.department_name,
        COUNT(e.id) as total_employees,
        COUNT(be.id) as enrolled_employees,
        ROUND((COUNT(be.id) * 100.0 / COUNT(e.id)), 2) as participation_rate
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id AND e.status = 'Active'
    LEFT JOIN benefit_enrollments be ON e.id = be.employee_id AND be.status = 'Active'
    GROUP BY d.id, d.department_name
    ORDER BY participation_rate DESC
");

// Get benefits cost trends
$benefitsCostTrends = $db->fetchAll("
    SELECT 
        DATE_FORMAT(be.enrollment_date, '%Y-%m') as period,
        COUNT(be.id) as new_enrollments,
        COUNT(CASE WHEN be.status = 'Active' THEN 1 END) as active_enrollments,
        SUM(hp.premium_amount) as total_premium_cost,
        AVG(hp.premium_amount) as avg_premium_cost
    FROM benefit_enrollments be
    LEFT JOIN hmo_plans hp ON be.plan_id = hp.id
    WHERE be.enrollment_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(be.enrollment_date, '%Y-%m')
    ORDER BY period DESC
    LIMIT 6
");

// Get claims analysis
$claimsAnalysis = $db->fetchAll("
    SELECT 
        d.department_name,
        COUNT(bc.id) as total_claims,
        SUM(bc.claim_amount) as total_claim_amount,
        AVG(bc.claim_amount) as avg_claim_amount,
        COUNT(CASE WHEN bc.status = 'Approved' THEN 1 END) as approved_claims,
        COUNT(CASE WHEN bc.status = 'Pending' THEN 1 END) as pending_claims,
        COUNT(CASE WHEN bc.status = 'Rejected' THEN 1 END) as rejected_claims
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id AND e.status = 'Active'
    LEFT JOIN benefit_claims bc ON e.id = bc.employee_id
    WHERE bc.claim_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY d.id, d.department_name
    HAVING total_claims > 0
    ORDER BY total_claim_amount DESC
");

// Get provider performance
$providerPerformance = $db->fetchAll("
    SELECT 
        p.provider_name,
        COUNT(hp.id) as total_plans,
        COUNT(be.id) as total_enrollments,
        SUM(hp.premium_amount) as total_premium_revenue,
        AVG(hp.premium_amount) as avg_premium,
        COUNT(bc.id) as total_claims,
        SUM(bc.claim_amount) as total_claim_payout,
        ROUND((SUM(bc.claim_amount) / SUM(hp.premium_amount)) * 100, 2) as claim_ratio_percentage
    FROM providers p
    LEFT JOIN hmo_plans hp ON p.id = hp.provider_id
    LEFT JOIN benefit_enrollments be ON hp.id = be.plan_id AND be.status = 'Active'
    LEFT JOIN benefit_claims bc ON be.id = bc.enrollment_id
    GROUP BY p.id, p.provider_name
    ORDER BY total_premium_revenue DESC
");

// Get benefits utilization
$benefitsUtilization = $db->fetchAll("
    SELECT 
        hp.plan_name,
        p.provider_name,
        COUNT(be.id) as enrolled_employees,
        COUNT(bc.id) as total_claims,
        ROUND((COUNT(bc.id) / COUNT(be.id)), 2) as claims_per_employee,
        SUM(bc.claim_amount) as total_claim_amount,
        ROUND((SUM(bc.claim_amount) / COUNT(be.id)), 2) as avg_claim_per_employee,
        ROUND((COUNT(CASE WHEN bc.status = 'Approved' THEN 1 END) * 100.0 / COUNT(bc.id)), 2) as approval_rate
    FROM hmo_plans hp
    LEFT JOIN providers p ON hp.provider_id = p.id
    LEFT JOIN benefit_enrollments be ON hp.id = be.plan_id AND be.status = 'Active'
    LEFT JOIN benefit_claims bc ON be.id = bc.enrollment_id
    GROUP BY hp.id, hp.plan_name, p.provider_name
    HAVING enrolled_employees > 0
    ORDER BY claims_per_employee DESC
");

// Get benefits risk indicators
$benefitsRiskIndicators = $db->fetchAll("
    SELECT 
        'High Claim Ratio' as risk_type,
        COUNT(CASE WHEN (SUM(bc.claim_amount) / SUM(hp.premium_amount)) > 0.8 THEN 1 END) as count,
        'Plans with >80% claim ratio' as description,
        'High' as severity
    FROM hmo_plans hp
    LEFT JOIN benefit_enrollments be ON hp.id = be.plan_id AND be.status = 'Active'
    LEFT JOIN benefit_claims bc ON be.id = bc.enrollment_id
    GROUP BY hp.id
    HAVING COUNT(be.id) > 0
    
    UNION ALL
    
    SELECT 
        'Low Participation Rate' as risk_type,
        COUNT(CASE WHEN (COUNT(be.id) * 100.0 / COUNT(e.id)) < 50 THEN 1 END) as count,
        'Departments with <50% participation' as description,
        'Medium' as severity
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id AND e.status = 'Active'
    LEFT JOIN benefit_enrollments be ON e.id = be.employee_id AND be.status = 'Active'
    GROUP BY d.id
    HAVING COUNT(e.id) > 0
    
    UNION ALL
    
    SELECT 
        'High Pending Claims' as risk_type,
        COUNT(CASE WHEN bc.status = 'Pending' AND bc.claim_date < DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN 1 END) as count,
        'Claims pending >30 days' as description,
        'Low' as severity
    FROM benefit_claims bc
    WHERE bc.status = 'Pending'
    
    ORDER BY severity DESC, count DESC
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Benefits Overview</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Benefits Overview</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                Org-wide view of benefit enrollments, participation, and cost trends
                            </p>
                        </div>

                        <!-- Benefits Summary -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total
                                            Enrollments</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $benefitsOverview['total_enrollments'] ?? 0; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-blue-600 dark:text-blue-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Active
                                            Enrollments</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $benefitsOverview['active_enrollments'] ?? 0; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total
                                            Dependents</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $benefitsOverview['total_dependents'] ?? 0; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-yellow-100 dark:bg-yellow-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-yellow-600 dark:text-yellow-400" fill="none"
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Claims
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $benefitsOverview['total_claims'] ?? 0; ?>
                                        </p>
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
                        </div>

                        <!-- Enrollment by Plan -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Enrollment by Plan</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Plan Name</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Provider</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Enrollments</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Avg Premium</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Total Cost</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($enrollmentByPlan as $plan): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($plan['plan_name']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($plan['provider_name']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $plan['enrollment_count']; ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($plan['avg_premium'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($plan['total_premium_cost'], 0); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Benefits Cost Trends Chart -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Benefits Cost Trends -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Benefits Cost Trends
                                    </h3>
                                </div>
                                <div class="p-6">
                                    <canvas id="benefitsCostTrendsChart" width="400" height="200"></canvas>
                                </div>
                            </div>

                            <!-- Enrollment Distribution -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Enrollment
                                        Distribution by Plan</h3>
                                </div>
                                <div class="p-6">
                                    <canvas id="enrollmentDistributionChart" width="400" height="200"></canvas>
                                </div>
                            </div>
                        </div>

                        <!-- Claims Analysis -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Claims Analysis by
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
                                                Total Claims</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Total Amount</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Avg Claim</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Approved</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Pending</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Rejected</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($claimsAnalysis as $claim): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($claim['department_name']) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $claim['total_claims'] ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($claim['total_claim_amount'], 0) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($claim['avg_claim_amount'], 0) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span
                                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200">
                                                        <?= $claim['approved_claims'] ?>
                                                    </span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span
                                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200">
                                                        <?= $claim['pending_claims'] ?>
                                                    </span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span
                                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200">
                                                        <?= $claim['rejected_claims'] ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Provider Performance -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Provider Performance
                                </h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Provider</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Plans</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Enrollments</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Premium Revenue</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Claims Payout</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Claim Ratio</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($providerPerformance as $provider): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($provider['provider_name']) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $provider['total_plans'] ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $provider['total_enrollments'] ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($provider['total_premium_revenue'], 0) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($provider['total_claim_payout'], 0) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $provider['claim_ratio_percentage'] ?>%
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Benefits Utilization -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Benefits Utilization by
                                    Plan</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Plan</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Provider</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Enrolled</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Claims</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Claims per Employee</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Avg Claim per Employee</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Approval Rate</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($benefitsUtilization as $utilization): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($utilization['plan_name']) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($utilization['provider_name']) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $utilization['enrolled_employees'] ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $utilization['total_claims'] ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $utilization['claims_per_employee'] ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($utilization['avg_claim_per_employee'], 0) ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $utilization['approval_rate'] ?>%
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Participation Rates -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Participation Rates by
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
                                                Total Employees</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Enrolled</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Participation Rate</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($participationRates as $dept): ?>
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
                                                    <?php echo $dept['enrolled_employees']; ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <?php
                                                    $rateClass = $dept['participation_rate'] >= 80 ? 'text-green-600 dark:text-green-400' :
                                                        ($dept['participation_rate'] >= 60 ? 'text-yellow-600 dark:text-yellow-400' : 'text-red-600 dark:text-red-400');
                                                    ?>
                                                    <span class="text-sm font-medium <?php echo $rateClass; ?>">
                                                        <?php echo $dept['participation_rate']; ?>%
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Benefits Risk Indicators -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Benefits Risk Indicators
                                </h3>
                            </div>
                            <div class="p-6">
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <?php foreach ($benefitsRiskIndicators as $risk): ?>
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
        // Benefits Cost Trends Chart
        const benefitsCostTrendsData = <?php echo json_encode($benefitsCostTrends); ?>;
        const benefitsCostCtx = document.getElementById('benefitsCostTrendsChart').getContext('2d');

        new Chart(benefitsCostCtx, {
            type: 'line',
            data: {
                labels: benefitsCostTrendsData.map(item => item.period).reverse(),
                datasets: [{
                    label: 'New Enrollments',
                    data: benefitsCostTrendsData.map(item => item.new_enrollments).reverse(),
                    borderColor: 'rgb(59, 130, 246)',
                    backgroundColor: 'rgba(59, 130, 246, 0.1)',
                    tension: 0.4,
                    fill: true,
                    yAxisID: 'y'
                }, {
                    label: 'Total Premium Cost (₱)',
                    data: benefitsCostTrendsData.map(item => item.total_premium_cost).reverse(),
                    borderColor: 'rgb(16, 185, 129)',
                    backgroundColor: 'rgba(16, 185, 129, 0.1)',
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
                                return '₱' + value.toLocaleString();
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

        // Enrollment Distribution Chart
        const enrollmentByPlanData = <?php echo json_encode($enrollmentByPlan); ?>;
        const enrollmentCtx = document.getElementById('enrollmentDistributionChart').getContext('2d');

        new Chart(enrollmentCtx, {
            type: 'doughnut',
            data: {
                labels: enrollmentByPlanData.map(item => item.plan_name),
                datasets: [{
                    data: enrollmentByPlanData.map(item => item.enrollment_count),
                    backgroundColor: [
                        'rgba(59, 130, 246, 0.8)',
                        'rgba(16, 185, 129, 0.8)',
                        'rgba(245, 158, 11, 0.8)',
                        'rgba(239, 68, 68, 0.8)',
                        'rgba(139, 92, 246, 0.8)',
                        'rgba(236, 72, 153, 0.8)'
                    ],
                    borderColor: [
                        'rgb(59, 130, 246)',
                        'rgb(16, 185, 129)',
                        'rgb(245, 158, 11)',
                        'rgb(239, 68, 68)',
                        'rgb(139, 92, 246)',
                        'rgb(236, 72, 153)'
                    ],
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: getComputedStyle(document.documentElement).getPropertyValue('--foreground').trim(),
                            padding: 20
                        }
                    }
                }
            }
        });
    </script>
</body>

</html>