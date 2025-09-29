<?php
// Table Helper - Reusable table components with pagination
class TableHelper
{
    private $db;
    private $perPage = 10;

    public function __construct($database)
    {
        $this->db = $database;
    }

    public function paginate($query, $params = [], $currentPage = 1, $perPage = null)
    {
        if ($perPage) {
            $this->perPage = $perPage;
        }

        // Ensure currentPage is an integer
        $currentPage = (int) $currentPage;
        if ($currentPage < 1) {
            $currentPage = 1;
        }

        // Get total count
        $countQuery = "SELECT COUNT(*) as total FROM ($query) as count_table";
        $totalRecords = $this->db->fetchOne($countQuery, $params)['total'] ?? 0;
        $totalRecords = (int) $totalRecords;

        // Calculate pagination
        $totalPages = ceil($totalRecords / $this->perPage);
        $offset = ($currentPage - 1) * $this->perPage;

        // Add LIMIT and OFFSET to query
        $paginatedQuery = $query . " LIMIT {$this->perPage} OFFSET {$offset}";
        $records = $this->db->fetchAll($paginatedQuery, $params);

        return [
            'records' => $records,
            'pagination' => [
                'current_page' => $currentPage,
                'total_pages' => $totalPages,
                'total_records' => $totalRecords,
                'per_page' => $this->perPage,
                'has_prev' => $currentPage > 1,
                'has_next' => $currentPage < $totalPages,
                'prev_page' => $currentPage - 1,
                'next_page' => $currentPage + 1
            ]
        ];
    }

    public function renderPagination($pagination, $baseUrl)
    {
        if ($pagination['total_pages'] <= 1)
            return '';

        $html = '<div class="flex items-center justify-between px-4 py-3 bg-[hsl(var(--card))] border-t border-[hsl(var(--border))]">';
        $html .= '<div class="flex items-center text-sm text-[hsl(var(--muted-foreground))]">';
        $html .= '<span>Showing ' . (($pagination['current_page'] - 1) * $pagination['per_page'] + 1) . ' to ' . min($pagination['current_page'] * $pagination['per_page'], $pagination['total_records']) . ' of ' . $pagination['total_records'] . ' results</span>';
        $html .= '</div>';

        $html .= '<div class="flex items-center space-x-2">';

        // Previous button
        if ($pagination['has_prev']) {
            $html .= '<a href="' . $baseUrl . '&page=' . $pagination['prev_page'] . '" class="px-3 py-2 text-sm font-medium text-[hsl(var(--foreground))] bg-[hsl(var(--background))] border border-[hsl(var(--border))] rounded-md hover:bg-[hsl(var(--accent))] transition-colors">Previous</a>';
        } else {
            $html .= '<span class="px-3 py-2 text-sm font-medium text-[hsl(var(--muted-foreground))] bg-[hsl(var(--muted))] border border-[hsl(var(--border))] rounded-md cursor-not-allowed">Previous</span>';
        }

        // Page numbers
        $start = max(1, $pagination['current_page'] - 2);
        $end = min($pagination['total_pages'], $pagination['current_page'] + 2);

        for ($i = $start; $i <= $end; $i++) {
            if ($i == $pagination['current_page']) {
                $html .= '<span class="px-3 py-2 text-sm font-medium text-[hsl(var(--primary-foreground))] bg-[hsl(var(--primary))] border border-[hsl(var(--primary))] rounded-md">' . $i . '</span>';
            } else {
                $html .= '<a href="' . $baseUrl . '&page=' . $i . '" class="px-3 py-2 text-sm font-medium text-[hsl(var(--foreground))] bg-[hsl(var(--background))] border border-[hsl(var(--border))] rounded-md hover:bg-[hsl(var(--accent))] transition-colors">' . $i . '</a>';
            }
        }

        // Next button
        if ($pagination['has_next']) {
            $html .= '<a href="' . $baseUrl . '&page=' . $pagination['next_page'] . '" class="px-3 py-2 text-sm font-medium text-[hsl(var(--foreground))] bg-[hsl(var(--background))] border border-[hsl(var(--border))] rounded-md hover:bg-[hsl(var(--accent))] transition-colors">Next</a>';
        } else {
            $html .= '<span class="px-3 py-2 text-sm font-medium text-[hsl(var(--muted-foreground))] bg-[hsl(var(--muted))] border border-[hsl(var(--border))] rounded-md cursor-not-allowed">Next</span>';
        }

        $html .= '</div>';
        $html .= '</div>';

        return $html;
    }

