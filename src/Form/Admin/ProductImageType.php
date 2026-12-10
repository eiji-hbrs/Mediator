<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\ProductImage;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Vich\UploaderBundle\Form\Type\VichImageType;

/**
 * Une image de galerie : fichier (contraintes dans `ProductImageFile`), texte alternatif et ordre d'affichage.
 * La suppression se fait par la collection (orphanRemoval), jamais par le champ Vich.
 */
final class ProductImageType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('imageFile', VichImageType::class, [
                'label' => 'Fichier',
                'required' => false,
                'allow_delete' => false,
                'download_uri' => false,
                'attr' => ['accept' => 'image/png, image/jpeg, image/webp'],
            ])
            ->add('alt', TextType::class, [
                'label' => 'Texte alternatif',
                'required' => false,
                'attr' => ['maxlength' => 150],
            ])
            ->add('position', IntegerType::class, [
                'label' => 'Ordre (0 à 99)',
                'required' => false,
                // Vide = 0 : le setter attend un int, jamais null.
                'empty_data' => '0',
                'attr' => ['min' => 0, 'max' => 99],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ProductImage::class,
        ]);
    }
}
