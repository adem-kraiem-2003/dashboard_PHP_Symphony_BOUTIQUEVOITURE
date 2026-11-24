<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Report;
use App\Enum\ReportReason;
use App\Enum\ReportStatus;
use App\Exception\InvalidReportStatusTransitionException;
use App\Tests\Support\ModelFactory;
use PHPUnit\Framework\TestCase;

final class ReportTest extends TestCase
{
    public function testNewReportIsOpenAndUnhandled(): void
    {
        $report = $this->report();

        self::assertSame(ReportStatus::OPEN, $report->getStatus());
        self::assertNull($report->getHandledBy());
        self::assertNull($report->getHandledAt());
        self::assertNull($report->getResolutionNote());
    }

    public function testTakingAReportInChargeRecordsWhoAndWhen(): void
    {
        $report = $this->report();
        $moderator = ModelFactory::user('moderator@example.test');

        $report->changeStatus(ReportStatus::IN_REVIEW, $moderator);

        self::assertSame(ReportStatus::IN_REVIEW, $report->getStatus());
        self::assertSame($moderator, $report->getHandledBy());
        self::assertEqualsWithDelta(time(), $report->getHandledAt()->getTimestamp(), 5);
    }

    public function testResolvingKeepsTheNote(): void
    {
        $report = $this->report();

        $report->changeStatus(ReportStatus::IN_REVIEW, ModelFactory::user('a@example.test'));
        $report->changeStatus(ReportStatus::RESOLVED, ModelFactory::user('b@example.test'), 'Annonce suspendue.');

        self::assertSame(ReportStatus::RESOLVED, $report->getStatus());
        self::assertSame('b@example.test', $report->getHandledBy()->getEmail(), 'The last handler is kept.');
        self::assertSame('Annonce suspendue.', $report->getResolutionNote());
    }

    public function testNoteIsKeptWhenNoNewOneIsGiven(): void
    {
        $report = $this->report();
        $report->changeStatus(ReportStatus::IN_REVIEW, ModelFactory::user('a@example.test'), 'À vérifier.');

        $report->changeStatus(ReportStatus::DISMISSED, ModelFactory::user('b@example.test'));

        self::assertSame('À vérifier.', $report->getResolutionNote());
    }

    public function testAClosedReportRefusesAnyChange(): void
    {
        $report = $this->report();
        $report->changeStatus(ReportStatus::DISMISSED, ModelFactory::user('a@example.test'));

        $this->expectException(InvalidReportStatusTransitionException::class);
        $this->expectExceptionMessage('A report cannot go from "dismissed" to "open".');

        $report->changeStatus(ReportStatus::OPEN, ModelFactory::user('b@example.test'));
    }

    public function testAFailedChangeLeavesTheReportAsItWas(): void
    {
        $report = $this->report();
        $report->changeStatus(ReportStatus::RESOLVED, ModelFactory::user('a@example.test'));

        try {
            $report->changeStatus(ReportStatus::IN_REVIEW, ModelFactory::user('b@example.test'));
            self::fail('The transition should have been refused.');
        } catch (InvalidReportStatusTransitionException) {
        }

        self::assertSame(ReportStatus::RESOLVED, $report->getStatus());
        self::assertSame('a@example.test', $report->getHandledBy()->getEmail());
    }

    private function report(): Report
    {
        return new Report(ModelFactory::listing(), ModelFactory::user('reporter@example.test'), ReportReason::FRAUD, 'Détails.');
    }
}
