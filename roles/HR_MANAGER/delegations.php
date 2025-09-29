<?php
// HR Manager - Delegations
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'delegations';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Pagination settings
$recordsPerPage = 10;
$currentPage = isset($_GET['p']) ? max(1, intval($_GET['p'])) : 1;
$offset = ($currentPage - 1) * $recordsPerPage;

// Filter settings
$statusFilter = $_GET['status'] ?? '';
$roleFilter = $_GET['role'] ?? '';
$searchQuery = $_GET['search'] ?? '';

// Auto-expire delegations
$db->query("UPDATE delegations SET status = 'Expired' WHERE status = 'Active' AND end_date < CURDATE()");

// Handle delegation actions
if ($_POST['action'] ?? false) {
    $action = $_POST['action'];
    $delegationId = $_POST['delegation_id'] ?? null;
    $delegateUserId = $_POST['delegate_user_id'] ?? null;
    $delegatedRole = $_POST['delegated_role'] ?? '';
    $startDate = $_POST['start_date'] ?? '';
    $endDate = $_POST['end_date'] ?? '';
    $reason = $_POST['reason'] ?? '';
    $bulkIds = $_POST['bulk_ids'] ?? [];

    // Validation functions
    function validateDelegationDates($startDate, $endDate)
    {
        if (strtotime($startDate) >= strtotime($endDate)) {
            return "End date must be after start date";
        }
        if (strtotime($startDate) < strtotime('today')) {
            return "Start date cannot be in the past";
        }
        return null;
    }

    function checkDelegationConflicts($db, $delegateUserId, $role, $startDate, $endDate, $excludeId = null)
    {
        $excludeClause = $excludeId ? "AND id != ?" : "";
        $params = [$delegateUserId, $role, $startDate, $endDate, $startDate, $endDate];
        if ($excludeId)
            $params[] = $excludeId;

        $conflict = $db->fetchOne("
            SELECT id FROM delegations 
            WHERE to_user_id = ? AND role_granted = ? AND status = 'Active'
            AND ((start_date <= ? AND end_date >= ?) OR (start_date <= ? AND end_date >= ?))
            $excludeClause
        ", $params);

        return $conflict ? "Conflicting delegation already exists for this period" : null;
    }

    if ($action === 'create_delegation' && $delegateUserId && $delegatedRole && $startDate && $endDate) {
        // Validation
        $dateError = validateDelegationDates($startDate, $endDate);
        if ($dateError) {
            $errorMessage = $dateError;
        } else {
            $conflictError = checkDelegationConflicts($db, $delegateUserId, $delegatedRole, $startDate, $endDate);
            if ($conflictError) {
                $errorMessage = $conflictError;
            } else {
                try {
                    $db->query(
                        "INSERT INTO delegations (from_user_id, to_user_id, role_granted, start_date, end_date, status) VALUES (?, ?, ?, ?, ?, 'Active')",
                        [$user['id'], $delegateUserId, $delegatedRole, $startDate, $endDate]
                    );
                    $delegationId = $db->fetchOne("SELECT LAST_INSERT_ID() as id")['id'];
                    $db->query(
                        "INSERT INTO audit_logs (user_id, action_type, table_affected, new_values) VALUES (?, 'INSERT', 'delegations', ?)",
                        [$user['id'], json_encode(['delegation_id' => $delegationId, 'to_user_id' => $delegateUserId, 'role_granted' => $delegatedRole, 'start_date' => $startDate, 'end_date' => $endDate, 'reason' => $reason])]
                    );
                    $successMessage = "Delegation created successfully!";
                } catch (Exception $e) {
                    $errorMessage = "Failed to create delegation: " . $e->getMessage();
                }
            }
        }
    } elseif ($action === 'revoke_delegation' && $delegationId) {
        try {
            $oldDelegation = $db->fetchOne("SELECT * FROM delegations WHERE id = ?", [$delegationId]);
            $db->query("UPDATE delegations SET status = 'Revoked' WHERE id = ?", [$delegationId]);
            $db->query(
                "INSERT INTO audit_logs (user_id, action_type, table_affected, old_values, new_values) VALUES (?, 'UPDATE', 'delegations', ?, ?)",
                [$user['id'], json_encode($oldDelegation), json_encode(['delegation_id' => $delegationId, 'status' => 'Revoked'])]
            );
            $successMessage = "Delegation revoked successfully!";
        } catch (Exception $e) {
            $errorMessage = "Failed to revoke delegation: " . $e->getMessage();
        }
    } elseif ($action === 'extend_delegation' && $delegationId && $endDate) {
        try {
            $oldDelegation = $db->fetchOne("SELECT * FROM delegations WHERE id = ?", [$delegationId]);
            $db->query("UPDATE delegations SET end_date = ? WHERE id = ?", [$endDate, $delegationId]);
            $db->query(
                "INSERT INTO audit_logs (user_id, action_type, table_affected, old_values, new_values) VALUES (?, 'UPDATE', 'delegations', ?, ?)",
                [$user['id'], json_encode($oldDelegation), json_encode(['delegation_id' => $delegationId, 'new_end_date' => $endDate])]
            );
            $successMessage = "Delegation extended successfully!";
        } catch (Exception $e) {
            $errorMessage = "Failed to extend delegation: " . $e->getMessage();
        }
    } elseif ($action === 'bulk_revoke' && !empty($bulkIds)) {
        try {
            $placeholders = str_repeat('?,', count($bulkIds) - 1) . '?';
            $db->query("UPDATE delegations SET status = 'Revoked' WHERE id IN ($placeholders)", $bulkIds);
            $db->query(
                "INSERT INTO audit_logs (user_id, action_type, table_affected, new_values) VALUES (?, 'BULK_UPDATE', 'delegations', ?)",
                [$user['id'], json_encode(['bulk_revoked_ids' => $bulkIds, 'count' => count($bulkIds)])]
            );
            $successMessage = "Bulk revocation completed successfully! " . count($bulkIds) . " delegations revoked.";
        } catch (Exception $e) {
            $errorMessage = "Failed to bulk revoke delegations: " . $e->getMessage();
        }
    }
}

// Build filter conditions
$whereConditions = [];
$params = [];

if ($statusFilter) {
    $whereConditions[] = "d.status = ?";
    $params[] = $statusFilter;
}

if ($roleFilter) {
    $whereConditions[] = "d.role_granted = ?";
    $params[] = $roleFilter;
}

if ($searchQuery) {
    $whereConditions[] = "(CONCAT(edg.first_name, ' ', edg.last_name) LIKE ? OR CONCAT(ede.first_name, ' ', ede.last_name) LIKE ? OR d.role_granted LIKE ?)";
    $searchParam = "%$searchQuery%";
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
}

$whereClause = $whereConditions ? "WHERE " . implode(" AND ", $whereConditions) : "";

// Get total count for pagination
$totalCountQuery = "
    SELECT COUNT(*) as total
    FROM delegations d
    LEFT JOIN users ug ON d.from_user_id = ug.id
    LEFT JOIN users ue ON d.to_user_id = ue.id
    LEFT JOIN employees edg ON ug.employee_id = edg.id
    LEFT JOIN employees ede ON ue.employee_id = ede.id
    $whereClause
";
$totalCount = $db->fetchOne($totalCountQuery, $params)['total'];
$totalPages = ceil($totalCount / $recordsPerPage);

// Get delegations with pagination
$delegationsQuery = "
    SELECT 
        d.id,
        d.role_granted as delegated_role,
        d.start_date,
        d.end_date,
        d.status,
        CONCAT(edg.first_name, ' ', edg.last_name) as delegator_name,
        CONCAT(ede.first_name, ' ', ede.last_name) as delegate_name,
        edg.employee_number as delegator_number,
        ede.employee_number as delegate_number,
        dep.department_name as delegate_department,
        pos.position_title as delegate_position
    FROM delegations d
    LEFT JOIN users ug ON d.from_user_id = ug.id
    LEFT JOIN users ue ON d.to_user_id = ue.id
    LEFT JOIN employees edg ON ug.employee_id = edg.id
    LEFT JOIN employees ede ON ue.employee_id = ede.id
    LEFT JOIN departments dep ON ede.department_id = dep.id
    LEFT JOIN positions pos ON ede.position_id = pos.id
    $whereClause
    ORDER BY d.start_date DESC
    LIMIT $recordsPerPage OFFSET $offset
";
$delegations = $db->fetchAll($delegationsQuery, $params);

// Get delegation statistics
$delegationStats = $db->fetchOne("
    SELECT 
        COUNT(d.id) as total_delegations,
        COUNT(CASE WHEN d.status = 'Active' THEN 1 END) as active_delegations,
        COUNT(CASE WHEN d.status = 'Expired' THEN 1 END) as expired_delegations,
        COUNT(CASE WHEN d.status = 'Revoked' THEN 1 END) as revoked_delegations,
        COUNT(CASE WHEN d.role_granted = 'HR Manager' THEN 1 END) as hr_manager_delegations,
        COUNT(CASE WHEN d.role_granted = 'Department Head' THEN 1 END) as dept_head_delegations,
        COUNT(CASE WHEN d.role_granted = 'Payroll Admin' THEN 1 END) as payroll_admin_delegations,
        COUNT(CASE WHEN d.role_granted = 'Benefits Coordinator' THEN 1 END) as benefits_coord_delegations
    FROM delegations d
");

// Get employees for delegation (list users mapped to employees)
$employees = $db->fetchAll("
    SELECT 
        u.id as id,
        e.employee_number,
        CONCAT(e.first_name, ' ', e.last_name) as full_name,
        p.position_title as position,
        d.department_name
    FROM users u
    LEFT JOIN employees e ON u.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN positions p ON e.position_id = p.id
    WHERE e.status = 'Active'
    ORDER BY e.first_name, e.last_name
");

// Get delegation history
$delegationHistory = $db->fetchAll("
    SELECT 
        d.id,
        d.role_granted as delegated_role,
        d.start_date,
        d.end_date,
        d.status,
        CONCAT(edg.first_name, ' ', edg.last_name) as delegator_name,
        CONCAT(ede.first_name, ' ', ede.last_name) as delegate_name
    FROM delegations d
    LEFT JOIN users ug ON d.from_user_id = ug.id
    LEFT JOIN users ue ON d.to_user_id = ue.id
    LEFT JOIN employees edg ON ug.employee_id = edg.id
    LEFT JOIN employees ede ON ue.employee_id = ede.id
    WHERE d.status IN ('Expired', 'Revoked')
    ORDER BY d.start_date DESC
    LIMIT 20
");

// Get delegation analytics with enhanced metrics
$delegationAnalytics = $db->fetchAll("
    SELECT 
        d.role_granted as delegated_role,
        COUNT(d.id) as total_delegations,
        COUNT(CASE WHEN d.status = 'Active' THEN 1 END) as active_delegations,
        COUNT(CASE WHEN d.status = 'Expired' THEN 1 END) as completed_delegations,
        COUNT(CASE WHEN d.status = 'Revoked' THEN 1 END) as revoked_delegations,
        AVG(DATEDIFF(d.end_date, d.start_date)) as avg_duration_days,
        COUNT(CASE WHEN d.end_date < CURDATE() AND d.status = 'Active' THEN 1 END) as expired_delegations,
        COUNT(CASE WHEN d.end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY) AND d.status = 'Active' THEN 1 END) as expiring_soon,
        COUNT(CASE WHEN d.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN 1 END) as recent_delegations
    FROM delegations d
    GROUP BY d.role_granted
    ORDER BY total_delegations DESC
");

// Get delegation trends for the last 12 months
$delegationTrends = $db->fetchAll("
    SELECT 
        DATE_FORMAT(d.created_at, '%Y-%m') as month,
        COUNT(d.id) as delegation_count,
        COUNT(CASE WHEN d.status = 'Active' THEN 1 END) as active_count,
        COUNT(CASE WHEN d.status = 'Expired' THEN 1 END) as completed_count,
        COUNT(CASE WHEN d.status = 'Revoked' THEN 1 END) as revoked_count
    FROM delegations d
    WHERE d.created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(d.created_at, '%Y-%m')
    ORDER BY month DESC
");

// Get delegation audit trail
$delegationAuditTrail = $db->fetchAll("
    SELECT 
        al.id,
        al.action_type,
        al.timestamp,
        al.old_values,
        al.new_values,
        CONCAT(e.first_name, ' ', e.last_name) as user_name,
        e.employee_number
    FROM audit_logs al
    LEFT JOIN users u ON al.user_id = u.id
    LEFT JOIN employees e ON u.employee_id = e.id
    WHERE al.table_affected = 'delegations'
    ORDER BY al.timestamp DESC
    LIMIT 50
");

// Get delegation trends
$delegationTrends = $db->fetchAll("
    SELECT 
        DATE_FORMAT(d.start_date, '%Y-%m') as month,
        d.role_granted as delegated_role,
        COUNT(d.id) as delegation_count,
        COUNT(CASE WHEN d.status = 'Active' THEN 1 END) as active_count,
        COUNT(CASE WHEN d.status = 'Expired' THEN 1 END) as completed_count
    FROM delegations d
    WHERE d.start_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(d.start_date, '%Y-%m'), d.role_granted
    ORDER BY month DESC, delegation_count DESC
");

// Get delegation performance
$delegationPerformance = $db->fetchAll("
    SELECT 
        e.id,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        d.department_name,
        COUNT(del.id) as total_delegations,
        COUNT(CASE WHEN del.status = 'Expired' THEN 1 END) as completed_delegations,
        COUNT(CASE WHEN del.status = 'Revoked' THEN 1 END) as revoked_delegations,
        AVG(DATEDIFF(del.end_date, del.start_date)) as avg_duration_days,
        COUNT(CASE WHEN del.end_date < CURDATE() AND del.status = 'Active' THEN 1 END) as expired_delegations
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN users u ON u.employee_id = e.id
    LEFT JOIN delegations del ON u.id = del.to_user_id
    WHERE e.status = 'Active'
    GROUP BY e.id, e.first_name, e.last_name, d.department_name
    HAVING total_delegations > 0
    ORDER BY total_delegations DESC
    LIMIT 20
");

// Get delegation compliance
$delegationCompliance = $db->fetchAll("
    SELECT 
        d.role_granted as delegated_role,
        COUNT(d.id) as total_delegations,
        COUNT(CASE WHEN d.status = 'Active' AND d.end_date >= CURDATE() THEN 1 END) as compliant_delegations,
        COUNT(CASE WHEN d.status = 'Active' AND d.end_date < CURDATE() THEN 1 END) as non_compliant_delegations,
        COUNT(CASE WHEN d.status = 'Active' AND d.end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY) THEN 1 END) as expiring_soon,
        ROUND((COUNT(CASE WHEN d.status = 'Active' AND d.end_date >= CURDATE() THEN 1 END) * 100.0 / COUNT(d.id)), 2) as compliance_rate
    FROM delegations d
    GROUP BY d.role_granted
    ORDER BY compliance_rate DESC
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Delegations Management</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/HR4_COMPEN&INTELLI/shared/styles.css">
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        border: "hsl(var(--border))",
                        input: "hsl(var(--input))",
                        ring: "hsl(var(--ring))",
                        background: "hsl(var(--background))",
                        foreground: "hsl(var(--foreground))",
                        primary: {
                            DEFAULT: "hsl(var(--primary))",
                            foreground: "hsl(var(--primary-foreground))",
                        },
                        secondary: {
                            DEFAULT: "hsl(var(--secondary))",
                            foreground: "hsl(var(--secondary-foreground))",
                        },
                        destructive: {
                            DEFAULT: "hsl(var(--destructive))",
                            foreground: "hsl(var(--destructive-foreground))",
                        },
                        muted: {
                            DEFAULT: "hsl(var(--muted))",
                            foreground: "hsl(var(--muted-foreground))",
                        },
                        accent: {
                            DEFAULT: "hsl(var(--accent))",
                            foreground: "hsl(var(--accent-foreground))",
                        },
                        popover: {
                            DEFAULT: "hsl(var(--popover))",
                            foreground: "hsl(var(--popover-foreground))",
                        },
                        card: {
                            DEFAULT: "hsl(var(--card))",
                            foreground: "hsl(var(--card-foreground))",
                        },
                    },
                }
            }
        }
    </script>
</head>

<body class="bg-background text-foreground">
    <div id="app" class="h-screen">
        <div class="h-full flex flex-col">
            <?php echo renderHeader($user, $sidebarCollapsed); ?>
            <div
                class="flex-1 grid <?php echo $sidebarCollapsed ? 'lg:grid-cols-[72px_1fr]' : 'lg:grid-cols-[260px_1fr]'; ?>">
                <?php echo renderSidebar($sidebarItems, $activeId, $sidebarCollapsed); ?>
                <main class="overflow-y-auto">
                    <section class="p-4 lg:p-6 space-y-6 animate-fade-in">
                        <!-- Header Section -->
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                            <div>
                                <h1 class="text-3xl font-bold text-foreground">Delegations Management</h1>
                                <p class="text-muted-foreground mt-1">
                                    Assign temporary roles, set approval chains, monitor delegated actions
                                </p>
                            </div>
                            <div class="flex items-center gap-2">
                                <button onclick="toggleCreateModal()"
                                    class="inline-flex items-center px-4 py-2 bg-primary text-primary-foreground rounded-lg hover:bg-primary/90 transition-colors">
                                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 4v16m8-8H4"></path>
                                    </svg>
                                    New Delegation
                                </button>
                            </div>
                        </div>

                        <!-- Success Message -->
                        <?php if (isset($successMessage)): ?>
                            <div
                                class="bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 text-green-800 dark:text-green-200 px-4 py-3 rounded-lg">
                                <div class="flex items-center">
                                    <svg class="w-5 h-5 mr-2" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd"
                                            d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                                            clip-rule="evenodd"></path>
                                    </svg>
                                    <?php echo htmlspecialchars($successMessage); ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Error Message -->
                        <?php if (isset($errorMessage)): ?>
                            <div
                                class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-red-800 dark:text-red-200 px-4 py-3 rounded-lg">
                                <div class="flex items-center">
                                    <svg class="w-5 h-5 mr-2" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd"
                                            d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z"
                                            clip-rule="evenodd"></path>
                                    </svg>
                                    <?php echo htmlspecialchars($errorMessage); ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Statistics Dashboard -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="bg-card border border-border rounded-xl p-6 hover:shadow-lg transition-shadow">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-muted-foreground">Total Delegations</p>
                                        <p class="text-3xl font-bold text-foreground">
                                            <?php echo $delegationStats['total_delegations'] ?? 0; ?>
                                        </p>
                                        <p class="text-xs text-muted-foreground mt-1">All time</p>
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

                            <div class="bg-card border border-border rounded-xl p-6 hover:shadow-lg transition-shadow">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-muted-foreground">Active</p>
                                        <p class="text-3xl font-bold text-green-600 dark:text-green-400">
                                            <?php echo $delegationStats['active_delegations'] ?? 0; ?>
                                        </p>
                                        <p class="text-xs text-muted-foreground mt-1">Currently active</p>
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

                            <div class="bg-card border border-border rounded-xl p-6 hover:shadow-lg transition-shadow">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-muted-foreground">Expired</p>
                                        <p class="text-3xl font-bold text-yellow-600 dark:text-yellow-400">
                                            <?php echo $delegationStats['expired_delegations'] ?? 0; ?>
                                        </p>
                                        <p class="text-xs text-muted-foreground mt-1">Completed</p>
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

                            <div class="bg-card border border-border rounded-xl p-6 hover:shadow-lg transition-shadow">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-muted-foreground">Revoked</p>
                                        <p class="text-3xl font-bold text-red-600 dark:text-red-400">
                                            <?php echo $delegationStats['revoked_delegations'] ?? 0; ?>
                                        </p>
                                        <p class="text-xs text-muted-foreground mt-1">Cancelled</p>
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

                        <!-- Filters and Search -->
                        <div class="bg-card border border-border rounded-xl p-6">
                            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                                <div class="flex flex-col sm:flex-row gap-4 flex-1">
                                    <!-- Search -->
                                    <div class="relative flex-1">
                                        <svg class="absolute left-3 top-1/2 transform -translate-y-1/2 h-4 w-4 text-muted-foreground"
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                        </svg>
                                        <input type="text" id="searchInput" placeholder="Search delegations..."
                                            value="<?php echo htmlspecialchars($searchQuery); ?>"
                                            class="w-full pl-10 pr-4 py-2 border border-border rounded-lg bg-background text-foreground focus:outline-none focus:ring-2 focus:ring-primary">
                                    </div>

                                    <!-- Status Filter -->
                                    <select id="statusFilter"
                                        class="px-3 py-2 border border-border rounded-lg bg-background text-foreground focus:outline-none focus:ring-2 focus:ring-primary">
                                        <option value="">All Status</option>
                                        <option value="Active" <?php echo $statusFilter === 'Active' ? 'selected' : ''; ?>>Active</option>
                                        <option value="Expired" <?php echo $statusFilter === 'Expired' ? 'selected' : ''; ?>>Expired</option>
                                        <option value="Revoked" <?php echo $statusFilter === 'Revoked' ? 'selected' : ''; ?>>Revoked</option>
                                    </select>

                                    <!-- Role Filter -->
                                    <select id="roleFilter"
                                        class="px-3 py-2 border border-border rounded-lg bg-background text-foreground focus:outline-none focus:ring-2 focus:ring-primary">
                                        <option value="">All Roles</option>
                                        <option value="HR Manager" <?php echo $roleFilter === 'HR Manager' ? 'selected' : ''; ?>>HR Manager</option>
                                        <option value="Department Head" <?php echo $roleFilter === 'Department Head' ? 'selected' : ''; ?>>Department Head</option>
                                        <option value="Payroll Admin" <?php echo $roleFilter === 'Payroll Admin' ? 'selected' : ''; ?>>Payroll Admin</option>
                                        <option value="Benefits Coordinator" <?php echo $roleFilter === 'Benefits Coordinator' ? 'selected' : ''; ?>>Benefits Coordinator</option>
                                        <option value="Leave Approver" <?php echo $roleFilter === 'Leave Approver' ? 'selected' : ''; ?>>Leave Approver</option>
                                        <option value="Performance Reviewer" <?php echo $roleFilter === 'Performance Reviewer' ? 'selected' : ''; ?>>Performance Reviewer</option>
                                    </select>
                                </div>

                                <div class="flex items-center gap-2">
                                    <button onclick="applyFilters()"
                                        class="px-4 py-2 bg-primary text-primary-foreground rounded-lg hover:bg-primary/90 transition-colors">
                                        Apply Filters
                                    </button>
                                    <button onclick="clearFilters()"
                                        class="px-4 py-2 border border-border text-foreground rounded-lg hover:bg-accent transition-colors">
                                        Clear
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Delegations Table -->
                        <div class="bg-card border border-border rounded-xl overflow-hidden">
                            <div class="p-6 border-b border-border">
                                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                                    <div>
                                        <h3 class="text-xl font-semibold text-foreground">Delegations</h3>
                                        <p class="text-sm text-muted-foreground mt-1">
                                            Showing <?php echo count($delegations); ?> of <?php echo $totalCount; ?>
                                            delegations
                                        </p>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <button onclick="toggleBulkActions()" id="bulkActionsBtn"
                                            class="px-3 py-1 text-sm border border-border text-foreground rounded-lg hover:bg-accent transition-colors hidden">
                                            Bulk Actions
                                        </button>
                                        <span class="text-sm text-muted-foreground">Page <?php echo $currentPage; ?> of
                                            <?php echo $totalPages; ?></span>
                                    </div>
                                </div>

                                <!-- Bulk Actions Panel -->
                                <div id="bulkActionsPanel" class="hidden mt-4 p-4 bg-accent/50 rounded-lg">
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-4">
                                            <span class="text-sm text-muted-foreground">Selected: <span
                                                    id="selectedCount">0</span> items</span>
                                            <button onclick="selectAll()"
                                                class="text-sm text-primary hover:text-primary/80">Select All</button>
                                            <button onclick="clearSelection()"
                                                class="text-sm text-muted-foreground hover:text-foreground">Clear
                                                Selection</button>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <button onclick="bulkRevoke()"
                                                class="px-3 py-1 text-sm bg-red-600 text-white rounded-lg hover:bg-red-700 transition-colors">
                                                Revoke Selected
                                            </button>
                                            <button onclick="toggleBulkActions()"
                                                class="px-3 py-1 text-sm border border-border text-foreground rounded-lg hover:bg-accent transition-colors">
                                                Cancel
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="table-container">
                                <table class="min-w-full divide-y divide-border">
                                    <thead class="table-sticky-header">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-muted-foreground uppercase tracking-wider">
                                                <input type="checkbox" id="selectAllCheckbox"
                                                    onchange="toggleSelectAll()" class="rounded border-border">
                                            </th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-muted-foreground uppercase tracking-wider">
                                                Delegator</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-muted-foreground uppercase tracking-wider">
                                                Delegate</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-muted-foreground uppercase tracking-wider">
                                                Role</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-muted-foreground uppercase tracking-wider">
                                                Department</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-muted-foreground uppercase tracking-wider">
                                                Period</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-muted-foreground uppercase tracking-wider">
                                                Status</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-muted-foreground uppercase tracking-wider">
                                                Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-background divide-y divide-border">
                                        <?php if (empty($delegations)): ?>
                                            <tr>
                                                <td colspan="8" class="px-6 py-12 text-center text-muted-foreground">
                                                    <div class="flex flex-col items-center">
                                                        <svg class="w-12 h-12 mb-4 text-muted-foreground" fill="none"
                                                            stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                stroke-width="2"
                                                                d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                                            </path>
                                                        </svg>
                                                        <p class="text-lg font-medium">No delegations found</p>
                                                        <p class="text-sm">Try adjusting your filters or create a new
                                                            delegation</p>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($delegations as $delegation): ?>
                                                <tr class="table-row-hover">
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <input type="checkbox" class="delegation-checkbox rounded border-border"
                                                            value="<?php echo $delegation['id']; ?>"
                                                            onchange="updateSelection()">
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <div class="flex items-center">
                                                            <div
                                                                class="h-8 w-8 rounded-full bg-primary/10 flex items-center justify-center mr-3">
                                                                <span class="text-sm font-medium text-primary">
                                                                    <?php echo strtoupper(substr($delegation['delegator_name'], 0, 2)); ?>
                                                                </span>
                                                            </div>
                                                            <div>
                                                                <div class="text-sm font-medium text-foreground">
                                                                    <?php echo htmlspecialchars($delegation['delegator_name']); ?>
                                                                </div>
                                                                <div class="text-xs text-muted-foreground">
                                                                    <?php echo htmlspecialchars($delegation['delegator_number']); ?>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <div class="flex items-center">
                                                            <div
                                                                class="h-8 w-8 rounded-full bg-secondary/10 flex items-center justify-center mr-3">
                                                                <span class="text-sm font-medium text-secondary-foreground">
                                                                    <?php echo strtoupper(substr($delegation['delegate_name'], 0, 2)); ?>
                                                                </span>
                                                            </div>
                                                            <div>
                                                                <div class="text-sm font-medium text-foreground">
                                                                    <?php echo htmlspecialchars($delegation['delegate_name']); ?>
                                                                </div>
                                                                <div class="text-xs text-muted-foreground">
                                                                    <?php echo htmlspecialchars($delegation['delegate_number']); ?>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400">
                                                            <?php echo htmlspecialchars($delegation['delegated_role']); ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-foreground">
                                                        <?php echo htmlspecialchars($delegation['delegate_department'] ?? 'N/A'); ?>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-muted-foreground">
                                                        <div class="flex flex-col">
                                                            <span><?php echo date('M d', strtotime($delegation['start_date'])); ?>
                                                                -
                                                                <?php echo date('M d, Y', strtotime($delegation['end_date'])); ?></span>
                                                            <span class="text-xs">
                                                                <?php
                                                                $daysLeft = (strtotime($delegation['end_date']) - time()) / (60 * 60 * 24);
                                                                if ($daysLeft > 0) {
                                                                    echo ceil($daysLeft) . ' days left';
                                                                } else {
                                                                    echo 'Expired';
                                                                }
                                                                ?>
                                                            </span>
                                                        </div>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <?php
                                                        $statusClass = '';
                                                        switch ($delegation['status']) {
                                                            case 'Active':
                                                                $statusClass = 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400';
                                                                break;
                                                            case 'Expired':
                                                                $statusClass = 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400';
                                                                break;
                                                            case 'Revoked':
                                                                $statusClass = 'bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400';
                                                                break;
                                                            default:
                                                                $statusClass = 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
                                                        }
                                                        ?>
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                            <?php echo $delegation['status']; ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                        <div class="flex items-center gap-2">
                                                            <button onclick="viewDelegation(<?php echo $delegation['id']; ?>)"
                                                                class="text-primary hover:text-primary/80 transition-colors"
                                                                title="View Details">
                                                                <svg class="w-4 h-4" fill="none" stroke="currentColor"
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
                                                            <?php if ($delegation['status'] === 'Active'): ?>
                                                                <button onclick="extendDelegation(<?php echo $delegation['id']; ?>)"
                                                                    class="text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300 transition-colors"
                                                                    title="Extend">
                                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                                        viewBox="0 0 24 24">
                                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                                            stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                                                                    </svg>
                                                                </button>
                                                                <button onclick="revokeDelegation(<?php echo $delegation['id']; ?>)"
                                                                    class="text-red-600 hover:text-red-800 dark:text-red-400 dark:hover:text-red-300 transition-colors"
                                                                    title="Revoke">
                                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor"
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

                            <!-- Pagination -->
                            <?php if ($totalPages > 1): ?>
                                <div class="pagination-container">
                                    <div class="pagination-info">
                                        Showing <?php echo (($currentPage - 1) * $recordsPerPage) + 1; ?> to
                                        <?php echo min($currentPage * $recordsPerPage, $totalCount); ?> of
                                        <?php echo $totalCount; ?> results
                                    </div>
                                    <div class="pagination-controls">
                                        <?php if ($currentPage > 1): ?>
                                            <a href="?page=delegations&p=<?php echo $currentPage - 1; ?>&status=<?php echo urlencode($statusFilter); ?>&role=<?php echo urlencode($roleFilter); ?>&search=<?php echo urlencode($searchQuery); ?>"
                                                class="pagination-btn">Previous</a>
                                        <?php endif; ?>

                                        <?php for ($i = max(1, $currentPage - 2); $i <= min($totalPages, $currentPage + 2); $i++): ?>
                                            <a href="?page=delegations&p=<?php echo $i; ?>&status=<?php echo urlencode($statusFilter); ?>&role=<?php echo urlencode($roleFilter); ?>&search=<?php echo urlencode($searchQuery); ?>"
                                                class="pagination-btn <?php echo $i === $currentPage ? 'active' : ''; ?>"><?php echo $i; ?></a>
                                        <?php endfor; ?>

                                        <?php if ($currentPage < $totalPages): ?>
                                            <a href="?page=delegations&p=<?php echo $currentPage + 1; ?>&status=<?php echo urlencode($statusFilter); ?>&role=<?php echo urlencode($roleFilter); ?>&search=<?php echo urlencode($searchQuery); ?>"
                                                class="pagination-btn">Next</a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Analytics Dashboard -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Delegation Analytics by Role -->
                            <div class="bg-card border border-border rounded-xl overflow-hidden">
                                <div class="p-6 border-b border-border">
                                    <h3 class="text-lg font-semibold text-foreground">Analytics by Role</h3>
                                    <p class="text-sm text-muted-foreground mt-1">Delegation statistics by role type</p>
                                </div>
                                <div class="p-6">
                                    <div class="space-y-4">
                                        <?php foreach ($delegationAnalytics as $analytics): ?>
                                            <div class="flex items-center justify-between p-4 bg-accent/50 rounded-lg">
                                                <div>
                                                    <h4 class="font-medium text-foreground">
                                                        <?php echo htmlspecialchars($analytics['delegated_role']); ?>
                                                    </h4>
                                                    <p class="text-sm text-muted-foreground">Total:
                                                        <?php echo $analytics['total_delegations'] ?? 0; ?> | Avg Duration:
                                                        <?php echo number_format($analytics['avg_duration_days'] ?? 0, 1); ?>
                                                        days
                                                    </p>
                                                </div>
                                                <div class="text-right">
                                                    <div class="flex items-center gap-4">
                                                        <div class="text-center">
                                                            <div
                                                                class="text-lg font-bold text-green-600 dark:text-green-400">
                                                                <?php echo $analytics['active_delegations'] ?? 0; ?>
                                                            </div>
                                                            <div class="text-xs text-muted-foreground">Active</div>
                                                        </div>
                                                        <div class="text-center">
                                                            <div
                                                                class="text-lg font-bold text-yellow-600 dark:text-yellow-400">
                                                                <?php echo $analytics['completed_delegations'] ?? 0; ?>
                                                            </div>
                                                            <div class="text-xs text-muted-foreground">Completed</div>
                                                        </div>
                                                        <div class="text-center">
                                                            <div class="text-lg font-bold text-red-600 dark:text-red-400">
                                                                <?php echo $analytics['revoked_delegations'] ?? 0; ?>
                                                            </div>
                                                            <div class="text-xs text-muted-foreground">Revoked</div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>

                            <!-- Delegation Trends -->
                            <div class="bg-card border border-border rounded-xl overflow-hidden">
                                <div class="p-6 border-b border-border">
                                    <h3 class="text-lg font-semibold text-foreground">Monthly Trends</h3>
                                    <p class="text-sm text-muted-foreground mt-1">Delegation activity over the last 12
                                        months</p>
                                </div>
                                <div class="p-6">
                                    <div class="space-y-3">
                                        <?php foreach (array_slice($delegationTrends, 0, 6) as $trend): ?>
                                            <div class="flex items-center justify-between p-3 bg-accent/50 rounded-lg">
                                                <div>
                                                    <h4 class="font-medium text-foreground">
                                                        <?php echo date('M Y', strtotime($trend['month'] . '-01')); ?>
                                                    </h4>
                                                    <p class="text-sm text-muted-foreground">Total:
                                                        <?php echo $trend['delegation_count'] ?? 0; ?>
                                                    </p>
                                                </div>
                                                <div class="flex items-center gap-3">
                                                    <div class="text-center">
                                                        <div class="text-sm font-bold text-green-600 dark:text-green-400">
                                                            <?php echo $trend['active_count'] ?? 0; ?>
                                                        </div>
                                                        <div class="text-xs text-muted-foreground">Active</div>
                                                    </div>
                                                    <div class="text-center">
                                                        <div class="text-sm font-bold text-yellow-600 dark:text-yellow-400">
                                                            <?php echo $trend['completed_count'] ?? 0; ?>
                                                        </div>
                                                        <div class="text-xs text-muted-foreground">Completed</div>
                                                    </div>
                                                    <div class="text-center">
                                                        <div class="text-sm font-bold text-red-600 dark:text-red-400">
                                                            <?php echo $trend['revoked_count'] ?? 0; ?>
                                                        </div>
                                                        <div class="text-xs text-muted-foreground">Revoked</div>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Delegation History & Audit Trail -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Recent Delegations -->
                            <div class="bg-card border border-border rounded-xl overflow-hidden">
                                <div class="p-6 border-b border-border">
                                    <h3 class="text-lg font-semibold text-foreground">Recent Delegations</h3>
                                    <p class="text-sm text-muted-foreground mt-1">Latest delegation activities</p>
                                </div>
                                <div class="p-6">
                                    <div class="space-y-3">
                                        <?php foreach (array_slice($delegationHistory, 0, 8) as $history): ?>
                                            <div class="flex items-center justify-between p-3 bg-accent/50 rounded-lg">
                                                <div class="flex items-center">
                                                    <div
                                                        class="h-8 w-8 rounded-full bg-secondary/10 flex items-center justify-center mr-3">
                                                        <span class="text-sm font-medium text-secondary-foreground">
                                                            <?php echo strtoupper(substr($history['delegate_name'], 0, 2)); ?>
                                                        </span>
                                                    </div>
                                                    <div>
                                                        <h4 class="font-medium text-foreground">
                                                            <?php echo htmlspecialchars($history['delegate_name']); ?>
                                                        </h4>
                                                        <p class="text-sm text-muted-foreground">
                                                            <?php echo htmlspecialchars($history['delegated_role']); ?>
                                                        </p>
                                                    </div>
                                                </div>
                                                <div class="text-right">
                                                    <div class="text-sm font-medium text-foreground">
                                                        <?php echo date('M d', strtotime($history['start_date'])); ?>
                                                    </div>
                                                    <div class="text-xs text-muted-foreground">
                                                        <?php echo $history['status']; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>

                            <!-- Audit Trail -->
                            <div class="bg-card border border-border rounded-xl overflow-hidden">
                                <div class="p-6 border-b border-border">
                                    <h3 class="text-lg font-semibold text-foreground">Audit Trail</h3>
                                    <p class="text-sm text-muted-foreground mt-1">Recent delegation changes</p>
                                </div>
                                <div class="p-6">
                                    <div class="space-y-3 max-h-96 overflow-y-auto">
                                        <?php foreach (array_slice($delegationAuditTrail, 0, 10) as $audit): ?>
                                            <div class="flex items-start justify-between p-3 bg-accent/50 rounded-lg">
                                                <div class="flex items-start">
                                                    <div
                                                        class="h-8 w-8 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center mr-3 mt-1">
                                                        <svg class="w-4 h-4 text-blue-600 dark:text-blue-400" fill="none"
                                                            stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                stroke-width="2"
                                                                d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                                            </path>
                                                        </svg>
                                                    </div>
                                                    <div>
                                                        <h4 class="font-medium text-foreground">
                                                            <?php echo htmlspecialchars($audit['user_name']); ?>
                                                        </h4>
                                                        <p class="text-sm text-muted-foreground">
                                                            <?php echo ucfirst(strtolower($audit['action_type'])); ?>
                                                            delegation
                                                        </p>
                                                    </div>
                                                </div>
                                                <div class="text-right">
                                                    <div class="text-sm font-medium text-foreground">
                                                        <?php echo date('M d, H:i', strtotime($audit['timestamp'])); ?>
                                                    </div>
                                                    <div class="text-xs text-muted-foreground">
                                                        <?php echo $audit['employee_number']; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Compliance Overview -->
                        <div class="bg-card border border-border rounded-xl overflow-hidden">
                            <div class="p-6 border-b border-border">
                                <h3 class="text-lg font-semibold text-foreground">Compliance Overview</h3>
                                <p class="text-sm text-muted-foreground mt-1">Delegation compliance by role type</p>
                            </div>
                            <div class="p-6">
                                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                                    <?php foreach ($delegationCompliance as $compliance): ?>
                                        <div class="p-4 bg-accent/50 rounded-lg">
                                            <div class="flex items-center justify-between mb-2">
                                                <h4 class="font-medium text-foreground">
                                                    <?php echo htmlspecialchars($compliance['delegated_role']); ?>
                                                </h4>
                                                <span
                                                    class="text-sm font-bold text-primary"><?php echo number_format($compliance['compliance_rate'] ?? 0, 1); ?>%</span>
                                            </div>
                                            <div class="space-y-2">
                                                <div class="flex justify-between text-sm">
                                                    <span class="text-muted-foreground">Compliant:</span>
                                                    <span
                                                        class="text-green-600 dark:text-green-400 font-medium"><?php echo $compliance['compliant_delegations'] ?? 0; ?></span>
                                                </div>
                                                <div class="flex justify-between text-sm">
                                                    <span class="text-muted-foreground">Non-Compliant:</span>
                                                    <span
                                                        class="text-red-600 dark:text-red-400 font-medium"><?php echo $compliance['non_compliant_delegations'] ?? 0; ?></span>
                                                </div>
                                                <div class="flex justify-between text-sm">
                                                    <span class="text-muted-foreground">Expiring Soon:</span>
                                                    <span
                                                        class="text-yellow-600 dark:text-yellow-400 font-medium"><?php echo $compliance['expiring_soon'] ?? 0; ?></span>
                                                </div>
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

    <!-- Create Delegation Modal -->
    <div id="createModal" class="fixed inset-0 bg-black/50 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-card border border-border rounded-xl p-6 w-full max-w-2xl max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-xl font-semibold text-foreground">Create New Delegation</h3>
                <button onclick="toggleCreateModal()" class="text-muted-foreground hover:text-foreground">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12">
                        </path>
                    </svg>
                </button>
            </div>

            <form method="POST" action="?page=delegations&p=<?php echo $currentPage; ?>" class="space-y-4">
                <input type="hidden" name="action" value="create_delegation">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-foreground mb-2">Delegate To</label>
                        <select name="delegate_user_id" required
                            class="w-full px-3 py-2 border border-border rounded-lg bg-background text-foreground focus:outline-none focus:ring-2 focus:ring-primary">
                            <option value="">Select Employee</option>
                            <?php foreach ($employees as $employee): ?>
                                <option value="<?php echo $employee['id']; ?>">
                                    <?php echo htmlspecialchars($employee['full_name'] . ' (' . $employee['employee_number'] . ') - ' . $employee['department_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-foreground mb-2">Delegated Role</label>
                        <select name="delegated_role" required
                            class="w-full px-3 py-2 border border-border rounded-lg bg-background text-foreground focus:outline-none focus:ring-2 focus:ring-primary">
                            <option value="">Select Role</option>
                            <option value="HR Manager">HR Manager</option>
                            <option value="Department Head">Department Head</option>
                            <option value="Payroll Admin">Payroll Admin</option>
                            <option value="Benefits Coordinator">Benefits Coordinator</option>
                            <option value="Leave Approver">Leave Approver</option>
                            <option value="Performance Reviewer">Performance Reviewer</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-foreground mb-2">Start Date</label>
                        <input type="date" name="start_date" required
                            class="w-full px-3 py-2 border border-border rounded-lg bg-background text-foreground focus:outline-none focus:ring-2 focus:ring-primary">
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-foreground mb-2">End Date</label>
                        <input type="date" name="end_date" required
                            class="w-full px-3 py-2 border border-border rounded-lg bg-background text-foreground focus:outline-none focus:ring-2 focus:ring-primary">
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-foreground mb-2">Reason</label>
                    <textarea name="reason" rows="3" placeholder="Reason for delegation..."
                        class="w-full px-3 py-2 border border-border rounded-lg bg-background text-foreground focus:outline-none focus:ring-2 focus:ring-primary"></textarea>
                </div>

                <div class="flex justify-end gap-3 pt-4">
                    <button type="button" onclick="toggleCreateModal()"
                        class="px-4 py-2 border border-border text-foreground rounded-lg hover:bg-accent transition-colors">
                        Cancel
                    </button>
                    <button type="submit"
                        class="px-4 py-2 bg-primary text-primary-foreground rounded-lg hover:bg-primary/90 transition-colors">
                        Create Delegation
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Extend Delegation Modal -->
    <div id="extendModal" class="fixed inset-0 bg-black/50 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-card border border-border rounded-xl p-6 w-full max-w-md">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-xl font-semibold text-foreground">Extend Delegation</h3>
                <button onclick="toggleExtendModal()" class="text-muted-foreground hover:text-foreground">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12">
                        </path>
                    </svg>
                </button>
            </div>

            <form method="POST" action="?page=delegations&p=<?php echo $currentPage; ?>" class="space-y-4">
                <input type="hidden" name="action" value="extend_delegation">
                <input type="hidden" name="delegation_id" id="extendDelegationId">

                <div>
                    <label class="block text-sm font-medium text-foreground mb-2">New End Date</label>
                    <input type="date" name="end_date" required
                        class="w-full px-3 py-2 border border-border rounded-lg bg-background text-foreground focus:outline-none focus:ring-2 focus:ring-primary">
                </div>

                <div class="flex justify-end gap-3 pt-4">
                    <button type="button" onclick="toggleExtendModal()"
                        class="px-4 py-2 border border-border text-foreground rounded-lg hover:bg-accent transition-colors">
                        Cancel
                    </button>
                    <button type="submit"
                        class="px-4 py-2 bg-primary text-primary-foreground rounded-lg hover:bg-primary/90 transition-colors">
                        Extend Delegation
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- View Delegation Modal -->
    <div id="viewModal" class="fixed inset-0 bg-black/50 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-card border border-border rounded-xl p-6 w-full max-w-2xl">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-xl font-semibold text-foreground">Delegation Details</h3>
                <button onclick="toggleViewModal()" class="text-muted-foreground hover:text-foreground">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12">
                        </path>
                    </svg>
                </button>
            </div>

            <div id="delegationDetails" class="space-y-4">
                <!-- Details will be loaded here -->
            </div>
        </div>
    </div>

    <script src="/HR4_COMPEN&INTELLI/shared/scripts.js"></script>
    <script>
        // Modal functions
        function toggleCreateModal() {
            const modal = document.getElementById('createModal');
            modal.classList.toggle('hidden');
        }

        function toggleExtendModal() {
            const modal = document.getElementById('extendModal');
            modal.classList.toggle('hidden');
        }

        function toggleViewModal() {
            const modal = document.getElementById('viewModal');
            modal.classList.toggle('hidden');
        }

        // Filter functions
        function applyFilters() {
            const search = document.getElementById('searchInput').value;
            const status = document.getElementById('statusFilter').value;
            const role = document.getElementById('roleFilter').value;

            const params = new URLSearchParams();
            params.append('page', 'delegations'); // Preserve the routing parameter
            if (search) params.append('search', search);
            if (status) params.append('status', status);
            if (role) params.append('role', role);
            // Reset to page 1 when applying filters
            params.append('p', '1');

            window.location.href = '?' + params.toString();
        }

        function clearFilters() {
            document.getElementById('searchInput').value = '';
            document.getElementById('statusFilter').value = '';
            document.getElementById('roleFilter').value = '';
            window.location.href = '?page=delegations&p=1';
        }

        // Delegation actions
        function viewDelegation(delegationId) {
            // For now, show a simple alert. In a real implementation, you'd fetch the details via AJAX
            alert('View delegation details for ID: ' + delegationId);
            toggleViewModal();
        }

        function extendDelegation(delegationId) {
            document.getElementById('extendDelegationId').value = delegationId;
            toggleExtendModal();
        }

        function revokeDelegation(delegationId) {
            if (confirm('Are you sure you want to revoke this delegation? This action cannot be undone.')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = window.location.pathname + '?page=delegations&p=' + <?php echo $currentPage; ?>;
                form.innerHTML = `
                    <input type="hidden" name="action" value="revoke_delegation">
                    <input type="hidden" name="delegation_id" value="${delegationId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        // Close modals when clicking outside
        document.addEventListener('click', function (event) {
            const modals = ['createModal', 'extendModal', 'viewModal'];
            modals.forEach(modalId => {
                const modal = document.getElementById(modalId);
                if (event.target === modal) {
                    modal.classList.add('hidden');
                }
            });
        });

        // Auto-hide success message after 5 seconds
        setTimeout(() => {
            const successMessage = document.querySelector('.bg-green-50, .bg-green-900\\/20');
            if (successMessage) {
                successMessage.style.opacity = '0';
                setTimeout(() => successMessage.remove(), 300);
            }
        }, 5000);

        // Enhanced bulk operations functionality
        let selectedDelegations = new Set();
        let bulkActionsVisible = false;

        function toggleBulkActions() {
            bulkActionsVisible = !bulkActionsVisible;
            const panel = document.getElementById('bulkActionsPanel');
            const btn = document.getElementById('bulkActionsBtn');

            if (bulkActionsVisible) {
                panel.classList.remove('hidden');
                btn.classList.remove('hidden');
            } else {
                panel.classList.add('hidden');
                btn.classList.add('hidden');
                clearSelection();
            }
        }

        function updateSelection() {
            const checkboxes = document.querySelectorAll('.delegation-checkbox');
            selectedDelegations.clear();

            checkboxes.forEach(checkbox => {
                if (checkbox.checked) {
                    selectedDelegations.add(checkbox.value);
                }
            });

            document.getElementById('selectedCount').textContent = selectedDelegations.size;

            // Show/hide bulk actions button
            const bulkBtn = document.getElementById('bulkActionsBtn');
            if (selectedDelegations.size > 0) {
                bulkBtn.classList.remove('hidden');
            } else if (!bulkActionsVisible) {
                bulkBtn.classList.add('hidden');
            }
        }

        function toggleSelectAll() {
            const selectAllCheckbox = document.getElementById('selectAllCheckbox');
            const checkboxes = document.querySelectorAll('.delegation-checkbox');

            checkboxes.forEach(checkbox => {
                checkbox.checked = selectAllCheckbox.checked;
            });

            updateSelection();
        }

        function selectAll() {
            const checkboxes = document.querySelectorAll('.delegation-checkbox');
            checkboxes.forEach(checkbox => {
                checkbox.checked = true;
            });
            document.getElementById('selectAllCheckbox').checked = true;
            updateSelection();
        }

        function clearSelection() {
            const checkboxes = document.querySelectorAll('.delegation-checkbox');
            checkboxes.forEach(checkbox => {
                checkbox.checked = false;
            });
            document.getElementById('selectAllCheckbox').checked = false;
            updateSelection();
        }

        function bulkRevoke() {
            if (selectedDelegations.size === 0) {
                alert('Please select delegations to revoke.');
                return;
            }

            if (confirm(`Are you sure you want to revoke ${selectedDelegations.size} delegation(s)? This action cannot be undone.`)) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = window.location.pathname + '?page=delegations&p=' + <?php echo $currentPage; ?>;

                let bulkIdsInput = '';
                selectedDelegations.forEach(id => {
                    bulkIdsInput += `<input type="hidden" name="bulk_ids[]" value="${id}">`;
                });

                form.innerHTML = `
                    <input type="hidden" name="action" value="bulk_revoke">
                    ${bulkIdsInput}
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        // Enhanced form validation
        function validateDelegationForm() {
            const startDate = document.getElementById('start_date').value;
            const endDate = document.getElementById('end_date').value;
            const delegateUserId = document.getElementById('delegate_user_id').value;
            const delegatedRole = document.getElementById('delegated_role').value;

            if (!delegateUserId) {
                alert('Please select a delegate.');
                return false;
            }

            if (!delegatedRole) {
                alert('Please enter a role to delegate.');
                return false;
            }

            if (!startDate || !endDate) {
                alert('Please select both start and end dates.');
                return false;
            }

            if (new Date(startDate) >= new Date(endDate)) {
                alert('End date must be after start date.');
                return false;
            }

            if (new Date(startDate) < new Date()) {
                alert('Start date cannot be in the past.');
                return false;
            }

            return true;
        }

        // Enhanced date picker functionality
        function setMinDate() {
            const startDateInput = document.getElementById('start_date');
            const endDateInput = document.getElementById('end_date');

            if (startDateInput && endDateInput) {
                startDateInput.addEventListener('change', function () {
                    endDateInput.min = this.value;
                });
            }
        }

        // Initialize enhanced functionality
        document.addEventListener('DOMContentLoaded', function () {
            setMinDate();

            // Add keyboard shortcuts
            document.addEventListener('keydown', function (e) {
                if (e.ctrlKey || e.metaKey) {
                    switch (e.key) {
                        case 'n':
                            e.preventDefault();
                            openCreateModal();
                            break;
                        case 'a':
                            if (bulkActionsVisible) {
                                e.preventDefault();
                                selectAll();
                            }
                            break;
                    }
                }
            });
        });

        // Real-time status updates
        function updateDelegationStatus() {
            const statusElements = document.querySelectorAll('.status-badge');
            statusElements.forEach(element => {
                const endDate = element.dataset.endDate;
                const status = element.dataset.status;

                if (status === 'Active' && endDate && new Date(endDate) < new Date()) {
                    element.textContent = 'Expired';
                    element.className = element.className.replace('bg-green-100 text-green-800', 'bg-yellow-100 text-yellow-800');
                }
            });
        }

        // Update status every minute
        setInterval(updateDelegationStatus, 60000);

        // Auto-refresh every 5 minutes to update expired delegations
        setInterval(function () {
            if (document.visibilityState === 'visible') {
                location.reload();
            }
        }, 300000); // 5 minutes
    </script>
</body>

</html>