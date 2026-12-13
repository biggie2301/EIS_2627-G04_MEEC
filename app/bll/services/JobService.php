<?php
/* =============================================================================
   JobService — the courier's work (UC-09 … UC-17, WP2, WP4).
   -----------------------------------------------------------------------------
   Rules:
     • only a VALIDATED courier can accept jobs;
     • SINGLE ACTIVE ROUTE: a courier has at most one route that is
       'initiated' or 'in_progress'. New jobs are added to it (route pooling,
       WP2) instead of opening a second one;
     • the vehicle of a new route must be the courier's own and ELIGIBLE
       (approved, documents valid);
     • CAPACITY (WP2): the weight and volume of all open orders of the route
       must fit the vehicle TYPE limits (vehicle_types);
     • status flow per order: initiated → (pickup) in_progress → (e-POD +
       code) completed; a cancelled job goes back to 'pending' with
       attempt + 1 and is offered again;
     • RE-WEIGHING (WP4): at pickup the courier types the real weight; if it is
       above the declared weight the price is recalculated, the order goes to
       'rto_hold' and the client must pay the difference + the return trip.
       If the client pays, the delivery continues; if not, the courier can
       return the parcel to the sender ('returned');
     • e-POD (UC-16) + WP5: an order is completed only with a signature or a
       photo AND the recipient's delivery code;
     • when no open order is left, the route is closed.
   ============================================================================= */
class JobService
{
    private const RTO_TOLERANCE_KG = 0.05;

    private JobDao $jobs;
    private OrderDao $orders;

    public function __construct()
    {
        $this->jobs = new JobDao();
        $this->orders = new OrderDao();
    }

    /** Courier location for distances: last drop-off, or FEUP if none (WP3 rule). */
    public function location(int $courierId): array
    {
        $loc = $this->jobs->lastDropoff($courierId);
        if ($loc !== null) {
            return ['lat' => (float) $loc['lat'], 'lng' => (float) $loc['lng'], 'source' => 'last drop-off'];
        }
        $base = config('app.base_location');
        return ['lat' => (float) $base['lat'], 'lng' => (float) $base['lng'], 'source' => 'FEUP (no deliveries yet)'];
    }

    /** Paid orders without a courier, nearest pickup first. */
    public function available(array $courier): array
    {
        if (class_exists('DispatchService')) {
            (new DispatchService())->tick();       /* WP3: expire old offers, offer waiting orders */
        }
        $loc = $this->location($courier['user_id']);
        $orderSvc = new OrderService();
        $list = array_map(function ($o) use ($loc, $orderSvc) {
            $o = $this->formatOrder($o);
            $o['pickup_distance_km'] = round(RoutingService::haversine($loc['lat'], $loc['lng'], $o['origin']['lat'], $o['origin']['lng']), 1);
            $o['min_vehicle'] = $orderSvc->minVehicleType($o['weight_kg'], $o['volume_m3']);
            return $o;
        }, $this->jobs->available($courier['user_id'], date('Y-m-d H:i:s')));
        usort($list, function ($a, $b) { return $a['pickup_distance_km'] <=> $b['pickup_distance_km']; });
        return [
            'location'       => $loc,
            'can_accept'     => $this->courierStatus($courier['user_id']) === 'approved',
            'active_route'   => $this->routeSummary($courier['user_id']),
            'vehicles'       => $this->vehicles($courier['user_id']),
            'orders'         => $list,
        ];
    }

