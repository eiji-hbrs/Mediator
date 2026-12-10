<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/** Le catalogue paginé et filtré par `?famille=` a été remplacé (ADR 0004) : plus aucune trace dans le code ni les gabarits. */
final class CatalogSansAncienneApiTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function termes(): iterable
    {
        yield 'CatalogQuery' => ['CatalogQuery'];
        yield 'ProductPage' => ['ProductPage'];
        yield 'findActivePage' => ['findActivePage'];
        yield 'paramètre famille' => ['famille:'];
        yield 'query string famille' => ['?famille='];
    }

    #[DataProvider('termes')]
    public function testLeCodeEtLesGabaritsNeReferencentPlusLAncienneApi(string $terme): void
    {
        $racine = \dirname(__DIR__, 2);
        $fichiers = (new Finder())->files()->in([$racine.'/src', $racine.'/templates'])->name(['*.php', '*.twig']);

        $trouves = [];
        foreach ($fichiers as $fichier) {
            if (str_contains($fichier->getContents(), $terme)) {
                $trouves[] = $fichier->getRelativePathname();
            }
        }

        self::assertSame([], $trouves, sprintf('« %s » ne doit plus apparaître dans src/ ni templates/.', $terme));
    }

    public function testLesFichiersDeLAncienneApiSontSupprimes(): void
    {
        $racine = \dirname(__DIR__, 2);

        self::assertFileDoesNotExist($racine.'/src/Dto/CatalogQuery.php');
        self::assertFileDoesNotExist($racine.'/src/Dto/ProductPage.php');
    }
}
