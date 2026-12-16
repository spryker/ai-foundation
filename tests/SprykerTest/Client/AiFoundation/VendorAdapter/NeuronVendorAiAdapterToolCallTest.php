<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace SprykerTest\Client\AiFoundation\VendorAdapter;

use Codeception\Test\Unit;
use Generated\Shared\Transfer\AiConfigurationTransfer;
use Generated\Shared\Transfer\AiToolCallTransfer;
use Generated\Shared\Transfer\ChatSessionResponseTransfer;
use Generated\Shared\Transfer\ConversationHistoryCollectionRequestTransfer;
use Generated\Shared\Transfer\ConversationHistoryCollectionResponseTransfer;
use Generated\Shared\Transfer\PromptMessageTransfer;
use Generated\Shared\Transfer\PromptRequestTransfer;
use NeuronAI\Chat\History\HistoryTrimmer;
use NeuronAI\Chat\Messages\MessageDeserializer;
use NeuronAI\Chat\Messages\Usage;
use NeuronAI\Tools\ToolCall;
use RuntimeException;
use Spryker\Client\AiFoundation\Dependency\Plugin\PostToolCallPluginInterface;
use Spryker\Client\AiFoundation\Dependency\Plugin\PreToolCallPluginInterface;
use Spryker\Client\AiFoundation\VendorAdapter\NeuronAI\ChatHistory\GatewayChatHistoryFactory;
use Spryker\Client\AiFoundation\VendorAdapter\NeuronAI\Mapper\ClientNeuronAiToolMapper;
use Spryker\Client\AiFoundation\VendorAdapter\NeuronAI\Mapper\NeuronAiMessageMapper;
use Spryker\Client\AiFoundation\VendorAdapter\NeuronAI\Mapper\StreamChunkMapper;
use Spryker\Client\AiFoundation\VendorAdapter\NeuronAI\NeuronVendorAiAdapter;
use Spryker\Client\AiFoundation\VendorAdapter\NeuronAI\ProviderResolver\ClientProviderResolverInterface;
use Spryker\Client\AiFoundation\Zed\AiFoundationStubInterface;
use Spryker\Client\AiFoundationExtension\Dependency\Tools\ToolParameterInterface;
use Spryker\Client\AiFoundationExtension\Dependency\Tools\ToolPluginInterface;
use Spryker\Shared\AiFoundation\VendorAdapter\NeuronAI\ChatHistory\ChatHistoryReasoningFilter;
use Spryker\Shared\AiFoundationExtension\Tools\ToolParameterType;
use SprykerTest\Client\AiFoundation\AiFoundationClientTester;

/**
 * Auto-generated group annotations
 *
 * @group SprykerTest
 * @group Client
 * @group AiFoundation
 * @group VendorAdapter
 * @group NeuronVendorAiAdapterToolCallTest
 * Add your own group annotations below this line
 */
class NeuronVendorAiAdapterToolCallTest extends Unit
{
    protected const string AI_CONFIGURATION_NAME = 'test_configuration';

    protected const string PROVIDER_NAME = 'test_provider';

    protected const string MODEL_NAME = 'test-model';

    protected const string PROVIDER_CONFIG_KEY_MODEL = 'model';

    protected const string MESSAGE_METADATA_KEY_PROVIDER_NAME = 'ai_provider_name';

    protected const string MESSAGE_METADATA_KEY_MODEL_NAME = 'ai_model_name';

    protected const string MESSAGE_KEY_METADATA = '__meta';

    protected const string MESSAGE_KEY_TYPE = 'type';

    protected const string MESSAGE_KEY_ROLE = 'role';

    protected const string MESSAGE_TYPE_TOOL_CALL = 'tool_call';

    protected const string MESSAGE_ROLE_ASSISTANT = 'assistant';

    protected const string CONVERSATION_REFERENCE = 'conversation-reference-test';

    protected const string USER_MESSAGE = 'Add two numbers';

    protected const string TOOL_NAME = 'test_calculator';

