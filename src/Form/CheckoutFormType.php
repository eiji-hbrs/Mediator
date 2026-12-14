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
use Symfony\Component\Translation\LocaleSwitcher;

final class CheckoutFormType extends AbstractType
{
    public function __construct(private readonly LocaleSwitcher $localeSwitcher)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Liste restreinte aux pays desservis ; la contrainte Choice du DTO refuse tout autre code. Noms dans la langue courante.
        $pays = [];
        foreach (CheckoutData::COUNTRIES as $code) {
            $pays[Countries::getName($code, $this->localeSwitcher->getLocale())] = $code;
        }

        $builder
            ->add('fullName', TextType::class, ['label' => 'form.checkout.full_name', 'attr' => ['autocomplete' => 'name']])
            ->add('street', TextType::class, ['label' => 'form.checkout.street', 'attr' => ['autocomplete' => 'address-line1']])
            ->add('streetComplement', TextType::class, [
                'label' => 'form.checkout.street_complement',
                'required' => false,
                'attr' => ['autocomplete' => 'address-line2'],
            ])
            ->add('postalCode', TextType::class, ['label' => 'form.checkout.postal_code', 'attr' => ['autocomplete' => 'postal-code']])
            ->add('city', TextType::class, ['label' => 'form.checkout.city', 'attr' => ['autocomplete' => 'address-level2']])
            ->add('countryCode', ChoiceType::class, ['label' => 'form.checkout.country', 'choices' => $pays, 'choice_translation_domain' => false])
            ->add('cartFingerprint', HiddenType::class);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => CheckoutData::class]);
    }
}
