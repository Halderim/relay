<?php

namespace App\Attachments;

/**
 * What the server accepts in one upload, read from PHP's configuration
 * (docker/php.ini; nginx's client_max_body_size matches post_max_size). The
 * attachment Settings must stay within it: a request over post_max_size
 * arrives empty or is refused with 413 before any validation can explain why.
 */
class UploadLimits
{
    /** Room in a request for the text, the Reply and the multipart framing. */
    public const HEADROOM_BYTES = 1024 * 1024;

    private readonly int $fileBytes;

    private readonly int $requestBytes;

    /**
     * The values default to PHP's; tests pass their own, since both settings
     * can't be changed while PHP runs.
     */
    public function __construct(?int $fileBytes = null, ?int $requestBytes = null)
    {
        $this->fileBytes = $fileBytes ?? self::bytes(ini_get('upload_max_filesize'));
        $this->requestBytes = $requestBytes ?? self::bytes(ini_get('post_max_size'));
    }

    /** The largest single file (upload_max_filesize). */
    public function fileBytes(): int
    {
        return $this->fileBytes;
    }

    /** All files of one Message together: the request limit less the headroom. */
    public function filesBytes(): int
    {
        return max(0, $this->requestBytes - self::HEADROOM_BYTES);
    }

    /**
     * PHP's shorthand ("256M", "1G", "512K", plain bytes) in bytes. Zero or an
     * unset value means no limit.
     */
    public static function bytes(string|false $value): int
    {
        $value = trim((string) $value);
        $number = (int) $value;

        if ($number <= 0) {
            return PHP_INT_MAX;
        }

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    /** Whole megabytes, rounded down, as the Settings count them. */
    public static function megabytes(int $bytes): int
    {
        return intdiv($bytes, 1024 * 1024);
    }
}
