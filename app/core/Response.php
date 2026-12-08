<?php
/* =============================================================================
   Response — sends the API answer to the browser.
   -----------------------------------------------------------------------------
   Every endpoint answers with JSON:
     success  →  200/201 and the data, e.g. {"order_id": 1023, "status": "pending"}
     error    →  4xx/5xx and {"error": "message", "fields": {...}}
   file() sends a stored file (e-POD photo, vehicle document, WP5 code file).
   ============================================================================= */
class Response
{
    public static function json($data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    public static function error(string $message, int $status, array $fields = []): void
    {
        $body = ['error' => $message];
        if ($fields) {
            $body['fields'] = $fields;
        }
        self::json($body, $status);
    }

    /**
     * Sends a file. $download = true makes the browser save it instead of
     * showing it. $name is the file name the user sees.
     */
    public static function file(string $path, string $name, bool $download = false): void
    {
        if (!is_file($path)) {
            self::error('File not found', 404);
            return;
        }
        $mime = function_exists('mime_content_type') ? (mime_content_type($path) ?: 'application/octet-stream') : 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . basename($name) . '"');
        header('Cache-Control: private, no-store');
        readfile($path);
    }

    /** Sends text that the browser saves as a file (e.g. CSV export, WP5 code). */
    public static function download(string $content, string $name, string $mime = 'text/plain'): void
    {
        header('Content-Type: ' . $mime . '; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . basename($name) . '"');
        header('Cache-Control: private, no-store');
        echo $content;
    }
}
