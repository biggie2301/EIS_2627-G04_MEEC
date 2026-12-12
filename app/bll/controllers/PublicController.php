<?php
/* =============================================================================
   PublicController — data anyone can see, without logging in.
   GET /api/public/stats → routes completed today, couriers, deliveries,
                           approved vehicles by type (Home page)
   ============================================================================= */
class PublicController extends Controller
{
    public function routes(): array
    {
        return [
            ['GET', 'stats', 'stats'],
        ];
    }

    public function stats(array $params): void
    {
        /* no requireRole(): this endpoint is public on purpose */
        $this->ok((new StatsService())->publicStats());
    }
}
