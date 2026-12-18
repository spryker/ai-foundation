<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Exception;

use InvalidArgumentException;

class InvalidStructuredResponseException extends InvalidArgumentException
{
    protected const string MESSAGE_TEMPLATE = 'Failed to map structured response to transfer. %s';

    public function __construct(protected string $reason)
    {
        parent::__construct(sprintf(static::MESSAGE_TEMPLATE, $reason));
    }

    public function getReason(): string
    {
        return $this->reason;
    }
}
