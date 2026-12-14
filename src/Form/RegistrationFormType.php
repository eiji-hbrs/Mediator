<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\RegistrationData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class RegistrationFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, ['label' => 'form.registration.first_name', 'empty_data' => '', 'attr' => ['autocomplete' => 'given-name']])
            ->add('lastName', TextType::class, ['label' => 'form.registration.last_name', 'empty_data' => '', 'attr' => ['autocomplete' => 'family-name']])
            ->add('email', EmailType::class, ['label' => 'form.registration.email', 'empty_data' => '', 'attr' => ['autocomplete' => 'email']])
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'first_options' => ['label' => 'form.registration.password', 'attr' => ['autocomplete' => 'new-password']],
                'second_options' => ['label' => 'form.registration.password_confirm', 'attr' => ['autocomplete' => 'new-password']],
                // Clé du domaine « validators » (le message d'invalidité est traduit par le validateur).
                'invalid_message' => 'registration.password.mismatch',
                // Deux champs vides donnent null (RepeatedType) : on le ramène à '' pour que NotBlank réponde
                // au lieu d'une erreur 500 sur la propriété typée string.
                'setter' => static function (RegistrationData $data, ?string $valeur): void {
                    $data->plainPassword = $valeur ?? '';
                },
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => RegistrationData::class]);
    }
}
