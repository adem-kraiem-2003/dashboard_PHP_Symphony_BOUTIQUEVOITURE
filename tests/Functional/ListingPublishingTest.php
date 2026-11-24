<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Catalog\ReferenceCatalogue;
use App\Entity\Brand;
use App\Entity\CarListing;
use App\Entity\CarModel;
use App\Entity\DealerProfile;
use App\Entity\ListingImage;
use App\Entity\User;
use App\Enum\BodyType;
use App\Enum\FuelType;
use App\Enum\ListingStatus;
use App\Enum\Transmission;
use App\Enum\VehicleCondition;
use App\Service\ListingPhotoStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Publishing a listing (form, photos, draft or review) and following it in "Mes annonces" (send, sold, delete).
 * Each test starts from an empty test database (changes are rolled back after every test).
 */
final class ListingPublishingTest extends WebTestCase
{
    private EntityManagerInterface $em;
    private string $photosFolder;
    private ?CarModel $model = null;

    protected function tearDown(): void
    {
        $this->emptyPhotosFolder();
        foreach (glob(sys_get_temp_dir().'/autovision-upload-*') ?: [] as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    // ------------------------------------------------------------------ the form

    public function testVisitorsAreSentToTheSignInPageEvenWhenTheyPost(): void
    {
        $client = $this->start();

        $client->request('POST', '/annonces/nouvelle');

        self::assertResponseRedirects('/connexion');
    }

    public function testFormOffersTheBrandsTheEnumerationsAndTheRegions(): void
    {
        $client = $this->start();
        $this->carModel();
        $client->loginUser($this->member());

        $crawler = $client->request('GET', '/annonces/nouvelle');

        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('input[name="listing[condition]"]'), 'New and used.');
        self::assertSame('used', $crawler->filter('input[name="listing[condition]"][checked]')->attr('value'));
        self::assertCount(9, $crawler->filter('select[name="listing[bodyType]"] option[value!=""]'));
        self::assertCount(6, $crawler->filter('select[name="listing[fuelType]"] option[value!=""]'));
        self::assertCount(2, $crawler->filter('select[name="listing[transmission]"] option[value!=""]'));
        self::assertCount(24, $crawler->filter('select[name="listing[region]"] option[value!=""]'));
        self::assertSame('Peugeot', $crawler->filter('select[name="listing[carModel]"] optgroup')->attr('label'));
        self::assertSame('peugeot', $crawler->filter('select[name="listing[carModel]"] option[data-brand]')->attr('data-brand'));
        self::assertCount(1, $crawler->filter('select[name="listing[brand]"] option[value="peugeot"]'));
        self::assertSame('Particulier', trim($crawler->filter('.field__static')->text()));
        self::assertCount(1, $crawler->filter('input[type="file"][multiple][name="listing[photos][]"]'));
    }

    public function testColourIsChosenWithSwatchesNotTypedAsAFreeWord(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());

        $crawler = $client->request('GET', '/annonces/nouvelle');

        $radios = $crawler->filter('.swatches input[type="radio"][name="listing[color]"]');
        self::assertCount(count(ReferenceCatalogue::COLORS) + 1, $radios, 'Every colour of the list, and "not stated".');
        self::assertCount(0, $crawler->filter('input[type="text"][name="listing[color]"]'));
        self::assertCount(1, $crawler->filter('.swatch--none input[value=""][checked]'), 'A new listing starts on "not stated".');
        self::assertSame('--swatch: #c8202f', $crawler->filter('.swatches input[value="Rouge"] + .swatch__label .swatch__dot')->attr('style'));
    }

    public function testAColourThatIsNotInTheListIsRefused(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());

