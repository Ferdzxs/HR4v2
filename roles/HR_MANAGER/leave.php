<?php
// HR Manager - Leave Administration
// This file is intended to be included by a main application router (e.g., app.php)
// that handles session, authentication, and role-based access control.

// Ensure necessary shared components are included
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php'; // Provides $SIDEBAR_ITEMS and $ROLES
include_once __DIR__ . '/../../shared/database_helper.php'; // Provides DatabaseHelper class

// Set the active ID for the sidebar to highlight the current page
$activeId = 'leave';

// Get sidebar items based on the user's role.
// The $user variable is assumed to be available from the main application router (e.g., app.php).
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// --- Handle leave request actions (Approve/Reject) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $requestId = $_POST['request_id'] ?? null;
    $notes = $_POST['notes'] ?? ''; // Currently not used in the UPDATE query, but good to have

    if ($requestId) {
        $userId = $user['id'] ?? null; // Get current user's ID for approver_id and audit logs

        if ($action === 'approve') {
            $db->query("UPDATE leave_requests SET status = 'Approved', approver_id = ? WHERE id = ?", [$userId, $requestId]);
            // Log the action for auditing purposes
            $db->query(
                "INSERT INTO audit_logs (user_id, action_type, table_affected, new_values) VALUES (?, 'UPDATE', 'leave_requests', ?)",
                [$userId, json_encode(['status' => 'Approved', 'request_id' => $requestId])]
            );
            // Optional: Add a success message to be displayed on page reload
            $_SESSION['message'] = ['type' => 'success', 'text' => 'Leave request approved successfully.'];
        } elseif ($action === 'reject') {
            $db->query("UPDATE leave_requests SET status = 'Rejected', approver_id = ? WHERE id = ?", [$userId, $requestId]);
            // Log the action for auditing purposes
            $db->query(
                "INSERT INTO audit_logs (user_id, action_type, table_affected, new_values) VALUES (?, 'UPDATE', 'leave_requests', ?)",
                [$userId, json_encode(['status' => 'Rejected', 'request_id' => $requestId])]
            );
            // Optional: Add a success message to be displayed on page reload
            $_SESSION['message'] = ['type' => 'success', 'text' => 'Leave request rejected successfully.'];
        }
    } else {
        // Optional: Add an error message if request_id is missing
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Invalid leave request ID.'];
    }

    // Redirect to prevent form resubmission and clear POST data
    header('Location: ' . $_SERVER['PHP_SELF'] . '?page=' . $activeId);
    exit;
}

