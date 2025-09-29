<?php
// Benefits Coordinator - Claims Processing
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';
include_once __DIR__ . '/../../shared/table_helper.php';

$activeId = 'claims';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper and table helper
$db = new DatabaseHelper();
$tableHelper = new TableHelper($db);

// Handle form submissions
if ($_POST) {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_claim_status') {
        $claimId = $_POST['claim_id'] ?? '';
        $newStatus = $_POST['status'] ?? '';
        $notes = $_POST['notes'] ?? '';

        if ($claimId && $newStatus) {
            $db->query("
                UPDATE benefit_claims 
                SET status = ?, updated_at = NOW()
                WHERE id = ?
            ", [$newStatus, $claimId]);

            // Log the action
            $db->query("
                INSERT INTO audit_logs (user_id, action_type, table_affected, new_values) 
                VALUES (?, 'UPDATE', 'benefit_claims', ?)
            ", [$user['id'], json_encode(['claim_id' => $claimId, 'status' => $newStatus, 'notes' => $notes])]);
        }
    }
}

// Get filter parameters
$statusFilter = $_GET['status'] ?? '';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';

// Build query conditions
$conditions = [];
$params = [];

if ($statusFilter) {
    $conditions[] = "bc.status = ?";
    $params[] = $statusFilter;
}

if ($dateFrom) {
    $conditions[] = "bc.claim_date >= ?";
    $params[] = $dateFrom;
}

if ($dateTo) {
    $conditions[] = "bc.claim_date <= ?";
    $params[] = $dateTo;
}

$whereClause = !empty($conditions) ? "WHERE " . implode(" AND ", $conditions) : "";

// Get claims with employee and plan information using pagination
$currentPage = (int) ($_GET['page'] ?? 1);
$claimsQuery = "
    SELECT bc.*, e.employee_number, CONCAT(e.first_name, ' ', e.last_name) as employee_name,
           e.department_id, d.department_name, hp.plan_name, p.provider_name
    FROM benefit_claims bc
    JOIN employees e ON bc.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    JOIN hmo_plans hp ON bc.plan_id = hp.id
    JOIN providers p ON hp.provider_id = p.id
    $whereClause
    ORDER BY bc.claim_date DESC
";
$claimsData = $tableHelper->paginate($claimsQuery, $params, $currentPage, 10);

// Get claim statistics
$totalClaims = $db->fetchOne("SELECT COUNT(*) as count FROM benefit_claims")['count'] ?? 0;
$pendingClaims = $db->fetchOne("SELECT COUNT(*) as count FROM benefit_claims WHERE status = 'Pending'")['count'] ?? 0;
$approvedClaims = $db->fetchOne("SELECT COUNT(*) as count FROM benefit_claims WHERE status = 'Approved'")['count'] ?? 0;
$paidClaims = $db->fetchOne("SELECT COUNT(*) as count FROM benefit_claims WHERE status = 'Paid'")['count'] ?? 0;
$rejectedClaims = $db->fetchOne("SELECT COUNT(*) as count FROM benefit_claims WHERE status = 'Rejected'")['count'] ?? 0;

$totalClaimAmount = $db->fetchOne("SELECT SUM(claim_amount) as total FROM benefit_claims")['total'] ?? 0;
$pendingAmount = $db->fetchOne("SELECT SUM(claim_amount) as total FROM benefit_claims WHERE status = 'Pending'")['total'] ?? 0;
$approvedAmount = $db->fetchOne("SELECT SUM(claim_amount) as total FROM benefit_claims WHERE status = 'Approved'")['total'] ?? 0;
$paidAmount = $db->fetchOne("SELECT SUM(claim_amount) as total FROM benefit_claims WHERE status = 'Paid'")['total'] ?? 0;

// Get claims by status for chart
$claimsByStatus = $db->fetchAll("
    SELECT status, COUNT(*) as count, SUM(claim_amount) as total_amount
    FROM benefit_claims
    GROUP BY status
");

// Get monthly claims trend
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

// Get additional analytics
$claimsByDepartment = $db->fetchAll("
    SELECT d.department_name,
           COUNT(bc.id) as claim_count,
           SUM(bc.claim_amount) as total_amount,
           AVG(bc.claim_amount) as avg_amount
    FROM benefit_claims bc
    JOIN employees e ON bc.employee_id = e.id
    JOIN departments d ON e.department_id = d.id
    WHERE bc.claim_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY d.id
    ORDER BY claim_count DESC
    LIMIT 10
");

$claimsByPlan = $db->fetchAll("
    SELECT hp.plan_name, p.provider_name,
           COUNT(bc.id) as claim_count,
           SUM(bc.claim_amount) as total_amount,
           AVG(bc.claim_amount) as avg_amount
    FROM benefit_claims bc
    JOIN hmo_plans hp ON bc.plan_id = hp.id
    JOIN providers p ON hp.provider_id = p.id
    WHERE bc.claim_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY hp.id
    ORDER BY claim_count DESC
    LIMIT 10
");

$processingMetrics = $db->fetchAll("
    SELECT 
        status,
        COUNT(*) as count,
        AVG(DATEDIFF(COALESCE(updated_at, NOW()), claim_date)) as avg_processing_days,
        MIN(DATEDIFF(COALESCE(updated_at, NOW()), claim_date)) as min_processing_days,
        MAX(DATEDIFF(COALESCE(updated_at, NOW()), claim_date)) as max_processing_days
    FROM benefit_claims
    WHERE claim_date >= DATE_SUB(NOW(), INTERVAL 3 MONTH)
    GROUP BY status
");

$recentClaimActivity = $db->fetchAll("
    SELECT bc.*, e.employee_number, CONCAT(e.first_name, ' ', e.last_name) as employee_name,
           hp.plan_name, p.provider_name, d.department_name
    FROM benefit_claims bc
    JOIN employees e ON bc.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    JOIN hmo_plans hp ON bc.plan_id = hp.id
    JOIN providers p ON hp.provider_id = p.id
    WHERE bc.updated_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    ORDER BY bc.updated_at DESC
    LIMIT 10
");

$claimRejectionReasons = $db->fetchAll("
    SELECT 
        CASE 
            WHEN rejection_reason IS NULL OR rejection_reason = '' THEN 'No reason provided'
            ELSE rejection_reason
        END as reason,
        COUNT(*) as count
    FROM benefit_claims
    WHERE status = 'Rejected'
    GROUP BY rejection_reason
    ORDER BY count DESC
");

$highValueClaims = $db->fetchAll("
    SELECT bc.*, e.employee_number, CONCAT(e.first_name, ' ', e.last_name) as employee_name,
           hp.plan_name, p.provider_name, d.department_name
    FROM benefit_claims bc
    JOIN employees e ON bc.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    JOIN hmo_plans hp ON bc.plan_id = hp.id
    JOIN providers p ON hp.provider_id = p.id
    WHERE bc.claim_amount >= 10000
    ORDER BY bc.claim_amount DESC
    LIMIT 10
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Claims Processing</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Claims Processing</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">Validate, approve, and track
                                claims submitted by employees</p>
                        </div>

                        <!-- Statistics Cards -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Claims
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $totalClaims; ?>
                                        </p>
                                        <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                            ₱<?php echo number_format($totalClaimAmount, 0); ?></p>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Pending</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $pendingClaims; ?>
                                        </p>
                                        <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                            ₱<?php echo number_format($pendingAmount, 0); ?></p>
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

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Approved</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $approvedClaims; ?>
                                        </p>
                                        <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                            ₱<?php echo number_format($approvedAmount, 0); ?></p>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Paid</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $paidClaims; ?>
                                        </p>
                                        <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                            ₱<?php echo number_format($paidAmount, 0); ?></p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-blue-600 dark:text-blue-400" fill="none"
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Rejected</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $rejectedClaims; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-red-100 dark:bg-red-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-red-600 dark:text-red-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M6 18L18 6M6 6l12 12"></path>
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

                        <!-- Filters -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Filter Claims</h3>
                            <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                                <input type="hidden" name="page" value="claims">
                                <div>
                                    <label
                                        class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Status</label>
                                    <select name="status"
                                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                        <option value="">All Statuses</option>
                                        <option value="Pending" <?php echo $statusFilter === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                                        <option value="Approved" <?php echo $statusFilter === 'Approved' ? 'selected' : ''; ?>>Approved</option>
                                        <option value="Paid" <?php echo $statusFilter === 'Paid' ? 'selected' : ''; ?>>
                                            Paid</option>
                                        <option value="Rejected" <?php echo $statusFilter === 'Rejected' ? 'selected' : ''; ?>>Rejected</option>
                                    </select>
                                </div>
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
                                        Apply Filters
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- Claims Table -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Claims List</h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Review and process employee
                                    benefit claims</p>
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
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($claimsData['records'])): ?>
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
                                                            No claims found</h3>
                                                        <p class="mt-1 text-sm text-[hsl(var(--muted-foreground))]">No
                                                            claims match your current filters.</p>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($claimsData['records'] as $claim): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3">
                                                        <div class="font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($claim['employee_name']); ?>
                                                        </div>
                                                        <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($claim['employee_number']); ?> •
                                                            <?php echo htmlspecialchars($claim['department_name']); ?>
                                                        </div>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <div class="font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($claim['plan_name']); ?>
                                                        </div>
                                                        <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($claim['provider_name']); ?>
                                                        </div>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))] font-medium">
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
                                                    <td class="px-4 py-3">
                                                        <div class="flex items-center space-x-2">
                                                            <button
                                                                onclick="openClaimModal(<?php echo htmlspecialchars(json_encode($claim)); ?>)"
                                                                class="text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300">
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
                                                            <?php if ($claim['status'] === 'Pending'): ?>
                                                                <button onclick="quickApprove(<?php echo $claim['id']; ?>)"
                                                                    class="text-green-600 hover:text-green-800 dark:text-green-400 dark:hover:text-green-300"
                                                                    title="Quick Approve">
                                                                    <svg class="h-4 w-4" fill="none" stroke="currentColor"
                                                                        viewBox="0 0 24 24">
                                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                                            stroke-width="2" d="M5 13l4 4L19 7"></path>
                                                                    </svg>
                                                                </button>
                                                                <button onclick="quickReject(<?php echo $claim['id']; ?>)"
                                                                    class="text-red-600 hover:text-red-800 dark:text-red-400 dark:hover:text-red-300"
                                                                    title="Quick Reject">
                                                                    <svg class="h-4 w-4" fill="none" stroke="currentColor"
                                                                        viewBox="0 0 24 24">
                                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                                            stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                                                                    </svg>
                                                                </button>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php
                            $baseUrl = "?page=claims&status=" . urlencode($statusFilter) . "&date_from=" . urlencode($dateFrom) . "&date_to=" . urlencode($dateTo);
                            echo $tableHelper->renderPagination($claimsData['pagination'], $baseUrl);
                            ?>
                        </div>

                        <!-- Claims Analytics -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Claims by Department -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Claims by Department
                                    </h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Top departments by claim
                                        volume and amount</p>
                                </div>
                                <div class="overflow-x-auto">
                                    <table class="w-full text-sm">
                                        <thead class="bg-[hsl(var(--secondary))]">
                                            <tr>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Department</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Claims</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Total Amount</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Avg Amount</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($claimsByDepartment)): ?>
                                                <tr>
                                                    <td colspan="4"
                                                        class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                        No department data available
                                                    </td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($claimsByDepartment as $dept): ?>
                                                    <tr
                                                        class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                        <td class="px-4 py-3 font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($dept['department_name']); ?>
                                                        </td>
                                                        <td class="px-4 py-3">
                                                            <span
                                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400">
                                                                <?php echo $dept['claim_count']; ?> claims
                                                            </span>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                            ₱<?php echo number_format($dept['total_amount'], 2); ?>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                            ₱<?php echo number_format($dept['avg_amount'], 2); ?>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- Claims by Plan -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Claims by Plan</h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Top benefit plans by claim
                                        volume and amount</p>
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
                                                    Claims</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Total Amount</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($claimsByPlan)): ?>
                                                <tr>
                                                    <td colspan="4"
                                                        class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                        No plan data available
                                                    </td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($claimsByPlan as $plan): ?>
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
                                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400">
                                                                <?php echo $plan['claim_count']; ?> claims
                                                            </span>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                            ₱<?php echo number_format($plan['total_amount'], 2); ?>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Processing Metrics -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Processing Metrics</h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Average processing times by claim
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
                                        <?php if (empty($processingMetrics)): ?>
                                            <tr>
                                                <td colspan="5"
                                                    class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                    No processing data available
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($processingMetrics as $metric): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3 font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($metric['status']); ?>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-800 dark:bg-purple-900/20 dark:text-purple-400">
                                                            <?php echo $metric['count']; ?> claims
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        <?php echo number_format($metric['avg_processing_days'], 1); ?> days
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        <?php echo $metric['min_processing_days']; ?> days
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        <?php echo $metric['max_processing_days']; ?> days
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Additional Analytics -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- High Value Claims -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">High Value Claims
                                    </h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Claims over ₱10,000</p>
                                </div>
                                <div class="p-4">
                                    <div class="space-y-3">
                                        <?php if (empty($highValueClaims)): ?>
                                            <div class="text-center py-4 text-[hsl(var(--muted-foreground))]">
                                                No high value claims found
                                            </div>
                                        <?php else: ?>
                                            <?php foreach ($highValueClaims as $claim): ?>
                                                <div
                                                    class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--accent))]">
                                                    <div>
                                                        <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($claim['employee_name']); ?>
                                                        </div>
                                                        <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($claim['plan_name']); ?> •
                                                            <?php echo htmlspecialchars($claim['department_name']); ?>
                                                        </div>
                                                    </div>
                                                    <div class="text-right">
                                                        <div class="text-sm font-semibold text-[hsl(var(--foreground))]">
                                                            ₱<?php echo number_format($claim['claim_amount'], 2); ?>
                                                        </div>
                                                        <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                            <?php echo date('M j, Y', strtotime($claim['claim_date'])); ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <!-- Rejection Reasons -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Rejection Reasons
                                    </h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Common reasons for claim
                                        rejections</p>
                                </div>
                                <div class="p-4">
                                    <div class="space-y-3">
                                        <?php if (empty($claimRejectionReasons)): ?>
                                            <div class="text-center py-4 text-[hsl(var(--muted-foreground))]">
                                                No rejection data available
                                            </div>
                                        <?php else: ?>
                                            <?php foreach ($claimRejectionReasons as $reason): ?>
                                                <div class="flex items-center justify-between">
                                                    <div class="text-sm text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($reason['reason']); ?>
                                                    </div>
                                                    <div class="text-sm font-semibold text-[hsl(var(--foreground))]">
                                                        <?php echo $reason['count']; ?>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Recent Claim Activity -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Recent Claim Activity
                                </h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Latest claim updates in the past
                                    7 days</p>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Employee</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Plan</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Amount</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Status</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Updated</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($recentClaimActivity)): ?>
                                            <tr>
                                                <td colspan="5"
                                                    class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                    No recent activity
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($recentClaimActivity as $claim): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3">
                                                        <div class="font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($claim['employee_name']); ?>
                                                        </div>
                                                        <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($claim['employee_number']); ?>
                                                        </div>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <div class="font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($claim['plan_name']); ?>
                                                        </div>
                                                        <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($claim['provider_name']); ?>
                                                        </div>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))] font-medium">
                                                        ₱<?php echo number_format($claim['claim_amount'], 2); ?>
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
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                        <?php echo date('M j, Y g:i A', strtotime($claim['updated_at'])); ?>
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

    <!-- Claim Details Modal -->
    <div id="claimModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-[hsl(var(--card))] rounded-lg shadow-xl max-w-2xl w-full">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Claim Details</h3>
                    <div id="claimDetails" class="space-y-4">
                        <!-- Claim details will be populated here -->
                    </div>
                    <div class="flex justify-end space-x-3 mt-6">
                        <button onclick="closeClaimModal()"
                            class="px-4 py-2 text-sm font-medium text-[hsl(var(--muted-foreground))] hover:text-[hsl(var(--foreground))]">
                            Close
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Status Update Modal -->
    <div id="statusModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-[hsl(var(--card))] rounded-lg shadow-xl max-w-md w-full">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Update Claim Status</h3>
                    <form method="POST" class="space-y-4">
                        <input type="hidden" name="action" value="update_claim_status">
                        <input type="hidden" name="claim_id" id="status_claim_id">

                        <div>
                            <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">New
                                Status</label>
                            <select name="status" id="status_select" required
                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                <option value="Pending">Pending</option>
                                <option value="Approved">Approved</option>
                                <option value="Paid">Paid</option>
                                <option value="Rejected">Rejected</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Notes
                                (Optional)</label>
                            <textarea name="notes" id="status_notes" rows="3"
                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]"></textarea>
                        </div>

                        <div class="flex justify-end space-x-3">
                            <button type="button" onclick="closeStatusModal()"
                                class="px-4 py-2 text-sm font-medium text-[hsl(var(--muted-foreground))] hover:text-[hsl(var(--foreground))]">
                                Cancel
                            </button>
                            <button type="submit"
                                class="px-4 py-2 bg-[hsl(var(--primary))] text-[hsl(var(--primary-foreground))] rounded-md text-sm font-medium hover:bg-[hsl(var(--primary))]/90">
                                Update Status
                            </button>
                        </div>
                    </form>
                </div>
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

        function openClaimModal(claim) {
            const details = `
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Employee</label>
                        <p class="text-[hsl(var(--foreground))]">${claim.employee_name}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Employee Number</label>
                        <p class="text-[hsl(var(--foreground))]">${claim.employee_number}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Department</label>
                        <p class="text-[hsl(var(--foreground))]">${claim.department_name}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Plan</label>
                        <p class="text-[hsl(var(--foreground))]">${claim.plan_name}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Provider</label>
                        <p class="text-[hsl(var(--foreground))]">${claim.provider_name}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Amount</label>
                        <p class="text-[hsl(var(--foreground))] font-semibold">₱${parseFloat(claim.claim_amount).toLocaleString()}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Claim Date</label>
                        <p class="text-[hsl(var(--foreground))]">${new Date(claim.claim_date).toLocaleDateString()}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Status</label>
                        <p class="text-[hsl(var(--foreground))]">${claim.status}</p>
                    </div>
                </div>
            `;
            document.getElementById('claimDetails').innerHTML = details;
            document.getElementById('claimModal').classList.remove('hidden');
        }

        function closeClaimModal() {
            document.getElementById('claimModal').classList.add('hidden');
        }

        function openStatusModal(claimId, currentStatus) {
            document.getElementById('status_claim_id').value = claimId;
            document.getElementById('status_select').value = currentStatus;
            document.getElementById('statusModal').classList.remove('hidden');
        }

        function closeStatusModal() {
            document.getElementById('statusModal').classList.add('hidden');
        }

        function quickApprove(claimId) {
            if (confirm('Are you sure you want to approve this claim?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="update_claim_status">
                    <input type="hidden" name="claim_id" value="${claimId}">
                    <input type="hidden" name="status" value="Approved">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        function quickReject(claimId) {
            if (confirm('Are you sure you want to reject this claim?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="update_claim_status">
                    <input type="hidden" name="claim_id" value="${claimId}">
                    <input type="hidden" name="status" value="Rejected">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        // Close modals when clicking outside
        document.addEventListener('click', function (e) {
            if (e.target.classList.contains('fixed')) {
                closeClaimModal();
                closeStatusModal();
            }
        });
    </script>

    <script src="/HR4_COMPEN&INTELLI/shared/scripts.js"></script>
</body>

</html>