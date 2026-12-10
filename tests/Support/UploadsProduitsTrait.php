<?php

declare(strict_types=1);

namespace App\Tests\Support;

/**
 * Suivi de `public/uploads/products/` : instantané avant le test, nettoyage des seuls fichiers apparus pendant le test.
 * À utiliser avec FichiersImageTrait ; appeler memoriserUploads() après la création du client.
 */
trait UploadsProduitsTrait
{
    /** @var list<string> */
    private array $uploadsAvant = [];

    private function dossierUploads(): string
    {
        return dirname(__DIR__, 2).'/public/uploads/products';
    }

    /** @return list<string> */
    private function listerUploads(): array
    {
        $liste = array_values(array_diff(scandir($this->dossierUploads()) ?: [], ['.', '..']));
        sort($liste);

        return $liste;
    }

    private function memoriserUploads(): void
    {
        // Le dossier n'est pas versionné (public/uploads/ ignoré) : on le crée s'il manque (clone propre, CI).
        if (!is_dir($this->dossierUploads())) {
            mkdir($this->dossierUploads(), 0o775, true);
        }
        $this->uploadsAvant = $this->listerUploads();
    }

    /** Dépose un vrai PNG dans le dossier des uploads (fichier « existant » d'une image) et renvoie son nom. */
    private function poserFichierExistant(string $nom): string
    {
        $chemin = $this->dossierUploads().'/'.$nom;
        imagepng(imagecreatetruecolor(12, 12), $chemin);

        return $nom;
    }

    private function fichierPresent(string $nom): bool
    {
        return is_file($this->dossierUploads().'/'.$nom);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->dossierUploads())) {
            foreach (array_diff($this->listerUploads(), $this->uploadsAvant) as $fichier) {
                @unlink($this->dossierUploads().'/'.$fichier);
            }
        }
        if (method_exists($this, 'nettoyerImages')) {
            $this->nettoyerImages();
        }

        parent::tearDown();
    }
}
