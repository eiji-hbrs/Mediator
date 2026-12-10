<?php

declare(strict_types=1);

namespace App\Form\Admin;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Une paire libellé / valeur (point fort ou caractéristique). Les données restent des tableaux `{label, value}` :
 * le formulaire ne crée pas d'objet, la normalisation et la validation sont celles de l'entité `Product`.
 */
final class LabelValueType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('label', TextType::class, [
                'label' => 'Libellé',
                'required' => false,
                'attr' => ['maxlength' => $options['label_max_length']],
            ])
            ->add('value', TextType::class, [
                'label' => 'Valeur',
                'required' => false,
                'attr' => ['maxlength' => $options['value_max_length']],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'label_max_length' => 40,
            'value_max_length' => 120,
        ]);
        $resolver->setAllowedTypes('label_max_length', 'int');
        $resolver->setAllowedTypes('value_max_length', 'int');
    }
}
