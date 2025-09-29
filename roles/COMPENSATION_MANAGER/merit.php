<?php
// Compensation Manager - Merit Increases
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'merit';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Handle merit actions
if ($_POST['action'] ?? false) {
    $action = $_POST['action'];
    $meritId = $_POST['merit_id'] ?? null;
    $approvedAmount = $_POST['approved_amount'] ?? 0;
    $status = $_POST['status'] ?? '';
    $comments = $_POST['comments'] ?? '';

    if ($action === 'approve_merit' && $meritId && $approvedAmount) {
        $db->query(
            "UPDATE merit_increases SET approved_amount = ?, status = 'Approved', approver_id = ? WHERE id = ?",
            [$approvedAmount, $user['id'], $meritId]
        );
        $db->query(
            "INSERT INTO audit_logs (user_id, action_type, table_affected, new_values) VALUES (?, 'UPDATE', 'merit_increases', ?)",
            [$user['id'], json_encode(['merit_id' => $meritId, 'approved_amount' => $approvedAmount, 'status' => 'Approved'])]
        );
    } elseif ($action === 'reject_merit' && $meritId) {
        $db->query(
            "UPDATE merit_increases SET status = 'Rejected', approver_id = ? WHERE id = ?",
            [$user['id'], $meritId]
        );
        $db->query(
            "INSERT INTO audit_logs (user_id, action_type, table_affected, new_values) VALUES (?, 'UPDATE', 'merit_increases', ?)",
            [$user['id'], json_encode(['merit_id' => $meritId, 'status' => 'Rejected'])]
        );
    }
}

