<?php
// Department Head - Team Records
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'team';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Get department head's department ID
$deptHead = $db->fetchOne("
    SELECT d.id as department_id, d.department_name
    FROM departments d 
    WHERE d.department_head_id = ?
", [$user['employee_id']]);

if (!$deptHead) {
    // If no department assigned, get first department as fallback
    $deptHead = $db->fetchOne("SELECT id as department_id, department_name FROM departments LIMIT 1");
}

$departmentId = $deptHead['department_id'] ?? 1;

// Get search and filter parameters
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';
$position = $_GET['position'] ?? '';

// Build query conditions
$whereConditions = ["e.department_id = ?"];
$params = [$departmentId];

if ($search) {
    $whereConditions[] = "(e.first_name LIKE ? OR e.last_name LIKE ? OR e.employee_number LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($status) {
    $whereConditions[] = "e.status = ?";
    $params[] = $status;
}

if ($position) {
    $whereConditions[] = "p.id = ?";
    $params[] = $position;
}

$whereClause = implode(' AND ', $whereConditions);

// Get team members with detailed information
$teamMembers = $db->fetchAll("
    SELECT 
        e.id,
        e.employee_number,
        e.first_name,
        e.last_name,
        e.hire_date,
        e.status,
        p.position_title,
        p.job_description,
        sg.grade_level,
        sg.min_salary,
        sg.max_salary,
        ed.birth_date,
        ed.gender,
        ed.civil_status,
        ed.contact_number,
        ed.email,
        ed.employment_type,
        pe.basic_salary,
        pe.net_pay,
        COUNT(lr.id) as leave_requests_count,
        AVG(pr.rating) as avg_rating
    FROM employees e
    LEFT JOIN positions p ON e.position_id = p.id
    LEFT JOIN salary_grades sg ON p.salary_grade_id = sg.id
    LEFT JOIN employee_details ed ON e.id = ed.employee_id
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    LEFT JOIN leave_requests lr ON e.id = lr.employee_id
    LEFT JOIN performance_reviews pr ON e.id = pr.employee_id
    WHERE $whereClause
    GROUP BY e.id, e.employee_number, e.first_name, e.last_name, e.hire_date, e.status, 
             p.position_title, p.job_description, sg.grade_level, sg.min_salary, sg.max_salary,
             ed.birth_date, ed.gender, ed.civil_status, ed.contact_number, ed.email, ed.employment_type,
             pe.basic_salary, pe.net_pay
    ORDER BY e.first_name, e.last_name
", $params);

// Get positions for filter dropdown
$positions = $db->fetchAll("
    SELECT DISTINCT p.id, p.position_title
    FROM positions p
    JOIN employees e ON p.id = e.position_id
    WHERE e.department_id = ?
    ORDER BY p.position_title
", [$departmentId]);

// Get status counts for summary
$statusCounts = $db->fetchOne("
    SELECT 
        COUNT(CASE WHEN e.status = 'Active' THEN 1 END) as active_count,
        COUNT(CASE WHEN e.status = 'Inactive' THEN 1 END) as inactive_count,
        COUNT(CASE WHEN e.status = 'Resigned' THEN 1 END) as resigned_count,
        COUNT(CASE WHEN e.status = 'Terminated' THEN 1 END) as terminated_count,
        COUNT(CASE WHEN e.status = 'Retired' THEN 1 END) as retired_count
    FROM employees e
    WHERE e.department_id = ?
", [$departmentId]);

// Get team demographics
$teamDemographics = $db->fetchOne("
    SELECT 
        COUNT(CASE WHEN ed.gender = 'M' THEN 1 END) as male_count,
        COUNT(CASE WHEN ed.gender = 'F' THEN 1 END) as female_count,
        COUNT(CASE WHEN ed.gender = 'Other' THEN 1 END) as other_count,
        AVG(YEAR(CURDATE()) - YEAR(ed.birth_date)) as avg_age,
        COUNT(CASE WHEN ed.civil_status = 'Single' THEN 1 END) as single_count,
        COUNT(CASE WHEN ed.civil_status = 'Married' THEN 1 END) as married_count,
        COUNT(CASE WHEN ed.civil_status = 'Widowed' THEN 1 END) as widowed_count
    FROM employees e
    JOIN employee_details ed ON e.id = ed.employee_id
    WHERE e.department_id = ? AND e.status = 'Active'
", [$departmentId]);

// Get team tenure analysis
$tenureAnalysis = $db->fetchAll("
    SELECT 
        CASE 
            WHEN DATEDIFF(CURDATE(), e.hire_date) < 365 THEN 'Less than 1 year'
            WHEN DATEDIFF(CURDATE(), e.hire_date) < 1095 THEN '1-3 years'
            WHEN DATEDIFF(CURDATE(), e.hire_date) < 1825 THEN '3-5 years'
            WHEN DATEDIFF(CURDATE(), e.hire_date) < 3650 THEN '5-10 years'
            ELSE 'More than 10 years'
        END as tenure_range,
        COUNT(*) as count
    FROM employees e
    WHERE e.department_id = ? AND e.status = 'Active'
    GROUP BY tenure_range
    ORDER BY MIN(DATEDIFF(CURDATE(), e.hire_date))
", [$departmentId]);

// Get team performance distribution
$performanceDistribution = $db->fetchAll("
    SELECT 
        CASE 
            WHEN AVG(pr.rating) >= 4.5 THEN 'Excellent (4.5-5.0)'
            WHEN AVG(pr.rating) >= 4.0 THEN 'Very Good (4.0-4.4)'
            WHEN AVG(pr.rating) >= 3.5 THEN 'Good (3.5-3.9)'
            WHEN AVG(pr.rating) >= 3.0 THEN 'Satisfactory (3.0-3.4)'
            ELSE 'Needs Improvement (<3.0)'
        END as performance_range,
        COUNT(*) as count
    FROM employees e
    LEFT JOIN performance_reviews pr ON e.id = pr.employee_id
    WHERE e.department_id = ? AND e.status = 'Active'
    GROUP BY e.id, performance_range
    ORDER BY MIN(AVG(pr.rating))
", [$departmentId]);

// Get recent hires (last 6 months)
$recentHires = $db->fetchAll("
    SELECT 
        e.id,
        e.employee_number,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        p.position_title,
        e.hire_date,
        DATEDIFF(CURDATE(), e.hire_date) as days_since_hire
    FROM employees e
    LEFT JOIN positions p ON e.position_id = p.id
    WHERE e.department_id = ? AND e.hire_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    ORDER BY e.hire_date DESC
    LIMIT 5
", [$departmentId]);

// Get team salary analysis
$salaryAnalysis = $db->fetchOne("
    SELECT 
        MIN(pe.basic_salary) as min_salary,
        MAX(pe.basic_salary) as max_salary,
        AVG(pe.basic_salary) as avg_salary,
        SUM(pe.basic_salary) as total_salary,
        COUNT(pe.id) as employees_with_salary
    FROM employees e
    LEFT JOIN payroll_entries pe ON e.id = pe.employee_id
    WHERE e.department_id = ? AND e.status = 'Active'
", [$departmentId]);

// Get team leave summary
$teamLeaveSummary = $db->fetchOne("
    SELECT 
        COUNT(lr.id) as total_leave_requests,
        COUNT(CASE WHEN lr.status = 'Pending' THEN 1 END) as pending_requests,
        COUNT(CASE WHEN lr.status = 'Approved' THEN 1 END) as approved_requests,
        AVG(DATEDIFF(lr.end_date, lr.start_date) + 1) as avg_leave_duration
    FROM employees e
    LEFT JOIN leave_requests lr ON e.id = lr.employee_id
    WHERE e.department_id = ? AND e.status = 'Active'
        AND lr.created_at >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH)
", [$departmentId]);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Team Records</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Team Records</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                <?php echo htmlspecialchars($deptHead['department_name'] ?? 'Department'); ?> -
                                Directory of team members with role, job, and employment details
                            </p>
                        </div>

                        <!-- Status Summary -->
                        <div class="grid grid-cols-2 sm:grid-cols-5 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-green-600 dark:text-green-400">
                                        <?php echo $statusCounts['active_count'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Active</div>
                                </div>
                            </div>
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-gray-600 dark:text-gray-400">
                                        <?php echo $statusCounts['inactive_count'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Inactive</div>
                                </div>
                            </div>
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-blue-600 dark:text-blue-400">
                                        <?php echo $statusCounts['resigned_count'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Resigned</div>
                                </div>
                            </div>
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-red-600 dark:text-red-400">
                                        <?php echo $statusCounts['terminated_count'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Terminated</div>
                                </div>
                            </div>
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-purple-600 dark:text-purple-400">
                                        <?php echo $statusCounts['retired_count'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Retired</div>
                                </div>
                            </div>
                        </div>

                        <!-- Team Demographics -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Team Demographics</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                                <div>
                                    <h4 class="text-sm font-medium text-[hsl(var(--muted-foreground))] mb-2">Gender
                                        Distribution</h4>
                                    <div class="space-y-2">
                                        <div class="flex justify-between">
                                            <span class="text-sm text-[hsl(var(--foreground))]">Male</span>
                                            <span
                                                class="text-sm font-medium text-[hsl(var(--foreground))]"><?php echo $teamDemographics['male_count'] ?? 0; ?></span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-sm text-[hsl(var(--foreground))]">Female</span>
                                            <span
                                                class="text-sm font-medium text-[hsl(var(--foreground))]"><?php echo $teamDemographics['female_count'] ?? 0; ?></span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-sm text-[hsl(var(--foreground))]">Other</span>
                                            <span
                                                class="text-sm font-medium text-[hsl(var(--foreground))]"><?php echo $teamDemographics['other_count'] ?? 0; ?></span>
                                        </div>
                                    </div>
                                </div>
                                <div>
                                    <h4 class="text-sm font-medium text-[hsl(var(--muted-foreground))] mb-2">Civil
                                        Status</h4>
                                    <div class="space-y-2">
                                        <div class="flex justify-between">
                                            <span class="text-sm text-[hsl(var(--foreground))]">Single</span>
                                            <span
                                                class="text-sm font-medium text-[hsl(var(--foreground))]"><?php echo $teamDemographics['single_count'] ?? 0; ?></span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-sm text-[hsl(var(--foreground))]">Married</span>
                                            <span
                                                class="text-sm font-medium text-[hsl(var(--foreground))]"><?php echo $teamDemographics['married_count'] ?? 0; ?></span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-sm text-[hsl(var(--foreground))]">Widowed</span>
                                            <span
                                                class="text-sm font-medium text-[hsl(var(--foreground))]"><?php echo $teamDemographics['widowed_count'] ?? 0; ?></span>
                                        </div>
                                    </div>
                                </div>
                                <div>
                                    <h4 class="text-sm font-medium text-[hsl(var(--muted-foreground))] mb-2">Average Age
                                    </h4>
                                    <div class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo number_format($teamDemographics['avg_age'] ?? 0, 1); ?> years
                                    </div>
                                </div>
                                <div>
                                    <h4 class="text-sm font-medium text-[hsl(var(--muted-foreground))] mb-2">Salary
                                        Analysis</h4>
                                    <div class="space-y-1">
                                        <div class="text-sm text-[hsl(var(--foreground))]">
                                            Min: ₱<?php echo number_format($salaryAnalysis['min_salary'] ?? 0, 0); ?>
                                        </div>
                                        <div class="text-sm text-[hsl(var(--foreground))]">
                                            Max: ₱<?php echo number_format($salaryAnalysis['max_salary'] ?? 0, 0); ?>
                                        </div>
                                        <div class="text-sm text-[hsl(var(--foreground))]">
                                            Avg: ₱<?php echo number_format($salaryAnalysis['avg_salary'] ?? 0, 0); ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Team Tenure Analysis -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Team Tenure Analysis
                            </h3>
                            <div class="grid grid-cols-1 md:grid-cols-5 gap-4">
                                <?php foreach ($tenureAnalysis as $tenure): ?>
                                    <div class="text-center">
                                        <div class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $tenure['count']; ?>
                                        </div>
                                        <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                            <?php echo htmlspecialchars($tenure['tenure_range']); ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Recent Hires -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Recent Hires (Last 6
                                Months)</h3>
                            <div class="space-y-3">
                                <?php if (empty($recentHires)): ?>
                                    <div class="text-center text-[hsl(var(--muted-foreground))] py-4">
                                        <svg class="mx-auto h-8 w-8 text-gray-400" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z">
                                            </path>
                                        </svg>
                                        <p class="mt-2 text-sm">No recent hires</p>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($recentHires as $hire): ?>
                                        <div class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div class="flex items-center space-x-3">
                                                <div
                                                    class="h-8 w-8 rounded-full bg-green-100 dark:bg-green-900/20 flex items-center justify-center">
                                                    <svg class="h-4 w-4 text-green-600 dark:text-green-400" fill="none"
                                                        stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                            d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                                                    </svg>
                                                </div>
                                                <div>
                                                    <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($hire['employee_name']); ?>
                                                    </p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($hire['position_title']); ?>
                                                    </p>
                                                </div>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo date('M j, Y', strtotime($hire['hire_date'])); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo $hire['days_since_hire']; ?> days ago
                                                </p>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Team Leave Summary -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Team Leave Summary
                                (Last 3 Months)</h3>
                            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Total Requests</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $teamLeaveSummary['total_leave_requests'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Pending</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $teamLeaveSummary['pending_requests'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Approved</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $teamLeaveSummary['approved_requests'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Avg Duration</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo number_format($teamLeaveSummary['avg_leave_duration'] ?? 0, 1); ?>
                                        days
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Filters -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                            <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                                <input type="hidden" name="page" value="team">

                                <div>
                                    <label
                                        class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Search</label>
                                    <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>"
                                        placeholder="Name or employee number..."
                                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-blue-500">
                                </div>

                                <div>
                                    <label
                                        class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Status</label>
                                    <select name="status"
                                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <option value="">All Status</option>
                                        <option value="Active" <?php echo $status === 'Active' ? 'selected' : ''; ?>>
                                            Active</option>
                                        <option value="Inactive" <?php echo $status === 'Inactive' ? 'selected' : ''; ?>>
                                            Inactive</option>
                                        <option value="Resigned" <?php echo $status === 'Resigned' ? 'selected' : ''; ?>>
                                            Resigned</option>
                                        <option value="Terminated" <?php echo $status === 'Terminated' ? 'selected' : ''; ?>>Terminated</option>
                                        <option value="Retired" <?php echo $status === 'Retired' ? 'selected' : ''; ?>>
                                            Retired</option>
                                    </select>
                                </div>

                                <div>
                                    <label
                                        class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Position</label>
                                    <select name="position"
                                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <option value="">All Positions</option>
                                        <?php foreach ($positions as $pos): ?>
                                            <option value="<?php echo $pos['id']; ?>" <?php echo $position == $pos['id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($pos['position_title']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="flex items-end">
                                    <button type="submit"
                                        class="w-full px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        Filter
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- Team Members Table -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Team Members
                                    (<?php echo count($teamMembers); ?>)</h3>
                            </div>

                            <?php if (empty($teamMembers)): ?>
                                <div class="p-8 text-center text-[hsl(var(--muted-foreground))]">
                                    <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z">
                                        </path>
                                    </svg>
                                    <p class="mt-2">No team members found</p>
                                </div>
                            <?php else: ?>
                                <div class="overflow-x-auto">
                                    <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                        <thead class="bg-[hsl(var(--secondary))]">
                                            <tr>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Employee</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Position</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Employment</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Salary</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Performance</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Status</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                            <?php foreach ($teamMembers as $member): ?>
                                                <tr class="hover:bg-[hsl(var(--muted))]">
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <div class="flex items-center">
                                                            <div
                                                                class="h-10 w-10 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                                                <span
                                                                    class="text-sm font-medium text-blue-600 dark:text-blue-400">
                                                                    <?php echo strtoupper(substr($member['first_name'], 0, 1) . substr($member['last_name'], 0, 1)); ?>
                                                                </span>
                                                            </div>
                                                            <div class="ml-4">
                                                                <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                                    <?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name']); ?>
                                                                </div>
                                                                <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                                    <?php echo htmlspecialchars($member['employee_number']); ?>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <div class="text-sm text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($member['position_title'] ?? 'N/A'); ?>
                                                        </div>
                                                        <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($member['grade_level'] ?? 'N/A'); ?>
                                                        </div>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <div class="text-sm text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($member['employment_type'] ?? 'N/A'); ?>
                                                        </div>
                                                        <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                            Hired:
                                                            <?php echo date('M j, Y', strtotime($member['hire_date'])); ?>
                                                        </div>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <div class="text-sm text-[hsl(var(--foreground))]">
                                                            ₱<?php echo number_format($member['basic_salary'] ?? 0, 0); ?>
                                                        </div>
                                                        <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                            Net: ₱<?php echo number_format($member['net_pay'] ?? 0, 0); ?>
                                                        </div>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <div class="flex items-center">
                                                            <div class="flex space-x-1">
                                                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                                                    <div
                                                                        class="h-2 w-2 rounded-full <?php echo $i <= ($member['avg_rating'] ?? 0) ? 'bg-yellow-400' : 'bg-gray-200 dark:bg-gray-700'; ?>">
                                                                    </div>
                                                                <?php endfor; ?>
                                                            </div>
                                                            <span class="ml-2 text-sm text-[hsl(var(--muted-foreground))]">
                                                                <?php echo number_format($member['avg_rating'] ?? 0, 1); ?>/5.0
                                                            </span>
                                                        </div>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                                                        <?php
                                                        switch ($member['status']) {
                                                            case 'Active':
                                                                echo 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400';
                                                                break;
                                                            case 'Inactive':
                                                                echo 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
                                                                break;
                                                            case 'Resigned':
                                                                echo 'bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400';
                                                                break;
                                                            case 'Terminated':
                                                                echo 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400';
                                                                break;
                                                            case 'Retired':
                                                                echo 'bg-purple-100 text-purple-800 dark:bg-purple-900/20 dark:text-purple-400';
                                                                break;
                                                            default:
                                                                echo 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
                                                        }
                                                        ?>">
                                                            <?php echo $member['status']; ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                        <div class="flex space-x-2">
                                                            <button
                                                                class="text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300"
                                                                onclick="viewEmployee(<?php echo $member['id']; ?>)">
                                                                View
                                                            </button>
                                                            <button
                                                                class="text-green-600 hover:text-green-900 dark:text-green-400 dark:hover:text-green-300"
                                                                onclick="editEmployee(<?php echo $member['id']; ?>)">
                                                                Edit
                                                            </button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </section>
                </main>
            </div>
        </div>
    </div>

    <!-- Employee Details Modal -->
    <div id="employeeModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
        <div
            class="relative top-20 mx-auto p-5 border w-11/12 md:w-3/4 lg:w-1/2 shadow-lg rounded-md bg-[hsl(var(--background))]">
            <div class="mt-3">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-medium text-[hsl(var(--foreground))]">Employee Details</h3>
                    <button onclick="closeEmployeeModal()" class="text-gray-400 hover:text-gray-600">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>
                <div id="employeeDetails" class="space-y-4">
                    <!-- Content will be loaded here -->
                </div>
            </div>
        </div>
    </div>

    <script src="/HR4_COMPEN&INTELLI/shared/scripts.js"></script>
    <script>
        function viewEmployee(employeeId) {
            // This would typically fetch employee details via AJAX
            document.getElementById('employeeDetails').innerHTML = `
                <div class="text-center text-[hsl(var(--muted-foreground))]">
                    <p>Loading employee details...</p>
                    <p class="text-sm">Employee ID: ${employeeId}</p>
                </div>
            `;
            document.getElementById('employeeModal').classList.remove('hidden');
        }

        function editEmployee(employeeId) {
            // This would typically redirect to edit page or open edit modal
            alert('Edit employee functionality would be implemented here. Employee ID: ' + employeeId);
        }

        function closeEmployeeModal() {
            document.getElementById('employeeModal').classList.add('hidden');
        }

        // Close modal when clicking outside
        document.getElementById('employeeModal').addEventListener('click', function (e) {
            if (e.target === this) {
                closeEmployeeModal();
            }
        });
    </script>
</body>

</html>