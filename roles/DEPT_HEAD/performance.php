<?php
// Department Head - Performance Review
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'performance';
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

// Handle performance review actions
if ($_POST['action'] ?? false) {
    $reviewId = $_POST['review_id'] ?? 0;
    $action = $_POST['action'];

    if ($action === 'submit_review') {
        $rating = $_POST['rating'] ?? 0;
        $feedback = $_POST['feedback'] ?? '';

        if ($reviewId) {
            // Update existing review
            $db->query("
                UPDATE performance_reviews 
                SET rating = ?, feedback = ?, updated_at = NOW() 
                WHERE id = ?
            ", [$rating, $feedback, $reviewId]);
        } else {
            // Create new review
            $employeeId = $_POST['employee_id'] ?? 0;
            $periodStart = $_POST['period_start'] ?? date('Y-01-01');
            $periodEnd = $_POST['period_end'] ?? date('Y-12-31');

            $db->query("
                INSERT INTO performance_reviews (employee_id, reviewer_id, review_period_start, review_period_end, rating, feedback) 
                VALUES (?, ?, ?, ?, ?, ?)
            ", [$employeeId, $user['id'], $periodStart, $periodEnd, $rating, $feedback]);
        }

        header('Location: ?page=performance&success=review_submitted');
        exit;
    }
}

// Get filter parameters
$status = $_GET['status'] ?? 'all';
$year = $_GET['year'] ?? date('Y');

// Build query conditions
$whereConditions = ["e.department_id = ?"];
$params = [$departmentId];

if ($status === 'pending') {
    $whereConditions[] = "pr.id IS NULL OR pr.reviewer_id IS NULL";
} elseif ($status === 'completed') {
    $whereConditions[] = "pr.id IS NOT NULL AND pr.reviewer_id IS NOT NULL";
}

$whereClause = implode(' AND ', $whereConditions);

// Get team members with performance data
$teamMembers = $db->fetchAll("
    SELECT 
        e.id,
        e.employee_number,
        e.first_name,
        e.last_name,
        p.position_title,
        pr.id as review_id,
        pr.rating,
        pr.feedback,
        pr.review_period_start,
        pr.review_period_end,
        pr.created_at as review_created_at,
        pr.updated_at as review_updated_at
    FROM employees e
    LEFT JOIN positions p ON e.position_id = p.id
    LEFT JOIN performance_reviews pr ON e.id = pr.employee_id 
        AND YEAR(pr.review_period_start) = ? 
        AND YEAR(pr.review_period_end) = ?
    WHERE e.department_id = ? AND e.status = 'Active'
    ORDER BY e.first_name, e.last_name
", [$year, $year, $departmentId]);

// Get performance statistics
$performanceStats = $db->fetchOne("
    SELECT 
        COUNT(DISTINCT e.id) as total_employees,
        COUNT(pr.id) as reviews_completed,
        AVG(pr.rating) as avg_rating,
        COUNT(CASE WHEN pr.rating >= 4.0 THEN 1 END) as high_performers,
        COUNT(CASE WHEN pr.rating < 3.0 THEN 1 END) as low_performers
    FROM employees e
    LEFT JOIN performance_reviews pr ON e.id = pr.employee_id 
        AND YEAR(pr.review_period_start) = ? 
        AND YEAR(pr.review_period_end) = ?
    WHERE e.department_id = ? AND e.status = 'Active'
", [$year, $year, $departmentId]);

// Get recent reviews
$recentReviews = $db->fetchAll("
    SELECT 
        pr.id,
        pr.rating,
        pr.feedback,
        pr.review_period_start,
        pr.review_period_end,
        e.employee_number,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        p.position_title
    FROM performance_reviews pr
    JOIN employees e ON pr.employee_id = e.id
    LEFT JOIN positions p ON e.position_id = p.id
    WHERE e.department_id = ?
    ORDER BY pr.updated_at DESC
    LIMIT 5
", [$departmentId]);

// Get available years for filter
$availableYears = $db->fetchAll("
    SELECT DISTINCT YEAR(review_period_start) as year
    FROM performance_reviews pr
    JOIN employees e ON pr.employee_id = e.id
    WHERE e.department_id = ?
    ORDER BY year DESC
", [$departmentId]);

// Get performance distribution
$performanceDistribution = $db->fetchAll("
    SELECT 
        CASE 
            WHEN pr.rating >= 4.5 THEN 'Excellent (4.5-5.0)'
            WHEN pr.rating >= 4.0 THEN 'Very Good (4.0-4.4)'
            WHEN pr.rating >= 3.5 THEN 'Good (3.5-3.9)'
            WHEN pr.rating >= 3.0 THEN 'Satisfactory (3.0-3.4)'
            ELSE 'Needs Improvement (<3.0)'
        END as performance_range,
        COUNT(*) as count
    FROM performance_reviews pr
    JOIN employees e ON pr.employee_id = e.id
    WHERE e.department_id = ? AND YEAR(pr.review_period_start) = ?
    GROUP BY performance_range
    ORDER BY MIN(pr.rating) DESC
", [$departmentId, $year]);

// Get performance trends by month
$performanceTrends = $db->fetchAll("
    SELECT 
        DATE_FORMAT(pr.created_at, '%Y-%m') as month,
        COUNT(*) as reviews_completed,
        AVG(pr.rating) as avg_rating,
        COUNT(CASE WHEN pr.rating >= 4.0 THEN 1 END) as high_performers
    FROM performance_reviews pr
    JOIN employees e ON pr.employee_id = e.id
    WHERE e.department_id = ? AND pr.created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(pr.created_at, '%Y-%m')
    ORDER BY month DESC
    LIMIT 6
", [$departmentId]);

// Get top performers
$topPerformers = $db->fetchAll("
    SELECT 
        e.id,
        e.employee_number,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        p.position_title,
        pr.rating,
        pr.feedback,
        pr.review_period_start,
        pr.review_period_end
    FROM performance_reviews pr
    JOIN employees e ON pr.employee_id = e.id
    LEFT JOIN positions p ON e.position_id = p.id
    WHERE e.department_id = ? AND YEAR(pr.review_period_start) = ?
    ORDER BY pr.rating DESC
    LIMIT 5
", [$departmentId, $year]);

// Get employees needing improvement
$needsImprovement = $db->fetchAll("
    SELECT 
        e.id,
        e.employee_number,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        p.position_title,
        pr.rating,
        pr.feedback,
        pr.review_period_start,
        pr.review_period_end
    FROM performance_reviews pr
    JOIN employees e ON pr.employee_id = e.id
    LEFT JOIN positions p ON e.position_id = p.id
    WHERE e.department_id = ? AND YEAR(pr.review_period_start) = ? AND pr.rating < 3.0
    ORDER BY pr.rating ASC
    LIMIT 5
", [$departmentId, $year]);

// Get performance calibration data
$calibrationData = $db->fetchAll("
    SELECT 
        pr.rating,
        COUNT(*) as count,
        ROUND((COUNT(*) / (SELECT COUNT(*) FROM performance_reviews pr2 JOIN employees e2 ON pr2.employee_id = e2.id WHERE e2.department_id = ? AND YEAR(pr2.review_period_start) = ?)) * 100, 1) as percentage
    FROM performance_reviews pr
    JOIN employees e ON pr.employee_id = e.id
    WHERE e.department_id = ? AND YEAR(pr.review_period_start) = ?
    GROUP BY pr.rating
    ORDER BY pr.rating DESC
", [$departmentId, $year, $departmentId, $year]);

// Get performance goals and objectives
$performanceGoals = $db->fetchAll("
    SELECT 
        e.id,
        e.employee_number,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        p.position_title,
        pr.rating,
        pr.feedback,
        pr.review_period_start,
        pr.review_period_end
    FROM performance_reviews pr
    JOIN employees e ON pr.employee_id = e.id
    LEFT JOIN positions p ON e.position_id = p.id
    WHERE e.department_id = ? AND YEAR(pr.review_period_start) = ?
    ORDER BY pr.updated_at DESC
    LIMIT 10
", [$departmentId, $year]);

// Get department performance summary
$departmentPerformanceSummary = $db->fetchOne("
    SELECT 
        COUNT(DISTINCT e.id) as total_employees,
        COUNT(pr.id) as reviews_completed,
        ROUND((COUNT(pr.id) / COUNT(DISTINCT e.id)) * 100, 1) as completion_rate,
        AVG(pr.rating) as avg_rating,
        MIN(pr.rating) as min_rating,
        MAX(pr.rating) as max_rating,
        COUNT(CASE WHEN pr.rating >= 4.0 THEN 1 END) as high_performers,
        COUNT(CASE WHEN pr.rating < 3.0 THEN 1 END) as low_performers
    FROM employees e
    LEFT JOIN performance_reviews pr ON e.id = pr.employee_id 
        AND YEAR(pr.review_period_start) = ?
    WHERE e.department_id = ? AND e.status = 'Active'
", [$year, $departmentId]);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Performance Review</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Performance Review</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                <?php echo htmlspecialchars($deptHead['department_name'] ?? 'Department'); ?> -
                                Conduct evaluations, provide feedback, participate in calibration sessions
                            </p>
                        </div>

                        <!-- Success Message -->
                        <?php if (isset($_GET['success'])): ?>
                            <div class="rounded-md bg-green-50 dark:bg-green-900/20 p-4">
                                <div class="flex">
                                    <div class="flex-shrink-0">
                                        <svg class="h-5 w-5 text-green-400" viewBox="0 0 20 20" fill="currentColor">
                                            <path fill-rule="evenodd"
                                                d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                                                clip-rule="evenodd" />
                                        </svg>
                                    </div>
                                    <div class="ml-3">
                                        <p class="text-sm font-medium text-green-800 dark:text-green-200">
                                            Performance review submitted successfully!
                                        </p>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Performance Statistics -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-blue-600 dark:text-blue-400">
                                        <?php echo $performanceStats['total_employees'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Total Employees</div>
                                </div>
                            </div>
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-green-600 dark:text-green-400">
                                        <?php echo $performanceStats['reviews_completed'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Reviews Completed</div>
                                </div>
                            </div>
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-purple-600 dark:text-purple-400">
                                        <?php echo number_format($performanceStats['avg_rating'] ?? 0, 1); ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Average Rating</div>
                                </div>
                            </div>
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-yellow-600 dark:text-yellow-400">
                                        <?php echo $performanceStats['high_performers'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">High Performers</div>
                                </div>
                            </div>
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-red-600 dark:text-red-400">
                                        <?php echo $performanceStats['low_performers'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Need Improvement</div>
                                </div>
                            </div>
                        </div>

                        <!-- Department Performance Summary -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Department Performance
                                Summary (<?php echo $year; ?>)</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Completion Rate</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $departmentPerformanceSummary['completion_rate'] ?? 0; ?>%
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Average Rating</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo number_format($departmentPerformanceSummary['avg_rating'] ?? 0, 1); ?>/5.0
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Rating Range</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo number_format($departmentPerformanceSummary['min_rating'] ?? 0, 1); ?>
                                        -
                                        <?php echo number_format($departmentPerformanceSummary['max_rating'] ?? 0, 1); ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">High Performers</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $departmentPerformanceSummary['high_performers'] ?? 0; ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Performance Distribution -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Performance
                                Distribution (<?php echo $year; ?>)</h3>
                            <div class="grid grid-cols-1 md:grid-cols-5 gap-4">
                                <?php foreach ($performanceDistribution as $distribution): ?>
                                    <div class="text-center">
                                        <div class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $distribution['count']; ?>
                                        </div>
                                        <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                            <?php echo htmlspecialchars($distribution['performance_range']); ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Top Performers -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Top Performers
                                (<?php echo $year; ?>)</h3>
                            <div class="space-y-3">
                                <?php if (empty($topPerformers)): ?>
                                    <div class="text-center text-[hsl(var(--muted-foreground))] py-4">
                                        <svg class="mx-auto h-8 w-8 text-gray-400" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                        <p class="mt-2 text-sm">No top performers data available</p>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($topPerformers as $performer): ?>
                                        <div class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div class="flex items-center space-x-3">
                                                <div
                                                    class="h-8 w-8 rounded-full bg-yellow-100 dark:bg-yellow-900/20 flex items-center justify-center">
                                                    <svg class="h-4 w-4 text-yellow-600 dark:text-yellow-400" fill="none"
                                                        stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                            d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z">
                                                        </path>
                                                    </svg>
                                                </div>
                                                <div>
                                                    <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($performer['employee_name']); ?>
                                                    </p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($performer['position_title']); ?>
                                                    </p>
                                                </div>
                                            </div>
                                            <div class="text-right">
                                                <div class="flex items-center space-x-2">
                                                    <div class="flex space-x-1">
                                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                                            <div
                                                                class="h-2 w-2 rounded-full <?php echo $i <= $performer['rating'] ? 'bg-yellow-400' : 'bg-gray-200 dark:bg-gray-700'; ?>">
                                                            </div>
                                                        <?php endfor; ?>
                                                    </div>
                                                    <span class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo number_format($performer['rating'], 1); ?>/5.0
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Employees Needing Improvement -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Employees Needing
                                Improvement (<?php echo $year; ?>)</h3>
                            <div class="space-y-3">
                                <?php if (empty($needsImprovement)): ?>
                                    <div class="text-center text-[hsl(var(--muted-foreground))] py-4">
                                        <svg class="mx-auto h-8 w-8 text-gray-400" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                        <p class="mt-2 text-sm">No employees needing improvement</p>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($needsImprovement as $employee): ?>
                                        <div class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div class="flex items-center space-x-3">
                                                <div
                                                    class="h-8 w-8 rounded-full bg-red-100 dark:bg-red-900/20 flex items-center justify-center">
                                                    <svg class="h-4 w-4 text-red-600 dark:text-red-400" fill="none"
                                                        stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                            d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.732 16.5c-.77.833.192 2.5 1.732 2.5z">
                                                        </path>
                                                    </svg>
                                                </div>
                                                <div>
                                                    <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($employee['employee_name']); ?>
                                                    </p>
                                                    <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($employee['position_title']); ?>
                                                    </p>
                                                </div>
                                            </div>
                                            <div class="text-right">
                                                <div class="flex items-center space-x-2">
                                                    <div class="flex space-x-1">
                                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                                            <div
                                                                class="h-2 w-2 rounded-full <?php echo $i <= $employee['rating'] ? 'bg-yellow-400' : 'bg-gray-200 dark:bg-gray-700'; ?>">
                                                            </div>
                                                        <?php endfor; ?>
                                                    </div>
                                                    <span class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo number_format($employee['rating'], 1); ?>/5.0
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Performance Calibration -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Performance Calibration
                                (<?php echo $year; ?>)</h3>
                            <div class="space-y-3">
                                <?php foreach ($calibrationData as $calibration): ?>
                                    <div class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                        <div class="flex items-center space-x-3">
                                            <div class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                                <?php echo number_format($calibration['rating'], 1); ?>
                                            </div>
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo $calibration['count']; ?> employees
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo $calibration['percentage']; ?>% of total
                                                </p>
                                            </div>
                                        </div>
                                        <div class="w-32 bg-gray-200 dark:bg-gray-700 rounded-full h-2">
                                            <div class="bg-blue-600 h-2 rounded-full"
                                                style="width: <?php echo $calibration['percentage']; ?>%"></div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Filters -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                            <form method="GET" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <input type="hidden" name="page" value="performance">

                                <div>
                                    <label
                                        class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Status</label>
                                    <select name="status"
                                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <option value="all" <?php echo $status === 'all' ? 'selected' : ''; ?>>All
                                        </option>
                                        <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>>
                                            Pending Reviews</option>
                                        <option value="completed" <?php echo $status === 'completed' ? 'selected' : ''; ?>>Completed Reviews</option>
                                    </select>
                                </div>

                                <div>
                                    <label
                                        class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Year</label>
                                    <select name="year"
                                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <?php foreach ($availableYears as $yearOption): ?>
                                            <option value="<?php echo $yearOption['year']; ?>" <?php echo $year == $yearOption['year'] ? 'selected' : ''; ?>>
                                                <?php echo $yearOption['year']; ?>
                                            </option>
                                        <?php endforeach; ?>
                                        <option value="<?php echo date('Y'); ?>" <?php echo $year == date('Y') ? 'selected' : ''; ?>>
                                            <?php echo date('Y'); ?> (Current)
                                        </option>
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

                        <!-- Team Performance Reviews -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">
                                    Team Performance Reviews (<?php echo count($teamMembers); ?>)
                                </h3>
                            </div>

                            <?php if (empty($teamMembers)): ?>
                                <div class="p-8 text-center text-[hsl(var(--muted-foreground))]">
                                    <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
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
                                                    Review Period</th>
                                                <th
                                                    class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                    Rating</th>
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
                                                    <td
                                                        class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($member['position_title'] ?? 'N/A'); ?>
                                                    </td>
                                                    <td
                                                        class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                        <?php if ($member['review_period_start']): ?>
                                                            <?php echo date('M j', strtotime($member['review_period_start'])); ?> -
                                                            <?php echo date('M j, Y', strtotime($member['review_period_end'])); ?>
                                                        <?php else: ?>
                                                            <span class="text-[hsl(var(--muted-foreground))]">No review
                                                                period</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <?php if ($member['rating']): ?>
                                                            <div class="flex items-center">
                                                                <div class="flex space-x-1">
                                                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                                                        <div
                                                                            class="h-2 w-2 rounded-full <?php echo $i <= $member['rating'] ? 'bg-yellow-400' : 'bg-gray-200 dark:bg-gray-700'; ?>">
                                                                        </div>
                                                                    <?php endfor; ?>
                                                                </div>
                                                                <span
                                                                    class="ml-2 text-sm font-medium text-[hsl(var(--foreground))]">
                                                                    <?php echo number_format($member['rating'], 1); ?>/5.0
                                                                </span>
                                                            </div>
                                                        <?php else: ?>
                                                            <span class="text-[hsl(var(--muted-foreground))]">No rating</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <?php if ($member['review_id']): ?>
                                                            <span
                                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400">
                                                                Completed
                                                            </span>
                                                        <?php else: ?>
                                                            <span
                                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-orange-100 text-orange-800 dark:bg-orange-900/20 dark:text-orange-400">
                                                                Pending
                                                            </span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                        <button
                                                            onclick="openReviewModal(<?php echo $member['id']; ?>, <?php echo $member['review_id'] ?: 'null'; ?>, '<?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name']); ?>')"
                                                            class="text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300">
                                                            <?php echo $member['review_id'] ? 'Edit Review' : 'Start Review'; ?>
                                                        </button>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Recent Reviews -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Recent Reviews</h3>
                            </div>

                            <?php if (empty($recentReviews)): ?>
                                <div class="p-8 text-center text-[hsl(var(--muted-foreground))]">
                                    <p>No recent reviews available</p>
                                </div>
                            <?php else: ?>
                                <div class="divide-y divide-[hsl(var(--border))]">
                                    <?php foreach ($recentReviews as $review): ?>
                                        <div class="p-4 hover:bg-[hsl(var(--muted))]">
                                            <div class="flex items-center justify-between">
                                                <div>
                                                    <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($review['employee_name']); ?>
                                                    </p>
                                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($review['position_title']); ?> •
                                                        <?php echo date('M j', strtotime($review['review_period_start'])); ?> -
                                                        <?php echo date('M j, Y', strtotime($review['review_period_end'])); ?>
                                                    </p>
                                                </div>
                                                <div class="flex items-center space-x-2">
                                                    <div class="flex space-x-1">
                                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                                            <div
                                                                class="h-2 w-2 rounded-full <?php echo $i <= $review['rating'] ? 'bg-yellow-400' : 'bg-gray-200 dark:bg-gray-700'; ?>">
                                                            </div>
                                                        <?php endfor; ?>
                                                    </div>
                                                    <span class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo number_format($review['rating'], 1); ?>/5.0
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </section>
                </main>
            </div>
        </div>
    </div>

    <!-- Review Modal -->
    <div id="reviewModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
        <div
            class="relative top-20 mx-auto p-5 border w-11/12 md:w-3/4 lg:w-1/2 shadow-lg rounded-md bg-[hsl(var(--background))]">
            <div class="mt-3">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-medium text-[hsl(var(--foreground))]" id="reviewModalTitle">Performance
                        Review</h3>
                    <button onclick="closeReviewModal()" class="text-gray-400 hover:text-gray-600">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>
                <form id="reviewForm" method="POST">
                    <input type="hidden" name="action" value="submit_review">
                    <input type="hidden" name="review_id" id="reviewId">
                    <input type="hidden" name="employee_id" id="employeeId">
                    <input type="hidden" name="period_start" value="<?php echo date('Y-01-01'); ?>">
                    <input type="hidden" name="period_end" value="<?php echo date('Y-12-31'); ?>">

                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Rating</label>
                            <div class="flex space-x-2" id="ratingStars">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <button type="button" onclick="setRating(<?php echo $i; ?>)"
                                        class="star-rating text-2xl text-gray-300 hover:text-yellow-400 focus:outline-none"
                                        data-rating="<?php echo $i; ?>">★</button>
                                <?php endfor; ?>
                            </div>
                            <input type="hidden" name="rating" id="ratingValue" value="0">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Feedback</label>
                            <textarea name="feedback" id="reviewFeedback" rows="6"
                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-blue-500"
                                placeholder="Provide detailed feedback on the employee's performance..."></textarea>
                        </div>

                        <div class="flex justify-end space-x-3">
                            <button type="button" onclick="closeReviewModal()"
                                class="px-4 py-2 border border-[hsl(var(--border))] text-[hsl(var(--foreground))] rounded-md hover:bg-[hsl(var(--muted))]">
                                Cancel
                            </button>
                            <button type="submit"
                                class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                Submit Review
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="/HR4_COMPEN&INTELLI/shared/scripts.js"></script>
    <script>
        function openReviewModal(employeeId, reviewId, employeeName) {
            document.getElementById('reviewModalTitle').textContent = 'Performance Review - ' + employeeName;
            document.getElementById('employeeId').value = employeeId;
            document.getElementById('reviewId').value = reviewId || '';

            // Reset form
            document.getElementById('ratingValue').value = '0';
            document.getElementById('reviewFeedback').value = '';
            resetStars();

            document.getElementById('reviewModal').classList.remove('hidden');
        }

        function closeReviewModal() {
            document.getElementById('reviewModal').classList.add('hidden');
        }

        function setRating(rating) {
            document.getElementById('ratingValue').value = rating;
            resetStars();

            const stars = document.querySelectorAll('.star-rating');
            stars.forEach((star, index) => {
                if (index < rating) {
                    star.classList.add('text-yellow-400');
                    star.classList.remove('text-gray-300');
                } else {
                    star.classList.add('text-gray-300');
                    star.classList.remove('text-yellow-400');
                }
            });
        }

        function resetStars() {
            const stars = document.querySelectorAll('.star-rating');
            stars.forEach(star => {
                star.classList.add('text-gray-300');
                star.classList.remove('text-yellow-400');
            });
        }

        // Close modal when clicking outside
        document.getElementById('reviewModal').addEventListener('click', function (e) {
            if (e.target === this) {
                closeReviewModal();
            }
        });
    </script>
</body>

</html>