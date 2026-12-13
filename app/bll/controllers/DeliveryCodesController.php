<?php
/* =============================================================================
   DeliveryCodesController — WP5.
   GET /api/delivery-codes/{orderId} → downloads the .txt file with the code
                                       (only the order's client, after acceptance)
   ============================================================================= */
class DeliveryCodesController extends Controller
{
    public function routes(): array
    {
        return [
            ['GET', '{orderId}', 'download'],
        ];
    }

    public function download(array $params): void
    {
        $user = $this->requireRole('client');
        [$name, $text] = (new DeliveryCodeService())->fileForClient($user['user_id'], $params['orderId']);
        Response::download($text, $name);
    }
}
