<?php
// HR Manager - HR Documents
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'documents';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Handle document actions
if ($_POST['action'] ?? false) {
    $action = $_POST['action'];
    $documentId = $_POST['document_id'] ?? null;
    $documentType = $_POST['document_type'] ?? '';
    $filePath = $_POST['file_path'] ?? '';

    if ($action === 'upload_document' && $documentType && $filePath) {
        // Simulate document upload
        $db->query(
            "INSERT INTO employee_documents (employee_id, document_type, file_path, upload_date) VALUES (?, ?, ?, CURDATE())",
            [1, $documentType, $filePath]
        ); // Using employee_id 1 as system upload
        $db->query(
            "INSERT INTO audit_logs (user_id, action_type, table_affected, new_values) VALUES (?, 'INSERT', 'employee_documents', ?)",
            [$user['id'], json_encode(['document_type' => $documentType, 'file_path' => $filePath])]
        );
    }
}

// Get employee documents
$employeeDocuments = $db->fetchAll("
    SELECT 
        ed.id,
        ed.document_type,
        ed.file_path,
        ed.upload_date,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        e.employee_number,
        d.department_name
    FROM employee_documents ed
    JOIN employees e ON ed.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    ORDER BY ed.upload_date DESC
    LIMIT 50
");

// Get document statistics
$documentStats = $db->fetchOne("
    SELECT 
        COUNT(ed.id) as total_documents,
        COUNT(CASE WHEN ed.document_type = 'Employment Contract' THEN 1 END) as contracts,
        COUNT(CASE WHEN ed.document_type = 'Medical Certificate' THEN 1 END) as medical_certs,
        COUNT(CASE WHEN ed.document_type = 'Training Certificate' THEN 1 END) as training_certs,
        COUNT(CASE WHEN ed.document_type = 'Performance Evaluation' THEN 1 END) as performance_evals,
        COUNT(CASE WHEN ed.document_type = 'License Renewal' THEN 1 END) as license_renewals,
        COUNT(CASE WHEN ed.document_type = 'ID Card Copy' THEN 1 END) as id_cards,
        COUNT(CASE WHEN ed.document_type = 'Background Check' THEN 1 END) as background_checks
    FROM employee_documents ed
");

// Get document types
$documentTypes = $db->fetchAll("
    SELECT 
        ed.document_type,
        COUNT(ed.id) as count,
        MAX(ed.upload_date) as latest_upload
    FROM employee_documents ed
    GROUP BY ed.document_type
    ORDER BY count DESC
");

// Get recent document uploads
$recentUploads = $db->fetchAll("
    SELECT 
        ed.document_type,
        ed.upload_date,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        e.employee_number,
        d.department_name
    FROM employee_documents ed
    JOIN employees e ON ed.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    WHERE ed.upload_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    ORDER BY ed.upload_date DESC
    LIMIT 10
");

// Get document access tracking (simulated)
$accessTracking = $db->fetchAll("
    SELECT 
        ed.document_type,
        ed.file_path,
        ed.upload_date,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        'HR Manager' as accessed_by,
        '2024-09-20 10:30:00' as access_time
    FROM employee_documents ed
    JOIN employees e ON ed.employee_id = e.id
    ORDER BY ed.upload_date DESC
    LIMIT 15
");

// Get document compliance tracking
$documentComplianceTracking = $db->fetchAll("
    SELECT 
        d.department_name,
        COUNT(DISTINCT e.id) as total_employees,
        COUNT(ed.id) as total_documents,
        COUNT(CASE WHEN ed.document_type = 'Contract' THEN 1 END) as contracts,
        COUNT(CASE WHEN ed.document_type = 'ID' THEN 1 END) as ids,
        COUNT(CASE WHEN ed.document_type = 'Certificate' THEN 1 END) as certificates,
        COUNT(CASE WHEN ed.document_type = 'Resume' THEN 1 END) as resumes,
        ROUND((COUNT(ed.id) * 100.0 / COUNT(DISTINCT e.id)), 2) as documents_per_employee
    FROM departments d
    LEFT JOIN employees e ON d.id = e.department_id
    LEFT JOIN employee_documents ed ON e.id = ed.employee_id
    WHERE e.status = 'Active'
    GROUP BY d.id, d.department_name
    ORDER BY documents_per_employee DESC
");

// Get document trends
$documentTrends = $db->fetchAll("
    SELECT 
        DATE_FORMAT(ed.upload_date, '%Y-%m') as month,
        ed.document_type,
        COUNT(ed.id) as upload_count,
        COUNT(DISTINCT ed.employee_id) as unique_employees
    FROM employee_documents ed
    WHERE ed.upload_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(ed.upload_date, '%Y-%m'), ed.document_type
    ORDER BY month DESC, upload_count DESC
");

// Get document status summary
$documentStatusSummary = $db->fetchAll("
    SELECT 
        e.id,
        e.employee_number,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name,
        d.department_name,
        COUNT(ed.id) as total_documents,
        COUNT(CASE WHEN ed.document_type = 'Contract' THEN 1 END) as contracts,
        COUNT(CASE WHEN ed.document_type = 'ID' THEN 1 END) as ids,
        COUNT(CASE WHEN ed.document_type = 'Certificate' THEN 1 END) as certificates,
        COUNT(CASE WHEN ed.document_type = 'Resume' THEN 1 END) as resumes,
        MAX(ed.upload_date) as last_upload_date
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN employee_documents ed ON e.id = ed.employee_id
    WHERE e.status = 'Active'
    GROUP BY e.id, e.employee_number, e.first_name, e.last_name, d.department_name
    ORDER BY total_documents DESC
    LIMIT 20
");

// Get document audit trail
$documentAuditTrail = $db->fetchAll("
    SELECT 
        al.id,
        al.action_type,
        al.table_affected,
        al.timestamp,
        u.username as user_name,
        al.new_values
    FROM audit_logs al
    LEFT JOIN users u ON al.user_id = u.id
    WHERE al.table_affected = 'employee_documents'
    ORDER BY al.timestamp DESC
    LIMIT 20
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - HR Documents</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">HR Documents</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                Central library for HR policies, templates, contracts, with version control and access
                                tracking
                            </p>
                        </div>

                        <!-- Document Statistics -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Total
                                            Documents</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $documentStats['total_documents'] ?? 0; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Contracts</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $documentStats['contracts'] ?? 0; ?>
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
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Training
                                            Certs</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $documentStats['training_certs'] ?? 0; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-yellow-100 dark:bg-yellow-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-yellow-600 dark:text-yellow-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <p class="text-sm font-medium text-[hsl(var(--muted-foreground))]">Performance
                                            Evals</p>
                                        <p class="text-3xl font-bold text-[hsl(var(--foreground))]">
                                            <?php echo $documentStats['performance_evals'] ?? 0; ?>
                                        </p>
                                    </div>
                                    <div
                                        class="h-12 w-12 rounded-full bg-purple-100 dark:bg-purple-900/20 flex items-center justify-center">
                                        <svg class="h-6 w-6 text-purple-600 dark:text-purple-400" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z">
                                            </path>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Document Upload -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Upload New Document
                            </h3>
                            <form method="POST" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <input type="hidden" name="action" value="upload_document">
                                <div>
                                    <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Document
                                        Type</label>
                                    <select name="document_type" required
                                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <option value="">Select Type</option>
                                        <option value="Employment Contract">Employment Contract</option>
                                        <option value="Medical Certificate">Medical Certificate</option>
                                        <option value="Training Certificate">Training Certificate</option>
                                        <option value="Performance Evaluation">Performance Evaluation</option>
                                        <option value="License Renewal">License Renewal</option>
                                        <option value="ID Card Copy">ID Card Copy</option>
                                        <option value="Background Check">Background Check</option>
                                        <option value="HR Policy">HR Policy</option>
                                        <option value="Template">Template</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">File
                                        Path</label>
                                    <input type="text" name="file_path" required placeholder="/documents/filename.pdf"
                                        class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-blue-500">
                                </div>
                                <div class="flex items-end">
                                    <button type="submit"
                                        class="w-full px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        Upload Document
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- Document Types -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Document Types</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Document Type</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Count</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Latest Upload</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($documentTypes as $type): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($type['document_type']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo $type['count']; ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo date('M d, Y', strtotime($type['latest_upload'])); ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                    <div class="flex space-x-2">
                                                        <button
                                                            onclick="viewDocuments('<?php echo htmlspecialchars($type['document_type']); ?>')"
                                                            class="text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300">
                                                            View
                                                        </button>
                                                        <button
                                                            onclick="downloadTemplate('<?php echo htmlspecialchars($type['document_type']); ?>')"
                                                            class="text-green-600 hover:text-green-900 dark:text-green-400 dark:hover:text-green-300">
                                                            Template
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Employee Documents -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Employee Documents</h3>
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
                                                Document Type</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                File Path</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Upload Date</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($employeeDocuments as $document): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($document['employee_name']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($document['department_name']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($document['document_type']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($document['file_path']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo date('M d, Y', strtotime($document['upload_date'])); ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                    <div class="flex space-x-2">
                                                        <button onclick="viewDocument('<?php echo $document['id']; ?>')"
                                                            class="text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300">
                                                            View
                                                        </button>
                                                        <button onclick="downloadDocument('<?php echo $document['id']; ?>')"
                                                            class="text-green-600 hover:text-green-900 dark:text-green-400 dark:hover:text-green-300">
                                                            Download
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Access Tracking -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Document Access Tracking
                                </h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Document Type</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Employee</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Accessed By</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                Access Time</th>
                                            <th
                                                class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                File Path</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($accessTracking as $access): ?>
                                            <tr class="hover:bg-[hsl(var(--muted))]">
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($access['document_type']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($access['employee_name']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($access['accessed_by']); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo date('M d, Y H:i', strtotime($access['access_time'])); ?>
                                                </td>
                                                <td
                                                    class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($access['file_path']); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Document Compliance Tracking -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Document Compliance Tracking by Department</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Department</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Employees</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Total Docs</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Contracts</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">IDs</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Certificates</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Resumes</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Docs per Employee</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--card))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($documentComplianceTracking as $compliance): ?>
                                            <tr>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($compliance['department_name']) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $compliance['total_employees'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $compliance['total_documents'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $compliance['contracts'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $compliance['ids'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $compliance['certificates'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $compliance['resumes'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= number_format($compliance['documents_per_employee'], 1) ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Document Status Summary -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Employee Document Status Summary</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Employee</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Department</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Total Docs</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Contracts</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">IDs</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Certificates</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Resumes</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Last Upload</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--card))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($documentStatusSummary as $status): ?>
                                            <tr>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    <div>
                                                        <div class="text-sm font-medium text-[hsl(var(--foreground))]"><?= htmlspecialchars($status['employee_name']) ?></div>
                                                        <div class="text-sm text-[hsl(var(--muted-foreground))]"><?= htmlspecialchars($status['employee_number']) ?></div>
                                                    </div>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($status['department_name']) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $status['total_documents'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $status['contracts'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $status['ids'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $status['certificates'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $status['resumes'] ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= $status['last_upload_date'] ? date('M d, Y', strtotime($status['last_upload_date'])) : 'N/A' ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Document Audit Trail -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Document Audit Trail</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                    <thead class="bg-[hsl(var(--secondary))]">
                                        <tr>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Action</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">User</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Table</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Timestamp</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">Details</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-[hsl(var(--card))] divide-y divide-[hsl(var(--border))]">
                                        <?php foreach ($documentAuditTrail as $audit): ?>
                                            <tr>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($audit['action_type']) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($audit['user_name']) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($audit['table_affected']) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= date('M d, Y H:i', strtotime($audit['timestamp'])) ?>
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                    <?= htmlspecialchars($audit['new_values']) ?>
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
        function viewDocuments(documentType) {
            alert('View all documents of type: ' + documentType);
        }

        function downloadTemplate(documentType) {
            alert('Download template for: ' + documentType);
        }

        function viewDocument(documentId) {
            alert('View document with ID: ' + documentId);
        }

        function downloadDocument(documentId) {
            alert('Download document with ID: ' + documentId);
        }
    </script>
</body>

</html>