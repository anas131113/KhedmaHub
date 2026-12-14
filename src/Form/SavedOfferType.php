<?php

namespace App\Form;

use App\Entity\CandidateProfile;
use App\Entity\JobOffer;
use App\Entity\SavedOffer;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class SavedOfferType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('savedAt', null, [
                'widget' => 'single_text',
            ])
            ->add('candidate', EntityType::class, [
                'class' => CandidateProfile::class,
                'choice_label' => 'id',
            ])
            ->add('jobOffer', EntityType::class, [
                'class' => JobOffer::class,
                'choice_label' => 'id',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SavedOffer::class,
        ]);
    }
}
