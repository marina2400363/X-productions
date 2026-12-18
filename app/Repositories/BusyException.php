<?php
declare(strict_types=1);

namespace XP\Repositories;

/** The rows stayed locked by another request. */
final class BusyException extends \RuntimeException
{
}
