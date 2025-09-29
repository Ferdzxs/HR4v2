<?php
// HR Manager - Employees Directory
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';
include_once __DIR__ . '/../../shared/table_helper.php';

$activeId = 'employees';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

$db = new DatabaseHelper();
$tableHelper = new TableHelper($db);

// Handle onboarding/offboarding actions via AJAX
if (($_POST['action'] ?? '') !== '') {
    $action = $_POST['action'];
    $targetEmployeeId = isset($_POST['employee_id']) ? intval($_POST['employee_id']) : 0;
    if ($targetEmployeeId > 0) {
        if ($action === 'offboard') {
            $db->query("UPDATE employees SET status = 'Resigned' WHERE id = ?", [$targetEmployeeId]);
            $db->query("UPDATE employee_details SET resignation_date = CURDATE() WHERE employee_id = ?", [$targetEmployeeId]);
            $db->query(
                "INSERT INTO audit_logs (user_id, action_type, table_affected, new_values) VALUES (?, 'UPDATE', 'employees', ?)",
                [$user['id'], json_encode(['employee_id' => $targetEmployeeId, 'status' => 'Resigned'])]
            );
        } elseif ($action === 'onboard') {
            $db->query("UPDATE employees SET status = 'Active' WHERE id = ?", [$targetEmployeeId]);
            $db->query("UPDATE employee_details SET resignation_date = NULL WHERE employee_id = ?", [$targetEmployeeId]);
            $db->query(
                "INSERT INTO audit_logs (user_id, action_type, table_affected, new_values) VALUES (?, 'UPDATE', 'employees', ?)",
                [$user['id'], json_encode(['employee_id' => $targetEmployeeId, 'status' => 'Active'])]
            );
        }
        header('Location: ?id=' . $targetEmployeeId);
        exit;
    }
}

$employeeId = isset($_GET['id']) ? intval($_GET['id']) : null;

// Get filter parameters
$q = isset($_GET['q']) ? trim($_GET['q']) : '';
$deptFilter = isset($_GET['dept']) && $_GET['dept'] !== '' ? intval($_GET['dept']) : null;
$page = isset($_GET['p']) ? max(1, intval($_GET['p'])) : 1;
$pageSize = 10;
$offset = ($page - 1) * $pageSize;

