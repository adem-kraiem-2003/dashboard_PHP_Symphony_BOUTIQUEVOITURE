<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\ReportStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReportStatusTest extends TestCase
{
    /**
     * The business rules, written independently of the implementation.
     *
     * @var array<string, list<string>>
     */
    private const ALLOWED = [
        'open' => ['in_review', 'resolved', 'dismissed'],
        'in_review' => ['resolved', 'dismissed'],
        'resolved' => [],
        'dismissed' => [],
    ];

    /**
     * @return iterable<string, array{ReportStatus, ReportStatus, bool}>
     */
    public static function everyPair(): iterable
    {
        foreach (ReportStatus::cases() as $from) {
            foreach (ReportStatus::cases() as $to) {
                yield $from->value.' -> '.$to->value => [$from, $to, \in_array($to->value, self::ALLOWED[$from->value], true)];
            }
        }
    }

    #[DataProvider('everyPair')]
    public function testTransitionMatrix(ReportStatus $from, ReportStatus $to, bool $allowed): void
    {
        self::assertSame($allowed, $from->canTransitionTo($to));
    }

    public function testAClosedReportCannotBeReopened(): void
    {
        self::assertSame([], ReportStatus::RESOLVED->allowedTransitions());
        self::assertSame([], ReportStatus::DISMISSED->allowedTransitions());
    }
}
