<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Environment;

/**
 * The three error pages: 404, 403 and the one used for every other error.
 * Each template is rendered directly, so the test stays simple.
 */
final class ErrorTemplateTest extends KernelTestCase
{
    public function testNotFoundPage(): void
    {
        $html = $this->render('error404', 404);

        self::assertStringContainsString('Page introuvable', $html);
        self::assertStringContainsString('Erreur 404', $html);
        self::assertStringContainsString("Retour à l'accueil", $html);
    }

    public function testForbiddenPage(): void
    {
        $html = $this->render('error403', 403);

        self::assertStringContainsString('Accès refusé', $html);
        self::assertStringContainsString('Erreur 403', $html);
    }

    public function testOtherErrorsUseTheGenericPageWithTheirOwnCode(): void
    {
        $html = $this->render('error', 500);

        self::assertStringContainsString('Une erreur est survenue', $html);
        self::assertStringContainsString('Erreur 500', $html);
    }

    public function testSearchEnginesAreAskedNotToIndexErrorPages(): void
    {
        self::assertStringContainsString('<meta name="robots" content="noindex">', $this->render('error404', 404));
    }

    public function testExceptionDetailsNeverReachTheVisitor(): void
    {
        $html = $this->render('error', 500, new \RuntimeException('SQLSTATE[HY000] secret-table-name /var/www/app/src/Secret.php'));

        self::assertStringNotContainsString('SQLSTATE', $html);
        self::assertStringNotContainsString('secret-table-name', $html);
        self::assertStringNotContainsString('/var/www', $html);
    }

    public function testSymfonyUsesOurTemplatesAndNotItsOwn(): void
    {
        self::bootKernel();
        $loader = static::getContainer()->get(Environment::class)->getLoader();

        foreach (['error404', 'error403', 'error'] as $name) {
            $path = $loader->getSourceContext('@Twig/Exception/'.$name.'.html.twig')->getPath();

            self::assertStringContainsString('templates', $path);
            self::assertStringNotContainsString('vendor', $path);
        }
    }

    private function render(string $template, int $status, ?\Throwable $exception = null): string
    {
        self::bootKernel();
        $container = static::getContainer();
        // The page layout reads the current request (language, links).
        $container->get(RequestStack::class)->push(Request::create('/'));

        $html = $container->get(Environment::class)->render('@Twig/Exception/'.$template.'.html.twig', [
            'status_code' => $status,
            'status_text' => 'Error',
            'exception' => $exception ?? new \RuntimeException('detail'),
        ]);

        // Twig writes an apostrophe as &#039;: decode it so the texts can be searched as written.
        return html_entity_decode($html, ENT_QUOTES);
    }
}
