<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Enum\BodyType;
use App\Service\HeroMedia;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The homepage renders whether or not the (uncommitted) hero media exist. Its listings, read from the
 * database, are tested in ListingPagesTest.
 */
final class HomeControllerTest extends WebTestCase
{
    public function testHomepageIsServedInFrench(): void
    {
        $crawler = $this->home();

        self::assertResponseIsSuccessful();
        self::assertSame('fr', $crawler->filter('html')->attr('lang'));
        self::assertPageTitleContains('AUTOVISION');
        self::assertSelectorTextSame('h1', 'Trouvez votre prochaine voiture.');
    }

    public function testHeroDescribesTheFrameSequenceActuallyPresent(): void
    {
        $crawler = $this->home();
        $media = static::getContainer()->get(HeroMedia::class);
        $hero = $crawler->filter('[data-hero]');

        if ($media->hasFrames()) {
            self::assertSame((string) $media->frameCount(), $hero->attr('data-frame-count'));
            self::assertStringContainsString('{n}', (string) $hero->attr('data-frame-url'));
            self::assertCount(1, $hero->filter('canvas[data-hero-canvas]'));
        } else {
            self::assertNull($hero->attr('data-frame-count'));
            self::assertStringContainsString('is-static', (string) $hero->attr('class'));
        }
    }

    public function testKineticWordsAreHiddenFromAssistiveTechnology(): void
    {
        $words = $this->home()->filter('.hero__words');

        self::assertSame('true', $words->attr('aria-hidden'));
        self::assertCount(3, $words->filter('[data-hero-word]'));
    }

    public function testHeroOpensWithItsHeadlineAndItsSearchNotWithAScrollHint(): void
    {
        $hero = $this->home()->filter('[data-hero]');

        // The headline and the search are part of the page from its first image (the film only moves them aside).
        self::assertCount(1, $hero->filter('h1.hero__title'));
        self::assertCount(1, $hero->filter('[data-hero-search]'));
        // No "scroll to explore" hint, and the step markers carry their label only (no "01", "02"...).
        self::assertCount(0, $hero->filter('.hero__hint'));
        self::assertCount(0, $hero->filter('.hero__step-number'));
        self::assertCount(5, $hero->filter('.hero__step .hero__step-label'));
        self::assertStringNotContainsString('Faites défiler', $hero->text());
    }

    public function testHomepageKeepsFewSmallHeadingsAboveItsSections(): void
    {
        $crawler = $this->home();

        // The small uppercase line above a heading: the opening card and the commitment, not every section.
        self::assertLessThanOrEqual(2, $crawler->filter('.eyebrow, .hero__eyebrow')->count());
        self::assertCount(0, $crawler->filter('#annonces .eyebrow, #vendre .eyebrow, #concessionnaires .eyebrow'));
    }

    public function testSearchIsAPlainFormToTheCatalogue(): void
    {
        $form = $this->home()->filter('form[role="search"]');

        self::assertCount(1, $form);
        self::assertSame('/annonces', $form->attr('action'));
        self::assertSame('get', $form->attr('method'));
        self::assertNull($form->attr('data-soon'));
        self::assertCount(1, $form->filter('select[name="brand"]'));
        self::assertCount(1, $form->filter('select[name="model"]'));
        self::assertCount(1, $form->filter('select[name="max_price"]'));
    }

    public function testEveryBodyTypeHasATileLeadingToTheCatalogue(): void
    {
        $tiles = $this->home()->filter('a.type-tile');

        self::assertCount(\count(BodyType::cases()), $tiles);

        $labels = $tiles->each(static fn (Crawler $tile): string => $tile->text());
        self::assertContains('Berline', $labels);
        self::assertContains('Utilitaire', $labels);
        self::assertSame('/annonces?body=sedan', $tiles->first()->attr('href'));
    }

    /**
     * Every internal link of the page must lead somewhere: an anchor of the page itself, or an address
     * that answers. A feature that does not exist yet is a button or a form with data-soon.
     */
    public function testPageHasNoDeadLinks(): void
    {
        $crawler = $this->home();
        $client = static::getClient();
        $ids = $crawler->filter('[id]')->each(static fn (Crawler $node): string => (string) $node->attr('id'));
        $addresses = [];

        foreach ($crawler->filter('a[href]') as $link) {
            $href = (string) $link->getAttribute('href');
            if (str_starts_with($href, '#')) {
                self::assertContains(substr($href, 1), $ids, \sprintf('Anchor "%s" has no target.', $href));
            } else {
                $addresses[$href] = true;
            }
        }

        self::assertNotEmpty($addresses);
        foreach (array_keys($addresses) as $address) {
            $client->request('GET', $address);
            // A redirect is fine (the account page sends visitors who are not signed in to the sign-in page);
            // an error page is a dead link.
            self::assertLessThan(400, $client->getResponse()->getStatusCode(), \sprintf('Link "%s" is a dead link.', $address));
        }
    }

    public function testUnbuiltFeaturesAreButtonsOrFormsNeverLinks(): void
    {
        $crawler = $this->home();

        self::assertGreaterThan(0, $crawler->filter('[data-soon]')->count());
        self::assertCount(0, $crawler->filter('a[data-soon]'));
    }

    public function testHomepageLoadsItsOwnScriptEntryPoint(): void
    {
        $this->home();

        $html = (string) static::getClient()->getResponse()->getContent();
        self::assertStringContainsString('<script type="importmap"', $html);
        self::assertMatchesRegularExpression('/import \'home\'|"home"/', $html);
    }

    private function home(): Crawler
    {
        $client = static::createClient();

        return $client->request('GET', '/');
    }
}
