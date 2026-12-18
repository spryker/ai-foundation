<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace SprykerTest\Zed\AiFoundation\Helper;

use Generator;
use NeuronAI\Chat\Messages\AssistantMessage;
use NeuronAI\Chat\Messages\Message;
use NeuronAI\Chat\Messages\SystemMessage;
use NeuronAI\Chat\Messages\ToolCallMessage;
use NeuronAI\HttpClient\HttpClientInterface;
use NeuronAI\Providers\AIProviderInterface;
use NeuronAI\Providers\HandleWithTools;
use NeuronAI\Providers\ProviderResponse;
use NeuronAI\Tools\ToolCall;
use RuntimeException;
use Throwable;

/**
 * Replays one scripted response for each request. A string is a final answer, an array is a list of
 * tool calls that the vendor resolves by name, and a throwable is a failed request.
 */
class ScriptedAiProvider implements AIProviderInterface
{
    use HandleWithTools;

    public const string TOOL_NAME = 'name';

    public const string TOOL_ARGUMENTS = 'arguments';

    /**
     * @var array<array<\NeuronAI\Chat\Messages\Message>>
     */
    protected array $requests = [];

    /**
     * @param array<\Throwable|array<array<string, mixed>>|string> $script
     */
    public function __construct(protected array $script)
    {
    }

    public function systemPrompt(SystemMessage|string|null $prompt): AIProviderInterface
    {
        return $this;
    }

    public function getModel(): string
    {
        return 'scripted-model';
    }

    public function chat(Message ...$messages): ProviderResponse
    {
        return $this->respond($messages);
    }

    public function stream(Message ...$messages): Generator
    {
        yield from [];

        return $this->respond($messages);
    }

    /**
     * @param \NeuronAI\Chat\Messages\Message|array<\NeuronAI\Chat\Messages\Message> $messages
     * @param array<string, mixed> $response_schema
     */
    public function structured(array|Message $messages, string $class, array $response_schema): ProviderResponse
    {
        return $this->respond(is_array($messages) ? $messages : [$messages]);
    }

    public function setHttpClient(HttpClientInterface $client): AIProviderInterface
    {
        return $this;
    }

    public function getRequestCount(): int
    {
        return count($this->requests);
    }

    /**
     * @return array<\NeuronAI\Chat\Messages\Message>
     */
    public function getLastRequest(): array
    {
        return $this->requests[array_key_last($this->requests)] ?? [];
    }

    /**
     * @return array<string>
     */
    public function getLastRequestRoles(): array
    {
        return array_map(static fn (Message $message): string => $message->getRole(), $this->getLastRequest());
    }

    /**
     * @param array<\NeuronAI\Chat\Messages\Message> $messages
     *
     * @throws \RuntimeException
     * @throws \Throwable
     */
    protected function respond(array $messages): ProviderResponse
    {
        $this->requests[] = $messages;

        if ($this->script === []) {
            throw new RuntimeException('The scripted AI provider has no response left.');
        }

        $response = array_shift($this->script);

        if ($response instanceof Throwable) {
            throw $response;
        }

        if (is_string($response)) {
            return new ProviderResponse(new AssistantMessage($response));
        }

        return new ProviderResponse(new ToolCallMessage(null, array_map(
            fn (array $toolCall): ToolCall => $this->newToolCall($toolCall[static::TOOL_NAME], uniqid('call-'), $toolCall[static::TOOL_ARGUMENTS] ?? []),
            $response,
        )));
    }
}