        $this->publish($client, ['color' => 'Gris anthracite']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->em()->getRepository(CarListing::class)->count([]));
    }

    public function testEachColourOfTheListIsAccepted(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());

        foreach (array_keys(ReferenceCatalogue::COLORS) as $colour) {
            $this->publish($client, ['color' => $colour], 'saveDraft', []);
            self::assertResponseRedirects('/compte/annonces', null, $colour);
        }

        self::assertSame(count(ReferenceCatalogue::COLORS), $this->em()->getRepository(CarListing::class)->count([]));
    }

    public function testFormOffersOnlyActiveModels(): void
    {
        $client = $this->start();
        $this->carModel();
        $retired = new CarModel($this->model->getBrand(), '106');
        $retired->setIsActive(false);
        $this->em->persist($retired);
        $this->em->flush();
        $client->loginUser($this->member());

        $crawler = $client->request('GET', '/annonces/nouvelle');

        self::assertSame(['208'], $crawler->filter('select[name="listing[carModel]"] option[value!=""]')->each(static fn (Crawler $option): string => trim($option->text())));
    }

    public function testDealerPublishesAsADealerAndMemberPhoneIsPrefilled(): void
    {
        $client = $this->start();
        $dealer = new User('dealer@example.test', 'Nadia', 'Concession');
        $dealer->setPassword('not-used');
        $dealer->setPhone('+216 71 222 333');
        $profile = new DealerProfile($dealer, 'Garage El Amen', '+216 71 000 000', 'Tunis');
        $this->em->persist($dealer);
        $this->em->persist($profile);
        $this->em->flush();
        $client->loginUser($dealer);

        $crawler = $client->request('GET', '/annonces/nouvelle');

        self::assertSame('Concessionnaire', trim($crawler->filter('.field__static')->text()));
        self::assertSame('+216 71 222 333', $crawler->filter('input[name="listing[contactPhone]"]')->attr('value'));
    }

    // ------------------------------------------------------------------ publishing

    public function testMemberSavesADraftWithItsPhotos(): void
    {
        $client = $this->start();
        $member = $this->member();
        $client->loginUser($member);

        $this->publish($client, button: 'saveDraft', photos: [$this->photo(), $this->photo()]);

        self::assertResponseRedirects('/compte/annonces');
        $listing = $this->onlyListing();
        self::assertSame(ListingStatus::DRAFT, $listing->getStatus());
        self::assertSame('Peugeot 208 Allure 2021', $listing->getTitle());
        self::assertSame($member->getId(), $listing->getOwner()->getId());
        self::assertSame(32000, $listing->getPrice());
        self::assertSame('Tunis', $listing->getRegion());
        self::assertSame('Rouge', $listing->getColor());
        self::assertSame('+216 20 111 222', $listing->getContactPhone());
        self::assertCount(2, $listing->getImages());
        self::assertTrue($listing->getImages()->first()->isMain());
        self::assertCount(0, $listing->getModerationLogs(), 'A draft has no moderation history.');

        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'enregistrée en brouillon');
        self::assertSelectorTextContains('.item__status .status', 'Brouillon');
    }

    public function testMemberSendsTheListingForReview(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());

        $this->publish($client, button: 'send');

        self::assertResponseRedirects('/compte/annonces');
        $listing = $this->onlyListing();
        self::assertSame(ListingStatus::PENDING, $listing->getStatus());
        self::assertCount(1, $listing->getModerationLogs());
        self::assertSame(ListingStatus::PENDING, $listing->getModerationLogs()->first()->getNewStatus());
        self::assertNull($listing->getPublishedAt(), 'Only a moderator publishes.');

        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'envoyée pour vérification');
        self::assertSelectorTextContains('.item__status .status', 'En attente de modération');
    }

    public function testPublishedListingIsNotVisibleBeforeModeration(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());
        $this->publish($client, button: 'send');
        $listing = $this->onlyListing();

        $client->request('GET', '/annonces/'.$listing->getId().'-'.$listing->getSlug());

        self::assertResponseStatusCodeSame(404);
        self::assertStringNotContainsString('Peugeot 208 Allure 2021', (string) $client->request('GET', '/annonces')->html());
    }

    public function testOptionalFieldsAreStoredAsNullWhenLeftEmpty(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());

        $this->publish($client, ['color' => '', 'doors' => '', 'seats' => '', 'horsePower' => '', 'fiscalHorsePower' => '', 'engineDisplacement' => '', 'contactPhone' => '']);

        $listing = $this->onlyListing();
        self::assertNull($listing->getColor());
        self::assertNull($listing->getDoors());
        self::assertNull($listing->getSeats());
        self::assertNull($listing->getHorsePower());
        self::assertNull($listing->getFiscalHorsePower());
        self::assertNull($listing->getEngineDisplacement());
        self::assertNull($listing->getContactPhone());
    }

    public function testDealerListingIsMarkedAsADealerListing(): void
    {
        $client = $this->start();
        $dealer = new User('dealer@example.test', 'Nadia', 'Concession');
        $dealer->setPassword('not-used');
        $profile = new DealerProfile($dealer, 'Garage El Amen', '+216 71 000 000', 'Tunis');
        $this->em->persist($dealer);
        $this->em->persist($profile);
        $this->em->flush();
        $client->loginUser($dealer);

        $this->publish($client);

        self::assertSame('dealer', $this->onlyListing()->getSellerType()->value);
    }

    // ------------------------------------------------------------------ photos

    public function testPhotosAreStoredAsWebpUnderServerNamesAndShrunk(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());

        $this->publish($client, photos: [$this->photo(2400, 1200, 'Mon Selfie Du Garage.PNG')]);

        $filename = $this->onlyListing()->getMainImage()->getFilename();
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}\.webp$/', $filename);
        $info = getimagesize($this->photosFolder.'/'.$filename);
        self::assertSame('image/webp', $info['mime']);
        self::assertSame([1600, 800], [$info[0], $info[1]]);
    }

    public function testAListingWithoutPhotoIsRefusedWithAMessage(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());

        $this->publish($client, photos: []);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.dropzone ~ .field__errors', 'Ajoutez au moins une photo.');
        self::assertSame(0, $this->em()->getRepository(CarListing::class)->count([]));
    }

    public function testADraftCanBeSavedWithoutPhotoAndCompletedLater(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());

        $this->publish($client, button: 'saveDraft', photos: []);

        self::assertResponseRedirects('/compte/annonces');
        $listing = $this->onlyListing();
        self::assertSame(ListingStatus::DRAFT, $listing->getStatus());
        self::assertCount(0, $listing->getImages());
    }

    public function testMoreThanTenPhotosAreRefused(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());

        $this->publish($client, photos: array_map(fn (): UploadedFile => $this->photo(40, 30), range(1, 11)));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field__errors', '10 photos au maximum');
        self::assertSame(0, $this->em()->getRepository(CarListing::class)->count([]));
        self::assertSame([], glob($this->photosFolder.'/*') ?: [], 'Nothing is stored when the form is refused.');
    }

    public function testExactlyTenPhotosAreAccepted(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());

        $this->publish($client, photos: array_map(fn (): UploadedFile => $this->photo(40, 30), range(1, 10)));

        self::assertResponseRedirects('/compte/annonces');
        self::assertCount(10, $this->onlyListing()->getImages());
    }

    public function testAFileThatIsNotAnImageIsRefusedWhateverItsName(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());
        $path = $this->tempPath();
        file_put_contents($path, '<?php echo "hello";');

        $this->publish($client, photos: [new UploadedFile($path, 'photo.png', 'image/png', null, true)]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('.dropzone ~ .field__errors');
        self::assertSame(0, $this->em()->getRepository(CarListing::class)->count([]));
        self::assertSame([], glob($this->photosFolder.'/*') ?: []);
    }

    public function testAPhotoOver5MegabytesIsRefused(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());
        $path = $this->tempPath();
        // A valid PNG followed by padding: the file is an image, only too heavy.
        file_put_contents($path, (string) file_get_contents($this->photo()->getPathname()).str_repeat("\0", 6 * 1024 * 1024));

        $this->publish($client, photos: [new UploadedFile($path, 'heavy.png', 'image/png', null, true)]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.dropzone ~ .field__errors', 'trop volumineux');
        self::assertSame(0, $this->em()->getRepository(CarListing::class)->count([]));
    }

    public function testAnUnsupportedImageTypeIsRefused(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());
        $path = $this->tempPath();
        imagegif(imagecreatetruecolor(20, 20), $path);

        $this->publish($client, photos: [new UploadedFile($path, 'animation.gif', 'image/gif', null, true)]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('.dropzone ~ .field__errors');
    }

    // ------------------------------------------------------------------ refused values

    public function testEmptyFieldsAreShownBackWithMessagesNotAnErrorPage(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());

        $this->publish($client, [
            'carModel' => '', 'year' => '', 'bodyType' => '', 'fuelType' => '', 'transmission' => '', 'mileage' => '',
            'price' => '', 'region' => '', 'city' => '', 'title' => '', 'description' => '',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertGreaterThanOrEqual(10, $client->getCrawler()->filter('.field--invalid')->count());
        self::assertSelectorTextContains('main', 'Choisissez le modèle du véhicule.');
        self::assertSame(0, $this->em()->getRepository(CarListing::class)->count([]));
    }

    public function testInvalidNumbersAreRefused(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());

        $this->publish($client, ['price' => '0', 'mileage' => '-5', 'doors' => '9', 'fiscalHorsePower' => '500']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Le prix doit être supérieur à 0.');
        self::assertSelectorTextContains('main', 'Le kilométrage ne peut pas être négatif.');
        self::assertSame(0, $this->em()->getRepository(CarListing::class)->count([]));
    }

    public function testYearOutsideTheListIsRefused(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());

        $this->publish($client, ['year' => '1800']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->em()->getRepository(CarListing::class)->count([]));
    }

    public function testUnknownRegionAndUnknownEnumValuesAreRefused(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());

        $this->publish($client, ['region' => 'Atlantide', 'fuelType' => 'steam']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->em()->getRepository(CarListing::class)->count([]));
    }

    public function testAModelThatDoesNotExistOrWasRetiredIsRefused(): void
    {
        $client = $this->start();
        $this->carModel();
        $this->model->setIsActive(false);
        $this->em->flush();
        $client->loginUser($this->member());

        $this->publish($client);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->em()->getRepository(CarListing::class)->count([]));
    }

    public function testTooShortTitleAndBadPhoneAreRefused(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());

        $this->publish($client, ['title' => 'Auto', 'contactPhone' => 'appelez-moi']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Numéro de téléphone invalide.');
    }

    public function testValuesAreKeptWhenTheFormComesBackWithErrors(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());

        $crawler = $this->publish($client, ['price' => '0', 'title' => 'Ma super annonce', 'region' => 'Sfax']);

        self::assertSame('Ma super annonce', $crawler->filter('input[name="listing[title]"]')->attr('value'));
        self::assertSame('Sfax', $crawler->filter('select[name="listing[region]"] option[selected]')->attr('value'));
        self::assertNotEmpty($crawler->filter('select[name="listing[carModel]"] option[selected]')->count());
    }

    public function testFormWithoutItsSecurityTokenIsRefused(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());

        $this->publish($client, ['_token' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->em()->getRepository(CarListing::class)->count([]));
    }

    // ------------------------------------------------------------------ "Mes annonces"

    public function testMyListingsShowOnlyTheMembersOwnListingsNewestFirst(): void
    {
        $client = $this->start();
        $member = $this->member();
        $this->listing($member, 'Première annonce');
        $this->listing($member, 'Deuxième annonce');
        $this->listing($this->member('other@example.test'), 'Annonce d\'un autre');
        $client->loginUser($member);

        $crawler = $client->request('GET', '/compte/annonces');

        self::assertResponseIsSuccessful();
        self::assertSame(['Deuxième annonce', 'Première annonce'], $crawler->filter('.item__title')->each(static fn (Crawler $title): string => trim($title->text())));
    }

    public function testMyListingsCanBeFilteredByStatus(): void
    {
        $client = $this->start();
        $member = $this->member();
        $this->listing($member, 'Un brouillon');
        $this->listing($member, 'Une annonce en attente', ListingStatus::PENDING);
        $this->listing($member, 'Une annonce publiée', ListingStatus::PUBLISHED);
        $client->loginUser($member);

        $crawler = $client->request('GET', '/compte/annonces?status=pending');
        self::assertSame(['Une annonce en attente'], $crawler->filter('.item__title')->each(static fn (Crawler $title): string => trim($title->text())));
        self::assertSame('true', $crawler->filter('.chip.is-current')->attr('aria-current'));
        self::assertSame('En attente de modération', trim($crawler->filter('.chip.is-current')->text()));

        $crawler = $client->request('GET', '/compte/annonces?status=nimporte-quoi');
        self::assertCount(3, $crawler->filter('.item'), 'An unknown status shows everything.');
        self::assertCount(6, $crawler->filter('.chip'), 'All, then the five statuses a member can filter on.');
    }

    public function testMyListingsExplainWhenThereIsNothing(): void
    {
        $client = $this->start();
        $member = $this->member();
        $this->listing($member, 'Un brouillon');
        $client->loginUser($member);

        $client->request('GET', '/compte/annonces?status=sold');
        self::assertSelectorTextContains('.empty-state', 'Aucune annonce avec ce statut');

        $newcomer = $this->member('newcomer@example.test');
        $client->loginUser($newcomer);
        $client->request('GET', '/compte/annonces');
        self::assertSelectorTextContains('.empty-state', 'Vous n\'avez pas encore d\'annonce');
    }

    public function testEachStatusOffersItsOwnActions(): void
    {
        $client = $this->start();
        $member = $this->member();
        $draft = $this->listing($member, 'Brouillon', ListingStatus::DRAFT);
        $pending = $this->listing($member, 'En attente', ListingStatus::PENDING);
        $published = $this->listing($member, 'Publiée', ListingStatus::PUBLISHED);
        $rejected = $this->listing($member, 'Refusée', ListingStatus::REJECTED);
        $sold = $this->listing($member, 'Vendue', ListingStatus::SOLD);
        $client->loginUser($member);

        $crawler = $client->request('GET', '/compte/annonces');

        $forms = static fn (int $id): array => $crawler->filter('form[action^="/compte/annonces/'.$id.'/"]')->each(static fn (Crawler $form): string => basename((string) $form->attr('action')));
        self::assertSame(['envoyer', 'supprimer'], $forms($draft->getId()));
        self::assertSame([], $forms($pending->getId()));
        self::assertSame(['vendue'], $forms($published->getId()));
        self::assertSame(['envoyer'], $forms($rejected->getId()));
        self::assertSame([], $forms($sold->getId()));
        self::assertCount(1, $crawler->filter('a[href="/annonces/'.$published->getId().'-'.$published->getSlug().'"]'), 'Only a published listing has a public page.');
    }

    public function testRefusedListingShowsTheModeratorsMessage(): void
    {
        $client = $this->start();
        $member = $this->member();
        $this->listing($member, 'Refusée', ListingStatus::REJECTED);
        $client->loginUser($member);

        $client->request('GET', '/compte/annonces');

        self::assertSelectorTextContains('.item__note', 'Photos trop sombres.');
    }

    // ------------------------------------------------------------------ actions on a listing

    public function testDraftIsSentForReview(): void
    {
        $client = $this->start();
        $member = $this->member();
        $draft = $this->listing($member, 'Brouillon');
        $client->loginUser($member);

        $this->press($client, 'envoyer', $draft);

        self::assertResponseRedirects('/compte/annonces');
        self::assertSame(ListingStatus::PENDING, $this->reload($draft)->getStatus());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'envoyée pour vérification');
    }

    public function testRefusedListingIsSentAgainAndTheHistoryKeepsBothSteps(): void
    {
        $client = $this->start();
        $member = $this->member();
        $rejected = $this->listing($member, 'Refusée', ListingStatus::REJECTED);
        $client->loginUser($member);

        $this->press($client, 'envoyer', $rejected);

        $listing = $this->reload($rejected);
        self::assertSame(ListingStatus::PENDING, $listing->getStatus());
        $steps = [];
        foreach ($listing->getModerationLogs() as $log) {
            $steps[] = $log->getNewStatus();
        }
        self::assertSame([ListingStatus::PENDING, ListingStatus::REJECTED, ListingStatus::PENDING], $steps);
    }

    public function testPublishedListingIsMarkedSold(): void
    {
        $client = $this->start();
        $member = $this->member();
        $published = $this->listing($member, 'Publiée', ListingStatus::PUBLISHED);
        $client->loginUser($member);

        $this->press($client, 'vendue', $published);

        $listing = $this->reload($published);
        self::assertSame(ListingStatus::SOLD, $listing->getStatus());
        self::assertNotNull($listing->getSoldAt());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'marquée comme vendue');
    }

    public function testDraftIsDeletedWithItsPhotos(): void
    {
        $client = $this->start();
        $member = $this->member();
        $draft = $this->listing($member, 'Brouillon');
        $filename = $draft->getMainImage()->getFilename();
        self::assertFileExists($this->photosFolder.'/'.$filename);
        $client->loginUser($member);

        $this->press($client, 'supprimer', $draft);

        self::assertResponseRedirects('/compte/annonces');
        self::assertNull($this->em()->find(CarListing::class, $draft->getId()));
        self::assertFileDoesNotExist($this->photosFolder.'/'.$filename);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'brouillon est supprimé');
    }

    public function testAListingThatWasSentCannotBeDeletedNorSoldNorSentAgain(): void
    {
        $client = $this->start();
        $member = $this->member();
        $pending = $this->listing($member, 'En attente', ListingStatus::PENDING);
        $draft = $this->listing($member, 'Brouillon');
        $client->loginUser($member);
        $token = $this->token($client);

        foreach (['supprimer', 'vendue', 'envoyer'] as $action) {
            $client->request('POST', '/compte/annonces/'.$pending->getId().'/'.$action, ['_token' => $token]);
            self::assertResponseRedirects('/compte/annonces', null, $action);
            $client->followRedirect();
            self::assertSelectorTextContains('.flash--error', 'pas possible', $action);
        }

        self::assertSame(ListingStatus::PENDING, $this->reload($pending)->getStatus());
        self::assertNotNull($this->em()->find(CarListing::class, $pending->getId()));

        // A draft cannot be marked sold either.
        $client->request('POST', '/compte/annonces/'.$draft->getId().'/vendue', ['_token' => $token]);
        self::assertSame(ListingStatus::DRAFT, $this->reload($draft)->getStatus());
    }

    public function testDraftWithoutPhotoCannotBeSent(): void
    {
        $client = $this->start();
        $member = $this->member();
        $draft = $this->listing($member, 'Sans photo');
        $draft->removeImage($draft->getMainImage());
        $this->em->flush();
        $client->loginUser($member);

        $client->request('POST', '/compte/annonces/'.$draft->getId().'/envoyer', ['_token' => $this->token($client)]);
        $client->followRedirect();

        self::assertSelectorTextContains('.flash--error', 'au moins une photo');
        self::assertSame(ListingStatus::DRAFT, $this->reload($draft)->getStatus());
    }

    public function testNobodyActsOnSomebodyElsesListing(): void
    {
        $client = $this->start();
        $owner = $this->member();
        $draft = $this->listing($owner, 'Brouillon');
        $published = $this->listing($owner, 'Publiée', ListingStatus::PUBLISHED);
        $intruder = $this->member('intruder@example.test');
        $client->loginUser($intruder);
        $token = $this->token($client);

        foreach ([[$draft, 'envoyer'], [$draft, 'supprimer'], [$published, 'vendue']] as [$listing, $action]) {
            $client->request('POST', '/compte/annonces/'.$listing->getId().'/'.$action, ['_token' => $token]);
            self::assertResponseStatusCodeSame(403, $action);
        }

        self::assertSame(ListingStatus::DRAFT, $this->reload($draft)->getStatus());
        self::assertSame(ListingStatus::PUBLISHED, $this->reload($published)->getStatus());
        self::assertFileExists($this->photosFolder.'/'.$draft->getMainImage()->getFilename());
    }

    public function testActionsNeedTheSecurityTokenAndAPostRequest(): void
    {
        $client = $this->start();
        $member = $this->member();
        $draft = $this->listing($member, 'Brouillon');
        $client->loginUser($member);

        $client->request('POST', '/compte/annonces/'.$draft->getId().'/supprimer');
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', '/compte/annonces/'.$draft->getId().'/supprimer', ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/compte/annonces/'.$draft->getId().'/supprimer');
        self::assertResponseStatusCodeSame(405);

        self::assertNotNull($this->em()->find(CarListing::class, $draft->getId()));
    }

    public function testUnknownListingIsNotFound(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());

        $client->request('POST', '/compte/annonces/999999/supprimer', ['_token' => $this->token($client)]);

        self::assertResponseStatusCodeSame(404);
    }

    public function testVisitorsAreSentToSignInWhenTheyPressAnActionButton(): void
    {
        $client = $this->start();

        foreach (['envoyer', 'vendue', 'supprimer'] as $action) {
            $client->request('POST', '/compte/annonces/1/'.$action);
            self::assertResponseRedirects('/connexion', null, $action);
        }
    }

    // ------------------------------------------------------------------ helpers

    private function start(): KernelBrowser
    {
        $client = static::createClient();
        // Stateless CSRF tokens are checked against the page that sent the form.
        $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->photosFolder = (string) static::getContainer()->getParameter('app.listing_photos_dir');
        $this->emptyPhotosFolder();

        return $client;
    }

    /**
     * A fresh entity manager after a request: the one of the test and the one of the application are different.
     */
    private function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em;
    }

    private function reload(CarListing $listing): CarListing
    {
        $reloaded = $this->em()->find(CarListing::class, $listing->getId());
        self::assertInstanceOf(CarListing::class, $reloaded);

        return $reloaded;
    }

    private function onlyListing(): CarListing
    {
        $listings = $this->em()->getRepository(CarListing::class)->findAll();
        self::assertCount(1, $listings, 'Exactly one listing was saved.');

        return $listings[0];
    }

    private function member(string $email = 'sami@example.test'): User
    {
        $user = new User($email, 'Sami', 'Vendeur');
        $user->setPassword('not-used-in-these-tests');
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    private function carModel(): CarModel
    {
        if (null === $this->model) {
            $brand = new Brand('Peugeot');
            $this->model = new CarModel($brand, '208');
            $this->em->persist($brand);
            $this->em->persist($this->model);
            $this->em->flush();
        }

        return $this->model;
    }

    /**
     * A listing saved in the database, with one real photo, brought to the given status like a moderator would.
     */
    private function listing(User $owner, string $title, ListingStatus $status = ListingStatus::DRAFT): CarListing
    {
        $listing = new CarListing($owner, $this->carModel(), $title, 32000, 2021, 45000, FuelType::PETROL, Transmission::MANUAL, BodyType::HATCHBACK, VehicleCondition::USED, 'Tunis');
        $listing->setDescription('Première main.');
        $listing->addImage(new ListingImage((new ListingPhotoStorage($this->photosFolder))->store($this->photo())));

        $path = match ($status) {
            ListingStatus::PENDING => [ListingStatus::PENDING],
            ListingStatus::PUBLISHED => [ListingStatus::PENDING, ListingStatus::PUBLISHED],
            ListingStatus::REJECTED => [ListingStatus::PENDING, ListingStatus::REJECTED],
            ListingStatus::SOLD => [ListingStatus::PENDING, ListingStatus::PUBLISHED, ListingStatus::SOLD],
            default => [],
        };
        foreach ($path as $step) {
            $listing->changeStatus($step, null, ListingStatus::REJECTED === $step ? 'Photos trop sombres.' : null);
        }

        $this->em->persist($listing);
        $this->em->flush();

        return $listing;
    }

    /**
     * Fills the publish form like a browser would and posts it. $changes replace the default values.
     *
     * @param array<string, string>      $changes
     * @param list<UploadedFile>|null $photos  null: one photo
     */
    private function publish(KernelBrowser $client, array $changes = [], string $button = 'send', ?array $photos = null): Crawler
    {
        $model = $this->carModel();
        $crawler = $client->request('GET', '/annonces/nouvelle');
        $token = $crawler->filter('input[name="listing[_token]"]')->attr('value');

        $values = array_merge([
            'carModel' => (string) $model->getId(),
            'year' => '2021',
            'condition' => 'used',
            'bodyType' => 'hatchback',
            'fuelType' => 'petrol',
            'transmission' => 'manual',
            'mileage' => '45000',
            'color' => 'Rouge',
            'price' => '32000',
            'region' => 'Tunis',
            'city' => 'La Marsa',
            'title' => 'Peugeot 208 Allure 2021',
            'description' => 'Première main, entretien complet.',
            'contactPhone' => '+216 20 111 222',
            '_token' => $token,
            $button => '',
        ], $changes);

        return $client->request('POST', '/annonces/nouvelle', ['listing' => $values], ['listing' => ['photos' => $photos ?? [$this->photo()]]]);
    }

    /**
     * Presses the button of an action of "Mes annonces" (the form carries its own security token).
     */
    private function press(KernelBrowser $client, string $action, CarListing $listing): void
    {
        $crawler = $client->request('GET', '/compte/annonces');
        $client->submit($crawler->filter('form[action="/compte/annonces/'.$listing->getId().'/'.$action.'"]')->form());
    }

    /**
     * A valid security token (the same one serves every form of the site).
     */
    private function token(KernelBrowser $client): string
    {
        return (string) $client->request('GET', '/annonces/nouvelle')->filter('input[name="listing[_token]"]')->attr('value');
    }

    private function photo(int $width = 320, int $height = 200, string $clientName = 'photo.png'): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, 0x2255CC);
        $path = $this->tempPath();
        imagepng($image, $path);

        return new UploadedFile($path, $clientName, 'image/png', null, true);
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
