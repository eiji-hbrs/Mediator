<?php

declare(strict_types=1);

/**
 * Réencode les photos d'instruments exportées de Stitch (design/stitch/<dossier>/screen.jpeg)
 * en images de galerie de démo.
 *
 * Usage (dans le conteneur php, depuis la racine du projet) :
 *     php fixtures/generate-gallery-images.php
 *
 * Sortie : fixtures/images/galerie/<sous-type>-<vue>.jpg (vue : face, profil, detail), largeur maximale
 * 1200 px, qualité 82, sans métadonnées (GD ne recopie ni EXIF ni profil). Les fichiers générés sont
 * versionnés ; AppStory les copie dans public/uploads/products/. Seuls de vrais JPEG sont acceptés.
 */

if (!extension_loaded('gd')) {
    fwrite(STDERR, "L'extension GD est requise.\n");
    exit(1);
}

const LARGEUR_MAX = 1200;
const QUALITE = 82;

// Dossier Stitch => [valeur de l'enum InstrumentType, vue]
$sources = [
    'lyre_4cordes' => ['lyre_4_cordes', 'face'],
    'lyre_4cordes_detail' => ['lyre_4_cordes', 'detail'],
    'lyre_4cordes_profil' => ['lyre_4_cordes', 'profil'],
    'lyre_7cordes_face' => ['lyre_7_cordes', 'face'],
    'lyre_7cordes_detail' => ['lyre_7_cordes', 'detail'],
    'lyre_7cordes_profil' => ['lyre_7_cordes', 'profil'],
    'lyre_8cordes' => ['lyre_8_cordes', 'face'],
    'lyre_8cordes_detail' => ['lyre_8_cordes', 'detail'],
    'lyre_8cordes_profil' => ['lyre_8_cordes', 'profil'],
    'ukulele_soprano' => ['ukulele_soprano', 'face'],
    'ukulele_soprano_detail' => ['ukulele_soprano', 'detail'],
    'ukulele_soprano_profil' => ['ukulele_soprano', 'profil'],
    'ukulele_concert_detail' => ['ukulele_concert', 'detail'],
    'ukulele_concert_profil' => ['ukulele_concert', 'profil'],
    'ukulele_tenor' => ['ukulele_tenor', 'face'],
    'ukulele_tenor_face' => ['ukulele_tenor', 'face2'],
    'ukulele_tenor_detail' => ['ukulele_tenor', 'detail'],
    'ukulele_tenor_profil' => ['ukulele_tenor', 'profil'],
    'luth_medieval' => ['luth_medieval', 'face'],
    'luth_medieval_detail' => ['luth_medieval', 'detail'],
    'luth_medieval_profil' => ['luth_medieval', 'profil'],
    'luth_renaissance_detail' => ['luth_renaissance', 'detail'],
    'luth_renaissance_profil' => ['luth_renaissance', 'profil'],
    'luth_baroque' => ['luth_baroque', 'face'],
    'luth_baroque_detail' => ['luth_baroque', 'detail'],
    'luth_baroque_profil' => ['luth_baroque', 'profil'],
    'guitare_classique_detail' => ['guitare_classique', 'detail'],
    'guitare_classique_profil' => ['guitare_classique', 'profil'],
    'inst_electric_guitar' => ['guitare_electrique', 'face'],
    'guitare_electrique_detail' => ['guitare_electrique', 'detail'],
    'guitare_electrique_profil' => ['guitare_electrique', 'profil'],
    'inst_bass_guitar' => ['basse', 'face'],
    'basse_electrique_detail' => ['basse', 'detail'],
    'basse_electrique_profil' => ['basse', 'profil'],
    'harpe_classique' => ['harpe_classique', 'face'],
    'harpe_classique_detail' => ['harpe_classique', 'detail'],
    'harpe_classique_profil' => ['harpe_classique', 'profil'],
    'harpe_celtique_detail' => ['harpe_celtique', 'detail'],
    'harpe_celtique_profil' => ['harpe_celtique', 'profil'],
    'harpe_chromatique' => ['harpe_chromatique', 'face'],
    'harpe_chromatique_detail' => ['harpe_chromatique', 'detail'],
    'harpe_chromatique_profil' => ['harpe_chromatique', 'profil'],
];

$racine = dirname(__DIR__);
$sortie = $racine.'/fixtures/images/galerie';
if (!is_dir($sortie) && !mkdir($sortie, 0775, true) && !is_dir($sortie)) {
    fwrite(STDERR, "Impossible de créer $sortie.\n");
    exit(1);
}

$total = 0;
foreach ($sources as $dossier => [$type, $vue]) {
    $source = sprintf('%s/design/stitch/%s/screen.jpeg', $racine, $dossier);
    $infos = is_file($source) ? getimagesize($source) : false;
    if (false === $infos || IMAGETYPE_JPEG !== $infos[2]) {
        fwrite(STDERR, "Ignoré (absent ou pas un JPEG) : $source\n");
        continue;
    }

    $image = imagecreatefromjpeg($source);
    if (false === $image) {
        fwrite(STDERR, "Lecture impossible : $source\n");
        continue;
    }
    [$largeur, $hauteur] = $infos;
    if ($largeur > LARGEUR_MAX) {
        $redim = imagescale($image, LARGEUR_MAX, (int) round($hauteur * LARGEUR_MAX / $largeur));
        if (false !== $redim) {
            $image = $redim;
        }
    }

    $cible = sprintf('%s/%s-%s.jpg', $sortie, $type, $vue);
    imagejpeg($image, $cible, QUALITE);
    $total += (int) filesize($cible);
    printf("%s (%dx%d) => %s\n", $dossier, $largeur, $hauteur, basename($cible));
}

printf("Total : %.1f Ko\n", $total / 1024);
