<?php

declare(strict_types=1);

namespace Shayan\OrderSync;

use PDO;
use RuntimeException;

/**
 * Assigns globally-sequential order numbers across multiple sites/stores,
 * safely and without duplicates, even under concurrent requests.
 *
 * Design notes
 * ------------
 * - Idempotency: every request carries a client-supplied idempotency key.
 *   Replaying the same key returns the same order number instead of burning
 *   a new one. This makes network retries safe.
 * - Concurrency: allocation happens inside a transaction and locks the
 *   counter row (SELECT ... FOR UPDATE), so two simultaneous callers can
 *   never receive the same number.
 * - Auditability: every allocation is written to `order_allocations` with the
 *   requesting site and timestamp, so any number can be traced back later.
 */
final class OrderNumberService
{
    public function __construct(private PDO $db)
    {
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /**
     * Allocate (or replay) an order number for a given site.
     *
     * @param string $site           Short site/store code, e.g. "ca-main".
     * @param string $idempotencyKey Unique per logical order attempt.
     * @return array{order_number:int, site:string, replayed:bool}
     */
    public function allocate(string $site, string $idempotencyKey): array
    {
        $site = trim($site);
        $idempotencyKey = trim($idempotencyKey);

        if ($site === '' || $idempotencyKey === '') {
            throw new RuntimeException('site and idempotency_key are required.');
        }

        $this->db->beginTransaction();

        try {
            // 1. Replay guard — has this exact attempt already been served?
            $existing = $this->findByIdempotencyKey($idempotencyKey);
            if ($existing !== null) {
                $this->db->commit();
                return [
                    'order_number' => (int) $existing['order_number'],
                    'site'         => (string) $existing['site'],
                    'replayed'     => true,
                ];
            }

            // 2. Lock the shared counter and take the next value.
            $next = $this->nextSequenceValue();

            // 3. Record the allocation for audit + future replays.
            $insert = $this->db->prepare(
                'INSERT INTO order_allocations (order_number, site, idempotency_key, created_at)
                 VALUES (:order_number, :site, :idempotency_key, NOW())'
            );
            $insert->execute([
                ':order_number'    => $next,
                ':site'            => $site,
                ':idempotency_key' => $idempotencyKey,
            ]);

            $this->db->commit();

            return ['order_number' => $next, 'site' => $site, 'replayed' => false];
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    private function findByIdempotencyKey(string $key): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT order_number, site FROM order_allocations WHERE idempotency_key = :k LIMIT 1'
        );
        $stmt->execute([':k' => $key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    private function nextSequenceValue(): int
    {
        // Row-level lock: any concurrent caller waits here until we commit.
        $locked = $this->db->query(
            'SELECT current_value FROM order_sequence WHERE id = 1 FOR UPDATE'
        )->fetchColumn();

        if ($locked === false) {
            throw new RuntimeException('order_sequence is not initialized. Run schema.sql.');
        }

        $next = (int) $locked + 1;
        $this->db->prepare('UPDATE order_sequence SET current_value = :v WHERE id = 1')
                 ->execute([':v' => $next]);

        return $next;
    }
}
