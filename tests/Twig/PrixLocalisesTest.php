<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Twig\CatalogExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\LocaleSwitcher;

/** Filtres `price`, `country_name` et `local_datetime` selon la langue courante (ADR 0005 D13). */
final class PrixLocalisesTest extends KernelTestCase
{
    /** @return iterable<string, array{string, int, string}> */
    public static function prix(): iterable
    {
        yield 'fr zéro' => ['fr', 0, "0,00\u{00A0}€"];
        yield 'fr 99' => ['fr', 99, "0,99\u{00A0}€"];
        yield 'fr 1890' => ['fr', 189000, "1\u{202F}890,00\u{00A0}€"];
        yield 'fr 18900' => ['fr', 1890000, "18\u{202F}900,00\u{00A0}€"];
        yield 'fr négatif' => ['fr', -1999, "-19,99\u{00A0}€"];
        yield 'en 1890' => ['en', 189000, '€1,890.00'];
        yield 'en 18900' => ['en', 1890000, '€18,900.00'];
        yield 'en négatif' => ['en', -1999, '-€19.99'];
        yield 'es 1890' => ['es', 189000, "1.890,00\u{00A0}€"];
        yield 'es 18900' => ['es', 1890000, "18.900,00\u{00A0}€"];
    }

    #[DataProvider('prix')]
    public function testLePrixEstFormateSelonLaLangue(string $locale, int $centimes, string $attendu): void
    {
        self::bootKernel();
        self::getContainer()->get(LocaleSwitcher::class)->setLocale($locale);

        self::assertSame($attendu, self::getContainer()->get(CatalogExtension::class)->formatPrice($centimes));
    }

    public function testLePaysEtLaDateSuiventLaLangue(): void
    {
        self::bootKernel();
        $extension = self::getContainer()->get(CatalogExtension::class);
        $switcher = self::getContainer()->get(LocaleSwitcher::class);

        $switcher->setLocale('en');
        self::assertSame('Belgium', $extension->countryName('BE'));
        $switcher->setLocale('es');
        self::assertSame('Bélgica', $extension->countryName('BE'));
        $switcher->setLocale('fr');
        self::assertSame('Belgique', $extension->countryName('BE'));
        self::assertStringContainsString('2026', $extension->localDatetime(new \DateTimeImmutable('2026-12-14 10:38')));
    }

    public function testAucuneConversionFlottanteDansLExtension(): void
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 2) . '/src/Twig/CatalogExtension.php');

        self::assertStringNotContainsString('(float)', $source);
        self::assertStringNotContainsString('/ 100', $source);
    }
}