    protected const string TOOL_PARAMETER_NAME = 'number';

    protected const string PROVIDER_TOOL_CALL_ID = 'call_provider_generated_1';

    protected const string PROVIDER_TOOL_CALL_ID_SECOND = 'call_provider_generated_2';

    protected const string TOOL_RESULT = '42';

    protected const string FINAL_ANSWER = 'The result is 42';

    protected const string TOOL_SKIPPED_RESULT = 'The tool was not executed because it was not permitted.';

    protected const string TOOL_FAILURE_RESULT = 'The tool could not complete and returned no result.';

    protected const string ERROR_MESSAGE_TOOL_BROKEN = 'Tool is broken.';

    protected const int MAX_TOOL_LOOP_ITERATIONS = 5;

    protected const string UNREGISTERED_TOOL_NAME = 'unregistered_tool';

    protected const int TOOL_CALL_INPUT_TOKENS = 100;

    protected const int TOOL_CALL_OUTPUT_TOKENS = 10;

    protected const int FINAL_INPUT_TOKENS = 150;

    protected const int FINAL_OUTPUT_TOKENS = 20;

    protected AiFoundationClientTester $tester;

    public function testGivenToolCallWhenStreamingPromptThenToolIsExecutedAndTurnAnswers(): void
    {
        // Arrange
        $toolCall = $this->createToolCall();

        // Act
        $promptResponseTransfer = $this->createAdapter([[$toolCall]])
            ->streamPrompt($this->createPromptRequestTransfer());

        // Assert
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
        $this->assertSame(static::TOOL_RESULT, $toolCall->getResult());
    }

    public function testGivenToolCallWhenStreamingPromptThenPreToolCallPluginReceivesToolNameAndPromptRequest(): void
    {
        // Arrange
        $promptRequestTransfer = $this->createPromptRequestTransfer();
        $capturedToolCallTransfer = null;

        $preToolCallPlugin = $this->createMock(PreToolCallPluginInterface::class);
        $preToolCallPlugin->expects($this->once())
            ->method('preToolCall')
            ->willReturnCallback(function (AiToolCallTransfer $aiToolCallTransfer) use (&$capturedToolCallTransfer): AiToolCallTransfer {
                $capturedToolCallTransfer = $aiToolCallTransfer;

                return $aiToolCallTransfer;
            });

        // Act
        $this->createAdapter([[$this->createToolCall()]], [$preToolCallPlugin])
            ->streamPrompt($promptRequestTransfer);

        // Assert
        $this->assertNotNull($capturedToolCallTransfer);
        $this->assertSame(static::TOOL_NAME, $capturedToolCallTransfer->getToolName());
        $this->assertSame($promptRequestTransfer, $capturedToolCallTransfer->getPromptRequest());
        $this->assertTrue($capturedToolCallTransfer->getIsExecutionAllowed());
    }

    public function testGivenDenyingPreToolCallPluginWhenStreamingPromptThenToolIsNotExecuted(): void
    {
        // Arrange
        $toolCall = $this->createToolCall();

        // Act
        $this->createAdapter([[$toolCall]], [$this->createDenyingPreToolCallPlugin()])
            ->streamPrompt($this->createPromptRequestTransfer());

        // Assert
        $this->assertSame(static::TOOL_SKIPPED_RESULT, $toolCall->getResult());
    }

    public function testGivenToolCallWhenStreamingPromptThenPostToolCallPluginReceivesToolResult(): void
    {
        // Arrange
        $capturedToolCallTransfer = null;
        $postToolCallPlugin = $this->createRecordingPostToolCallPlugin($capturedToolCallTransfer);

        // Act
        $this->createAdapter([[$this->createToolCall()]], [], [$postToolCallPlugin])
            ->streamPrompt($this->createPromptRequestTransfer());

        // Assert
        $this->assertNotNull($capturedToolCallTransfer);
        $this->assertSame(static::TOOL_NAME, $capturedToolCallTransfer->getToolName());
        $this->assertSame(static::TOOL_RESULT, $capturedToolCallTransfer->getToolResult());
    }

