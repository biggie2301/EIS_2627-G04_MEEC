<?php
/* =============================================================================
   CsvService — CSV export and import for the administrator (back-office).
   -----------------------------------------------------------------------------
   EXPORT  users | staff | vehicles | orders → a CSV file (";" separated, UTF-8
           with BOM so Excel opens it with the right columns and accents).
   IMPORT  users | staff | vehicles | orders from a CSV file (";" or ","):
     • the first line must have the column names (any order);
     • every row is validated with the same rules as the forms;
     • valid rows are saved (each one in its own transaction), invalid rows
       are skipped and reported with their line number and the reason.
   Columns accepted:
     users    name;username;email;phone;nif;role;password   (role client|courier|staff)
     staff    name;username;email;phone;nif;password
     vehicles courier_email;type;license_plate;model;insurance_expiry_date;inspection_expiry_date
     orders   client_email;origin_lat;origin_long;dest_lat;dest_long;description;category;weight_kg;volume_m3;quantity
   Imported accounts are approved by the importing admin; without a password
   column they get the password "demo123". Imported vehicles wait for staff
   approval; imported orders wait for payment.
   ============================================================================= */
class CsvService
{
    public const ENTITIES = ['users', 'staff', 'vehicles', 'orders'];
    private const DEFAULT_PASSWORD = 'demo123';

    private CsvDao $dao;

    public function __construct()
    {
        $this->dao = new CsvDao();
    }

    /** [file name, CSV text] */
    public function export(string $entity): array
    {
        switch ($entity) {
            case 'users':    $rows = $this->dao->users(); break;
            case 'staff':    $rows = $this->dao->users('staff'); break;
            case 'vehicles': $rows = $this->dao->vehicles(); break;
            case 'orders':   $rows = $this->dao->orders(); break;
            default: throw new ApiException('Unknown export: ' . $entity, 404);
        }
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");                                  // UTF-8 BOM for Excel
        if ($rows) {
            fputcsv($out, array_keys($rows[0]), ';', '"', '\\');
            foreach ($rows as $r) {
                fputcsv($out, array_values($r), ';', '"', '\\');
            }
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);
        return ['cms_' . $entity . '_' . date('Ymd_His') . '.csv', $csv];
    }

    public function import(array $admin, string $entity, ?array $file): array
    {
        if (!in_array($entity, self::ENTITIES, true)) {
            throw new ApiException('Unknown import: ' . $entity, 404);
        }
        if ($file === null) {
            throw new ApiException('Choose a CSV file', 422, ['file' => 'Choose a CSV file']);
        }
        if ($file['size'] > 2 * 1024 * 1024 || strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'csv') {
            throw new ApiException('Use a .csv file of at most 2 MB', 422, ['file' => 'Use a .csv file of at most 2 MB']);
        }
        $rows = $this->read($file['tmp_name']);
        $imported = 0;
        $errors = [];
        foreach ($rows as $line => $row) {
            try {
                Database::transaction(function () use ($entity, $row, $admin) {
                    switch ($entity) {
                        case 'users':    $this->importUser($row, $admin, null); break;
                        case 'staff':    $this->importUser($row, $admin, 'staff'); break;
                        case 'vehicles': $this->importVehicle($row); break;
                        case 'orders':   $this->importOrder($row); break;
                    }
                });
                $imported++;
            } catch (ApiException $e) {
                $errors[] = ['line' => $line, 'error' => $e->fields() ? implode('; ', $e->fields()) : $e->getMessage()];
            }
        }
        return ['entity' => $entity, 'rows' => count($rows), 'imported' => $imported, 'errors' => $errors];
    }

    /** Reads the CSV: header line → associative rows, keyed by file line number. */
    private function read(string $path): array
    {
        $text = file_get_contents($path);
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        $firstLine = strtok($text, "\n");
        $sep = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';
        $lines = preg_split('/\r\n|\n|\r/', trim($text));
        $header = array_map(function ($h) { return strtolower(trim($h)); }, str_getcsv(array_shift($lines), $sep, '"', '\\'));
        $rows = [];
        foreach ($lines as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            $values = str_getcsv($line, $sep, '"', '\\');
            $rows[$i + 2] = array_combine($header, array_pad(array_slice($values, 0, count($header)), count($header), ''));
        }
        if (count($rows) > 500) {
            throw new ApiException('At most 500 rows per file', 422);
        }
        return $rows;
    }

