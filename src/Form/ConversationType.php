<?php

namespace App\Form;

use App\Entity\CandidateProfile;
use App\Entity\CompanyProfile;
use App\Entity\Conversation;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ConversationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('createdAt', null, [
                'widget' => 'single_text',
            ])
            ->add('candidate', EntityType::class, [
                'class' => CandidateProfile::class,
                'choice_label' => 'id',
            ])
            ->add('company', EntityType::class, [
                'class' => CompanyProfile::class,
                'choice_label' => 'id',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Conversation::class,
        ]);
    }
}
