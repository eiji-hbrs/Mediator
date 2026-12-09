<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\User;
use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/** Aides communes aux tests du back-office EasyAdmin. */
trait SupportAdminTrait
{
    /**
     * URL d'une action CRUD EasyAdmin : routes « admin_{entite}_{action} » (index, new, edit, delete, detail).
     * L'identifiant passe par le paramètre de route « entityId ».
     */
    private function urlAdmin(string $entite, string $action, ?string $id = null): string
    {
        $route = sprintf('admin_%s_%s', $entite, $action);
        $parametres = null === $id ? [] : ['entityId' => $id];

        return self::getContainer()->get('router')->generate($route, $parametres);
    }

    /** Connecte un administrateur de test (ROLE_ADMIN). */
    private function connecterAdmin(KernelBrowser $client): User
    {
        $admin = UserFactory::new()->admin()->create();
        $client->loginUser($admin);

        return $admin;
    }
}
