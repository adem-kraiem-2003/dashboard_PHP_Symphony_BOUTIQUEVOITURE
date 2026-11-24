<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CarListing;
use App\Entity\ListingImage;
use App\Entity\User;
use App\Enum\BodyType;
use App\Enum\FuelType;
use App\Enum\ListingStatus;
use App\Enum\Transmission;
use App\Enum\VehicleCondition;
use App\Service\ListingPhotoStorage;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Editing a listing: the form, what each status allows, the photos and the moderation that follows.
 * Each test starts from an empty test database (changes are rolled back after every test).
 */
final class ListingEditTest extends FunctionalTestCase
{
    private string $photosFolder;

    protected function tearDown(): void
    {
        $this->emptyPhotosFolder();
        foreach (glob(sys_get_temp_dir().'/autovision-upload-*') ?: [] as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    // ------------------------------------------------------------------ who and when

    public function testVisitorsAreSentToTheSignInPage(): void
    {
        $client = $this->begin();

        $client->request('GET', '/compte/annonces/1/modifier');

        self::assertResponseRedirects('/connexion');
    }

    public function testUnknownListingIsNotFound(): void
    {
        $client = $this->begin();
        $client->loginUser($this->user());

        $client->request('GET', '/compte/annonces/999999/modifier');

        self::assertResponseStatusCodeSame(404);
    }

    public function testNobodyEditsSomebodyElsesListing(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner);
        $values = $this->currentValues($client, $listing);

        foreach ([$this->user('other@example.test'), $this->user('admin@example.test', ['ROLE_ADMIN'])] as $stranger) {
            $client->loginUser($stranger);
            $client->request('GET', $this->address($listing));
            self::assertResponseStatusCodeSame(403);

            $client->request('POST', $this->address($listing), ['listing' => ['title' => 'Piratée'] + $values]);
            self::assertResponseStatusCodeSame(403);
        }

        self::assertSame('Peugeot 208 Allure', $this->reload($listing)->getTitle());
    }

    /**
     * @return iterable<string, array{ListingStatus}>
     */
    public static function closedStatuses(): iterable
    {
        yield 'sold' => [ListingStatus::SOLD];
        yield 'suspended' => [ListingStatus::SUSPENDED];
        yield 'expired' => [ListingStatus::EXPIRED];
    }

    #[DataProvider('closedStatuses')]
    public function testAClosedListingCannotBeEdited(ListingStatus $status): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner, $status);
        $client->loginUser($owner);

