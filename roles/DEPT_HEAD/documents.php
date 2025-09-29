<?php
// Department Head - Department Documents
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'documents';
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
    $deptHead = $db->fetchOne("SELECT id as department_id, department_name FROM departments LIMIT 1");
}

$departmentId = $deptHead['department_id'] ?? 1;

// Get documents
$documents = $db->fetchAll("
    SELECT 
        d.id,
        d.title,
        d.description,
        d.category,
        d.document_type,
        d.created_at,
        CONCAT(e.first_name, ' ', e.last_name) as uploaded_by_name
    FROM documents d
    LEFT JOIN users u ON d.uploaded_by = u.id
    LEFT JOIN employees e ON u.employee_id = e.id
    WHERE d.department_id = ?
    ORDER BY d.created_at DESC
", [$departmentId]);

// Get document statistics
$docStats = $db->fetchOne("
    SELECT 
        COUNT(*) as total_documents,
        COUNT(CASE WHEN category = 'Policy' THEN 1 END) as policy_documents,
        COUNT(CASE WHEN category = 'Notice' THEN 1 END) as notice_documents,
        COUNT(CASE WHEN category = 'Form' THEN 1 END) as form_documents
    FROM documents
    WHERE department_id = ?
", [$departmentId]);

// Get recent documents
$recentDocuments = $db->fetchAll("
    SELECT 
        d.id,
        d.title,
        d.category,
        d.created_at,
        CONCAT(e.first_name, ' ', e.last_name) as uploaded_by_name
    FROM documents d
    LEFT JOIN users u ON d.uploaded_by = u.id
    LEFT JOIN employees e ON u.employee_id = e.id
    WHERE d.department_id = ?
    ORDER BY d.created_at DESC
    LIMIT 5
", [$departmentId]);

// Get document categories
$documentCategories = $db->fetchAll("
    SELECT 
        category,
        COUNT(*) as count
    FROM documents
    WHERE department_id = ?
    GROUP BY category
    ORDER BY count DESC
", [$departmentId]);

// Get document access logs
$accessLogs = $db->fetchAll("
    SELECT 
        dal.id,
        dal.accessed_at,
        d.title as document_title,
        CONCAT(e.first_name, ' ', e.last_name) as accessed_by_name
    FROM document_access_logs dal
    JOIN documents d ON dal.document_id = d.id
    LEFT JOIN users u ON dal.user_id = u.id
    LEFT JOIN employees e ON u.employee_id = e.id
    WHERE d.department_id = ?
    ORDER BY dal.accessed_at DESC
    LIMIT 10
", [$departmentId]);

// Get document compliance status
$complianceStatus = $db->fetchOne("
    SELECT 
        COUNT(*) as total_documents,
        COUNT(CASE WHEN d.is_required = 1 THEN 1 END) as required_documents,
        COUNT(CASE WHEN d.is_required = 1 AND dal.id IS NOT NULL THEN 1 END) as accessed_required_docs,
        COUNT(CASE WHEN d.is_required = 1 AND dal.id IS NULL THEN 1 END) as unaccessed_required_docs
    FROM documents d
    LEFT JOIN document_access_logs dal ON d.id = dal.document_id
    WHERE d.department_id = ?
", [$departmentId]);

// Get document types
$documentTypes = $db->fetchAll("
    SELECT 
        document_type,
        COUNT(*) as count
    FROM documents
    WHERE department_id = ?
    GROUP BY document_type
    ORDER BY count DESC
", [$departmentId]);

// Get department-specific policies
$departmentPolicies = $db->fetchAll("
    SELECT 
        d.id,
        d.title,
        d.description,
        d.created_at,
        d.is_required,
        CONCAT(e.first_name, ' ', e.last_name) as uploaded_by_name
    FROM documents d
    LEFT JOIN users u ON d.uploaded_by = u.id
    LEFT JOIN employees e ON u.employee_id = e.id
    WHERE d.department_id = ? AND d.category = 'Policy'
    ORDER BY d.created_at DESC
", [$departmentId]);

// Get recent notices
$recentNotices = $db->fetchAll("
    SELECT 
        d.id,
        d.title,
        d.description,
        d.created_at,
        CONCAT(e.first_name, ' ', e.last_name) as uploaded_by_name
    FROM documents d
    LEFT JOIN users u ON d.uploaded_by = u.id
    LEFT JOIN employees e ON u.employee_id = e.id
    WHERE d.department_id = ? AND d.category = 'Notice'
    ORDER BY d.created_at DESC
    LIMIT 5
", [$departmentId]);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Department Documents</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Department Documents</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                <?php echo htmlspecialchars($deptHead['department_name'] ?? 'Department'); ?> -
                                Access HR-issued documents relevant to the department (policies, notices)
                            </p>
                        </div>

                        <!-- Document Statistics -->
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-blue-600 dark:text-blue-400">
                                        <?php echo $docStats['total_documents'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Total</div>
                                </div>
                            </div>
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-green-600 dark:text-green-400">
                                        <?php echo $docStats['policy_documents'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Policies</div>
                                </div>
                            </div>
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-orange-600 dark:text-orange-400">
                                        <?php echo $docStats['notice_documents'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Notices</div>
                                </div>
                            </div>
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                <div class="text-center">
                                    <div class="text-2xl font-bold text-purple-600 dark:text-purple-400">
                                        <?php echo $docStats['form_documents'] ?? 0; ?>
                                    </div>
                                    <div class="text-xs text-[hsl(var(--muted-foreground))]">Forms</div>
                                </div>
                            </div>
                        </div>

                        <!-- Document Compliance Status -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Document Compliance
                                Status</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Total Documents</p>
                                    <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo $complianceStatus['total_documents'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Required Documents</p>
                                    <p class="text-2xl font-bold text-orange-600 dark:text-orange-400">
                                        <?php echo $complianceStatus['required_documents'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Accessed Required</p>
                                    <p class="text-2xl font-bold text-green-600 dark:text-green-400">
                                        <?php echo $complianceStatus['accessed_required_docs'] ?? 0; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Unaccessed Required</p>
                                    <p class="text-2xl font-bold text-red-600 dark:text-red-400">
                                        <?php echo $complianceStatus['unaccessed_required_docs'] ?? 0; ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Document Categories -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Document Categories
                            </h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                                <?php foreach ($documentCategories as $category): ?>
                                    <div class="text-center">
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo htmlspecialchars($category['category']); ?>
                                        </p>
                                        <p class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $category['count']; ?>
                                        </p>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Department Policies -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Department Policies
                            </h3>
                            <div class="space-y-3">
                                <?php foreach ($departmentPolicies as $policy): ?>
                                    <div class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                        <div class="flex items-center space-x-3">
                                            <div
                                                class="h-8 w-8 rounded-full bg-green-100 dark:bg-green-900/20 flex items-center justify-center">
                                                <svg class="h-4 w-4 text-green-600 dark:text-green-400" fill="none"
                                                    stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                                    </path>
                                                </svg>
                                            </div>
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($policy['title']); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($policy['description']); ?>
                                                </p>
                                            </div>
                                        </div>
                                        <div class="text-right">
                                            <?php if ($policy['is_required']): ?>
                                                <span
                                                    class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-red-100 text-red-800 dark:bg-red-900/20 dark:text-red-400">
                                                    Required
                                                </span>
                                            <?php else: ?>
                                                <span
                                                    class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400">
                                                    Optional
                                                </span>
                                            <?php endif; ?>
                                            <p class="text-xs text-[hsl(var(--muted-foreground))] mt-1">
                                                <?php echo date('M j, Y', strtotime($policy['created_at'])); ?>
                                            </p>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Recent Notices -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Recent Notices</h3>
                            <div class="space-y-3">
                                <?php foreach ($recentNotices as $notice): ?>
                                    <div class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                        <div class="flex items-center space-x-3">
                                            <div
                                                class="h-8 w-8 rounded-full bg-orange-100 dark:bg-orange-900/20 flex items-center justify-center">
                                                <svg class="h-4 w-4 text-orange-600 dark:text-orange-400" fill="none"
                                                    stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M15 17h5l-5 5v-5zM4 19h6v-6H4v6zM4 5h6V1H4v4zM15 5h5V1h-5v4z">
                                                    </path>
                                                </svg>
                                            </div>
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($notice['title']); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($notice['description']); ?>
                                                </p>
                                            </div>
                                        </div>
                                        <div class="text-right">
                                            <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                <?php echo date('M j, Y', strtotime($notice['created_at'])); ?>
                                            </p>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Document Access Logs -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Recent Document Access
                            </h3>
                            <div class="space-y-3">
                                <?php foreach ($accessLogs as $log): ?>
                                    <div class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                        <div class="flex items-center space-x-3">
                                            <div
                                                class="h-8 w-8 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                                <svg class="h-4 w-4 text-blue-600 dark:text-blue-400" fill="none"
                                                    stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z">
                                                    </path>
                                                </svg>
                                            </div>
                                            <div>
                                                <p class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($log['document_title']); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    Accessed by:
                                                    <?php echo htmlspecialchars($log['accessed_by_name'] ?? 'Unknown'); ?>
                                                </p>
                                            </div>
                                        </div>
                                        <div class="text-right">
                                            <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                <?php echo date('M j, Y g:i A', strtotime($log['accessed_at'])); ?>
                                            </p>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Documents Grid -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">All Documents</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                                <?php if (empty($documents)): ?>
                                    <div class="col-span-full p-8 text-center text-[hsl(var(--muted-foreground))]">
                                        <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                            </path>
                                        </svg>
                                        <p class="mt-2">No documents found</p>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($documents as $doc): ?>
                                        <div
                                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--secondary))] p-6 hover:shadow-md transition-shadow">
                                            <div class="flex items-start justify-between mb-4">
                                                <div class="flex items-center space-x-3">
                                                    <div
                                                        class="h-10 w-10 rounded-lg bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                                        <svg class="h-6 w-6 text-blue-600 dark:text-blue-400" fill="none"
                                                            stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                stroke-width="2"
                                                                d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                                            </path>
                                                        </svg>
                                                    </div>
                                                    <div>
                                                        <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($doc['title']); ?>
                                                        </h3>
                                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                                            <?php echo htmlspecialchars($doc['document_type']); ?>
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="space-y-2">
                                                <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($doc['description']); ?>
                                                </p>

                                                <div class="flex items-center justify-between">
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                                                    <?php
                                                    switch ($doc['category']) {
                                                        case 'Policy':
                                                            echo 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400';
                                                            break;
                                                        case 'Notice':
                                                            echo 'bg-orange-100 text-orange-800 dark:bg-orange-900/20 dark:text-orange-400';
                                                            break;
                                                        case 'Form':
                                                            echo 'bg-purple-100 text-purple-800 dark:bg-purple-900/20 dark:text-purple-400';
                                                            break;
                                                        default:
                                                            echo 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400';
                                                    }
                                                    ?>">
                                                        <?php echo htmlspecialchars($doc['category']); ?>
                                                    </span>
                                                    <span class="text-xs text-[hsl(var(--muted-foreground))]">
                                                        <?php echo date('M j, Y', strtotime($doc['created_at'])); ?>
                                                    </span>
                                                </div>

                                                <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    Uploaded by:
                                                    <?php echo htmlspecialchars($doc['uploaded_by_name'] ?? 'Unknown'); ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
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