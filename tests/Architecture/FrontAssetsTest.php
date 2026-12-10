<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Garde-fous du front (ADR 0004) : aucune ressource tierce, aucun script ni style en ligne.
 */
final class FrontAssetsTest extends TestCase
{
    private const HOTES_INTERDITS = [
        'fonts.googleapis.com',
        'fonts.gstatic.com',
        'googleusercontent.com',
        'cdn.tailwindcss.com',
        'ga.jspm.io',
        'cdn.jsdelivr.net',
        'unpkg.com',
    ];

    /**
     * Exceptions connues : « chemin relatif|règle » => raison. Aucune pour l'instant (le confirm() inline
     * d'EasyAdmin est devenu le contrôleur Stimulus `confirm`, lot 7). Toute exception doit être commentée.
     */
    private const EXCEPTIONS = [];

    private static function racine(): string
    {
        return \dirname(__DIR__, 2);
    }

    /** @return list<array{fichier: string, ligne: int, texte: string}> */
    private static function lignes(string $dossier, array $extensions): array
    {
        $racine = self::racine();
        $finder = (new Finder())->files()->in($racine.'/'.$dossier);
        if ('assets' === $dossier) {
            $finder->exclude('vendor');
        }
        foreach ($extensions as $extension) {
            $finder->name('*.'.$extension);
        }

        $resultat = [];
        foreach ($finder as $fichier) {
            $relatif = $dossier.'/'.str_replace('\\', '/', $fichier->getRelativePathname());
            foreach (preg_split('/\R/', $fichier->getContents()) ?: [] as $index => $texte) {
                $resultat[] = ['fichier' => $relatif, 'ligne' => $index + 1, 'texte' => $texte];
            }
        }

        return $resultat;
    }

    /** @return list<string> */
    private static function violations(string $dossier, array $extensions, string $motif, string $regle, ?string $sauf = null): array
    {
        $violations = [];
        foreach (self::lignes($dossier, $extensions) as $l) {
            if (null !== $sauf && str_starts_with($l['fichier'], $sauf)) {
                continue;
            }
            if (1 !== preg_match($motif, $l['texte'])) {
                continue;
            }
            if (isset(self::EXCEPTIONS[$l['fichier'].'|'.$regle])) {
                continue;
            }
            $violations[] = $l['fichier'].':'.$l['ligne'].' '.trim($l['texte']);
        }

        return $violations;
    }

    private static function afficher(array $violations): string
    {
        return "\n".implode("\n", $violations);
    }

    public function testAucunHoteTiersDansTemplatesEtAssets(): void
    {
        $motif = '#'.implode('|', array_map(static fn (string $h): string => preg_quote($h, '#'), self::HOTES_INTERDITS)).'#i';
        $violations = [
            ...self::violations('templates', ['twig', 'html'], $motif, 'hote'),
            ...self::violations('assets', ['js', 'css', 'json', 'twig', 'html'], $motif, 'hote'),
        ];

        self::assertSame([], $violations, 'Hôte tiers interdit (ressources locales uniquement) :'.self::afficher($violations));
    }

    public function testAucunScriptEnLigneDansLesTemplates(): void
    {
        // `<script` sans `src=` sur la même ligne.
        $violations = [];
        foreach (self::lignes('templates', ['twig', 'html']) as $l) {
            if (1 === preg_match('/<script\b(?![^>]*\bsrc\s*=)/i', $l['texte'])
                && !isset(self::EXCEPTIONS[$l['fichier'].'|script'])) {
                $violations[] = $l['fichier'].':'.$l['ligne'].' '.trim($l['texte']);
            }
        }

        self::assertSame([], $violations, 'Script en ligne interdit (CSP) :'.self::afficher($violations));
    }

    public function testAucunGestionnaireDEvenementEnLigne(): void
    {
        $violations = self::violations('templates', ['twig', 'html'], '/\bon[a-z]+\s*=/i', 'gestionnaire');

        self::assertSame([], $violations, 'Attribut on…= interdit (utiliser Stimulus) :'.self::afficher($violations));
    }

    public function testAucunStyleEnLigneHorsEmails(): void
    {
        $violations = self::violations('templates', ['twig', 'html'], '/\sstyle\s*=\s*["\']/i', 'style', 'templates/email/');

        self::assertSame([], $violations, 'Attribut style interdit hors templates/email/ :'.self::afficher($violations));
    }

    public function testLesExceptionsDeclareesSontToujoursNecessaires(): void
    {
        self::assertIsArray(self::EXCEPTIONS); // vide tant qu'aucune exception n'est déclarée : le test reste exécuté
        foreach (array_keys(self::EXCEPTIONS) as $cle) {
            [$fichier, $regle] = explode('|', $cle);
            self::assertFileExists(self::racine().'/'.$fichier, 'Exception périmée (fichier supprimé), à retirer : '.$cle);
            $contenu = (string) file_get_contents(self::racine().'/'.$fichier);
            $motif = 'gestionnaire' === $regle ? '/\bon[a-z]+\s*=/i' : '/./';
            self::assertSame(1, preg_match($motif, $contenu), 'Exception devenue inutile, à retirer : '.$cle);
        }
    }

    public function testStimulusEstDemarre(): void
    {
        $js = (string) file_get_contents(self::racine().'/assets/stimulus_bootstrap.js');
        self::assertStringContainsString('startStimulusApp', $js, 'Stimulus doit être démarré dans assets/stimulus_bootstrap.js.');
    }

    public function testTurboEstDesactive(): void
    {
        $config = json_decode((string) file_get_contents(self::racine().'/assets/controllers.json'), true, flags: \JSON_THROW_ON_ERROR);
        $turbo = $config['controllers']['@symfony/ux-turbo'] ?? [];

        self::assertNotEmpty($turbo, 'Entrée Turbo attendue dans controllers.json.');
        foreach ($turbo as $nom => $controleur) {
            self::assertFalse($controleur['enabled'], sprintf('Le contrôleur Turbo « %s » doit rester désactivé.', $nom));
        }
    }
}
