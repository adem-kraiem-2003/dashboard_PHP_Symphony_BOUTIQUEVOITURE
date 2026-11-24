<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\DealerProfile;
use App\Entity\User;
use App\Service\ListingPhotoStorage;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The logo of a dealer: sent with the profile form, shown on the public pages, replaced or removed.
 * Each test starts from an empty test database and an empty logos folder.
 */
final class DealerLogoTest extends FunctionalTestCase
{
    private string $logosFolder;

    protected function tearDown(): void
    {
        $this->emptyLogosFolder();
        foreach (glob(sys_get_temp_dir().'/autovision-logo-*') ?: [] as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    public function testADealerSendsALogoThatIsShrunkAndShownOnTheirPublicPages(): void
    {
        $client = $this->begin();
        $dealer = $this->dealer();
        $client->loginUser($dealer);

        $this->saveProfile($client, logo: $this->png(1200, 800));

        self::assertResponseRedirects('/compte/pro');
        $filename = $this->logoOf($dealer);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}\.webp$/', (string) $filename);
        $info = getimagesize($this->logosFolder.'/'.$filename);
        self::assertSame('image/webp', $info['mime']);
        self::assertSame([400, 267], [$info[0], $info[1]], 'A logo is kept at 400 px at most.');

        $crawler = $client->request('GET', '/concessionnaires');
        self::assertCount(1, $crawler->filter('.dealer-card__logo--image img[src$="/uploads/logos/'.$filename.'"]'));
        $crawler = $client->request('GET', '/concessionnaires/garage-el-amen');
        self::assertCount(1, $crawler->filter('.dealer-hero__logo--image img[src$="/uploads/logos/'.$filename.'"]'));
    }

    public function testWithoutALogoTheInitialOfTheCompanyIsShown(): void
    {
        $client = $this->begin();
        $this->dealer();

        $crawler = $client->request('GET', '/concessionnaires/garage-el-amen');

        self::assertCount(0, $crawler->filter('.dealer-hero__logo--image'));
        self::assertSame('G', trim($crawler->filter('.dealer-hero__logo')->text()));
    }

    public function testTheLogoCanBeSentWhenTheSpaceIsCreated(): void
    {
        $client = $this->begin();
        $client->loginUser($this->user('member@example.test'));

        $crawler = $client->request('GET', '/compte/pro/creer');
        $form = $crawler->selectButton('Créer mon espace pro')->form([
            'dealer_profile[companyName]' => 'Garage Neuf',
            'dealer_profile[phone]' => '+216 71 123 456',
            'dealer_profile[city]' => 'Tunis',
        ]);
        $form['dealer_profile[logo]']->upload($this->png(200, 200));
        $client->submit($form);

        self::assertResponseRedirects('/compte/pro');
        $profile = $this->em()->getRepository(DealerProfile::class)->findOneBy(['companyName' => 'Garage Neuf']);
        self::assertNotNull($profile?->getLogoFilename());
        self::assertFileExists($this->logosFolder.'/'.$profile->getLogoFilename());
    }

    public function testTheProfileFormShowsTheCurrentLogoOnlyWhenThereIsOne(): void
    {
        $client = $this->begin();
        $withoutLogo = $this->dealer('plain@example.test', 'Garage Simple');
        $client->loginUser($withoutLogo);
        $crawler = $client->request('GET', '/compte/pro/profil');
        self::assertCount(0, $crawler->filter('.logo-current'));
        self::assertCount(0, $crawler->filter('input[name="dealer_profile[removeLogo]"]'));
        self::assertCount(1, $crawler->filter('input[type="file"][name="dealer_profile[logo]"]'));

        $withLogo = $this->dealerWithLogo('logo@example.test', 'Garage Logo');
        $client->loginUser($withLogo);
        $crawler = $client->request('GET', '/compte/pro/profil');
        self::assertCount(1, $crawler->filter('.logo-current img'));
        self::assertCount(1, $crawler->filter('input[type="checkbox"][name="dealer_profile[removeLogo]"]'));
    }

    public function testSavingWithoutANewFileKeepsTheLogo(): void
    {
        $client = $this->begin();
        $dealer = $this->dealerWithLogo();
        $before = $this->logoOf($dealer);
        $client->loginUser($dealer);

        $this->saveProfile($client, ['dealer_profile[city]' => 'Sfax']);

        self::assertResponseRedirects('/compte/pro');
        self::assertSame($before, $this->logoOf($dealer));
        self::assertFileExists($this->logosFolder.'/'.$before);
    }

    public function testANewLogoReplacesTheOldOneAndTheOldFileIsDeleted(): void
    {
        $client = $this->begin();
        $dealer = $this->dealerWithLogo();
        $before = $this->logoOf($dealer);
        $client->loginUser($dealer);

        $this->saveProfile($client, logo: $this->png(300, 300));

        self::assertResponseRedirects('/compte/pro');
        $after = $this->logoOf($dealer);
        self::assertNotSame($before, $after);
        self::assertFileDoesNotExist($this->logosFolder.'/'.$before);
        self::assertFileExists($this->logosFolder.'/'.$after);
        self::assertCount(1, glob($this->logosFolder.'/*'), 'Nothing is left behind on the disk.');
    }

    public function testTheLogoCanBeRemoved(): void
    {
        $client = $this->begin();
        $dealer = $this->dealerWithLogo();
        $before = $this->logoOf($dealer);
        $client->loginUser($dealer);

        $this->saveProfile($client, remove: true);

        self::assertResponseRedirects('/compte/pro');
        self::assertNull($this->logoOf($dealer));
        self::assertFileDoesNotExist($this->logosFolder.'/'.$before);
        $crawler = $client->request('GET', '/concessionnaires/garage-el-amen');
        self::assertCount(0, $crawler->filter('.dealer-hero__logo--image'));
    }

    public function testAFileThatIsNotAnImageIsRefusedAndTheLogoStays(): void
    {
        $client = $this->begin();
        $dealer = $this->dealerWithLogo();
        $before = $this->logoOf($dealer);
        $client->loginUser($dealer);
        $path = $this->tempPath();
        file_put_contents($path, '<?php echo "not a logo";');

        $this->saveProfile($client, ['dealer_profile[city]' => 'Sfax'], logo: $path);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($before, $this->logoOf($dealer));
        self::assertSame('Tunis', $this->em()->getRepository(DealerProfile::class)->find($dealer->getDealerProfile()->getId())->getCity());
        self::assertCount(1, glob($this->logosFolder.'/*'));
    }

    public function testALogoOverTwoMegabytesIsRefused(): void
    {
        $client = $this->begin();
        $dealer = $this->dealer();
        $client->loginUser($dealer);
        $path = $this->png(100, 100);
        file_put_contents($path, (string) file_get_contents($path).str_repeat("\0", 3 * 1024 * 1024));

        $crawler = $this->saveProfile($client, logo: $path);

        self::assertResponseStatusCodeSame(422);
        self::assertGreaterThan(0, $crawler->filter('.field__errors')->count());
        self::assertNull($this->logoOf($dealer));
        self::assertSame([], glob($this->logosFolder.'/*') ?: []);
    }

    public function testAGifIsRefused(): void
    {
        $client = $this->begin();
        $dealer = $this->dealer();
        $client->loginUser($dealer);
        $path = $this->tempPath();
        $image = imagecreatetruecolor(40, 40);
        imagegif($image, $path);

        $this->saveProfile($client, logo: $path);

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->logoOf($dealer));
    }

