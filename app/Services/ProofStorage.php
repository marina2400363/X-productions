<?php
declare(strict_types=1);

namespace XP\Services;

use finfo;
use XP\Core\HttpException;

/**
 * Payment screenshots on disk, in a folder outside the website. A file is judged
 * by its contents, never by its name, and saved under a random name.
 */
final class ProofStorage
{
    public const MAX_BYTES = 5242880;       // 5 MB, also a rule of the payment_proofs table
    private const TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    public function __construct(private string $folder)
    {
    }

    /**
     * @param ?array<string,mixed> $upload tmp_name, name and error, as PHP gives them
     * @return array{stored_name:string,original_name:string,mime_type:string,size_bytes:int,sha256:string}
     */
    public function store(?array $upload): array
    {
        $error = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE) {
            throw self::refuse('Please choose your payment screenshot.');
        }
        $tooLarge = 'That image is larger than 5 MB. Please choose a smaller screenshot.';
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw self::refuse($tooLarge);
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw self::refuse('The upload did not finish. Please try again.');
        }

        $path = $upload['tmp_name'];
        $size = (int) filesize($path);
        if ($size > self::MAX_BYTES) {
            throw self::refuse($tooLarge);
        }
        $type = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        $image = @getimagesize($path);      // false for anything that is not a readable picture
        if (!isset(self::TYPES[$type]) || $image === false || $image['mime'] !== $type) {
            throw self::refuse('Please choose a PNG, JPG or WebP image.');
        }

        $stored = bin2hex(random_bytes(16)) . '.' . self::TYPES[$type];
        if ((!is_dir($this->folder) && !mkdir($this->folder, 0700, true)) || !copy($path, "{$this->folder}/{$stored}")) {
            throw new \RuntimeException('The payment screenshot could not be saved.');
        }
        return [
            'stored_name' => $stored,
            'original_name' => self::cleanName((string) ($upload['name'] ?? '')),
            'mime_type' => $type,
            'size_bytes' => $size,
            'sha256' => hash_file('sha256', $path),
        ];
    }

    public function read(string $storedName): ?string
    {
        $path = "{$this->folder}/" . basename($storedName);
        return is_file($path) ? (string) file_get_contents($path) : null;
    }

    public function delete(string $storedName): void
    {
        @unlink("{$this->folder}/{$storedName}");
    }

    /** The customer's file name is only ever shown as text; drop folders and control characters. */
    private static function cleanName(string $name): string
    {
        $name = mb_check_encoding($name, 'UTF-8') ? $name : '';
        $name = (string) preg_replace(['#^.*[/\\\\]#u', '/[\x00-\x1F\x7F]/u'], '', $name);
        return mb_substr($name, 0, 255) ?: 'screenshot';
    }

    private static function refuse(string $message): HttpException
    {
        return new HttpException(422, $message, ['screenshot' => $message]);
    }
}
