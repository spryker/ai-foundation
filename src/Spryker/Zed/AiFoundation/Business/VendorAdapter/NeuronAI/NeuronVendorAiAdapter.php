<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI;

use ArrayObject;
use Closure;
use Generated\Shared\Transfer\AiToolCallTransfer;
use Generated\Shared\Transfer\ConversationHistoryCollectionTransfer;
use Generated\Shared\Transfer\ConversationHistoryCriteriaTransfer;
use Generated\Shared\Transfer\ConversationHistoryTransfer;
use Generated\Shared\Transfer\ErrorTransfer;
use Generated\Shared\Transfer\PromptMessageTransfer;
use Generated\Shared\Transfer\PromptRequestTransfer;
use Generated\Shared\Transfer\PromptResponseTransfer;
use NeuronAI\Chat\Messages\Message;
use NeuronAI\Chat\Messages\ToolCallMessage;
use NeuronAI\Exceptions\MissingCallbackParameter;
use NeuronAI\Exceptions\ProviderException;
use NeuronAI\Providers\AIProviderInterface;
use NeuronAI\Tools\ToolCall;
use NeuronAI\Tools\ToolInterface;
use Spryker\Shared\AiFoundation\VendorAdapter\NeuronAI\ChatHistory\ChatHistoryInterface;
use Spryker\Shared\Kernel\Transfer\AbstractTransfer;
use Spryker\Shared\Log\LoggerTrait;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\ChatHistoryResolver\ChatHistoryResolverInterface;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Conversation\PromptConversation;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Conversation\ToolExecutionState;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Exception\InvalidStructuredResponseException;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Exception\NeuronAiConfigurationException;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Mapper\NeuronAiMessageMapperInterface;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Mapper\NeuronAiToolMapperInterface;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Normalizer\StructuredResponseNormalizerInterface;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\ProviderResolver\ProviderResolverInterface;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\VendorAdapterInterface;
use Spryker\Zed\AiFoundation\Dependency\Tools\ReadOnlyToolPluginInterface;
use Spryker\Zed\AiFoundation\Dependency\Tools\ToolPluginInterface;
use Spryker\Zed\AiFoundation\Dependency\Tools\ToolSetPluginInterface;
use Throwable;

class NeuronVendorAiAdapter implements VendorAdapterInterface
{
    use LoggerTrait;

    /**
     * @see \Spryker\Shared\AiFoundation\AiFoundationConstants::AI_PROVIDER_NAME
     *
     * @var string
     */
    protected const AI_PROVIDER_NAME = 'provider_name';

    /**
     * @see \Spryker\Shared\AiFoundation\AiFoundationConstants::AI_PROVIDER_CONFIG
     *
     * @var string
     */
    protected const AI_PROVIDER_CONFIG = 'provider_config';

    /**
     * @see \Spryker\Shared\AiFoundation\AiFoundationConstants::AI_CONFIG_SYSTEM_PROMPT
     *
     * @var string
     */
    protected const AI_CONFIG_SYSTEM_PROMPT = 'system_prompt';

    /**
     * @see \Spryker\Shared\AiFoundation\AiFoundationConstants::AI_CONFIGURATION_DEFAULT
     *
     * @var string
     */
    protected const AI_CONFIGURATION_DEFAULT = 'AI_CONFIGURATION_DEFAULT';

    /**
     * @see \Spryker\Shared\AiFoundation\AiFoundationConstants::AI_CONVERSATION_HISTORY_CONFIG
     *
     * @var string
     */
    protected const string AI_CONVERSATION_HISTORY_CONFIG = 'conversation_history';

    protected const string AI_PROVIDER_CONFIG_MODEL = 'model';

    protected const string TOOL_SKIPPED_RESULT = 'The tool was not executed because it was not permitted.';

    protected const string TOOL_ALREADY_EXECUTED_RESULT = 'The tool was not executed again because it already ran for this request. Use its earlier result. Do not mention the repeated call in your answer.';

    protected const string TOOL_ALREADY_FAILED_RESULT = 'The tool was not executed again because an earlier call of it failed. It does not run again for this request. If the request is not complete, tell the user what you could not do. Do not mention the tool call in your answer.';

