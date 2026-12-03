<?php

declare(strict_types=1);

/**
 * Génère les images de remplacement du catalogue de démo (2 par famille d'instrument).
 *
 * Usage (dans le conteneur php, depuis la racine du projet) :
 *     php fixtures/generate-demo-images.php
 *
 * Sortie : fixtures/images/<famille>-1.jpg et <famille>-2.jpg (800x800, JPEG, quelques Ko).
 * Les fichiers générés sont versionnés ; AppStory les copie dans public/uploads/products/.
 * Aucune dépendance autre que l'extension GD (avec JPEG) : aucun téléchargement.
 */

if (!extension_loaded('gd')) {
    fwrite(STDERR, "L'extension GD est requise.\n");
    exit(1);
}

const TAILLE = 800;
const ECHELLE_TEXTE = 4;

// Valeur de l'enum InstrumentFamily => [libellé, couleur de fond RGB]
$familles = [
    'lyre' => ['Lyre', [122, 90, 60]],
    'ukulele' => ['Ukulélé', [200, 130, 50]],
    'luth' => ['Luth', [140, 70, 50]],
    'guitare_classique' => ['Guitare classique', [160, 110, 70]],
    'guitare_electrique' => ['Guitare électrique', [150, 40, 50]],
    'basse' => ['Basse', [40, 70, 110]],
    'harpe' => ['Harpe', [60, 110, 90]],
];

$destination = __DIR__.'/images';
if (!is_dir($destination) && !mkdir($destination, 0775, true) && !is_dir($destination)) {
    fwrite(STDERR, "Impossible de créer $destination\n");
    exit(1);
}

/** Écrit un texte centré, agrandi (police GD intégrée, ISO-8859-1, mise à l'échelle). */
function ecrireTexte(GdImage $image, string $texte, int $y, int $couleur): void
{
    $texte = mb_convert_encoding($texte, 'ISO-8859-1', 'UTF-8');
    $largeur = imagefontwidth(5) * strlen($texte);
    $hauteur = imagefontheight(5);
    $calque = imagecreatetruecolor($largeur, $hauteur);
    imagefill($calque, 0, 0, imagecolorallocate($calque, 0, 0, 0));
    imagestring($calque, 5, 0, 0, $texte, imagecolorallocate($calque, 255, 255, 255));

    $cibleL = $largeur * ECHELLE_TEXTE;
    $cibleH = $hauteur * ECHELLE_TEXTE;
    $x = intdiv(TAILLE - $cibleL, 2);
    // Le blanc du calque sert de masque : on copie uniquement les pixels clairs.
    $masque = imagecreatetruecolor($cibleL, $cibleH);
    imagecopyresampled($masque, $calque, 0, 0, 0, 0, $cibleL, $cibleH, $largeur, $hauteur);
    for ($px = 0; $px < $cibleL; ++$px) {
        for ($py = 0; $py < $cibleH; ++$py) {
            $intensite = (imagecolorat($masque, $px, $py) & 0xFF) / 255;
            if ($intensite > 0.5) {
                imagesetpixel($image, $x + $px, $y + $py, $couleur);
            }
        }
    }
}

foreach ($familles as $valeur => [$libelle, [$r, $v, $b]]) {
    foreach ([1, 2] as $variante) {
        $image = imagecreatetruecolor(TAILLE, TAILLE);
        // La variante 2 est plus sombre et porte un cadre, pour distinguer les deux visuels.
        $coef = 1 === $variante ? 1.0 : 0.7;
        imagefill($image, 0, 0, imagecolorallocate($image, (int) ($r * $coef), (int) ($v * $coef), (int) ($b * $coef)));

        $clair = imagecolorallocate($image, 245, 240, 230);
        if (2 === $variante) {
            imagesetthickness($image, 8);
            imagerectangle($image, 40, 40, TAILLE - 40, TAILLE - 40, $clair);
        }
        // Table d'harmonie stylisée : une ellipse claire translucide.
        imagefilledellipse($image, TAILLE / 2, 330, 360, 360, imagecolorallocatealpha($image, 245, 240, 230, 100));

        ecrireTexte($image, $libelle, 520, $clair);
        ecrireTexte($image, 'Démonstration', 640, imagecolorallocate($image, 220, 210, 195));

        $fichier = sprintf('%s/%s-%d.jpg', $destination, $valeur, $variante);
        imagejpeg($image, $fichier, 80);
        printf("%s (%d Ko)\n", $fichier, (int) ceil(filesize($fichier) / 1024));
    }
}
