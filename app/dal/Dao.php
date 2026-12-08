<?php
/* =============================================================================
   Dao — base class of the Data Access Layer (DAO = Data Access Object).
   -----------------------------------------------------------------------------
   Every DAO (UserDao, OrderDao, …) extends this class and is the ONLY place
   where SQL is written. All queries are prepared statements with
   placeholders (? or :name); the values are passed separately in $params,
   so user input is never glued into the SQL text (no SQL injection).

       class ProductDao extends Dao
       {
           public function byClient(int $clientId): array
           {
               return $this->all(
                   'SELECT * FROM products WHERE client_id = ? ORDER BY created_at DESC',
                   [$clientId]
               );
           }
       }
   ============================================================================= */
abstract class Dao
{
    protected PDO $db;

    public function __construct()
    {
        $this->db = Database::get();
    }

    /** All rows of a SELECT. */
    protected function all(string $sql, array $params = []): array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** The first row of a SELECT, or null if there is none. */
    protected function one(string $sql, array $params = []): ?array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** A single value (e.g. SELECT COUNT(*) ...), or null. */
    protected function value(string $sql, array $params = [])
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $value = $stmt->fetchColumn();
        return $value === false ? null : $value;
    }

    /** INSERT and return the new AUTO_INCREMENT id. */
    protected function insert(string $sql, array $params = []): int
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (int) $this->db->lastInsertId();
    }

    /** UPDATE / DELETE and return the number of rows changed. */
    protected function run(string $sql, array $params = []): int
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }
}
