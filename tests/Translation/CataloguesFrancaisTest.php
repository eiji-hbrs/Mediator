<?php

declare(strict_types=1);

namespace App\Tests\Translation;

use App\Enum\ContactSubject;
use App\Enum\InstrumentFamily;
use App\Enum\InstrumentGroup;
use App\Enum\InstrumentType;
use App\Enum\OrderStatus;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Translation\MessageCatalogueInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Complétude des catalogues français (ADR 0005 D14, source de vérité des clés) : toutes les clés utilisées par
 * les gabarits, le PHP et les enums existent, aucune clé n'est orpheline, aucune valeur n'est vide et la syntaxe ICU est valide.
 * Ne dépend ni des fixtures de dev ni de la base : lit seulement les fichiers de `translations/`, `templates/` et `src/`.
 */
final class CataloguesFrancaisTest extends KernelTestCase
{
    private const DOMAINES = ['messages', 'validators', 'emails'];

    /**
     * Seul le catalogue du projet (`<domaine>+intl-icu`) est lu : les messages par défaut de Symfony pour le domaine
     * « validators » (format classique, fournis par le composant) n'en font pas partie.
     *
     * @return array<string, string> clé => message
     */
    private function messages(string $domaine): array
    {
        self::bootKernel();
        $translator = self::getContainer()->get(TranslatorInterface::class);
        \assert(method_exists($translator, 'getCatalogue'));
        /** @var MessageCatalogueInterface $catalogue */
        $catalogue = $translator->getCatalogue('fr');

        return $catalogue->all($domaine.'+intl-icu');
    }

    public function testChaqueValeurEstNonVideEtEnICUValide(): void
    {
        foreach (self::DOMAINES as $domaine) {
            $messages = $this->messages($domaine);
            self::assertNotEmpty($messages, sprintf('Le domaine « %s » est vide.', $domaine));

            foreach ($messages as $cle => $texte) {
                self::assertNotSame('', trim((string) $texte), sprintf('Valeur vide pour %s/%s.', $domaine, $cle));
                // `MessageFormatter::create()` renvoie null quand le motif ICU est invalide.
                self::assertNotNull(\MessageFormatter::create('fr', (string) $texte), sprintf('Syntaxe ICU invalide pour %s/%s.', $domaine, $cle));
            }
        }
    }

    public function testLesClesDesGabaritsExistent(): void
    {
        $messages = $this->messages('messages');
        $emails = $this->messages('emails');

        $manquantes = [];
        foreach ($this->fichiers('templates', '*.twig', ['admin']) as $chemin => $source) {
            $estEmail = str_contains($chemin, '/templates/email/');
            if (0 === preg_match_all("/'([a-z][a-z0-9_]*(?:\\.[a-z0-9_]+)+)'\\|trans\\b(\\((?:[^()]|\\((?:[^()]|\\([^()]*\\))*\\))*\\))?/", $source, $trouvees, \PREG_SET_ORDER)) {
                continue;
            }
            foreach ($trouvees as $trouvee) {
                $domaineEmails = $estEmail && str_contains($trouvee[2] ?? '', "'emails'");
                $existe = $domaineEmails ? isset($emails[$trouvee[1]]) : isset($messages[$trouvee[1]]);
                if (!$existe) {
                    $manquantes[] = $trouvee[1].' ('.basename($chemin).')';
                }
            }
        }

        self::assertSame([], $manquantes, 'Clés utilisées dans les gabarits mais absentes du catalogue français.');
    }

    public function testLesClesDuPhpExistent(): void
    {
        $messages = $this->messages('messages');
        $validators = $this->messages('validators');

        $manquantes = [];
        foreach ($this->fichiers('src', '*.php', ['Controller/Admin']) as $chemin => $source) {
            // Traductions et messages traduisibles du domaine « messages » ; clés de retour de paiement du contrôleur factice.
            preg_match_all("/(?:->trans\\(|new TranslatableMessage\\(|\\['(?:success|error|info)', )'((?:flash|error|cart|form|auth)\\.[a-z0-9_.]+)'/", $source, $trouvees);
            foreach ($trouvees[1] as $cle) {
                if (!isset($messages[$cle])) {
                    $manquantes[] = 'messages/'.$cle.' ('.basename($chemin).')';
                }
            }
            // Étiquettes de formulaire.
            preg_match_all("/'label' => '(form\\.[a-z0-9_.]+)'|'placeholder' => '(form\\.[a-z0-9_.]+)'/", $source, $etiquettes);
            foreach (array_filter(array_merge($etiquettes[1], $etiquettes[2])) as $cle) {
                if (!isset($messages[$cle])) {
                    $manquantes[] = 'messages/'.$cle.' ('.basename($chemin).')';
                }
            }
            // Messages de contraintes (DTO) et message d'invalidité du formulaire : domaine « validators ».
            if (str_contains($chemin, '/src/Dto/') || str_contains($chemin, '/src/Form/')) {
                preg_match_all("/(?:[mM]essage|invalid_message)(?::| =>) '([a-z][a-z0-9_]*(?:\\.[a-z0-9_]+)+)'/", $source, $contraintes);
                foreach ($contraintes[1] as $cle) {
                    if (!isset($validators[$cle])) {
                        $manquantes[] = 'validators/'.$cle.' ('.basename($chemin).')';
                    }
                }
            }
            if (str_contains($source, "'validators')") && preg_match_all("/->trans\\('([a-z0-9_.]+)', \\[\\], 'validators'\\)/", $source, $directes)) {
                foreach ($directes[1] as $cle) {
                    if (!isset($validators[$cle])) {
                        $manquantes[] = 'validators/'.$cle.' ('.basename($chemin).')';
                    }
                }
            }
        }

        self::assertSame([], $manquantes, 'Clés utilisées dans le PHP mais absentes du catalogue français.');
    }