    /** The active route with its orders, load and the stops for the map. */
    public function current(array $courier): array
    {
        $route = $this->jobs->activeRoute($courier['user_id']);
        if ($route === null) {
            return ['route' => null, 'location' => $this->location($courier['user_id'])];
        }
        $orders = array_map([$this, 'formatOrder'], $this->jobs->routeOrders((int) $route['route_id']));
        $summary = $this->routeSummary($courier['user_id']);

        /* Stops for the multi-stop map (WP2): from the courier's location, first
           the pickups still to do, then the deliveries. */
        $loc = $this->location($courier['user_id']);
        $stops = [['lat' => $loc['lat'], 'lng' => $loc['lng'], 'kind' => 'start', 'label' => 'You (' . $loc['source'] . ')']];
        foreach ($orders as $o) {
            if ($o['status'] === 'initiated') {
                $stops[] = ['lat' => $o['origin']['lat'], 'lng' => $o['origin']['lng'], 'kind' => 'pickup', 'label' => 'Pick up #' . $o['order_id']];
            }
        }
        foreach ($orders as $o) {
            if (in_array($o['status'], ['initiated', 'in_progress', 'rto_hold'], true)) {
                $stops[] = ['lat' => $o['dest']['lat'], 'lng' => $o['dest']['lng'], 'kind' => 'delivery', 'label' => 'Deliver #' . $o['order_id']];
            }
        }
        return ['route' => $summary, 'orders' => $orders, 'stops' => $stops, 'location' => $loc];
    }

    /**
     * Accepts one or more orders (WP2 pooling). Without an active route a new
     * one is created with $vehicleId; with one, the orders join it.
     */
    public function accept(array $courier, array $orderIds, ?int $vehicleId): array
    {
        $courierId = $courier['user_id'];
        if ($this->courierStatus($courierId) !== 'approved') {
            throw new ApiException('Your account must be validated by staff before you can accept jobs', 403);
        }
        $orderIds = array_values(array_unique(array_filter(array_map('intval', $orderIds))));
        if (!$orderIds || count($orderIds) > 10) {
            throw new ApiException('Select between 1 and 10 orders', 422);
        }

        $route = $this->jobs->activeRoute($courierId);
        if ($route === null) {
            $vehicle = $this->eligibleVehicle($courierId, $vehicleId);
            $maxW = (float) $vehicle['max_weight_kg'];
            $maxV = (float) $vehicle['max_volume_m3'];
            $load = ['weight' => 0.0, 'volume' => 0.0];
        } else {
            $maxW = (float) $route['max_weight_kg'];
            $maxV = (float) $route['max_volume_m3'];
            $load = $this->jobs->routeLoad((int) $route['route_id']);
        }

        $now = date('Y-m-d H:i:s');
        $visible = array_column($this->jobs->available($courierId, $now), null, 'order_id');
        foreach ($orderIds as $id) {
            if (!isset($visible[$id])) {
                throw new ApiException("Order " . str_pad((string) $id, 9, '0', STR_PAD_LEFT) . " is no longer available", 409);
            }
            $load['weight'] += (float) $visible[$id]['total_weight_kg'];
            $load['volume'] += (float) $visible[$id]['total_volume_m3'];
        }
        /* WP2: capacity of the vehicle type */
        if ($load['weight'] > $maxW + 1e-9 || $load['volume'] > $maxV + 1e-9) {
            throw new ApiException(sprintf(
                'Vehicle capacity exceeded: %s kg of %s kg and %s m³ of %s m³',
                round($load['weight'], 2), $maxW, round($load['volume'], 3), $maxV
            ), 422);
        }

        $routeId = Database::transaction(function () use ($route, $courierId, $vehicleId, $orderIds, $now, $courier) {
            $routeId = $route ? (int) $route['route_id'] : $this->jobs->createRoute($courierId, (int) $vehicleId);
            foreach ($orderIds as $id) {
                $ok = $this->orders->changeStatus($id, ['pending'], 'initiated', $courierId,
                    'Accepted by ' . $courier['name'] . ' (route #' . $routeId . ')', ['route_id' => $routeId]);
                if (!$ok) {
                    throw new ApiException('Another courier accepted one of these orders first', 409);
                }
                $this->jobs->closeOffers($id, $courierId, $now);
                if (class_exists('DeliveryCodeService')) {
                    (new DeliveryCodeService())->generate($id);     /* WP5 */
                }
            }
            $this->jobs->updateRouteDistance($routeId);
            return $routeId;
        });
        return $this->current($courier) + ['accepted' => $orderIds, 'route_id' => $routeId];
    }