// --- Handle new leave request submission ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_leave_request'])) {
    $employeeId = $user['employee_id'] ?? null;
    $policyId = $_POST['policy_id'] ?? null;
    $startDate = $_POST['start_date'] ?? null;
    $endDate = $_POST['end_date'] ?? null;
    $notes = $_POST['notes'] ?? '';

    if ($employeeId && $policyId && $startDate && $endDate) {
        // Calculate number of days requested
        $start = new DateTime($startDate);
        $end = new DateTime($endDate);
        $daysRequested = $end->diff($start)->days + 1; // Include both start and end dates

        // Check if employee has sufficient leave balance
        $balance = $db->fetchOne("
            SELECT available_days 
            FROM leave_balances 
            WHERE employee_id = ? AND policy_id = ?
        ", [$employeeId, $policyId]);

        if ($balance && $balance['available_days'] >= $daysRequested) {
            // Insert the leave request
            $db->query("
                INSERT INTO leave_requests (employee_id, policy_id, start_date, end_date, status, notes)
                VALUES (?, ?, ?, ?, 'Pending', ?)
            ", [$employeeId, $policyId, $startDate, $endDate, $notes]);

            // Log the action
            $db->query(
                "INSERT INTO audit_logs (user_id, action_type, table_affected, new_values) VALUES (?, 'INSERT', 'leave_requests', ?)",
                [$user['id'], json_encode(['employee_id' => $employeeId, 'policy_id' => $policyId, 'start_date' => $startDate, 'end_date' => $endDate])]
            );

            $_SESSION['message'] = ['type' => 'success', 'text' => 'Leave request submitted successfully.'];
        } else {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Insufficient leave balance for this request.'];
        }
    } else {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Please fill all required fields.'];
    }

    // Redirect to prevent form resubmission
    header('Location: ' . $_SERVER['PHP_SELF'] . '?page=' . $activeId);
    exit;
}

// --- Handle leave policy creation/update ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['create_policy']) || isset($_POST['update_policy']))) {
    $policyName = $_POST['policy_name'] ?? null;
    $leaveType = $_POST['leave_type'] ?? null;
    $accrualRate = $_POST['accrual_rate'] ?? 0;
    $maxBalance = $_POST['max_balance'] ?? 0;
    $policyId = $_POST['policy_id'] ?? null;

    if ($policyName && $leaveType) {
        if (isset($_POST['create_policy'])) {
            // Create new policy
            $db->query("
                INSERT INTO leave_policies (policy_name, leave_type, accrual_rate, max_balance)
                VALUES (?, ?, ?, ?)
            ", [$policyName, $leaveType, $accrualRate, $maxBalance]);

            // Log the action
            $db->query(
                "INSERT INTO audit_logs (user_id, action_type, table_affected, new_values) VALUES (?, 'INSERT', 'leave_policies', ?)",
                [$user['id'], json_encode(['policy_name' => $policyName, 'leave_type' => $leaveType, 'accrual_rate' => $accrualRate, 'max_balance' => $maxBalance])]
            );

            $_SESSION['message'] = ['type' => 'success', 'text' => 'Leave policy created successfully.'];
        } elseif (isset($_POST['update_policy']) && $policyId) {
            // Update existing policy
            $db->query("
                UPDATE leave_policies 
                SET policy_name = ?, leave_type = ?, accrual_rate = ?, max_balance = ?
                WHERE id = ?
            ", [$policyName, $leaveType, $accrualRate, $maxBalance, $policyId]);

            // Log the action
            $db->query(
                "INSERT INTO audit_logs (user_id, action_type, table_affected, new_values) VALUES (?, 'UPDATE', 'leave_policies', ?)",
                [$user['id'], json_encode(['policy_id' => $policyId, 'policy_name' => $policyName, 'leave_type' => $leaveType, 'accrual_rate' => $accrualRate, 'max_balance' => $maxBalance])]
            );

            $_SESSION['message'] = ['type' => 'success', 'text' => 'Leave policy updated successfully.'];
        }
    } else {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Please fill all required fields.'];
    }

    // Redirect to prevent form resubmission
    header('Location: ' . $_SERVER['PHP_SELF'] . '?page=' . $activeId);
    exit;
}

// --- Handle leave balance adjustment ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['adjust_balance'])) {
    $employeeId = $_POST['employee_id'] ?? null;
    $policyId = $_POST['policy_id'] ?? null;
    $adjustmentType = $_POST['adjustment_type'] ?? null;
    $days = $_POST['days'] ?? 0;

    if ($employeeId && $policyId && $adjustmentType && $days > 0) {
        // Get current balance
        $currentBalance = $db->fetchOne("
            SELECT available_days, used_days 
            FROM leave_balances 
            WHERE employee_id = ? AND policy_id = ?
        ", [$employeeId, $policyId]);

        if ($currentBalance) {
            $newAvailable = $currentBalance['available_days'];
            $newUsed = $currentBalance['used_days'];

            if ($adjustmentType === 'add') {
                $newAvailable += $days;
            } elseif ($adjustmentType === 'deduct') {
                if ($newAvailable >= $days) {
                    $newAvailable -= $days;
                } else {
                    $_SESSION['message'] = ['type' => 'error', 'text' => 'Cannot deduct more days than available.'];
                    header('Location: ' . $_SERVER['PHP_SELF'] . '?page=' . $activeId);
                    exit;
                }
            } elseif ($adjustmentType === 'set') {
                $newAvailable = $days;
            }

            // Update the balance
            $db->query("
                UPDATE leave_balances 
                SET available_days = ?, used_days = ?
                WHERE employee_id = ? AND policy_id = ?
            ", [$newAvailable, $newUsed, $employeeId, $policyId]);

            // Log the action
            $db->query(
                "INSERT INTO audit_logs (user_id, action_type, table_affected, new_values) VALUES (?, 'UPDATE', 'leave_balances', ?)",
                [$user['id'], json_encode(['employee_id' => $employeeId, 'policy_id' => $policyId, 'available_days' => $newAvailable, 'used_days' => $newUsed])]
            );

            $_SESSION['message'] = ['type' => 'success', 'text' => 'Leave balance adjusted successfully.'];
        } else {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Leave balance record not found.'];
        }
    } else {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Please fill all required fields correctly.'];
    }

    // Redirect to prevent form resubmission
    header('Location: ' . $_SERVER['PHP_SELF'] . '?page=' . $activeId);
    exit;
}

// --- Fetch Data for Display ---

// Get leave policies
$leavePolicies = $db->fetchAll("
    SELECT
        lp.id,
        lp.policy_name,
        lp.leave_type,
        lp.accrual_rate,
        lp.max_balance,
        COUNT(lb.id) as employee_count
    FROM leave_policies lp
    LEFT JOIN leave_balances lb ON lp.id = lb.policy_id
    GROUP BY lp.id, lp.policy_name, lp.leave_type, lp.accrual_rate, lp.max_balance
    ORDER BY lp.leave_type
");

// Get leave requests (recent 50)
$leaveRequests = $db->fetchAll("
    SELECT
        lr.id,
        lr.start_date,
        lr.end_date,
        lr.status,
        lr.created_at,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        e.employee_number,
        d.department_name,
        lp.policy_name,
        lp.leave_type,
        DATEDIFF(lr.end_date, lr.start_date) + 1 as days_requested
    FROM leave_requests lr
    JOIN employees e ON lr.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    JOIN leave_policies lp ON lr.policy_id = lp.id
    ORDER BY lr.created_at DESC
    LIMIT 50
");

// Get leave balances summary
$leaveBalances = $db->fetchAll("
    SELECT
        lp.policy_name,
        lp.leave_type,
        COUNT(lb.id) as employee_count,
        SUM(lb.available_days) as total_available,
        SUM(lb.used_days) as total_used,
        AVG(lb.available_days) as avg_available
    FROM leave_policies lp
    LEFT JOIN leave_balances lb ON lp.id = lb.policy_id
    GROUP BY lp.id, lp.policy_name, lp.leave_type
    ORDER BY lp.leave_type
");

// Get escalated requests (pending for more than 3 days)
$escalatedRequests = $db->fetchAll("
    SELECT
        lr.id,
        lr.start_date,
        lr.end_date,
        lr.status,
        lr.created_at,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        d.department_name,
        lp.policy_name,
        DATEDIFF(CURDATE(), lr.created_at) as days_pending
    FROM leave_requests lr
    JOIN employees e ON lr.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    JOIN leave_policies lp ON lr.policy_id = lp.id
    WHERE lr.status = 'Pending' AND lr.created_at < DATE_SUB(CURDATE(), INTERVAL 3 DAY)
    ORDER BY lr.created_at ASC
");

// Get employees for dropdowns
$employees = $db->fetchAll("
    SELECT id, employee_number, CONCAT(first_name, ' ', last_name) as employee_name
    FROM employees 
    WHERE status = 'Active'
    ORDER BY first_name, last_name
");

// Get current user's leave balances (for employee view)
$userLeaveBalances = [];
if ($user['employee_id']) {
    $userLeaveBalances = $db->fetchAll("
        SELECT lb.*, lp.policy_name, lp.leave_type, lp.accrual_rate, lp.max_balance
        FROM leave_balances lb
        JOIN leave_policies lp ON lb.policy_id = lp.id
        WHERE lb.employee_id = ?
    ", [$user['employee_id']]);
}

// Get current user's leave requests (for employee view)
$userLeaveRequests = [];
if ($user['employee_id']) {
    $userLeaveRequests = $db->fetchAll("
        SELECT lr.*, lp.policy_name, lp.leave_type,
               DATEDIFF(lr.end_date, lr.start_date) + 1 as days_requested
        FROM leave_requests lr
        JOIN leave_policies lp ON lr.policy_id = lp.id
        WHERE lr.employee_id = ?
        ORDER BY lr.created_at DESC
        LIMIT 10
    ", [$user['employee_id']]);
}

// Check for and display session messages (e.g., from approve/reject actions)
$message = $_SESSION['message'] ?? null;
if ($message) {
    unset($_SESSION['message']); // Clear the message after displaying
}

// The $sidebarCollapsed variable is assumed to be available from the main application router (e.g., app.php).
// If not, you might need to initialize it here, e.g., $sidebarCollapsed = false;
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Leave Administration</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Leave Administration</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                Manage leave policies, monitor balances, approve escalated requests, and generate leave
                                reports
                            </p>
                        </div>

                        <?php if ($message): ?>
                            <div
                                class="p-3 rounded-md <?php echo $message['type'] === 'success' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                <?php echo htmlspecialchars($message['text']); ?>
                            </div>
                        <?php endif; ?>

                        <!-- Employee Leave Management (for regular employees) -->
                        <?php if (in_array($user['role'], ['Hospital Employee', 'Department Head'])): ?>
                            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                <!-- My Leave Balances -->
                                <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">My Leave Balances
                                    </h3>
                                    <div class="space-y-3">
                                        <?php foreach ($userLeaveBalances as $balance): ?>
                                            <div
                                                class="flex justify-between items-center p-3 bg-[hsl(var(--secondary))] rounded-md">
                                                <div>
                                                    <p class="font-medium">
                                                        <?php echo htmlspecialchars($balance['policy_name']); ?></p>
                                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($balance['leave_type']); ?></p>
                                                </div>
                                                <div class="text-right">
                                                    <p class="font-bold">
                                                        <?php echo number_format($balance['available_days'], 1); ?> days</p>
                                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Used:
                                                        <?php echo number_format($balance['used_days'], 1); ?> days</p>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <!-- Request Leave -->
                                <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Request Leave</h3>
                                    <form method="POST">
                                        <div class="space-y-4">
                                            <div>
                                                <label
                                                    class="block text-sm font-medium text-[hsl(var(--foreground))] mb-1">Leave
                                                    Type</label>
                                                <select name="policy_id"
                                                    class="w-full p-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))]"
                                                    required>
                                                    <option value="">Select Leave Type</option>
                                                    <?php foreach ($userLeaveBalances as $balance): ?>
                                                        <option value="<?php echo $balance['policy_id']; ?>">
                                                            <?php echo htmlspecialchars($balance['policy_name']); ?> (Available:
                                                            <?php echo number_format($balance['available_days'], 1); ?> days)
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                                <div>
                                                    <label
                                                        class="block text-sm font-medium text-[hsl(var(--foreground))] mb-1">Start
                                                        Date</label>
                                                    <input type="date" name="start_date"
                                                        class="w-full p-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))]"
                                                        required>
                                                </div>
                                                <div>
                                                    <label
                                                        class="block text-sm font-medium text-[hsl(var(--foreground))] mb-1">End
                                                        Date</label>
                                                    <input type="date" name="end_date"
                                                        class="w-full p-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))]"
                                                        required>
                                                </div>
                                            </div>
                                            <div>
                                                <label
                                                    class="block text-sm font-medium text-[hsl(var(--foreground))] mb-1">Notes
                                                    (Optional)</label>
                                                <textarea name="notes" rows="3"
                                                    class="w-full p-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))]"></textarea>
                                            </div>
                                            <button type="submit" name="submit_leave_request"
                                                class="w-full bg-blue-600 text-white py-2 px-4 rounded-md hover:bg-blue-700 transition-colors">
                                                Submit Leave Request
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <!-- My Leave Requests -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">My Leave Requests</h3>
                                </div>
                                <div class="overflow-x-auto">
                                    <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                        <thead class="bg-[hsl(var(--secondary))]">
                                            <tr>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Leave Type</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Period</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Days</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Status</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Date Submitted</th>
                                            </tr>
                                        </thead>
                                        <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                            <?php foreach ($userLeaveRequests as $request): ?>
                                                <tr class="hover:bg-[hsl(var(--muted))]">
                                                    <td
                                                        class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($request['policy_name']); ?>
                                                    </td>
                                                    <td
                                                        class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                        <?php echo date('M d', strtotime($request['start_date'])); ?> -
                                                        <?php echo date('M d, Y', strtotime($request['end_date'])); ?>
                                                    </td>
                                                    <td
                                                        class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                        <?php echo $request['days_requested']; ?>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <?php
                                                        $statusClass = match ($request['status']) {
                                                            'Pending' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                            'Approved' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                            'Rejected' => 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400',
                                                            'Cancelled' => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400',
                                                            default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                                        };
                                                        ?>
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                            <?php echo htmlspecialchars($request['status']); ?>
                                                        </span>
                                                    </td>
                                                    <td
                                                        class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                        <?php echo date('M d, Y', strtotime($request['created_at'])); ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Admin Functions (for HR Manager and Department Head) -->
                        <?php if (in_array($user['role'], ['HR Manager', 'Department Head'])): ?>
                            <!-- Escalated Requests -->
                            <?php if (!empty($escalatedRequests)): ?>
                                <div
                                    class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                    <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                        <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Escalated Requests
                                            (Pending > 3 days)</h3>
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
                                                        Leave Type</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Period</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Days Pending</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                                <?php foreach ($escalatedRequests as $request): ?>
                                                    <tr class="hover:bg-[hsl(var(--muted))]">
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($request['employee_name']); ?>
                                                        </td>
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($request['department_name']); ?>
                                                        </td>
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($request['policy_name']); ?>
                                                        </td>
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                            <?php echo date('M d', strtotime($request['start_date'])); ?> -
                                                            <?php echo date('M d, Y', strtotime($request['end_date'])); ?>
                                                        </td>
                                                        <td class="px-6 py-4 whitespace-nowrap">
                                                            <span
                                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400">
                                                                <?php echo $request['days_pending']; ?> days
                                                            </span>
                                                        </td>
                                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                            <div class="flex space-x-2">
                                                                <form method="POST" class="inline">
                                                                    <input type="hidden" name="action" value="approve">
                                                                    <input type="hidden" name="request_id"
                                                                        value="<?php echo $request['id']; ?>">
                                                                    <button type="submit"
                                                                        class="text-green-600 hover:text-green-900 dark:text-green-400 dark:hover:text-green-300">
                                                                        Approve
                                                                    </button>
                                                                </form>
                                                                <form method="POST" class="inline">
                                                                    <input type="hidden" name="action" value="reject">
                                                                    <input type="hidden" name="request_id"
                                                                        value="<?php echo $request['id']; ?>">
                                                                    <button type="submit"
                                                                        class="text-red-600 hover:text-red-900 dark:text-red-400 dark:hover:text-red-300">
                                                                        Reject
                                                                    </button>
                                                                </form>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <!-- Recent Leave Requests -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Recent Leave Requests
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
                                                    Leave Type</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Period</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Days</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Status</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                            <?php foreach ($leaveRequests as $request): ?>
                                                <tr class="hover:bg-[hsl(var(--muted))]">
                                                    <td
                                                        class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($request['employee_name']); ?>
                                                    </td>
                                                    <td
                                                        class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($request['department_name']); ?>
                                                    </td>
                                                    <td
                                                        class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($request['policy_name']); ?>
                                                    </td>
                                                    <td
                                                        class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                        <?php echo date('M d', strtotime($request['start_date'])); ?> -
                                                        <?php echo date('M d, Y', strtotime($request['end_date'])); ?>
                                                    </td>
                                                    <td
                                                        class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                        <?php echo $request['days_requested']; ?>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <?php
                                                        $statusClass = match ($request['status']) {
                                                            'Pending' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                            'Approved' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                            'Rejected' => 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400',
                                                            'Cancelled' => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400',
                                                            default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                                        };
                                                        ?>
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                            <?php echo htmlspecialchars($request['status']); ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                        <?php if ($request['status'] === 'Pending'): ?>
                                                            <div class="flex space-x-2">
                                                                <form method="POST" class="inline">
                                                                    <input type="hidden" name="action" value="approve">
                                                                    <input type="hidden" name="request_id"
                                                                        value="<?php echo $request['id']; ?>">
                                                                    <button type="submit"
                                                                        class="text-green-600 hover:text-green-900 dark:text-green-400 dark:hover:text-green-300">
                                                                        Approve
                                                                    </button>
                                                                </form>
                                                                <form method="POST" class="inline">
                                                                    <input type="hidden" name="action" value="reject">
                                                                    <input type="hidden" name="request_id"
                                                                        value="<?php echo $request['id']; ?>">
                                                                    <button type="submit"
                                                                        class="text-red-600 hover:text-red-900 dark:text-red-400 dark:hover:text-red-300">
                                                                    </button>
                                                                </form>
                                                            </div>
                                                        <?php else: ?>
                                                            <span class="text-sm text-[hsl(var(--muted-foreground))]">No action
                                                                needed</span>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- Leave Policies Management -->
                            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                <!-- Leave Policies List -->
                                <div
                                    class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                    <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                        <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Leave Policies</h3>
                                    </div>
                                    <div class="overflow-x-auto">
                                        <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                            <thead class="bg-[hsl(var(--secondary))]">
                                                <tr>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Policy Name</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Leave Type</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Accrual Rate</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Max Balance</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Employees</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                                <?php foreach ($leavePolicies as $policy): ?>
                                                    <tr class="hover:bg-[hsl(var(--muted))]">
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($policy['policy_name']); ?>
                                                        </td>
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($policy['leave_type']); ?>
                                                        </td>
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                            <?php echo $policy['accrual_rate']; ?> days/month
                                                        </td>
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                            <?php echo $policy['max_balance']; ?> days
                                                        </td>
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                            <?php echo $policy['employee_count']; ?>
                                                        </td>
                                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                            <div class="flex space-x-2">
                                                                <button
                                                                    onclick="editPolicy(<?php echo $policy['id']; ?>, '<?php echo htmlspecialchars($policy['policy_name']); ?>', '<?php echo htmlspecialchars($policy['leave_type']); ?>', <?php echo $policy['accrual_rate']; ?>, <?php echo $policy['max_balance']; ?>)"
                                                                    class="text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300">
                                                                    Edit
                                                                </button>
                                                                <button onclick="viewPolicy(<?php echo $policy['id']; ?>)"
                                                                    class="text-green-600 hover:text-green-900 dark:text-green-400 dark:hover:text-green-300">
                                                                    View
                                                                </button>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <!-- Create/Edit Policy Form -->
                                <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4"
                                        id="policyFormTitle">Create New Leave Policy</h3>
                                    <form method="POST" id="policyForm">
                                        <input type="hidden" name="policy_id" id="policy_id" value="">
                                        <div class="space-y-4">
                                            <div>
                                                <label
                                                    class="block text-sm font-medium text-[hsl(var(--foreground))] mb-1">Policy
                                                    Name</label>
                                                <input type="text" name="policy_name" id="policy_name"
                                                    class="w-full p-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))]"
                                                    required>
                                            </div>
                                            <div>
                                                <label
                                                    class="block text-sm font-medium text-[hsl(var(--foreground))] mb-1">Leave
                                                    Type</label>
                                                <select name="leave_type" id="leave_type"
                                                    class="w-full p-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))]"
                                                    required>
                                                    <option value="">Select Leave Type</option>
                                                    <option value="Vacation">Vacation</option>
                                                    <option value="Sick">Sick</option>
                                                    <option value="Emergency">Emergency</option>
                                                    <option value="Maternity">Maternity</option>
                                                    <option value="Paternity">Paternity</option>
                                                    <option value="Other">Other</option>
                                                </select>
                                            </div>
                                            <div>
                                                <label
                                                    class="block text-sm font-medium text-[hsl(var(--foreground))] mb-1">Accrual
                                                    Rate (days/month)</label>
                                                <input type="number" name="accrual_rate" id="accrual_rate" step="0.25"
                                                    min="0" max="10"
                                                    class="w-full p-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))]"
                                                    required>
                                            </div>
                                            <div>
                                                <label
                                                    class="block text-sm font-medium text-[hsl(var(--foreground))] mb-1">Maximum
                                                    Balance (days)</label>
                                                <input type="number" name="max_balance" id="max_balance" step="0.5" min="0"
                                                    max="365"
                                                    class="w-full p-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))]"
                                                    required>
                                            </div>
                                            <div class="flex space-x-2">
                                                <button type="submit" name="create_policy" id="createPolicyBtn"
                                                    class="bg-blue-600 text-white py-2 px-4 rounded-md hover:bg-blue-700 transition-colors">
                                                    Create Policy
                                                </button>
                                                <button type="submit" name="update_policy" id="updatePolicyBtn"
                                                    class="bg-green-600 text-white py-2 px-4 rounded-md hover:bg-green-700 transition-colors hidden">
                                                    Update Policy
                                                </button>
                                                <button type="button" id="cancelEditBtn"
                                                    class="bg-gray-600 text-white py-2 px-4 rounded-md hover:bg-gray-700 transition-colors hidden"
                                                    onclick="resetPolicyForm()">
                                                    Cancel
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <!-- Leave Balances Management -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Leave Balances
                                        Management</h3>
                                </div>
                                <div class="p-4">
                                    <form method="POST" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
                                        <div>
                                            <label
                                                class="block text-sm font-medium text-[hsl(var(--foreground))] mb-1">Employee</label>
                                            <select name="employee_id"
                                                class="w-full p-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))]"
                                                required>
                                                <option value="">Select Employee</option>
                                                <?php foreach ($employees as $employee): ?>
                                                    <option value="<?php echo $employee['id']; ?>">
                                                        <?php echo htmlspecialchars($employee['employee_name']); ?>
                                                        (<?php echo htmlspecialchars($employee['employee_number']); ?>)
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div>
                                            <label
                                                class="block text-sm font-medium text-[hsl(var(--foreground))] mb-1">Leave
                                                Policy</label>
                                            <select name="policy_id"
                                                class="w-full p-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))]"
                                                required>
                                                <option value="">Select Policy</option>
                                                <?php foreach ($leavePolicies as $policy): ?>
                                                    <option value="<?php echo $policy['id']; ?>">
                                                        <?php echo htmlspecialchars($policy['policy_name']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div>
                                            <label
                                                class="block text-sm font-medium text-[hsl(var(--foreground))] mb-1">Adjustment
                                                Type</label>
                                            <select name="adjustment_type"
                                                class="w-full p-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))]"
                                                required>
                                                <option value="">Select Type</option>
                                                <option value="add">Add Days</option>
                                                <option value="deduct">Deduct Days</option>
                                                <option value="set">Set Balance</option>
                                            </select>
                                        </div>
                                        <div>
                                            <label
                                                class="block text-sm font-medium text-[hsl(var(--foreground))] mb-1">Days</label>
                                            <input type="number" name="days" step="0.5" min="0"
                                                class="w-full p-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))]"
                                                required>
                                        </div>
                                        <div class="md:col-span-2 lg:col-span-4">
                                            <button type="submit" name="adjust_balance"
                                                class="bg-blue-600 text-white py-2 px-4 rounded-md hover:bg-blue-700 transition-colors">
                                                Adjust Leave Balance
                                            </button>
                                        </div>
                                    </form>

                                    <!-- Leave Balances Summary -->
                                    <div class="overflow-x-auto">
                                        <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                            <thead class="bg-[hsl(var(--secondary))]">
                                                <tr>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Policy</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Leave Type</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Employees</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Total Available</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Total Used</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Avg Available</th>
                                                </tr>
                                            </thead>
                                            <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                                <?php foreach ($leaveBalances as $balance): ?>
                                                    <tr class="hover:bg-[hsl(var(--muted))]">
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($balance['policy_name']); ?>
                                                        </td>
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($balance['leave_type']); ?>
                                                        </td>
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                            <?php echo $balance['employee_count']; ?>
                                                        </td>
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                            <?php echo number_format($balance['total_available'], 1); ?> days
                                                        </td>
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                            <?php echo number_format($balance['total_used'], 1); ?> days
                                                        </td>
                                                        <td
                                                            class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                            <?php echo number_format($balance['avg_available'], 1); ?> days
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </section>
                </main>
            </div>
        </div>
    </div>

    <script src="/HR4_COMPEN&INTELLI/shared/scripts.js"></script>
    <script>
        // Policy management functions
        function editPolicy(policyId, policyName, leaveType, accrualRate, maxBalance) {
            document.getElementById('policyFormTitle').textContent = 'Edit Leave Policy';
            document.getElementById('policy_id').value = policyId;
            document.getElementById('policy_name').value = policyName;
            document.getElementById('leave_type').value = leaveType;
            document.getElementById('accrual_rate').value = accrualRate;
            document.getElementById('max_balance').value = maxBalance;

            document.getElementById('createPolicyBtn').classList.add('hidden');
            document.getElementById('updatePolicyBtn').classList.remove('hidden');
            document.getElementById('cancelEditBtn').classList.remove('hidden');

            // Scroll to form
            document.getElementById('policyForm').scrollIntoView({ behavior: 'smooth' });
        }

        function resetPolicyForm() {
            document.getElementById('policyFormTitle').textContent = 'Create New Leave Policy';
            document.getElementById('policyForm').reset();
            document.getElementById('policy_id').value = '';

            document.getElementById('createPolicyBtn').classList.remove('hidden');
            document.getElementById('updatePolicyBtn').classList.add('hidden');
            document.getElementById('cancelEditBtn').classList.add('hidden');
        }

        function viewPolicy(policyId) {
            // In a real application, this would fetch and display policy details
            alert('View policy details functionality for ID: ' + policyId + ' needs to be implemented.');
        }

        // Form validation
        document.addEventListener('DOMContentLoaded', function () {
            const forms = document.querySelectorAll('form');
            forms.forEach(form => {
                form.addEventListener('submit', function (e) {
                    const requiredFields = form.querySelectorAll('[required]');
                    let valid = true;

                    requiredFields.forEach(field => {
                        if (!field.value.trim()) {
                            valid = false;
                            field.classList.add('border-red-500');
                        } else {
                            field.classList.remove('border-red-500');
                        }
                    });

                    if (!valid) {
                        e.preventDefault();
                        alert('Please fill all required fields.');
                    }
                });
            });

            // Date validation for leave requests
            const startDateInput = document.querySelector('input[name="start_date"]');
            const endDateInput = document.querySelector('input[name="end_date"]');

            if (startDateInput && endDateInput) {
                startDateInput.addEventListener('change', function () {
                    if (endDateInput.value && new Date(this.value) > new Date(endDateInput.value)) {
                        alert('Start date cannot be after end date.');
                        this.value = '';
                    }
                });

                endDateInput.addEventListener('change', function () {
                    if (startDateInput.value && new Date(this.value) < new Date(startDateInput.value)) {
                        alert('End date cannot be before start date.');
                        this.value = '';
                    }
                });
            }

            // Auto-calculate days when dates change
            function calculateDays() {
                if (startDateInput && endDateInput && startDateInput.value && endDateInput.value) {
                    const start = new Date(startDateInput.value);
                    const end = new Date(endDateInput.value);
                    const diffTime = Math.abs(end - start);
                    const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24)) + 1;

                    // Show calculated days to user
                    const daysDisplay = document.getElementById('daysDisplay');
                    if (!daysDisplay) {
                        const daysDiv = document.createElement('div');
                        daysDiv.id = 'daysDisplay';
                        daysDiv.className = 'mt-2 p-2 bg-blue-100 text-blue-800 rounded-md text-sm';
                        endDateInput.parentNode.appendChild(daysDiv);
                    }
                    document.getElementById('daysDisplay').textContent = 'Total days requested: ' + diffDays;
                }
            }

            if (startDateInput && endDateInput) {
                startDateInput.addEventListener('change', calculateDays);
                endDateInput.addEventListener('change', calculateDays);
            }
        });

        // Quick action buttons for admin
        function approveAllPending() {
            if (confirm('Are you sure you want to approve all pending leave requests?')) {
                const pendingForms = document.querySelectorAll('form[action*="approve"]');
                pendingForms.forEach(form => {
                    form.submit();
                });
            }
        }

        function rejectAllPending() {
            if (confirm('Are you sure you want to reject all pending leave requests?')) {
                const pendingForms = document.querySelectorAll('form[action*="reject"]');
                pendingForms.forEach(form => {
                    form.submit();
                });
            }
        }

        // Search functionality for tables
        function searchTable(tableId, searchTerm) {
            const table = document.getElementById(tableId);
            const rows = table.getElementsByTagName('tr');

            for (let i = 1; i < rows.length; i++) {
                const cells = rows[i].getElementsByTagName('td');
                let found = false;

                for (let j = 0; j < cells.length; j++) {
                    const cellText = cells[j].textContent || cells[j].innerText;
                    if (cellText.toLowerCase().indexOf(searchTerm.toLowerCase()) > -1) {
                        found = true;
                        break;
                    }
                }

                rows[i].style.display = found ? '' : 'none';
            }
        }

        // Add search functionality to tables
        document.addEventListener('DOMContentLoaded', function () {
            const tables = document.querySelectorAll('table');
            tables.forEach(table => {
                const tableId = table.id || 'table_' + Math.random().toString(36).substr(2, 9);
                table.id = tableId;

                // Create search input
                const searchDiv = document.createElement('div');
                searchDiv.className = 'p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]';
                searchDiv.innerHTML = `
                    <input type="text" 
                           placeholder="Search..." 
                           class="w-full p-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))]"
                           onkeyup="searchTable('${tableId}', this.value)">
                `;

                table.parentNode.insertBefore(searchDiv, table);
            });
        });
    </script>
</body>

</html>