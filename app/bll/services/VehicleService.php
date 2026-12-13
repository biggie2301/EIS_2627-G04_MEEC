<?php
/* =============================================================================
   VehicleService — rules for a courier's vehicles (UC-13, STF-04).
     • the plate must have the Portuguese format (AA-00-AA) or BIKE-0000, and
       be unique;
     • insurance and inspection need a document (PDF/JPG/PNG, max 5 MB) and an
       expiry date that has not passed;
     • a new vehicle, or a vehicle with a new document, is 'pending' until
       staff approves it, and raises a 'doc_updated' alert for staff;
     • a vehicle is ELIGIBLE for routes only if it is approved, both
       documents exist and neither has expired (checked again every time).
   ============================================================================= */
class VehicleService
{
    public const KINDS = ['insurance', 'inspection'];
    private const PLATE = '/^(([A-Z0-9]{2}-){2}[A-Z0-9]{2}|BIKE-\d{3,5})$/';

    private VehicleDao $vehicles;

    public function __construct()
    {
        $this->vehicles = new VehicleDao();
    }

    public function listForCourier(int $courierId): array
    {
        return array_map([self::class, 'format'], $this->vehicles->byCourier($courierId));
    }

    /** Registers a vehicle with its two documents (multipart form). */
    public function register(int $courierId, array $input): array
    {
        $v = new Validator($input);
        $typeId   = $v->integer('type_id', 'Vehicle type', 1, 255);
        $plate    = $v->text('license_plate', 'License plate', 10);
        $model    = $v->text('model', 'Model', 80);
        $insDate  = $v->date('insurance_expiry_date', 'Insurance expiry date');
        $inspDate = $v->date('inspection_expiry_date', 'Inspection expiry date');
        $insFile  = Request::file('insurance_doc');
        $inspFile = Request::file('inspection_doc');

        if ($typeId !== null && (new VehicleTypeDao())->find($typeId) === null) {
            $v->addError('type_id', 'Unknown vehicle type');
        }
        if ($plate !== null) {
            $plate = strtoupper($plate);
            if (!preg_match(self::PLATE, $plate)) {
                $v->addError('license_plate', 'Use the format AA-00-AA (bikes: BIKE-0000)');
            } elseif ($this->vehicles->plateTaken($plate)) {
                $v->addError('license_plate', 'This plate is already registered');
            }
        }
        foreach (['insurance_expiry_date' => $insDate, 'inspection_expiry_date' => $inspDate] as $field => $date) {
            if ($date !== null && $date < date('Y-m-d')) {
                $v->addError($field, 'This document is already expired');
            }
        }
        if ($insFile === null) {
            $v->addError('insurance_doc', 'Insurance certificate is required');
        }
        if ($inspFile === null) {
            $v->addError('inspection_doc', 'Inspection certificate is required');
        }
        $v->check();

        $insPath = Storage::saveUpload($insFile, 'insurance_doc', 'vehicle_docs', $plate . '_insurance', Storage::DOCUMENTS);
        $inspPath = null;
        try {
            $inspPath = Storage::saveUpload($inspFile, 'inspection_doc', 'vehicle_docs', $plate . '_inspection', Storage::DOCUMENTS);
            $id = Database::transaction(function () use ($courierId, $typeId, $plate, $model, $insDate, $inspDate, $insPath, $inspPath) {
                $id = $this->vehicles->create([
                    'courier_id' => $courierId, 'type_id' => $typeId, 'license_plate' => $plate, 'model' => $model,
                    'insurance_expiry_date' => $insDate, 'inspection_expiry_date' => $inspDate,
                    'insurance_doc' => $insPath, 'inspection_doc' => $inspPath,
                ]);
                $this->vehicles->addAlert($id, 'doc_updated', 'New vehicle registered with insurance and inspection documents.');
                return $id;
            });
        } catch (Throwable $e) {
            Storage::delete($insPath);       /* nothing saved in the database: remove the files too */
            Storage::delete($inspPath);
            throw $e;
        }
        return self::format($this->vehicles->find($id));
    }

