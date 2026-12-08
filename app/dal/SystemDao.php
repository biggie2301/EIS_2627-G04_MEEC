<?php
/* =============================================================================
   SystemDao — technical information about the database (used by /api/status
   to check that the setup works).
   ============================================================================= */
class SystemDao extends Dao
{
    /** Server version, database name and the number of rows in each table. */
    public function info(): array
    {
        $tables = $this->all(
            'SELECT TABLE_NAME AS name, TABLE_TYPE AS type
               FROM information_schema.TABLES
              WHERE TABLE_SCHEMA = DATABASE()
              ORDER BY TABLE_NAME'
        );
        $counts = [];
        foreach ($tables as $t) {
            if ($t['type'] === 'BASE TABLE') {
                /* table names come from information_schema, not from the user */
                $counts[$t['name']] = (int) $this->value('SELECT COUNT(*) FROM `' . $t['name'] . '`');
            }
        }
        return [
            'server'   => $this->value('SELECT VERSION()'),
            'database' => $this->value('SELECT DATABASE()'),
            'time'     => $this->value('SELECT NOW()'),
            'tables'   => $counts,
        ];
    }
}
