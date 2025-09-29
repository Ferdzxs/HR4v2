<?php
// Employee - My Profile
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'profile';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

// Initialize database helper
$db = new DatabaseHelper();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'update_contact') {
        $contactNumber = $_POST['contact_number'];
        $email = $_POST['email'];
        $address = $_POST['address'];

        $db->query("
            UPDATE employee_details 
            SET contact_number = ?, email = ?, address = ?
            WHERE employee_id = ?
        ", [$contactNumber, $email, $address, $user['employee_id']]);

        header('Location: ?success=contact_updated');
        exit;
    }

    if ($action === 'update_emergency_contact') {
        $emergencyContactName = $_POST['emergency_contact_name'];
        $emergencyContactNumber = $_POST['emergency_contact_number'];

        $db->query("
            UPDATE employee_details 
            SET emergency_contact_name = ?, emergency_contact_number = ?
            WHERE employee_id = ?
        ", [$emergencyContactName, $emergencyContactNumber, $user['employee_id']]);

        header('Location: ?success=emergency_contact_updated');
        exit;
    }
}

// Get employee details
$employee = $db->fetchOne("
    SELECT 
        e.id,
        e.employee_number,
        e.first_name,
        e.last_name,
        e.hire_date,
        e.status,
        d.department_name,
        p.position_title,
        sg.grade_level,
        sg.min_salary,
        sg.max_salary,
        ed.birth_date,
        ed.gender,
        ed.civil_status,
        ed.contact_number,
        ed.email,
        ed.address,
        ed.emergency_contact_name,
        ed.emergency_contact_number,
        ed.sss_no,
        ed.philhealth_no,
        ed.pagibig_no,
        ed.tin_no,
        ed.employment_type
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.id
    LEFT JOIN positions p ON e.position_id = p.id
    LEFT JOIN salary_grades sg ON p.salary_grade_id = sg.id
    LEFT JOIN employee_details ed ON e.id = ed.employee_id
    WHERE e.id = ?
", [$user['employee_id']]);

// Get current salary information
$currentSalary = $db->fetchOne("
    SELECT 
        pe.basic_salary,
        pe.overtime,
        pe.deductions,
        pe.net_pay,
        pp.period_start,
        pp.period_end
    FROM payroll_entries pe
    LEFT JOIN payroll_periods pp ON pe.period_id = pp.id
    WHERE pe.employee_id = ?
    ORDER BY pp.period_start DESC
    LIMIT 1
", [$user['employee_id']]);

// Get performance review information
$performanceInfo = $db->fetchOne("
    SELECT 
        pr.rating,
        pr.review_period_start,
        pr.review_period_end,
        pr.feedback,
        u.username as reviewer_name
    FROM performance_reviews pr
    LEFT JOIN users u ON pr.reviewer_id = u.id
    WHERE pr.employee_id = ?
    ORDER BY pr.review_period_end DESC
    LIMIT 1
", [$user['employee_id']]);

// Get leave balances
$leaveBalances = $db->fetchAll("
    SELECT 
        lb.available_days,
        lb.used_days,
        lp.policy_name,
        lp.leave_type,
        lp.max_balance
    FROM leave_balances lb
    JOIN leave_policies lp ON lb.policy_id = lp.id
    WHERE lb.employee_id = ?
    ORDER BY lp.leave_type
", [$user['employee_id']]);

// Get active benefits
$activeBenefits = $db->fetchAll("
    SELECT 
        be.id,
        hp.plan_name,
        pr.provider_name,
        hp.premium_amount,
        be.enrollment_date,
        be.status
    FROM benefit_enrollments be
    JOIN hmo_plans hp ON be.plan_id = hp.id
    JOIN providers pr ON hp.provider_id = pr.id
    WHERE be.employee_id = ? AND be.status = 'Active'
    ORDER BY be.enrollment_date DESC
", [$user['employee_id']]);

// Get recent documents
$recentDocuments = $db->fetchAll("
    SELECT 
        ed.id,
        ed.document_type,
        ed.upload_date,
        ed.file_path
    FROM employee_documents ed
    WHERE ed.employee_id = ?
    ORDER BY ed.upload_date DESC
    LIMIT 5
", [$user['employee_id']]);

// Get recent activities
$recentActivities = $db->fetchAll("
    SELECT 
        al.action_type,
        al.table_affected,
        al.timestamp,
        al.old_values,
        al.new_values
    FROM audit_logs al
    WHERE JSON_EXTRACT(al.new_values, '$.employee_id') = ? OR JSON_EXTRACT(al.old_values, '$.employee_id') = ?
    ORDER BY al.timestamp DESC
    LIMIT 10
", [$user['employee_id'], $user['employee_id']]);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - My Profile</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">My Profile</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">
                                Personal and employment details with option to update certain fields
                            </p>
                        </div>

                        <!-- Profile Overview -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-6">
                            <div class="flex items-center space-x-6">
                                <div
                                    class="h-20 w-20 rounded-full bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                                    <span class="text-3xl font-bold text-blue-600 dark:text-blue-400">
                                        <?php echo strtoupper(substr($employee['first_name'], 0, 1)); ?>
                                    </span>
                                </div>
                                <div class="flex-1">
                                    <h2 class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                        <?php echo htmlspecialchars($employee['first_name'] . ' ' . $employee['last_name']); ?>
                                    </h2>
                                    <p class="text-lg text-[hsl(var(--muted-foreground))]">
                                        <?php echo htmlspecialchars($employee['position_title'] ?? 'No Position'); ?>
                                    </p>
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                        Employee #<?php echo htmlspecialchars($employee['employee_number']); ?> •
                                        <?php echo htmlspecialchars($employee['department_name'] ?? 'No Department'); ?>
                                    </p>
                                </div>
                                <div class="text-right">
                                    <p class="text-sm text-[hsl(var(--muted-foreground))]">Status</p>
                                    <span
                                        class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400">
                                        <?php echo htmlspecialchars($employee['status']); ?>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Personal Information -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Personal Information
                                </h3>
                            </div>
                            <div class="p-6">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label
                                            class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">First
                                            Name</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo htmlspecialchars($employee['first_name']); ?></p>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Last
                                            Name</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo htmlspecialchars($employee['last_name']); ?></p>
                                    </div>
                                    <div>
                                        <label
                                            class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Birth
                                            Date</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo $employee['birth_date'] ? date('M d, Y', strtotime($employee['birth_date'])) : 'Not provided'; ?>
                                        </p>
                                    </div>
                                    <div>
                                        <label
                                            class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Gender</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo htmlspecialchars($employee['gender'] ?? 'Not provided'); ?></p>
                                    </div>
                                    <div>
                                        <label
                                            class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Civil
                                            Status</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo htmlspecialchars($employee['civil_status'] ?? 'Not provided'); ?>
                                        </p>
                                    </div>
                                    <div>
                                        <label
                                            class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Employment
                                            Type</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo htmlspecialchars($employee['employment_type'] ?? 'Not provided'); ?>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Contact Information -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div
                                class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))] flex justify-between items-center">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Contact Information</h3>
                                <button onclick="openContactModal()"
                                    class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                                    Update
                                </button>
                            </div>
                            <div class="p-6">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label
                                            class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Contact
                                            Number</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo htmlspecialchars($employee['contact_number'] ?? 'Not provided'); ?>
                                        </p>
                                    </div>
                                    <div>
                                        <label
                                            class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Email</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo htmlspecialchars($employee['email'] ?? 'Not provided'); ?></p>
                                    </div>
                                    <div class="md:col-span-2">
                                        <label
                                            class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Address</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo htmlspecialchars($employee['address'] ?? 'Not provided'); ?></p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Emergency Contact -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div
                                class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))] flex justify-between items-center">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Emergency Contact</h3>
                                <button onclick="openEmergencyContactModal()"
                                    class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                                    Update
                                </button>
                            </div>
                            <div class="p-6">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label
                                            class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Emergency
                                            Contact Name</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo htmlspecialchars($employee['emergency_contact_name'] ?? 'Not provided'); ?>
                                        </p>
                                    </div>
                                    <div>
                                        <label
                                            class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Emergency
                                            Contact Number</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo htmlspecialchars($employee['emergency_contact_number'] ?? 'Not provided'); ?>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Employment Information -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Employment Information</h3>
                            </div>
                            <div class="p-6">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Department</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo htmlspecialchars($employee['department_name'] ?? 'No Department'); ?>
                                        </p>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Position</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo htmlspecialchars($employee['position_title'] ?? 'No Position'); ?>
                                        </p>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Salary Grade</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo htmlspecialchars($employee['grade_level'] ?? 'No Grade'); ?>
                                        </p>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Hire Date</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo $employee['hire_date'] ? date('M d, Y', strtotime($employee['hire_date'])) : 'Not provided'; ?>
                                        </p>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Salary Range</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            ₱<?php echo number_format($employee['min_salary'], 0); ?> - ₱<?php echo number_format($employee['max_salary'], 0); ?>
                                        </p>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Current Salary</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo $currentSalary ? '₱' . number_format($currentSalary['basic_salary'], 0) : 'Not available'; ?>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Performance Information -->
                        <?php if ($performanceInfo): ?>
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Performance Information</h3>
                            </div>
                            <div class="p-6">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Current Rating</label>
                                        <div class="flex items-center space-x-2">
                                            <span class="text-2xl font-bold text-[hsl(var(--foreground))]">
                                                <?php echo number_format($performanceInfo['rating'], 1); ?>
                                            </span>
                                            <span class="text-sm text-[hsl(var(--muted-foreground))]">/ 5.0</span>
                                        </div>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Review Period</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo date('M d, Y', strtotime($performanceInfo['review_period_start'])); ?> - 
                                            <?php echo date('M d, Y', strtotime($performanceInfo['review_period_end'])); ?>
                                        </p>
                                    </div>
                                    <div class="md:col-span-2">
                                        <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Feedback</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo htmlspecialchars($performanceInfo['feedback'] ?? 'No feedback available'); ?>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>

                        <!-- Leave Balances -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Leave Balances</h3>
                            </div>
                            <div class="p-6">
                                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                                    <?php foreach ($leaveBalances as $balance): ?>
                                        <div class="p-4 rounded-lg bg-[hsl(var(--muted))]">
                                            <div class="flex items-center justify-between mb-2">
                                                <h4 class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($balance['policy_name']); ?>
                                                </h4>
                                                <span class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($balance['leave_type']); ?>
                                                </span>
                                            </div>
                                            <div class="flex items-center justify-between">
                                                <span class="text-lg font-bold text-[hsl(var(--foreground))]">
                                                    <?php echo number_format($balance['available_days'], 1); ?>
                                                </span>
                                                <span class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    of <?php echo number_format($balance['max_balance'], 1); ?>
                                                </span>
                                            </div>
                                            <div class="w-full bg-gray-200 rounded-full h-2 mt-2">
                                                <div class="bg-blue-600 h-2 rounded-full" style="width: <?php echo ($balance['available_days'] / $balance['max_balance']) * 100; ?>%"></div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Active Benefits -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Active Benefits</h3>
                            </div>
                            <div class="p-6">
                                <div class="space-y-4">
                                    <?php foreach ($activeBenefits as $benefit): ?>
                                        <div class="flex items-center justify-between p-4 rounded-lg bg-[hsl(var(--muted))]">
                                            <div>
                                                <h4 class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($benefit['plan_name']); ?>
                                                </h4>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <?php echo htmlspecialchars($benefit['provider_name']); ?>
                                                </p>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-sm font-bold text-[hsl(var(--foreground))]">
                                                    ₱<?php echo number_format($benefit['premium_amount'], 0); ?>
                                                </p>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">monthly</p>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Recent Documents -->
                        <div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Recent Documents</h3>
                            </div>
                            <div class="p-6">
                                <div class="space-y-3">
                                    <?php foreach ($recentDocuments as $document): ?>
                                        <div class="flex items-center justify-between p-3 rounded-lg bg-[hsl(var(--muted))]">
                                            <div>
                                                <h4 class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?php echo htmlspecialchars($document['document_type']); ?>
                                                </h4>
                                                <p class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    Uploaded: <?php echo date('M d, Y', strtotime($document['upload_date'])); ?>
                                                </p>
                                            </div>
                                            <div class="flex items-center space-x-2">
                                                <button onclick="viewDocument('<?php echo $document['file_path']; ?>')" 
                                                    class="text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300">
                                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                                    </svg>
                                                </button>
                                                <button onclick="downloadDocument('<?php echo $document['file_path']; ?>')" 
                                                    class="text-green-600 hover:text-green-800 dark:text-green-400 dark:hover:text-green-300">
                                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                                    </svg>
                                                </button>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Government IDs -->
                        <div
                            class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                            <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Government IDs</h3>
                            </div>
                            <div class="p-6">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">SSS
                                            Number</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo htmlspecialchars($employee['sss_no'] ?? 'Not provided'); ?></p>
                                    </div>
                                    <div>
                                        <label
                                            class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">PhilHealth
                                            Number</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo htmlspecialchars($employee['philhealth_no'] ?? 'Not provided'); ?>
                                        </p>
                                    </div>
                                    <div>
                                        <label
                                            class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">PagIBIG
                                            Number</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo htmlspecialchars($employee['pagibig_no'] ?? 'Not provided'); ?>
                                        </p>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">TIN
                                            Number</label>
                                        <p class="text-sm text-[hsl(var(--muted-foreground))]">
                                            <?php echo htmlspecialchars($employee['tin_no'] ?? 'Not provided'); ?></p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>
                </main>
            </div>
        </div>
    </div>

    <!-- Contact Information Modal -->
    <div id="contactModal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50">
        <div class="bg-[hsl(var(--card))] rounded-lg p-6 w-full max-w-md mx-4">
            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Update Contact Information</h3>
            <form method="POST">
                <input type="hidden" name="action" value="update_contact">
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Contact
                            Number</label>
                        <input type="text" name="contact_number"
                            value="<?php echo htmlspecialchars($employee['contact_number'] ?? ''); ?>"
                            class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Email</label>
                        <input type="email" name="email"
                            value="<?php echo htmlspecialchars($employee['email'] ?? ''); ?>"
                            class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Address</label>
                        <textarea name="address" rows="3"
                            class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"><?php echo htmlspecialchars($employee['address'] ?? ''); ?></textarea>
                    </div>
                </div>
                <div class="flex justify-end space-x-3 mt-6">
                    <button type="button" onclick="closeContactModal()"
                        class="px-4 py-2 text-[hsl(var(--muted-foreground))] hover:text-[hsl(var(--foreground))]">
                        Cancel
                    </button>
                    <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                        Update
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Emergency Contact Modal -->
    <div id="emergencyContactModal"
        class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50">
        <div class="bg-[hsl(var(--card))] rounded-lg p-6 w-full max-w-md mx-4">
            <h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Update Emergency Contact</h3>
            <form method="POST">
                <input type="hidden" name="action" value="update_emergency_contact">
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Emergency Contact
                            Name</label>
                        <input type="text" name="emergency_contact_name"
                            value="<?php echo htmlspecialchars($employee['emergency_contact_name'] ?? ''); ?>"
                            class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">Emergency Contact
                            Number</label>
                        <input type="text" name="emergency_contact_number"
                            value="<?php echo htmlspecialchars($employee['emergency_contact_number'] ?? ''); ?>"
                            class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
                <div class="flex justify-end space-x-3 mt-6">
                    <button type="button" onclick="closeEmergencyContactModal()"
                        class="px-4 py-2 text-[hsl(var(--muted-foreground))] hover:text-[hsl(var(--foreground))]">
                        Cancel
                    </button>
                    <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                        Update
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="/HR4_COMPEN&INTELLI/shared/scripts.js"></script>
    <script>
        function openContactModal() {
            document.getElementById('contactModal').classList.remove('hidden');
            document.getElementById('contactModal').classList.add('flex');
        }

        function closeContactModal() {
            document.getElementById('contactModal').classList.add('hidden');
            document.getElementById('contactModal').classList.remove('flex');
        }

        function openEmergencyContactModal() {
            document.getElementById('emergencyContactModal').classList.remove('hidden');
            document.getElementById('emergencyContactModal').classList.add('flex');
        }

        function closeEmergencyContactModal() {
            document.getElementById('emergencyContactModal').classList.add('hidden');
            document.getElementById('emergencyContactModal').classList.remove('flex');
        }

        function viewDocument(filePath) {
            // Open document in new tab
            window.open(filePath, '_blank');
        }

        function downloadDocument(filePath) {
            // Create a temporary link to download the file
            const link = document.createElement('a');
            link.href = filePath;
            link.download = filePath.split('/').pop();
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }
    </script>
</body>

</html>