    /** Uploads a new insurance or inspection document for one of the courier's vehicles. */
    public function renewDocument(int $courierId, int $vehicleId, string $kind, array $input): array
    {
        $vehicle = $this->ownVehicle($courierId, $vehicleId);
        if (!in_array($kind, self::KINDS, true)) {
            throw new ApiException('Unknown document type', 404);
        }
        $v = new Validator($input);
        $date = $v->date('expiry_date', 'Expiry date');
        $file = Request::file('document');
        if ($date !== null && $date < date('Y-m-d')) {
            $v->addError('expiry_date', 'This document is already expired');
        }
        if ($file === null) {
            $v->addError('document', 'Choose the new document');
        }
        $v->check();

        $path = Storage::saveUpload($file, 'document', 'vehicle_docs', $vehicle['license_plate'] . '_' . $kind, Storage::DOCUMENTS);
        Database::transaction(function () use ($vehicleId, $kind, $date, $path) {
            $this->vehicles->replaceDocument($vehicleId, $kind, $date, $path);
            $this->vehicles->addAlert($vehicleId, 'doc_updated', ucfirst($kind) . ' certificate updated (new expiry ' . $date . ').');
        });
        return self::format($this->vehicles->find($vehicleId));
    }

    /**
     * Returns [absolute path, file name] of a vehicle document, if $user may
     * see it: the owner courier, staff or admin.
     */
    public function document(array $user, int $vehicleId, string $kind): array
    {
        $vehicle = $this->vehicles->find($vehicleId);
        if ($vehicle === null || !in_array($kind, self::KINDS, true)) {
            throw new ApiException('Document not found', 404);
        }
        if ($user['role'] === 'courier' && (int) $vehicle['courier_id'] !== $user['user_id']) {
            throw new ApiException('You do not have permission to do this', 403);
        }
        $relative = $vehicle[$kind . '_doc'];
        if (!$relative) {
            throw new ApiException('This document was not uploaded', 404);
        }
        $ext = pathinfo($relative, PATHINFO_EXTENSION);
        return [Storage::path($relative), $vehicle['license_plate'] . '_' . $kind . '.' . $ext];
    }

    private function ownVehicle(int $courierId, int $vehicleId): array
    {
        $vehicle = $this->vehicles->find($vehicleId);
        if ($vehicle === null || (int) $vehicle['courier_id'] !== $courierId) {
            throw new ApiException('Vehicle not found', 404);
        }
        return $vehicle;
    }

    /**
     * Eligibility rule (STF-04), also used by other services: approved, both
     * documents uploaded and not expired. Returns the reasons when not eligible.
     */
    public static function eligibility(array $v): array
    {
        $today = date('Y-m-d');
        $reasons = [];
        if ($v['approval_status'] !== 'approved') {
            $reasons[] = $v['approval_status'] === 'rejected' ? 'rejected by staff' : 'waiting for staff approval';
        }
        if (empty($v['insurance_doc']) || $v['insurance_expiry_date'] < $today) {
            $reasons[] = 'insurance missing or expired';
        }
        if (empty($v['inspection_doc']) || $v['inspection_expiry_date'] < $today) {
            $reasons[] = 'inspection missing or expired';
        }
        return $reasons;
    }

    public static function format(array $v): array
    {
        $reasons = self::eligibility($v);
        return [
            'vehicle_id'             => (int) $v['vehicle_id'],
            'courier_id'             => (int) $v['courier_id'],
            'type_id'                => (int) $v['type_id'],
            'type_name'              => $v['type_name'],
            'max_weight_kg'          => (float) $v['max_weight_kg'],
            'max_volume_m3'          => (float) $v['max_volume_m3'],
            'license_plate'          => $v['license_plate'],
            'model'                  => $v['model'],
            'insurance_expiry_date'  => $v['insurance_expiry_date'],
            'inspection_expiry_date' => $v['inspection_expiry_date'],
            'has_insurance_doc'      => !empty($v['insurance_doc']),
            'has_inspection_doc'     => !empty($v['inspection_doc']),
            'approval_status'        => $v['approval_status'],
            'approved_at'            => $v['approved_at'],
            'docs_updated_at'        => $v['docs_updated_at'],
            'created_at'             => $v['created_at'],
            'eligible'               => !$reasons,
            'not_eligible_because'   => $reasons,
        ];
    }
}
