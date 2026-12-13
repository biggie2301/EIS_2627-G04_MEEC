<?php
/* =============================================================================
   OrderService — a client's orders (UC-05, UC-06, UC-07).
     • quote / create: the products must be the client's own, quantities 1–99,
       GPS coordinates valid and origin ≠ destination; the distance comes from
       OSRM and the price from PricingService (current pricing_config);
     • a new order is 'awaiting_payment': couriers only see it after the
       payment (WP1);
     • the client can cancel only while it is not paid yet;
     • list / detail return everything the Orders page shows (status, courier,
       e-POD, estimated delivery, timeline, price breakdown, payments).
   ============================================================================= */
class OrderService
{
    public const FINISHED = ['completed', 'returned', 'cancelled'];

    private OrderDao $orders;

    public function __construct()
    {
        $this->orders = new OrderDao();
    }

    /** Validates the order form and calculates distance and price (no saving). */
    public function quote(int $clientId, array $input): array
    {
        return $this->prepare($clientId, $input)['quote'];
    }

    public function create(int $clientId, array $input): array
    {
        $p = $this->prepare($clientId, $input);
        $q = $p['quote'];
        $id = Database::transaction(function () use ($clientId, $p, $q) {
            $id = $this->orders->create([
                'client_id' => $clientId, 'pricing_id' => $q['pricing']['pricing_id'],
                'origin_lat' => $p['origin'][0], 'origin_long' => $p['origin'][1],
                'dest_lat' => $p['dest'][0], 'dest_long' => $p['dest'][1],
                'distance_km' => $q['distance_km'], 'total_weight_kg' => $q['weight_kg'],
                'total_volume_m3' => $q['volume_m3'], 'price_eur' => $q['pricing']['total'],
            ]);
            foreach ($p['items'] as $item) {
                $this->orders->addProduct($id, $item['product_id'], $item['quantity']);
            }
            $this->orders->addHistory($id, $clientId, null, 'awaiting_payment', 'Order placed');
            return $id;
        });
        return $this->detailForClient($clientId, $id);
    }

    public function listForClient(int $clientId): array
    {
        $rows = $this->orders->forClient($clientId);
        $items = $this->itemsByOrder(array_column($rows, 'order_id'));
        return array_map(function ($o) use ($items) {
            return $this->format($o, $items[$o['order_id']] ?? []);
        }, $rows);
    }

    public function detailForClient(int $clientId, int $orderId): array
    {
        $o = $this->orders->find($orderId);
        if ($o === null || (int) $o['client_id'] !== $clientId) {
            throw new ApiException('Order not found', 404);
        }
        return $this->detail($o);
    }

    /** Full detail (also used by staff/admin views). */
    public function detail(array $o): array
    {
        $items = $this->itemsByOrder([$o['order_id']]);
        $data = $this->format($o, $items[$o['order_id']] ?? []);
        $data['history'] = $this->orders->history((int) $o['order_id']);
        $pricing = (new PricingDao())->find((int) $o['pricing_id']);
        $weight = $o['actual_weight_kg'] !== null ? (float) $o['actual_weight_kg'] : (float) $o['total_weight_kg'];
        $data['price_breakdown'] = PricingService::price($pricing, (float) $o['distance_km'], (float) $o['total_weight_kg'], (float) $o['total_volume_m3']);
        if ($o['actual_weight_kg'] !== null && $weight > (float) $o['total_weight_kg']) {
            $data['price_breakdown_actual'] = PricingService::price($pricing, (float) $o['distance_km'], $weight, (float) $o['total_volume_m3']);
        }
        $data['payments'] = array_map(function ($p) {
            return ['payment_id' => (int) $p['payment_id'], 'type' => $p['payment_type'], 'amount' => (float) $p['amount_eur'],
                    'status' => $p['status'], 'created_at' => $p['created_at'], 'paid_at' => $p['paid_at']];
        }, (new PaymentDao())->forOrder((int) $o['order_id']));
        return $data;
    }

    /** The client cancels an order that was not paid yet. */
    public function cancel(int $clientId, int $orderId): array
    {
        $o = $this->orders->find($orderId);
        if ($o === null || (int) $o['client_id'] !== $clientId) {
            throw new ApiException('Order not found', 404);
        }
        if (!$this->orders->changeStatus($orderId, ['awaiting_payment'], 'cancelled', $clientId, 'Cancelled by the client before payment')) {
            throw new ApiException('Only orders that are not paid yet can be cancelled', 409);
        }
        return $this->detailForClient($clientId, $orderId);
    }

    /* ------------------------------------------------------------------ */