    public function testGivenDeniedToolCallWhenStreamingPromptThenPostToolCallPluginRuns(): void
    {
        // Arrange
        $capturedToolCallTransfer = null;
        $postToolCallPlugin = $this->createRecordingPostToolCallPlugin($capturedToolCallTransfer);

        // Act
        $this->createAdapter(
            [[$this->createToolCall()]],
            [$this->createDenyingPreToolCallPlugin()],
            [$postToolCallPlugin],
        )->streamPrompt($this->createPromptRequestTransfer());

        // Assert
        $this->assertNotNull($capturedToolCallTransfer);
        $this->assertFalse($capturedToolCallTransfer->getIsExecutionAllowed());
        $this->assertSame(static::TOOL_SKIPPED_RESULT, $capturedToolCallTransfer->getToolResult());
    }

    public function testGivenFailingToolWhenStreamingPromptThenTurnSucceedsWithFailureResult(): void
    {
        // Arrange
        $toolCall = $this->createToolCall();
        $capturedToolCallTransfer = null;
        $postToolCallPlugin = $this->createRecordingPostToolCallPlugin($capturedToolCallTransfer);

        // Act
        $promptResponseTransfer = $this->createAdapter([[$toolCall]], [], [$postToolCallPlugin], [$this->createFailingToolPlugin()])
            ->streamPrompt($this->createPromptRequestTransfer());

        // Assert
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
        $this->assertNotNull($capturedToolCallTransfer);
        $this->assertSame(static::TOOL_FAILURE_RESULT, $capturedToolCallTransfer->getToolResult());
        $this->assertSame(static::TOOL_FAILURE_RESULT, $toolCall->getResult());
    }

    public function testGivenSeveralToolCallsInOneRoundWhenStreamingPromptThenEveryToolIsExecuted(): void
    {
        // Arrange
        $firstToolCall = $this->createToolCall();
        $secondToolCall = $this->createToolCall();
        $capturedToolNames = [];

        $postToolCallPlugin = $this->createMock(PostToolCallPluginInterface::class);
        $postToolCallPlugin->method('postToolCall')
            ->willReturnCallback(function (AiToolCallTransfer $aiToolCallTransfer) use (&$capturedToolNames): void {
                $capturedToolNames[] = (string)$aiToolCallTransfer->getToolName();
            });

        // Act
        $this->createAdapter([[$firstToolCall, $secondToolCall]], [], [$postToolCallPlugin])
            ->streamPrompt($this->createPromptRequestTransfer());

        // Assert
        $this->assertSame([static::TOOL_NAME, static::TOOL_NAME], $capturedToolNames);
        $this->assertSame(static::TOOL_RESULT, $secondToolCall->getResult());
    }

    public function testGivenEndlessToolCallsWhenStreamingPromptThenLoopIsCappedAndExhaustionIsReported(): void
    {
        // Arrange
        $toolCallRounds = array_fill(0, static::MAX_TOOL_LOOP_ITERATIONS + 1, [$this->createToolCall()]);

        // Act
        $promptResponseTransfer = $this->createAdapter($toolCallRounds)
            ->streamPrompt($this->createPromptRequestTransfer());

        // Assert
        $this->assertFalse($promptResponseTransfer->getIsSuccessful());
        $this->assertStringContainsString(
            (string)static::MAX_TOOL_LOOP_ITERATIONS,
            (string)$promptResponseTransfer->getErrors()->offsetGet(0)->getMessage(),
        );
    }

