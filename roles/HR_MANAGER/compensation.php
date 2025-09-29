<?php
// HR Manager - Compensation Management
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'compensation';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Handle compensation actions
if ($_POST['action'] ?? false) {
    $action = $_POST['action'];
    $meritId = $_POST['merit_id'] ?? null;
    $approvedAmount = $_POST['approved_amount'] ?? null;

    if ($action === 'approve_merit' && $meritId && $approvedAmount) {
        $db->query(
            "UPDATE merit_increases SET status = 'Approved', approved_amount = ?, approver_id = ? WHERE id = ?",
            [$approvedAmount, $user['id'], $meritId]
        );
        $db->query(
            "INSERT INTO audit_logs (user_id, action_type, table_affected, new_values) VALUES (?, 'UPDATE', 'merit_increases', ?)",
            [$user['id'], json_encode(['status' => 'Approved', 'merit_id' => $meritId, 'approved_amount' => $approvedAmount])]
        );
    } elseif ($action === 'reject_merit' && $meritId) {
        $db->query(
            "UPDATE merit_increases SET status = 'Rejected', approver_id = ? WHERE id = ?",
            [$user['id'], $meritId]
        );
        $db->query(
            "INSERT INTO audit_logs (user_id, action_type, table_affected, new_values) VALUES (?, 'UPDATE', 'merit_increases', ?)",
            [$user['id'], json_encode(['status' => 'Rejected', 'merit_id' => $meritId])]
        );
    }
}