// Build WHERE conditions
$where = [];
$params = [];
if ($q !== '') {
    $where[] = "(e.first_name LIKE ? OR e.last_name LIKE ? OR e.employee_number LIKE ?)";
    $params[] = "%$q%";
    $params[] = "%$q%";
    $params[] = "%$q%";
}
if ($deptFilter) {
    $where[] = "e.department_id = ?";
    $params[] = $deptFilter;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// Get total count
$totalRow = $db->fetchOne("
    SELECT COUNT(*) as cnt
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN positions p ON e.position_id = p.id
    $whereSql
", $params);
$total = intval($totalRow['cnt'] ?? 0);
$totalPages = max(1, (int) ceil($total / $pageSize));

// Get employees with pagination
$employees = $db->fetchAll("
    SELECT 
        e.id, e.employee_number, e.first_name, e.last_name, e.hire_date, e.status,
        d.department_name, p.position_title
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN positions p ON e.position_id = p.id
    $whereSql
    ORDER BY d.department_name, e.last_name, e.first_name
    LIMIT $pageSize OFFSET $offset
", $params);

// Get initial data for the page
$departments = $db->fetchAll("SELECT id, department_name FROM departments ORDER BY department_name");

$employeeDetails = null;
if ($employeeId) {
    $employeeDetails = $db->fetchOne("
        SELECT 
            e.id, e.employee_number, e.first_name, e.last_name, e.hire_date, e.status,
            d.department_name, p.position_title,
            ed.birth_date, ed.gender, ed.civil_status, ed.contact_number, ed.email, ed.address,
            ed.employment_type
        FROM employees e
        LEFT JOIN departments d ON e.department_id = d.id
        LEFT JOIN positions p ON e.position_id = p.id
        LEFT JOIN employee_details ed ON ed.employee_id = e.id
        WHERE e.id = ?
    ", [$employeeId]);
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Employees</title>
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
                        <div>
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Employees</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">Directory and details</p>
                        </div>

                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Directory</h3>
                                </div>
                                <div class="p-4 space-y-3">
                                    <form id="searchForm" method="GET" action="?page=employees" class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                        <input type="hidden" name="page" value="employees">
                                        <input type="hidden" name="id" id="selectedEmployeeId"
                                            value="<?= htmlspecialchars($employeeId ?? '') ?>">
                                        <div>
                                            <input type="text" name="q" id="searchQuery" value="<?= htmlspecialchars($q) ?>"
                                                placeholder="Search name or number"
                                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))]" />
                                        </div>
                                        <div>
                                            <select name="dept" id="departmentFilter"
                                                class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))]">
                                                <option value="">All Departments</option>
                                                <?php foreach ($departments as $dept): ?>
                                                    <option value="<?= $dept['id'] ?>" <?= $deptFilter === intval($dept['id']) ? 'selected' : '' ?>>
                                                        <?= htmlspecialchars($dept['department_name']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="flex space-x-2">
                                            <button type="submit" id="searchButton"
                                                class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">Apply</button>
                                            <button type="button" id="resetButton"
                                                class="px-4 py-2 border border-[hsl(var(--border))] rounded-md text-[hsl(var(--foreground))] hover:bg-[hsl(var(--muted))]">Reset</button>
                                        </div>
                                    </form>
                                </div>
                                <div class="overflow-x-auto max-h-96">
                                    <table class="min-w-full divide-y divide-[hsl(var(--border))]">
                                        <thead class="bg-[hsl(var(--secondary))] sticky top-0 z-10">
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
                                                    Status</th>
                                            </tr>
                                        </thead>
                                        <tbody class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                            <?php foreach ($employees as $emp): ?>
                                                    <tr class="hover:bg-[hsl(var(--muted))] cursor-pointer"
                                                        onclick="window.location='?page=employees&id=<?= $emp['id'] ?>&q=<?= urlencode($q) ?>&dept=<?= urlencode((string) $deptFilter) ?>&p=<?= $page ?>'">
                                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-[hsl(var(--foreground))]">
                                                            <div class="text-[hsl(var(--foreground))]">
                                                                <?= htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']) ?>
                                                            </div>
                                                            <div class="text-[hsl(var(--muted-foreground))] text-xs">
                                                                <?= htmlspecialchars($emp['employee_number']) ?>
                                                            </div>
                                                        </td>
                                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                            <?= htmlspecialchars($emp['department_name'] ?? 'N/A') ?>
                                                        </td>
                                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                            <?= htmlspecialchars($emp['position_title'] ?? 'N/A') ?>
                                                        </td>
                                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-[hsl(var(--foreground))]">
                                                            <span class="px-2 py-1 text-xs rounded-full <?= $emp['status'] === 'Active' ? 'bg-green-100 text-green-800' : ($emp['status'] === 'Resigned' ? 'bg-red-100 text-red-800' : 'bg-gray-100 text-gray-800') ?>">
                                                                <?= htmlspecialchars($emp['status']) ?>
                                                            </span>
                                                        </td>
                                                    </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>

                                    <div class="px-4 py-3 flex items-center justify-between border-t border-[hsl(var(--border))] text-sm">
                                        <div class="text-[hsl(var(--muted-foreground))]">Showing
                                            <?= count($employees) ?> of <?= $total ?> results
                                        </div>
                                        <div class="space-x-2">
                                            <?php $prev = max(1, $page - 1);
                                            $next = min($totalPages, $page + 1); ?>
                                            <a class="px-3 py-1 border border-[hsl(var(--border))] rounded-md <?= $page <= 1 ? 'opacity-50 pointer-events-none' : '' ?>"
                                                href="?page=employees&q=<?= urlencode($q) ?>&dept=<?= urlencode((string) $deptFilter) ?>&p=<?= $prev ?>">Prev</a>
                                            <span class="px-3 py-1">Page <?= $page ?> / <?= $totalPages ?></span>
                                            <a class="px-3 py-1 border border-[hsl(var(--border))] rounded-md <?= $page >= $totalPages ? 'opacity-50 pointer-events-none' : '' ?>"
                                                href="?page=employees&q=<?= urlencode($q) ?>&dept=<?= urlencode((string) $deptFilter) ?>&p=<?= $next ?>">Next</a>
                                        </div>
                                    </div>

                                </div>
                            </div>

                            <div
                                class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Details</h3>
                                </div>
                                <div class="p-6">
                                    <?php if ($employeeDetails): ?>
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                            <div>
                                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Name</p>
                                                <p class="text-[hsl(var(--foreground))] font-medium">
                                                    <?= htmlspecialchars($employeeDetails['first_name'] . ' ' . $employeeDetails['last_name']) ?>
                                                </p>
                                            </div>
                                            <div>
                                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Employee No.</p>
                                                <p class="text-[hsl(var(--foreground))] font-medium">
                                                    <?= htmlspecialchars($employeeDetails['employee_number']) ?>
                                                </p>
                                            </div>
                                            <div>
                                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Department</p>
                                                <p class="text-[hsl(var(--foreground))] font-medium">
                                                    <?= htmlspecialchars($employeeDetails['department_name']) ?>
                                                </p>
                                            </div>
                                            <div>
                                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Position</p>
                                                <p class="text-[hsl(var(--foreground))] font-medium">
                                                    <?= htmlspecialchars($employeeDetails['position_title']) ?>
                                                </p>
                                            </div>
                                            <div>
                                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Hire Date</p>
                                                <p class="text-[hsl(var(--foreground))] font-medium">
                                                    <?= htmlspecialchars($employeeDetails['hire_date']) ?>
                                                </p>
                                            </div>
                                            <div>
                                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Status</p>
                                                <p class="text-[hsl(var(--foreground))] font-medium">
                                                    <?= htmlspecialchars($employeeDetails['status']) ?>
                                                </p>
                                            </div>
                                            <div>
                                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Email</p>
                                                <p class="text-[hsl(var(--foreground))] font-medium">
                                                    <?= htmlspecialchars($employeeDetails['email'] ?? '') ?>
                                                </p>
                                            </div>
                                            <div>
                                                <p class="text-sm text-[hsl(var(--muted-foreground))]">Contact</p>
                                                <p class="text-[hsl(var(--foreground))] font-medium">
                                                    <?= htmlspecialchars($employeeDetails['contact_number'] ?? '') ?>
                                                </p>
                                            </div>
                                        </div>
                                        <div class="mt-6 flex items-center space-x-3">
                                            <form id="statusChangeForm" method="POST" class="inline">
                                                <input type="hidden" name="employee_id" id="statusEmployeeId"
                                                    value="<?= $employeeDetails['id'] ?>">
                                                <?php if ($employeeDetails['status'] !== 'Active'): ?>
                                                    <input type="hidden" name="action" value="onboard">
                                                    <button type="submit" id="onboardButton"
                                                        class="px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700">Onboard</button>
                                                <?php else: ?>
                                                    <input type="hidden" name="action" value="offboard">
                                                    <button type="submit" id="offboardButton"
                                                        class="px-4 py-2 bg-red-600 text-white rounded-md hover:bg-red-700">Offboard</button>
                                                <?php endif; ?>
                                            </form>
                                        </div>
                                    <?php else: ?>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">Select an employee from the
                                            directory to view details.</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </section>
                </main>
            </div>
        </div>
    </div>
    <script src="/HR4_COMPEN&INTELLI/shared/scripts.js"></script>
    <script>
        // Simple JavaScript for form handling
        document.addEventListener('DOMContentLoaded', function() {
            // Reset button functionality
            const resetButton = document.getElementById('resetButton');
            if (resetButton) {
                resetButton.addEventListener('click', function() {
                    window.location.href = '?page=employees';
                });
            }
            
            // Form submission handling
            const searchForm = document.getElementById('searchForm');
            if (searchForm) {
                searchForm.addEventListener('submit', function(e) {
                    // Clear the id parameter when searching to show the directory view
                    document.getElementById('selectedEmployeeId').value = '';
                });
            }
        });
    </script>
</body>

</html>