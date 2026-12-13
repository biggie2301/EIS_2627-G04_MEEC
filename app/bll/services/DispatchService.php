<?php
/* =============================================================================
   DispatchService — WP3 automated dispatch queue.
   -----------------------------------------------------------------------------
   When an order becomes 'pending' (paid, or given back by a courier):
     1. find the validated couriers that are FREE (no active route, no offer
        running) and have an ELIGIBLE vehicle whose type can carry the order;
     2. a courier's location is the destination of their last delivery
        (view v_courier_last_dropoff), or FEUP if they have none;
     3. the NEAREST one to the order's pickup (haversine distance) receives
        an offer that expires after 60 seconds (config app.offer_seconds);
     4. the courier accepts (the order joins their route) or declines; if
        they decline or the time runs out, the order is offered to the next
        nearest courier who was not asked yet.
   PHP has no background jobs, so the queue moves forward on every tick():
   it runs whenever a courier's page checks for offers (every few seconds)
   or opens the available jobs.
   If every courier was asked, the order simply stays in "Available jobs".
   ============================================================================= */
class DispatchService
{
    private DispatchDao $dao;

    public function __construct()
    {
        $this->dao = new DispatchDao();
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    /** Expires old offers and offers every waiting order to the next courier. */
    public function tick(): void
    {
        $now = $this->now();
        $this->dao->expireOld($now);
        foreach ($this->dao->waitingOrders($now) as $orderId) {
            $this->offerOrder($orderId);
        }
    }

    /** Offers one order to the nearest free courier. Returns the offer or null. */
    public function offerOrder(int $orderId): ?array
    {
        $now = $this->now();
        $order = $this->dao->order($orderId);
        if ($order === null || $order['status'] !== 'pending' || $order['route_id'] !== null
            || $this->dao->hasRunningOffer($orderId, $now)) {
            return null;
        }
        $tried = $this->dao->triedCouriers($orderId);
        $jobs = new JobService();
        $best = null;
        foreach ($this->dao->freeCouriers($now) as $c) {
            $courierId = (int) $c['user_id'];
            if (in_array($courierId, $tried, true) || $this->fittingVehicle($courierId, $order) === null) {
                continue;
            }
            $loc = $jobs->location($courierId);
            $km = RoutingService::haversine($loc['lat'], $loc['lng'], (float) $order['origin_lat'], (float) $order['origin_long']);
            if ($best === null || $km < $best['km']) {
                $best = ['courier_id' => $courierId, 'name' => $c['name'], 'km' => $km];
            }
        }
        if ($best === null) {
            return null;
        }
        $expires = date('Y-m-d H:i:s', time() + (int) config('app.offer_seconds', 60));
        $offerId = $this->dao->create($orderId, $best['courier_id'], round($best['km'], 2), $now, $expires);
        return ['offer_id' => $offerId, 'order_id' => $orderId, 'courier_id' => $best['courier_id'], 'expires_at' => $expires];
    }

    /** Offers waiting for this courier's answer (called by the courier page every few seconds). */
    public function offersFor(int $courierId): array
    {
        $this->tick();
        $now = time();
        return array_map(function ($o) use ($now) {
            return [
                'offer_id'     => (int) $o['offer_id'],
                'order_id'     => (int) $o['order_id'],
                'pickup_km'    => (float) $o['pickup_km'],
                'origin'       => ['lat' => (float) $o['origin_lat'], 'lng' => (float) $o['origin_long']],
                'dest'         => ['lat' => (float) $o['dest_lat'], 'lng' => (float) $o['dest_long']],
                'distance_km'  => (float) $o['distance_km'],
                'weight_kg'    => (float) $o['total_weight_kg'],
                'volume_m3'    => (float) $o['total_volume_m3'],
                'price_eur'    => (float) $o['price_eur'],
                'expires_at'   => $o['expires_at'],
                'seconds_left' => max(0, strtotime($o['expires_at']) - $now),
            ];
        }, $this->dao->runningFor($courierId, date('Y-m-d H:i:s', $now)));
    }

    /** The courier accepts or declines an offer. */
    public function respond(array $courier, int $offerId, bool $accept): array
    {
        $offer = $this->dao->find($offerId);
        if ($offer === null || (int) $offer['courier_id'] !== $courier['user_id']) {
            throw new ApiException('Offer not found', 404);
        }
        if ($offer['status'] !== 'offered' || strtotime($offer['expires_at']) <= time()) {
            $this->tick();
            throw new ApiException('This offer has expired and was passed to another courier', 409);
        }
        $orderId = (int) $offer['order_id'];
        if (!$accept) {
            $this->dao->respond($offerId, 'declined', $this->now());
            $this->offerOrder($orderId);           /* next nearest courier */
            return ['declined' => $orderId];
        }
        $vehicle = $this->fittingVehicle($courier['user_id'], $this->dao->order($orderId));
        if ($vehicle === null) {
            throw new ApiException('None of your eligible vehicles can carry this order', 422);
        }
        /* JobService checks the rules again and marks the offer as accepted */
        return (new JobService())->accept($courier, [$orderId], (int) $vehicle['vehicle_id']);
    }

    public function recent(): array
    {
        return $this->dao->recent();
    }

    /** The smallest eligible vehicle of the courier whose type fits the order (or null). */
    private function fittingVehicle(int $courierId, array $order): ?array
    {
        $best = null;
        foreach ((new VehicleDao())->byCourier($courierId) as $v) {
            if (VehicleService::eligibility($v)) {
                continue;
            }
            if ((float) $order['total_weight_kg'] <= (float) $v['max_weight_kg'] && (float) $order['total_volume_m3'] <= (float) $v['max_volume_m3']
                && ($best === null || (float) $v['max_weight_kg'] < (float) $best['max_weight_kg'])) {
                $best = $v;
            }
        }
        return $best;
    }
}
