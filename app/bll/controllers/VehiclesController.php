<?php
/* =============================================================================
   VehiclesController — a courier's vehicles.
   GET  /api/vehicles                          → the courier's vehicles (+ eligibility)
   POST /api/vehicles                          → register (multipart: type_id, license_plate,
                                                  model, insurance_expiry_date, inspection_expiry_date,
                                                  insurance_doc file, inspection_doc file)
   POST /api/vehicles/{id}/documents/{kind}    → new insurance|inspection document
                                                  (multipart: expiry_date, document file)
   GET  /api/vehicles/{id}/documents/{kind}    → view the document (owner, staff, admin)
   ============================================================================= */
class VehiclesController extends Controller
{
    public function routes(): array
    {
        return [
            ['GET', '', 'list'],
            ['POST', '', 'register'],
            ['POST', '{id}/documents/{kind}', 'renew'],
            ['GET', '{id}/documents/{kind}', 'document'],
        ];
    }

    public function list(array $params): void
    {
        $user = $this->requireRole('courier');
        $this->ok((new VehicleService())->listForCourier($user['user_id']));
    }

    public function register(array $params): void
    {
        $user = $this->requireRole('courier');
        $this->created((new VehicleService())->register($user['user_id'], $this->body()));
    }

    public function renew(array $params): void
    {
        $user = $this->requireRole('courier');
        $this->ok((new VehicleService())->renewDocument($user['user_id'], $params['id'], $params['kind'], $this->body()));
    }

    public function document(array $params): void
    {
        $user = $this->requireRole('courier', 'staff', 'admin');
        [$path, $name] = (new VehicleService())->document($user, $params['id'], $params['kind']);
        Response::file($path, $name);
    }
}