    public function testGivenSeveralPreToolCallPluginsWhenStreamingPromptThenTheyAreChainedInOrder(): void
    {
        // Arrange
        $capturedToolCallTransfer = null;
        $postToolCallPlugin = $this->createRecordingPostToolCallPlugin($capturedToolCallTransfer);

        $allowingPreToolCallPlugin = $this->createMock(PreToolCallPluginInterface::class);
        $allowingPreToolCallPlugin->method('preToolCall')
            ->willReturnCallback(static fn (AiToolCallTransfer $aiToolCallTransfer): AiToolCallTransfer => $aiToolCallTransfer->setIsExecutionAllowed(true));

        // Act
        $this->createAdapter(
            [[$this->createToolCall()]],
            [$allowingPreToolCallPlugin, $this->createDenyingPreToolCallPlugin()],
            [$postToolCallPlugin],
        )->streamPrompt($this->createPromptRequestTransfer());

        // Assert
        $this->assertNotNull($capturedToolCallTransfer);
        $this->assertFalse($capturedToolCallTransfer->getIsExecutionAllowed());
        $this->assertSame(static::TOOL_SKIPPED_RESULT, $capturedToolCallTransfer->getToolResult());
    }

    public function testGivenAnswerWithoutToolCallWhenStreamingPromptThenNoToolCallPluginRuns(): void
    {
        // Arrange
        $preToolCallPlugin = $this->createMock(PreToolCallPluginInterface::class);
        $postToolCallPlugin = $this->createMock(PostToolCallPluginInterface::class);

        // Assert
        $preToolCallPlugin->expects($this->never())->method('preToolCall');
        $postToolCallPlugin->expects($this->never())->method('postToolCall');

        // Act
        $promptResponseTransfer = $this->createAdapter([], [$preToolCallPlugin], [$postToolCallPlugin])
            ->streamPrompt($this->createPromptRequestTransfer());

        // Assert
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
    }

    public function testGivenProviderToolCallIdWhenStreamingPromptThenToolCallPluginsReceiveIt(): void
    {
        // Arrange
        $capturedToolCallTransfer = null;
        $postToolCallPlugin = $this->createRecordingPostToolCallPlugin($capturedToolCallTransfer);
        $toolCall = $this->createToolCall(static::PROVIDER_TOOL_CALL_ID);

        // Act
        $this->createAdapter([[$toolCall]], [], [$postToolCallPlugin])
            ->streamPrompt($this->createPromptRequestTransfer());

        // Assert
        $this->assertNotNull($capturedToolCallTransfer);
        $this->assertSame(static::PROVIDER_TOOL_CALL_ID, $capturedToolCallTransfer->getToolCallId());
    }

    public function testGivenNoProviderToolCallIdWhenStreamingPromptThenToolCallIdIsNull(): void
    {
        // Arrange
        $capturedToolCallTransfer = null;
        $postToolCallPlugin = $this->createRecordingPostToolCallPlugin($capturedToolCallTransfer);

        // Act
        $this->createAdapter([[$this->createToolCall()]], [], [$postToolCallPlugin])
            ->streamPrompt($this->createPromptRequestTransfer());

        // Assert
        $this->assertNotNull($capturedToolCallTransfer);
        $this->assertNull($capturedToolCallTransfer->getToolCallId());
    }

    public function testGivenParallelCallsToSameToolWhenStreamingPromptThenEachKeepsItsOwnToolCallId(): void
    {
        // Arrange
        $firstToolCall = $this->createToolCall(static::PROVIDER_TOOL_CALL_ID);
        $secondToolCall = $this->createToolCall(static::PROVIDER_TOOL_CALL_ID_SECOND);
        $capturedToolCallIds = [];

        $postToolCallPlugin = $this->createMock(PostToolCallPluginInterface::class);
        $postToolCallPlugin->method('postToolCall')
            ->willReturnCallback(function (AiToolCallTransfer $aiToolCallTransfer) use (&$capturedToolCallIds): void {
                $capturedToolCallIds[] = $aiToolCallTransfer->getToolCallId();
            });

        // Act
        $this->createAdapter([[$firstToolCall, $secondToolCall]], [], [$postToolCallPlugin])
            ->streamPrompt($this->createPromptRequestTransfer());

        // Assert
        $this->assertSame(
            [static::PROVIDER_TOOL_CALL_ID, static::PROVIDER_TOOL_CALL_ID_SECOND],
            $capturedToolCallIds,
        );
    }

