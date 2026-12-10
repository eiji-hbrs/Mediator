<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Product;
use App\Enum\InstrumentGroup;
use App\Enum\InstrumentType;
use App\Repository\ProductRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Vue d'ensemble du catalogue pour la navigation et les pages publiques : sections par groupe et maisons
 * (marques) par groupe. Les résultats sont mémorisés pour la durée de la requête : une seule requête SQL
 * par type de donnée, même si l'en-tête est rendu plusieurs fois.
 */
final class CatalogOverview implements ResetInterface
{
    /** Nombre maximal de maisons mises en avant sur l'accueil. */
    private const HOME_HOUSES = 6;

    /** @var array<string, list<array{name: string, slug: string, family: string}>>|null */
    private ?array $brandsByGroup = null;

    /** @var array<string, list<Product>>|null */
    private ?array $productsByGroup = null;

    public function __construct(
        private readonly ProductRepository $products,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @return list<InstrumentGroup> les 5 sections, dans l'ordre de l'enum */
    public function groups(): array
    {
        return InstrumentGroup::cases();
    }

    /**
     * Marques des produits actifs, par groupe (clé = valeur du groupe, tous les groupes présents).
     * `slug` = ancre ASCII de la marque sur `/maisons` ; `family` = valeur de la première famille du groupe
     * où la marque a un produit actif.
     *
     * @return array<string, list<array{name: string, slug: string, family: string}>>
     */
    public function brandsByGroup(): array
    {
        if (null !== $this->brandsByGroup) {
            return $this->brandsByGroup;
        }

        $resultat = [];
        foreach (InstrumentGroup::cases() as $groupe) {
            $resultat[$groupe->value] = [];
        }

        foreach ($this->products->findActiveBrandsByFamily() as $ligne) {
            $groupe = $ligne['family']->group()->value;
            // Les lignes sont triées par marque : une marque déjà présente dans le groupe est ignorée.
            foreach ($resultat[$groupe] as $existante) {
                if ($existante['name'] === $ligne['brand']) {
                    continue 2;
                }
            }
            $resultat[$groupe][] = [
                'name' => $ligne['brand'],
                'slug' => self::slug($ligne['brand']),
                'family' => $ligne['family']->value,
            ];
        }

        return $this->brandsByGroup = $resultat;
    }

    /**
     * Produits actifs du catalogue répartis par groupe (clé = valeur du groupe, tous les groupes présents),
     * triés par type puis nouveautés d'abord.
     *
     * @return array<string, list<Product>>
     */
    public function productsByGroup(): array
    {
        if (null !== $this->productsByGroup) {
            return $this->productsByGroup;
        }

        $resultat = [];
        foreach (InstrumentGroup::cases() as $groupe) {
            $resultat[$groupe->value] = [];
        }

        $produits = $this->products->findActiveForCatalog();
        if (\count($produits) >= ProductRepository::CATALOG_MAX_RESULTS) {
            // Le catalogue tient sur une page : au-delà du plafond, des produits ne sont plus affichés.
            $this->logger->warning('Catalogue tronqué : plafond de {max} produits actifs atteint.', ['max' => ProductRepository::CATALOG_MAX_RESULTS]);
        }

        foreach ($produits as $produit) {
            $groupe = $produit->getInstrumentFamily()?->group();
            if (null !== $groupe) {
                $resultat[$groupe->value][] = $produit;
            }
        }

        return $this->productsByGroup = $resultat;
    }

    /**
     * Maisons de la page `/maisons`, par groupe : types couverts et instruments du catalogue.
     * `anchorId` n'est renseigné qu'à la première occurrence d'une marque (une marque présente dans
     * plusieurs groupes apparaît dans chacun, mais l'ancre `#<slug>` reste unique dans la page).
     *
     * @return array<string, list<array{name: string, slug: string, anchorId: ?string, types: list<InstrumentType>, products: list<Product>}>>
     */
    public function housesByGroup(): array
    {
        $resultat = [];
        $ancresVues = [];

        foreach ($this->productsByGroup() as $groupe => $produits) {
            $maisons = [];
            foreach ($produits as $produit) {
                $nom = $produit->getBrand();
                $maisons[$nom]['products'][] = $produit;
                $type = $produit->getInstrumentType();
                if (null !== $type && !\in_array($type, $maisons[$nom]['types'] ?? [], true)) {
                    $maisons[$nom]['types'][] = $type;
                }
            }
            ksort($maisons, SORT_NATURAL | SORT_FLAG_CASE);

            $resultat[$groupe] = [];
            foreach ($maisons as $nom => $donnees) {
                $slug = self::slug((string) $nom);
                $resultat[$groupe][] = [
                    'name' => (string) $nom,
                    'slug' => $slug,
                    'anchorId' => isset($ancresVues[$slug]) ? null : $slug,
                    'types' => $donnees['types'] ?? [],
                    'products' => $donnees['products'],
                ];
                $ancresVues[$slug] = true;
            }
        }

        return $resultat;
    }

    /**
     * Aperçu des maisons pour l'accueil : 6 au plus, une par groupe d'abord, puis les suivantes de chaque groupe.
     *
     * @return list<array{name: string, slug: string, group: InstrumentGroup}>
     */
    public function homeHouses(): array
    {
        $parGroupe = $this->brandsByGroup();
        $resultat = [];
        $vues = [];

        for ($rang = 0; \count($resultat) < self::HOME_HOUSES; ++$rang) {
            $trouve = false;
            foreach (InstrumentGroup::cases() as $groupe) {
                $marque = $parGroupe[$groupe->value][$rang] ?? null;
                if (null === $marque) {
                    continue;
                }
                $trouve = true;
                if (isset($vues[$marque['slug']]) || \count($resultat) >= self::HOME_HOUSES) {
                    continue;
                }
                $vues[$marque['slug']] = true;
                $resultat[] = ['name' => $marque['name'], 'slug' => $marque['slug'], 'group' => $groupe];
            }
            if (!$trouve) {
                break;
            }
        }

        return $resultat;
    }

    public function reset(): void
    {
        $this->brandsByGroup = null;
        $this->productsByGroup = null;
    }

    private static function slug(string $texte): string
    {
        return strtolower((new AsciiSlugger('fr'))->slug($texte)->toString());
    }
}
