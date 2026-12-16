<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace Spryker\Shared\AiFoundation\VendorAdapter\NeuronAI\ChatHistory;

use NeuronAI\Chat\History\HistoryTrimmerInterface;
use NeuronAI\Chat\Messages\Message;
use NeuronAI\Chat\Messages\MessageDeserializer;

abstract class AbstractChatHistory implements ChatHistoryInterface
{
    /**
     * @var array<\NeuronAI\Chat\Messages\Message>
     */
    protected array $history = [];

    public function __construct(
        protected int $contextWindow,
        protected HistoryTrimmerInterface $historyTrimmer,
        protected MessageDeserializer $messageDeserializer
    ) {
    }

    /**
     * @param array<\NeuronAI\Chat\Messages\Message> $messages
     */
    abstract protected function setMessages(array $messages): void;

    abstract protected function onNewMessage(Message $message): void;

    abstract protected function clear(): void;

    public function addMessage(Message $message): static
    {
        $this->history[] = $message;
        $this->history = $this->historyTrimmer->trim($this->history, $this->contextWindow);

        $this->onNewMessage($message);
        $this->setMessages($this->history);

        return $this;
    }

    /**
     * @return array<\NeuronAI\Chat\Messages\Message>
     */
    public function getMessages(): array
    {
        return $this->history;
    }

    public function flushAll(): static
    {
        $this->clear();
        $this->history = [];

        return $this;
    }

    /**
     * @param array<int, array<string, mixed>> $messages
     *
     * @return array<\NeuronAI\Chat\Messages\Message>
     */
    protected function deserializeMessages(array $messages): array
    {
        return array_map(
            fn (array $message): Message => $this->messageDeserializer->deserialize($message),
            $messages,
        );
    }
}
