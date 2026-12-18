<?php
declare(strict_types=1);

namespace XP\Repositories;

use PDOException;
use Throwable;

/** One transaction helper for the repositories that change rows. Uses $this->pdo. */
trait Transactions
{
    /** Runs $work in one READ COMMITTED transaction; anything it throws rolls it back. */
    public function transaction(callable $work): mixed
    {
        if ($this->pdo->inTransaction()) {
            // refused before anything runs, so the caller's transaction is left as it was
            throw new \LogicException('A transaction cannot be started inside another.');
        }
        for ($attempt = 1; ; $attempt++) {
            try {
                $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
                $this->pdo->beginTransaction();
                $result = $work();
                $this->pdo->commit();
                return $result;
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                // deadlock or lock wait timeout: try once more, then give up politely
                if (!$e instanceof PDOException || !in_array($e->errorInfo[1] ?? 0, [1205, 1213], true)) {
                    throw $e;
                }
                if ($attempt >= 2) {
                    throw new BusyException('The rows are being changed by another request.', 0, $e);
                }
            }
        }
    }
}
