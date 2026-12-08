<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Garde-fous d'architecture : le statut ne change que par le workflow et les montants restent des entiers.
 */
final class WorkflowMarkingUsageTest extends TestCase
{
    private const SRC = __DIR__.'/../../src';

    /** @return list<string> chemins des fichiers PHP de src/ */
    private function fichiersSource(): array
    {
        $fichiers = [];
        $iterateur = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::SRC, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterateur as $fichier) {
            if ('php' === $fichier->getExtension()) {
                $fichiers[] = $fichier->getPathname();
            }
        }
        sort($fichiers);

        return $fichiers;
    }

    public function testSetWorkflowMarkingNEstJamaisAppeleDansSrc(): void
    {
        $occurrences = [];
        foreach ($this->fichiersSource() as $fichier) {
            foreach (file($fichier) as $numero => $ligne) {
                $code = ltrim($ligne);
                if (str_starts_with($code, '*') || str_starts_with($code, '//') || str_starts_with($code, '/*')) {
                    continue; // commentaire : une mention n'est pas un appel
                }
                if (str_contains($ligne, 'setWorkflowMarking(') && !str_contains($ligne, 'function setWorkflowMarking(')) {
                    $occurrences[] = basename($fichier).':'.($numero + 1);
                }
            }
        }

        self::assertSame([], $occurrences, 'setWorkflowMarking() ne doit être appelé que par le marking store du workflow.');
    }

    public function testLaDeclarationDeSetWorkflowMarkingExisteUneSeuleFois(): void
    {
        $total = 0;
        foreach ($this->fichiersSource() as $fichier) {
            $total += substr_count((string) file_get_contents($fichier), 'function setWorkflowMarking(');
        }

        self::assertSame(1, $total);
    }

    public function testAucunSetStatusDansSrc(): void
    {
        $occurrences = [];
        foreach ($this->fichiersSource() as $fichier) {
            if (str_contains((string) file_get_contents($fichier), 'setStatus(')) {
                $occurrences[] = basename($fichier);
            }
        }

        self::assertSame([], $occurrences, 'Le statut ne se modifie jamais par setStatus() : utiliser le workflow.');
    }

    public function testAucunFloatDansLesMontantsDeCommande(): void
    {
        $cibles = array_merge(
            glob(self::SRC.'/Entity/Order*.php') ?: [],
            [self::SRC.'/Service/OrderPlacer.php'],
        );
        self::assertNotEmpty($cibles);

        foreach ($cibles as $fichier) {
            $code = '';
            foreach (token_get_all((string) file_get_contents($fichier)) as $jeton) {
                // On ignore commentaires et chaînes : seuls le code et les types comptent.
                if (\is_array($jeton) && !\in_array($jeton[0], [T_COMMENT, T_DOC_COMMENT, T_CONSTANT_ENCAPSED_STRING], true)) {
                    $code .= $jeton[1];
                }
            }

            self::assertDoesNotMatchRegularExpression('/\bfloat\b|\(float\)|\bfloatval\b|\bround\(/i', $code, basename($fichier).' ne doit contenir aucun float.');
            self::assertDoesNotMatchRegularExpression('/\b\d+\.\d+\b/', $code, basename($fichier).' ne doit contenir aucun littéral décimal.');
        }
    }
}
