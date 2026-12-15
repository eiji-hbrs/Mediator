<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Audit 7 I1 : la déconnexion du back-office est un formulaire POST avec jeton (la route refuse le GET). */
final class DeconnexionAdminTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;
    use SupportAdminTrait;

    public function testLeMenuUtilisateurDuBackOfficeDeconnecteEnPost(): void
    {
        $client = self::createClient();
        $this->connecterAdmin($client);

        $crawler = $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('a[href*="/deconnexion"]'), 'Aucun lien GET de déconnexion.');
        $form = $crawler->filter('form[method="post"][action="/deconnexion"]');
        self::assertGreaterThanOrEqual(1, $form->count());
        self::assertCount($form->count(), $form->filter('input[name="_csrf_token"]'), 'Chaque formulaire porte son jeton.');

        $client->submit($form->first()->form());
        self::assertResponseRedirects('/');

        $client->request('GET', '/admin');
        self::assertResponseRedirects('/connexion');
    }
}
