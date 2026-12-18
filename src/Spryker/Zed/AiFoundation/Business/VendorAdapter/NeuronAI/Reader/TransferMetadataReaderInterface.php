<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Reader;

use Spryker\Shared\Kernel\Transfer\AbstractTransfer;

interface TransferMetadataReaderInterface
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function getPropertyMetadata(AbstractTransfer $transfer): array;

    /**
     * @return array<string, string>
     */
    public function getPropertyNameMap(AbstractTransfer $transfer): array;
}
