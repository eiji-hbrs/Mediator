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
            ->add('firstName', TextType::class, ['label' => 'Prénom', 'empty_data' => '', 'attr' => ['autocomplete' => 'given-name', 'maxlength' => 100]])
            ->add('lastName', TextType::class, ['label' => 'Nom', 'empty_data' => '', 'attr' => ['autocomplete' => 'family-name', 'maxlength' => 100]])
            ->add('email', EmailType::class, ['label' => 'Adresse email', 'empty_data' => '', 'attr' => ['autocomplete' => 'email', 'maxlength' => 180]])
            ->add('phone', TelType::class, ['label' => 'Téléphone', 'required' => false, 'attr' => ['autocomplete' => 'tel', 'maxlength' => 30]])
            ->add('subject', EnumType::class, [
                'label' => 'Objet de votre demande',
                'class' => ContactSubject::class,
                'choice_label' => static fn (ContactSubject $s): string => $s->label(),
                'placeholder' => 'Choisir un objet',
            ])
            ->add('message', TextareaType::class, ['label' => 'Message', 'empty_data' => '', 'attr' => ['rows' => 6, 'maxlength' => 3000]])
            ->add('consent', CheckboxType::class, ['label' => 'J\'accepte que mes données soient utilisées uniquement pour répondre à ma demande.', 'required' => false])
            // Piège anti-robot : champ non mappé, masqué visuellement ; un humain ne le remplit jamais.
            ->add('website', TextType::class, ['mapped' => false, 'required' => false, 'label' => 'Ne pas remplir ce champ', 'attr' => ['tabindex' => -1, 'autocomplete' => 'off']]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ContactData::class]);
    }
}
