<?php

declare(strict_types=1);

namespace Domain\Repair\Application\Queries;

use Domain\Shared\Domain\Contracts\SiteSettings;

/**
 * Default repair turnaround period in whole days. Null means no shop-wide
 * repair timer is enforced automatically.
 */
final class RepairDurationPolicyQuery
{
    public const KEY = 'repairs.expected_duration_days';

    public function __construct(private readonly SiteSettings $settings) {}

    public function current(): ?int
    {
        $raw = $this->settings->get(self::KEY);

        if ($raw === null || $raw === '') {
            return null;
        }

        $days = (int) $raw;

        return $days > 0 ? $days : null;
    }
}
