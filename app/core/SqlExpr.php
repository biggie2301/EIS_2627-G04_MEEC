<?php
/* =============================================================================
   SqlExpr — a fixed SQL fragment for OrderDao::changeStatus(), e.g.
       ['attempt' => new SqlExpr('attempt + 1'), 'completed_at' => new SqlExpr('NOW()')]
   Only ever built with text written in our code, never with user input.
   ============================================================================= */
class SqlExpr
{
    public string $sql;

    public function __construct(string $sql)
    {
        $this->sql = $sql;
    }
}
