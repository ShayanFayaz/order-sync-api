<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Shayan\OrderSync\OrderNumberService;

require_once __DIR__ . '/../src/OrderNumberService.php';

/**
 * Uses an in-memory SQLite database so the tests run anywhere with no setup.
 * The production target is MySQL; the SQL used here is intentionally portable.
 */
final class OrderNumberServiceTest extends TestCase
{
    private PDO $db;

    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->exec('CREATE TABLE order_sequence (id INTEGER PRIMARY KEY, current_value INTEGER NOT NULL)');
        $this->db->exec('INSERT INTO order_sequence (id, current_value) VALUES (1, 0)');
        $this->db->exec(
            'CREATE TABLE order_allocations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_number INTEGER NOT NULL UNIQUE,
                site TEXT NOT NULL,
                idempotency_key TEXT NOT NULL UNIQUE,
                created_at TEXT NOT NULL
            )'
        );
    }

    public function testNumbersAreSequential(): void
    {
        $service = new OrderNumberService($this->db);

        $this->assertSame(1, $service->allocate('ca-main', 'k1')['order_number']);
        $this->assertSame(2, $service->allocate('ca-main', 'k2')['order_number']);
        $this->assertSame(3, $service->allocate('us-main', 'k3')['order_number']);
    }

    public function testSameIdempotencyKeyReplaysSameNumber(): void
    {
        $service = new OrderNumberService($this->db);

        $first  = $service->allocate('ca-main', 'same-key');
        $second = $service->allocate('ca-main', 'same-key');

        $this->assertSame($first['order_number'], $second['order_number']);
        $this->assertFalse($first['replayed']);
        $this->assertTrue($second['replayed']);
    }

    public function testEmptyInputIsRejected(): void
    {
        $this->expectException(RuntimeException::class);
        (new OrderNumberService($this->db))->allocate('', '');
    }
}
