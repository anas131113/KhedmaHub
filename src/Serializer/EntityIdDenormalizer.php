<?php

namespace App\Serializer;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * Lets API payloads reference related entities by id, e.g. {"categoryId": 1, "skillIds": [1, 2]}.
 */
final class EntityIdDenormalizer implements DenormalizerInterface
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): object
    {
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
        return \is_int($data) && str_starts_with($type, 'App\\Entity\\');
    }

    public function getSupportedTypes(?string $format): array
    {
        // Not cacheable: the decision depends on the data, not only on the type.
        return ['object' => false];
    }
}
