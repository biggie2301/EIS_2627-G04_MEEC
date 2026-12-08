<?php
/* =============================================================================
   ApiException — an error the API reports to the browser.
   -----------------------------------------------------------------------------
   Throw it anywhere in the business logic, for example
       throw new ApiException('Vehicle capacity exceeded', 422);
   public_html/api/index.php catches it and answers with that HTTP status and
   the JSON body {"error": "...", "fields": {...}}.
   Common statuses: 400 bad request · 401 not logged in · 403 not allowed ·
   404 not found · 409 conflict with the current state · 422 invalid data ·
   502 an external API (OSRM, MockGateway) failed.
   ============================================================================= */
class ApiException extends Exception
{
    /** @var array<string,string> errors per form field (field => message) */
    private array $fields;

    public function __construct(string $message, int $status = 400, array $fields = [])
    {
        parent::__construct($message, $status);
        $this->fields = $fields;
    }

    public function status(): int
    {
        return $this->getCode() ?: 400;
    }

    public function fields(): array
    {
        return $this->fields;
    }
}
