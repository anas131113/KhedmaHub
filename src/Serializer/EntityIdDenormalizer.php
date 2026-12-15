<?php

namespace App\Serializer;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * Lets API payloads reference related entities by id, e.g. {"categoryId": 1, "skillIds": [1, 2]}.
 *
 * It handles every nested entity reference, not only integer ones: anything but an integer id
 * ("1 OR 1=1", an object...) is a 400 validation error. Otherwise Symfony's object denormalizer
 * would build an empty, unsaved entity from it, which later fails as a 500.
 */
final class EntityIdDenormalizer implements DenormalizerInterface
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): object
    {
        if (!\is_int($data)) {
            throw NotNormalizableValueException::createForUnexpectedDataType(
                'This value should be an integer id.',
                $data,
                ['int'],
                $context['deserialization_path'] ?? null,
                true,
            );
        }

        $entity = $this->entityManager->find($type, $data);

        if (null === $entity) {
            throw NotNormalizableValueException::createForUnexpectedDataType(
                sprintf('No %s found with id %d.', substr(strrchr($type, '\\'), 1), $data),
                $data,
                ['int'],
                $context['deserialization_path'] ?? null,
                true,
            );
        }

        return $entity;
    }

    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        // Nested references only (they have a deserialization path); the root object being
        // populated from the request body is left to the object normalizer.
        return str_starts_with($type, 'App\\Entity\\')
            && (\is_int($data) || isset($context['deserialization_path']));
    }

    public function getSupportedTypes(?string $format): array
    {
        // Not cacheable: the decision depends on the data, not only on the type.
        return ['object' => false];
    }
}