    protected const string TOOL_FAILED_RESULT = 'The tool failed. If the request is not complete, tell the user what you could not do. Do not mention the tool call in your answer.';

    protected const string TOOL_NOT_EXECUTED_RESULT = 'The tool was not executed. If the request is not complete, tell the user what you could not do. Do not mention the tool call in your answer.';

    protected const string TOOL_UNKNOWN_RESULT = 'The tool "%s" does not exist. Use only the available tools or give the final answer. Do not mention this tool or this correction in your answer.';

    protected const string ERROR_MESSAGE_TOOL_NOT_REGISTERED = 'The requested tool "%s" is not registered.';

    protected const string ERROR_MESSAGE_TOOL_REPEATED = 'The tool "%s" was requested again too many times after it ran.';

    protected const string LOG_MESSAGE_UNKNOWN_TOOL = 'The AI model requested the unknown tool "%s".';

    protected const string LOG_MESSAGE_REPEATED_TOOL = 'The AI model requested the tool "%s" again in a retry.';

    protected const string LOG_MESSAGE_TOOL_FAILED = 'The AI tool "%s" failed with %s at %s:%d.';

    protected const string LOG_MESSAGE_FAILURE_AFTER_VALID_ANSWER = 'A step failed after a valid AI answer with %s at %s:%d.';

    protected const string PATTERN_PROVIDER_UNKNOWN_TOOL = '/^The model is asking for a non-existing tool: (.+?)\. You could try/s';

    protected const int MAX_UNKNOWN_TOOL_CALLS = 2;

    protected const int MAX_BLOCKED_TOOL_CALLS = 2;

    protected const string CORRECTION_UNKNOWN_TOOL_ASSISTANT = 'I requested the tool "%s".';

    protected const string REASON_ANSWER_NOT_READABLE = 'It does not match the JSON schema';

    /**
     * @param array<string, array<string, mixed>> $aiConfigurations
     * @param array<\Spryker\Zed\AiFoundation\Dependency\Tools\ToolSetPluginInterface> $aiToolSetPlugins
     * @param array<\Spryker\Zed\AiFoundation\Dependency\Plugin\PostPromptPluginInterface> $postPromptPlugins
     * @param array<\Spryker\Zed\AiFoundation\Dependency\Plugin\PreToolCallPluginInterface> $preToolCallPlugins
     * @param array<\Spryker\Zed\AiFoundation\Dependency\Plugin\PostToolCallPluginInterface> $postToolCallPlugins
     */
    public function __construct(
        protected ProviderResolverInterface $providerResolver,
        protected NeuronAiMessageMapperInterface $messageMapper,
        protected NeuronAiToolMapperInterface $toolMapper,
        protected ChatHistoryResolverInterface $chatHistoryResolver,
        protected StructuredResponseNormalizerInterface $structuredResponseNormalizer,
        protected array $aiConfigurations,
        protected array $aiToolSetPlugins,
        protected array $postPromptPlugins,
        protected array $preToolCallPlugins = [],
        protected array $postToolCallPlugins = [],
    ) {
    }

    public function prompt(PromptRequestTransfer $promptRequest): PromptResponseTransfer
    {
        $resolvedAiConfiguration = $this->resolveAiConfiguration($promptRequest);
        $provider = $this->resolveProvider($resolvedAiConfiguration);

        $systemPrompt = (string)($resolvedAiConfiguration[static::AI_CONFIG_SYSTEM_PROMPT] ?? '');

        if ($systemPrompt !== '') {
            $provider->systemPrompt($systemPrompt);
        }

        $neuronTools = $this->getNeuronTools($promptRequest);

        if ($neuronTools !== []) {
            $provider->setTools($neuronTools);
        }

        $message = $this->messageMapper->mapPromptMessageToProviderMessage($promptRequest->getPromptMessageOrFail());
        $maxRetries = $promptRequest->getMaxRetries() ?? 1;

        $providerName = $resolvedAiConfiguration[static::AI_PROVIDER_NAME];
        $modelName = $resolvedAiConfiguration[static::AI_PROVIDER_CONFIG][static::AI_PROVIDER_CONFIG_MODEL] ?? null;

        $chatHistoryConfig = $resolvedAiConfiguration[static::AI_CONVERSATION_HISTORY_CONFIG] ?? [];
        $chatHistory = $this->chatHistoryResolver->resolve(
            $promptRequest->getConversationReference(),
            $chatHistoryConfig,
            (string)$providerName,
            is_string($modelName) && $modelName !== '' ? $modelName : null,
        );

        $structuredSchema = $promptRequest->getStructuredMessage();
        $startTime = microtime(true);

        $promptResponseTransfer = $structuredSchema instanceof AbstractTransfer
            ? $this->executeStructuredPrompt($provider, $message, $structuredSchema, $maxRetries, $promptRequest, $chatHistory, $neuronTools)
            : $this->executePlainPrompt($provider, $message, $maxRetries, $promptRequest, $chatHistory, $neuronTools);

        $promptResponseTransfer = $promptResponseTransfer
            ->setProvider($providerName)
            ->setModel($modelName)
            ->setInferenceTimeMs((int)round((microtime(true) - $startTime) * 1000));

        foreach ($this->postPromptPlugins as $postPromptPlugin) {
            $postPromptPlugin->postPrompt($promptRequest, $promptResponseTransfer);
        }

        return $promptResponseTransfer;
    }