// Get salary grades
$salaryGrades = $db->fetchAll("
    SELECT 
        sg.id,
        sg.grade_level,
        sg.min_salary,
        sg.max_salary,
        COUNT(p.id) as position_count,
        COUNT(e.id) as employee_count
    FROM salary_grades sg
    LEFT JOIN positions p ON sg.id = p.salary_grade_id
    LEFT JOIN employees e ON p.id = e.position_id AND e.status = 'Active'
    GROUP BY sg.id, sg.grade_level, sg.min_salary, sg.max_salary
    ORDER BY sg.grade_level
");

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
        cp.plan_name
    FROM merit_increases mi
    JOIN employees e ON mi.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN positions p ON e.position_id = p.id
    LEFT JOIN compensation_plans cp ON mi.plan_id = cp.id
    ORDER BY mi.created_at DESC
    LIMIT 20
");

// Get compensation plans
$compensationPlans = $db->fetchAll("
    SELECT 
        cp.id,
        cp.plan_name,
        cp.cycle_start,
        cp.cycle_end,
        cp.budget_allocated,
        cp.budget_utilized,
        COUNT(mi.id) as merit_count,
        SUM(mi.approved_amount) as total_approved
    FROM compensation_plans cp
    LEFT JOIN merit_increases mi ON cp.id = mi.plan_id
    GROUP BY cp.id, cp.plan_name, cp.cycle_start, cp.cycle_end, cp.budget_allocated, cp.budget_utilized
    ORDER BY cp.cycle_start DESC
");

// Get compensation statistics
$compensationStats = $db->fetchOne("
    SELECT 
        COUNT(sg.id) as total_grades,
        COUNT(mi.id) as total_merit_requests,
        COUNT(CASE WHEN mi.status = 'Pending' THEN 1 END) as pending_merits,
        COUNT(CASE WHEN mi.status = 'Approved' THEN 1 END) as approved_merits,
        SUM(mi.approved_amount) as total_approved_amount,
        AVG(mi.approved_amount) as avg_merit_amount
    FROM salary_grades sg
    LEFT JOIN merit_increases mi ON 1=1
    WHERE mi.created_at >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)
");

// Get compensation analytics (by department) using latest payroll basic_salary as proxy
$compensationAnalytics = $db->fetchAll("
    SELECT 
        d.department_name,
        COUNT(DISTINCT e.id) as employee_count,
        AVG(lp.basic_salary) as avg_salary,
        MIN(lp.basic_salary) as min_salary,
        MAX(lp.basic_salary) as max_salary,
        COUNT(CASE WHEN lp.basic_salary < sg.min_salary THEN 1 END) as below_min_count,
        COUNT(CASE WHEN lp.basic_salary > sg.max_salary THEN 1 END) as above_max_count
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id
    LEFT JOIN positions p ON e.position_id = p.id
    LEFT JOIN salary_grades sg ON p.salary_grade_id = sg.id
    LEFT JOIN (\n        SELECT pe.employee_id, pe.basic_salary\n        FROM payroll_entries pe\n        JOIN (\n            SELECT employee_id, MAX(id) as max_entry_id\n            FROM payroll_entries\n            GROUP BY employee_id\n        ) pm ON pe.employee_id = pm.employee_id AND pe.id = pm.max_entry_id\n    ) lp ON lp.employee_id = e.id
    WHERE e.status = 'Active'
    GROUP BY d.id, d.department_name
    ORDER BY avg_salary DESC
");

// Get salary distribution by grade using latest payroll basic_salary
$salaryDistribution = $db->fetchAll("
    SELECT 
        sg.grade_level,
        sg.min_salary,
        sg.max_salary,
        COUNT(e.id) as employee_count,
        AVG(lp.basic_salary) as avg_salary,
        COUNT(p.id) as position_count
    FROM salary_grades sg
    LEFT JOIN positions p ON sg.id = p.salary_grade_id
    LEFT JOIN employees e ON p.id = e.position_id AND e.status = 'Active'
    LEFT JOIN (\n        SELECT pe.employee_id, pe.basic_salary\n        FROM payroll_entries pe\n        JOIN (\n            SELECT employee_id, MAX(id) as max_entry_id\n            FROM payroll_entries\n            GROUP BY employee_id\n        ) pm ON pe.employee_id = pm.employee_id AND pe.id = pm.max_entry_id\n    ) lp ON lp.employee_id = e.id
    GROUP BY sg.id, sg.grade_level, sg.min_salary, sg.max_salary
    ORDER BY sg.grade_level
");

// Get compensation trends (use merit_increases recommended/approved per month)
$compensationTrends = $db->fetchAll("
    SELECT 
        DATE_FORMAT(mi.created_at, '%Y-%m') as month,
        COUNT(*) as request_count,
        AVG(mi.recommended_amount) as avg_recommended,
        AVG(mi.approved_amount) as avg_approved
    FROM merit_increases mi
    WHERE mi.created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(mi.created_at, '%Y-%m')
    ORDER BY month DESC, request_count DESC
");

// Get equity analysis using latest payroll basic_salary vs grade range
$equityAnalysis = $db->fetchAll("
    SELECT 
        e.id,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        d.department_name,
        p.position_title,
        lp.basic_salary as current_salary,
        sg.min_salary,
        sg.max_salary,
        CASE 
            WHEN lp.basic_salary IS NULL THEN 'No Payroll'
            WHEN lp.basic_salary < sg.min_salary THEN 'Below Minimum'
            WHEN lp.basic_salary > sg.max_salary THEN 'Above Maximum'
            ELSE 'Within Range'
        END as salary_status,
        CASE 
            WHEN lp.basic_salary IS NULL OR sg.max_salary = sg.min_salary THEN NULL
            ELSE (lp.basic_salary - sg.min_salary) / (sg.max_salary - sg.min_salary) * 100
        END as salary_percentage
    FROM employees e
    JOIN departments d ON e.department_id = d.id
    JOIN positions p ON e.position_id = p.id
    JOIN salary_grades sg ON p.salary_grade_id = sg.id
    LEFT JOIN (\n        SELECT pe.employee_id, pe.basic_salary\n        FROM payroll_entries pe\n        JOIN (\n            SELECT employee_id, MAX(id) as max_entry_id\n            FROM payroll_entries\n            GROUP BY employee_id\n        ) pm ON pe.employee_id = pm.employee_id AND pe.id = pm.max_entry_id\n    ) lp ON lp.employee_id = e.id
    WHERE e.status = 'Active'
    ORDER BY salary_percentage DESC IS NULL, salary_percentage DESC
    LIMIT 20
");

// Get salary adjustments
$salaryAdjustments = $db->fetchAll("
    SELECT 
        sc.id,
        sc.component_type,
        sc.amount,
        sc.effective_date,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        e.employee_number,
        d.department_name
    FROM salary_components sc
    JOIN employees e ON sc.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    WHERE sc.effective_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    ORDER BY sc.effective_date DESC
    LIMIT 20
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Compensation Management</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Compensation Management</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                Maintain salary grades, track adjustments, review compensation plans, and approve
                                increases
                            </p>
                        </div>

                        <!-- Compensation Statistics -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Salary Grades
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $compensationStats['total_grades'] ?? 0; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Pending
                                            Merits</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $compensationStats['pending_merits'] ?? 0; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Approved
                                            Merits</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $compensationStats['approved_merits'] ?? 0; ?>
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
                                            ₱<?php echo number_format($compensationStats['total_approved_amount'] ?? 0, 0); ?>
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

                        <!-- Merit Increases -->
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
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <?php
                                                    $statusClass = match ($merit['status']) {
                                                        'Pending' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400',
                                                        'Approved' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400',
                                                        'Rejected' => 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400',
                                                        default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'
                                                    };
                                                    ?>
                                                    <span
                                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                        <?php echo htmlspecialchars($merit['status']); ?>
                                                    </span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                    <?php if ($merit['status'] === 'Pending'): ?>
                                                        <div class="flex space-x-2">
                                                            <button onclick="approveMerit(<?php echo $merit['id']; ?>)"
                                                                class="text-green-600 hover:text-green-900 dark:text-green-400 dark:hover:text-green-300">
                                                                Approve
                                                            </button>
                                                            <button onclick="rejectMerit(<?php echo $merit['id']; ?>)"
                                                                class="text-red-600 hover:text-red-900 dark:text-red-400 dark:hover:text-red-300">
                                                                Reject
                                                            </button>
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

                        <!-- Salary Grades -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Salary Grades</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Grade Level</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Min Salary</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Max Salary</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Positions</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Employees</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($salaryGrades as $grade): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($grade['grade_level']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($grade['min_salary'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($grade['max_salary'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $grade['position_count']; ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $grade['employee_count']; ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                    <div class="flex space-x-2">
                                                        <button onclick="editGrade(<?php echo $grade['id']; ?>)"
                                                            class="text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300">
                                                            Edit
                                                        </button>
                                                        <button onclick="viewGrade(<?php echo $grade['id']; ?>)"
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

                        <!-- Compensation Plans -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Compensation Plans</h3>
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
                                                Cycle</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Budget Allocated</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Budget Utilized</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Merit Count</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Total Approved</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($compensationPlans as $plan): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($plan['plan_name']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo date('M d, Y', strtotime($plan['cycle_start'])); ?> -
                                                    <?php echo date('M d, Y', strtotime($plan['cycle_end'])); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($plan['budget_allocated'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($plan['budget_utilized'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $plan['merit_count']; ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($plan['total_approved'], 0); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Recent Salary Adjustments -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Recent Salary
                                    Adjustments</h3>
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
                                                Component Type</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Amount</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Effective Date</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($salaryAdjustments as $adjustment): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($adjustment['employee_name']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($adjustment['department_name']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($adjustment['component_type']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($adjustment['amount'], 0); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo date('M d, Y', strtotime($adjustment['effective_date'])); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Compensation Analytics -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Compensation Analytics by Department</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Department</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Employees</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Avg Salary</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Min Salary</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Max Salary</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Below Min</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Above Max</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--card))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($compensationAnalytics as $analytics): ?>
                                            <tr>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($analytics['department_name']) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $analytics['employee_count'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($analytics['avg_salary'], 0) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($analytics['min_salary'], 0) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($analytics['max_salary'], 0) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium 
                                                        <?= $analytics['below_min_count'] > 0 ? 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200' : 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' ?>">
                                                        <?= $analytics['below_min_count'] ?>
                                                    </span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium 
                                                        <?= $analytics['above_max_count'] > 0 ? 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200' : 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' ?>">
                                                        <?= $analytics['above_max_count'] ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Salary Distribution by Grade -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Salary Distribution by Grade</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Grade</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Min Salary</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Max Salary</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Employees</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Avg Salary</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Positions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--card))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($salaryDistribution as $distribution): ?>
                                            <tr>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    Grade <?= $distribution['grade_level'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($distribution['min_salary'], 0) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($distribution['max_salary'], 0) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $distribution['employee_count'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($distribution['avg_salary'], 0) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $distribution['position_count'] ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Equity Analysis -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Equity Analysis</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Employee</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Department</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Position</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Current Salary</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Grade Range</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Status</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">% in Range</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--card))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($equityAnalysis as $equity): ?>
                                            <tr>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($equity['employee_name']) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($equity['department_name']) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($equity['position_title']) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($equity['current_salary'], 0) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    ₱<?= number_format($equity['min_salary'], 0) ?> - ₱<?= number_format($equity['max_salary'], 0) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium 
                                                        <?php 
                                                        switch($equity['salary_status']) {
                                                            case 'Below Minimum': echo 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200'; break;
                                                            case 'Above Maximum': echo 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200'; break;
                                                            default: echo 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200';
                                                        }
                                                        ?>">
                                                        <?= htmlspecialchars($equity['salary_status']) ?>
                                                    </span>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= number_format($equity['salary_percentage'], 1) ?>%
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
        function approveMerit(meritId) {
            const approvedAmount = prompt('Enter approved amount:');
            if (approvedAmount && !isNaN(approvedAmount)) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="approve_merit">
                    <input type="hidden" name="merit_id" value="${meritId}">
                    <input type="hidden" name="approved_amount" value="${approvedAmount}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        function rejectMerit(meritId) {
            if (confirm('Are you sure you want to reject this merit increase?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="reject_merit">
                    <input type="hidden" name="merit_id" value="${meritId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        function editGrade(gradeId) {
            alert('Edit salary grade for ID: ' + gradeId);
        }

        function viewGrade(gradeId) {
            alert('View salary grade details for ID: ' + gradeId);
        }
    </script>
</body>

</html>