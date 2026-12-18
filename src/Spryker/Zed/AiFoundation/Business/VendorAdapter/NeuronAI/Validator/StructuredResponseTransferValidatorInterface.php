<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Validator;

use Spryker\Shared\Kernel\Transfer\AbstractTransfer;

interface StructuredResponseTransferValidatorInterface
{
    /**
     * @param array<int|string, mixed> $content
     *
     * @throws \Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Exception\InvalidStructuredResponseException
     */
    public function assertContentIsReadable(string $responseText, array $content): void;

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
    ): void;
}
