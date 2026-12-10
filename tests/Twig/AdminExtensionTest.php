<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Controller\Admin\OrderTransitionController;
use App\Twig\AdminExtension;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/** Audit 11 I5 : l'identifiant du jeton CSRF des transitions a une source unique, le contrôleur. */
final class AdminExtensionTest extends KernelTestCase
{
    public function testLaFonctionRenvoieLIdentifiantDuControleur(): void
    {
        $id = '0192f3c4-8a5e-7b1a-9c3d-123456789abc';

        self::assertSame(OrderTransitionController::tokenId('ship', $id), (new AdminExtension())->transitionTokenId('ship', $id));
        self::assertSame('admin_order_ship_'.$id, (new AdminExtension())->transitionTokenId('ship', $id));
    }

    public function testLaFonctionTwigEstEnregistreeEtUtilisableDansUnGabarit(): void
    {
        self::bootKernel();
        $twig = self::getContainer()->get(Environment::class);

        $rendu = $twig->createTemplate("{{ admin_transition_token_id('refund', 'abc') }}")->render();

        self::assertSame(OrderTransitionController::tokenId('refund', 'abc'), $rendu);
    }
}
