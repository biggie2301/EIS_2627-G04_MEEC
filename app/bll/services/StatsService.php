<?php
/* =============================================================================
   StatsService — business logic of the public statistics (Home page).
   It only gathers numbers from StatsDao into one answer; it is a separate
   class so the controller never talks to the database directly (3 tiers).
   ============================================================================= */
class StatsService
{
    private StatsDao $stats;

    public function __construct()
    {
        $this->stats = new StatsDao();
    }

    public function publicStats(): array
    {
        $byType = array_map(function (array $row): array {
            return ['type' => $row['type'], 'total' => (int) $row['total']];
        }, $this->stats->vehiclesByType());

        return [
            'routes_today'     => $this->stats->routesCompletedToday(),
            'couriers'         => $this->stats->approvedCouriers(),
            'deliveries'       => $this->stats->deliveredOrders(),
            'vehicles_by_type' => $byType,
            'vehicles_total'   => array_sum(array_column($byType, 'total')),
        ];
    }
}