    public function testChaqueCasDEnumATraduction(): void
    {
        $messages = $this->messages('messages');
        $attendues = [];
        foreach (InstrumentFamily::cases() as $cas) {
            $attendues[] = 'enum.instrument_family.'.$cas->value;
        }
        foreach (InstrumentGroup::cases() as $cas) {
            array_push($attendues, 'enum.instrument_group.'.$cas->value, 'enum.instrument_group_tagline.'.$cas->value, 'enum.instrument_group_image_alt.'.$cas->value);
        }
        foreach (InstrumentType::cases() as $cas) {
            $attendues[] = 'enum.instrument_type.'.$cas->value;
        }
        foreach (OrderStatus::cases() as $cas) {
            $attendues[] = 'enum.order_status.'.$cas->value;
        }
        foreach (ContactSubject::cases() as $cas) {
            $attendues[] = 'enum.contact_subject.'.$cas->value;
        }

        self::assertSame([], array_values(array_diff($attendues, array_keys($messages))), 'Cas d\'enum sans traduction.');
        $enums = array_filter(array_keys($messages), static fn (string $cle): bool => str_starts_with($cle, 'enum.'));
        self::assertSame([], array_values(array_diff($enums, $attendues)), 'Clés d\'enum orphelines (cas supprimé).');
    }

    /** Les libellés traduits des enums égalent leur `label()` français (le rendu français est inchangé). */
    public function testLesLibellesTraduitsEgalentLesLibellesFrancais(): void
    {
        self::bootKernel();
        $translator = self::getContainer()->get(TranslatorInterface::class);

        foreach ([...InstrumentFamily::cases(), ...InstrumentGroup::cases(), ...InstrumentType::cases(), ...OrderStatus::cases(), ...ContactSubject::cases()] as $cas) {
            self::assertSame($cas->label(), $cas->trans($translator, 'fr'), sprintf('Libellé divergent pour %s::%s.', $cas::class, $cas->name));
        }
        foreach (InstrumentGroup::cases() as $groupe) {
            self::assertSame($groupe->tagline(), $groupe->taglineMessage()->trans($translator, 'fr'));
            self::assertSame($groupe->imageAlt(), $groupe->imageAltMessage()->trans($translator, 'fr'));
        }
    }

    public function testAucuneCleOrphelineDansLesCataloguesDuSite(): void
    {
        $corpus = '';
        foreach ([...$this->fichiers('templates', '*.twig', ['admin']), ...$this->fichiers('src', '*.php', [])] as $source) {
            $corpus .= $source;
        }

        $orphelines = [];
        foreach (self::DOMAINES as $domaine) {
            foreach (array_keys($this->messages($domaine)) as $cle) {
                // Les clés d'enum sont construites dynamiquement (vérifiées par testChaqueCasDEnumATraduction).
                if (str_starts_with((string) $cle, 'enum.')) {
                    continue;
                }
                if (!str_contains($corpus, "'".$cle."'")) {
                    $orphelines[] = $domaine.'/'.$cle;
                }
            }
        }

        self::assertSame([], $orphelines, 'Clés présentes dans un catalogue mais utilisées nulle part.');
    }

    /**
     * @param list<string> $exclusions sous-dossiers ignorés
     *
     * @return array<string, string> chemin absolu => contenu
     */
    private function fichiers(string $dossier, string $motif, array $exclusions): array
    {
        $racine = \dirname(__DIR__, 2);
        $finder = (new Finder())->files()->in($racine.'/'.$dossier)->name($motif);
        foreach ($exclusions as $exclu) {
            $finder->exclude($exclu);
        }

        $fichiers = [];
        foreach ($finder as $fichier) {
            $fichiers[$fichier->getPathname()] = (string) file_get_contents($fichier->getPathname());
        }

        return $fichiers;
    }
}
