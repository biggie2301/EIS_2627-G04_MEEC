<?php
/* =============================================================================
   Database — the single PDO connection to MySQL/MariaDB.
   -----------------------------------------------------------------------------
   Only the Data Access Layer (app/dal) uses this class. PDO is configured so
   that:
     • every error throws a PDOException (no silent failures);
     • rows come back as associative arrays (['order_id' => 1001, ...]);
     • prepared statements are real server-side prepared statements
       (ATTR_EMULATE_PREPARES = false), so values are always sent separately
       from the SQL text — this is what makes SQL injection impossible.
   transaction() runs several queries as one unit: all of them are saved, or
   none is (e.g. create a route AND assign its orders).
   ============================================================================= */
class Database
{
    private static ?PDO $pdo = null;

    public static function get(): PDO
    {
        if (self::$pdo === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                config('db.host'),
                (int) config('db.port', 3306),
                config('db.name'),
                config('db.charset', 'utf8mb4')
            );
            try {
                self::$pdo = new PDO($dsn, config('db.user'), config('db.pass'), [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]);
            } catch (PDOException $e) {
                throw new ApiException(
                    'Cannot connect to the database. Is MySQL running in XAMPP and was database/cms.sql imported?',
                    503
                );
            }
        }
        return self::$pdo;
    }

    /**
     * Runs $work inside a transaction. If $work throws, everything it did is
     * rolled back and the exception continues to the caller.
     * Example: Database::transaction(function () use ($dao) { ...; return $id; });
     */
    public static function transaction(callable $work)
    {
        $pdo = self::get();
        if ($pdo->inTransaction()) {          // already inside one: just run it
            return $work();
        }
        $pdo->beginTransaction();
        try {
            $result = $work();
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
