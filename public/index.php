<?php

declare(strict_types=1);

/**
 * Minimal REST entrypoint for order-sync-api.
 *
 *   POST /allocate
 *   Body: { "site": "ca-main", "idempotency_key": "order-abc-123" }
 *   ->    { "order_number": 1041, "site": "ca-main", "replayed": false }
 *
 * Run locally:
 *   php -S localhost:8080 -t public
 */

require __DIR__ . '/../src/OrderNumberService.php';

use Shayan\OrderSync\OrderNumberService;

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $_SERVER['REQUEST_URI'] !== '/allocate') {
    http_response_code(404);
    echo json_encode(['error' => 'Not found. Use POST /allocate.']);
    return;
}

$payload = json_decode(file_get_contents('php://input') ?: '', true) ?? [];

try {
    // Configure via environment; falls back to a local dev database.
    $dsn  = getenv('DB_DSN')  ?: 'mysql:host=127.0.0.1;dbname=order_sync;charset=utf8mb4';
    $user = getenv('DB_USER') ?: 'root';
    $pass = getenv('DB_PASS') ?: '';

    $service = new OrderNumberService(new PDO($dsn, $user, $pass));

    $result = $service->allocate(
        (string) ($payload['site'] ?? ''),
        (string) ($payload['idempotency_key'] ?? '')
    );

    echo json_encode($result);
} catch (\Throwable $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
}
