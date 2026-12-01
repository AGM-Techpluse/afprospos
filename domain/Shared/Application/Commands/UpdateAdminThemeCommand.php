<?php

declare(strict_types=1);

namespace Domain\Shared\Application\Commands;

/** `accent` and `secondary` both null resets the admin UI to its original palette. */
final readonly class UpdateAdminThemeCommand
{
    public function __construct(
        public ?string $accent,
        public int $updatedByStaffId,
        public ?string $secondary = null,
    ) {}
}
