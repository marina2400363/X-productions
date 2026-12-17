<?php
namespace XP\Core;

final class Response
{
    private function __construct(private string $body, private string $type, private int $status) {}

    public static function json(array $data, int $status = 200): self
    {
        return new self(json_encode($data, JSON_THROW_ON_ERROR), 'application/json', $status);
    }

    public static function javascript(string $body): self
    {
        return new self($body, 'text/javascript', 200);
    }

    public function send(): void
    {
        http_response_code($this->status);
        header("Content-Type: {$this->type}; charset=utf-8");
        echo $this->body;
    }
}