        $client->request('GET', $this->address($listing));
        self::assertResponseRedirects('/compte/annonces');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'ne peut plus être modifiée');

        $client->request('POST', $this->address($listing), ['listing' => ['title' => 'Nouveau titre']]);
        self::assertResponseRedirects('/compte/annonces');
        self::assertSame('Peugeot 208 Allure', $this->reload($listing)->getTitle());
    }

    // ------------------------------------------------------------------ the form

    public function testFormShowsTheListingAndItsPhotos(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner, photos: 2);
        $client->loginUser($owner);

        $crawler = $client->request('GET', $this->address($listing));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Modifier mon annonce');
        self::assertSame('Peugeot 208 Allure', $crawler->filter('input[name="listing[title]"]')->attr('value'));
        self::assertSame('32000', $crawler->filter('input[name="listing[price]"]')->attr('value'));
        self::assertSame('Tunis', $crawler->filter('input[name="listing[city]"]')->attr('value'));
        self::assertCount(2, $crawler->filter('input[type="checkbox"][name="listing[removePhotos][]"]'));
        self::assertCount(2, $crawler->filter('.photo-grid--current img'));
        self::assertCount(1, $crawler->filter('.photo-grid--current .badge'), 'Only the main photo is marked.');
    }

    /**
     * @return iterable<string, array{ListingStatus, string, ?string}>
     */
    public static function buttonsByStatus(): iterable
    {
        yield 'draft' => [ListingStatus::DRAFT, 'Enregistrer le brouillon', 'Envoyer pour vérification'];
        yield 'pending' => [ListingStatus::PENDING, 'Enregistrer', null];
        yield 'rejected' => [ListingStatus::REJECTED, 'Enregistrer', 'Enregistrer et renvoyer pour vérification'];
        yield 'published' => [ListingStatus::PUBLISHED, 'Enregistrer (nouvelle relecture)', null];
    }

    #[DataProvider('buttonsByStatus')]
    public function testButtonsDependOnTheStatus(ListingStatus $status, string $save, ?string $send): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner, $status);
        $client->loginUser($owner);

        $crawler = $client->request('GET', $this->address($listing));

        self::assertResponseIsSuccessful();
        self::assertSame($save, trim($crawler->filter('button[name="listing[saveDraft]"]')->text()));
        if (null === $send) {
            self::assertCount(0, $crawler->filter('button[name="listing[send]"]'));
        } else {
            self::assertSame($send, trim($crawler->filter('button[name="listing[send]"]')->text()));
        }
    }

    public function testPublishedListingIsWarnedAboutTheNewReview(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner, ListingStatus::PUBLISHED);
        $client->loginUser($owner);

        $client->request('GET', $this->address($listing));

        self::assertSelectorTextContains('.alert', 'notre équipe la relira');
    }

    public function testRefusedListingShowsTheModeratorsMessage(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner, ListingStatus::REJECTED);
        $client->loginUser($owner);

        $client->request('GET', $this->address($listing));

        self::assertSelectorTextContains('.alert', 'Photos trop sombres.');
    }

    public function testMyListingsLinkToTheEditPageOfTheListingsThatCanBeEdited(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $open = [];
        foreach ([ListingStatus::DRAFT, ListingStatus::PENDING, ListingStatus::REJECTED, ListingStatus::PUBLISHED] as $status) {
            $open[] = $this->storedListing($owner, $status, title: 'Annonce '.$status->value);
        }
        $sold = $this->storedListing($owner, ListingStatus::SOLD, title: 'Annonce vendue');
        $client->loginUser($owner);

        $crawler = $client->request('GET', '/compte/annonces');

        foreach ($open as $listing) {
            self::assertCount(1, $crawler->filter('a[href="'.$this->address($listing).'"]'));
        }
        self::assertCount(0, $crawler->filter('a[href="'.$this->address($sold).'"]'));
        self::assertCount(0, $crawler->filter('.item__actions [data-soon]'), 'No listing button announces "coming soon" any more.');
    }

    // ------------------------------------------------------------------ saving

    public function testEditingADraftKeepsItADraft(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner);
        $client->loginUser($owner);

        $this->submit($client, $listing, ['title' => 'Peugeot 208 GT Line', 'price' => '29500', 'color' => '', 'doors' => '5']);

        self::assertResponseRedirects('/compte/annonces');
        $saved = $this->reload($listing);
        self::assertSame(ListingStatus::DRAFT, $saved->getStatus());
        self::assertSame('Peugeot 208 GT Line', $saved->getTitle());
        self::assertSame('peugeot-208-gt-line', $saved->getSlug());
        self::assertSame(29500, $saved->getPrice());
        self::assertNull($saved->getColor(), 'An emptied optional field is stored as NULL.');
        self::assertSame(5, $saved->getDoors());
        self::assertCount(0, $saved->getModerationLogs());

        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Votre annonce est modifiée.');
    }

    public function testTheColourIsPickedAmongTheSwatchesAndChanged(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner);
        $client->loginUser($owner);

        $crawler = $client->request('GET', $this->address($listing));
        self::assertCount(1, $crawler->filter('.swatches input[value="Rouge"][checked]'), 'The colour of the listing is the one selected.');

        $this->submit($client, $listing, ['color' => 'Bleu']);

        self::assertResponseRedirects('/compte/annonces');
        self::assertSame('Bleu', $this->reload($listing)->getColor());

        $this->submit($client, $listing, ['color' => '']);
        self::assertNull($this->reload($listing)->getColor(), '"Not stated" takes the colour off.');
    }

    public function testAColourWrittenBeforeTheListExistedIsKeptAsOneMoreChoice(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner);
        $this->change($listing, static fn (CarListing $l) => $l->setColor('Gris anthracite'));
        $client->loginUser($owner);

        $crawler = $client->request('GET', $this->address($listing));
        self::assertCount(1, $crawler->filter('.swatches input[value="Gris anthracite"][checked]'), 'It is offered, and selected.');

        $this->submit($client, $listing, ['title' => 'Peugeot 208 Allure 2021']);

        self::assertResponseRedirects('/compte/annonces');
        self::assertSame('Gris anthracite', $this->reload($listing)->getColor(), 'Saving other changes does not lose it.');
    }

    public function testInvalidValuesAreShownBackAndNothingIsSaved(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner);
        $client->loginUser($owner);

        $crawler = $this->submit($client, $listing, ['title' => 'Court', 'price' => '0']);

        self::assertResponseStatusCodeSame(422);
        self::assertGreaterThan(0, $crawler->filter('.field__errors')->count());
        self::assertSame('Court', $crawler->filter('input[name="listing[title]"]')->attr('value'), 'What was typed is shown back.');
        self::assertCount(1, $crawler->filter('input[name="listing[removePhotos][]"]'), 'The photos of the listing are still offered.');
        $saved = $this->reload($listing);
        self::assertSame('Peugeot 208 Allure', $saved->getTitle());
        self::assertSame(32000, $saved->getPrice());
    }

    public function testFormNeedsItsSecurityToken(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner);
        $client->loginUser($owner);

        $this->submit($client, $listing, ['title' => 'Sans jeton', '_token' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Peugeot 208 Allure', $this->reload($listing)->getTitle());
    }

    // ------------------------------------------------------------------ status changes

    public function testDraftEditedWithTheSendButtonGoesToReview(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner);
        $client->loginUser($owner);

        $this->submit($client, $listing, ['title' => 'Peugeot 208 prête'], 'send');

        self::assertResponseRedirects('/compte/annonces');
        $saved = $this->reload($listing);
        self::assertSame(ListingStatus::PENDING, $saved->getStatus());
        self::assertSame('Peugeot 208 prête', $saved->getTitle());
        self::assertCount(1, $saved->getModerationLogs());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'envoyée pour vérification');
    }

    public function testRefusedListingIsSentAgainWithItsCorrections(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner, ListingStatus::REJECTED);
        $client->loginUser($owner);

        $this->submit($client, $listing, ['description' => 'Nouvelles photos, plus claires.'], 'send');

        self::assertResponseRedirects('/compte/annonces');
        $saved = $this->reload($listing);
        self::assertSame(ListingStatus::PENDING, $saved->getStatus());
        self::assertSame('Nouvelles photos, plus claires.', $saved->getDescription());
        self::assertCount(3, $saved->getModerationLogs(), 'Submission, refusal and new submission are all kept.');
    }

    public function testRefusedListingSavedWithoutSendingStaysRefused(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner, ListingStatus::REJECTED);
        $client->loginUser($owner);

        $this->submit($client, $listing, ['city' => 'Sousse']);

        self::assertResponseRedirects('/compte/annonces');
        $saved = $this->reload($listing);
        self::assertSame(ListingStatus::REJECTED, $saved->getStatus());
        self::assertSame('Sousse', $saved->getCity());
    }

    public function testListingInReviewStaysInReview(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner, ListingStatus::PENDING);
        $client->loginUser($owner);

        $this->submit($client, $listing, ['price' => '31000']);

        self::assertResponseRedirects('/compte/annonces');
        $saved = $this->reload($listing);
        self::assertSame(ListingStatus::PENDING, $saved->getStatus());
        self::assertSame(31000, $saved->getPrice());
        self::assertCount(1, $saved->getModerationLogs(), 'Nothing new for the moderators: it was already waiting.');
    }

    public function testPublishedListingGoesBackToTheModerators(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner, ListingStatus::PUBLISHED);
        $client->loginUser($owner);
        $client->request('GET', '/annonces/'.$listing->getId().'-'.$listing->getSlug());
        self::assertResponseIsSuccessful();

        $this->submit($client, $listing, ['price' => '1']);

        self::assertResponseRedirects('/compte/annonces');
        $saved = $this->reload($listing);
        self::assertSame(ListingStatus::PENDING, $saved->getStatus());
        self::assertSame(1, $saved->getPrice());
        self::assertCount(3, $saved->getModerationLogs());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'après relecture');

        $client->request('GET', '/annonces/'.$listing->getId().'-'.$listing->getSlug());
        self::assertResponseStatusCodeSame(404, 'The listing is not visible while the moderators have not read it again.');
    }

    // ------------------------------------------------------------------ photos

    public function testPhotosAreAddedAndRemoved(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner, photos: 2);
        $client->loginUser($owner);
        [$main, $second] = $this->imagesOf($listing);

        $this->submit($client, $listing, ['removePhotos' => [(string) $main['id']]], photos: [$this->photo(), $this->photo()]);

        self::assertResponseRedirects('/compte/annonces');
        $saved = $this->reload($listing);
        self::assertCount(3, $saved->getImages());
        self::assertFileDoesNotExist($this->photosFolder.'/'.$main['file'], 'The removed photo is deleted from the disk.');
        self::assertFileExists($this->photosFolder.'/'.$second['file']);
        self::assertSame($second['file'], $saved->getMainImage()->getFilename(), 'The next photo becomes the main one.');
        $files = $saved->getImages()->map(static fn (ListingImage $image): string => $image->getFilename())->toArray();
        self::assertCount(3, $files);
        foreach ($files as $file) {
            self::assertFileExists($this->photosFolder.'/'.$file);
        }
        self::assertCount(3, glob($this->photosFolder.'/*'), 'Nothing is left behind on the disk.');
    }

    public function testADraftCanBeSavedWithoutAnyPhoto(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner);
        $client->loginUser($owner);
        [$only] = $this->imagesOf($listing);

        $this->submit($client, $listing, ['removePhotos' => [(string) $only['id']]]);

        self::assertResponseRedirects('/compte/annonces');
        self::assertCount(0, $this->reload($listing)->getImages());
        self::assertFileDoesNotExist($this->photosFolder.'/'.$only['file']);
    }

    public function testADraftWithoutPhotoCannotBeSent(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner);
        $client->loginUser($owner);
        [$only] = $this->imagesOf($listing);

        $crawler = $this->submit($client, $listing, ['title' => 'Sans photo', 'removePhotos' => [(string) $only['id']]], 'send');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field__errors', 'Ajoutez au moins une photo.');
        self::assertSame('Sans photo', $crawler->filter('input[name="listing[title]"]')->attr('value'));
        $saved = $this->reload($listing);
        self::assertSame(ListingStatus::DRAFT, $saved->getStatus());
        self::assertSame('Peugeot 208 Allure', $saved->getTitle());
        self::assertCount(1, $saved->getImages());
        self::assertFileExists($this->photosFolder.'/'.$only['file'], 'Nothing is deleted when the form is refused.');
    }

    #[DataProvider('statusesThatKeepAPhoto')]
    public function testTheLastPhotoOfAListingThatLeftTheDraftStateStays(ListingStatus $status): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner, $status);
        $client->loginUser($owner);
        [$only] = $this->imagesOf($listing);

        $this->submit($client, $listing, ['removePhotos' => [(string) $only['id']]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field__errors', 'Ajoutez au moins une photo.');
        self::assertCount(1, $this->reload($listing)->getImages());
        self::assertFileExists($this->photosFolder.'/'.$only['file']);
    }

    /**
     * @return iterable<string, array{ListingStatus}>
     */
    public static function statusesThatKeepAPhoto(): iterable
    {
        yield 'pending' => [ListingStatus::PENDING];
        yield 'rejected' => [ListingStatus::REJECTED];
        yield 'published' => [ListingStatus::PUBLISHED];
    }

    public function testTheLastPhotoCanBeReplacedInOneStep(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner, ListingStatus::PUBLISHED);
        $client->loginUser($owner);
        [$only] = $this->imagesOf($listing);

        $this->submit($client, $listing, ['removePhotos' => [(string) $only['id']]], photos: [$this->photo()]);

        self::assertResponseRedirects('/compte/annonces');
        $saved = $this->reload($listing);
        self::assertCount(1, $saved->getImages());
        self::assertNotSame($only['file'], $saved->getMainImage()->getFilename());
        self::assertTrue($saved->getMainImage()->isMain());
        self::assertFileDoesNotExist($this->photosFolder.'/'.$only['file']);
        self::assertFileExists($this->photosFolder.'/'.$saved->getMainImage()->getFilename());
    }

    public function testMoreThanTenPhotosInTotalAreRefused(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner, photos: 8);
        $client->loginUser($owner);

        $this->submit($client, $listing, photos: [$this->photo(), $this->photo(), $this->photo()]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field__errors', '10 photos au maximum');
        self::assertCount(8, $this->reload($listing)->getImages());
        self::assertCount(8, glob($this->photosFolder.'/*'), 'The new photos are not stored when the form is refused.');
    }

    public function testTenPhotosInTotalAreAccepted(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner, photos: 8);
        $client->loginUser($owner);
        [$first] = $this->imagesOf($listing);

        // 8 - 1 + 3 = 10
        $this->submit($client, $listing, ['removePhotos' => [(string) $first['id']]], photos: [$this->photo(), $this->photo(), $this->photo()]);

        self::assertResponseRedirects('/compte/annonces');
        self::assertCount(10, $this->reload($listing)->getImages());
        self::assertCount(10, glob($this->photosFolder.'/*'));
    }

    public function testAFileThatIsNotAnImageIsRefusedAndNothingChanges(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner);
        $client->loginUser($owner);
        $path = $this->tempPath();
        file_put_contents($path, '<?php echo "not a photo";');

        $this->submit($client, $listing, ['title' => 'Avec un faux fichier'], photos: [new UploadedFile($path, 'photo.png', 'image/png', null, true)]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Peugeot 208 Allure', $this->reload($listing)->getTitle());
        self::assertCount(1, glob($this->photosFolder.'/*'));
    }

    public function testThePhotoOfAnotherListingCannotBeRemoved(): void
    {
        $client = $this->begin();
        $owner = $this->user();
        $listing = $this->storedListing($owner, title: 'Mon annonce');
        $other = $this->storedListing($this->user('other@example.test'), title: 'Annonce voisine');
        $client->loginUser($owner);
        [$foreign] = $this->imagesOf($other);

        $this->submit($client, $listing, ['removePhotos' => [(string) $foreign['id']]]);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $this->reload($other)->getImages());
        self::assertFileExists($this->photosFolder.'/'.$foreign['file']);
    }

    // ------------------------------------------------------------------ helpers

    private function begin(): KernelBrowser
    {
        $client = $this->start();
        $this->photosFolder = (string) static::getContainer()->getParameter('app.listing_photos_dir');
        $this->emptyPhotosFolder();

        return $client;
    }

    private function address(CarListing $listing): string
    {
        return '/compte/annonces/'.$listing->getId().'/modifier';
    }

    /**
     * A listing in the database in the given status, with real photo files (the first one is the main one).
     */
    private function storedListing(User $owner, ListingStatus $status = ListingStatus::DRAFT, int $photos = 1, string $title = 'Peugeot 208 Allure'): CarListing
    {
        $em = $this->currentEm();
        $owner = $em->getReference(User::class, $owner->getId());
        $listing = new CarListing($owner, $this->carModel(), $title, 32000, 2021, 45000, FuelType::PETROL, Transmission::MANUAL, BodyType::HATCHBACK, VehicleCondition::USED, 'Tunis');
        $listing->setDescription('Première main, entretien complet.')->setRegion('Tunis')->setColor('Rouge');
        $storage = new ListingPhotoStorage($this->photosFolder);
        for ($i = 0; $i < $photos; ++$i) {
            $listing->addImage(new ListingImage($storage->store($this->photo())));
        }

        $steps = match ($status) {
            ListingStatus::PENDING => [ListingStatus::PENDING],
            ListingStatus::PUBLISHED => [ListingStatus::PENDING, ListingStatus::PUBLISHED],
            ListingStatus::REJECTED => [ListingStatus::PENDING, ListingStatus::REJECTED],
            ListingStatus::SOLD => [ListingStatus::PENDING, ListingStatus::PUBLISHED, ListingStatus::SOLD],
            ListingStatus::SUSPENDED => [ListingStatus::PENDING, ListingStatus::PUBLISHED, ListingStatus::SUSPENDED],
            ListingStatus::EXPIRED => [ListingStatus::PENDING, ListingStatus::PUBLISHED, ListingStatus::EXPIRED],
            default => [],
        };
        foreach ($steps as $step) {
            $listing->changeStatus($step, null, ListingStatus::REJECTED === $step ? 'Photos trop sombres.' : null);
        }

        $em->persist($listing);
        $em->flush();

        return $listing;
    }

    /**
     * The ids and file names of the photos of a listing, main one first.
     *
     * @return list<array{id: int, file: string}>
     */
    private function imagesOf(CarListing $listing): array
    {
        $images = [];
        foreach ($this->reload($listing)->getImages() as $image) {
            $images[] = ['id' => (int) $image->getId(), 'file' => $image->getFilename()];
        }

        return $images;
    }

    /**
     * What the form of the listing holds when it is shown (the values a browser would send back as they are).
     *
     * @return array<string, mixed>
     */
    private function currentValues(KernelBrowser $client, CarListing $listing): array
    {
        $owner = $this->currentEm()->find(User::class, $listing->getOwner()->getId());
        $client->loginUser($owner);
        $crawler = $client->request('GET', $this->address($listing));

        return $this->formValues($crawler);
    }

    /**
     * @return array<string, mixed>
     */
    private function formValues(Crawler $crawler): array
    {
        $values = $crawler->filter('form.publish-form')->form()->getPhpValues()['listing'] ?? [];
        self::assertIsArray($values);

        return $values;
    }

    /**
     * Opens the form of the listing and sends it back like a browser would, with $changes replacing the values it
     * held and the given button pressed.
     *
     * @param array<string, mixed> $changes
     * @param list<UploadedFile>   $photos
     */
    private function submit(KernelBrowser $client, CarListing $listing, array $changes = [], string $button = 'saveDraft', array $photos = []): Crawler
    {
        $crawler = $client->request('GET', $this->address($listing));
        self::assertResponseIsSuccessful();
        $values = array_merge($this->formValues($crawler), $changes, [$button => '']);

        return $client->request('POST', $this->address($listing), ['listing' => $values], ['listing' => ['photos' => $photos]]);
    }

    private function photo(int $width = 320, int $height = 200): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, 0x2255CC);
        $path = $this->tempPath();
        imagepng($image, $path);

        return new UploadedFile($path, 'photo.png', 'image/png', null, true);
    }

    private function tempPath(): string
    {
        return (string) tempnam(sys_get_temp_dir(), 'autovision-upload-');
    }

    private function emptyPhotosFolder(): void
    {
        foreach (glob($this->photosFolder.'/*') ?: [] as $file) {
            @unlink($file);
        }
    }
}
