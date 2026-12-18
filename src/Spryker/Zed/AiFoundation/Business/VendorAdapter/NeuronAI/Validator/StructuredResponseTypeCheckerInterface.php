<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Validator;

use Spryker\Shared\Kernel\Transfer\AbstractTransfer;

interface StructuredResponseTypeCheckerInterface
{
    /**
     * @param array<int|string, mixed> $content
     *
     * @return array<string, array<string>> Keys are the keys of the content, values are the names of the properties with a wrong type.
     */
    public function findPropertiesWithWrongType(AbstractTransfer $transfer, array $content): array;
}
