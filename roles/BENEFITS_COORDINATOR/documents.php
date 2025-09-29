<?php
// Benefits Coordinator - Documents Management
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';
include_once __DIR__ . '/../../shared/table_helper.php';

$activeId = 'documents';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper and table helper
$db = new DatabaseHelper();
$tableHelper = new TableHelper($db);

// Handle form submissions
if ($_POST) {
    $action = $_POST['action'] ?? '';

    if ($action === 'upload_document') {
        $documentName = $_POST['document_name'] ?? '';
        $documentType = $_POST['document_type'] ?? '';
        $description = $_POST['description'] ?? '';
        $category = $_POST['category'] ?? '';

        if ($documentName && $documentType && $category) {
            // In a real implementation, you would handle file upload here
            $db->query("
                INSERT INTO benefit_documents (document_name, document_type, description, category, uploaded_by, file_path) 
                VALUES (?, ?, ?, ?, ?, ?)
            ", [$documentName, $documentType, $description, $category, $user['id'], 'placeholder_path']);
        }
    } elseif ($action === 'update_document') {
        $documentId = $_POST['document_id'] ?? '';
        $documentName = $_POST['document_name'] ?? '';
        $documentType = $_POST['document_type'] ?? '';
        $description = $_POST['description'] ?? '';
        $category = $_POST['category'] ?? '';

        if ($documentId && $documentName && $documentType && $category) {
            $db->query("
                UPDATE benefit_documents 
                SET document_name = ?, document_type = ?, description = ?, category = ?, updated_at = NOW()
                WHERE id = ?
            ", [$documentName, $documentType, $description, $category, $documentId]);
        }
    } elseif ($action === 'delete_document') {
        $documentId = $_POST['document_id'] ?? '';
        if ($documentId) {
            $db->query("DELETE FROM benefit_documents WHERE id = ?", [$documentId]);
        }
    }
}

// Get filter parameters
$categoryFilter = $_GET['category'] ?? '';
$typeFilter = $_GET['type'] ?? '';
$search = $_GET['search'] ?? '';

// Build query conditions
$conditions = [];
$params = [];

if ($categoryFilter) {
    $conditions[] = "category = ?";
    $params[] = $categoryFilter;
}

if ($typeFilter) {
    $conditions[] = "document_type = ?";
    $params[] = $typeFilter;
}

if ($search) {
    $conditions[] = "(document_name LIKE ? OR description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$whereClause = !empty($conditions) ? "WHERE " . implode(" AND ", $conditions) : "";

// Get all documents
$documents = $db->fetchAll("
    SELECT bd.*, u.username as uploaded_by_name
    FROM benefit_documents bd
    LEFT JOIN users u ON bd.uploaded_by = u.id
    $whereClause
    ORDER BY bd.created_at DESC
", $params);

// Get document statistics
$totalDocuments = $db->fetchOne("SELECT COUNT(*) as count FROM benefit_documents")['count'] ?? 0;
$documentsByCategory = $db->fetchAll("
    SELECT category, COUNT(*) as count
    FROM benefit_documents
    GROUP BY category
    ORDER BY count DESC
");
$documentsByType = $db->fetchAll("
    SELECT document_type, COUNT(*) as count
    FROM benefit_documents
    GROUP BY document_type
    ORDER BY count DESC
");

// Get recent documents
$recentDocuments = $db->fetchAll("
    SELECT bd.*, u.username as uploaded_by_name
    FROM benefit_documents bd
    LEFT JOIN users u ON bd.uploaded_by = u.id
    ORDER BY bd.created_at DESC
    LIMIT 5
");

// Get document access statistics
$documentAccessStats = $db->fetchAll("
    SELECT 
        bd.document_name,
        bd.category,
        COUNT(bda.id) as access_count,
        MAX(bda.accessed_at) as last_accessed
    FROM benefit_documents bd
    LEFT JOIN benefit_document_access bda ON bd.id = bda.document_id
    GROUP BY bd.id, bd.document_name, bd.category
    ORDER BY access_count DESC
    LIMIT 10
");

// Get document upload trends (last 6 months)
$documentUploadTrends = $db->fetchAll("
    SELECT 
        DATE_FORMAT(created_at, '%Y-%m') as month,
        COUNT(*) as upload_count,
        COUNT(DISTINCT category) as categories_used
    FROM benefit_documents
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month DESC
");

// Get document size analysis
$documentSizeAnalysis = $db->fetchAll("
    SELECT 
        document_type,
        COUNT(*) as count,
        AVG(file_size) as avg_size,
        SUM(file_size) as total_size
    FROM benefit_documents
    WHERE file_size IS NOT NULL
    GROUP BY document_type
    ORDER BY count DESC
");

// Get most accessed documents
$mostAccessedDocuments = $db->fetchAll("
    SELECT 
        bd.document_name,
        bd.category,
        bd.document_type,
        COUNT(bda.id) as access_count,
        COUNT(DISTINCT bda.employee_id) as unique_employees
    FROM benefit_documents bd
    LEFT JOIN benefit_document_access bda ON bd.id = bda.document_id
    GROUP BY bd.id, bd.document_name, bd.category, bd.document_type
    HAVING access_count > 0
    ORDER BY access_count DESC
    LIMIT 10
");

// Get document compliance status
$documentCompliance = $db->fetchAll("
    SELECT 
        category,
        COUNT(*) as total_documents,
        COUNT(CASE WHEN is_required = 1 THEN 1 END) as required_documents,
        COUNT(CASE WHEN is_archived = 0 THEN 1 END) as active_documents
    FROM benefit_documents
    GROUP BY category
    ORDER BY total_documents DESC
");

// Get document version history
$documentVersions = $db->fetchAll("
    SELECT 
        bd.document_name,
        bd.category,
        bd.version,
        bd.created_at,
        u.username as uploaded_by_name,
        bd.changes_made
    FROM benefit_documents bd
    LEFT JOIN users u ON bd.uploaded_by = u.id
    WHERE bd.version > 1
    ORDER BY bd.document_name, bd.version DESC
    LIMIT 10
");

// Document categories
$categories = [
    'Policy' => 'Policy Documents',
    'Forms' => 'Application Forms',
    'Guidelines' => 'Guidelines & Procedures',
    'Templates' => 'Templates',
    'Reports' => 'Reports & Analytics',
    'Legal' => 'Legal Documents',
    'Training' => 'Training Materials',
    'Other' => 'Other'
];

// Document types
$documentTypes = [
    'PDF' => 'PDF Document',
    'DOC' => 'Word Document',
    'XLS' => 'Excel Spreadsheet',
    'PPT' => 'PowerPoint Presentation',
    'TXT' => 'Text File',
    'IMG' => 'Image File',
    'Other' => 'Other'
];
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Documents Management</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Documents Management</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">Access and manage
                                benefit-related documents</p>
                        </div>

                        <!-- Statistics Cards -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total
                                            Documents</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $totalDocuments; ?>
                                        </p>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Categories
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo count($documentsByCategory); ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-green-100 dark:bg-green-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-green-600 dark:text-green-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">File Types
                                        </p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo count($documentsByType); ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-purple-100 dark:bg-purple-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-purple-600 dark:text-purple-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Charts Row -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Documents by Category Chart -->
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Documents by
                                    Category</h3>
                                <div class="h-64">
                                    <canvas id="documentsByCategoryChart"></canvas>
                                </div>
                            </div>

                            <!-- Documents by Type Chart -->
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Documents by Type
                                </h3>
                                <div class="h-64">
                                    <canvas id="documentsByTypeChart"></canvas>
                                </div>
                            </div>
                        </div>

                        <!-- Quick Actions -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Upload Document -->
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Upload New Document
                                </h3>
                                <form method="POST" class="space-y-4">
                                    <input type="hidden" name="action" value="upload_document">

                                    <div>
                                        <label
                                            class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Document
                                            Name</label>
                                        <input type="text" name="document_name" required
                                            class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                    </div>

                                    <div>
                                        <label
                                            class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Category</label>
                                        <select name="category" required
                                            class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                            <option value="">Select Category</option>
                                            <?php foreach ($categories as $key => $label): ?>
                                                <option value="<?php echo $key; ?>"><?php echo $label; ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div>
                                        <label
                                            class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Document
                                            Type</label>
                                        <select name="document_type" required
                                            class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                            <option value="">Select Type</option>
                                            <?php foreach ($documentTypes as $key => $label): ?>
                                                <option value="<?php echo $key; ?>"><?php echo $label; ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div>
                                        <label
                                            class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Description</label>
                                        <textarea name="description" rows="3"
                                            class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]"></textarea>
                                    </div>

                                    <button type="submit"
                                        class="w-full bg-[hsl(var(--primary))] text-[hsl(var(--primary-foreground))] h-10 px-4 rounded-md text-sm font-medium hover:bg-[hsl(var(--primary))]/90 transition-colors">
                                        Upload Document
                                    </button>
                                </form>
                            </div>

                            <!-- Recent Documents -->
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Recent Documents
                                </h3>
                                <div class="space-y-3 max-h-64 overflow-y-auto">
                                    <?php if (empty($recentDocuments)): ?>
                                        <div class="text-center py-4 text-[hsl(var(--muted-foreground))]">
                                            No recent documents
                                        </div>
                                    <?php else: ?>
                                        <?php foreach ($recentDocuments as $doc): ?>
                                            <div
                                                class="flex items-center justify-between p-3 bg-[hsl(var(--secondary))] rounded-md">
                                                <div>
                                                    <div class="font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($doc['document_name']); ?>
                                                    </div>
                                                    <div class="text-sm text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($doc['category']); ?> •
                                                        <?php echo htmlspecialchars($doc['document_type']); ?>
                                                    </div>
                                                </div>
                                                <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo date('M j', strtotime($doc['created_at'])); ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Filters -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Filter Documents</h3>
                            <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                                <input type="hidden" name="page" value="documents">
                                <div>
                                    <label
                                        class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Search</label>
                                    <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>"
                                        placeholder="Document name or description"
                                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                </div>
                                <div>
                                    <label
                                        class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Category</label>
                                    <select name="category"
                                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                        <option value="">All Categories</option>
                                        <?php foreach ($categories as $key => $label): ?>
                                            <option value="<?php echo $key; ?>" <?php echo $categoryFilter === $key ? 'selected' : ''; ?>><?php echo $label; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label
                                        class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Type</label>
                                    <select name="type"
                                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                        <option value="">All Types</option>
                                        <?php foreach ($documentTypes as $key => $label): ?>
                                            <option value="<?php echo $key; ?>" <?php echo $typeFilter === $key ? 'selected' : ''; ?>><?php echo $label; ?></option>
                                        <?php endforeach; ?>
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

                        <!-- Documents Table -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Document Library</h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Manage and organize
                                    benefit-related documents</p>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Document Name</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Category</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Type</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Description</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Uploaded By</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Date</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($documents)): ?>
                                            <tr>
                                                <td colspan="7"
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
                                                            No documents found</h3>
                                                        <p class="mt-1 text-sm text-[hsl(var(--muted-foreground))]">No
                                                            documents match your current filters.</p>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($documents as $doc): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3">
                                                        <div class="font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($doc['document_name']); ?>
                                                        </div>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400">
                                                            <?php echo htmlspecialchars($doc['category']); ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400">
                                                            <?php echo htmlspecialchars($doc['document_type']); ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))] max-w-xs truncate">
                                                        <?php echo htmlspecialchars($doc['description']); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($doc['uploaded_by_name']); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                        <?php echo date('M j, Y', strtotime($doc['created_at'])); ?>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <div class="flex items-center space-x-2">
                                                            <button onclick="downloadDocument(<?php echo $doc['id']; ?>)"
                                                                class="text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300"
                                                                title="Download">
                                                                <svg class="h-4 w-4" fill="none" stroke="currentColor"
                                                                    viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                                        stroke-width="2"
                                                                        d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                                                                    </path>
                                                                </svg>
                                                            </button>
                                                            <button
                                                                onclick="openEditDocumentModal(<?php echo htmlspecialchars(json_encode($doc)); ?>)"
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
                                                            <button onclick="deleteDocument(<?php echo $doc['id']; ?>)"
                                                                class="text-red-600 hover:text-red-800 dark:text-red-400 dark:hover:text-red-300"
                                                                title="Delete">
                                                                <svg class="h-4 w-4" fill="none" stroke="currentColor"
                                                                    viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                                        stroke-width="2"
                                                                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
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

                        <!-- Document Analytics Section -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <!-- Most Accessed Documents -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Most Accessed
                                        Documents</h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Documents with highest access
                                        count</p>
                                </div>
                                <div class="overflow-x-auto">
                                    <table class="w-full text-sm">
                                        <thead class="bg-[hsl(var(--secondary))]">
                                            <tr>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Document</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Category</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Accesses</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Unique Users</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($mostAccessedDocuments)): ?>
                                                <tr>
                                                    <td colspan="4"
                                                        class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                        No access data available
                                                    </td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($mostAccessedDocuments as $doc): ?>
                                                    <tr
                                                        class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                        <td class="px-4 py-3 font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($doc['document_name']); ?>
                                                        </td>
                                                        <td class="px-4 py-3">
                                                            <span
                                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400">
                                                                <?php echo htmlspecialchars($doc['category']); ?>
                                                            </span>
                                                        </td>
                                                        <td class="px-4 py-3">
                                                            <span
                                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400">
                                                                <?php echo $doc['access_count']; ?>
                                                            </span>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                            <?php echo $doc['unique_employees']; ?>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- Document Compliance Status -->
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Document Compliance
                                        Status</h3>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Compliance overview by
                                        category</p>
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
                                                    Total</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Required</th>
                                                <th
                                                    class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                    Active</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($documentCompliance)): ?>
                                                <tr>
                                                    <td colspan="4"
                                                        class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                        No compliance data available
                                                    </td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($documentCompliance as $compliance): ?>
                                                    <tr
                                                        class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                        <td class="px-4 py-3 font-medium text-[hsl(var(--foreground))]">
                                                            <?php echo htmlspecialchars($compliance['category']); ?>
                                                        </td>
                                                        <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                            <?php echo $compliance['total_documents']; ?>
                                                        </td>
                                                        <td class="px-4 py-3">
                                                            <span
                                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-orange-100 text-orange-800 dark:bg-orange-900/20 dark:text-orange-400">
                                                                <?php echo $compliance['required_documents']; ?>
                                                            </span>
                                                        </td>
                                                        <td class="px-4 py-3">
                                                            <span
                                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400">
                                                                <?php echo $compliance['active_documents']; ?>
                                                            </span>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Document Size Analysis -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Document Size Analysis
                                </h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">File size breakdown by document
                                    type</p>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Document Type</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Count</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Avg Size</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Total Size</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($documentSizeAnalysis)): ?>
                                            <tr>
                                                <td colspan="4"
                                                    class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                    No size data available
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($documentSizeAnalysis as $size): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3 font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($size['document_type']); ?>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-800 dark:bg-purple-900/20 dark:text-purple-400">
                                                            <?php echo $size['count']; ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                        <?php echo number_format($size['avg_size'] / 1024, 2); ?> KB
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--foreground))]">
                                                        <?php echo number_format($size['total_size'] / (1024 * 1024), 2); ?> MB
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Document Version History -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Document Version History
                                </h3>
                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Recent document updates and
                                    changes</p>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Document</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Category</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Version</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Updated By</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Date</th>
                                            <th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">
                                                Changes</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($documentVersions)): ?>
                                            <tr>
                                                <td colspan="6"
                                                    class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">
                                                    No version history available
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($documentVersions as $version): ?>
                                                <tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">
                                                    <td class="px-4 py-3 font-medium text-[hsl(var(--foreground))]">
                                                        <?php echo htmlspecialchars($version['document_name']); ?>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/20 dark:text-blue-400">
                                                            <?php echo htmlspecialchars($version['category']); ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span
                                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400">
                                                            v<?php echo $version['version']; ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                        <?php echo htmlspecialchars($version['uploaded_by_name']); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))]">
                                                        <?php echo date('M j, Y', strtotime($version['created_at'])); ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-[hsl(var(--muted-foreground))] max-w-xs truncate">
                                                        <?php echo htmlspecialchars($version['changes_made'] ?? 'No changes noted'); ?>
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

    <!-- Edit Document Modal -->
    <div id="editDocumentModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-[hsl(var(--card))] rounded-lg shadow-xl max-w-md w-full">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Edit Document</h3>
                    <form method="POST" class="space-y-4">
                        <input type="hidden" name="action" value="update_document">
                        <input type="hidden" name="document_id" id="edit_document_id">

                        <div>
                            <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Document
                                Name</label>
                            <input type="text" name="document_name" id="edit_document_name" required
                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Category</label>
                            <select name="category" id="edit_category" required
                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                <option value="">Select Category</option>
                                <?php foreach ($categories as $key => $label): ?>
                                    <option value="<?php echo $key; ?>"><?php echo $label; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Document
                                Type</label>
                            <select name="document_type" id="edit_document_type" required
                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">
                                <option value="">Select Type</option>
                                <?php foreach ($documentTypes as $key => $label): ?>
                                    <option value="<?php echo $key; ?>"><?php echo $label; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label
                                class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Description</label>
                            <textarea name="description" id="edit_description" rows="3"
                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]"></textarea>
                        </div>

                        <div class="flex justify-end space-x-3">
                            <button type="button" onclick="closeEditDocumentModal()"
                                class="px-4 py-2 text-sm font-medium text-[hsl(var(--muted-foreground))] hover:text-[hsl(var(--foreground))]">
                                Cancel
                            </button>
                            <button type="submit"
                                class="px-4 py-2 bg-[hsl(var(--primary))] text-[hsl(var(--primary-foreground))] rounded-md text-sm font-medium hover:bg-[hsl(var(--primary))]/90">
                                Update Document
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Documents by Category Chart
        const documentsByCategoryData = <?php echo json_encode($documentsByCategory); ?>;
        const documentsByCategoryCtx = document.getElementById('documentsByCategoryChart').getContext('2d');
        new Chart(documentsByCategoryCtx, {
            type: 'doughnut',
            data: {
                labels: documentsByCategoryData.map(item => item.category),
                datasets: [{
                    data: documentsByCategoryData.map(item => item.count),
                    backgroundColor: [
                        'rgb(59, 130, 246)',
                        'rgb(34, 197, 94)',
                        'rgb(251, 191, 36)',
                        'rgb(239, 68, 68)',
                        'rgb(168, 85, 247)',
                        'rgb(236, 72, 153)',
                        'rgb(14, 165, 233)',
                        'rgb(34, 197, 94)'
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

        // Documents by Type Chart
        const documentsByTypeData = <?php echo json_encode($documentsByType); ?>;
        const documentsByTypeCtx = document.getElementById('documentsByTypeChart').getContext('2d');
        new Chart(documentsByTypeCtx, {
            type: 'bar',
            data: {
                labels: documentsByTypeData.map(item => item.document_type),
                datasets: [{
                    label: 'Count',
                    data: documentsByTypeData.map(item => item.count),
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

        function openEditDocumentModal(document) {
            document.getElementById('edit_document_id').value = document.id;
            document.getElementById('edit_document_name').value = document.document_name;
            document.getElementById('edit_category').value = document.category;
            document.getElementById('edit_document_type').value = document.document_type;
            document.getElementById('edit_description').value = document.description;
            document.getElementById('editDocumentModal').classList.remove('hidden');
        }

        function closeEditDocumentModal() {
            document.getElementById('editDocumentModal').classList.add('hidden');
        }

        function downloadDocument(documentId) {
            // In a real implementation, this would trigger a file download
            alert('Download functionality would be implemented here for document ID: ' + documentId);
        }

        function deleteDocument(documentId) {
            if (confirm('Are you sure you want to delete this document? This action cannot be undone.')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="delete_document">
                    <input type="hidden" name="document_id" value="${documentId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        // Close modals when clicking outside
        document.addEventListener('click', function (e) {
            if (e.target.classList.contains('fixed')) {
                closeEditDocumentModal();
            }
        });
    </script>

    <script src="/HR4_COMPEN&INTELLI/shared/scripts.js"></script>
</body>

</html>