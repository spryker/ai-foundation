<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Reader;

use ReflectionClass;
use Spryker\Shared\Kernel\Transfer\AbstractTransfer;

class TransferMetadataReader implements TransferMetadataReaderInterface
{
    protected const string PROPERTY_TRANSFER_METADATA = 'transferMetadata';

    protected const string PROPERTY_TRANSFER_PROPERTY_NAME_MAP = 'transferPropertyNameMap';

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getPropertyMetadata(AbstractTransfer $transfer): array
    {
        return $this->readProperty($transfer, static::PROPERTY_TRANSFER_METADATA);
    }

    /**
     * @return array<string, string>
     */
    public function getPropertyNameMap(AbstractTransfer $transfer): array
    {
        return $this->readProperty($transfer, static::PROPERTY_TRANSFER_PROPERTY_NAME_MAP);
    }

    /**
     * @return array<string, mixed>
     */
    protected function readProperty(AbstractTransfer $transfer, string $propertyName): array
    {
        return (new ReflectionClass($transfer))->getProperty($propertyName)->getValue($transfer);
    }
}