    public function testGivenParallelCallsToSameToolWhenStreamingPromptThenEachCallIsExecutedWithItsOwnArguments(): void
    {
        // Arrange
        $firstToolCall = new ToolCall(static::TOOL_NAME, static::PROVIDER_TOOL_CALL_ID, [static::TOOL_PARAMETER_NAME => '1']);
        $secondToolCall = new ToolCall(static::TOOL_NAME, static::PROVIDER_TOOL_CALL_ID_SECOND, []);
        $toolPluginMock = $this->createMock(ToolPluginInterface::class);
        $toolPluginMock->method('getName')->willReturn(static::TOOL_NAME);
        $toolPluginMock->method('getParameters')->willReturn([$this->createOptionalToolParameter()]);
        $toolPluginMock->method('execute')->willReturnCallback(static fn (mixed ...$arguments): string => (string)json_encode($arguments));

        // Act
        $this->createAdapter([[$firstToolCall, $secondToolCall]], aiToolPlugins: [$toolPluginMock])
            ->streamPrompt($this->createPromptRequestTransfer());

        // Assert
        $this->assertSame(json_encode([static::TOOL_PARAMETER_NAME => '1']), $firstToolCall->getResult());
        $this->assertSame(json_encode([static::TOOL_PARAMETER_NAME => null]), $secondToolCall->getResult());
    }

    public function testGivenCallOfToolThatIsNotRegisteredWhenStreamingPromptThenTurnFailsNamingTheTool(): void
    {
        // Arrange
        $toolCall = new ToolCall(static::UNREGISTERED_TOOL_NAME);

        // Act
        $promptResponseTransfer = $this->createAdapter([[$toolCall]])
            ->streamPrompt($this->createPromptRequestTransfer());

        // Assert
        $this->assertFalse($promptResponseTransfer->getIsSuccessful());
        $this->assertFalse($toolCall->hasResult());
        $this->assertCount(1, $promptResponseTransfer->getErrors());
        $this->assertStringContainsString(
            static::UNREGISTERED_TOOL_NAME,
            (string)$promptResponseTransfer->getErrors()->offsetGet(0)->getMessage(),
        );
    }

    public function testGivenUnregisteredToolNameWhenStreamingPromptThenTurnFailsNamingTheTool(): void
    {
        // Arrange
        $promptRequestTransfer = $this->createPromptRequestTransfer()
            ->addToolName(static::UNREGISTERED_TOOL_NAME);

        // Act
        $promptResponseTransfer = $this->createAdapter([[$this->createToolCall()]], [], [], [$this->createToolPlugin(static::TOOL_NAME)])
            ->streamPrompt($promptRequestTransfer);

        // Assert
        $this->assertFalse($promptResponseTransfer->getIsSuccessful());
        $this->assertCount(1, $promptResponseTransfer->getErrors());
        $this->assertStringContainsString(
            static::UNREGISTERED_TOOL_NAME,
            (string)$promptResponseTransfer->getErrors()->offsetGet(0)->getMessage(),
        );
        $this->assertStringNotContainsString(
            static::TOOL_NAME,
            (string)$promptResponseTransfer->getErrors()->offsetGet(0)->getMessage(),
        );
    }

    public function testGivenRegisteredToolNamesWhenStreamingPromptThenTurnSucceeds(): void
    {
        // Arrange
        $promptRequestTransfer = $this->createPromptRequestTransfer();

        // Act
        $promptResponseTransfer = $this->createAdapter([[$this->createToolCall()]], [], [], [$this->createToolPlugin(static::TOOL_NAME)])
            ->streamPrompt($promptRequestTransfer);

        // Assert
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
    }

