<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;

/** Garde-fous de l'étape 10 : transitions réservées aux handlers, aucun float dans le paiement et le stock. */
final class PaiementArchitectureTest extends TestCase
{
    private const SRC = __DIR__.'/../../src';

    /** @return list<string> */
    private function fichiers(string $dossier): array
    {
        $fichiers = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dossier, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if ('php' === $f->getExtension()) {
                $fichiers[] = $f->getPathname();
            }
        }
        sort($fichiers);

        return $fichiers;
    }

    /** Code PHP sans commentaires ni chaînes. */
    private function code(string $fichier): string
    {
        $code = '';
        foreach (token_get_all((string) file_get_contents($fichier)) as $jeton) {
            if (\is_array($jeton) && !\in_array($jeton[0], [T_COMMENT, T_DOC_COMMENT, T_CONSTANT_ENCAPSED_STRING], true)) {
                $code .= $jeton[1];
            }
        }

        return $code;
    }

    public function testSeulsLesHandlersEtOrderPlacerAppliquentUneTransition(): void
    {
        $autorises = ['PayOrderHandler.php', 'CancelOrderHandler.php', 'ShipOrderHandler.php', 'RefundOrderHandler.php', 'OrderPlacer.php'];
        $intrus = [];
        foreach ($this->fichiers(self::SRC) as $fichier) {
            if (str_contains($this->code($fichier), '->apply(') && !\in_array(basename($fichier), $autorises, true)) {
                $intrus[] = basename($fichier);
            }
        }

        self::assertSame([], $intrus, 'Seuls les handlers Pay, Cancel, Ship, Refund et OrderPlacer (submit) appliquent une transition.');
    }

    public function testLesHandlersAppliquentBienLesTransitionsAttendues(): void
    {
        foreach (['MessageHandler/PayOrderHandler.php' => "'pay'", 'MessageHandler/CancelOrderHandler.php' => "'cancel'", 'MessageHandler/ShipOrderHandler.php' => "'ship'", 'MessageHandler/RefundOrderHandler.php' => "'refund'", 'Service/OrderPlacer.php' => "'submit'"] as $chemin => $transition) {
            $source = (string) file_get_contents(self::SRC.'/'.$chemin);
            self::assertStringContainsString("->apply(\$order, $transition)", $source, $chemin);
        }
    }

    public function testRecordPaymentEtMarkAsPaidSontAppelesSeulementParLeursProprietaires(): void
    {
        $autorises = ['recordPayment' => 'PayOrderHandler.php', 'markAsPaid' => 'OrderPaidSubscriber.php'];
        foreach ($autorises as $methode => $proprietaire) {
            $intrus = [];
            foreach ($this->fichiers(self::SRC) as $fichier) {
                if ('Order.php' !== basename($fichier) && str_contains($this->code($fichier), '->'.$methode.'(') && $proprietaire !== basename($fichier)) {
                    $intrus[] = basename($fichier);
                }
            }
            self::assertSame([], $intrus, $methode.'() ne doit être appelée que par '.$proprietaire.'.');
        }
    }

    public function testAucunFloatDansLePaiementEtLeStock(): void
    {
        $cibles = array_merge($this->fichiers(self::SRC.'/Payment'), [self::SRC.'/Service/StockManager.php']);
        self::assertNotEmpty($cibles);

        foreach ($cibles as $fichier) {
            $code = $this->code($fichier);
            self::assertDoesNotMatchRegularExpression('/\bfloat\b|\(float\)|\bfloatval\b|\bround\(/i', $code, basename($fichier).' ne doit contenir aucun float.');
            self::assertDoesNotMatchRegularExpression('/\b\d+\.\d+\b/', $code, basename($fichier).' ne doit contenir aucun littéral décimal.');
        }
    }
}
