<?php

namespace App\Controller\Api;

use App\Exception\ApiValidationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Serializer\Exception\PartialDenormalizationException;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

abstract class AbstractApiController extends AbstractController
{
    public function __construct(
        private readonly DenormalizerInterface $denormalizer,
        private readonly ValidatorInterface $validator,
        #[Autowire(service: 'serializer.name_converter.metadata_aware')]
        private readonly NameConverterInterface $nameConverter,
    ) {
    }

    /**
     * Copies the JSON body onto $object, then validates it.
     *
     * Only the fields present in the body, and writable in the given groups, are changed.
     *
     * @param list<string> $groups
     *
     * @throws ApiValidationException rendered as a 400 JSON response
     */
    protected function hydrate(Request $request, object $object, array $groups = []): void
    {
        $context = $groups ? [AbstractNormalizer::GROUPS => $groups] : [];
        $errors = [];

        try {
            $this->denormalizer->denormalize($request->toArray(), $object::class, 'json', $context + [
                AbstractNormalizer::OBJECT_TO_POPULATE => $object,
                DenormalizerInterface::COLLECT_DENORMALIZATION_ERRORS => true,
            ]);
        } catch (PartialDenormalizationException $exception) {
            foreach ($exception->getErrors() as $error) {
                $field = $this->fieldName((string) $error->getPath(), $object, $context);
                $errors[$field][] = $error->canUseMessageForUser()
                    ? $error->getMessage()
                    : 'This value has an invalid type or format.';
            }

            throw new ApiValidationException($errors);
        }

        foreach ($this->validator->validate($object) as $violation) {
            $field = $this->fieldName($violation->getPropertyPath(), $object, $context);
            $errors[$field][] = (string) $violation->getMessage();
        }

        if ($errors) {
            throw new ApiValidationException($errors);
        }
    }

    /**
     * Refuses any body field that is not explicitly allowed, rather than silently ignoring it,
     * so a client never believes it changed something like an id, an owner or a status.
     *
     * @param list<string> $allowed
     *
     * @throws ApiValidationException rendered as a 400 JSON response
     */
    protected function rejectUnknownFields(Request $request, array $allowed): void
    {
        $data = $request->toArray();
        $errors = [];

        foreach (array_keys($data) as $field) {
            if (!\in_array($field, $allowed, true)) {
                $errors[(string) $field][] = sprintf('This field cannot be changed here. Allowed fields: %s.', implode(', ', $allowed));
            }
        }

        if (!$data) {
            $errors['body'][] = sprintf('Send at least one of: %s.', implode(', ', $allowed));
        }

        if ($errors) {
            throw new ApiValidationException($errors);
        }
    }

    /**
     * Translates a property path into the name used in the JSON body ("skills[0]" => "skillIds[0]").
     */
    private function fieldName(string $path, object $object, array $context): string
    {
        return preg_replace_callback(
            '/^\w+/',
            fn (array $match) => $this->nameConverter->normalize($match[0], $object::class, 'json', $context),
            $path,
        );
    }
}