    public function testGivenToolCallWithUsageWhenStreamingPromptThenResponseUsageIsSumOfAllRoundTrips(): void
    {
        // Arrange
        $adapter = $this->createAdapterWithUsage([[$this->createToolCall()]]);

        // Act
        $promptResponseTransfer = $adapter->streamPrompt($this->createPromptRequestTransfer());

        // Assert
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
        $this->assertSame(static::TOOL_CALL_INPUT_TOKENS + static::FINAL_INPUT_TOKENS, $promptResponseTransfer->getMessageOrFail()->getUsageOrFail()->getInputTokens());
        $this->assertSame(static::TOOL_CALL_OUTPUT_TOKENS + static::FINAL_OUTPUT_TOKENS, $promptResponseTransfer->getMessageOrFail()->getUsageOrFail()->getOutputTokens());
    }

    public function testGivenEndlessToolCallsWithUsageWhenStreamingPromptThenResponseUsageIsSumOfAllRoundTrips(): void
    {
        // Arrange
        $roundTripCount = static::MAX_TOOL_LOOP_ITERATIONS + 1;
        $adapter = $this->createAdapterWithUsage(array_fill(0, $roundTripCount, [$this->createToolCall()]));

        // Act
        $promptResponseTransfer = $adapter->streamPrompt($this->createPromptRequestTransfer());

        // Assert
        $this->assertFalse($promptResponseTransfer->getIsSuccessful());
        $this->assertSame($roundTripCount * static::TOOL_CALL_INPUT_TOKENS, $promptResponseTransfer->getMessageOrFail()->getUsageOrFail()->getInputTokens());
        $this->assertSame($roundTripCount * static::TOOL_CALL_OUTPUT_TOKENS, $promptResponseTransfer->getMessageOrFail()->getUsageOrFail()->getOutputTokens());
    }

    public function testGivenStreamFailureAfterToolCallWithUsageWhenStreamingPromptThenResponseUsageIsSumOfCompletedRoundTrips(): void
    {
        // Arrange
        $adapter = $this->createAdapterWithUsage([[$this->createToolCall()]], true);

        // Act
        $promptResponseTransfer = $adapter->streamPrompt($this->createPromptRequestTransfer());

        // Assert
        $this->assertFalse($promptResponseTransfer->getIsSuccessful());
        $this->assertSame(static::TOOL_CALL_INPUT_TOKENS, $promptResponseTransfer->getMessageOrFail()->getUsageOrFail()->getInputTokens());
        $this->assertSame(static::TOOL_CALL_OUTPUT_TOKENS, $promptResponseTransfer->getMessageOrFail()->getUsageOrFail()->getOutputTokens());
    }

    public function testGivenToolCallWhenStreamingPromptThenPersistedAssistantMessagesAreMarkedWithProviderAndModel(): void
    {
        // Arrange
        $capturedRequestTransfer = null;
        $aiFoundationStubMock = $this->createMock(AiFoundationStubInterface::class);
        $aiFoundationStubMock->method('initChatSession')->willReturn($this->createChatSessionResponseTransfer());
        $aiFoundationStubMock->method('saveConversationHistoryCollection')
            ->willReturnCallback(function (ConversationHistoryCollectionRequestTransfer $requestTransfer) use (&$capturedRequestTransfer): ConversationHistoryCollectionResponseTransfer {
                $capturedRequestTransfer = $requestTransfer;

                return (new ConversationHistoryCollectionResponseTransfer())->setIsSuccessful(true);
            });

        // Act
        $this->createAdapterForProvider(
            new ScriptedToolCallAiProvider([[$this->createToolCall()]], static::FINAL_ANSWER),
            aiFoundationStubMock: $aiFoundationStubMock,
        )->streamPrompt($this->createPromptRequestTransfer());

        // Assert
        $this->assertNotNull($capturedRequestTransfer);
        $persistedMessages = json_decode(
            (string)$capturedRequestTransfer->getConversationHistories()->offsetGet(0)->getOriginalMessages(),
            true,
        );
        $assistantMessages = array_values(array_filter(
            $persistedMessages,
            static fn (array $persistedMessage): bool => $persistedMessage[static::MESSAGE_KEY_ROLE] === static::MESSAGE_ROLE_ASSISTANT,
        ));

        $this->assertCount(2, $assistantMessages);
        $this->assertSame(static::MESSAGE_TYPE_TOOL_CALL, $assistantMessages[0][static::MESSAGE_KEY_TYPE] ?? null);

        foreach ($assistantMessages as $assistantMessage) {
            $this->assertSame(static::PROVIDER_NAME, $assistantMessage[static::MESSAGE_KEY_METADATA][static::MESSAGE_METADATA_KEY_PROVIDER_NAME] ?? null);
            $this->assertSame(static::MODEL_NAME, $assistantMessage[static::MESSAGE_KEY_METADATA][static::MESSAGE_METADATA_KEY_MODEL_NAME] ?? null);
        }
    }

