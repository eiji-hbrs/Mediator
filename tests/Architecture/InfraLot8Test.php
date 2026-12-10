<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;

/** Audit du lot 8 (devops) : garde-fous sur les fichiers d'infrastructure. */
final class InfraLot8Test extends TestCase
{
    private function lire(string $chemin): string
    {
        $contenu = file_get_contents(dirname(__DIR__, 2).'/'.$chemin);
        self::assertIsString($contenu, $chemin.' doit exister.');

        return $contenu;
    }

    /** Retire les lignes de commentaire. */
    private function sansCommentaires(string $contenu): string
    {
        return implode("\n", array_filter(explode("\n", $contenu), static fn (string $l): bool => !str_starts_with(ltrim($l), '#')));
    }

    public function testLeServiceTailwindInstalleLeBinaireAvantLaCompilationAvecLaVersionDeLaConfiguration(): void
    {
        $config = $this->lire('config/packages/symfonycasts_tailwind.yaml');
        self::assertSame(1, preg_match("/^\s*binary_version:\s*'?(v[\d.]+)'?/m", $config, $v), 'binary_version introuvable.');

        $compose = $this->sansCommentaires($this->lire('compose.yaml'));
        self::assertSame(1, preg_match('/^  tailwind:\n(.*?)(?=^  \S|\z)/ms', $compose, $bloc), 'Service tailwind introuvable.');
        self::assertSame(1, preg_match('#docker/tailwind/install\.sh\s+(v[\d.]+)#', $bloc[1], $installe), 'Le service tailwind doit appeler docker/tailwind/install.sh <version>.');
        self::assertSame($v[1], $installe[1], 'La version installée doit égaler binary_version.');
        self::assertLessThan(strpos($bloc[1], 'tailwind:build'), strpos($bloc[1], 'install.sh'), 'install.sh doit précéder tailwind:build.');
        self::assertFileExists(dirname(__DIR__, 2).'/docker/tailwind/install.sh');
    }

    /** @return iterable<string, array{string}> */
    public static function confsNginx(): iterable
    {
        yield 'dev' => ['docker/nginx/default.conf'];
        yield 'préprod' => ['docker/nginx/preprod.conf'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('confsNginx')]
    public function testNginxLimiteLeCorpsA1MAuNiveauServerEt16MSeulementPourAdmin(string $fichier): void
    {
        $conf = $this->sansCommentaires($this->lire($fichier));

        preg_match_all('/client_max_body_size\s+(\S+);/', $conf, $m);
        self::assertSame(['1M', '16M'], $m[1], 'Exactement deux directives : 1M (server) puis 16M (/admin).');

        $positionServer = strpos($conf, 'client_max_body_size 1M;');
        $positionAdmin = strpos($conf, 'location ^~ /admin');
        $positionSeize = strpos($conf, 'client_max_body_size 16M;');
        self::assertLessThan($positionAdmin, $positionServer, '1M doit être posé avant les locations, au niveau server.');
        self::assertGreaterThan($positionAdmin, $positionSeize, '16M doit se trouver dans location ^~ /admin.');
        // Le bloc /admin commence à sa location et contient 16M avant sa fermeture.
        self::assertSame(1, preg_match('/location \^~ \/admin \{(?:(?!\n    \}).)*client_max_body_size 16M;/s', $conf), '16M doit être dans le bloc de location ^~ /admin.');
    }

    public function testLaLocationAdminDePreprodInclutLesEnTetesDeSecurite(): void
    {
        $conf = $this->sansCommentaires($this->lire('docker/nginx/preprod.conf'));

        self::assertSame(1, preg_match('/location \^~ \/admin \{(?:(?!\n    \}).)*include \/etc\/nginx\/snippets\/security-headers\.conf;/s', $conf), 'La location /admin doit réinclure security-headers.conf (héritage add_header).');
    }

    public function testLeComposeDePreprodExigeContactRecipientSansDefautDeTest(): void
    {
        $compose = $this->lire('compose.preprod.yaml');

        self::assertMatchesRegularExpression('/^\s*CONTACT_RECIPIENT:\s*\$\{CONTACT_RECIPIENT:\?[^}]+\}\s*$/m', $compose, 'CONTACT_RECIPIENT doit être obligatoire (:?).');
        self::assertDoesNotMatchRegularExpression('/CONTACT_RECIPIENT:-/', $compose, 'Aucun défaut (:-) autorisé.');
        self::assertDoesNotMatchRegularExpression('/CONTACT_RECIPIENT[^\n]*\.test/', $compose, 'Aucun destinataire en .test.');
    }

    public function testLeModeleDEnvironnementDePreprodLaisseContactRecipientVide(): void
    {
        $env = $this->lire('.env.preprod.dist');

        self::assertMatchesRegularExpression('/^CONTACT_RECIPIENT=\s*$/m', $env, 'CONTACT_RECIPIENT doit être vide dans le modèle.');
    }
}