// Get merit increases
$meritIncreases = $db->fetchAll("
    SELECT 
        mi.id,
        mi.recommended_amount,
        mi.approved_amount,
        mi.status,
        mi.created_at,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        e.employee_number,
        d.department_name,
        p.position_title,
        cp.plan_name,
        CONCAT(approver.first_name, ' ', approver.last_name) as approver_name
    FROM merit_increases mi
    JOIN employees e ON mi.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN positions p ON e.position_id = p.id
    LEFT JOIN compensation_plans cp ON mi.plan_id = cp.id
    LEFT JOIN employees approver ON mi.approver_id = approver.id
    ORDER BY mi.created_at DESC
");

// Get merit statistics
$meritStats = $db->fetchOne("
    SELECT 
        COUNT(mi.id) as total_requests,
        COUNT(CASE WHEN mi.status = 'Pending' THEN 1 END) as pending_requests,
        COUNT(CASE WHEN mi.status = 'Approved' THEN 1 END) as approved_requests,
        COUNT(CASE WHEN mi.status = 'Rejected' THEN 1 END) as rejected_requests,
        SUM(mi.recommended_amount) as total_recommended,
        SUM(mi.approved_amount) as total_approved,
        AVG(mi.recommended_amount) as avg_recommended,
        AVG(mi.approved_amount) as avg_approved
    FROM merit_increases mi
");

// Get merit increases by department
$meritByDepartment = $db->fetchAll("
    SELECT 
        d.department_name,
        COUNT(mi.id) as request_count,
        SUM(mi.recommended_amount) as total_recommended,
        SUM(mi.approved_amount) as total_approved,
        AVG(mi.recommended_amount) as avg_recommended,
        AVG(mi.approved_amount) as avg_approved
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id
    LEFT JOIN merit_increases mi ON e.id = mi.employee_id
    GROUP BY d.id, d.department_name
    ORDER BY request_count DESC
");

// Get merit increases by plan
$meritByPlan = $db->fetchAll("
    SELECT 
        cp.plan_name,
        cp.budget_allocated,
        cp.budget_utilized,
        COUNT(mi.id) as request_count,
        SUM(mi.approved_amount) as total_approved,
        ROUND((cp.budget_utilized / cp.budget_allocated) * 100, 2) as utilization_percentage
    FROM compensation_plans cp
    LEFT JOIN merit_increases mi ON cp.id = mi.plan_id AND mi.status = 'Approved'
    GROUP BY cp.id, cp.plan_name, cp.budget_allocated, cp.budget_utilized
    ORDER BY request_count DESC
");

// Get recent merit activities
$recentActivities = $db->fetchAll("
    SELECT 
        al.action_type,
        al.table_affected,
        al.new_values,
        al.timestamp,
        CONCAT(e.first_name, ' ', e.last_name) as user_name
    FROM audit_logs al
    JOIN employees e ON al.user_id = e.id
    WHERE al.table_affected = 'merit_increases'
    ORDER BY al.timestamp DESC
    LIMIT 15
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Merit Increases</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Merit Increases</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                Manage performance-based salary increase cycles, review manager submissions, approve
                                adjustments
                            </p>
                        </div>

                        <!-- Merit Statistics -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total
                                            Requests</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $meritStats['total_requests'] ?? 0; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Pending</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $meritStats['pending_requests'] ?? 0; ?>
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

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Approved</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $meritStats['approved_requests'] ?? 0; ?>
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
                                            Approved</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?php echo number_format($meritStats['total_approved'] ?? 0, 0); ?>
                                        </p>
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

                        <!-- Merit Increases Table -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Merit Increase Requests
                                </h3>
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
                                                Position</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Recommended</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Approved</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Plan</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Status</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($meritIncreases as $merit): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($merit['employee_name']); ?>
                                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($merit['employee_number']); ?>
                                                    </div>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($merit['department_name']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($merit['position_title']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($merit['recommended_amount'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($merit['approved_amount'] ?? 0, 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($merit['plan_name']); ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                                                    <?php
                                                    switch ($merit['status']) {
                                                        case 'Approved':
                                                            echo 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400';
                                                            break;
                                                        case 'Pending':
                                                            echo 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400';
                                                            break;
                                                        case 'Rejected':
                                                            echo 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400';
                                                            break;
                                                        default:
                                                            echo 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
                                                    }
                                                    ?>">
                                                        <?php echo $merit['status']; ?>
                                                    </span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                    <div class="flex space-x-2">
                                                        <?php if ($merit['status'] === 'Pending'): ?>
                                                            <button
                                                                onclick="approveMerit('<?php echo $merit['id']; ?>', '<?php echo $merit['recommended_amount']; ?>')"
                                                                class="text-green-600 hover:text-green-900 dark:text-green-400 dark:hover:text-green-300">
                                                                Approve
                                                            </button>
                                                            <button onclick="rejectMerit('<?php echo $merit['id']; ?>')"
                                                                class="text-red-600 hover:text-red-900 dark:text-red-400 dark:hover:text-red-300">
                                                                Reject
                                                            </button>
                                                        <?php else: ?>
                                                            <button onclick="viewMeritDetails('<?php echo $merit['id']; ?>')"
                                                                class="text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300">
                                                                View
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Merit by Department and Plan -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Merit Increases by
                                    Department</h3>
                                <div class="space-y-4">
                                    <?php foreach ($meritByDepartment as $dept): ?>
                                        <div
                                            class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div>
                                                <div class="font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($dept['department_name']); ?>
                                                </div>
                                                <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo $dept['request_count']; ?> requests
                                                </div>
                                            </div>
                                            <div class="text-right">
                                                <div class="font-medium text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($dept['total_approved'] ?? 0, 0); ?>
                                                </div>
                                                <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                    Total Approved
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Merit Increases by
                                    Plan</h3>
                                <div class="space-y-4">
                                    <?php foreach ($meritByPlan as $plan): ?>
                                        <div
                                            class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div>
                                                <div class="font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($plan['plan_name']); ?>
                                                </div>
                                                <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo $plan['request_count']; ?> requests
                                                </div>
                                            </div>
                                            <div class="text-right">
                                                <div class="font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo $plan['utilization_percentage']; ?>%
                                                </div>
                                                <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                    Utilization
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Recent Activities -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Recent Activities</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Action</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Changes</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                User</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Time</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($recentActivities as $activity): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($activity['action_type']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($activity['new_values']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($activity['user_name']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo date('M d, Y H:i', strtotime($activity['timestamp'])); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </section>
                </main>
            </div>
        </div>
    </div>

    <script src="/HR4_COMPEN&INTELLI/shared/scripts.js"></script>
    <script>
        function approveMerit(meritId, recommendedAmount) {
            // Create enhanced approval modal
            const modal = document.createElement('div');
            modal.className = 'fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50';
            modal.innerHTML = `
                <div class="bg-white dark:bg-gray-800 rounded-lg p-6 max-w-md w-full mx-4">
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Approve Merit Increase</h3>
                        <button onclick="this.closest('.fixed').remove()" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                        </button>
                    </div>
                    <form id="approveMeritForm" class="space-y-4">
                        <input type="hidden" name="action" value="approve_merit">
                        <input type="hidden" name="merit_id" value="${meritId}">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Recommended Amount</label>
                            <input type="text" value="₱${parseFloat(recommendedAmount).toLocaleString()}" readonly
                                class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md bg-gray-100 dark:bg-gray-700 text-gray-900 dark:text-white">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Approved Amount *</label>
                            <input type="number" name="approved_amount" value="${recommendedAmount}" required min="0" step="0.01"
                                class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-green-500">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Comments (Optional)</label>
                            <textarea name="comments" rows="3" placeholder="Add any comments about this approval..."
                                class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-green-500"></textarea>
                        </div>
                        <div class="flex justify-end space-x-2">
                            <button type="button" onclick="this.closest('.fixed').remove()" 
                                class="px-4 py-2 bg-gray-300 dark:bg-gray-600 text-gray-700 dark:text-gray-200 rounded-md hover:bg-gray-400 dark:hover:bg-gray-500">
                                Cancel
                            </button>
                            <button type="submit" 
                                class="px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500">
                                Approve Merit
                            </button>
                        </div>
                    </form>
                </div>
            `;
            document.body.appendChild(modal);

            // Handle form submission
            modal.querySelector('#approveMeritForm').addEventListener('submit', function (e) {
                e.preventDefault();
                const formData = new FormData(this);
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                        <input type="hidden" name="action" value="approve_merit">
                        <input type="hidden" name="merit_id" value="${meritId}">
                    <input type="hidden" name="approved_amount" value="${formData.get('approved_amount')}">
                    <input type="hidden" name="comments" value="${formData.get('comments')}">
                    `;
                document.body.appendChild(form);
                form.submit();
            });
        }

        function rejectMerit(meritId) {
            // Create enhanced rejection modal
            const modal = document.createElement('div');
            modal.className = 'fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50';
            modal.innerHTML = `
                <div class="bg-white dark:bg-gray-800 rounded-lg p-6 max-w-md w-full mx-4">
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Reject Merit Increase</h3>
                        <button onclick="this.closest('.fixed').remove()" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                        </button>
                    </div>
                    <form id="rejectMeritForm" class="space-y-4">
                        <input type="hidden" name="action" value="reject_merit">
                        <input type="hidden" name="merit_id" value="${meritId}">
                        <div class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-md p-4">
                            <div class="flex">
                                <div class="flex-shrink-0">
                                    <svg class="h-5 w-5 text-red-400" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"></path>
                                    </svg>
                                </div>
                                <div class="ml-3">
                                    <h3 class="text-sm font-medium text-red-800 dark:text-red-200">Are you sure you want to reject this merit increase?</h3>
                                    <div class="mt-2 text-sm text-red-700 dark:text-red-300">
                                        <p>This action cannot be undone. The employee will be notified of the rejection.</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Reason for Rejection *</label>
                            <textarea name="comments" rows="3" placeholder="Please provide a reason for rejecting this merit increase..." required
                                class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-red-500"></textarea>
                        </div>
                        <div class="flex justify-end space-x-2">
                            <button type="button" onclick="this.closest('.fixed').remove()" 
                                class="px-4 py-2 bg-gray-300 dark:bg-gray-600 text-gray-700 dark:text-gray-200 rounded-md hover:bg-gray-400 dark:hover:bg-gray-500">
                                Cancel
                            </button>
                            <button type="submit" 
                                class="px-4 py-2 bg-red-600 text-white rounded-md hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-500">
                                Reject Merit
                            </button>
                        </div>
                    </form>
                </div>
            `;
            document.body.appendChild(modal);

            // Handle form submission
            modal.querySelector('#rejectMeritForm').addEventListener('submit', function (e) {
                e.preventDefault();
                const formData = new FormData(this);
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="reject_merit">
                    <input type="hidden" name="merit_id" value="${meritId}">
                    <input type="hidden" name="comments" value="${formData.get('comments')}">
                `;
                document.body.appendChild(form);
                form.submit();
            });
        }

        function viewMeritDetails(meritId) {
            // Create enhanced details modal
            const modal = document.createElement('div');
            modal.className = 'fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50';
            modal.innerHTML = `
                <div class="bg-white dark:bg-gray-800 rounded-lg p-6 max-w-2xl w-full mx-4">
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Merit Increase Details</h3>
                        <button onclick="this.closest('.fixed').remove()" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                        </button>
                    </div>
                    <div class="space-y-4">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="bg-gray-50 dark:bg-gray-700 rounded-lg p-4">
                                <h4 class="font-medium text-gray-900 dark:text-white mb-2">Employee Information</h4>
                                <p class="text-sm text-gray-600 dark:text-gray-300">Loading employee details...</p>
                            </div>
                            <div class="bg-gray-50 dark:bg-gray-700 rounded-lg p-4">
                                <h4 class="font-medium text-gray-900 dark:text-white mb-2">Merit Details</h4>
                                <p class="text-sm text-gray-600 dark:text-gray-300">Loading merit details...</p>
                            </div>
                        </div>
                        <div class="bg-gray-50 dark:bg-gray-700 rounded-lg p-4">
                            <h4 class="font-medium text-gray-900 dark:text-white mb-2">Timeline</h4>
                            <div class="space-y-2">
                                <div class="flex items-center space-x-2">
                                    <div class="w-2 h-2 bg-blue-500 rounded-full"></div>
                                    <span class="text-sm text-gray-600 dark:text-gray-300">Request submitted</span>
                                </div>
                                <div class="flex items-center space-x-2">
                                    <div class="w-2 h-2 bg-yellow-500 rounded-full"></div>
                                    <span class="text-sm text-gray-600 dark:text-gray-300">Under review</span>
                                </div>
                            </div>
                        </div>
                        <div class="flex justify-end space-x-2">
                            <button onclick="this.closest('.fixed').remove()" class="px-4 py-2 bg-gray-300 dark:bg-gray-600 text-gray-700 dark:text-gray-200 rounded-md hover:bg-gray-400 dark:hover:bg-gray-500">
                                Close
                            </button>
                        </div>
                    </div>
                </div>
            `;
            document.body.appendChild(modal);
        }
    </script>
</body>

</html>