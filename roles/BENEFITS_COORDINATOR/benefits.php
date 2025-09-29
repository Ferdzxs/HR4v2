<?php
// Benefits Coordinator - HMO & Benefits Management
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';
include_once __DIR__ . '/../../shared/table_helper.php';

$activeId = 'benefits';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper and table helper
$db = new DatabaseHelper();
$tableHelper = new TableHelper($db);

// Handle form submissions
if ($_POST) {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_plan') {
        $planName = $_POST['plan_name'] ?? '';
        $providerId = $_POST['provider_id'] ?? '';
        $premiumAmount = $_POST['premium_amount'] ?? 0;
        $coverageDetails = $_POST['coverage_details'] ?? '';

        if ($planName && $providerId && $premiumAmount) {
            $db->query("
                INSERT INTO hmo_plans (plan_name, provider_id, premium_amount, coverage_details) 
                VALUES (?, ?, ?, ?)
            ", [$planName, $providerId, $premiumAmount, $coverageDetails]);
        }
    } elseif ($action === 'update_plan') {
        $planId = $_POST['plan_id'] ?? '';
        $planName = $_POST['plan_name'] ?? '';
        $providerId = $_POST['provider_id'] ?? '';
        $premiumAmount = $_POST['premium_amount'] ?? 0;
        $coverageDetails = $_POST['coverage_details'] ?? '';

        if ($planId && $planName && $providerId && $premiumAmount) {
            $db->query("
                UPDATE hmo_plans 
                SET plan_name = ?, provider_id = ?, premium_amount = ?, coverage_details = ?
                WHERE id = ?
            ", [$planName, $providerId, $premiumAmount, $coverageDetails, $planId]);
        }
    } elseif ($action === 'delete_plan') {
        $planId = $_POST['plan_id'] ?? '';
        if ($planId) {
            $db->query("DELETE FROM hmo_plans WHERE id = ?", [$planId]);
        }
    }
}

// Get all HMO plans with provider information using pagination
$currentPage = (int) ($_GET['page'] ?? 1);
$hmoPlansQuery = "
    SELECT hp.*, p.provider_name, 
           COUNT(be.id) as enrollment_count,
           SUM(hp.premium_amount) as total_premium
    FROM hmo_plans hp
    JOIN providers p ON hp.provider_id = p.id
    LEFT JOIN benefit_enrollments be ON hp.id = be.plan_id AND be.status = 'Active'
    GROUP BY hp.id
    ORDER BY hp.plan_name
";
$hmoPlansData = $tableHelper->paginate($hmoPlansQuery, [], $currentPage, 8);

// Get all providers for dropdown
$providers = $db->fetchAll("SELECT * FROM providers ORDER BY provider_name");

// Get plan statistics
$totalPlans = $hmoPlansData['pagination']['total_records'];
$totalEnrollments = $db->fetchOne("SELECT COUNT(*) as count FROM benefit_enrollments WHERE status = 'Active'")['count'] ?? 0;
$totalPremium = $db->fetchOne("SELECT SUM(hp.premium_amount) as total FROM hmo_plans hp")['total'] ?? 0;
$avgPremium = $totalPlans > 0 ? $totalPremium / $totalPlans : 0;

// Get additional analytics
$planPerformance = $db->fetchAll("
    SELECT hp.plan_name, p.provider_name, 
           COUNT(be.id) as enrollment_count,
           hp.premium_amount,
           (hp.premium_amount * COUNT(be.id)) as total_cost,
           AVG(bc.claim_amount) as avg_claim_amount,
           COUNT(bc.id) as total_claims
    FROM hmo_plans hp
    JOIN providers p ON hp.provider_id = p.id
    LEFT JOIN benefit_enrollments be ON hp.id = be.plan_id AND be.status = 'Active'
    LEFT JOIN benefit_claims bc ON be.id = bc.enrollment_id
    GROUP BY hp.id
    ORDER BY enrollment_count DESC
    LIMIT 10
");

$enrollmentTrends = $db->fetchAll("
    SELECT DATE_FORMAT(be.enrollment_date, '%Y-%m') as month,
           COUNT(*) as enrollment_count,
           hp.plan_name
    FROM benefit_enrollments be
    JOIN hmo_plans hp ON be.plan_id = hp.id
    WHERE be.enrollment_date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY month, hp.id
    ORDER BY month DESC
");

$providerPerformance = $db->fetchAll("
    SELECT p.provider_name,
           COUNT(DISTINCT hp.id) as total_plans,
           COUNT(be.id) as total_enrollments,
           SUM(hp.premium_amount) as total_premium,
           AVG(bc.claim_amount) as avg_claim_amount,
           COUNT(bc.id) as total_claims
    FROM providers p
    LEFT JOIN hmo_plans hp ON p.id = hp.provider_id
    LEFT JOIN benefit_enrollments be ON hp.id = be.plan_id AND be.status = 'Active'
    LEFT JOIN benefit_claims bc ON be.id = bc.enrollment_id
    GROUP BY p.id
    ORDER BY total_enrollments DESC
");

$benefitCategories = $db->fetchAll("
    SELECT 'HMO' as category, COUNT(*) as plan_count, SUM(hp.premium_amount) as total_premium
    FROM hmo_plans hp
    UNION ALL
    SELECT 'Insurance' as category, COUNT(*) as plan_count, SUM(ip.premium_amount) as total_premium
    FROM insurance_plans ip
    UNION ALL
    SELECT 'Wellness' as category, COUNT(*) as plan_count, SUM(wp.cost) as total_premium
    FROM wellness_programs wp
    UNION ALL
    SELECT 'Retirement' as category, COUNT(*) as plan_count, SUM(rp.contribution_amount) as total_premium
    FROM retirement_plans rp
");

$recentPlanChanges = $db->fetchAll("
    SELECT 'HMO Plan' as plan_type, hp.plan_name, hp.updated_at, 'Updated' as action
    FROM hmo_plans hp
    WHERE hp.updated_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    UNION ALL
    SELECT 'Insurance Plan' as plan_type, ip.plan_name, ip.updated_at, 'Updated' as action
    FROM insurance_plans ip
    WHERE ip.updated_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ORDER BY updated_at DESC
    LIMIT 10
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - HMO & Benefits Management</title>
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
                        <div>
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">HMO & Benefits Management</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">Create, update, and manage
                                benefit plans (HMO, insurance, wellness, retirement)</p>
                        </div>

                        <!-- Statistics Cards -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Plans
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $totalPlans; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Active
                                            Enrollments</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $totalEnrollments; ?>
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

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Premium
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($totalPremium, 0); ?></p>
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

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Average
                                            Premium</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($avgPremium, 0); ?></p>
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

                        <!-- Plans Management -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div
                                class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))] flex items-center justify-between">
                                <div>
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Benefit Plans</h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Manage HMO and insurance
                                        plans</p>
                                </div>
                                <button onclick="openAddPlanModal()"
                                    class="bg-[hsl(var(--primary))] text-[hsl(var(--primary-foreground))] h-9 px-4 rounded-md text-sm font-medium hover:bg-[hsl(var(--primary))]/90 transition-colors">
                                    <svg class="h-4 w-4 mr-2 inline" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 4v16m8-8H4"></path>
                                    </svg>
                                    Add Plan
                                </button>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead class="bg-[hsl(var(--secondary))]">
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
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($hmoPlansData['records'])): ?>
                                            <tr>
                                                <td colspan="6"
                                                    class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                    <div
                                                        class="text-center py-10 border border-dashed border-[hsl(var(--border))] rounded-md">
                                                        <svg class="mx-auto h-12 w-12 text-[hsl(var(--muted-foreground))]"
                                                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                stroke-width="2"
                                                                d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                                            </path>
                                                        </svg>
                                                        <h3 class="mt-2 text-sm font-medium text-[hsl(var(--foreground))]">
                                                            No benefit plans</h3>
                                                        <p class="mt-1 text-sm text-[hsl(var(--muted-foreground))]">Get
                                                            started by creating a new benefit plan.</p>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($hmoPlansData['records'] as $plan): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3">
                                                        <div class="font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($plan['plan_name']); ?>
                                                        </div>
                                                        <div
                                                            class="text-xs text-[hsl(var(--muted-foreground))] max-w-xs truncate">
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
                                                    <td class="px-4 py-3">
                                                        <div class="flex items-center space-x-2">
                                                            <button
                                                                onclick="openEditPlanModal(<?php echo htmlspecialchars(json_encode($plan)); ?>)"
                                                                class="text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300">
                                                                <svg class="h-4 w-4" fill="none" stroke="currentColor"
                                                                    viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                                        stroke-width="2"
                                                                        d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z">
                                                                    </path>
                                                                </svg>
                                                            </button>
                                                            <button onclick="deletePlan(<?php echo $plan['id']; ?>)"
                                                                class="text-red-600 hover:text-red-800 dark:text-red-400 dark:hover:text-red-300">
                                                                <svg class="h-4 w-4" fill="none" stroke="currentColor"
                                                                    viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                                        stroke-width="2"
                                                                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                                                    </path>
                                                                </svg>
                                                            </button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php
                            $baseUrl = "?page=benefits";
                            echo $tableHelper->renderPagination($hmoPlansData['pagination'], $baseUrl);
                            ?>
                        </div>

                        <!-- Plan Performance Analytics -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div
                                class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))] flex items-center justify-between">
                                <div>
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Plan Performance
                                        Analytics</h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Top performing benefit plans
                                        by enrollment and cost</p>
                                </div>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Plan Name</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Provider</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Enrollments</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Total Cost</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Avg Claim</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Total Claims</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($planPerformance)): ?>
                                            <tr>
                                                <td colspan="6"
                                                    class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                    No performance data available
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($planPerformance as $plan): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3 font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($plan['plan_name']); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($plan['provider_name']); ?>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400">
                                                            <?php echo $plan['enrollment_count']; ?> members
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($plan['total_cost'], 2); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($plan['avg_claim_amount'] ?? 0, 2); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        <?php echo $plan['total_claims']; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Provider Performance -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div
                                class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))] flex items-center justify-between">
                                <div>
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Provider Performance
                                    </h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Provider performance metrics
                                        and statistics</p>
                                </div>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Provider</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Total Plans</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Enrollments</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Total Premium</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Avg Claim</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Total Claims</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($providerPerformance)): ?>
                                            <tr>
                                                <td colspan="6"
                                                    class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                    No provider data available
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($providerPerformance as $provider): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3 font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($provider['provider_name']); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        <?php echo $provider['total_plans']; ?>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400">
                                                            <?php echo $provider['total_enrollments']; ?> members
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($provider['total_premium'] ?? 0, 2); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($provider['avg_claim_amount'] ?? 0, 2); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        <?php echo $provider['total_claims']; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Benefit Categories Overview -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Benefit Categories
                                    </h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Distribution of benefit plans
                                        by category</p>
                                </div>
                                <div class="p-4">
                                    <div class="space-y-4">
                                        <?php foreach ($benefitCategories as $category): ?>
                                            <div class="flex items-center justify-between">
                                                <div class="flex items-center space-x-3">
                                                    <div class="h-3 w-3 rounded-full bg-blue-500"></div>
                                                    <span class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($category['category']); ?>
                                                    </span>
                                                </div>
                                                <div class="text-right">
                                                    <div class="text-sm font-semibold text-[hsl(var(--foreground))]">
                                                        <?php echo $category['plan_count']; ?> plans
                                                    </div>
                                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        ₱<?php echo number_format($category['total_premium'] ?? 0, 0); ?>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>

                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Recent Plan Changes
                                    </h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Latest updates to benefit
                                        plans</p>
                                </div>
                                <div class="p-4">
                                    <div class="space-y-3">
                                        <?php if (empty($recentPlanChanges)): ?>
                                            <div class="text-center py-4 text-[hsl(var(--muted-foreground))]">
                                                No recent changes
                                            </div>
                                        <?php else: ?>
                                            <?php foreach ($recentPlanChanges as $change): ?>
                                                <div
                                                    class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--accent))]">
                                                    <div>
                                                        <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($change['plan_name']); ?>
                                                        </div>
                                                        <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                            <?php echo $change['plan_type']; ?> •
                                                            <?php echo $change['action']; ?>
                                                        </div>
                                                    </div>
                                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        <?php echo date('M j, Y', strtotime($change['updated_at'])); ?>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>
                </main>
            </div>
        </div>
    </div>

    <!-- Add Plan Modal -->
    <div id="addPlanModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-[hsl(var(--card))] rounded-lg shadow-xl max-w-md w-full">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Add New Benefit Plan</h3>
                    <form method="POST" class="space-y-4">
                        <input type="hidden" name="action" value="add_plan">

                        <div>
                            <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Plan
                                Name</label>
                            <input type="text" name="plan_name" required
                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Provider</label>
                            <select name="provider_id" required
                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                <option value="">Select Provider</option>
                                <?php foreach ($providers as $provider): ?>
                                    <option value="<?php echo $provider['id']; ?>">
                                        <?php echo htmlspecialchars($provider['provider_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Premium
                                Amount</label>
                            <input type="number" name="premium_amount" step="0.01" required
                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Coverage
                                Details</label>
                            <textarea name="coverage_details" rows="3"
                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]"></textarea>
                        </div>

                        <div class="flex justify-end space-x-3">
                            <button type="button" onclick="closeAddPlanModal()"
                                class="px-4 py-2 text-sm font-medium text-[hsl(var(--muted-foreground))] hover:text-[hsl(var(--foreground))]">
                                Cancel
                            </button>
                            <button type="submit"
                                class="px-4 py-2 bg-[hsl(var(--primary))] text-[hsl(var(--primary-foreground))] rounded-md text-sm font-medium hover:bg-[hsl(var(--primary))]/90">
                                Add Plan
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Plan Modal -->
    <div id="editPlanModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-[hsl(var(--card))] rounded-lg shadow-xl max-w-md w-full">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Edit Benefit Plan</h3>
                    <form method="POST" class="space-y-4">
                        <input type="hidden" name="action" value="update_plan">
                        <input type="hidden" name="plan_id" id="edit_plan_id">

                        <div>
                            <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Plan
                                Name</label>
                            <input type="text" name="plan_name" id="edit_plan_name" required
                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Provider</label>
                            <select name="provider_id" id="edit_provider_id" required
                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                <option value="">Select Provider</option>
                                <?php foreach ($providers as $provider): ?>
                                    <option value="<?php echo $provider['id']; ?>">
                                        <?php echo htmlspecialchars($provider['provider_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Premium
                                Amount</label>
                            <input type="number" name="premium_amount" id="edit_premium_amount" step="0.01" required
                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Coverage
                                Details</label>
                            <textarea name="coverage_details" id="edit_coverage_details" rows="3"
                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]"></textarea>
                        </div>

                        <div class="flex justify-end space-x-3">
                            <button type="button" onclick="closeEditPlanModal()"
                                class="px-4 py-2 text-sm font-medium text-[hsl(var(--muted-foreground))] hover:text-[hsl(var(--foreground))]">
                                Cancel
                            </button>
                            <button type="submit"
                                class="px-4 py-2 bg-[hsl(var(--primary))] text-[hsl(var(--primary-foreground))] rounded-md text-sm font-medium hover:bg-[hsl(var(--primary))]/90">
                                Update Plan
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        function openAddPlanModal() {
            document.getElementById('addPlanModal').classList.remove('hidden');
        }

        function closeAddPlanModal() {
            document.getElementById('addPlanModal').classList.add('hidden');
        }

        function openEditPlanModal(plan) {
            document.getElementById('edit_plan_id').value = plan.id;
            document.getElementById('edit_plan_name').value = plan.plan_name;
            document.getElementById('edit_provider_id').value = plan.provider_id;
            document.getElementById('edit_premium_amount').value = plan.premium_amount;
            document.getElementById('edit_coverage_details').value = plan.coverage_details;
            document.getElementById('editPlanModal').classList.remove('hidden');
        }

        function closeEditPlanModal() {
            document.getElementById('editPlanModal').classList.add('hidden');
        }

        function deletePlan(planId) {
            if (confirm('Are you sure you want to delete this plan? This action cannot be undone.')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="delete_plan">
                    <input type="hidden" name="plan_id" value="${planId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        // Close modals when clicking outside
        document.addEventListener('click', function (e) {
            if (e.target.classList.contains('fixed')) {
                closeAddPlanModal();
                closeEditPlanModal();
            }
        });
    </script>

    <script src="/HR4_COMPEN&INTELLI/shared/scripts.js"></script>
</body>

</html>