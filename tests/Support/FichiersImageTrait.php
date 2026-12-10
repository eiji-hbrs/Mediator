<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpFoundation\File\File;

/** Fabrique des fichiers image de test dans un dossier temporaire du scratchpad `var/`, nettoyé en fin de test. */
trait FichiersImageTrait
{
    private ?string $dossierImages = null;

    private function dossierImages(): string
    {
        if (null === $this->dossierImages) {
            $this->dossierImages = dirname(__DIR__, 2).'/var/images-test-'.bin2hex(random_bytes(6));
            mkdir($this->dossierImages, 0777, true);
        }

        return $this->dossierImages;
    }

    private function nettoyerImages(): void
    {
        if (null === $this->dossierImages) {
            return;
        }
        foreach (glob($this->dossierImages.'/*') ?: [] as $fichier) {
            @unlink($fichier);
        }
        @rmdir($this->dossierImages);
        $this->dossierImages = null;
    }

    private function imagePng(int $largeur = 20, int $hauteur = 20, string $nom = 'photo.png'): File
    {
        $chemin = $this->dossierImages().'/'.$nom;
        imagepng(imagecreatetruecolor($largeur, $hauteur), $chemin);

        return new File($chemin);
    }

    private function imageJpeg(): File
    {
        $chemin = $this->dossierImages().'/photo.jpg';
        imagejpeg(imagecreatetruecolor(20, 20), $chemin);

        return new File($chemin);
    }

    private function imageWebp(): File
    {
        $chemin = $this->dossierImages().'/photo.webp';
        imagewebp(imagecreatetruecolor(20, 20), $chemin);

        return new File($chemin);
    }

    private function imageGif(): File
    {
        $chemin = $this->dossierImages().'/photo.gif';
        imagegif(imagecreatetruecolor(20, 20), $chemin);

        return new File($chemin);
    }

    /** PNG valide dont la taille dépasse 2 Mo (bourrage après les données image). */
    private function imageTropLourde(): File
    {
        $chemin = $this->dossierImages().'/lourde.png';
        imagepng(imagecreatetruecolor(20, 20), $chemin);
        file_put_contents($chemin, str_repeat("\0", 2 * 1024 * 1024 + 1024), FILE_APPEND);

        return new File($chemin);
    }

    private function fichierTexte(string $nom = 'faux.jpg'): File
    {
        $chemin = $this->dossierImages().'/'.$nom;
        file_put_contents($chemin, '<?php echo 1;');

        return new File($chemin);
    }

    private function imageTronquee(): File
    {
        $chemin = $this->dossierImages().'/tronquee.png';
        $image = imagecreatetruecolor(300, 300);
        for ($i = 0; $i < 3000; ++$i) {
            imagesetpixel($image, random_int(0, 299), random_int(0, 299), random_int(0, 0xFFFFFF));
        }
        imagepng($image, $chemin, 0);
        file_put_contents($chemin, substr((string) file_get_contents($chemin), 0, (int) (filesize($chemin) / 2)));

        return new File($chemin);
    }
}