    protected function createToolPlugin(string $toolName): ToolPluginInterface
    {
        $toolPluginMock = $this->createMock(ToolPluginInterface::class);
        $toolPluginMock->method('getName')->willReturn($toolName);
        $toolPluginMock->method('execute')->willReturn(static::TOOL_RESULT);

        return $toolPluginMock;
    }

    protected function createOptionalToolParameter(): ToolParameterInterface
    {
        $toolParameterMock = $this->createMock(ToolParameterInterface::class);
        $toolParameterMock->method('getName')->willReturn(static::TOOL_PARAMETER_NAME);
        $toolParameterMock->method('getType')->willReturn(ToolParameterType::Integer);
        $toolParameterMock->method('isRequired')->willReturn(false);

        return $toolParameterMock;
    }

    protected function createDenyingPreToolCallPlugin(): PreToolCallPluginInterface
    {
        $preToolCallPlugin = $this->createMock(PreToolCallPluginInterface::class);
        $preToolCallPlugin->method('preToolCall')
            ->willReturnCallback(static fn (AiToolCallTransfer $aiToolCallTransfer): AiToolCallTransfer => $aiToolCallTransfer->setIsExecutionAllowed(false));

        return $preToolCallPlugin;
    }

    protected function createRecordingPostToolCallPlugin(?AiToolCallTransfer &$capturedToolCallTransfer): PostToolCallPluginInterface
    {
        $postToolCallPlugin = $this->createMock(PostToolCallPluginInterface::class);
        $postToolCallPlugin->method('postToolCall')
            ->willReturnCallback(function (AiToolCallTransfer $aiToolCallTransfer) use (&$capturedToolCallTransfer): void {
                $capturedToolCallTransfer = $aiToolCallTransfer;
            });

        return $postToolCallPlugin;
    }

    protected function createToolCall(?string $toolCallId = null): ToolCall
    {
        return new ToolCall(static::TOOL_NAME, $toolCallId);
    }

    protected function createFailingToolPlugin(): ToolPluginInterface
    {
        $toolPluginMock = $this->createMock(ToolPluginInterface::class);
        $toolPluginMock->method('getName')->willReturn(static::TOOL_NAME);
        $toolPluginMock->method('execute')->willThrowException(new RuntimeException(static::ERROR_MESSAGE_TOOL_BROKEN));

        return $toolPluginMock;
    }

    protected function createPromptRequestTransfer(): PromptRequestTransfer
    {
        return (new PromptRequestTransfer())
            ->setAiConfigurationName(static::AI_CONFIGURATION_NAME)
            ->setConversationReference(static::CONVERSATION_REFERENCE)
            ->setPromptMessage((new PromptMessageTransfer())->setContent(static::USER_MESSAGE))
            ->addToolName(static::TOOL_NAME);
    }