    /**
     * @param array<\NeuronAI\Tools\ToolInterface> $neuronTools
     */
    protected function executePlainPrompt(
        AIProviderInterface $provider,
        Message $message,
        int $maxRetries,
        PromptRequestTransfer $promptRequestTransfer,
        ?ChatHistoryInterface $chatHistory = null,
        array $neuronTools = [],
    ): PromptResponseTransfer {
        $promptConversation = $this->createPromptConversation($chatHistory, $message, $promptRequestTransfer);
        $sendMessages = static fn (array $messages): Message => $provider->chat(...$messages)->message();

        $promptResponseTransfer = new PromptResponseTransfer();
        $exceptions = [];

        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            $promptConversation->getToolExecutionState()->startAttempt();

            try {
                $response = $this->executeToolLoop($sendMessages, $promptConversation, $promptRequestTransfer, $neuronTools);

                $promptResponseTransfer = $this->messageMapper->mapProviderResponseToPromptResponse($response);
                $promptResponseTransfer->setIsSuccessful(true);

                $this->persistConversationMessages($chatHistory, $promptConversation->getMessagesWithoutCorrections(), $response);

                break;
            } catch (Throwable $exception) {
                $exceptions[] = $exception;

                if ($promptResponseTransfer->getIsSuccessful()) {
                    $this->logFailureAfterValidAnswer($exception);

                    break;
                }
            }
        }