    private function importUser(array $row, array $admin, ?string $forcedRole): void
    {
        $row['role'] = $forcedRole ?? ($row['role'] ?? '');
        $row['password'] = ($row['password'] ?? '') !== '' ? $row['password'] : self::DEFAULT_PASSWORD;
        $row['password_confirm'] = $row['password'];
        $row['terms'] = true;
        /* Same validation as the registration form (AuthService), without logging in */
        $v = new Validator($row);
        $role     = $v->oneOf('role', 'Role', ['client', 'courier', 'staff']);
        $name     = $v->text('name', 'Name', 120);
        $username = $v->text('username', 'Username', 30);
        $email    = $v->email('email', 'Email');
        $phone    = preg_replace('/\s+/', '', (string) $v->text('phone', 'Phone', 20));
        $nif      = $v->text('nif', 'NIF', 9);
        $users = new UserDao();
        if ($username !== null && !preg_match('/^[A-Za-z0-9._-]{3,30}$/', $username)) { $v->addError('username', 'invalid username'); }
        if ($phone !== '' && !preg_match('/^(\+351)?[29]\d{8}$/', $phone)) { $v->addError('phone', 'invalid phone'); }
        if ($nif !== null && !preg_match('/^[125689]\d{8}$/', $nif)) { $v->addError('nif', 'invalid NIF'); }
        if ($username !== null && $users->isTaken('username', $username)) { $v->addError('username', "username $username already exists"); }
        if ($email !== null && $users->isTaken('email', $email)) { $v->addError('email', "email $email already exists"); }
        if ($nif !== null && $users->isTaken('nif', $nif)) { $v->addError('nif', "NIF $nif already exists"); }
        $v->check();
        $id = $users->create([
            'username' => $username, 'password_hash' => password_hash($row['password'], PASSWORD_DEFAULT),
            'email' => $email, 'name' => $name, 'phone' => $phone, 'nif' => $nif, 'role' => $role,
            'account_status' => 'pending',
        ]);
        (new UserAdminDao())->decide($id, 'approved', $admin['user_id']);
    }

    private function importVehicle(array $row): void
    {
        $v = new Validator($row);
        $email = $v->email('courier_email', 'Courier email');
        $typeName = $v->text('type', 'Type', 20);
        $plate = strtoupper((string) $v->text('license_plate', 'License plate', 10));
        $model = $v->text('model', 'Model', 80);
        $ins = $v->date('insurance_expiry_date', 'Insurance expiry date');
        $insp = $v->date('inspection_expiry_date', 'Inspection expiry date');
        $courier = $email ? $this->dao->userByEmail($email) : null;
        if ($email && ($courier === null || $courier['role'] !== 'courier')) { $v->addError('courier_email', "no courier with email $email"); }
        $type = $typeName ? $this->dao->typeByName($typeName) : null;
        if ($typeName && $type === null) { $v->addError('type', "unknown type $typeName"); }
        if ($plate && !preg_match('/^(([A-Z0-9]{2}-){2}[A-Z0-9]{2}|BIKE-\d{3,5})$/', $plate)) { $v->addError('license_plate', "invalid plate $plate"); }
        if ($plate && (new VehicleDao())->plateTaken($plate)) { $v->addError('license_plate', "plate $plate already exists"); }
        $v->check();
        $this->dao->createImportedVehicle((int) $courier['user_id'], (int) $type['type_id'], $plate, $model, $ins, $insp);
    }

    private function importOrder(array $row): void
    {
        $v = new Validator($row);
        $email = $v->email('client_email', 'Client email');
        $client = $email ? $this->dao->userByEmail($email) : null;
        if ($email && ($client === null || $client['role'] !== 'client')) {
            $v->addError('client_email', "no client with email $email");
        }
        $v->text('description', 'Description', 120);
        $v->text('category', 'Category', 40);
        $v->number('weight_kg', 'Weight', 0.01, 10000);
        $v->number('volume_m3', 'Volume', 0.0001, 50);
        $v->check();
        $clientId = (int) $client['user_id'];
        $productId = (new ProductService())->create($clientId, [
            'description' => $row['description'],
            'category' => in_array($row['category'], ProductService::CATEGORIES, true) ? $row['category'] : 'Other',
            'weight_kg' => $row['weight_kg'], 'volume_m3' => $row['volume_m3'],
        ])['product_id'];
        (new OrderService())->create($clientId, [
            'origin_lat' => $row['origin_lat'] ?? null, 'origin_long' => $row['origin_long'] ?? null,
            'dest_lat' => $row['dest_lat'] ?? null, 'dest_long' => $row['dest_long'] ?? null,
            'items' => [['product_id' => $productId, 'quantity' => ($row['quantity'] ?? '') !== '' ? $row['quantity'] : 1]],
        ]);
    }
}
