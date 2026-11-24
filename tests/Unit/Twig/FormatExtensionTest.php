<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Twig\FormatExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FormatExtensionTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string}>
     */
    public static function amounts(): iterable
    {
        yield 'small' => [850, '850'];
        yield 'thousands' => [42000, "42\u{202F}000"];
        yield 'hundreds of thousands' => [520000, "520\u{202F}000"];
        yield 'millions' => [1250000, "1\u{202F}250\u{202F}000"];
        yield 'zero' => [0, '0'];
    }

    #[DataProvider('amounts')]
    public function testAmountsAreGroupedWithANarrowNoBreakSpace(int $value, string $expected): void
    {
        self::assertSame($expected, (new FormatExtension())->grouped($value));
    }
}
