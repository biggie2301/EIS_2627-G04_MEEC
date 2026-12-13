<?php
/* =============================================================================
   DashboardService — administrator KPIs (UC-22, Sprint 2 back-office):
   orders by status, active couriers, vehicles by type, revenue by month,
   Return-to-Origin rate, delivery speed, deliveries per day, top couriers.
   ============================================================================= */
class DashboardService
{
    private DashboardDao $dao;

    public function __construct()
    {
        $this->dao = new DashboardDao();
    }

    public function overview(): array
    {
        $users = ['client' => ['approved' => 0, 'pending' => 0], 'courier' => ['approved' => 0, 'pending' => 0],
                  'staff' => ['approved' => 0, 'pending' => 0], 'admin' => ['approved' => 0, 'pending' => 0]];
        foreach ($this->dao->usersByRoleAndStatus() as $r) {
            $users[$r['role']][$r['account_status']] = (int) $r['total'];
        }

        $statuses = ['awaiting_payment', 'pending', 'initiated', 'in_progress', 'rto_hold', 'completed', 'returned', 'cancelled'];
        $orders = array_fill_keys($statuses, 0);
        foreach ($this->dao->ordersByStatus() as $r) {
            $orders[$r['status']] = (int) $r['total'];
        }

        $today = date('Y-m-d');
        $byType = array_fill_keys(array_column($this->dao->vehicleTypes(), 'type_name'), 0);
        $vehicles = ['total' => 0, 'eligible' => 0, 'pending' => 0, 'expired_docs' => 0];
        foreach ($this->dao->vehicles() as $v) {
            $vehicles['total']++;
            if ($v['approval_status'] === 'pending') {
                $vehicles['pending']++;
            }
            $expired = $v['insurance_expiry_date'] < $today || $v['inspection_expiry_date'] < $today;
            if ($expired && $v['approval_status'] !== 'rejected') {
                $vehicles['expired_docs']++;
            }
            if ($v['approval_status'] === 'approved') {
                $byType[$v['type_name']]++;
                if (!$expired && $v['insurance_doc'] && $v['inspection_doc'] && $v['courier_status'] === 'approved') {
                    $vehicles['eligible']++;
                }
            }
        }

        $routes = array_map('intval', $this->dao->routeCounts());

        /* Revenue of the last 6 months (months without payments appear with 0) */
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $months[date('Y-m', strtotime("first day of -$i month"))] = 0.0;
        }
        foreach ($this->dao->revenueByMonth(array_key_first($months)) as $r) {
            if (isset($months[$r['month']])) {
                $months[$r['month']] = round((float) $r['revenue'], 2);
            }
        }

        /* Deliveries per day, last 7 days */
        $days = [];
        for ($i = 6; $i >= 0; $i--) {
            $days[date('Y-m-d', strtotime("-$i day"))] = 0;
        }
        foreach ($this->dao->deliveriesByDay(array_key_first($days)) as $r) {
            if (isset($days[$r['day']])) {
                $days[$r['day']] = (int) $r['total'];
            }
        }

        /* Delivery speed: average hours from payment to delivery, and from pickup to delivery */
        $total = []; $transit = []; $km = [];
        foreach ($this->dao->deliveredTimes() as $o) {
            $start = $o['paid_at'] ?: $o['created_at'];
            $total[] = (strtotime($o['completed_at']) - strtotime($start)) / 3600;
            if ($o['picked_at']) {
                $transit[] = (strtotime($o['completed_at']) - strtotime($o['picked_at'])) / 3600;
            }
            $km[] = (float) $o['distance_km'];
        }
        $avg = function (array $a) { return $a ? round(array_sum($a) / count($a), 1) : null; };

        $rto = array_map('intval', $this->dao->rtoCounts());

        return [
            'users'    => $users,
            'orders'   => $orders,
            'orders_total' => array_sum($orders),
            'vehicles' => $vehicles,
            'vehicles_by_type' => $byType,
            'routes'   => $routes,
            'active_couriers' => $routes['active_couriers'],
            'revenue_total' => round($this->dao->revenueTotal(), 2),
            'revenue_by_month' => $months,
            'deliveries_by_day' => $days,
            'delivery_speed' => [
                'avg_hours_paid_to_delivered' => $avg($total),
                'avg_hours_pickup_to_delivered' => $avg($transit),
                'avg_distance_km' => $avg($km),
            ],
            'rto' => [
                'picked_up' => $rto['picked_up'],
                'rto' => $rto['rto'],
                'returned' => $rto['returned'],
                'rate_percent' => $rto['picked_up'] ? round($rto['rto'] / $rto['picked_up'] * 100, 1) : 0,
            ],
            'top_couriers' => array_map(function ($c) {
                return ['name' => $c['name'], 'deliveries' => (int) $c['deliveries'],
                        'distance_km' => round((float) $c['distance_km'], 1), 'value_eur' => round((float) $c['value_eur'], 2)];
            }, $this->dao->topCouriers()),
        ];
    }
}
