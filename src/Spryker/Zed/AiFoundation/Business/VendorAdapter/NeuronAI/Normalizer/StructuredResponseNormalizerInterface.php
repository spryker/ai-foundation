<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Normalizer;

use NeuronAI\Chat\Messages\Message;
use Spryker\Shared\Kernel\Transfer\AbstractTransfer;

interface StructuredResponseNormalizerInterface
{
    public function normalize(Message $message, AbstractTransfer $structuredResponseTransfer): Message;
}
