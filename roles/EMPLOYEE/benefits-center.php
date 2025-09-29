<?php
// Employee - Benefits Center
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'benefits-center';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Get active benefit enrollments
$activeBenefits = $db->fetchAll("
    SELECT 
        be.id,
        be.enrollment_date,
        be.status,
        hp.plan_name,
        hp.premium_amount,
        hp.coverage_details,
        p.provider_name
    FROM benefit_enrollments be
    JOIN hmo_plans hp ON be.plan_id = hp.id
    JOIN providers p ON hp.provider_id = p.id
    WHERE be.employee_id = ? AND be.status = 'Active'
    ORDER BY be.enrollment_date DESC
", [$user['employee_id']]);

// Get benefit claims
$benefitClaims = $db->fetchAll("
    SELECT 
        bc.id,
        bc.claim_amount,
        bc.claim_date,
        bc.status,
        bc.approved_amount,
        bc.rejection_reason,
        hp.plan_name,
        p.provider_name
    FROM benefit_claims bc
    JOIN hmo_plans hp ON bc.plan_id = hp.id
    JOIN providers p ON hp.provider_id = p.id
    WHERE bc.employee_id = ?
    ORDER BY bc.claim_date DESC
", [$user['employee_id']]);

// Get benefits summary
$benefitsSummary = $db->fetchOne("
    SELECT 
        COUNT(be.id) as total_enrollments,
        COUNT(CASE WHEN be.status = 'Active' THEN 1 END) as active_enrollments,
        COUNT(bc.id) as total_claims,
        COUNT(CASE WHEN bc.status = 'Approved' THEN 1 END) as approved_claims,
        SUM(CASE WHEN bc.status = 'Approved' THEN bc.approved_amount ELSE 0 END) as total_approved_amount,
        SUM(be.premium_amount) as total_premiums
    FROM benefit_enrollments be
    LEFT JOIN benefit_claims bc ON be.employee_id = bc.employee_id
    WHERE be.employee_id = ?
", [$user['employee_id']]);

// Get benefit contributions
$benefitContributions = $db->fetchAll("
    SELECT 
        be.id,
        be.enrollment_date,
        be.premium_amount,
        be.employee_contribution,
        be.employer_contribution,
        hp.plan_name,
        p.provider_name
    FROM benefit_enrollments be
    JOIN hmo_plans hp ON be.plan_id = hp.id
    JOIN providers p ON hp.provider_id = p.id
    WHERE be.employee_id = ? AND be.status = 'Active'
    ORDER BY be.enrollment_date DESC
", [$user['employee_id']]);

// Get recent benefit activity
$recentBenefitActivity = $db->fetchAll("
    SELECT 
        'enrollment' as activity_type,
        be.enrollment_date as activity_date,
        be.status,
        hp.plan_name,
        p.provider_name,
        NULL as claim_amount
    FROM benefit_enrollments be
    JOIN hmo_plans hp ON be.plan_id = hp.id
    JOIN providers p ON hp.provider_id = p.id
    WHERE be.employee_id = ?
    
    UNION ALL
    
    SELECT 
        'claim' as activity_type,
        bc.claim_date as activity_date,
        bc.status,
        hp.plan_name,
        p.provider_name,
        bc.claim_amount
    FROM benefit_claims bc
    JOIN hmo_plans hp ON bc.plan_id = hp.id
    JOIN providers p ON hp.provider_id = p.id
    WHERE bc.employee_id = ?
    
    ORDER BY activity_date DESC
    LIMIT 10
", [$user['employee_id'], $user['employee_id']]);

// Get available benefit plans
$availablePlans = $db->fetchAll("
    SELECT 
        hp.id,
        hp.plan_name,
        hp.premium_amount,
        hp.coverage_details,
        p.provider_name,
        p.contact_info
    FROM hmo_plans hp
    JOIN providers p ON hp.provider_id = p.id
    WHERE hp.status = 'Active'
    ORDER BY p.provider_name, hp.plan_name
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Benefits Center</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Benefits Center</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                View active benefit enrollments, contributions, and claim history
                            </p>
                        </div>

                        <!-- Benefits Summary -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Active Benefits</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $benefitsSummary['active_enrollments'] ?? 0; ?>
                                        </p>
                                    </div>
                                    <div class="h-12 w-12 rounded-full bg-green-100 dark:bg-green-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-green-600 dark:text-green-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"></path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Claims</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $benefitsSummary['total_claims'] ?? 0; ?>
                                        </p>
                                    </div>
                                    <div class="h-12 w-12 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-blue-600 dark:text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Approved Claims</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $benefitsSummary['approved_claims'] ?? 0; ?>
                                        </p>
                                    </div>
                                    <div class="h-12 w-12 rounded-full bg-purple-100 dark:bg-purple-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-purple-600 dark:text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Approved</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($benefitsSummary['total_approved_amount'] ?? 0, 0); ?>
                                        </p>
                                    </div>
                                    <div class="h-12 w-12 rounded-full bg-yellow-100 dark:bg-yellow-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-yellow-600 dark:text-yellow-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1"></path>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Active Benefits -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Active Benefits (<?php echo count($activeBenefits); ?>)</h3>
                            </div>
                            <div class="p-6">
                                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                                    <?php foreach ($activeBenefits as $benefit): ?>
                                        <div class="p-4 rounded-lg bg-[hsl(var(--muted))]">
                                            <div class="flex items-center justify-between mb-2">
                                                <h4 class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($benefit['plan_name']); ?></h4>
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400">
                                                    Active
                                                </span>
                                            </div>
                                            <div class="space-y-1">
                                                <div class="flex justify-between text-sm">
                                                    <span class="text-[hsl(var(--muted-foreground))]">Provider:</span>
                                                    <span class="font-medium text-[hsl(var(--foreground))]"><?php echo htmlspecialchars($benefit['provider_name']); ?></span>
                                                </div>
                                                <div class="flex justify-between text-sm">
                                                    <span class="text-[hsl(var(--muted-foreground))]">Premium:</span>
                                                    <span class="font-medium text-[hsl(var(--foreground))]">₱<?php echo number_format($benefit['premium_amount'], 0); ?></span>
                                                </div>
                                                <div class="flex justify-between text-sm">
                                                    <span class="text-[hsl(var(--muted-foreground))]">Enrolled:</span>
                                                    <span class="font-medium text-[hsl(var(--foreground))]"><?php echo date('M d, Y', strtotime($benefit['enrollment_date'])); ?></span>
                                                </div>
                                            </div>
                                            <div class="mt-3">
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($benefit['coverage_details']); ?></p>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Benefit Claims -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Benefit Claims
                                    (<?php echo count($benefitClaims); ?>)</h3>
                            </div>

                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Claim Date</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Plan</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Provider</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Amount</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Status</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($benefitClaims as $claim): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo date('M d, Y', strtotime($claim['claim_date'])); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($claim['plan_name']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($claim['provider_name']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($claim['claim_amount'], 0); ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <?php
                                                    $statusClass = match ($claim['status']) {
                                                        'Pending' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                        'Approved' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                        'Rejected' => 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400',
                                                        'Paid' => 'bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400',
                                                        default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                                    };
                                                    ?>
                                                    <span
                                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                        <?php echo htmlspecialchars($claim['status']); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Benefit Contributions -->
                        <?php if (!empty($benefitContributions)): ?>
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Benefit Contributions</h3>
                            </div>
                            <div class="p-6">
                                <div class="space-y-4">
                                    <?php foreach ($benefitContributions as $contribution): ?>
                                    <div class="flex items-center justify-between p-4 border border-[hsl(var(--border))] rounded-lg">
                                        <div class="flex items-center space-x-4">
                                            <div class="flex-shrink-0">
                                                <div class="h-10 w-10 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                                    <svg class="h-5 w-5 text-blue-600 dark:text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1"></path>
                                                    </svg>
                                                </div>
                                            </div>
                                            <div class="flex-1 min-w-0">
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($contribution['plan_name']); ?>
                                                </p>
                                                <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($contribution['provider_name']); ?>
                                                </p>
                                            </div>
                                        </div>
                                        <div class="flex items-center space-x-6 text-sm">
                                            <div class="text-right">
                                                <p class="text-[hsl(var(--muted-foreground))]">Employee</p>
                                                <p class="font-semibold text-[hsl(var(--foreground))]">₱<?php echo number_format($contribution['employee_contribution'], 2); ?></p>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-[hsl(var(--muted-foreground))]">Employer</p>
                                                <p class="font-semibold text-[hsl(var(--foreground))]">₱<?php echo number_format($contribution['employer_contribution'], 2); ?></p>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-[hsl(var(--muted-foreground))]">Total</p>
                                                <p class="font-semibold text-[hsl(var(--foreground))]">₱<?php echo number_format($contribution['premium_amount'], 2); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>

                        <!-- Recent Benefit Activity -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Recent Benefit Activity</h3>
                            </div>
                            <div class="p-6">
                                <div class="space-y-4">
                                    <?php foreach ($recentBenefitActivity as $activity): ?>
                                    <div class="flex items-center justify-between p-3 border border-[hsl(var(--border))] rounded-lg">
                                        <div class="flex items-center space-x-3">
                                            <div class="flex-shrink-0">
                                                <?php
                                                $iconClass = $activity['activity_type'] === 'enrollment' ? 'text-green-600 dark:text-green-400' : 'text-blue-600 dark:text-blue-400';
                                                $icon = $activity['activity_type'] === 'enrollment' ? 'M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z' : 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z';
                                                ?>
                                                <div class="h-8 w-8 rounded-full bg-gray-100 dark:bg-gray-800 flex items-center justify-center">
                                                    <svg class="h-4 w-4 <?php echo $iconClass; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="<?php echo $icon; ?>"></path>
                                                    </svg>
                                                </div>
                                            </div>
                                            <div class="flex-1 min-w-0">
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo ucfirst($activity['activity_type']); ?> - <?php echo htmlspecialchars($activity['plan_name']); ?>
                                                </p>
                                                <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($activity['provider_name']); ?>
                                                    <?php if ($activity['claim_amount']): ?>
                                                        - ₱<?php echo number_format($activity['claim_amount'], 2); ?>
                                                    <?php endif; ?>
                                                </p>
                                            </div>
                                        </div>
                                        <div class="flex items-center space-x-2">
                                            <?php
                                            $statusClass = match ($activity['status']) {
                                                'Active' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                'Approved' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                'Pending' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                'Rejected' => 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400',
                                                default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                            };
                                            ?>
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                <?php echo htmlspecialchars($activity['status']); ?>
                                            </span>
                                            <span class="text-xs text-[hsl(var(--muted-foreground))]">
                                                <?php echo date('M d', strtotime($activity['activity_date'])); ?>
                                            </span>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Available Benefit Plans -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Available Benefit Plans</h3>
                            </div>
                            <div class="p-6">
                                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                                    <?php foreach ($availablePlans as $plan): ?>
                                        <div class="p-4 rounded-lg border border-[hsl(var(--border))] hover:bg-[hsl(var(--muted))] transition-colors">
                                            <div class="flex items-center justify-between mb-2">
                                                <h4 class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($plan['plan_name']); ?></h4>
                                                <span class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    ₱<?php echo number_format($plan['premium_amount'], 0); ?>/mo
                                                </span>
                                            </div>
                                            <div class="space-y-1">
                                                <div class="flex justify-between text-sm">
                                                    <span class="text-[hsl(var(--muted-foreground))]">Provider:</span>
                                                    <span class="font-medium text-[hsl(var(--foreground))]"><?php echo htmlspecialchars($plan['provider_name']); ?></span>
                                                </div>
                                                <div class="flex justify-between text-sm">
                                                    <span class="text-[hsl(var(--muted-foreground))]">Contact:</span>
                                                    <span class="font-medium text-[hsl(var(--foreground))]"><?php echo htmlspecialchars($plan['contact_info']); ?></span>
                                                </div>
                                            </div>
                                            <div class="mt-3">
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($plan['coverage_details']); ?></p>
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
</body>

</html>