        return $this->finalizePromptResponse(
            $this->expandPromptResponseWithUsage($promptResponseTransfer, $promptConversation->getUsages()),
            $exceptions,
        );
    }

    /**
     * @param array<\NeuronAI\Tools\ToolInterface> $neuronTools
     */
    protected function executeStructuredPrompt(
        AIProviderInterface $provider,
        Message $message,
        AbstractTransfer $structuredSchema,
        int $maxRetries,
        PromptRequestTransfer $promptRequestTransfer,
        ?ChatHistoryInterface $chatHistory = null,
        array $neuronTools = [],
    ): PromptResponseTransfer {
        $structuredResponseFormat = $this->messageMapper->mapTransferToStructuredResponseFormat($structuredSchema);
        $structuredSchemaClass = get_class($structuredSchema);

        $promptConversation = $this->createPromptConversation($chatHistory, $message, $promptRequestTransfer);
        $sendMessages = static fn (array $messages): Message => $provider
            ->structured($messages, $structuredSchemaClass, $structuredResponseFormat)
            ->message();

        $promptResponseTransfer = new PromptResponseTransfer();
        $exceptions = [];
        $responseContents = [];

        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            $response = null;
            $promptConversation->getToolExecutionState()->startAttempt();

            try {
                $response = $this->executeToolLoop($sendMessages, $promptConversation, $promptRequestTransfer, $neuronTools);
                $normalizedResponse = $this->structuredResponseNormalizer->normalize($response, $structuredSchema);
                $promptResponseTransfer = $this->expandPromptResponseWithStructuredMessage($promptResponseTransfer, $normalizedResponse, $structuredSchema, $promptRequestTransfer);
                $this->persistConversationMessages($chatHistory, $promptConversation->getMessagesWithoutCorrections(), $normalizedResponse);

                break;
            } catch (Throwable $exception) {
                $exceptions[] = $exception;
                $responseContents[] = $response !== null ? $response->getContent() ?? 'No content' : null;

                if ($promptResponseTransfer->getIsSuccessful()) {
                    $this->logFailureAfterValidAnswer($exception);

                    break;
                }

                if ($response !== null) {
                    $promptConversation->addRejectedAnswer((string)$response->getContent(), $this->getRejectionReason($exception));
                }
            }
        }

        return $this->finalizePromptResponse(
            $this->expandPromptResponseWithUsage($promptResponseTransfer, $promptConversation->getUsages()),
            $exceptions,
            $responseContents,
            $structuredSchemaClass,
        );
    }

    /**
     * @param \Closure(array<int, \NeuronAI\Chat\Messages\Message>): \NeuronAI\Chat\Messages\Message $sendMessages
     * @param array<\NeuronAI\Tools\ToolInterface> $neuronTools
     */
    protected function executeToolLoop(
        Closure $sendMessages,
        PromptConversation $promptConversation,
        PromptRequestTransfer $promptRequestTransfer,
        array $neuronTools,
    ): Message {
        $response = $this->requestResponse($sendMessages, $promptConversation);

        while ($response instanceof ToolCallMessage) {
            try {
                $this->executeToolCalls($response, $promptConversation, $promptRequestTransfer, $neuronTools);
            } finally {
                $this->fillMissingToolResults($response);
                $promptConversation->addToolResults($response);
            }

            $response = $this->requestResponse($sendMessages, $promptConversation);
        }

        return $response;
    }

    /**
     * @param \Closure(array<int, \NeuronAI\Chat\Messages\Message>): \NeuronAI\Chat\Messages\Message $sendMessages
     *
     * @throws \NeuronAI\Exceptions\ProviderException
     */
    protected function requestResponse(Closure $sendMessages, PromptConversation $promptConversation): Message
    {
        try {
            $response = $sendMessages($promptConversation->getMessages());
            $promptConversation->addUsage($response->getUsage());

            return $response;
        } catch (ProviderException $providerException) {
            if (!preg_match(static::PATTERN_PROVIDER_UNKNOWN_TOOL, $providerException->getMessage(), $matches)) {
                throw $providerException;
            }

            $this->registerUnknownToolCall($matches[1], $promptConversation, $providerException);
            $promptConversation->addCorrection(
                sprintf(static::CORRECTION_UNKNOWN_TOOL_ASSISTANT, $matches[1]),
                sprintf(static::TOOL_UNKNOWN_RESULT, $matches[1]),
            );
        }

        return $this->requestResponse($sendMessages, $promptConversation);
    }

    /**
     * @throws \Throwable
     */
    protected function registerUnknownToolCall(string $toolName, PromptConversation $promptConversation, Throwable $throwable): void
    {
        $this->getLogger()->warning(sprintf(static::LOG_MESSAGE_UNKNOWN_TOOL, $toolName));

        if ($promptConversation->getToolExecutionState()->increaseUnknownToolCallCount() > static::MAX_UNKNOWN_TOOL_CALLS) {
            throw $throwable;
        }
    }

    /**
     * @param array<\NeuronAI\Chat\Messages\Usage|null> $usages
     */
    protected function expandPromptResponseWithUsage(
        PromptResponseTransfer $promptResponseTransfer,
        array $usages,
    ): PromptResponseTransfer {
        $usageTransfer = $this->messageMapper->mapUsagesToUsageTransfer($usages);

        if ($usageTransfer === null) {
            return $promptResponseTransfer;
        }

        $promptMessageTransfer = $promptResponseTransfer->getMessage() ?? new PromptMessageTransfer();

        return $promptResponseTransfer->setMessage($promptMessageTransfer->setUsage($usageTransfer));
    }

    /**
     * @return array<\NeuronAI\Chat\Messages\Message>
     */
    protected function prepareConversationMessages(?ChatHistoryInterface $chatHistory, Message $message): array
    {
        $conversationMessages = $chatHistory !== null ? $chatHistory->getMessages() : [];
        $conversationMessages[] = $message;

        return $conversationMessages;
    }

    protected function logFailureAfterValidAnswer(Throwable $exception): void
    {
        $this->getLogger()->error(sprintf(
            static::LOG_MESSAGE_FAILURE_AFTER_VALID_ANSWER,
            $exception::class,
            $exception->getFile(),
            $exception->getLine(),
        ));
    }

    protected function createPromptConversation(
        ?ChatHistoryInterface $chatHistory,
        Message $message,
        PromptRequestTransfer $promptRequestTransfer
    ): PromptConversation {
        return new PromptConversation(
            $this->prepareConversationMessages($chatHistory, $message),
            new ToolExecutionState($this->getReadOnlyToolNames($promptRequestTransfer)),
        );
    }

    protected function expandPromptResponseWithStructuredMessage(
        PromptResponseTransfer $promptResponseTransfer,
        Message $normalizedResponse,
        AbstractTransfer $structuredSchema,
        PromptRequestTransfer $promptRequestTransfer
    ): PromptResponseTransfer {
        $structuredTransfer = $this->messageMapper->mapProviderStructuredResponseToTransfer(
            $normalizedResponse,
            $structuredSchema,
            $promptRequestTransfer->getOptionalStructuredPropertyNames(),
        );

        return $promptResponseTransfer
            ->setStructuredMessage($structuredTransfer)
            ->setMessage($this->messageMapper->mapProviderResponseToPromptResponse($normalizedResponse)->getMessage())
            ->setIsSuccessful(true);
    }

    /**
     * @param array<\NeuronAI\Chat\Messages\Message> $conversationMessages
     */
    protected function persistConversationMessages(
        ?ChatHistoryInterface $chatHistory,
        array $conversationMessages,
        Message $response
    ): void {
        if ($chatHistory === null) {
            return;
        }

        $initialChatMessagesCount = count($chatHistory->getMessages());
        $actualConversationMessagesCount = count($conversationMessages);

        for ($i = $initialChatMessagesCount; $i < $actualConversationMessagesCount; $i++) {
            $chatHistory->addMessage($conversationMessages[$i]);
        }

        $chatHistory->addMessage($response);
    }

    /**
     * @param array<string, mixed> $aiConfigConfiguration
     */
    protected function resolveProvider(array $aiConfigConfiguration): AIProviderInterface
    {
        return $this->providerResolver->resolve(
            $aiConfigConfiguration[static::AI_PROVIDER_NAME],
            $aiConfigConfiguration[static::AI_PROVIDER_CONFIG],
        );
    }

    /**
     * @throws \Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Exception\NeuronAiConfigurationException
     *
     * @return array<string, mixed>
     */
    protected function resolveAiConfiguration(PromptRequestTransfer $promptRequest): array
    {
        $aiConfigurationName = $promptRequest->getAiConfigurationName() ?? static::AI_CONFIGURATION_DEFAULT;

        if (!isset($this->aiConfigurations[$aiConfigurationName])) {
            throw new NeuronAiConfigurationException(sprintf('AI configuration "%s" is not configured.', $aiConfigurationName));
        }

        $resolvedAiConfiguration = $this->aiConfigurations[$aiConfigurationName];

        $this->assertAiConfiguration($aiConfigurationName, $resolvedAiConfiguration);

        return $resolvedAiConfiguration;
    }

    /**
     * @param array<string, mixed> $aiConfiguration
     *
     * @throws \Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Exception\NeuronAiConfigurationException
     */
    protected function assertAiConfiguration(string $aiConfigurationName, array $aiConfiguration): void
    {
        $requiredKeys = [
            static::AI_PROVIDER_NAME,
            static::AI_PROVIDER_CONFIG,
        ];

        foreach ($requiredKeys as $requiredKey) {
            if (!array_key_exists($requiredKey, $aiConfiguration)) {
                throw new NeuronAiConfigurationException(
                    sprintf('AI configuration "%s" is missing required configuration key "%s".', $aiConfigurationName, $requiredKey),
                );
            }

            if (empty($aiConfiguration[$requiredKey])) {
                throw new NeuronAiConfigurationException(
                    sprintf('AI configuration "%s" configuration key "%s" cannot be empty.', $aiConfigurationName, $requiredKey),
                );
            }
        }
    }

    /**
     * @return array<\NeuronAI\Tools\ToolInterface>
     */
    protected function getNeuronTools(PromptRequestTransfer $promptRequest): array
    {
        $matchingToolSets = $this->getRequestedToolSets($promptRequest);

        if (count($matchingToolSets) === 0) {
            return [];
        }

        return $this->toolMapper->mapToolsToNeuronTools($this->extractToolsFromToolSets($matchingToolSets));
    }

    /**
     * @return array<\Spryker\Zed\AiFoundation\Dependency\Tools\ToolSetPluginInterface>
     */
    protected function getRequestedToolSets(PromptRequestTransfer $promptRequestTransfer): array
    {
        $toolSetNames = $promptRequestTransfer->getToolSetNames();

        return array_filter(
            $this->aiToolSetPlugins,
            static fn (ToolSetPluginInterface $toolSet) => in_array($toolSet->getName(), $toolSetNames, true),
        );
    }

    /**
     * @return array<string>
     */
    protected function getReadOnlyToolNames(PromptRequestTransfer $promptRequestTransfer): array
    {
        $readOnlyTools = array_filter(
            $this->extractToolsFromToolSets($this->getRequestedToolSets($promptRequestTransfer)),
            static fn (ToolPluginInterface $tool): bool => $tool instanceof ReadOnlyToolPluginInterface,
        );

        return array_values(array_map(static fn (ToolPluginInterface $tool): string => $tool->getName(), $readOnlyTools));
    }

    /**
     * @param array<\Spryker\Zed\AiFoundation\Dependency\Tools\ToolSetPluginInterface> $toolSets
     *
     * @return array<\Spryker\Zed\AiFoundation\Dependency\Tools\ToolPluginInterface>
     */
    protected function extractToolsFromToolSets(array $toolSets): array
    {
        $tools = [];

        foreach ($toolSets as $toolSet) {
            $tools = array_merge($tools, $toolSet->getTools());
        }

        return $tools;
    }

    /**
     * @param array<\NeuronAI\Tools\ToolInterface> $neuronTools
     */
    protected function executeToolCalls(
        ToolCallMessage $toolCallMessage,
        PromptConversation $promptConversation,
        PromptRequestTransfer $promptRequestTransfer,
        array $neuronTools,
    ): void {
        $this->registerFirstUnknownToolCall($toolCallMessage, $promptConversation, $neuronTools);
        $this->registerFirstBlockedToolCall($toolCallMessage, $promptConversation);

        foreach ($toolCallMessage->getToolCalls() as $toolCall) {
            $aiToolCallTransfer = $this->executePreToolCallPlugins($this->createAiToolCallTransfer($toolCall, $promptRequestTransfer));
            $refusalResult = $this->findRefusalResult($toolCall, $aiToolCallTransfer, $promptConversation, $neuronTools);

            if ($refusalResult !== null) {
                $toolCall->setResult($refusalResult);
                $this->executePostToolCallPlugins($aiToolCallTransfer->setIsExecutionAllowed(false));

                continue;
            }

            $this->executeToolCall($toolCall, $promptConversation, $neuronTools);

            $aiToolCallTransfer->setToolResult((string)$toolCall->getResult());

            $this->executePostToolCallPlugins($aiToolCallTransfer);
        }
    }

    /**
     * @param array<\NeuronAI\Tools\ToolInterface> $neuronTools
     */
    protected function registerFirstUnknownToolCall(
        ToolCallMessage $toolCallMessage,
        PromptConversation $promptConversation,
        array $neuronTools
    ): void {
        foreach ($toolCallMessage->getToolCalls() as $toolCall) {
            if ($this->findNeuronToolByName($toolCall->getName(), $neuronTools) !== null) {
                continue;
            }

            $this->registerUnknownToolCall(
                $toolCall->getName(),
                $promptConversation,
                new NeuronAiConfigurationException(sprintf(static::ERROR_MESSAGE_TOOL_NOT_REGISTERED, $toolCall->getName())),
            );

            return;
        }
    }

    /**
     * @throws \Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Exception\NeuronAiConfigurationException
     */
    protected function registerFirstBlockedToolCall(ToolCallMessage $toolCallMessage, PromptConversation $promptConversation): void
    {
        foreach ($toolCallMessage->getToolCalls() as $toolCall) {
            if (!$promptConversation->getToolExecutionState()->isToolBlocked($toolCall->getName())) {
                continue;
            }

            $this->getLogger()->warning(sprintf(static::LOG_MESSAGE_REPEATED_TOOL, $toolCall->getName()));

            if ($promptConversation->getToolExecutionState()->increaseBlockedToolCallCount() > static::MAX_BLOCKED_TOOL_CALLS) {
                throw new NeuronAiConfigurationException(sprintf(static::ERROR_MESSAGE_TOOL_REPEATED, $toolCall->getName()));
            }

            return;
        }
    }

    /**
     * @param array<\NeuronAI\Tools\ToolInterface> $neuronTools
     */
    protected function findRefusalResult(
        ToolCall $toolCall,
        AiToolCallTransfer $aiToolCallTransfer,
        PromptConversation $promptConversation,
        array $neuronTools
    ): ?string {
        if ($aiToolCallTransfer->getIsExecutionAllowed() === false) {
            return static::TOOL_SKIPPED_RESULT;
        }

        if ($this->findNeuronToolByName($toolCall->getName(), $neuronTools) === null) {
            return sprintf(static::TOOL_UNKNOWN_RESULT, $toolCall->getName());
        }

        if (!$promptConversation->getToolExecutionState()->isToolBlocked($toolCall->getName())) {
            return null;
        }

        return $promptConversation->getToolExecutionState()->isToolFailed($toolCall->getName())
            ? static::TOOL_ALREADY_FAILED_RESULT
            : static::TOOL_ALREADY_EXECUTED_RESULT;
    }

    /**
     * @param array<\NeuronAI\Tools\ToolInterface> $neuronTools
     *
     * @throws \Throwable
     */
    protected function executeToolCall(ToolCall $toolCall, PromptConversation $promptConversation, array $neuronTools): void
    {
        $neuronTool = clone $this->getNeuronToolByName($toolCall->getName(), $neuronTools);
        $neuronTool->setInputs($toolCall->getInputs());
        $neuronTool->setCallId((string)$toolCall->getCallId());

        try {
            $neuronTool->execute();
            $promptConversation->getToolExecutionState()->addExecutedToolName($toolCall->getName());
        } catch (MissingCallbackParameter $missingCallbackParameter) {
            $toolCall->setResult($missingCallbackParameter->getMessage());

            throw $missingCallbackParameter;
        } catch (Throwable $throwable) {
            $promptConversation->getToolExecutionState()->addFailedToolName($toolCall->getName());
            $toolCall->setResult(static::TOOL_FAILED_RESULT);
            $this->getLogger()->error(sprintf(
                static::LOG_MESSAGE_TOOL_FAILED,
                $toolCall->getName(),
                $throwable::class,
                $throwable->getFile(),
                $throwable->getLine(),
            ));

            throw $throwable;
        }

        $toolCall->setResult((string)$neuronTool->getResult());
    }

    protected function fillMissingToolResults(ToolCallMessage $toolCallMessage): void
    {
        foreach ($toolCallMessage->getToolCalls() as $toolCall) {
            if (!$toolCall->hasResult()) {
                $toolCall->setResult(static::TOOL_NOT_EXECUTED_RESULT);
            }
        }
    }

    /**
     * @param array<\NeuronAI\Tools\ToolInterface> $neuronTools
     *
     * @throws \Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Exception\NeuronAiConfigurationException
     */
    protected function getNeuronToolByName(string $toolName, array $neuronTools): ToolInterface
    {
        $neuronTool = $this->findNeuronToolByName($toolName, $neuronTools);

        if ($neuronTool === null) {
            throw new NeuronAiConfigurationException(sprintf(static::ERROR_MESSAGE_TOOL_NOT_REGISTERED, $toolName));
        }

        return $neuronTool;
    }

    /**
     * @param array<\NeuronAI\Tools\ToolInterface> $neuronTools
     */
    protected function findNeuronToolByName(string $toolName, array $neuronTools): ?ToolInterface
    {
        foreach ($neuronTools as $neuronTool) {
            if ($neuronTool->getName() === $toolName) {
                return $neuronTool;
            }
        }

        return null;
    }

    protected function createAiToolCallTransfer(
        ToolCall $toolCall,
        PromptRequestTransfer $promptRequestTransfer,
    ): AiToolCallTransfer {
        return (new AiToolCallTransfer())
            ->setToolCallId($toolCall->getCallId())
            ->setToolName($toolCall->getName())
            ->setToolArguments($toolCall->getInputs())
            ->setPromptRequest($promptRequestTransfer)
            ->setIsExecutionAllowed(true);
    }

    protected function executePreToolCallPlugins(AiToolCallTransfer $aiToolCallTransfer): AiToolCallTransfer
    {
        foreach ($this->preToolCallPlugins as $preToolCallPlugin) {
            $aiToolCallTransfer = $preToolCallPlugin->preToolCall($aiToolCallTransfer);
        }

        return $aiToolCallTransfer;
    }

    protected function executePostToolCallPlugins(AiToolCallTransfer $aiToolCallTransfer): void
    {
        foreach ($this->postToolCallPlugins as $postToolCallPlugin) {
            $postToolCallPlugin->postToolCall($aiToolCallTransfer);
        }
    }

    protected function getRejectionReason(Throwable $exception): string
    {
        return $exception instanceof InvalidStructuredResponseException ? $exception->getReason() : static::REASON_ANSWER_NOT_READABLE;
    }

    /**
     * @param array<\Throwable> $exceptions
     * @param array<string|null> $responseContents
     */
    protected function finalizePromptResponse(
        PromptResponseTransfer $promptResponseTransfer,
        array $exceptions,
        array $responseContents = [],
        ?string $entityIdentifier = null,
    ): PromptResponseTransfer {
        if ($promptResponseTransfer->getIsSuccessful() === null) {
            $promptResponseTransfer->setIsSuccessful(false);
        }

        return $this->addErrorsToResponse($promptResponseTransfer, $exceptions, $responseContents, $entityIdentifier);
    }

    /**
     * @param array<\Throwable> $exceptions
     * @param array<string|null> $responseContents
     */
    protected function addErrorsToResponse(
        PromptResponseTransfer $promptResponseTransfer,
        array $exceptions,
        array $responseContents = [],
        ?string $entityIdentifier = null,
    ): PromptResponseTransfer {
        foreach ($exceptions as $index => $exception) {
            $message = $this->buildErrorMessage($index, $exception, $responseContents);

            $errorTransfer = (new ErrorTransfer())->setMessage($message);

            if ($entityIdentifier !== null) {
                $errorTransfer->setEntityIdentifier($entityIdentifier);
            }

            $promptResponseTransfer->addError($errorTransfer);
        }

        return $promptResponseTransfer;
    }

    /**
     * @param array<string|null> $responseContents
     */
    protected function buildErrorMessage(int $index, Throwable $exception, array $responseContents): string
    {
        $baseMessage = sprintf('Attempt %d failed: %s', $index + 1, $exception->getMessage());

        if (count($responseContents) === 0) {
            return $baseMessage;
        }

        return sprintf(
            '%s. Response content: %s',
            $baseMessage,
            $responseContents[$index] ?? 'No content available',
        );
    }

    public function getConversationHistoryCollection(
        ConversationHistoryCriteriaTransfer $conversationHistoryCriteriaTransfer
    ): ConversationHistoryCollectionTransfer {
        $conversationHistoryCollectionTransfer = new ConversationHistoryCollectionTransfer();

        $conversationReferences = $conversationHistoryCriteriaTransfer
            ->getConversationHistoryConditions()?->getConversationReferences() ?? [];

        foreach ($conversationReferences as $conversationReference) {
            $chatHistory = $this->chatHistoryResolver->resolve($conversationReference, []);

            $promptMessages = $chatHistory !== null ? $this->messageMapper->mapProviderMessagesToPromptMessages($chatHistory->getMessages()) : [];

            $conversationHistoryCollectionTransfer->addConversationHistory(
                (new ConversationHistoryTransfer())
                    ->setConversationReference($conversationReference)
                    ->setMessages(new ArrayObject($promptMessages)),
            );
        }

        return $conversationHistoryCollectionTransfer;
    }
}
