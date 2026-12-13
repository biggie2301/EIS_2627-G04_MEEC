<?php
/* =============================================================================
   PricingDao — the price parameters (pricing_config). The row with the highest
   pricing_id is the current price; older rows are the history.
   ============================================================================= */
class PricingDao extends Dao
{
    public function current(): array
    {
        $row = $this->one('SELECT * FROM pricing_config ORDER BY pricing_id DESC LIMIT 1');
        if ($row === null) {
            throw new ApiException('No pricing configured', 500);
        }
        return $row;
    }

    public function find(int $pricingId): ?array
    {
        return $this->one('SELECT * FROM pricing_config WHERE pricing_id = ?', [$pricingId]);
    }
}
