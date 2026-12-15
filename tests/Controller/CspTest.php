<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\ProductFactory;
use App\Tests\Controller\Admin\SupportAdminTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** ADR 0005 D1 : CSP à nonce bloquante (en test, CSP_REPORT_ONLY=0), aucun script inline sans nonce. */
final class CspTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;
    use SupportAdminTrait;

    private function politique(KernelBrowser $client): string
    {
        $reponse = $client->getResponse();
        self::assertFalse($reponse->headers->has('Content-Security-Policy-Report-Only'), 'En test la CSP est bloquante, pas en rapport seul.');
        self::assertTrue($reponse->headers->has('Content-Security-Policy'));

        return (string) $reponse->headers->get('Content-Security-Policy');
    }

    /** @return array<string, string> directive => valeur */
    private function directives(string $politique): array
    {
        $directives = [];
        foreach (explode(';', $politique) as $morceau) {
            $morceau = trim($morceau);
            if ('' === $morceau) {
                continue;
            }
            [$nom, $valeur] = array_pad(explode(' ', $morceau, 2), 2, '');
            $directives[$nom] = $valeur;
        }

        return $directives;
    }

    /** @return list<string> */
    private function urlsAPublic(): array
    {
        $produit = ProductFactory::createOne(['isActive' => true]);

        return ['/', '/instruments', '/produit/'.$produit->getId()->toRfc4122().'/'.$produit->getSlug(), '/panier', '/connexion', '/contact'];
    }

    private function verifierPage(KernelBrowser $client, string $url): void
    {
        $client->request('GET', $url);
        self::assertResponseIsSuccessful($url);

        $directives = $this->directives($this->politique($client));
        $scriptSrc = $directives['script-src'] ?? '';
        self::assertSame(1, preg_match("/^'self' 'nonce-([A-Za-z0-9+\\/=_-]+)'$/", $scriptSrc, $m), $url.' : script-src = '.$scriptSrc);
        self::assertStringNotContainsString('unsafe-inline', $scriptSrc);
        self::assertStringNotContainsString('unsafe-eval', $this->politiqueBrute($client));
        self::assertSame("'none'", $directives['frame-ancestors'] ?? null);
        self::assertSame("'self'", $directives['form-action'] ?? null);
        self::assertStringContainsString("'unsafe-inline'", $directives['style-src-attr'] ?? '');

        $html = (string) $client->getResponse()->getContent();
        self::assertGreaterThan(0, preg_match_all('/<script\b([^>]*)>/i', $html, $balises), $url);
        self::assertGreaterThan(0, \count($balises[1]));
        foreach ($balises[1] as $attributs) {
            if (str_contains($attributs, ' src=') || str_starts_with(trim($attributs), 'src=')) {
                continue; // script externe : couvert par 'self'
            }
            self::assertStringContainsString('nonce="'.$m[1].'"', $attributs, $url.' : script inline sans le nonce de la politique : <script'.$attributs.'>');
        }
        self::assertSame(0, preg_match('/\son[a-z]+\s*=\s*"/i', $html), $url.' : gestionnaire inline');
    }

    private function politiqueBrute(KernelBrowser $client): string
    {
        return (string) $client->getResponse()->headers->get('Content-Security-Policy');
    }

    public function testPagesPubliquesSansScriptInlineNonNonce(): void
    {
        $client = self::createClient();
        foreach ($this->urlsAPublic() as $url) {
            $this->verifierPage($client, $url);
        }
    }

    public function testBackOfficeAvecNonceSurImportmapEtEntreeAdmin(): void
    {
        $client = self::createClient();
        $this->connecterAdmin($client);
        $this->verifierPage($client, '/admin');

        $html = (string) $client->getResponse()->getContent();
        self::assertSame(1, preg_match('/<script type="importmap" nonce="[^"]+"/', $html));
        self::assertStringContainsString('admin', $html);
    }

    public function testLeNonceDuSiteCorrespondALEnteteEtChangeParRequete(): void
    {
        $client = self::createClient();
        $nonces = [];
        foreach ([1, 2] as $_) {
            $crawler = $client->request('GET', '/');
            $nonce = $crawler->filter('script[type="importmap"]')->attr('nonce');
            self::assertNotEmpty($nonce);
            self::assertStringContainsString("'nonce-".$nonce."'", $this->politique($client));
            self::assertNotEmpty($crawler->filter('script[type="module"][nonce="'.$nonce.'"]'), 'Le module d\'entrée porte le même nonce.');
            $nonces[] = $nonce;
        }
        self::assertNotSame($nonces[0], $nonces[1]);
    }

    public function testReponseNonHtmlSansCsp(): void
    {
        $client = self::createClient();
        $client->request('GET', '/robots-inexistant.txt');
        self::assertFalse($client->getResponse()->headers->has('Content-Security-Policy-Report-Only'));
    }
}
