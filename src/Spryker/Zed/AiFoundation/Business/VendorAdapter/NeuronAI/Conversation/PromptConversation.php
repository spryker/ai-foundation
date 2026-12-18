<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Conversation;

use NeuronAI\Chat\Messages\AssistantMessage;
use NeuronAI\Chat\Messages\ToolCallMessage;
use NeuronAI\Chat\Messages\ToolResultMessage;
use NeuronAI\Chat\Messages\Usage;
use NeuronAI\Chat\Messages\UserMessage;

class PromptConversation
{
    protected const int MAX_REJECTED_ANSWER_LENGTH = 2000;

    protected const string EMPTY_ANSWER_PLACEHOLDER = 'I gave an empty answer.';

    protected const string CORRECTION_REJECTED_ANSWER = 'Your last answer was not accepted. %s. Give the final answer now as one JSON object with the values of the properties, not the JSON schema. Do not mention the tool calls, the rejected answer or this message in your answer.';

    /**
     * @var array<int, \NeuronAI\Chat\Messages\Message>
     */
    protected array $correctionMessages = [];

    /**
     * @var array<\NeuronAI\Chat\Messages\Usage|null>
     */
    protected array $usages = [];

    /**
     * @param array<int, \NeuronAI\Chat\Messages\Message> $messages
     */
    public function __construct(protected array $messages, protected ToolExecutionState $toolExecutionState)
    {
    }

    public function getToolExecutionState(): ToolExecutionState
    {
        return $this->toolExecutionState;
    }

    public function addToolResults(ToolCallMessage $toolCallMessage): void
    {
        $this->messages[] = $toolCallMessage;
        $this->messages[] = new ToolResultMessage($toolCallMessage->getToolCalls());
    }

    public function addCorrection(string $assistantContent, string $userContent): void
    {
        foreach ([new AssistantMessage($assistantContent), new UserMessage($userContent)] as $message) {
            $this->messages[] = $message;
            $this->correctionMessages[array_key_last($this->messages)] = $message;
        }
    }

    public function addRejectedAnswer(string $answer, string $reason): void
    {
        $this->addCorrection(
            trim($answer) === '' ? static::EMPTY_ANSWER_PLACEHOLDER : mb_substr($answer, 0, static::MAX_REJECTED_ANSWER_LENGTH),
            sprintf(static::CORRECTION_REJECTED_ANSWER, $reason),
        );
    }

    /**
     * @return array<int, \NeuronAI\Chat\Messages\Message>
     */
    public function getMessages(): array
    {
        return $this->messages;
    }

    /**
     * @return array<int, \NeuronAI\Chat\Messages\Message>
     */
    public function getMessagesWithoutCorrections(): array
    {
        return array_values(array_diff_key($this->messages, $this->correctionMessages));
    }

    public function addUsage(?Usage $usage): void
    {
        $this->usages[] = $usage;
    }

    /**
     * @return array<\NeuronAI\Chat\Messages\Usage|null>
     */
    public function getUsages(): array
    {
        return $this->usages;
    }
}
