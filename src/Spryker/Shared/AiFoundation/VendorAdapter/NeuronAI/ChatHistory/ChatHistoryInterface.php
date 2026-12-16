<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace Spryker\Shared\AiFoundation\VendorAdapter\NeuronAI\ChatHistory;

use NeuronAI\Chat\Messages\Message;

interface ChatHistoryInterface
{
    public function addMessage(Message $message): static;

    /**
     * @return array<\NeuronAI\Chat\Messages\Message>
     */
    public function getMessages(): array;

    public function flushAll(): static;
}
