<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\ContactData;
use App\Enum\ContactSubject;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ContactFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, ['label' => 'form.contact.first_name', 'empty_data' => '', 'attr' => ['autocomplete' => 'given-name', 'maxlength' => 100]])
            ->add('lastName', TextType::class, ['label' => 'form.contact.last_name', 'empty_data' => '', 'attr' => ['autocomplete' => 'family-name', 'maxlength' => 100]])
            ->add('email', EmailType::class, ['label' => 'form.contact.email', 'empty_data' => '', 'attr' => ['autocomplete' => 'email', 'maxlength' => 180]])
            ->add('phone', TelType::class, ['label' => 'form.contact.phone', 'required' => false, 'attr' => ['autocomplete' => 'tel', 'maxlength' => 30]])
            ->add('subject', EnumType::class, [
                'label' => 'form.contact.subject',
                'class' => ContactSubject::class,
                // Libellés d'enum traduisibles (ContactSubject implémente TranslatableInterface) : EnumType les traduit lui-même.
                'placeholder' => 'form.contact.subject_placeholder',
            ])
            ->add('message', TextareaType::class, ['label' => 'form.contact.message', 'empty_data' => '', 'attr' => ['rows' => 6, 'maxlength' => 3000]])
            ->add('consent', CheckboxType::class, ['label' => 'form.contact.consent', 'required' => false])
            // Piège anti-robot : champ non mappé, masqué visuellement ; un humain ne le remplit jamais.
            ->add('website', TextType::class, ['mapped' => false, 'required' => false, 'label' => 'form.contact.trap', 'attr' => ['tabindex' => -1, 'autocomplete' => 'off']]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ContactData::class]);
    }
}