    private function prepare(int $clientId, array $input): array
    {
        $v = new Validator($input);
        $oLat = $v->number('origin_lat', 'Origin latitude', -90, 90);
        $oLng = $v->number('origin_long', 'Origin longitude', -180, 180);
        $dLat = $v->number('dest_lat', 'Destination latitude', -90, 90);
        $dLng = $v->number('dest_long', 'Destination longitude', -180, 180);

        $items = [];
        $raw = $input['items'] ?? [];
        if (!is_array($raw) || !$raw) {
            $v->addError('items', 'Select at least one product');
        } else {
            $products = new ProductDao();
            foreach ($raw as $row) {
                $pid = (int) ($row['product_id'] ?? 0);
                $qty = filter_var($row['quantity'] ?? null, FILTER_VALIDATE_INT);
                $product = $products->findForClient($pid, $clientId);
                if ($product === null) {
                    $v->addError('items', 'One of the products does not exist');
                    break;
                }
                if ($qty === false || $qty < 1 || $qty > 99) {
                    $v->addError('items', 'Quantity of "' . $product['description'] . '" must be a whole number between 1 and 99');
                    break;
                }
                $items[$pid] = ['product_id' => $pid, 'quantity' => $qty + ($items[$pid]['quantity'] ?? 0), 'product' => $product];
            }
        }
        if ($oLat !== null && $dLat !== null && $oLng !== null && $dLng !== null
            && RoutingService::haversine($oLat, $oLng, $dLat, $dLng) < 0.05) {
            $v->addError('dest_lat', 'Destination must be different from the origin');
        }
        $v->check();

        $weight = 0; $volume = 0;
        foreach ($items as $i) {
            $weight += (float) $i['product']['weight_kg'] * $i['quantity'];
            $volume += (float) $i['product']['volume_m3'] * $i['quantity'];
        }
        $route = (new RoutingService())->distanceKm($oLat, $oLng, $dLat, $dLng);
        $config = (new PricingDao())->current();
        $pricing = PricingService::price($config, $route['distance_km'], $weight, $volume);

        return [
            'origin' => [$oLat, $oLng], 'dest' => [$dLat, $dLng], 'items' => array_values($items),
            'quote' => [
                'distance_km'     => $route['distance_km'],
                'duration_min'    => $route['duration_min'],
                'distance_source' => $route['source'],
                'weight_kg'       => round($weight, 2),
                'volume_m3'       => round($volume, 4),
                'min_vehicle'     => $this->minVehicleType($weight, $volume),
                'pricing'         => $pricing,
            ],
        ];
    }

    /** Smallest vehicle type able to carry the order (shown to client and courier). */
    public function minVehicleType(float $weight, float $volume): ?string
    {
        foreach ((new VehicleTypeDao())->listAll() as $t) {
            if ($weight <= (float) $t['max_weight_kg'] && $volume <= (float) $t['max_volume_m3']) {
                return $t['type_name'];
            }
        }
        return null;
    }

    private function itemsByOrder(array $orderIds): array
    {
        $byOrder = [];
        foreach ($this->orders->productsOf($orderIds) as $r) {
            $byOrder[$r['order_id']][] = [
                'product_id' => (int) $r['product_id'], 'description' => $r['description'],
                'category' => $r['category'], 'quantity' => (int) $r['quantity'],
                'weight_kg' => (float) $r['weight_kg'], 'volume_m3' => (float) $r['volume_m3'],
            ];
        }
        return $byOrder;
    }

    /** Order data for the pages (client view). */
    public function format(array $o, array $items): array
    {
        $status = $o['status'];
        $hasCourier = $o['route_id'] !== null && in_array($status, ['initiated', 'in_progress', 'rto_hold', 'completed', 'returned'], true);
        $data = [
            'order_id'         => (int) $o['order_id'],
            'status'           => $status,
            'created_at'       => $o['created_at'],
            'completed_at'     => $o['completed_at'],
            'origin'           => ['lat' => (float) $o['origin_lat'], 'lng' => (float) $o['origin_long']],
            'dest'             => ['lat' => (float) $o['dest_lat'], 'lng' => (float) $o['dest_long']],
            'distance_km'      => (float) $o['distance_km'],
            'weight_kg'        => (float) $o['total_weight_kg'],
            'volume_m3'        => (float) $o['total_volume_m3'],
            'actual_weight_kg' => $o['actual_weight_kg'] !== null ? (float) $o['actual_weight_kg'] : null,
            'price_eur'        => (float) $o['price_eur'],
            'rto_fee_eur'      => $o['rto_fee_eur'] !== null ? (float) $o['rto_fee_eur'] : null,
            'attempt'          => (int) $o['attempt'],
            'items'            => $items,
            'items_count'      => array_sum(array_column($items, 'quantity')),
            'courier'          => $hasCourier ? [
                'name' => $o['courier_name'], 'phone' => $o['courier_phone'],
                'vehicle' => $o['vehicle_type'] . ' · ' . $o['vehicle_model'] . ' (' . $o['license_plate'] . ')',
            ] : null,
            'pod'              => $o['pod_type'] ? [
                'type' => $o['pod_type'], 'recipient_name' => $o['recipient_name'],
                'code_verified' => (bool) $o['code_verified'], 'submitted_at' => $o['pod_at'],
            ] : null,
            'picked_up_at'     => $o['picked_up_at'],
            'estimated_delivery' => $this->estimate($o),
            'has_delivery_code' => $o['delivery_code'] !== null && in_array($status, ['initiated', 'in_progress', 'rto_hold'], true),
            'payment_due'      => $status === 'awaiting_payment' ? ['type' => 'order', 'amount' => (float) $o['price_eur']]
                                : ($status === 'rto_hold' ? ['type' => 'rto_fee', 'amount' => (float) $o['rto_fee_eur']] : null),
        ];
        return $data;
    }

    /**
     * Estimated delivery time (shown as an estimate): from pickup, ~25 km/h in
     * town plus 15 minutes; before pickup, 45 minutes more for the courier to
     * reach the origin.
     */
    private function estimate(array $o): ?string
    {
        $km = (float) $o['distance_km'];
        $travel = (int) round($km / 25 * 60) + 15;
        if ($o['status'] === 'in_progress' && $o['picked_up_at']) {
            return date('Y-m-d H:i:s', strtotime($o['picked_up_at']) + $travel * 60);
        }
        if ($o['status'] === 'initiated' && $o['route_created_at']) {
            return date('Y-m-d H:i:s', max(time(), strtotime($o['route_created_at'])) + ($travel + 45) * 60);
        }
        return null;
    }
}