    public function renderTable($headers, $data, $pagination = null, $baseUrl = '')
    {
        $html = '<div class="overflow-hidden">';
        $html .= '<div class="overflow-x-auto max-h-96">';
        $html .= '<table class="w-full text-sm">';

        // Table header
        $html .= '<thead class="bg-[hsl(var(--secondary))] sticky top-0 z-10">';
        $html .= '<tr>';
        foreach ($headers as $header) {
            $html .= '<th class="text-left px-4 py-3 font-semibold text-[hsl(var(--foreground))]">' . $header . '</th>';
        }
        $html .= '</tr>';
        $html .= '</thead>';

        // Table body
        $html .= '<tbody>';
        if (empty($data)) {
            $html .= '<tr><td colspan="' . count($headers) . '" class="px-4 py-8 text-center text-[hsl(var(--muted-foreground))]">No records found</td></tr>';
        } else {
            foreach ($data as $row) {
                $html .= '<tr class="border-t border-[hsl(var(--border))] hover:bg-[hsl(var(--accent))]">';
                foreach ($row as $cell) {
                    $html .= '<td class="px-4 py-3">' . $cell . '</td>';
                }
                $html .= '</tr>';
            }
        }
        $html .= '</tbody>';
        $html .= '</table>';
        $html .= '</div>';

        // Pagination
        if ($pagination) {
            $html .= $this->renderPagination($pagination, $baseUrl);
        }

        $html .= '</div>';
        return $html;
    }

    public function renderSearchFilter($fields, $currentValues = [])
    {
        $html = '<div class="rounded-lg border border-[hsl(var(--border))] bg-[hsl(var(--card))] p-4 mb-6">';
        $html .= '<h3 class="text-lg font-semibold text-[hsl(var(--foreground))] mb-4">Search & Filter</h3>';
        $html .= '<form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">';

        foreach ($fields as $field) {
            $html .= '<div>';
            $html .= '<label class="block text-sm font-medium text-[hsl(var(--foreground))] mb-2">' . $field['label'] . '</label>';

            if ($field['type'] === 'select') {
                $html .= '<select name="' . $field['name'] . '" class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">';
                $html .= '<option value="">' . $field['placeholder'] . '</option>';
                foreach ($field['options'] as $value => $label) {
                    $selected = (isset($currentValues[$field['name']]) && $currentValues[$field['name']] == $value) ? 'selected' : '';
                    $html .= '<option value="' . $value . '" ' . $selected . '>' . $label . '</option>';
                }
                $html .= '</select>';
            } else {
                $value = $currentValues[$field['name']] ?? '';
                $html .= '<input type="' . $field['type'] . '" name="' . $field['name'] . '" value="' . htmlspecialchars($value) . '" placeholder="' . $field['placeholder'] . '" class="w-full px-3 py-2 border border-[hsl(var(--border))] rounded-md bg-[hsl(var(--background))] text-[hsl(var(--foreground))] focus:outline-none focus:ring-2 focus:ring-[hsl(var(--ring))]">';
            }
            $html .= '</div>';
        }

        $html .= '<div class="flex items-end">';
        $html .= '<button type="submit" class="w-full bg-[hsl(var(--primary))] text-[hsl(var(--primary-foreground))] h-10 px-4 rounded-md text-sm font-medium hover:bg-[hsl(var(--primary))]/90 transition-colors">Apply Filters</button>';
        $html .= '</div>';
        $html .= '</form>';
        $html .= '</div>';

        return $html;
    }
}
?>




