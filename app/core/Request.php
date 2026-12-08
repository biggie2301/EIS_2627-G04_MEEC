<?php
/* =============================================================================
   Request — reads what the browser sent.
   -----------------------------------------------------------------------------
   body()   the JSON body (fetch with JSON.stringify) or the form fields
            (fetch with FormData, used for file uploads)
   query()  the ?key=value part of the URL
   file()   an uploaded file (e-POD photo, vehicle documents, CSV import)
   ============================================================================= */
class Request
{
    private static ?array $body = null;

    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    /** All body fields as an array (empty array if there is no body). */
    public static function body(): array
    {
        if (self::$body === null) {
            $type = $_SERVER['CONTENT_TYPE'] ?? '';
            if (stripos($type, 'application/json') !== false) {
                $raw = file_get_contents('php://input');
                $data = $raw === '' ? [] : json_decode($raw, true);
                if (!is_array($data)) {
                    throw new ApiException('The request body is not valid JSON', 400);
                }
                self::$body = $data;
            } else {
                self::$body = $_POST;              // multipart/form-data or urlencoded
            }
        }
        return self::$body;
    }

    /** One body field, or $default if it was not sent. */
    public static function input(string $key, $default = null)
    {
        $body = self::body();
        return array_key_exists($key, $body) ? $body[$key] : $default;
    }

    public static function query(string $key, $default = null)
    {
        return $_GET[$key] ?? $default;
    }

    /** Uploaded file info ($_FILES entry) or null if no file was sent. */
    public static function file(string $key): ?array
    {
        if (!isset($_FILES[$key]) || $_FILES[$key]['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($_FILES[$key]['error'] !== UPLOAD_ERR_OK) {
            throw new ApiException('The file upload failed', 400, [$key => 'Upload failed']);
        }
        return $_FILES[$key];
    }
}