    /** Pickup: the courier types the real weight (WP4) and the order starts moving. */
    public function pickup(array $courier, int $orderId, array $input): array
    {
        [$order, $route] = $this->routeOrder($courier['user_id'], $orderId, ['initiated']);
        $v = new Validator($input);
        $actual = $v->number('actual_weight_kg', 'Real weight', 0.01, 10000);
        $v->check();

        $declared = (float) $order['total_weight_kg'];
        Database::transaction(function () use ($order, $route, $actual, $declared, $courier) {
            $this->jobs->startRoute((int) $route['route_id']);
            if ($actual > $declared + self::RTO_TOLERANCE_KG) {
                /* WP4: new price with the real weight; fee = difference + return trip */
                $config = (new PricingDao())->find((int) $order['pricing_id']);
                $newPrice = PricingService::price($config, (float) $order['distance_km'], $actual, (float) $order['total_volume_m3'])['total'];
                $difference = max(0, $newPrice - (float) $order['price_eur']);
                $returnTrip = (float) $order['distance_km'] * (float) $config['rate_km'];
                $fee = round($difference + $returnTrip, 2);
                $this->orders->changeStatus((int) $order['order_id'], ['initiated'], 'rto_hold', $courier['user_id'],
                    sprintf('Real weight %s kg is above the declared %s kg — Return-to-Origin hold until the client pays %s € (difference %s € + return trip %s €)',
                        $actual, $declared, number_format($fee, 2), number_format($difference, 2), number_format($returnTrip, 2)),
                    ['actual_weight_kg' => $actual, 'rto_fee_eur' => $fee]);
            } else {
                $this->orders->changeStatus((int) $order['order_id'], ['initiated'], 'in_progress', $courier['user_id'],
                    'Picked up (' . $actual . ' kg) — in transit', ['actual_weight_kg' => $actual]);
            }
        });
        return $this->current($courier);
    }

    /** e-POD + WP5 code → completed. Signature (PNG data URL) or photo file. */
    public function deliver(array $courier, int $orderId, array $input): array
    {
        [$order, $route] = $this->routeOrder($courier['user_id'], $orderId, ['in_progress']);
        $v = new Validator($input);
        $recipient = $v->text('recipient_name', 'Received by', 120);
        $code = $v->text('delivery_code', 'Delivery code', 10);
        $signature = $input['signature'] ?? '';
        $photo = Request::file('photo');
        if ($photo === null && !preg_match('#^data:image/png;base64,#', (string) $signature)) {
            $v->addError('signature', 'The recipient must sign, or you must add a delivery photo');
        }
        if ($code !== null && class_exists('DeliveryCodeService') && !(new DeliveryCodeService())->matches($order, $code)) {
            $v->addError('delivery_code', 'Wrong delivery code — ask the recipient for the code they received');
        }
        $v->check();

        if ($photo !== null) {
            $type = 'photo';
            $path = Storage::saveUpload($photo, 'photo', 'pod', 'order_' . $orderId . '_photo', Storage::IMAGES, 8);
        } else {
            $type = 'signature';
            $png = base64_decode(substr($signature, strpos($signature, ',') + 1), true);
            if ($png === false || strlen($png) < 100 || strlen($png) > 2 * 1024 * 1024 || substr($png, 0, 8) !== "\x89PNG\r\n\x1a\n") {
                throw new ApiException('The signature image is not valid', 422, ['signature' => 'Sign again']);
            }
            $path = Storage::saveContent('pod', 'order_' . $orderId . '_signature_' . date('Ymd_His') . '.png', $png);
        }

        try {
            Database::transaction(function () use ($order, $route, $type, $path, $recipient, $courier) {
                $this->jobs->insertPod((int) $order['order_id'], $type, $path, $recipient, true, $courier['user_id']);
                $ok = $this->orders->changeStatus((int) $order['order_id'], ['in_progress'], 'completed', $courier['user_id'],
                    'Delivered to ' . $recipient . ' (e-POD ' . $type . ', delivery code verified)', ['completed_at' => new SqlExpr('NOW()')]);
                if (!$ok) {
                    throw new ApiException('The order changed meanwhile, refresh the page', 409);
                }
                $this->closeRouteIfDone((int) $route['route_id']);
            });
        } catch (Throwable $e) {
            Storage::delete($path);
            throw $e;
        }
        return $this->current($courier);
    }

