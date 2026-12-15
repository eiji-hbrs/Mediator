<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

/** Audit 11 I3 : les routes du kit d'interface d'EasyAdmin n'existent qu'avec kernel.debug (préproduction : APP_DEBUG=0). */
final class UiKitHorsDebugTest extends KernelTestCase
{
    /** @return list<string> */
    private function routesUiKit(bool $debug): array
    {
        self::bootKernel(['environment' => 'test', 'debug' => $debug]);
        $routes = [];
        foreach (self::getContainer()->get(RouterInterface::class)->getRouteCollection() as $nom => $route) {
            if (str_contains($nom, 'ui_kit') || str_contains($route->getPath(), '_ea_ui_kit')) {
                $routes[] = $nom;
            }
        }
        self::ensureKernelShutdown();

        return $routes;
    }

    public function testAucuneRouteDuKitSansDebug(): void
    {
        self::assertSame([], $this->routesUiKit(false));
    }

    public function testLesRoutesDuKitExistentEnDebug(): void
    {
        // Garde-fou du test : si le bundle ne les enregistrait plus du tout, le test précédent ne prouverait rien.
        self::assertNotSame([], $this->routesUiKit(true));
    }
}
