<?php

declare(strict_types=1);

namespace App\Tests\Translation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Complétude des catalogues en et es par rapport au français (ADR 0005 D14 : le français est la source de vérité) :
 * mêmes clés, ICU valide, aucune valeur vide, mêmes paramètres, et aucune valeur laissée identique au français
 * (oubli de traduction probable) hors liste blanche justifiée.
 * Lit seulement les fichiers de `translations/` : ne dépend ni du noyau, ni de la base, ni des fixtures.
 */
final class CataloguesCompletsTest extends TestCase
{
    /**
     * Valeurs légitimement identiques au français : mot international ou emprunt. Clé « domaine/clé » => langues concernées.
     *
     * @var array<string, list<string>>
     */
    private const IDENTIQUES_AUTORISEES = [
        'messages/header.nav.contact' => ['en'],               // « Contact »
        'messages/header.nav.instruments' => ['en'],           // « Instruments »
        'messages/header.menu.label' => ['en'],                // « Menu »
        'messages/header.account.admin' => ['en'],             // « Administration »
        'messages/footer.nav.title' => ['en'],                 // « Navigation »
        'messages/catalog.count' => ['en'],                    // « # instrument(s) »
        'messages/payment.simulation' => ['en'],               // « (simulation) »
        'messages/table.date' => ['en'],                       // « Date »
        'messages/table.actions' => ['en'],                    // « Actions »
        'messages/table.total' => ['en', 'es'],                // « Total »
        'messages/summary.total' => ['en', 'es'],              // « Total »
        'messages/form.contact.message' => ['en'],             // « Message »
        'messages/account.info.email' => ['en'],               // « Email »
        'messages/auth.email' => ['en'],                       // « Email »
        'messages/form.registration.email' => ['en'],          // « Email »
        'messages/product.title' => ['en', 'es'],              // « {name} — {brand} » : aucun mot à traduire
        'messages/enum.instrument_family.lyre' => ['en'],      // « Lyre »
        'messages/enum.instrument_group.lyre' => ['en'],       // « Lyres »
        'emails/order_confirmation.table.total' => ['en', 'es'], // « Total »
    ];

    private const DOMAINES = ['messages', 'validators', 'emails'];

    private const LANGUES = ['en', 'es'];

    /** @return array<string, string> clé aplatie (a.b.c) => valeur */
    private static function charger(string $domaine, string $langue): array
    {
        $fichier = \dirname(__DIR__, 2).sprintf('/translations/%s+intl-icu.%s.yaml', $domaine, $langue);
        self::assertFileExists($fichier);
        $plat = [];
        self::aplatir(Yaml::parseFile($fichier), '', $plat);

        return $plat;
    }

    /**
     * @param array<array-key, mixed> $noeud
     * @param array<string, string>   $plat
     */
    private static function aplatir(array $noeud, string $prefixe, array &$plat): void
    {
        foreach ($noeud as $cle => $valeur) {
            $chemin = '' === $prefixe ? (string) $cle : $prefixe.'.'.$cle;
            if (\is_array($valeur)) {
                self::aplatir($valeur, $chemin, $plat);
            } else {
                $plat[$chemin] = (string) $valeur;
            }
        }
    }

    /** @return list<string> noms de paramètres {nom} de premier niveau (hors mots-clés ICU des pluriels) */
    private static function parametres(string $texte): array
    {
        preg_match_all('/\{([a-z_]+)(?=[,}])/', $texte, $m);
        $noms = array_values(array_unique($m[1]));
        sort($noms);

        return $noms;
    }

    /** @return iterable<string, array{string, string}> */
    public static function cas(): iterable
    {
        foreach (self::DOMAINES as $domaine) {
            foreach (self::LANGUES as $langue) {
                yield "$domaine/$langue" => [$domaine, $langue];
            }
        }
    }

    #[DataProvider('cas')]
    public function testLesClesSontCellesDuFrancais(string $domaine, string $langue): void
    {
        $fr = array_keys(self::charger($domaine, 'fr'));
        $autre = array_keys(self::charger($domaine, $langue));

        self::assertSame([], array_values(array_diff($fr, $autre)), "Clés $domaine absentes en $langue.");
        self::assertSame([], array_values(array_diff($autre, $fr)), "Clés $domaine en trop en $langue (absentes du français).");
    }

    #[DataProvider('cas')]
    public function testValeursNonVidesEtIcuValide(string $domaine, string $langue): void
    {
        foreach (self::charger($domaine, $langue) as $cle => $texte) {
            self::assertNotSame('', trim($texte), "Valeur vide pour $domaine/$cle en $langue.");
            self::assertNotNull(\MessageFormatter::create($langue, $texte), "Syntaxe ICU invalide pour $domaine/$cle en $langue.");
        }
    }

    #[DataProvider('cas')]
    public function testLesParametresSontLesMemesQueEnFrancais(string $domaine, string $langue): void
    {
        $fr = self::charger($domaine, 'fr');
        foreach (self::charger($domaine, $langue) as $cle => $texte) {
            if (isset($fr[$cle])) {
                self::assertSame(self::parametres($fr[$cle]), self::parametres($texte), "Paramètres ICU différents pour $domaine/$cle en $langue.");
            }
        }
    }

    #[DataProvider('cas')]
    public function testAucuneValeurIdentiqueAuFrancaisHorsListeBlanche(string $domaine, string $langue): void
    {
        $fr = self::charger($domaine, 'fr');
        $identiques = [];
        foreach (self::charger($domaine, $langue) as $cle => $texte) {
            if (($fr[$cle] ?? null) === $texte && !\in_array($langue, self::IDENTIQUES_AUTORISEES["$domaine/$cle"] ?? [], true)) {
                $identiques[] = $cle;
            }
        }

        self::assertSame([], $identiques, "Valeurs $domaine identiques au français en $langue (oubli de traduction ?).");
    }

    public function testLesPluriersEspagnolsDeclarentLesCategoriesCldr(): void
    {
        foreach (['messages', 'emails', 'validators'] as $domaine) {
            foreach (self::charger($domaine, 'es') as $cle => $texte) {
                if (str_contains($texte, ', plural,')) {
                    self::assertStringContainsString(' many {', $texte, "Pluriel espagnol sans catégorie « many » : $domaine/$cle.");
                    self::assertStringContainsString(' other {', $texte, "Pluriel espagnol sans catégorie « other » : $domaine/$cle.");
                }
            }
        }
    }

    public function testLaCitationDeLAccueilEstFideleDansChaqueLangue(): void
    {
        self::assertSame('“The beautiful thing about learning is nobody can take it away from you.”', self::charger('messages', 'en')['home.quote']);
        self::assertSame('«Lo maravilloso de aprender es que nadie te lo puede quitar.»', self::charger('messages', 'es')['home.quote']);
    }
}
