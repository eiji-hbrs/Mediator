<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;

/** Lot 7 : le bloc « ANCIENS STYLES » est retiré, aucun sélecteur hérité ne subsiste dans app.css. */
final class CssSansReglesObsoletesTest extends TestCase
{
    public function testAppCssNeContientPlusLesReglesHeritees(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2).'/assets/styles/app.css');
        self::assertNotSame('', $css);

        foreach (['.site-footer {', '.main-nav', '.btn {', 'ANCIENS STYLES'] as $interdit) {
            self::assertStringNotContainsString($interdit, $css, 'app.css ne doit plus contenir « '.$interdit.' ».');
        }
    }
}
