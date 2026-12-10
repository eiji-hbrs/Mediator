<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Product;
use App\Repository\ProductRepository;
use App\Service\CatalogOverview;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

final class CatalogController extends AbstractController
{
    public function __construct(
        private readonly CatalogOverview $overview,
        private readonly ProductRepository $products,
    ) {
    }

    /** Tous les produits actifs sur une page, en sections par groupe (filtre côté navigateur). */
    #[Route('/instruments', name: 'app_catalog', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('catalog/index.html.twig', [
            'groups' => $this->overview->groups(),
            'sections' => $this->overview->productsByGroup(),
        ]);
    }

    /** Le slug est décoratif : le produit est chargé par UUID ; un slug erroné redirige (301) vers l'URL canonique. */
    #[Route(
        '/produit/{id}/{slug}',
        name: 'app_product_show',
        requirements: ['id' => Requirement::UUID, 'slug' => '[a-z0-9-]*'],
        defaults: ['slug' => ''],
        methods: ['GET'],
    )]
    public function show(
        #[MapEntity(expr: 'repository.findActiveById(id)')] Product $product,
        string $slug,
    ): Response {
        if ($slug !== $product->getSlug()) {
            return $this->redirectToRoute('app_product_show', [
                'id' => $product->getId()->toRfc4122(),
                'slug' => $product->getSlug(),
            ], Response::HTTP_MOVED_PERMANENTLY);
        }

        return $this->render('catalog/show.html.twig', [
            'product' => $product,
            'related' => $this->products->findRelatedActive($product),
        ]);
    }
}