    /** The courier gives a job back: it returns to the available orders (attempt + 1). */
    public function cancel(array $courier, int $orderId, array $input): array
    {
        [$order, $route] = $this->routeOrder($courier['user_id'], $orderId, ['initiated', 'in_progress']);
        $reason = trim((string) ($input['reason'] ?? '')) ?: 'no reason given';
        $reason = mb_substr($reason, 0, 120);
        Database::transaction(function () use ($order, $route, $courier, $reason) {
            $this->orders->changeStatus((int) $order['order_id'], ['initiated', 'in_progress'], 'pending', $courier['user_id'],
                'Cancelled by the courier (' . $reason . ') — back to available orders, attempt ' . ((int) $order['attempt'] + 1),
                ['route_id' => null, 'attempt' => new SqlExpr('attempt + 1'), 'delivery_code' => null,
                 'code_generated_at' => null, 'actual_weight_kg' => null]);
            $this->jobs->updateRouteDistance((int) $route['route_id']);
            $this->closeRouteIfDone((int) $route['route_id']);
        });
        if (class_exists('DispatchService')) {
            (new DispatchService())->offerOrder((int) $order['order_id']);
        }
        return $this->current($courier);
    }

    /** WP4: the client did not pay the extra fee — the parcel goes back to the sender. */
    public function returnToSender(array $courier, int $orderId): array
    {
        [$order, $route] = $this->routeOrder($courier['user_id'], $orderId, ['rto_hold']);
        Database::transaction(function () use ($order, $route, $courier) {
            $this->orders->changeStatus((int) $order['order_id'], ['rto_hold'], 'returned', $courier['user_id'],
                'Extra fee not paid — parcel returned to the sender', ['completed_at' => new SqlExpr('NOW()')]);
            $this->closeRouteIfDone((int) $route['route_id']);
        });
        return $this->current($courier);
    }

    public function past(array $courier): array
    {
        $rows = $this->jobs->past($courier['user_id']);
        $list = array_map(function ($o) {
            $data = $this->formatOrder($o);
            $data['route_id'] = (int) $o['route_no'];
            $data['vehicle'] = $o['type_name'] . ' · ' . $o['license_plate'];
            $data['pod'] = $o['pod_type'] ? ['type' => $o['pod_type'], 'recipient_name' => $o['recipient_name'], 'code_verified' => (bool) $o['code_verified']] : null;
            return $data;
        }, $rows);
        $delivered = array_filter($list, function ($o) { return $o['status'] === 'completed'; });
        return [
            'kpis' => [
                'deliveries' => count($delivered),
                'distance_km' => round(array_sum(array_column($delivered, 'distance_km')), 1),
                'value_eur' => round(array_sum(array_column($delivered, 'price_eur')), 2),
                'returned' => count($list) - count($delivered),
            ],
            'orders' => $list,
        ];
    }

    /** [absolute path, name] of an e-POD file, for the courier who delivered, the client, staff or admin. */
    public function podFile(array $user, int $orderId): array
    {
        $pod = $this->jobs->pod($orderId);
        if ($pod === null) {
            throw new ApiException('No proof of delivery for this order', 404);
        }
        $allowed = in_array($user['role'], ['staff', 'admin'], true)
            || ($user['role'] === 'client' && (int) $pod['client_id'] === $user['user_id'])
            || ($user['role'] === 'courier' && (int) $pod['courier_id'] === $user['user_id']);
        if (!$allowed) {
            throw new ApiException('You do not have permission to do this', 403);
        }
        return [Storage::path($pod['file_path']), 'epod_order_' . $orderId . '.' . pathinfo($pod['file_path'], PATHINFO_EXTENSION)];
    }

    /* ------------------------------------------------------------------ */

