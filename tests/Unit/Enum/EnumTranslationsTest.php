<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\BodyType;
use App\Enum\FuelType;
use App\Enum\ListingStatus;
use App\Enum\ReportReason;
use App\Enum\ReportStatus;
use App\Enum\SellerType;
use App\Enum\Transmission;
use App\Enum\VehicleCondition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;

final class EnumTranslationsTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string<\BackedEnum&\Symfony\Contracts\Translation\TranslatableInterface>}>
     */
    public static function enums(): iterable
    {
        foreach ([
            SellerType::class,
            ListingStatus::class,
            FuelType::class,
            Transmission::class,
            BodyType::class,
            VehicleCondition::class,
            ReportReason::class,
            ReportStatus::class,
        ] as $enum) {
            yield $enum => [$enum];
        }
    }

    /**
     * @param class-string<\BackedEnum&\Symfony\Contracts\Translation\TranslatableInterface> $enum
     */
    #[DataProvider('enums')]
    public function testEveryCaseHasAFrenchLabel(string $enum): void
    {
        $translator = $this->frenchTranslator();

        foreach ($enum::cases() as $case) {
            $label = $case->trans($translator);

            // A case without a label would come back as its key, like "fuel_type.petrol".
            self::assertDoesNotMatchRegularExpression('/^[a-z_]+\.[a-z_]+$/', $label, \sprintf('Missing French label for %s::%s.', $enum, $case->name));
        }
    }

    public function testSomeLabelsAreWrittenAsExpected(): void
    {
        $translator = $this->frenchTranslator();

        self::assertSame('En attente de modération', ListingStatus::PENDING->trans($translator));
        self::assertSame('Hybride rechargeable', FuelType::PLUG_IN_HYBRID->trans($translator));
        self::assertSame('Neuf', VehicleCondition::NEW->trans($translator));
        self::assertSame('Concessionnaire', SellerType::DEALER->trans($translator));
    }

    private function frenchTranslator(): Translator
    {
        $translator = new Translator('fr');
        $translator->addLoader('yaml', new YamlFileLoader());
        $translator->addResource('yaml', \dirname(__DIR__, 3).'/translations/enums.fr.yaml', 'fr', 'enums');

        return $translator;
    }
}
