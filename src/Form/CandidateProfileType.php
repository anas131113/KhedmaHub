<?php

namespace App\Form;

use App\Entity\CandidateProfile;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;

final class CandidateProfileType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('bio', TextareaType::class, [
                'label' => 'Biographie',
                'required' => false,
                'help' => '2 000 caractères maximum.',
                'attr' => ['rows' => 6, 'maxlength' => 2000],
                'constraints' => [
                    new Length(max: 2000, maxMessage: 'La biographie ne peut pas dépasser {{ limit }} caractères.'),
                ],
            ])
            ->add('location', TextType::class, [
                'label' => 'Localisation',
                'required' => false,
                'attr' => ['maxlength' => 255],
                'constraints' => [
                    new Length(max: 255, maxMessage: 'La localisation ne peut pas dépasser {{ limit }} caractères.'),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => CandidateProfile::class,
            'csrf_protection' => true,
            'csrf_token_id' => 'candidate_profile_edit',
            'csrf_message' => 'Le formulaire a expiré. Veuillez réessayer.',
            'allow_extra_fields' => false,
            'extra_fields_message' => 'Le formulaire contient des champs non autorisés.',
        ]);
    }
}
