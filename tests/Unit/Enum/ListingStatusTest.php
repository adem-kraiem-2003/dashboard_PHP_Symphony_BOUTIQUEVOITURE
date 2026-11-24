<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\ListingStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ListingStatusTest extends TestCase
{
    /**
     * The business rules, written independently of the implementation.
     *
     * @var array<string, list<string>>
     */
    private const ALLOWED = [
        'draft' => ['pending'],
        'pending' => ['published', 'rejected', 'draft'],
        'rejected' => ['pending', 'draft'],
        'published' => ['sold', 'suspended', 'expired', 'pending'],
        'suspended' => ['published'],
        'expired' => ['pending'],
        'sold' => [],
    ];

    /**
     * @return iterable<string, array{ListingStatus, ListingStatus, bool}>
     */
    public static function everyTransition(): iterable
    {
        foreach (ListingStatus::cases() as $from) {
            foreach (ListingStatus::cases() as $to) {
                $expected = \in_array($to->value, self::ALLOWED[$from->value], true);
                yield \sprintf('%s -> %s', $from->value, $to->value) => [$from, $to, $expected];
            }
        }
    }

    #[DataProvider('everyTransition')]
    public function testTransitionMatrix(ListingStatus $from, ListingStatus $to, bool $expected): void
    {
        self::assertSame($expected, $from->canTransitionTo($to));
    }

    public function testRuleTableCoversEveryStatus(): void
    {
        self::assertEqualsCanonicalizing(
            array_map(static fn (ListingStatus $s): string => $s->value, ListingStatus::cases()),
            array_keys(self::ALLOWED),
        );
    }

    public function testSoldIsTerminal(): void
    {
        self::assertSame([], ListingStatus::SOLD->allowedTransitions());
    }

    public function testPublishedIsOnlyReachableThroughModerationOrReactivation(): void
    {
        $sources = array_filter(
            ListingStatus::cases(),
            static fn (ListingStatus $s): bool => $s->canTransitionTo(ListingStatus::PUBLISHED),
        );

        self::assertEqualsCanonicalizing([ListingStatus::PENDING, ListingStatus::SUSPENDED], array_values($sources));
    }

    public function testOnlyPublishedListingsAreVisibleInTheCatalogue(): void
    {
        foreach (ListingStatus::cases() as $status) {
            self::assertSame(ListingStatus::PUBLISHED === $status, $status->isPubliclyVisible());
        }
    }
}
