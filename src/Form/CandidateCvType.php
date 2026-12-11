<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\NotNull;

final class CandidateCvType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('document', FileType::class, [
            'label' => 'Document PDF',
            'help' => 'Format PDF uniquement. Taille maximale de 5 Mo.',
            'attr' => ['accept' => '.pdf,application/pdf'],
            'invalid_message' => 'Le fichier n’a pas pu être transféré.',
            'constraints' => [
                new NotNull(message: 'Sélectionnez un fichier PDF.'),
                new File(
                    maxSize: '5M',
                    extensions: ['pdf' => ['application/pdf']],
                    maxSizeMessage: 'Le fichier ne doit pas dépasser 5 Mo.',
                    extensionsMessage: 'Sélectionnez un fichier PDF valide.',
                    mimeTypesMessage: 'Sélectionnez un fichier PDF valide.',
                    uploadIniSizeErrorMessage: 'Le fichier dépasse la taille d’envoi autorisée.',
                    uploadErrorMessage: 'Le fichier n’a pas pu être transféré.',
                    disallowEmptyMessage: 'Le fichier est vide.',
                ),
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_protection' => true,
            'csrf_token_id' => 'candidate_cv_upload',
            'csrf_message' => 'Le formulaire a expiré. Veuillez réessayer.',
            'extra_fields_message' => 'Le formulaire contient des champs non autorisés.',
            'post_max_size_message' => 'Le fichier dépasse la taille d’envoi autorisée.',
        ]);
    }
}
