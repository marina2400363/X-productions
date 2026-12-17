<?php
declare(strict_types=1);

namespace XP\Repositories;

/** Two events were being created with the same address. */
final class SlugTakenException extends \RuntimeException
{
}
