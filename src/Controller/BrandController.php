<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\CatalogOverview;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class BrandController extends AbstractController
{
    public function __construct(private readonly CatalogOverview $overview)
    {
    }

    /** Maisons dérivées des produits actifs, par groupe ; ancres `#<slug-marque>`. */
    #[Route('/maisons', name: 'app_brands', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('brand/index.html.twig', [
            'groups' => $this->overview->groups(),
            'houses' => $this->overview->housesByGroup(),
        ]);
    }
}
