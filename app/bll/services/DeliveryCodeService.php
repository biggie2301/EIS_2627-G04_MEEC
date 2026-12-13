<?php
/* =============================================================================
   DeliveryCodeService — WP5 delivery code.
     • when a courier accepts an order, a random 6-digit code is generated
       (random_int, cryptographically secure), stored in orders.delivery_code
       and written to a text file storage/codes/order_<id>.txt;
     • the client downloads that file and gives the code to the recipient;
     • at delivery, the courier must type the recipient's code together with
       the e-POD; the order only becomes 'completed' if the code matches
       (hash_equals compares in constant time).
   ============================================================================= */
class DeliveryCodeService
{
    /** Creates (or replaces) the code of an order and its .txt file. Returns the code. */
    public function generate(int $orderId): string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        (new DeliveryCodeDao())->save($orderId, $code);
        Storage::saveContent('codes', 'order_' . $orderId . '.txt', $this->fileText($orderId, $code));
        return $code;
    }

    /** True if $typed is the order's code. */
    public function matches(array $order, string $typed): bool
    {
        $typed = preg_replace('/\D/', '', $typed);
        return $order['delivery_code'] !== null && hash_equals((string) $order['delivery_code'], $typed);
    }

    /** [file name, text] of the code file, only for the order's client while it is on the way. */
    public function fileForClient(int $clientId, int $orderId): array
    {
        $o = (new DeliveryCodeDao())->order($orderId);
        if ($o === null || (int) $o['client_id'] !== $clientId) {
            throw new ApiException('Order not found', 404);
        }
        if ($o['delivery_code'] === null || !in_array($o['status'], ['initiated', 'in_progress', 'rto_hold'], true)) {
            throw new ApiException('The delivery code is available after a courier accepts the order', 409);
        }
        $path = Storage::path('codes/order_' . $orderId . '.txt');
        $text = is_file($path) ? file_get_contents($path) : $this->fileText($orderId, $o['delivery_code']);
        return ['CMS_delivery_code_order_' . str_pad((string) $orderId, 9, '0', STR_PAD_LEFT) . '.txt', $text];
    }

    private function fileText(int $orderId, string $code): string
    {
        return "CMS - Courier Management System\r\n"
             . "Delivery code for order " . str_pad((string) $orderId, 9, '0', STR_PAD_LEFT) . "\r\n\r\n"
             . "    CODE: $code\r\n\r\n"
             . "Give this code to the person who will receive the parcel.\r\n"
             . "The courier asks for it at delivery; without it the delivery cannot be completed.\r\n"
             . "Generated: " . date('d/m/Y H:i') . "\r\n";
    }
}
