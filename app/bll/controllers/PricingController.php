<?php
/* =============================================================================
   PricingController — price parameters (administrator user story).
   GET  /api/pricing  → {current, example, history (admin only)}
   POST /api/pricing  {fee_base, rate_km, rate_kg, volumetric_factor} (admin)
   ============================================================================= */
class PricingController extends Controller
{
    public function routes(): array
    {
        return [
            ['GET', '', 'show'],
            ['POST', '', 'update'],
        ];
    }

    public function show(array $params): void
    {
        $this->ok((new PricingConfigService())->overview($this->user()));
    }

    public function update(array $params): void
    {
        $this->ok((new PricingConfigService())->update($this->requireRole('admin'), $this->body()));
    }
}
