<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\CheckoutData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Intl\Countries;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class CheckoutFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Liste restreinte aux pays desservis ; la contrainte Choice du DTO refuse tout autre code.
        $pays = [];
        foreach (CheckoutData::COUNTRIES as $code) {
            $pays[Countries::getName($code, 'fr')] = $code;
        }

        $builder
            ->add('fullName', TextType::class, ['label' => 'Nom du destinataire', 'attr' => ['autocomplete' => 'name']])
            ->add('street', TextType::class, ['label' => 'Rue et numéro', 'attr' => ['autocomplete' => 'address-line1']])
            ->add('streetComplement', TextType::class, [
                'label' => 'Complément d\'adresse (facultatif)',
                'required' => false,
                'attr' => ['autocomplete' => 'address-line2'],
            ])
            ->add('postalCode', TextType::class, ['label' => 'Code postal', 'attr' => ['autocomplete' => 'postal-code']])
            ->add('city', TextType::class, ['label' => 'Ville', 'attr' => ['autocomplete' => 'address-level2']])
            ->add('countryCode', ChoiceType::class, ['label' => 'Pays', 'choices' => $pays])
            ->add('cartFingerprint', HiddenType::class);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => CheckoutData::class]);
    }
}
