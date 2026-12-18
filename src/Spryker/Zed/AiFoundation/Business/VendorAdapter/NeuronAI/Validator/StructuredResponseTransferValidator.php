<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Validator;

use Countable;
use Spryker\Shared\Kernel\Transfer\AbstractTransfer;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Exception\InvalidStructuredResponseException;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Reader\TransferMetadataReaderInterface;

class StructuredResponseTransferValidator implements StructuredResponseTransferValidatorInterface
{
    protected const string REASON_RESPONSE_IS_NOT_JSON = 'It is not a valid JSON object';

    protected const string REASON_PROPERTIES_ARE_MISSING = 'Missing or empty properties: %s';

    protected const string REASON_PROPERTIES_HAVE_WRONG_TYPE = 'Properties with a wrong type: %s';

    protected const string REASON_RESPONSE_IS_EMPTY = 'All properties are empty';

    public function __construct(protected TransferMetadataReaderInterface $transferMetadataReader)
    {
    }

    /**
     * @param array<int|string, mixed> $content
     *
     * @throws \Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Exception\InvalidStructuredResponseException
     */
    public function assertContentIsReadable(string $responseText, array $content): void
    {
        if ($content === [] && json_decode($responseText) === null) {
            throw new InvalidStructuredResponseException(static::REASON_RESPONSE_IS_NOT_JSON);
        }
    }

    /**
     * @param array<string> $optionalPropertyNames
     * @param array<string, array<string>> $propertiesWithWrongType
     *
     * @throws \Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Exception\InvalidStructuredResponseException
     */
    public function assertPropertiesAreValid(
        AbstractTransfer $transfer,
        array $optionalPropertyNames = [],
        array $propertiesWithWrongType = []
    ): void {
        $propertyValues = $this->getPropertyValues($transfer);
        $missingProperties = array_diff_key(
            $this->findMissingProperties($transfer, $propertyValues, $optionalPropertyNames),
            $this->indexByPropertyName($transfer, $propertiesWithWrongType),
        );
        $reasons = [];

        if ($missingProperties !== []) {
            $reasons[] = sprintf(static::REASON_PROPERTIES_ARE_MISSING, implode(', ', $missingProperties));
        }

        if ($propertiesWithWrongType !== []) {
            $reasons[] = sprintf(static::REASON_PROPERTIES_HAVE_WRONG_TYPE, implode(', ', array_merge(...array_values($propertiesWithWrongType))));
        }

        if ($reasons === [] && $optionalPropertyNames !== [] && array_filter($propertyValues, fn (mixed $propertyValue): bool => $this->hasContent($propertyValue)) === []) {
            $reasons[] = static::REASON_RESPONSE_IS_EMPTY;
        }

        if ($reasons !== []) {
            throw new InvalidStructuredResponseException(implode('. ', $reasons));
        }
    }

    /**
     * @param array<string, array<string>> $propertiesWithWrongType
     *
     * @return array<string, array<string>>
     */
    protected function indexByPropertyName(AbstractTransfer $transfer, array $propertiesWithWrongType): array
    {
        $propertyNameMap = $this->transferMetadataReader->getPropertyNameMap($transfer);
        $indexedProperties = [];

        foreach ($propertiesWithWrongType as $key => $propertyNames) {
            $indexedProperties[$propertyNameMap[$key]] = $propertyNames;
        }

        return $indexedProperties;
    }

    /**
     * @param array<string, mixed> $propertyValues
     * @param array<string> $optionalPropertyNames
     *
     * @return array<string, string>
     */
    protected function findMissingProperties(AbstractTransfer $transfer, array $propertyValues, array $optionalPropertyNames): array
    {
        $metadata = $this->transferMetadataReader->getPropertyMetadata($transfer);
        $missingProperties = [];

        foreach ($propertyValues as $propertyName => $propertyValue) {
            if (in_array($propertyName, $optionalPropertyNames, true) && $this->isOptionalPropertyValid($transfer, $propertyName, $metadata)) {
                continue;
            }

            if ($propertyValue === null) {
                $missingProperties[$propertyName] = $metadata[$propertyName]['name_underscore'];
            }

            if ($metadata[$propertyName]['is_collection'] && $propertyValue instanceof Countable && count($propertyValue) === 0) {
                $missingProperties[$propertyName] = sprintf('%s (empty collection)', $metadata[$propertyName]['name_underscore']);
            }
        }

        return $missingProperties;
    }

    /**
     * @param array<string, array<string, mixed>> $metadata
     */
    protected function isOptionalPropertyValid(AbstractTransfer $transfer, string $propertyName, array $metadata): bool
    {
        return !$metadata[$propertyName]['is_collection'] || $transfer->isPropertyModified($propertyName);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getPropertyValues(AbstractTransfer $transfer): array
    {
        $propertyValues = [];

        foreach ($this->transferMetadataReader->getPropertyMetadata($transfer) as $propertyName => $propertyMetadata) {
            $getterMethod = sprintf('get%s', str_replace('_', '', ucwords($propertyMetadata['name_underscore'], '_')));

            if (method_exists($transfer, $getterMethod)) {
                $propertyValues[$propertyName] = $transfer->$getterMethod();
            }
        }

        return $propertyValues;
    }

    protected function hasContent(mixed $propertyValue): bool
    {
        if (is_string($propertyValue)) {
            return trim($propertyValue) !== '';
        }

        if (is_countable($propertyValue)) {
            return count($propertyValue) > 0;
        }

        return $propertyValue !== null;
    }
}
