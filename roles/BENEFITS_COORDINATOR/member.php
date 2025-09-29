<?php
// Benefits Coordinator - Member Management
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'member';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Handle form submissions
if ($_POST) {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_dependent') {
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
    } elseif ($action === 'update_dependent') {
        $dependentId = $_POST['dependent_id'] ?? '';
        $dependentName = $_POST['dependent_name'] ?? '';
        $relationship = $_POST['relationship'] ?? '';
        $birthDate = $_POST['birth_date'] ?? '';

        if ($dependentId && $dependentName && $relationship) {
            $db->query("
                UPDATE benefit_dependents 
                SET dependent_name = ?, relationship = ?, birth_date = ?
                WHERE id = ?
            ", [$dependentName, $relationship, $birthDate, $dependentId]);
        }
    } elseif ($action === 'remove_dependent') {
        $dependentId = $_POST['dependent_id'] ?? '';
        if ($dependentId) {
            $db->query("DELETE FROM benefit_dependents WHERE id = ?", [$dependentId]);
        }
    }
}

// Get search and filter parameters
$search = $_GET['search'] ?? '';
$departmentFilter = $_GET['department'] ?? '';
$statusFilter = $_GET['status'] ?? '';

// Build query conditions
$conditions = [];
$params = [];

if ($search) {
    $conditions[] = "(CONCAT(e.first_name, ' ', e.last_name) LIKE ? OR e.employee_number LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($departmentFilter) {
    $conditions[] = "e.department_id = ?";
    $params[] = $departmentFilter;
}

if ($statusFilter) {
    $conditions[] = "be.status = ?";
    $params[] = $statusFilter;
}

$whereClause = !empty($conditions) ? "WHERE " . implode(" AND ", $conditions) : "";

