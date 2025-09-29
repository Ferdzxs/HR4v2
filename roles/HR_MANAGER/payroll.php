<?php
// HR Manager - Payroll Overview
include_once __DIR__ . '/../../shared/header.php';
include_once __DIR__ . '/../../shared/sidebar.php';
include_once __DIR__ . '/../../routing/rbac.php';
include_once __DIR__ . '/../../shared/database_helper.php';

$activeId = 'payroll';
$sidebarItems = $SIDEBAR_ITEMS[$user['role']] ?? [];

$db = new DatabaseHelper();

$periodId = isset($_GET['period']) ? intval($_GET['period']) : null;

$periods = $db->fetchAll("
    SELECT id, period_start, period_end, status, processed_date
    FROM payroll_periods
    ORDER BY period_start DESC
    LIMIT 12
");

if (!$periodId && $periods) {
    $periodId = $periods[0]['id'];
}

$summary = $db->fetchOne("
    SELECT COUNT(pe.id) as employee_count, SUM(pe.net_pay) as total_payroll, SUM(pe.overtime) as total_ot, SUM(pe.deductions) as total_deductions
    FROM payroll_entries pe
    WHERE pe.period_id = ?
", [$periodId]);

$entries = $db->fetchAll("
    SELECT pe.id, pe.basic_salary, pe.overtime, pe.deductions, pe.net_pay,
           e.employee_number, CONCAT(e.first_name,' ',e.last_name) as employee_name, d.department_name
    FROM payroll_entries pe
    JOIN employees e ON pe.employee_id = e.id
    LEFT JOIN departments d ON e.department_id = d.id
    WHERE pe.period_id = ?
    ORDER BY d.department_name, employee_name
", [$periodId]);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR4 - Payroll Overview</title>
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
                            <h1 class="text-2xl font-bold text-[hsl(var(--foreground))]">Payroll Overview</h1>
                            <p class="text-sm text-[hsl(var(--muted-foreground))] mt-1">Recent payroll periods and
                                entries</p>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div
                                class="md:col-span-1 rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                    <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Periods</h3>
                                </div>
                                <ul>
                                    <?php foreach ($periods as $p): ?>
                                        <li class="border-b border-[hsl(var(--border))]">
                                            <a class="block px-4 py-3 hover:bg-[hsl(var(--muted))] <?php echo $p['id'] === $periodId ? 'bg-[hsl(var(--muted))]' : '' ?>"
                                                href="?page=payroll&period=<?= $p['id'] ?>">
                                                <div class="text-sm font-medium text-[hsl(var(--foreground))]">
                                                    <?= date('M d', strtotime($p['period_start'])) ?> -
                                                    <?= date('M d, Y', strtotime($p['period_end'])) ?>
                                                </div>
                                                <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                    <span
                                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo match ($p['status']) { 'Open' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20 dark:text-yellow-400', 'Processed' => 'bg-green-100 text-green-800 dark:bg-green-900/20 dark:text-green-400', 'Closed' => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400', default => 'bg-gray-100 text-gray-800 dark:bg-gray-900/20 dark:text-gray-400'}; ?>"><?= htmlspecialchars($p['status']) ?></span>
                                                    <?php if ($p['processed_date']): ?> • Processed
                                                        <?= date('M d, Y', strtotime($p['processed_date'])) ?>     <?php endif; ?>
                                                </div>
                                            </a>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>

                            <div class="md:col-span-2 space-y-4">
                                <div class="grid grid-cols-3 gap-4">
                                    <div
                                        class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                        <p class="text-xs text-[hsl(var(--muted-foreground))]">Employees</p>
                                        <p class="text-xl font-bold text-[hsl(var(--foreground))]">
                                            <?= $summary['employee_count'] ?? 0 ?>
                                        </p>
                                    </div>
                                    <div
                                        class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                        <p class="text-xs text-[hsl(var(--muted-foreground))]">Total Payroll</p>
                                        <p class="text-xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?= number_format($summary['total_payroll'] ?? 0, 0) ?></p>
                                    </div>
                                    <div
                                        class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4">
                                        <p class="text-xs text-[hsl(var(--muted-foreground))]">Overtime</p>
                                        <p class="text-xl font-bold text-[hsl(var(--foreground))]">
                                            ₱<?= number_format($summary['total_ot'] ?? 0, 0) ?></p>
                                    </div>
                                </div>

                                <div
                                    class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] overflow-hidden">
                                    <div class="p-4 border-b border-[hsl(var(--border))] bg-[hsl(var(--secondary))]">
                                        <h3 class="text-lg font-semibold text-[hsl(var(--foreground))]">Entries</h3>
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
                                                        Basic</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        OT</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Deductions</th>
                                                    <th
                                                        class="px-6 py-3 text-left text-xs font-medium text-[hsl(var(--muted-foreground))] uppercase tracking-wider">
                                                        Net Pay</th>
                                                </tr>
                                            </thead>
                                            <tbody
                                                class="bg-[hsl(var(--background))] divide-y divide-[hsl(var(--border))]">
                                                <?php foreach ($entries as $en): ?>
                                                    <tr>
                                                        <td class="px-6 py-4 text-sm text-[hsl(var(--foreground))]">
                                                            <div class="font-medium">
                                                                <?= htmlspecialchars($en['employee_name']) ?>
                                                            </div>
                                                            <div class="text-xs text-[hsl(var(--muted-foreground))]">
                                                                <?= htmlspecialchars($en['employee_number']) ?>
                                                            </div>
                                                        </td>
                                                        <td class="px-6 py-4 text-sm text-[hsl(var(--foreground))]">
                                                            <?= htmlspecialchars($en['department_name']) ?>
                                                        </td>
                                                        <td class="px-6 py-4 text-sm text-[hsl(var(--foreground))]">
                                                            ₱<?= number_format($en['basic_salary'], 0) ?></td>
                                                        <td class="px-6 py-4 text-sm text-[hsl(var(--foreground))]">
                                                            ₱<?= number_format($en['overtime'], 0) ?></td>
                                                        <td class="px-6 py-4 text-sm text-[hsl(var(--foreground))]">
                                                            ₱<?= number_format($en['deductions'], 0) ?></td>
                                                        <td class="px-6 py-4 text-sm text-[hsl(var(--foreground))]">
                                                            ₱<?= number_format($en['net_pay'], 0) ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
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