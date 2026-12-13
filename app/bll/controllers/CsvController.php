<?php
/* =============================================================================
   CsvController — CSV export / import (administrator).
   GET  /api/csv/export/{entity}   entity = users | staff | vehicles | orders → file download
   POST /api/csv/import/{entity}   multipart: file → {rows, imported, errors:[{line, error}]}
   ============================================================================= */
class CsvController extends Controller
{
    public function routes(): array
    {
        return [
            ['GET', 'export/{entity}', 'export'],
            ['POST', 'import/{entity}', 'import'],
        ];
    }

    public function export(array $params): void
    {
        $this->requireRole('admin');
        [$name, $csv] = (new CsvService())->export($params['entity']);
        Response::download($csv, $name, 'text/csv');
    }

    public function import(array $params): void
    {
        $admin = $this->requireRole('admin');
        $this->ok((new CsvService())->import($admin, $params['entity'], Request::file('file')));
    }
}
