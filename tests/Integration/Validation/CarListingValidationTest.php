<?php

declare(strict_types=1);

namespace App\Tests\Integration\Validation;

use App\Entity\CarListing;
use App\Entity\ListingImage;
use App\Enum\ListingStatus;
use App\Tests\Support\ModelFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Checks the constraint mapping on the real entity with the real validator service
 * (so attribute metadata and the French translations are exercised too). No database access.
 */
final class CarListingValidationTest extends KernelTestCase
{
    private ValidatorInterface $validator;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->validator = self::getContainer()->get(ValidatorInterface::class);
    }

    public function testAValidDraftHasNoViolation(): void
    {
        self::assertSame([], $this->messagesByPath(ModelFactory::listing()));
    }

    public function testAValidListingReadyForModerationHasNoViolation(): void
    {
        $listing = ModelFactory::listing();
        $listing->addImage(new ListingImage('front.jpg'));
        $listing->changeStatus(ListingStatus::PENDING);

        self::assertSame([], $this->messagesByPath($listing));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function nonPositivePrices(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1500];
    }

    #[DataProvider('nonPositivePrices')]
    public function testPriceMustBePositive(int $price): void
    {
        $violations = $this->messagesByPath(ModelFactory::listing()->setPrice($price));

        self::assertSame(['price' => ['Le prix doit être supérieur à 0.']], $violations);
    }

    public function testMileageCannotBeNegative(): void
    {
        $violations = $this->messagesByPath(ModelFactory::listing()->setMileage(-1));

        self::assertSame(['mileage' => ['Le kilométrage ne peut pas être négatif.']], $violations);
    }

    public function testAZeroMileageIsAccepted(): void
    {
        self::assertSame([], $this->messagesByPath(ModelFactory::listing()->setMileage(0)));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function impossibleYears(): iterable
    {
        yield 'before 1950' => [1899];
        yield 'far in the future' => [2999];
    }

    #[DataProvider('impossibleYears')]
    public function testYearMustBeRealistic(int $year): void
    {
        $violations = $this->messagesByPath(ModelFactory::listing()->setYear($year));

        self::assertArrayHasKey('year', $violations);
        self::assertCount(1, $violations);
    }

    public function testRequiredTextFieldsCannotBeBlank(): void
    {
        $listing = ModelFactory::listing()->setTitle('')->setDescription('')->setCity('');

        $violations = $this->messagesByPath($listing);

        self::assertArrayHasKey('title', $violations);
        self::assertArrayHasKey('description', $violations);
        self::assertArrayHasKey('city', $violations);
    }

    public function testCurrencyMustBeAThreeLetterUpperCaseCode(): void
    {
        self::assertSame([], $this->messagesByPath(ModelFactory::listing()->setCurrency('EUR')));
        self::assertArrayHasKey('currency', $this->messagesByPath(ModelFactory::listing()->setCurrency('tnd')));
        self::assertArrayHasKey('currency', $this->messagesByPath(ModelFactory::listing()->setCurrency('DINAR')));
    }

    public function testOptionalTechnicalFieldsAreRangeChecked(): void
    {
        $listing = ModelFactory::listing()->setDoors(9)->setSeats(0)->setHorsePower(-5)->setFiscalHorsePower(0);

        $violations = $this->messagesByPath($listing);

        self::assertEqualsCanonicalizing(['doors', 'seats', 'horsePower', 'fiscalHorsePower'], array_keys($violations));
    }

    public function testASubmittedListingWithoutImageIsRejected(): void
    {
        $listing = ModelFactory::listing();
        $listing->changeStatus(ListingStatus::PENDING);

        self::assertSame(
            ['images' => ['Au moins une image est requise pour soumettre l\'annonce.']],
            $this->messagesByPath($listing),
        );
    }

    public function testYearBoundaries(): void
    {
        $nextYear = (int) date('Y') + 1;

        foreach ([CarListing::MIN_YEAR, $nextYear] as $year) {
            self::assertSame([], $this->messagesByPath(ModelFactory::listing()->setYear($year)), $year.' must be accepted.');
        }
        foreach ([CarListing::MIN_YEAR - 1, $nextYear + 1] as $year) {
            self::assertArrayHasKey('year', $this->messagesByPath(ModelFactory::listing()->setYear($year)), $year.' must be refused.');
        }
    }

    public function testYearMessageTellsTheAcceptedRange(): void
    {
        $messages = $this->messagesByPath(ModelFactory::listing()->setYear(1900));

        self::assertSame(["L'année du véhicule doit être comprise entre 1950 et ".((int) date('Y') + 1).'.'], $messages['year']);
    }

    public function testImagesWithoutAMainImageAreRefused(): void
    {
        $listing = ModelFactory::listing();
        $image = new ListingImage('a.jpg');
        $listing->addImage($image);
        $image->setIsMain(false);

        self::assertSame(['images' => ['Une image principale doit être définie.']], $this->messagesByPath($listing));
    }

    public function testTwoMainImagesAreRefused(): void
    {
        $listing = ModelFactory::listing();
        $second = new ListingImage('b.jpg');
        $listing->addImage(new ListingImage('a.jpg'))->addImage($second);
        $second->setIsMain(true);

        self::assertSame(['images' => ["Une annonce ne peut avoir qu'une seule image principale."]], $this->messagesByPath($listing));
    }

    /**
     * @return array<string, list<string>> violation messages grouped by property path
     */
    private function messagesByPath(CarListing $listing): array
    {
        $grouped = [];
        /** @var ConstraintViolationInterface $violation */
        foreach ($this->validator->validate($listing) as $violation) {
            $grouped[$violation->getPropertyPath()][] = (string) $violation->getMessage();
        }

        return $grouped;
    }
}
