<?php
// Benefits Coordinator - Enrollment Center
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';
include_once __DIR__ . '/../../shared/table_helper.php';

$activeId = 'enrollment';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper and table helper
$db = new DatabaseHelper();
$tableHelper = new TableHelper($db);

// Handle form submissions
if ($_POST) {
    $action = $_POST['action'] ?? '';

    if ($action === 'enroll_employee') {
        $employeeId = $_POST['employee_id'] ?? '';
        $planId = $_POST['plan_id'] ?? '';
        $enrollmentDate = $_POST['enrollment_date'] ?? date('Y-m-d');

        if ($employeeId && $planId) {
            // Check if employee already has an active enrollment
            $existingEnrollment = $db->fetchOne("
                SELECT id FROM benefit_enrollments 
                WHERE employee_id = ? AND status = 'Active'
            ", [$employeeId]);

            if (!$existingEnrollment) {
                $db->query("
                    INSERT INTO benefit_enrollments (employee_id, plan_id, enrollment_date, status) 
                    VALUES (?, ?, ?, 'Active')
                ", [$employeeId, $planId, $enrollmentDate]);
            }
        }
    } elseif ($action === 'update_enrollment') {
        $enrollmentId = $_POST['enrollment_id'] ?? '';
        $planId = $_POST['plan_id'] ?? '';
        $status = $_POST['status'] ?? '';

        if ($enrollmentId && $planId && $status) {
            $db->query("
                UPDATE benefit_enrollments 
                SET plan_id = ?, status = ?, updated_at = NOW()
                WHERE id = ?
            ", [$planId, $status, $enrollmentId]);
        }
    } elseif ($action === 'add_dependent') {
        $enrollmentId = $_POST['enrollment_id'] ?? '';
        $dependentName = $_POST['dependent_name'] ?? '';
        $relationship = $_POST['relationship'] ?? '';
        $birthDate = $_POST['birth_date'] ?? '';

        if ($enrollmentId && $dependentName && $relationship) {
            $db->query("
                INSERT INTO benefit_dependents (enrollment_id, dependent_name, relationship, birth_date) 
                VALUES (?, ?, ?, ?)
            ", [$enrollmentId, $dependentName, $relationship, $birthDate]);
        }
    } elseif ($action === 'remove_dependent') {
        $dependentId = $_POST['dependent_id'] ?? '';
        if ($dependentId) {
            $db->query("DELETE FROM benefit_dependents WHERE id = ?", [$dependentId]);
        }
    }
}

// Get all active enrollments with employee and plan details
$enrollments = $db->fetchAll("
    SELECT be.*, e.employee_number, CONCAT(e.first_name, ' ', e.last_name) as employee_name,
           e.department_id, d.department_name, hp.plan_name, p.provider_name,
           COUNT(bd.id) as dependent_count
    FROM benefit_enrollments be
    JOIN employees e ON be.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    JOIN hmo_plans hp ON be.plan_id = hp.id
    JOIN providers p ON hp.provider_id = p.id
    LEFT JOIN benefit_dependents bd ON be.id = bd.enrollment_id
    GROUP BY be.id
    ORDER BY be.enrollment_date DESC
");

// Get all employees for enrollment
$employees = $db->fetchAll("
    SELECT e.*, d.department_name
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.id
    WHERE e.status = 'Active'
    ORDER BY e.first_name, e.last_name
");

// Get all HMO plans
$hmoPlans = $db->fetchAll("
    SELECT hp.*, p.provider_name
    FROM hmo_plans hp
    JOIN providers p ON hp.provider_id = p.id
    ORDER BY hp.plan_name
");

// Get enrollment statistics
$totalEnrollments = $db->fetchOne("SELECT COUNT(*) as count FROM benefit_enrollments WHERE status = 'Active'")['count'] ?? 0;
$totalEmployees = $db->fetchOne("SELECT COUNT(*) as count FROM employees WHERE status = 'Active'")['count'] ?? 0;
$enrollmentRate = $totalEmployees > 0 ? round(($totalEnrollments / $totalEmployees) * 100, 1) : 0;
$totalDependents = $db->fetchOne("SELECT COUNT(*) as count FROM benefit_dependents")['count'] ?? 0;

// Get enrollment by department
$enrollmentByDepartment = $db->fetchAll("
    SELECT d.department_name,
           COUNT(DISTINCT e.id) as total_employees,
           COUNT(DISTINCT be.employee_id) as enrolled_employees,
           ROUND((COUNT(DISTINCT be.employee_id) / COUNT(DISTINCT e.id)) * 100, 1) as enrollment_rate
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id AND e.status = 'Active'
    LEFT JOIN benefit_enrollments be ON e.id = be.employee_id AND be.status = 'Active'
    GROUP BY d.id, d.department_name
    HAVING total_employees > 0
    ORDER BY enrollment_rate DESC
");

// Get recent enrollments (last 30 days)
$recentEnrollments = $db->fetchAll("
    SELECT be.*, e.employee_number, CONCAT(e.first_name, ' ', e.last_name) as employee_name,
           hp.plan_name, p.provider_name
    FROM benefit_enrollments be
    JOIN employees e ON be.employee_id = e.id
    JOIN hmo_plans hp ON be.plan_id = hp.id
    JOIN providers p ON hp.provider_id = p.id
    WHERE be.enrollment_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    ORDER BY be.enrollment_date DESC
    LIMIT 10
");

// Get additional analytics
$enrollmentTrends = $db->fetchAll("
    SELECT DATE_FORMAT(be.enrollment_date, '%Y-%m') as month,
           COUNT(*) as enrollment_count,
           COUNT(DISTINCT be.employee_id) as unique_employees
    FROM benefit_enrollments be
    WHERE be.enrollment_date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(be.enrollment_date, '%Y-%m')
    ORDER BY month DESC
");

$planPopularity = $db->fetchAll("
    SELECT hp.plan_name, p.provider_name,
           COUNT(be.id) as enrollment_count,
           ROUND((COUNT(be.id) * 100.0 / (SELECT COUNT(*) FROM benefit_enrollments WHERE status = 'Active')), 2) as percentage
    FROM hmo_plans hp
    JOIN providers p ON hp.provider_id = p.id
    LEFT JOIN benefit_enrollments be ON hp.id = be.plan_id AND be.status = 'Active'
    GROUP BY hp.id, hp.plan_name, p.provider_name
    ORDER BY enrollment_count DESC
    LIMIT 10
");

$enrollmentByPlan = $db->fetchAll("
    SELECT hp.plan_name, p.provider_name,
           COUNT(be.id) as total_enrollments,
           COUNT(CASE WHEN be.status = 'Active' THEN 1 END) as active_enrollments,
           COUNT(CASE WHEN be.status = 'Inactive' THEN 1 END) as inactive_enrollments,
           AVG(hp.premium_amount) as avg_premium
    FROM hmo_plans hp
    JOIN providers p ON hp.provider_id = p.id
    LEFT JOIN benefit_enrollments be ON hp.id = be.plan_id
    GROUP BY hp.id, hp.plan_name, p.provider_name
    ORDER BY total_enrollments DESC
");

$enrollmentStatusSummary = $db->fetchAll("
    SELECT status,
           COUNT(*) as count,
           ROUND((COUNT(*) * 100.0 / (SELECT COUNT(*) FROM benefit_enrollments)), 2) as percentage
    FROM benefit_enrollments
    GROUP BY status
    ORDER BY count DESC
");

$dependentAnalysis = $db->fetchAll("
    SELECT be.id, e.employee_number, CONCAT(e.first_name, ' ', e.last_name) as employee_name,
           hp.plan_name, p.provider_name,
           COUNT(bd.id) as dependent_count,
           GROUP_CONCAT(CONCAT(bd.dependent_name, ' (', bd.relationship, ')') SEPARATOR ', ') as dependents
    FROM benefit_enrollments be
    JOIN employees e ON be.employee_id = e.id
    JOIN hmo_plans hp ON be.plan_id = hp.id
    JOIN providers p ON hp.provider_id = p.id
    LEFT JOIN benefit_dependents bd ON be.id = bd.enrollment_id
    WHERE be.status = 'Active'
    GROUP BY be.id
    HAVING dependent_count > 0
    ORDER BY dependent_count DESC
    LIMIT 15
");

$enrollmentEligibility = $db->fetchAll("
    SELECT e.id, e.employee_number, CONCAT(e.first_name, ' ', e.last_name) as employee_name,
           d.department_name, e.hire_date,
           CASE 
               WHEN be.id IS NULL THEN 'Not Enrolled'
               ELSE 'Enrolled'
           END as enrollment_status,
           hp.plan_name, p.provider_name
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN benefit_enrollments be ON e.id = be.employee_id AND be.status = 'Active'
    LEFT JOIN hmo_plans hp ON be.plan_id = hp.id
    LEFT JOIN providers p ON hp.provider_id = p.id
    WHERE e.status = 'Active'
    ORDER BY e.first_name, e.last_name
");

$monthlyEnrollmentActivity = $db->fetchAll("
    SELECT DATE_FORMAT(be.enrollment_date, '%Y-%m') as month,
           COUNT(*) as new_enrollments,
           COUNT(CASE WHEN be.status = 'Active' THEN 1 END) as active_enrollments,
           COUNT(CASE WHEN be.status = 'Inactive' THEN 1 END) as inactive_enrollments
    FROM benefit_enrollments be
    WHERE be.enrollment_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(be.enrollment_date, '%Y-%m')
    ORDER BY month DESC
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Enrollment Center</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Enrollment Center</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">Handle open enrollment, mid-year
                                changes, and HR approvals</p>
                        </div>

                        <!-- Statistics Cards -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total
                                            Enrollments</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $totalEnrollments; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-blue-600 dark:text-blue-400" fill="none"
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
                                        class="h-12 w-12 rounded-full bg-green-100 dark:bg-green-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-green-600 dark:text-green-400" fill="none"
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total
                                            Dependents</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $totalDependents; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-purple-100 dark:bg-purple-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-purple-600 dark:text-purple-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Available
                                            Plans</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo count($hmoPlans); ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-orange-100 dark:bg-orange-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-orange-600 dark:text-orange-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Enrollment by Department Chart -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Enrollment Rate by
                                Department</h3>
                            <div class="h-64">
                                <canvas id="enrollmentChart"></canvas>
                            </div>
                        </div>

                        <!-- Quick Actions -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Enroll Employee -->
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Enroll Employee
                                </h3>
                                <form method="POST" class="space-y-4">
                                    <input type="hidden" name="action" value="enroll_employee">

                                    <div>
                                        <label
                                            class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Employee</label>
                                        <select name="employee_id" required
                                            class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                            <option value="">Select Employee</option>
                                            <?php foreach ($employees as $employee): ?>
                                                <option value="<?php echo $employee['id']; ?>">
                                                    <?php echo htmlspecialchars($employee['first_name'] . ' ' . $employee['last_name'] . ' (' . $employee['employee_number'] . ')'); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div>
                                        <label
                                            class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Benefit
                                            Plan</label>
                                        <select name="plan_id" required
                                            class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                            <option value="">Select Plan</option>
                                            <?php foreach ($hmoPlans as $plan): ?>
                                                <option value="<?php echo $plan['id']; ?>">
                                                    <?php echo htmlspecialchars($plan['plan_name'] . ' - ' . $plan['provider_name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div>
                                        <label
                                            class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Enrollment
                                            Date</label>
                                        <input type="date" name="enrollment_date" value="<?php echo date('Y-m-d'); ?>"
                                            class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                    </div>

                                    <button type="submit"
                                        class="w-full bg-[hsl(var(--primary))] text-[hsl(var(--primary-foreground))] h-10 px-4 rounded-md text-sm font-medium hover:bg-[hsl(var(--primary))]/90 transition-colors">
                                        Enroll Employee
                                    </button>
                                </form>
                            </div>

                            <!-- Recent Enrollments -->
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Recent Enrollments
                                </h3>
                                <div class="space-y-3 max-h-64 overflow-y-auto">
                                    <?php if (empty($recentEnrollments)): ?>
                                        <div class="text-center py-4 text-[hsl(var(--muted-foreground))]">
                                            No recent enrollments
                                        </div>
                                    <?php else: ?>
                                        <?php foreach ($recentEnrollments as $enrollment): ?>
                                            <div
                                                class="flex items-center justify-between p-3 bg-[hsl(var(--secondary))] rounded-md">
                                                <div>
                                                    <div class="font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($enrollment['employee_name']); ?>
                                                    </div>
                                                    <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($enrollment['plan_name']); ?>
                                                    </div>
                                                </div>
                                                <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo date('M j', strtotime($enrollment['enrollment_date'])); ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Active Enrollments -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Active Enrollments</h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Manage employee benefit
                                    enrollments and dependents</p>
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
                                                Enrollment Date</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Dependents</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Status</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($enrollments)): ?>
                                            <tr>
                                                <td colspan="6"
                                                    class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                    <div
                                                        class="text-center py-10 border border-dashed border-[hsl(var(--border))] rounded-md">
                                                        <svg class="mx-auto h-12 w-12 text-[hsl(var(--muted-foreground))]"
                                                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                stroke-width="2"
                                                                d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z">
                                                            </path>
                                                        </svg>
                                                        <h3 class="mt-2 text-sm font-medium text-[hsl(var(--foreground))]">
                                                            No enrollments</h3>
                                                        <p class="mt-1 text-sm text-[hsl(var(--muted-foreground))]">No
                                                            employees are currently enrolled in benefits.</p>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($enrollments as $enrollment): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3">
                                                        <div class="font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($enrollment['employee_name']); ?>
                                                        </div>
                                                        <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($enrollment['employee_number']); ?> •
                                                            <?php echo htmlspecialchars($enrollment['department_name']); ?>
                                                        </div>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <div class="font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($enrollment['plan_name']); ?>
                                                        </div>
                                                        <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($enrollment['provider_name']); ?>
                                                        </div>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                        <?php echo date('M j, Y', strtotime($enrollment['enrollment_date'])); ?>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-800 dark:bg-purple-900/20 dark:text-purple-400">
                                                            <?php echo $enrollment['dependent_count']; ?> dependents
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400">
                                                            <?php echo $enrollment['status']; ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <div class="flex items-center space-x-2">
                                                            <button
                                                                onclick="openEnrollmentDetails(<?php echo htmlspecialchars(json_encode($enrollment)); ?>)"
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
                                                                onclick="openEditEnrollmentModal(<?php echo htmlspecialchars(json_encode($enrollment)); ?>)"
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
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Enrollment Analytics -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Plan Popularity -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Plan Popularity</h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Most popular benefit plans by
                                        enrollment</p>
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
                                                    Percentage</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($planPopularity)): ?>
                                                <tr>
                                                    <td colspan="4"
                                                        class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                        No plan data available
                                                    </td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($planPopularity as $plan): ?>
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
                                                                <?php echo $plan['enrollment_count']; ?> enrollments
                                                            </span>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                            <?php echo $plan['percentage']; ?>%
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- Enrollment Status Summary -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Enrollment Status
                                        Summary</h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Distribution of enrollment
                                        statuses</p>
                                </div>
                                <div class="p-4">
                                    <div class="space-y-4">
                                        <?php if (empty($enrollmentStatusSummary)): ?>
                                            <div class="text-center py-4 text-[hsl(var(--muted-foreground))]">
                                                No status data available
                                            </div>
                                        <?php else: ?>
                                            <?php foreach ($enrollmentStatusSummary as $status): ?>
                                                <div class="flex items-center justify-between">
                                                    <div class="flex items-center space-x-3">
                                                        <div class="h-3 w-3 rounded-full bg-blue-500"></div>
                                                        <span class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($status['status']); ?>
                                                        </span>
                                                    </div>
                                                    <div class="text-right">
                                                        <div class="text-sm font-semibold text-[hsl(var(--foreground))]">
                                                            <?php echo $status['count']; ?> enrollments
                                                        </div>
                                                        <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                            <?php echo $status['percentage']; ?>%
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Enrollment by Plan -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Enrollment by Plan</h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Detailed enrollment statistics by
                                    benefit plan</p>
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
                                                Total</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Active</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Inactive</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Avg Premium</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($enrollmentByPlan)): ?>
                                            <tr>
                                                <td colspan="6"
                                                    class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                    No plan enrollment data available
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($enrollmentByPlan as $plan): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3 font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($plan['plan_name']); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($plan['provider_name']); ?>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-800 dark:bg-purple-900/20 dark:text-purple-400">
                                                            <?php echo $plan['total_enrollments']; ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400">
                                                            <?php echo $plan['active_enrollments']; ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400">
                                                            <?php echo $plan['inactive_enrollments']; ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        ₱<?php echo number_format($plan['avg_premium'] ?? 0, 2); ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Dependent Analysis -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Dependent Analysis</h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Employees with dependents
                                    enrolled in benefits</p>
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
                                                Dependents</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Dependent Details</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($dependentAnalysis)): ?>
                                            <tr>
                                                <td colspan="4"
                                                    class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                    No dependent data available
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($dependentAnalysis as $dependent): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3">
                                                        <div class="font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($dependent['employee_name']); ?>
                                                        </div>
                                                        <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($dependent['employee_number']); ?>
                                                        </div>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <div class="font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($dependent['plan_name']); ?>
                                                        </div>
                                                        <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($dependent['provider_name']); ?>
                                                        </div>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-800 dark:bg-purple-900/20 dark:text-purple-400">
                                                            <?php echo $dependent['dependent_count']; ?> dependents
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))] text-xs">
                                                        <?php echo htmlspecialchars($dependent['dependents']); ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Enrollment Eligibility -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Employee Enrollment
                                    Eligibility</h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Complete list of employees and
                                    their enrollment status</p>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Employee</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Department</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Hire Date</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Status</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Plan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($enrollmentEligibility)): ?>
                                            <tr>
                                                <td colspan="5"
                                                    class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                    No employee data available
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($enrollmentEligibility as $employee): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3">
                                                        <div class="font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($employee['employee_name']); ?>
                                                        </div>
                                                        <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($employee['employee_number']); ?>
                                                        </div>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($employee['department_name']); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                        <?php echo date('M j, Y', strtotime($employee['hire_date'])); ?>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <?php
                                                        $statusColor = $employee['enrollment_status'] === 'Enrolled'
                                                            ? 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400'
                                                            : 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400';
                                                        ?>
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusColor; ?>">
                                                            <?php echo $employee['enrollment_status']; ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                        <?php echo $employee['plan_name'] ? htmlspecialchars($employee['plan_name']) : 'N/A'; ?>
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

    <!-- Enrollment Details Modal -->
    <div id="enrollmentDetailsModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-[hsl(var(--card))] rounded-lg shadow-xl max-w-4xl w-full">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Enrollment Details</h3>
                    <div id="enrollmentDetails" class="space-y-4">
                        <!-- Enrollment details will be populated here -->
                    </div>
                    <div class="flex justify-end space-x-3 mt-6">
                        <button onclick="closeEnrollmentDetailsModal()"
                            class="px-4 py-2 text-sm font-medium text-[hsl(var(--muted-foreground))] hover:text-[hsl(var(--foreground))]">
                            Close
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Enrollment Modal -->
    <div id="editEnrollmentModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-[hsl(var(--card))] rounded-lg shadow-xl max-w-md w-full">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Edit Enrollment</h3>
                    <form method="POST" class="space-y-4">
                        <input type="hidden" name="action" value="update_enrollment">
                        <input type="hidden" name="enrollment_id" id="edit_enrollment_id">

                        <div>
                            <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Benefit
                                Plan</label>
                            <select name="plan_id" id="edit_plan_id" required
                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                <option value="">Select Plan</option>
                                <?php foreach ($hmoPlans as $plan): ?>
                                    <option value="<?php echo $plan['id']; ?>">
                                        <?php echo htmlspecialchars($plan['plan_name'] . ' - ' . $plan['provider_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Status</label>
                            <select name="status" id="edit_status" required
                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                <option value="Active">Active</option>
                                <option value="Inactive">Inactive</option>
                            </select>
                        </div>

                        <div class="flex justify-end space-x-3">
                            <button type="button" onclick="closeEditEnrollmentModal()"
                                class="px-4 py-2 text-sm font-medium text-[hsl(var(--muted-foreground))] hover:text-[hsl(var(--foreground))]">
                                Cancel
                            </button>
                            <button type="submit"
                                class="px-4 py-2 bg-[hsl(var(--primary))] text-[hsl(var(--primary-foreground))] rounded-md text-sm font-medium hover:bg-[hsl(var(--primary))]/90">
                                Update Enrollment
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Enrollment Chart
        const enrollmentData = <?php echo json_encode($enrollmentByDepartment); ?>;
        const enrollmentCtx = document.getElementById('enrollmentChart').getContext('2d');
        new Chart(enrollmentCtx, {
            type: 'bar',
            data: {
                labels: enrollmentData.map(item => item.department_name),
                datasets: [{
                    label: 'Enrollment Rate (%)',
                    data: enrollmentData.map(item => item.enrollment_rate),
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
                        max: 100,
                        ticks: {
                            callback: function (value) {
                                return value + '%';
                            }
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

        function openEnrollmentDetails(enrollment) {
            const details = `
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Employee</label>
                        <p class="text-[hsl(var(--foreground))]">${enrollment.employee_name}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Employee Number</label>
                        <p class="text-[hsl(var(--foreground))]">${enrollment.employee_number}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Department</label>
                        <p class="text-[hsl(var(--foreground))]">${enrollment.department_name}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Plan</label>
                        <p class="text-[hsl(var(--foreground))]">${enrollment.plan_name}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Provider</label>
                        <p class="text-[hsl(var(--foreground))]">${enrollment.provider_name}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Enrollment Date</label>
                        <p class="text-[hsl(var(--foreground))]">${new Date(enrollment.enrollment_date).toLocaleDateString()}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Dependents</label>
                        <p class="text-[hsl(var(--foreground))]">${enrollment.dependent_count} dependents</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Status</label>
                        <p class="text-[hsl(var(--foreground))]">${enrollment.status}</p>
                    </div>
                </div>
            `;
            document.getElementById('enrollmentDetails').innerHTML = details;
            document.getElementById('enrollmentDetailsModal').classList.remove('hidden');
        }

        function closeEnrollmentDetailsModal() {
            document.getElementById('enrollmentDetailsModal').classList.add('hidden');
        }

        function openEditEnrollmentModal(enrollment) {
            document.getElementById('edit_enrollment_id').value = enrollment.id;
            document.getElementById('edit_plan_id').value = enrollment.plan_id;
            document.getElementById('edit_status').value = enrollment.status;
            document.getElementById('editEnrollmentModal').classList.remove('hidden');
        }

        function closeEditEnrollmentModal() {
            document.getElementById('editEnrollmentModal').classList.add('hidden');
        }

        // Close modals when clicking outside
        document.addEventListener('click', function (e) {
            if (e.target.classList.contains('fixed')) {
                closeEnrollmentDetailsModal();
                closeEditEnrollmentModal();
            }
        });
    </script>

    <script src="/HR4_COMPEN&INTELLI/shared/scripts.js"></script>
</body>

</html>