    /**
     * @param array<int, array<int, \NeuronAI\Tools\ToolCall>> $toolCallRounds
     * @param array<\Spryker\Client\AiFoundation\Dependency\Plugin\PreToolCallPluginInterface> $preToolCallPlugins
     * @param array<\Spryker\Client\AiFoundation\Dependency\Plugin\PostToolCallPluginInterface> $postToolCallPlugins
     * @param array<\Spryker\Client\AiFoundationExtension\Dependency\Tools\ToolPluginInterface> $aiToolPlugins
     */
    protected function createAdapter(
        array $toolCallRounds = [],
        array $preToolCallPlugins = [],
        array $postToolCallPlugins = [],
        array $aiToolPlugins = []
    ): NeuronVendorAiAdapter {
        return $this->createAdapterForProvider(
            new ScriptedToolCallAiProvider($toolCallRounds, static::FINAL_ANSWER),
            $preToolCallPlugins,
            $postToolCallPlugins,
            $aiToolPlugins,
        );
    }

    /**
     * @param array<int, array<int, \NeuronAI\Tools\ToolCall>> $toolCallRounds
     */
    protected function createAdapterWithUsage(array $toolCallRounds, bool $isFinalRoundFailing = false): NeuronVendorAiAdapter
    {
        return $this->createAdapterForProvider(new ScriptedToolCallAiProvider(
            $toolCallRounds,
            static::FINAL_ANSWER,
            new Usage(static::TOOL_CALL_INPUT_TOKENS, static::TOOL_CALL_OUTPUT_TOKENS),
            new Usage(static::FINAL_INPUT_TOKENS, static::FINAL_OUTPUT_TOKENS),
            $isFinalRoundFailing,
        ));
    }

    /**
     * @param array<\Spryker\Client\AiFoundation\Dependency\Plugin\PreToolCallPluginInterface> $preToolCallPlugins
     * @param array<\Spryker\Client\AiFoundation\Dependency\Plugin\PostToolCallPluginInterface> $postToolCallPlugins
     * @param array<\Spryker\Client\AiFoundationExtension\Dependency\Tools\ToolPluginInterface> $aiToolPlugins
     */
    protected function createAdapterForProvider(
        ScriptedToolCallAiProvider $scriptedToolCallAiProvider,
        array $preToolCallPlugins = [],
        array $postToolCallPlugins = [],
        array $aiToolPlugins = [],
        ?AiFoundationStubInterface $aiFoundationStubMock = null
    ): NeuronVendorAiAdapter {
        $aiFoundationStubMock ??= $this->createAiFoundationStubMock();

        $clientProviderResolverMock = $this->createMock(ClientProviderResolverInterface::class);
        $clientProviderResolverMock->method('resolve')->willReturn($scriptedToolCallAiProvider);

        return new NeuronVendorAiAdapter(
            $aiFoundationStubMock,
            new GatewayChatHistoryFactory($aiFoundationStubMock, new HistoryTrimmer(), new MessageDeserializer(), new ChatHistoryReasoningFilter()),
            $clientProviderResolverMock,
            new NeuronAiMessageMapper(),
            new ClientNeuronAiToolMapper(),
            new StreamChunkMapper(),
            $aiToolPlugins === [] ? [$this->createToolPlugin(static::TOOL_NAME)] : $aiToolPlugins,
            [],
            $preToolCallPlugins,
            $postToolCallPlugins,
            [],
        );
    }

    protected function createAiFoundationStubMock(): AiFoundationStubInterface
    {
        $aiFoundationStubMock = $this->createMock(AiFoundationStubInterface::class);
        $aiFoundationStubMock->method('initChatSession')->willReturn($this->createChatSessionResponseTransfer());

        return $aiFoundationStubMock;
    }

    protected function createChatSessionResponseTransfer(): ChatSessionResponseTransfer
    {
        return (new ChatSessionResponseTransfer())
            ->setIsSuccessful(true)
            ->setAiConfiguration(
                (new AiConfigurationTransfer())
                    ->setName(static::AI_CONFIGURATION_NAME)
                    ->setProviderName(static::PROVIDER_NAME)
                    ->setProviderConfig([static::PROVIDER_CONFIG_KEY_MODEL => static::MODEL_NAME]),
            );
    }
}
