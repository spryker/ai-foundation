<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Mapper;

use Generated\Shared\Transfer\PromptMessageTransfer;
use Generated\Shared\Transfer\PromptResponseTransfer;
use Generated\Shared\Transfer\UsageTransfer;
use NeuronAI\Chat\Messages\Message;
use Spryker\Shared\Kernel\Transfer\AbstractTransfer;

interface NeuronAiMessageMapperInterface
{
    public function mapPromptMessageToProviderMessage(PromptMessageTransfer $promptMessageTransfer): Message;

    public function mapProviderResponseToPromptResponse(Message $message): PromptResponseTransfer;

    public function mapProviderMessageToPromptMessage(Message $message): PromptMessageTransfer;

    /**
     * @param array<\NeuronAI\Chat\Messages\Message> $messages
     *
     * @return array<\Generated\Shared\Transfer\PromptMessageTransfer>
     */
    public function mapProviderMessagesToPromptMessages(array $messages): array;

    /**
     * @return array<string, mixed>
     */
    public function mapTransferToStructuredResponseFormat(AbstractTransfer $structuredResponseTransfer): array;

    /**
     * @param array<string> $optionalPropertyNames
     */
    public function mapProviderStructuredResponseToTransfer(
        Message $message,
        AbstractTransfer $structuredResponseTransfer,
        array $optionalPropertyNames = []
    ): AbstractTransfer;

    /**
     * @param array<\NeuronAI\Chat\Messages\Usage|null> $usages
     */
    public function mapUsagesToUsageTransfer(array $usages): ?UsageTransfer;
}
