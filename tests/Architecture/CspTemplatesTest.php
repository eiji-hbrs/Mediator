<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/** ADR 0005 D1 : plus de CSP Report-Only posée par nginx ; aucun script ni gestionnaire inline dans les gabarits. */
final class CspTemplatesTest extends TestCase
{
    private const RACINE = __DIR__.'/../..';

    public function testNginxNePoseAucuneCspEnRapport(): void
    {
        foreach (['security-headers.conf', 'preprod.conf', 'default.conf'] as $fichier) {
            self::assertStringNotContainsString('Report-Only', (string) file_get_contents(self::RACINE.'/docker/nginx/'.$fichier), $fichier);
        }
    }

    public function testLesGabaritsNeContiennentNiScriptInlineNiGestionnaireInline(): void
    {
        $fichiers = Finder::create()->files()->in(self::RACINE.'/templates')->name('*.twig')->notPath('email');
        foreach ($fichiers as $fichier) {
            $contenu = $fichier->getContents();
            self::assertSame(0, preg_match('/\son[a-z]+\s*=\s*"/i', $contenu), $fichier->getRelativePathname().' : gestionnaire inline');
            self::assertSame(0, preg_match('/<script(?![^>]*\bsrc=)(?![^>]*nonce=)/i', $contenu), $fichier->getRelativePathname().' : <script> sans nonce');
            self::assertSame(0, preg_match("/importmap\\('app'\\)/", $contenu), $fichier->getRelativePathname().' : importmap sans nonce');
        }
    }
}