// Get all employees with their benefit information
$employees = $db->fetchAll("
    SELECT e.*, d.department_name,
           be.id as enrollment_id, be.plan_id, be.enrollment_date, be.status as enrollment_status,
           hp.plan_name, p.provider_name,
           COUNT(bd.id) as dependent_count,
           COUNT(bc.id) as claim_count,
           SUM(bc.claim_amount) as total_claim_amount
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN benefit_enrollments be ON e.id = be.employee_id
    LEFT JOIN hmo_plans hp ON be.plan_id = hp.id
    LEFT JOIN providers p ON hp.provider_id = p.id
    LEFT JOIN benefit_dependents bd ON be.id = bd.enrollment_id
    LEFT JOIN benefit_claims bc ON e.id = bc.employee_id
    $whereClause
    GROUP BY e.id, be.id
    ORDER BY e.first_name, e.last_name
", $params);

// Get all departments for filter
$departments = $db->fetchAll("SELECT * FROM departments ORDER BY department_name");

// Get all HMO plans for enrollment
$hmoPlans = $db->fetchAll("
    SELECT hp.*, p.provider_name
    FROM hmo_plans hp
    JOIN providers p ON hp.provider_id = p.id
    ORDER BY hp.plan_name
");

// Get member statistics
$totalEmployees = $db->fetchOne("SELECT COUNT(*) as count FROM employees WHERE status = 'Active'")['count'] ?? 0;
$enrolledEmployees = $db->fetchOne("SELECT COUNT(DISTINCT employee_id) as count FROM benefit_enrollments WHERE status = 'Active'")['count'] ?? 0;
$totalDependents = $db->fetchOne("SELECT COUNT(*) as count FROM benefit_dependents")['count'] ?? 0;
$totalClaims = $db->fetchOne("SELECT COUNT(*) as count FROM benefit_claims")['count'] ?? 0;

// Get support statistics
$totalSupportRequests = $db->fetchOne("SELECT COUNT(*) as count FROM support_requests")['count'] ?? 0;
$pendingSupportRequests = $db->fetchOne("SELECT COUNT(*) as count FROM support_requests WHERE status = 'Open'")['count'] ?? 0;
$resolvedSupportRequests = $db->fetchOne("SELECT COUNT(*) as count FROM support_requests WHERE status = 'Resolved'")['count'] ?? 0;
$avgResolutionTime = $db->fetchOne("
    SELECT AVG(TIMESTAMPDIFF(HOUR, created_at, resolved_at)) as avg_hours 
    FROM support_requests 
    WHERE status = 'Resolved' AND resolved_at IS NOT NULL
")['avg_hours'] ?? 0;

// Get recent support requests
$recentSupportRequests = $db->fetchAll("
    SELECT sr.*, e.first_name, e.last_name, e.employee_number, d.department_name
    FROM support_requests sr
    LEFT JOIN employees e ON sr.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    ORDER BY sr.created_at DESC
    LIMIT 10
");

// Get support requests by category
$supportByCategory = $db->fetchAll("
    SELECT category, COUNT(*) as count, 
           AVG(TIMESTAMPDIFF(HOUR, created_at, COALESCE(resolved_at, NOW()))) as avg_resolution_hours
    FROM support_requests
    GROUP BY category
    ORDER BY count DESC
");

// Get support requests by status
$supportByStatus = $db->fetchAll("
    SELECT status, COUNT(*) as count
    FROM support_requests
    GROUP BY status
    ORDER BY count DESC
");

// Get support trends (last 6 months)
$supportTrends = $db->fetchAll("
    SELECT 
        DATE_FORMAT(created_at, '%Y-%m') as month,
        COUNT(*) as request_count,
        COUNT(CASE WHEN status = 'Resolved' THEN 1 END) as resolved_count,
        AVG(TIMESTAMPDIFF(HOUR, created_at, COALESCE(resolved_at, NOW()))) as avg_resolution_hours
    FROM support_requests
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month DESC
");

// Get top issues
$topIssues = $db->fetchAll("
    SELECT 
        subject,
        category,
        COUNT(*) as occurrence_count,
        AVG(TIMESTAMPDIFF(HOUR, created_at, COALESCE(resolved_at, NOW()))) as avg_resolution_hours
    FROM support_requests
    GROUP BY subject, category
    HAVING occurrence_count > 1
    ORDER BY occurrence_count DESC, avg_resolution_hours ASC
    LIMIT 10
");

// Get employee satisfaction (if available)
$satisfactionData = $db->fetchAll("
    SELECT 
        rating,
        COUNT(*) as count,
        (COUNT(*) * 100.0 / (SELECT COUNT(*) FROM support_requests WHERE rating IS NOT NULL)) as percentage
    FROM support_requests
    WHERE rating IS NOT NULL
    GROUP BY rating
    ORDER BY rating DESC
");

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
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Member Management</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Member Management</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">Manage employee benefit profiles
                                and dependents</p>
                        </div>

                        <!-- Statistics Cards -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total
                                            Employees</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $totalEmployees; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Enrolled</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $enrolledEmployees; ?>
                                        </p>
                                        <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                            <?php echo $totalEmployees > 0 ? round(($enrolledEmployees / $totalEmployees) * 100, 1) : 0; ?>%
                                            of total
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Dependents
                                        </p>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Claims
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $totalClaims; ?>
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

                        <!-- Support Statistics Cards -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Support
                                            Requests</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $totalSupportRequests; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-indigo-100 dark:bg-indigo-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-indigo-600 dark:text-indigo-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z">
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
                                            <?php echo $pendingSupportRequests; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-yellow-100 dark:bg-yellow-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-yellow-600 dark:text-yellow-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Resolved</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $resolvedSupportRequests; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-green-100 dark:bg-green-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-green-600 dark:text-green-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Avg
                                            Resolution</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo number_format($avgResolutionTime, 1); ?>h
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-blue-600 dark:text-blue-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M13 10V3L4 14h7v7l9-11h-7z">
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

                        <!-- Filters -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Filter Members</h3>
                            <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                                <input type="hidden" name="page" value="member">
                                <div>
                                    <label
                                        class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Search</label>
                                    <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>"
                                        placeholder="Name or Employee ID"
                                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                </div>
                                <div>
                                    <label
                                        class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Department</label>
                                    <select name="department"
                                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                        <option value="">All Departments</option>
                                        <?php foreach ($departments as $dept): ?>
                                            <option value="<?php echo $dept['id']; ?>" <?php echo $departmentFilter == $dept['id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($dept['department_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label
                                        class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Enrollment
                                        Status</label>
                                    <select name="status"
                                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                        <option value="">All Statuses</option>
                                        <option value="Active" <?php echo $statusFilter === 'Active' ? 'selected' : ''; ?>>Active</option>
                                        <option value="Inactive" <?php echo $statusFilter === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                                        <option value="Not Enrolled" <?php echo $statusFilter === 'Not Enrolled' ? 'selected' : ''; ?>>Not Enrolled</option>
                                    </select>
                                </div>
                                <div class="flex items-end">
                                    <button type="submit"
                                        class="w-full bg-[hsl(var(--primary))] text-[hsl(var(--primary-foreground))] h-10 px-4 rounded-md text-sm font-medium hover:bg-[hsl(var(--primary))]/90 transition-colors">
                                        Apply Filters
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- Members Table -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Member Directory</h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">View and manage employee benefit
                                    profiles</p>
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
                                                Benefit Plan</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Dependents</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Claims</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Status</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($employees)): ?>
                                            <tr>
                                                <td colspan="7"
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
                                                            No members found</h3>
                                                        <p class="mt-1 text-sm text-[hsl(var(--muted-foreground))]">No
                                                            employees match your current filters.</p>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($employees as $employee): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3">
                                                        <div class="font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($employee['first_name'] . ' ' . $employee['last_name']); ?>
                                                        </div>
                                                        <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($employee['employee_number']); ?>
                                                        </div>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($employee['department_name']); ?>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <?php if ($employee['plan_name']): ?>
                                                            <div class="font-medium text-[hsl(var(--foreground))]">
                                                                <?php echo htmlspecialchars($employee['plan_name']); ?>
                                                            </div>
                                                            <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                                <?php echo htmlspecialchars($employee['provider_name']); ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <span class="text-[hsl(var(--muted-foreground))]">Not enrolled</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-800 dark:bg-purple-900/20 dark:text-purple-400">
                                                            <?php echo $employee['dependent_count']; ?> dependents
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <div class="text-[hsl(var(--foreground))]">
                                                            <?php echo $employee['claim_count']; ?>
                                                        </div>
                                                        <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                            ₱<?php echo number_format($employee['total_claim_amount'], 0); ?>
                                                        </div>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <?php if ($employee['enrollment_status']): ?>
                                                            <span
                                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400">
                                                                <?php echo $employee['enrollment_status']; ?>
                                                            </span>
                                                        <?php else: ?>
                                                            <span
                                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400">
                                                                Not Enrolled
                                                            </span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <div class="flex items-center space-x-2">
                                                            <button
                                                                onclick="openMemberDetails(<?php echo htmlspecialchars(json_encode($employee)); ?>)"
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
                                                            <?php if ($employee['enrollment_id']): ?>
                                                                <button
                                                                    onclick="openDependentsModal(<?php echo $employee['enrollment_id']; ?>, '<?php echo htmlspecialchars($employee['first_name'] . ' ' . $employee['last_name']); ?>')"
                                                                    class="text-purple-600 hover:text-purple-800 dark:text-purple-400 dark:hover:text-purple-300"
                                                                    title="Manage Dependents">
                                                                    <svg class="h-4 w-4" fill="none" stroke="currentColor"
                                                                        viewBox="0 0 24 24">
                                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                                            stroke-width="2"
                                                                            d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z">
                                                                        </path>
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
                        </div>

                        <!-- Support Management Section -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Support Requests by Category -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Support by Category
                                    </h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Breakdown of support requests
                                        by category</p>
                                </div>
                                <div class="overflow-x-auto">
                                    <table class="w-full text-sm">
                                        <thead class="bg-[hsl(var(--secondary))]">
                                            <tr>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Category</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Count</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Avg Resolution</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($supportByCategory)): ?>
                                                <tr>
                                                    <td colspan="3"
                                                        class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                        No support data available
                                                    </td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($supportByCategory as $category): ?>
                                                    <tr
                                                        class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                        <td class="px-4 py-3 font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($category['category']); ?>
                                                        </td>
                                                        <td class="px-4 py-3">
                                                            <span
                                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400">
                                                                <?php echo $category['count']; ?>
                                                            </span>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                            <?php echo number_format($category['avg_resolution_hours'], 1); ?>h
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- Support Status Overview -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Support Status
                                        Overview</h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Current status of support
                                        requests</p>
                                </div>
                                <div class="p-4">
                                    <div class="space-y-4">
                                        <?php if (empty($supportByStatus)): ?>
                                            <p class="text-center text-[hsl(var(--muted-foreground))] py-8">No status data
                                                available</p>
                                        <?php else: ?>
                                            <?php foreach ($supportByStatus as $status): ?>
                                                <div class="flex items-center justify-between">
                                                    <div class="flex items-center space-x-3">
                                                        <div class="w-3 h-3 rounded-full <?php
                                                        echo $status['status'] === 'Open' ? 'bg-yellow-500' :
                                                            ($status['status'] === 'Resolved' ? 'bg-green-500' : 'bg-gray-500');
                                                        ?>"></div>
                                                        <span
                                                            class="text-[hsl(var(--foreground))]"><?php echo htmlspecialchars($status['status']); ?></span>
                                                    </div>
                                                    <span class="text-lg font-semibold text-[hsl(var(--foreground))]">
                                                        <?php echo $status['count']; ?>
                                                    </span>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Recent Support Requests -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Recent Support Requests
                                </h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Latest employee support inquiries
                                </p>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Employee</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Subject</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Category</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Status</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Created</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($recentSupportRequests)): ?>
                                            <tr>
                                                <td colspan="6"
                                                    class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                    No support requests found
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($recentSupportRequests as $request): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3">
                                                        <div class="font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($request['first_name'] . ' ' . $request['last_name']); ?>
                                                        </div>
                                                        <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($request['employee_number']); ?>
                                                        </div>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($request['subject']); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($request['category']); ?>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php
                                                        echo $request['status'] === 'Open' ? 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400' :
                                                            ($request['status'] === 'Resolved' ? 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400' : 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400');
                                                        ?>">
                                                            <?php echo htmlspecialchars($request['status']); ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                        <?php echo date('M j, Y', strtotime($request['created_at'])); ?>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <button onclick="viewSupportRequest(<?php echo $request['id']; ?>)"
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
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Top Issues -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Top Issues</h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Most frequently reported issues
                                </p>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Subject</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Category</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Occurrences</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Avg Resolution</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($topIssues)): ?>
                                            <tr>
                                                <td colspan="4"
                                                    class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                    No recurring issues found
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($topIssues as $issue): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3 font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($issue['subject']); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($issue['category']); ?>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400">
                                                            <?php echo $issue['occurrence_count']; ?> times
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                        <?php echo number_format($issue['avg_resolution_hours'], 1); ?>h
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

    <!-- Member Details Modal -->
    <div id="memberDetailsModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-[hsl(var(--card))] rounded-lg shadow-xl max-w-2xl w-full">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Member Details</h3>
                    <div id="memberDetails" class="space-y-4">
                        <!-- Member details will be populated here -->
                    </div>
                    <div class="flex justify-end space-x-3 mt-6">
                        <button onclick="closeMemberDetailsModal()"
                            class="px-4 py-2 text-sm font-medium text-[hsl(var(--muted-foreground))] hover:text-[hsl(var(--foreground))]">
                            Close
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Dependents Management Modal -->
    <div id="dependentsModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-[hsl(var(--card))] rounded-lg shadow-xl max-w-4xl w-full">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Manage Dependents</h3>
                    <div id="dependentsContent" class="space-y-4">
                        <!-- Dependents content will be populated here -->
                    </div>
                    <div class="flex justify-end space-x-3 mt-6">
                        <button onclick="closeDependentsModal()"
                            class="px-4 py-2 text-sm font-medium text-[hsl(var(--muted-foreground))] hover:text-[hsl(var(--foreground))]">
                            Close
                        </button>
                    </div>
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

        function openMemberDetails(employee) {
            const details = `
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Employee Name</label>
                        <p class="text-[hsl(var(--foreground))]">${employee.first_name} ${employee.last_name}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Employee Number</label>
                        <p class="text-[hsl(var(--foreground))]">${employee.employee_number}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Department</label>
                        <p class="text-[hsl(var(--foreground))]">${employee.department_name}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Email</label>
                        <p class="text-[hsl(var(--foreground))]">${employee.email}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Phone</label>
                        <p class="text-[hsl(var(--foreground))]">${employee.phone}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Hire Date</label>
                        <p class="text-[hsl(var(--foreground))]">${new Date(employee.hire_date).toLocaleDateString()}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Benefit Plan</label>
                        <p class="text-[hsl(var(--foreground))]">${employee.plan_name || 'Not enrolled'}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Provider</label>
                        <p class="text-[hsl(var(--foreground))]">${employee.provider_name || 'N/A'}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Dependents</label>
                        <p class="text-[hsl(var(--foreground))]">${employee.dependent_count} dependents</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total Claims</label>
                        <p class="text-[hsl(var(--foreground))]">${employee.claim_count} claims (₱${parseFloat(employee.total_claim_amount).toLocaleString()})</p>
                    </div>
                </div>
            `;
            document.getElementById('memberDetails').innerHTML = details;
            document.getElementById('memberDetailsModal').classList.remove('hidden');
        }

        function closeMemberDetailsModal() {
            document.getElementById('memberDetailsModal').classList.add('hidden');
        }

        function openDependentsModal(enrollmentId, employeeName) {
            // This would typically fetch dependents via AJAX
            const content = `
                <div class="mb-4">
                    <h4 class="text-md font-semibold text-[hsl(var(--foreground))]">Dependents for ${employeeName}</h4>
                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Manage family members covered under this employee's benefits</p>
                </div>
                <div class="text-center py-8 text-[hsl(var(--muted-foreground))]">
                    <p>Dependent management functionality would be implemented here</p>
                    <p class="text-sm">This would include adding, editing, and removing dependents</p>
                </div>
            `;
            document.getElementById('dependentsContent').innerHTML = content;
            document.getElementById('dependentsModal').classList.remove('hidden');
        }

        function closeDependentsModal() {
            document.getElementById('dependentsModal').classList.add('hidden');
        }

        function viewSupportRequest(requestId) {
            // This would typically fetch support request details via AJAX
            alert('Support request details for ID: ' + requestId + '\n\nThis would open a modal with full support request details, resolution notes, and action buttons.');
        }

        // Close modals when clicking outside
        document.addEventListener('click', function (e) {
            if (e.target.classList.contains('fixed')) {
                closeMemberDetailsModal();
                closeDependentsModal();
            }
        });
    </script>

    <script src="/HR4_COMPEN&INTELLI/shared/scripts.js"></script>
</body>

</html>