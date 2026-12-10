<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Container\ContainerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\UX\LiveComponent\EventListener\LiveComponentSubscriber;

/** Audit B3 : cookie de session durci et LiveActions ignorées sans les en-têtes des composants Live. */
final class SecuriteSessionEtLiveTest extends WebTestCase
{
    public function testLaConfigurationDuCookieDeSessionEstDurcie(): void
    {
        self::bootKernel();
        $options = self::getContainer()->getParameter('session.storage.options');

        self::assertTrue($options['cookie_httponly'], 'Le cookie de session doit être HttpOnly.');
        self::assertSame('lax', $options['cookie_samesite'], 'Le cookie de session doit être SameSite=Lax.');
        self::assertSame('auto', $options['cookie_secure'], 'Le cookie de session doit être Secure dès que la requête est en HTTPS (auto).');
    }

    /**
     * En environnement de test, le bundle désactive le contrôle (« testMode » dès que `test.client` existe) :
     * on instancie donc l'écouteur en mode production pour vérifier qu'une requête sans les en-têtes
     * Live n'est pas traitée comme une LiveAction (elle finit alors en 404 : aucune action n'est exécutée).
     *
     * @return iterable<string, array{0: array<string, string>, 1: bool}>
     */
    public static function entetes(): iterable
    {
        yield 'aucun en-tête (formulaire forgé)' => [[], false];
        yield 'Accept: text/html seul' => [['HTTP_ACCEPT' => 'text/html'], false];
        yield 'Accept Live sans X-Requested-With (CORS-safelisted)' => [['HTTP_ACCEPT' => 'application/vnd.live-component+html'], false];
        yield 'X-Requested-With sans Accept Live' => [['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'], false];
        yield 'en-têtes envoyés par le JavaScript du composant' => [['HTTP_ACCEPT' => 'application/vnd.live-component+html', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'], true];
    }

    /** @param array<string, string> $serveur */
    #[DataProvider('entetes')]
    public function testSeulUneRequeteAvecLesEnTetesLiveEstUneLiveAction(array $serveur, bool $attendu): void
    {
        $requete = Request::create('/_components/CartLive/clear', 'POST', [], [], [], $serveur);
        $requete->attributes->set('_live_component', 'CartLive');
        $requete->attributes->set('_live_action', 'clear');
        // Le contrôleur est « déjà résolu » : l'écouteur s'arrête juste après avoir marqué la requête comme Live.
        $requete->attributes->set('_controller', 'x');

        $conteneur = $this->createStub(ContainerInterface::class);
        $ecouteur = new LiveComponentSubscriber($conteneur, false);
        $ecouteur->onKernelRequest(new RequestEvent($this->createStub(HttpKernelInterface::class), $requete, HttpKernelInterface::MAIN_REQUEST));

        self::assertSame($attendu, true === $requete->attributes->get(LiveComponentSubscriber::LIVE_REQUEST_ATTRIBUTE, false));
    }
}
