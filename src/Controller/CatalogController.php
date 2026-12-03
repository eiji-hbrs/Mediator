<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\CatalogQuery;
use App\Entity\Product;
use App\Repository\ProductRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

final class CatalogController extends AbstractController
{
    private const PER_PAGE = 12;

    public function __construct(private readonly ProductRepository $products)
    {
    }

    #[Route('/', name: 'app_catalog', methods: ['GET'])]
    public function index(#[MapQueryString] ?CatalogQuery $query = null): Response
    {
        $query ??= new CatalogQuery();

        return $this->render('catalog/index.html.twig', [
            'page' => $this->products->findActivePage($query->famille, $query->page, self::PER_PAGE),
            'famille' => $query->famille,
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

        return $this->render('catalog/show.html.twig', ['product' => $product]);
    }
}
