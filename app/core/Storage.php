<?php
/* =============================================================================
   Storage — saves and finds uploaded files in the storage/ folder.
   -----------------------------------------------------------------------------
   The database only keeps the path relative to storage/ (for example
   "vehicle_docs/AA-12-BC_insurance_20261211_093000_1a2b3c4d.pdf").
   Uploads are checked before they are saved:
     • size limit;
     • allowed extension AND real content type (finfo reads the file's first
       bytes, so a renamed .exe is refused even if it is called .pdf);
     • a new random name, so nobody can overwrite or guess other files.
   storage/ is protected by .htaccess: files are only sent through PHP,
   after the controller checks who is asking.
   ============================================================================= */
class Storage
{
    /** Allowed document types: extension => accepted content types */
    public const DOCUMENTS = [
        'pdf'  => ['application/pdf'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
    ];
    public const IMAGES = [
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
    ];

    public static function root(): string
    {
        return rtrim(str_replace('\\', '/', config('storage_path')), '/');
    }

    /** Absolute path of a stored file (refuses paths that try to leave storage/). */
    public static function path(string $relative): string
    {
        $relative = ltrim(str_replace('\\', '/', $relative), '/');
        if ($relative === '' || strpos($relative, '..') !== false) {
            throw new ApiException('Invalid file path', 400);
        }
        return self::root() . '/' . $relative;
    }

    /**
     * Saves an uploaded file ($_FILES entry) into storage/$folder and returns
     * the path relative to storage/. $field is the form field name, used in
     * the error messages.
     */
    public static function saveUpload(array $file, string $field, string $folder, string $prefix, array $allowed, int $maxMb = 5): string
    {
        if ($file['size'] > $maxMb * 1024 * 1024) {
            throw new ApiException("The file is larger than $maxMb MB", 422, [$field => "File is larger than $maxMb MB"]);
        }
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!isset($allowed[$ext])) {
            $list = implode(', ', array_keys($allowed));
            throw new ApiException("File type not allowed (use $list)", 422, [$field => "Use a $list file"]);
        }
        if (class_exists('finfo')) {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
            if (!in_array($mime, $allowed[$ext], true)) {
                throw new ApiException('The file content does not match its extension', 422, [$field => 'The file is not a real .' . $ext]);
            }
        }

        $safePrefix = preg_replace('/[^A-Za-z0-9_-]/', '', $prefix);
        $name = $safePrefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dir = self::root() . '/' . $folder;
        if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
            throw new ApiException('Cannot create the storage folder', 500);
        }
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
            throw new ApiException('The file could not be saved', 500);
        }
        return $folder . '/' . $name;
    }

    /** Saves text content (e.g. a generated file) and returns its relative path. */
    public static function saveContent(string $folder, string $name, string $content): string
    {
        $dir = self::root() . '/' . $folder;
        if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
            throw new ApiException('Cannot create the storage folder', 500);
        }
        $name = preg_replace('/[^A-Za-z0-9._-]/', '', $name);
        file_put_contents($dir . '/' . $name, $content);
        return $folder . '/' . $name;
    }

    /** Deletes a stored file if it exists (used to clean up after an error). */
    public static function delete(?string $relative): void
    {
        if ($relative) {
            $path = self::path($relative);
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
