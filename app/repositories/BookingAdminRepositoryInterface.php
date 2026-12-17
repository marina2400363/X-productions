<?php
declare(strict_types=1);

namespace XP\Repositories;

/**
 * What only admins need from bookings. Locking and reading one booking come from
 * BookingRepositoryInterface, and changes run inside its transaction().
 */
interface BookingAdminRepositoryInterface
{
    /** @param array<string,string> $filters status, eventId, q  @return list<int> */
    public function search(array $filters): array;

    /** A booking by its secret ticket token or by its code. */
    public function findIdByCodeOrTicket(string $ticket): ?int;

    /** @return ?array{stored_name:string,mime_type:string} */
    public function proofOf(int $bookingId): ?array;

    /** @return list<string> codes of other bookings that sent the very same file */
    public function sameScreenshot(int $bookingId): array;

    public function approve(int $bookingId, int $adminId, string $token): void;

    public function reject(int $bookingId, int $adminId, string $reason, string $refundStatus): void;

    public function markRefunded(int $bookingId, int $adminId): void;

    public function checkIn(int $bookingId, int $adminId): void;

    /** @return array<string,int> */
    public function statistics(): array;
}
