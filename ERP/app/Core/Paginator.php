<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Reusable array/list pagination helper preserving current GET query parameters.
 */
final class Paginator
{
    public static function paginate(array $items, int $page = 1, int $perPage = 15): array
    {
        $total = count($items);
        $perPage = max(1, min(100, $perPage));
        $totalPages = max(1, (int)ceil($total / $perPage));
        $currentPage = max(1, min($page, $totalPages));
        $offset = ($currentPage - 1) * $perPage;

        return [
            'items'       => array_slice($items, $offset, $perPage),
            'total'       => $total,
            'per_page'    => $perPage,
            'page'        => $currentPage,
            'total_pages' => $totalPages,
            'has_prev'    => $currentPage > 1,
            'has_next'    => $currentPage < $totalPages,
            'from'        => $total > 0 ? ($offset + 1) : 0,
            'to'          => min($total, $offset + $perPage),
        ];
    }

    /**
     * Build pagination metadata from an already SQL-sliced result page (`LIMIT` / `OFFSET`).
     */
    public static function fromSlice(array $pageItems, int $total, int $page = 1, int $perPage = 15): array
    {
        $total = max(0, $total);
        $perPage = max(1, min(100, $perPage));
        $totalPages = max(1, (int)ceil($total / $perPage));
        $currentPage = max(1, min($page, $totalPages));
        $offset = ($currentPage - 1) * $perPage;

        return [
            'items'       => $pageItems,
            'total'       => $total,
            'per_page'    => $perPage,
            'page'        => $currentPage,
            'total_pages' => $totalPages,
            'has_prev'    => $currentPage > 1,
            'has_next'    => $currentPage < $totalPages,
            'from'        => $total > 0 ? ($offset + 1) : 0,
            'to'          => $total > 0 ? min($total, $offset + count($pageItems)) : 0,
        ];
    }

    public static function clampPage(int $page, int $total, int $perPage = 15): int
    {
        $perPage = max(1, min(100, $perPage));
        $totalPages = max(1, (int)ceil(max(0, $total) / $perPage));
        return max(1, min($page, $totalPages));
    }

    public static function pageUrl(int $page): string
    {
        $path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $query = $_GET;
        $query['page'] = $page;
        return $path . '?' . http_build_query($query);
    }
}