    // ------------------------------------------------------------------ helpers

    private function begin(): KernelBrowser
    {
        $client = $this->start();
        $this->logosFolder = (string) static::getContainer()->getParameter('app.dealer_logos_dir');
        $this->emptyLogosFolder();

        return $client;
    }

    /**
     * A dealer whose profile already has a logo (a real file in the logos folder).
     */
    private function dealerWithLogo(string $email = 'dealer@example.test', string $company = 'Garage El Amen'): User
    {
        $dealer = $this->dealer($email, $company);
        $filename = (new ListingPhotoStorage($this->logosFolder, 400))->store(new \Symfony\Component\HttpFoundation\File\UploadedFile($this->png(120, 120), 'logo.png', 'image/png', null, true));
        $this->change($dealer->getDealerProfile(), static fn (DealerProfile $profile) => $profile->setLogoFilename($filename));

        return $dealer;
    }

    private function logoOf(User $dealer): ?string
    {
        return $this->em()->getRepository(DealerProfile::class)->find($dealer->getDealerProfile()->getId())?->getLogoFilename();
    }

    /**
     * Opens the profile form and sends it back, with the given changes, a logo file and the "remove" box.
     *
     * @param array<string, string> $changes
     */
    private function saveProfile(KernelBrowser $client, array $changes = [], ?string $logo = null, bool $remove = false): Crawler
    {
        $crawler = $client->request('GET', '/compte/pro/profil');
        $form = $crawler->selectButton('Enregistrer')->form($changes);
        if (null !== $logo) {
            $form['dealer_profile[logo]']->upload($logo);
        }
        if ($remove) {
            $form['dealer_profile[removeLogo]']->tick();
        }

        return $client->submit($form);
    }

    /**
     * A PNG file in the temporary folder; returns its path.
     */
    private function png(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, 0x2255CC);
        $path = $this->tempPath();
        imagepng($image, $path);

        return $path;
    }

    private function tempPath(): string
    {
        return (string) tempnam(sys_get_temp_dir(), 'autovision-logo-');
    }

    private function emptyLogosFolder(): void
    {
        foreach (glob($this->logosFolder.'/*') ?: [] as $file) {
            @unlink($file);
        }
    }
}
