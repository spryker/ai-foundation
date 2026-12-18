<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Validator;

use Spryker\Shared\Kernel\Transfer\AbstractTransfer;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Normalizer\StructuredResponseNormalizer;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Reader\TransferMetadataReaderInterface;
use TypeError;

class StructuredResponseTypeChecker implements StructuredResponseTypeCheckerInterface
{
    protected const string KEY_ITEMS = 'items';

    protected const string TYPE_ARRAY = 'array';

    /**
     * @var array<string>
     */
    protected const array SCALAR_TYPES = ['string', 'int', 'integer', 'float', 'double', 'bool', 'boolean'];

    public function __construct(protected TransferMetadataReaderInterface $transferMetadataReader)
    {
    }

    /**
     * @param array<int|string, mixed> $content
     *
     * @return array<string, array<string>>
     */
    public function findPropertiesWithWrongType(AbstractTransfer $transfer, array $content): array
    {
        $metadata = $this->transferMetadataReader->getPropertyMetadata($transfer);
        $propertyNameMap = $this->transferMetadataReader->getPropertyNameMap($transfer);
        $propertiesWithWrongType = [];

        foreach (array_intersect_key($content, $propertyNameMap) as $key => $value) {
            $propertyName = $propertyNameMap[$key];
            $wrongPropertyNames = $this->findWrongPropertyNames($transfer, $propertyName, $metadata[$propertyName], $value);

            if ($wrongPropertyNames !== []) {
                $propertiesWithWrongType[$key] = $wrongPropertyNames;
            }
        }

        return $propertiesWithWrongType;
    }

    /**
     * @param array<string, mixed> $propertyMetadata
     *
     * @return array<string>
     */
    protected function findWrongPropertyNames(AbstractTransfer $transfer, string $propertyName, array $propertyMetadata, mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        if ($propertyMetadata['is_transfer']) {
            return $this->findWrongNestedPropertyNames($propertyMetadata, $value);
        }

        return $this->isValueAccepted($transfer, $propertyName, $propertyMetadata, $value) ? [] : [$propertyMetadata['name_underscore']];
    }

    /**
     * @param array<string, mixed> $propertyMetadata
     *
     * @return array<string>
     */
    protected function findWrongNestedPropertyNames(array $propertyMetadata, mixed $value): array
    {
        $name = $propertyMetadata['name_underscore'];

        if (!is_array($value)) {
            return [$name];
        }

        $nestedTransfer = new $propertyMetadata['type']();
        assert($nestedTransfer instanceof AbstractTransfer);
        $wrongPropertyNames = [];

        foreach ($propertyMetadata['is_collection'] ? $value : [$value] as $item) {
            if (!is_array($item) || $this->isObjectDefinition($nestedTransfer, $item)) {
                return [$name];
            }

            foreach (array_merge(...array_values($this->findPropertiesWithWrongType($nestedTransfer, $item))) as $nestedName) {
                $wrongPropertyNames[] = sprintf('%s.%s', $name, $nestedName);
            }
        }

        return array_values(array_unique($wrongPropertyNames));
    }

    /**
     * @param array<string, mixed> $propertyMetadata
     */
    protected function isValueAccepted(AbstractTransfer $transfer, string $propertyName, array $propertyMetadata, mixed $value): bool
    {
        if (is_array($value)) {
            return !in_array($propertyMetadata['type'], static::SCALAR_TYPES, true) && !$this->isListDefinition($value);
        }

        $getterMethod = sprintf('get%s', ucfirst($propertyName));

        if (!method_exists($transfer, $getterMethod)) {
            return true;
        }

        try {
            (clone $transfer)->fromArray([$propertyName => $value])->$getterMethod();
        } catch (TypeError) {
            return false;
        }

        return true;
    }

    /**
     * @param array<int|string, mixed> $value
     */
    protected function isObjectDefinition(AbstractTransfer $transfer, array $value): bool
    {
        return is_array($value[StructuredResponseNormalizer::KEY_PROPERTIES] ?? null)
            && !isset($this->transferMetadataReader->getPropertyNameMap($transfer)[StructuredResponseNormalizer::KEY_PROPERTIES]);
    }

    /**
     * @param array<int|string, mixed> $value
     */
    protected function isListDefinition(array $value): bool
    {
        return ($value[StructuredResponseNormalizer::KEY_TYPE] ?? null) === static::TYPE_ARRAY
            && is_array($value[static::KEY_ITEMS] ?? null)
            && isset($value[static::KEY_ITEMS][StructuredResponseNormalizer::KEY_TYPE]);
    }
}
