<?php
namespace XP\Core;

final class Request
{
    public function ip(): string { return $_SERVER['REMOTE_ADDR']; }

    public function header(string $name): ?string
    {
        return $_SERVER['HTTP_' . strtoupper(str_replace('-', '_', $name))] ?? null;
    }

    public function json(): array
    {
        $data = json_decode(file_get_contents('php://input', false, null, 0, 16385), true);
        if (!is_array($data)) {
            throw new HttpException(400, 'Invalid JSON request.');
        }
        return $data;
    }
}
