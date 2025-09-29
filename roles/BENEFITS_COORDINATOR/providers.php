<?php
// Benefits Coordinator - Provider Directory
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'providers';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Handle form submissions
if ($_POST) {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_provider') {
        $providerName = $_POST['provider_name'] ?? '';
        $contactInfo = $_POST['contact_info'] ?? '';

        if ($providerName) {
            $db->query("
                INSERT INTO providers (provider_name, contact_info) 
                VALUES (?, ?)
            ", [$providerName, $contactInfo]);
        }
    } elseif ($action === 'update_provider') {
        $providerId = $_POST['provider_id'] ?? '';
        $providerName = $_POST['provider_name'] ?? '';
        $contactInfo = $_POST['contact_info'] ?? '';

        if ($providerId && $providerName) {
            $db->query("
                UPDATE providers 
                SET provider_name = ?, contact_info = ?
                WHERE id = ?
            ", [$providerName, $contactInfo, $providerId]);
        }
    } elseif ($action === 'delete_provider') {
        $providerId = $_POST['provider_id'] ?? '';
        if ($providerId) {
            $db->query("DELETE FROM providers WHERE id = ?", [$providerId]);
        }
    }
}

// Get all providers with plan counts
$providers = $db->fetchAll("
    SELECT p.*, 
           COUNT(hp.id) as plan_count,
           SUM(hp.premium_amount) as total_premium
    FROM providers p
    LEFT JOIN hmo_plans hp ON p.id = hp.provider_id
    GROUP BY p.id
    ORDER BY p.provider_name
");

// Get provider statistics
$totalProviders = count($providers);
$totalPlans = $db->fetchOne("SELECT COUNT(*) as count FROM hmo_plans")['count'] ?? 0;
$avgPlansPerProvider = $totalProviders > 0 ? round($totalPlans / $totalProviders, 1) : 0;

// Get provider performance metrics
$providerPerformance = $db->fetchAll("
    SELECT p.provider_name,
           COUNT(hp.id) as plan_count,
           COUNT(be.id) as enrollment_count,
           AVG(hp.premium_amount) as avg_premium,
           SUM(hp.premium_amount) as total_premium
    FROM providers p
    LEFT JOIN hmo_plans hp ON p.id = hp.provider_id
    LEFT JOIN benefit_enrollments be ON hp.id = be.plan_id AND be.status = 'Active'
    GROUP BY p.id, p.provider_name
    ORDER BY enrollment_count DESC
");

// Get recent claims by provider
$recentClaimsByProvider = $db->fetchAll("
    SELECT p.provider_name,
           COUNT(bc.id) as claim_count,
           SUM(bc.claim_amount) as total_claim_amount,
           AVG(bc.claim_amount) as avg_claim_amount
    FROM providers p
    JOIN hmo_plans hp ON p.id = hp.provider_id
    JOIN benefit_claims bc ON hp.id = bc.plan_id
    WHERE bc.claim_date >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH)
    GROUP BY p.id, p.provider_name
    ORDER BY claim_count DESC
");

// Get additional analytics
$providerContractDetails = $db->fetchAll("
    SELECT p.provider_name,
           COUNT(hp.id) as total_plans,
           MIN(hp.premium_amount) as min_premium,
           MAX(hp.premium_amount) as max_premium,
           AVG(hp.premium_amount) as avg_premium,
           SUM(hp.premium_amount) as total_premium
    FROM providers p
    LEFT JOIN hmo_plans hp ON p.id = hp.provider_id
    GROUP BY p.id, p.provider_name
    ORDER BY total_premium DESC
");

$providerEnrollmentTrends = $db->fetchAll("
    SELECT p.provider_name,
           DATE_FORMAT(be.enrollment_date, '%Y-%m') as month,
           COUNT(be.id) as enrollment_count
    FROM providers p
    JOIN hmo_plans hp ON p.id = hp.provider_id
    JOIN benefit_enrollments be ON hp.id = be.plan_id
    WHERE be.enrollment_date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY p.id, p.provider_name, month
    ORDER BY month DESC, enrollment_count DESC
");

$providerClaimStatus = $db->fetchAll("
    SELECT p.provider_name,
           bc.status,
           COUNT(bc.id) as claim_count,
           SUM(bc.claim_amount) as total_amount
    FROM providers p
    JOIN hmo_plans hp ON p.id = hp.provider_id
    JOIN benefit_claims bc ON hp.id = bc.plan_id
    WHERE bc.claim_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY p.id, p.provider_name, bc.status
    ORDER BY p.provider_name, claim_count DESC
");

$topPerformingProviders = $db->fetchAll("
    SELECT p.provider_name,
           COUNT(DISTINCT hp.id) as plan_count,
           COUNT(be.id) as enrollment_count,
           COUNT(bc.id) as claim_count,
           SUM(bc.claim_amount) as total_claim_amount,
           AVG(bc.claim_amount) as avg_claim_amount,
           (COUNT(be.id) * 1.0 / COUNT(DISTINCT hp.id)) as enrollment_per_plan
    FROM providers p
    LEFT JOIN hmo_plans hp ON p.id = hp.provider_id
    LEFT JOIN benefit_enrollments be ON hp.id = be.plan_id AND be.status = 'Active'
    LEFT JOIN benefit_claims bc ON hp.id = bc.plan_id
    GROUP BY p.id, p.provider_name
    HAVING plan_count > 0
    ORDER BY enrollment_count DESC, claim_count DESC
    LIMIT 10
");

$providerPerformanceMetrics = $db->fetchAll("
    SELECT p.provider_name,
           COUNT(DISTINCT hp.id) as plan_count,
           COUNT(be.id) as active_enrollments,
           COUNT(bc.id) as total_claims,
           SUM(bc.claim_amount) as total_claim_amount,
           AVG(bc.claim_amount) as avg_claim_amount,
           COUNT(CASE WHEN bc.status = 'Approved' THEN 1 END) as approved_claims,
           COUNT(CASE WHEN bc.status = 'Rejected' THEN 1 END) as rejected_claims,
           ROUND((COUNT(CASE WHEN bc.status = 'Approved' THEN 1 END) * 100.0 / COUNT(bc.id)), 2) as approval_rate
    FROM providers p
    LEFT JOIN hmo_plans hp ON p.id = hp.provider_id
    LEFT JOIN benefit_enrollments be ON hp.id = be.plan_id AND be.status = 'Active'
    LEFT JOIN benefit_claims bc ON hp.id = bc.plan_id
    GROUP BY p.id, p.provider_name
    ORDER BY active_enrollments DESC
");

$recentProviderActivity = $db->fetchAll("
    SELECT 'New Plan' as activity_type, hp.plan_name as description, hp.created_at as activity_date, p.provider_name
    FROM hmo_plans hp
    JOIN providers p ON hp.provider_id = p.id
    WHERE hp.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    UNION ALL
    SELECT 'Plan Updated' as activity_type, hp.plan_name as description, hp.updated_at as activity_date, p.provider_name
    FROM hmo_plans hp
    JOIN providers p ON hp.provider_id = p.id
    WHERE hp.updated_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) AND hp.updated_at != hp.created_at
    ORDER BY activity_date DESC
    LIMIT 15
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Provider Directory</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Provider Directory</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">Maintain provider records,
                                contracts, and performance notes</p>
                        </div>

                        <!-- Statistics Cards -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total
                                            Providers</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $totalProviders; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-blue-600 dark:text-blue-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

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
                                        class="h-12 w-12 rounded-full bg-green-100 dark:bg-green-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-green-600 dark:text-green-400" fill="none"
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Avg
                                            Plans/Provider</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $avgPlansPerProvider; ?>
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

                        <!-- Provider Performance Chart -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Provider Performance
                                Overview</h3>
                            <div class="h-64">
                                <canvas id="providerPerformanceChart"></canvas>
                            </div>
                        </div>

                        <!-- Providers Management -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div
                                class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))] flex items-center justify-between">
                                <div>
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Provider Directory
                                    </h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Manage healthcare providers
                                        and their information</p>
                                </div>
                                <button onclick="openAddProviderModal()"
                                    class="bg-[hsl(var(--primary))] text-[hsl(var(--primary-foreground))] h-9 px-4 rounded-md text-sm font-medium hover:bg-[hsl(var(--primary))]/90 transition-colors">
                                    <svg class="h-4 w-4 mr-2 inline" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 4v16m8-8H4"></path>
                                    </svg>
                                    Add Provider
                                </button>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Provider Name</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Contact Info</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Plans</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Total Premium</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($providers)): ?>
                                            <tr>
                                                <td colspan="5"
                                                    class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                    <div
                                                        class="text-center py-10 border border-dashed border-[hsl(var(--border))] rounded-md">
                                                        <svg class="mx-auto h-12 w-12 text-[hsl(var(--muted-foreground))]"
                                                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                stroke-width="2"
                                                                d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4">
                                                            </path>
                                                        </svg>
                                                        <h3 class="mt-2 text-sm font-medium text-[hsl(var(--foreground))]">
                                                            No providers</h3>
                                                        <p class="mt-1 text-sm text-[hsl(var(--muted-foreground))]">Get
                                                            started by adding a new provider.</p>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($providers as $provider): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3">
                                                        <div class="font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($provider['provider_name']); ?>
                                                        </div>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <div class="text-[hsl(var(--foreground))] max-w-xs truncate">
                                                            <?php echo htmlspecialchars($provider['contact_info']); ?>
                                                        </div>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400">
                                                            <?php echo $provider['plan_count']; ?> plans
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($provider['total_premium'], 2); ?></td>
                                                    <td class="px-4 py-3">
                                                        <div class="flex items-center space-x-2">
                                                            <button
                                                                onclick="openProviderDetails(<?php echo htmlspecialchars(json_encode($provider)); ?>)"
                                                                class="text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300"
                                                                title="View Details">
                                                                <svg class="h-4 w-4" fill="none" stroke="currentColor"
                                                                    viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                                        stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z">
                                                                    </path>
                                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                                        stroke-width="2"
                                                                        d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z">
                                                                    </path>
                                                                </svg>
                                                            </button>
                                                            <button
                                                                onclick="openEditProviderModal(<?php echo htmlspecialchars(json_encode($provider)); ?>)"
                                                                class="text-green-600 hover:text-green-800 dark:text-green-400 dark:hover:text-green-300"
                                                                title="Edit">
                                                                <svg class="h-4 w-4" fill="none" stroke="currentColor"
                                                                    viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                                        stroke-width="2"
                                                                        d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z">
                                                                    </path>
                                                                </svg>
                                                            </button>
                                                            <button onclick="deleteProvider(<?php echo $provider['id']; ?>)"
                                                                class="text-red-600 hover:text-red-800 dark:text-red-400 dark:hover:text-red-300"
                                                                title="Delete">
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
                        </div>

                        <!-- Recent Claims by Provider -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Recent Claims by
                                    Provider (Last 3 Months)</h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Claims activity and performance
                                    metrics</p>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Provider</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Claims Count</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Total Amount</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Avg Claim</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($recentClaimsByProvider)): ?>
                                            <tr>
                                                <td colspan="4"
                                                    class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                    No recent claims data available
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($recentClaimsByProvider as $claim): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3 font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($claim['provider_name']); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        <?php echo $claim['claim_count']; ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($claim['total_claim_amount'], 2); ?></td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                        ₱<?php echo number_format($claim['avg_claim_amount'], 2); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Provider Contract Details -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Provider Contract
                                    Details</h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Comprehensive contract and
                                    pricing information</p>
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
                                                Min Premium</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Max Premium</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Avg Premium</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Total Premium</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($providerContractDetails)): ?>
                                            <tr>
                                                <td colspan="6"
                                                    class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                    No contract data available
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($providerContractDetails as $contract): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3 font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($contract['provider_name']); ?>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400">
                                                            <?php echo $contract['total_plans']; ?> plans
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($contract['min_premium'] ?? 0, 2); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($contract['max_premium'] ?? 0, 2); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($contract['avg_premium'] ?? 0, 2); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))] font-semibold">
                                                        ₱<?php echo number_format($contract['total_premium'] ?? 0, 2); ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Top Performing Providers -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Top Performing Providers
                                </h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Providers ranked by enrollment
                                    and claim performance</p>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Provider</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Plans</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Enrollments</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Claims</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Total Claims</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Avg Claim</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Enroll/Plan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($topPerformingProviders)): ?>
                                            <tr>
                                                <td colspan="7"
                                                    class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                    No performance data available
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($topPerformingProviders as $provider): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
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
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400">
                                                            <?php echo $provider['claim_count']; ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($provider['total_claim_amount'] ?? 0, 2); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($provider['avg_claim_amount'] ?? 0, 2); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        <?php echo number_format($provider['enrollment_per_plan'], 1); ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Provider Performance Metrics -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Provider Performance
                                    Metrics</h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Detailed performance analysis
                                    including approval rates</p>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Provider</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Active Enrollments</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Total Claims</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Approved</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Rejected</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Approval Rate</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Avg Claim</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($providerPerformanceMetrics)): ?>
                                            <tr>
                                                <td colspan="7"
                                                    class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                    No performance metrics available
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($providerPerformanceMetrics as $metric): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3 font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($metric['provider_name']); ?>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400">
                                                            <?php echo $metric['active_enrollments']; ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        <?php echo $metric['total_claims']; ?>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400">
                                                            <?php echo $metric['approved_claims']; ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400">
                                                            <?php echo $metric['rejected_claims']; ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        <?php echo $metric['approval_rate'] ?? 0; ?>%
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($metric['avg_claim_amount'] ?? 0, 2); ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Recent Provider Activity -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Recent Provider Activity
                                </h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Latest provider and plan
                                    activities in the past 30 days</p>
                            </div>
                            <div class="p-4">
                                <div class="space-y-3">
                                    <?php if (empty($recentProviderActivity)): ?>
                                        <div class="text-center py-4 text-[hsl(var(--muted-foreground))]">
                                            No recent activity
                                        </div>
                                    <?php else: ?>
                                        <?php foreach ($recentProviderActivity as $activity): ?>
                                            <div
                                                class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--accent))]">
                                                <div class="flex items-center space-x-3">
                                                    <div class="h-2 w-2 rounded-full bg-blue-500"></div>
                                                    <div>
                                                        <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($activity['activity_type']); ?>
                                                        </div>
                                                        <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($activity['description']); ?> •
                                                            <?php echo htmlspecialchars($activity['provider_name']); ?>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo date('M j, Y', strtotime($activity['activity_date'])); ?>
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

    <!-- Add Provider Modal -->
    <div id="addProviderModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-[hsl(var(--card))] rounded-lg shadow-xl max-w-md w-full">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Add New Provider</h3>
                    <form method="POST" class="space-y-4">
                        <input type="hidden" name="action" value="add_provider">

                        <div>
                            <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Provider
                                Name</label>
                            <input type="text" name="provider_name" required
                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Contact
                                Information</label>
                            <textarea name="contact_info" rows="3"
                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]"></textarea>
                        </div>

                        <div class="flex justify-end space-x-3">
                            <button type="button" onclick="closeAddProviderModal()"
                                class="px-4 py-2 text-sm font-medium text-[hsl(var(--muted-foreground))] hover:text-[hsl(var(--foreground))]">
                                Cancel
                            </button>
                            <button type="submit"
                                class="px-4 py-2 bg-[hsl(var(--primary))] text-[hsl(var(--primary-foreground))] rounded-md text-sm font-medium hover:bg-[hsl(var(--primary))]/90">
                                Add Provider
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Provider Modal -->
    <div id="editProviderModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-[hsl(var(--card))] rounded-lg shadow-xl max-w-md w-full">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Edit Provider</h3>
                    <form method="POST" class="space-y-4">
                        <input type="hidden" name="action" value="update_provider">
                        <input type="hidden" name="provider_id" id="edit_provider_id">

                        <div>
                            <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Provider
                                Name</label>
                            <input type="text" name="provider_name" id="edit_provider_name" required
                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Contact
                                Information</label>
                            <textarea name="contact_info" id="edit_contact_info" rows="3"
                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]"></textarea>
                        </div>

                        <div class="flex justify-end space-x-3">
                            <button type="button" onclick="closeEditProviderModal()"
                                class="px-4 py-2 text-sm font-medium text-[hsl(var(--muted-foreground))] hover:text-[hsl(var(--foreground))]">
                                Cancel
                            </button>
                            <button type="submit"
                                class="px-4 py-2 bg-[hsl(var(--primary))] text-[hsl(var(--primary-foreground))] rounded-md text-sm font-medium hover:bg-[hsl(var(--primary))]/90">
                                Update Provider
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Provider Details Modal -->
    <div id="providerDetailsModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-[hsl(var(--card))] rounded-lg shadow-xl max-w-2xl w-full">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Provider Details</h3>
                    <div id="providerDetails" class="space-y-4">
                        <!-- Provider details will be populated here -->
                    </div>
                    <div class="flex justify-end space-x-3 mt-6">
                        <button onclick="closeProviderDetailsModal()"
                            class="px-4 py-2 text-sm font-medium text-[hsl(var(--muted-foreground))] hover:text-[hsl(var(--foreground))]">
                            Close
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Provider Performance Chart
        const providerPerformanceData = <?php echo json_encode($providerPerformance); ?>;
        const providerPerformanceCtx = document.getElementById('providerPerformanceChart').getContext('2d');
        new Chart(providerPerformanceCtx, {
            type: 'bar',
            data: {
                labels: providerPerformanceData.map(item => item.provider_name),
                datasets: [{
                    label: 'Enrollment Count',
                    data: providerPerformanceData.map(item => item.enrollment_count),
                    backgroundColor: 'rgba(59, 130, 246, 0.8)',
                    borderColor: 'rgb(59, 130, 246)',
                    borderWidth: 1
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

        function openAddProviderModal() {
            document.getElementById('addProviderModal').classList.remove('hidden');
        }

        function closeAddProviderModal() {
            document.getElementById('addProviderModal').classList.add('hidden');
        }

        function openEditProviderModal(provider) {
            document.getElementById('edit_provider_id').value = provider.id;
            document.getElementById('edit_provider_name').value = provider.provider_name;
            document.getElementById('edit_contact_info').value = provider.contact_info;
            document.getElementById('editProviderModal').classList.remove('hidden');
        }

        function closeEditProviderModal() {
            document.getElementById('editProviderModal').classList.add('hidden');
        }

        function openProviderDetails(provider) {
            const details = `
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Provider Name</label>
                        <p class="text-[hsl(var(--foreground))]">${provider.provider_name}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Plans Count</label>
                        <p class="text-[hsl(var(--foreground))]">${provider.plan_count} plans</p>
                    </div>
                    <div class="col-span-2">
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Contact Information</label>
                        <p class="text-[hsl(var(--foreground))]">${provider.contact_info}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Premium</label>
                        <p class="text-[hsl(var(--foreground))] font-semibold">₱${parseFloat(provider.total_premium).toLocaleString()}</p>
                    </div>
                </div>
            `;
            document.getElementById('providerDetails').innerHTML = details;
            document.getElementById('providerDetailsModal').classList.remove('hidden');
        }

        function closeProviderDetailsModal() {
            document.getElementById('providerDetailsModal').classList.add('hidden');
        }

        function deleteProvider(providerId) {
            if (confirm('Are you sure you want to delete this provider? This action cannot be undone.')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="delete_provider">
                    <input type="hidden" name="provider_id" value="${providerId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        // Close modals when clicking outside
        document.addEventListener('click', function (e) {
            if (e.target.classList.contains('fixed')) {
                closeAddProviderModal();
                closeEditProviderModal();
                closeProviderDetailsModal();
            }
        });
    </script>

    <script src="/HR4_COMPEN&INTELLI/shared/scripts.js"></script>
</body>

</html>