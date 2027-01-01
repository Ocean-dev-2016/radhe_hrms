<?php
/**
 * List footer helpers for "Showing X to Y of Z entries".
 */
if (!function_exists('listShowingText')) {
    function listShowingText($offset, $limit, $total_records)
    {
        $total_records = (int) $total_records;
        $offset = max(0, (int) $offset);
        $limit = max(0, (int) $limit);

        if ($total_records <= 0 || $offset >= $total_records) {
            $start = 0;
            $end = 0;
        } else {
            $start = $offset + 1;
            $end = min($offset + $limit, $total_records);
        }

        return "Showing $start to $end of $total_records entries";
    }
}

if (!function_exists('listPagerBar')) {
    function listPagerBar($offset, $limit, $total_records, $pagination_html = '')
    {
        $info = htmlspecialchars(listShowingText($offset, $limit, $total_records), ENT_QUOTES, 'UTF-8');

        return '<div class="d-flex flex-column flex-md-row align-items-center justify-content-between gap-3">'
            . '<div class="text-muted small order-2 order-md-1">' . $info . '</div>'
            . '<div class="order-1 order-md-2">' . $pagination_html . '</div>'
            . '</div>';
    }
}
