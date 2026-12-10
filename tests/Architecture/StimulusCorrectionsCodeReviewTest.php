<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Non-régression du /code-review de l'étape 14 (comportements JavaScript non couverts par le navigateur de test).
 */
final class StimulusCorrectionsCodeReviewTest extends TestCase
{
    private const RACINE = __DIR__.'/../..';

    /** admin.js importe stimulus_bootstrap.js, qui démarre déjà Stimulus : un second démarrage doublait chaque confirmation. */
    public function testLeBackOfficeNeDemarreStimulusQuUneFois(): void
    {
        $bootstrap = (string) file_get_contents(self::RACINE.'/assets/stimulus_bootstrap.js');
        $admin = (string) file_get_contents(self::RACINE.'/assets/admin.js');
        $app = (string) file_get_contents(self::RACINE.'/assets/app.js');

        self::assertStringContainsString('startStimulusApp()', $bootstrap);
        self::assertStringContainsString("import './stimulus_bootstrap.js'", $admin);
        self::assertStringNotContainsString('startStimulusApp(', $admin);
        self::assertStringNotContainsString('startStimulusApp(', $app);
    }

    /** Les liens #<groupe> de l'en-tête doivent réappliquer le filtre quand on est déjà sur /instruments. */
    public function testLeFiltreDuCatalogueEcouteLesChangementsDAncre(): void
    {
        $template = (string) file_get_contents(self::RACINE.'/templates/catalog/index.html.twig');

        self::assertMatchesRegularExpression(
            '/data-controller="catalog-filter"[^>]*data-action="[^"]*hashchange@window->catalog-filter#fromHash/',
            $template,
        );
    }
}
