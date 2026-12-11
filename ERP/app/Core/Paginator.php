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

    public static function pageUrl(int $page): string
    {
        $path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $query = $_GET;
        $query['page'] = $page;
        return $path . '?' . http_build_query($query);
    }
}
