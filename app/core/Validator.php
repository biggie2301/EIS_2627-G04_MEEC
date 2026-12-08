<?php
/* =============================================================================
   Validator — server-side validation of the data the browser sent.
   -----------------------------------------------------------------------------
   The JavaScript checks in the pages are only a convenience: anyone can send
   a request directly to the API, so the business logic validates again here.
   Each method returns the cleaned value (or null) and remembers the errors;
   check() then throws ONE ApiException 422 with every field error, which the
   page can show under each field.

       $v = new Validator(Request::body());
       $desc   = $v->text('description', 'Description', 255);
       $weight = $v->number('weight_kg', 'Weight', 0.01, 5000);
       $phone  = $v->text('phone', 'Phone', 20, false);        // optional
       $v->check();
   ============================================================================= */
class Validator
{
    private array $data;
    private array $errors = [];

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    /** Text field. Returns the trimmed text, or null if optional and empty. */
    public function text(string $field, string $label, int $maxLength, bool $required = true): ?string
    {
        $value = $this->raw($field);
        if ($value === null || $value === '') {
            return $this->missing($field, $label, $required);
        }
        if (!is_scalar($value)) {
            return $this->fail($field, "$label is not valid");
        }
        $value = trim((string) $value);
        if ($value === '') {
            return $this->missing($field, $label, $required);
        }
        if (mb_strlen($value) > $maxLength) {
            return $this->fail($field, "$label must have at most $maxLength characters");
        }
        return $value;
    }

    public function email(string $field, string $label, bool $required = true): ?string
    {
        $value = $this->text($field, $label, 120, $required);
        if ($value !== null && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            return $this->fail($field, "$label is not a valid email address");
        }
        return $value === null ? null : strtolower($value);
    }

    /** Decimal number between $min and $max (inclusive). Accepts "2,5" too. */
    public function number(string $field, string $label, float $min, float $max, bool $required = true): ?float
    {
        $value = $this->raw($field);
        if ($value === null || $value === '') {
            return $this->missing($field, $label, $required);
        }
        if (is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }
        if (!is_numeric($value)) {
            return $this->fail($field, "$label must be a number");
        }
        $value = (float) $value;
        if ($value < $min || $value > $max) {
            return $this->fail($field, "$label must be between $min and $max");
        }
        return $value;
    }

    /** Whole number between $min and $max (inclusive). */
    public function integer(string $field, string $label, int $min, int $max, bool $required = true): ?int
    {
        $value = $this->raw($field);
        if ($value === null || $value === '') {
            return $this->missing($field, $label, $required);
        }
        if (filter_var($value, FILTER_VALIDATE_INT) === false) {
            return $this->fail($field, "$label must be a whole number");
        }
        $value = (int) $value;
        if ($value < $min || $value > $max) {
            return $this->fail($field, "$label must be between $min and $max");
        }
        return $value;
    }

    /** Value that must be one of $allowed (e.g. a role or a status). */
    public function oneOf(string $field, string $label, array $allowed, bool $required = true): ?string
    {
        $value = $this->raw($field);
        if ($value === null || $value === '') {
            return $this->missing($field, $label, $required);
        }
        if (!in_array((string) $value, $allowed, true)) {
            return $this->fail($field, "$label must be one of: " . implode(', ', $allowed));
        }
        return (string) $value;
    }

    /** Date in YYYY-MM-DD format. */
    public function date(string $field, string $label, bool $required = true): ?string
    {
        $value = $this->text($field, $label, 10, $required);
        if ($value === null) {
            return null;
        }
        $d = DateTime::createFromFormat('Y-m-d', $value);
        if (!$d || $d->format('Y-m-d') !== $value) {
            return $this->fail($field, "$label must be a date (YYYY-MM-DD)");
        }
        return $value;
    }

    /** Adds an error found by a business rule (e.g. "Email already registered"). */
    public function addError(string $field, string $message): void
    {
        $this->errors[$field] = $message;
    }

    public function hasErrors(): bool
    {
        return (bool) $this->errors;
    }

    /** Throws ApiException 422 with all errors, if there are any. */
    public function check(): void
    {
        if ($this->errors) {
            $first = reset($this->errors);
            throw new ApiException($first, 422, $this->errors);
        }
    }

    private function raw(string $field)
    {
        return $this->data[$field] ?? null;
    }

    private function missing(string $field, string $label, bool $required)
    {
        if ($required) {
            $this->errors[$field] = "$label is required";
        }
        return null;
    }

    private function fail(string $field, string $message)
    {
        $this->errors[$field] = $message;
        return null;
    }
}
