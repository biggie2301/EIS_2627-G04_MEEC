<?php
/* =============================================================================
   AlertService — visual alerts for staff about vehicle information (UC-20).
     • 'doc_updated' alerts are created when a courier registers a vehicle or
       uploads a new document (VehicleService);
     • expiry alerts are created here: every time the list is opened, the
       documents of approved/pending vehicles are checked and an alert is
       added for each one that has expired or expires within 30 days
       (one open alert per document; once staff resolve it, it is not
       raised again until the courier uploads a new document);
     • staff mark an alert as resolved after acting on it.
   ============================================================================= */
class AlertService
{
    private const SOON_DAYS = 30;

    private AlertDao $dao;

    public function __construct()
    {
        $this->dao = new AlertDao();
    }

    /** Creates the missing expiry alerts. */
    public function sync(): void
    {
        $today = date('Y-m-d');
        $soon = date('Y-m-d', strtotime('+' . self::SOON_DAYS . ' days'));
        foreach ($this->dao->vehiclesToCheck() as $v) {
            foreach (['insurance', 'inspection'] as $kind) {
                $date = $v[$kind . '_expiry_date'];
                if ($date < $today) {
                    $type = $kind . '_expired';
                    $message = ucfirst($kind) . ' certificate expired on ' . date('d/m/Y', strtotime($date)) . '.';
                } elseif ($date <= $soon) {
                    $type = 'expiring_soon';
                    $message = ucfirst($kind) . ' certificate expires on ' . date('d/m/Y', strtotime($date)) . ' (less than ' . self::SOON_DAYS . ' days).';
                } else {
                    continue;
                }
                /* one open alert per document, and not again after staff
                   resolved it until the courier uploads a new document */
                $id = (int) $v['vehicle_id'];
                if (!$this->dao->hasOpen($id, $type, $kind) && !$this->dao->raisedSince($id, $type, $kind, $v['docs_updated_at'])) {
                    $this->dao->create($id, $type, $message);
                }
            }
        }
    }

    public function overview(): array
    {
        $this->sync();
        $c = $this->dao->counts(date('Y-m-d'), date('Y-m-d', strtotime('+' . self::SOON_DAYS . ' days')));
        return [
            'counts' => array_map('intval', $c),
            'alerts' => array_map(function ($a) {
                return [
                    'alert_id'   => (int) $a['alert_id'],
                    'vehicle_id' => (int) $a['vehicle_id'],
                    'type'       => $a['alert_type'],
                    'message'    => $a['message'],
                    'created_at' => $a['created_at'],
                    'vehicle'    => $a['license_plate'] . ' · ' . $a['type_name'] . ' ' . $a['model'],
                    'courier'    => $a['courier_name'],
                    'approval_status' => $a['approval_status'],
                    'insurance_expiry_date'  => $a['insurance_expiry_date'],
                    'inspection_expiry_date' => $a['inspection_expiry_date'],
                ];
            }, $this->dao->open()),
        ];
    }

    public function resolve(int $alertId, int $staffId): void
    {
        if (!$this->dao->resolve($alertId, $staffId)) {
            throw new ApiException('Alert not found or already resolved', 404);
        }
    }
}
