<?php
namespace XP\Core;

final class HttpException extends \RuntimeException
{
    public function __construct(int $status, string $message, public array $fields = [], public ?int $retry = null)
    {
        parent::__construct($message, $status);
    }

    public function status(): int { return $this->getCode(); }
}