    private function courierStatus(int $courierId): ?string
    {
        $u = (new UserDao())->findById($courierId);
        return $u['account_status'] ?? null;
    }

    /** The courier's vehicles with eligibility (for the route vehicle selector). */
    private function vehicles(int $courierId): array
    {
        return (new VehicleService())->listForCourier($courierId);
    }

    private function eligibleVehicle(int $courierId, ?int $vehicleId): array
    {
        if (!$vehicleId) {
            throw new ApiException('Choose the vehicle for this route', 422, ['vehicle_id' => 'Choose a vehicle']);
        }
        $vehicle = (new VehicleDao())->find($vehicleId);
        if ($vehicle === null || (int) $vehicle['courier_id'] !== $courierId) {
            throw new ApiException('Vehicle not found', 404);
        }
        $reasons = VehicleService::eligibility($vehicle);
        if ($reasons) {
            throw new ApiException('This vehicle cannot be used: ' . implode(', ', $reasons), 422, ['vehicle_id' => 'Not eligible']);
        }
        return $vehicle;
    }

    /** An order of the courier's active route in one of $statuses, with the route. */
    private function routeOrder(int $courierId, int $orderId, array $statuses): array
    {
        $route = $this->jobs->activeRoute($courierId);
        $order = $this->jobs->order($orderId);
        if ($route === null || $order === null || (int) $order['route_id'] !== (int) $route['route_id']) {
            throw new ApiException('This order is not in your active route', 404);
        }
        if (!in_array($order['status'], $statuses, true)) {
            throw new ApiException('This action is not possible while the order is ' . $order['status'], 409);
        }
        return [$order, $route];
    }

    private function closeRouteIfDone(int $routeId): void
    {
        $counts = $this->jobs->routeCounts($routeId);
        if ($counts['open'] === 0) {
            $this->jobs->closeRoute($routeId, $counts['done'] > 0 ? 'completed' : 'cancelled');
        }
    }

    private function routeSummary(int $courierId): ?array
    {
        $route = $this->jobs->activeRoute($courierId);
        if ($route === null) {
            return null;
        }
        $load = $this->jobs->routeLoad((int) $route['route_id']);
        $counts = $this->jobs->routeCounts((int) $route['route_id']);
        return [
            'route_id'      => (int) $route['route_id'],
            'status'        => $route['status'],
            'vehicle_id'    => (int) $route['vehicle_id'],
            'vehicle'       => $route['type_name'] . ' · ' . $route['model'] . ' (' . $route['license_plate'] . ')',
            'max_weight_kg' => (float) $route['max_weight_kg'],
            'max_volume_m3' => (float) $route['max_volume_m3'],
            'load_weight_kg'=> round($load['weight'], 2),
            'load_volume_m3'=> round($load['volume'], 4),
            'open_orders'   => $counts['open'],
            'created_at'    => $route['created_at'],
            'started_at'    => $route['started_at'],
        ];
    }

    private function formatOrder(array $o): array
    {
        return [
            'order_id'         => (int) $o['order_id'],
            'status'           => $o['status'],
            'attempt'          => (int) $o['attempt'],
            'client_name'      => $o['client_name'],
            'client_phone'     => $o['client_phone'],
            'origin'           => ['lat' => (float) $o['origin_lat'], 'lng' => (float) $o['origin_long']],
            'dest'             => ['lat' => (float) $o['dest_lat'], 'lng' => (float) $o['dest_long']],
            'distance_km'      => (float) $o['distance_km'],
            'weight_kg'        => (float) $o['total_weight_kg'],
            'volume_m3'        => (float) $o['total_volume_m3'],
            'actual_weight_kg' => $o['actual_weight_kg'] !== null ? (float) $o['actual_weight_kg'] : null,
            'price_eur'        => (float) $o['price_eur'],
            'rto_fee_eur'      => $o['rto_fee_eur'] !== null ? (float) $o['rto_fee_eur'] : null,
            'items'            => isset($o['items']) ? (int) $o['items'] : null,
            'created_at'       => $o['created_at'],
            'completed_at'     => $o['completed_at'],
        ];
    }
}
