<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerTest\Zed\AiFoundation\Business\NeuronAi;

use Codeception\Test\Unit;
use Generated\Shared\Transfer\PromptMessageTransfer;
use Generated\Shared\Transfer\PromptRequestTransfer;
use NeuronAI\Chat\Messages\AssistantMessage;
use NeuronAI\Chat\Messages\ToolCallMessage;
use NeuronAI\Chat\Messages\Usage;
use NeuronAI\Providers\AIProviderInterface;
use NeuronAI\Providers\ProviderResponse;
use NeuronAI\Tools\ToolCall;
use Spryker\Shared\AiFoundation\AiFoundationConstants;
use Spryker\Zed\AiFoundation\AiFoundationConfig;
use Spryker\Zed\AiFoundation\AiFoundationDependencyProvider;
use Spryker\Zed\AiFoundation\Business\AiFoundationFacadeInterface;
use Spryker\Zed\AiFoundation\Business\Mapper\TransferJsonSchemaMapper;
use Spryker\Zed\AiFoundation\Business\Mapper\TransferJsonSchemaMapperInterface;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\ChatHistoryResolver\ChatHistoryResolverInterface;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Extractor\MessageContentExtractor;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Mapper\NeuronAiMessageMapper;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Mapper\NeuronAiToolMapper;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Mapper\NeuronAiToolMapperInterface;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\NeuronVendorAiAdapter;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\ProviderResolver\ProviderResolverInterface;
use Spryker\Zed\AiFoundation\Dependency\Tools\ToolParameter;
use Spryker\Zed\AiFoundation\Dependency\Tools\ToolPluginInterface;
use Spryker\Zed\AiFoundation\Dependency\Tools\ToolSetPluginInterface;
use Spryker\Zed\AiFoundation\Dependency\VendorAdapter\VendorProviderPluginInterface;
use SprykerTest\Zed\AiFoundation\AiFoundationBusinessTester;
use SprykerTest\Zed\AiFoundation\Business\NeuronAi\Transfers\AiResponseTransfer;

/**
 * Auto-generated group annotations
 *
 * @group SprykerTest
 * @group Zed
 * @group AiFoundation
 * @group Business
 * @group NeuronAi
 * @group Facade
 * @group AiFoundationFacadeToolCallTest
 * Add your own group annotations below this line
 */
class AiFoundationFacadeToolCallTest extends Unit
{
    protected const string TEST_AI_ENGINE = 'test_ollama';

    protected const string TEST_OLLAMA_URL = 'http://localhost:11434/api';

    protected const string TEST_OLLAMA_MODEL = 'llama3.2';

    protected const string TEST_SYSTEM_PROMPT = 'You are a test assistant.';

    protected const string TEST_USER_MESSAGE = 'Execute the test tool';

    protected const string TEST_TOOL_NAME = 'test_calculator';

    protected const string TEST_UNREGISTERED_TOOL_NAME = 'unregistered_tool';

    protected const string TEST_TOOL_PARAMETER_NAME = 'number';

    protected const string TEST_TOOL_SET_NAME = 'test_tool_set';

    protected const string TEST_TOOL_RESULT = '42';

    protected const string PROVIDER_METHOD_CHAT = 'chat';

    protected const string PROVIDER_METHOD_STRUCTURED = 'structured';

    protected const int TOOL_CALL_INPUT_TOKENS = 100;

    protected const int TOOL_CALL_OUTPUT_TOKENS = 10;

    protected const int FINAL_INPUT_TOKENS = 150;

    protected const int FINAL_OUTPUT_TOKENS = 20;

    protected AiFoundationBusinessTester $tester;

    public function testGivenToolIsProvidedWhenPromptWithToolCallThenPromptSucceeds(): void
    {
        // Arrange
        $testTool = $this->createTestTool();
        $promptRequestTransfer = $this->createPromptRequestTransfer()
            ->addToolSetName(static::TEST_TOOL_SET_NAME);

        $mockProvider = $this->createMockProviderWithToolCall($testTool);
        $facade = $this->createFacadeWithMockedProviderAndTools($mockProvider, [$testTool]);

        // Act
        $promptResponse = $facade->prompt($promptRequestTransfer);

        // Assert
        $this->assertTrue($promptResponse->getIsSuccessful());
        $this->assertNotNull($promptResponse->getMessage());
    }

    public function testGivenMultipleToolCallsWhenPromptThenPromptSucceeds(): void
    {
        // Arrange
        $testTool = $this->createTestTool();
        $promptRequestTransfer = $this->createPromptRequestTransfer()
            ->addToolSetName(static::TEST_TOOL_SET_NAME);

        $mockProvider = $this->createMockProviderWithMultipleToolInvocations($testTool);
        $facade = $this->createFacadeWithMockedProviderAndTools($mockProvider, [$testTool]);

        // Act
        $promptResponse = $facade->prompt($promptRequestTransfer);

        // Assert
        $this->assertTrue($promptResponse->getIsSuccessful());
    }

    public function testGivenToolWithArgumentsWhenToolIsCalledThenPromptSucceeds(): void
    {
        // Arrange
        $testTool = $this->createTestTool();
        $expectedArguments = ['number1' => 10, 'number2' => 32];
        $promptRequestTransfer = $this->createPromptRequestTransfer()
            ->addToolSetName(static::TEST_TOOL_SET_NAME);

        $mockProvider = $this->createMockProviderWithToolCallAndArguments($testTool, $expectedArguments);
        $facade = $this->createFacadeWithMockedProviderAndTools($mockProvider, [$testTool]);

        // Act
        $promptResponse = $facade->prompt($promptRequestTransfer);

        // Assert
        $this->assertTrue($promptResponse->getIsSuccessful());
    }

    public function testGivenParallelCallsToSameToolWhenPromptThenEachCallIsExecutedWithItsOwnArguments(): void
    {
        // Arrange
        $toolPlugin = $this->createMock(ToolPluginInterface::class);
        $toolPlugin->method('getName')->willReturn(static::TEST_TOOL_NAME);
        $toolPlugin->method('getParameters')->willReturn([new ToolParameter(static::TEST_TOOL_PARAMETER_NAME, 'integer', 'A number')]);
        $toolPlugin->method('execute')->willReturnCallback(static fn (mixed ...$arguments): string => (string)json_encode($arguments));
        $firstToolCall = new ToolCall(static::TEST_TOOL_NAME, 'first-call', [static::TEST_TOOL_PARAMETER_NAME => '1']);
        $secondToolCall = new ToolCall(static::TEST_TOOL_NAME, 'second-call', []);
        $facade = $this->createFacadeWithMockedProviderAndTools($this->createMockProviderWithToolCalls([$firstToolCall, $secondToolCall]), [$toolPlugin]);

        // Act
        $facade->prompt($this->createPromptRequestTransfer()->addToolSetName(static::TEST_TOOL_SET_NAME));

        // Assert
        $this->assertSame(json_encode([static::TEST_TOOL_PARAMETER_NAME => '1']), $firstToolCall->getResult());
        $this->assertSame(json_encode([static::TEST_TOOL_PARAMETER_NAME => null]), $secondToolCall->getResult());
    }

    public function testGivenCallOfToolThatIsNotRegisteredWhenPromptThenFailedResponseNamesTheTool(): void
    {
        // Arrange
        $mockProvider = $this->createMockProviderWithToolCalls([new ToolCall(static::TEST_UNREGISTERED_TOOL_NAME)]);
        $facade = $this->createFacadeWithMockedProviderAndTools($mockProvider, [$this->createTestTool()]);

        // Act
        $promptResponse = $facade->prompt(
            $this->createPromptRequestTransfer()->addToolSetName(static::TEST_TOOL_SET_NAME)->setMaxRetries(1),
        );

        // Assert
        $this->assertFalse($promptResponse->getIsSuccessful());
        $this->assertStringContainsString(static::TEST_UNREGISTERED_TOOL_NAME, (string)json_encode($promptResponse->toArray()));
    }

    public function testGivenStructuredResponseWithToolCallWhenPromptThenStructuredMessageAndToolInvocationsAreReturned(): void
    {
        // Arrange
        $testTool = $this->createTestTool();
        $structuredSchema = new AiResponseTransfer();
        $promptRequestTransfer = $this->createPromptRequestTransfer()
            ->setStructuredMessage($structuredSchema)
            ->addToolSetName(static::TEST_TOOL_SET_NAME);

        $mockProvider = $this->createMockProviderWithStructuredResponseAndToolCall($testTool, $this->createStructuredResponseJson());
        $facade = $this->createFacadeWithMockedProviderAndTools($mockProvider, [$testTool]);

        // Act
        $promptResponse = $facade->prompt($promptRequestTransfer);

        // Assert
        $this->assertTrue($promptResponse->getIsSuccessful());

        $result = $promptResponse->getStructuredMessage();
        $this->assertInstanceOf(AiResponseTransfer::class, $result);
        $this->assertSame('Test with tool call', $result->getRandString());
    }

    public function testGivenNoToolsProvidedWhenPromptThenPromptSucceeds(): void
    {
        // Arrange
        $promptRequestTransfer = $this->createPromptRequestTransfer();

        $mockProvider = $this->createMockProviderWithoutToolCall();
        $facade = $this->createFacadeWithMockedProviderAndTools($mockProvider, []);

        // Act
        $promptResponse = $facade->prompt($promptRequestTransfer);

        // Assert
        $this->assertTrue($promptResponse->getIsSuccessful());
    }

    public function testGivenToolCallWhenPromptThenResponseUsageIsSumOfAllRoundTrips(): void
    {
        // Arrange
        $testTool = $this->createTestTool();
        $promptRequestTransfer = $this->createPromptRequestTransfer()->addToolSetName(static::TEST_TOOL_SET_NAME);
        $mockProvider = $this->createMockProviderWithToolCallUsage($testTool, static::PROVIDER_METHOD_CHAT, 'Tool executed successfully');

        // Act
        $promptResponse = $this->createFacadeWithMockedProviderAndTools($mockProvider, [$testTool])->prompt($promptRequestTransfer);

        // Assert
        $this->assertTrue($promptResponse->getIsSuccessful());
        $this->assertSame(static::TOOL_CALL_INPUT_TOKENS + static::FINAL_INPUT_TOKENS, $promptResponse->getMessageOrFail()->getUsageOrFail()->getInputTokens());
        $this->assertSame(static::TOOL_CALL_OUTPUT_TOKENS + static::FINAL_OUTPUT_TOKENS, $promptResponse->getMessageOrFail()->getUsageOrFail()->getOutputTokens());
    }

    public function testGivenStructuredResponseWithToolCallWhenPromptThenResponseUsageIsSumOfAllRoundTrips(): void
    {
        // Arrange
        $testTool = $this->createTestTool();
        $promptRequestTransfer = $this->createPromptRequestTransfer()
            ->setStructuredMessage(new AiResponseTransfer())
            ->addToolSetName(static::TEST_TOOL_SET_NAME);
        $mockProvider = $this->createMockProviderWithToolCallUsage($testTool, static::PROVIDER_METHOD_STRUCTURED, $this->createStructuredResponseJson());

        // Act
        $promptResponse = $this->createFacadeWithMockedProviderAndTools($mockProvider, [$testTool])->prompt($promptRequestTransfer);

        // Assert
        $this->assertTrue($promptResponse->getIsSuccessful());
        $this->assertSame(static::TOOL_CALL_INPUT_TOKENS + static::FINAL_INPUT_TOKENS, $promptResponse->getMessageOrFail()->getUsageOrFail()->getInputTokens());
        $this->assertSame(static::TOOL_CALL_OUTPUT_TOKENS + static::FINAL_OUTPUT_TOKENS, $promptResponse->getMessageOrFail()->getUsageOrFail()->getOutputTokens());
    }

    protected function createTestTool(): ToolPluginInterface
    {
        $toolPlugin = $this->createMock(ToolPluginInterface::class);
        $toolPlugin->method('getName')->willReturn(static::TEST_TOOL_NAME);
        $toolPlugin->method('getDescription')->willReturn('A test calculator tool that adds two numbers');
        $toolPlugin->method('getParameters')->willReturn([]);
        $toolPlugin->method('execute')->willReturn(static::TEST_TOOL_RESULT);

        return $toolPlugin;
    }

    protected function createMockProviderWithToolCall(ToolPluginInterface $toolPlugin): AIProviderInterface
    {
        return $this->createMockProviderWithToolCalls([new ToolCall($toolPlugin->getName())]);
    }

    /**
     * @param array<\NeuronAI\Tools\ToolCall> $toolCalls
     */
    protected function createMockProviderWithToolCalls(array $toolCalls): AIProviderInterface
    {
        $mockProvider = $this->createMock(AIProviderInterface::class);
        $mockProvider->method('systemPrompt')->willReturnSelf();
        $mockProvider->method('setTools')->willReturnSelf();

        $toolCallMessage = new ToolCallMessage('Calling tool', $toolCalls);

        $finalMessage = new AssistantMessage('Tool executed successfully');

        $mockProvider->method('chat')
            ->willReturnOnConsecutiveCalls(
                new ProviderResponse($toolCallMessage),
                new ProviderResponse($finalMessage),
            );

        return $mockProvider;
    }

    protected function createMockProviderWithMultipleToolInvocations(ToolPluginInterface $toolPlugin): AIProviderInterface
    {
        $mockProvider = $this->createMock(AIProviderInterface::class);
        $mockProvider->method('systemPrompt')->willReturnSelf();
        $mockProvider->method('setTools')->willReturnSelf();

        $toolCallMessage1 = new ToolCallMessage('Calling tool first time', [new ToolCall($toolPlugin->getName())]);
        $toolCallMessage2 = new ToolCallMessage('Calling tool second time', [new ToolCall($toolPlugin->getName())]);

        $finalMessage = new AssistantMessage('All tools executed successfully');

        $mockProvider->method('chat')
            ->willReturnOnConsecutiveCalls(
                new ProviderResponse($toolCallMessage1),
                new ProviderResponse($toolCallMessage2),
                new ProviderResponse($finalMessage),
            );

        return $mockProvider;
    }

    /**
     * @param array<string, mixed> $arguments
     */
    protected function createMockProviderWithToolCallAndArguments(ToolPluginInterface $toolPlugin, array $arguments): AIProviderInterface
    {
        $mockProvider = $this->createMock(AIProviderInterface::class);
        $mockProvider->method('systemPrompt')->willReturnSelf();
        $mockProvider->method('setTools')->willReturnSelf();

        $toolCallMessage = new ToolCallMessage('Calling tool with arguments', [new ToolCall($toolPlugin->getName(), inputs: $arguments)]);

        $finalMessage = new AssistantMessage('Tool executed with arguments');

        $mockProvider->method('chat')
            ->willReturnOnConsecutiveCalls(
                new ProviderResponse($toolCallMessage),
                new ProviderResponse($finalMessage),
            );

        return $mockProvider;
    }

    protected function createMockProviderWithStructuredResponseAndToolCall(ToolPluginInterface $toolPlugin, string $responseJson): AIProviderInterface
    {
        $mockProvider = $this->createMock(AIProviderInterface::class);
        $mockProvider->method('systemPrompt')->willReturnSelf();
        $mockProvider->method('setTools')->willReturnSelf();

        $toolCallMessage = new ToolCallMessage('Calling tool for structured response', [new ToolCall($toolPlugin->getName())]);

        $finalStructuredMessage = new AssistantMessage($responseJson);

        $mockProvider->method('structured')
            ->willReturnOnConsecutiveCalls(
                new ProviderResponse($toolCallMessage),
                new ProviderResponse($finalStructuredMessage),
            );

        return $mockProvider;
    }

    protected function createMockProviderWithToolCallUsage(ToolPluginInterface $toolPlugin, string $providerMethod, string $finalContent): AIProviderInterface
    {
        $mockProvider = $this->createMock(AIProviderInterface::class);
        $mockProvider->method('systemPrompt')->willReturnSelf();
        $mockProvider->method('setTools')->willReturnSelf();

        $mockProvider->method($providerMethod)
            ->willReturnOnConsecutiveCalls(
                new ProviderResponse((new ToolCallMessage('Calling tool', [new ToolCall($toolPlugin->getName())]))->setUsage(new Usage(static::TOOL_CALL_INPUT_TOKENS, static::TOOL_CALL_OUTPUT_TOKENS))),
                new ProviderResponse((new AssistantMessage($finalContent))->setUsage(new Usage(static::FINAL_INPUT_TOKENS, static::FINAL_OUTPUT_TOKENS))),
            );

        return $mockProvider;
    }

    protected function createStructuredResponseJson(): string
    {
        return (string)json_encode([
            'rand_string' => 'Test with tool call',
            'any_object' => [
                'branch' => 'feature/tool-call',
                'message' => 'Tool call executed successfully',
            ],
            'array_of_strings' => ['tool', 'test'],
            'ai_response_paths' => [
                ['path' => '/src/test.php'],
            ],
        ]);
    }

    protected function createMockProviderWithoutToolCall(): AIProviderInterface
    {
        $mockProvider = $this->createMock(AIProviderInterface::class);
        $mockProvider->method('systemPrompt')->willReturnSelf();

        $mockProvider->method('chat')
            ->willReturn(new ProviderResponse(new AssistantMessage('Simple response without tool calls')));

        return $mockProvider;
    }

    protected function createPromptRequestTransfer(): PromptRequestTransfer
    {
        $promptMessageTransfer = (new PromptMessageTransfer())
            ->setContent(static::TEST_USER_MESSAGE);

        return (new PromptRequestTransfer())
            ->setAiConfigurationName(static::TEST_AI_ENGINE)
            ->setPromptMessage($promptMessageTransfer);
    }

    /**
     * @param array<\Spryker\Zed\AiFoundation\Dependency\Tools\ToolPluginInterface> $toolPlugins
     */
    protected function createFacadeWithMockedProviderAndTools(
        AIProviderInterface $mockProvider,
        array $toolPlugins,
    ): AiFoundationFacadeInterface {
        $mockProviderResolver = $this->createMock(ProviderResolverInterface::class);
        $mockProviderResolver->method('resolve')->willReturn($mockProvider);

        $config = $this->createMockConfig();

        $neuronAiAdapter = new NeuronVendorAiAdapter(
            providerResolver: $mockProviderResolver,
            messageMapper: $this->createNeuronAiMessageMapper(),
            toolMapper: $this->createNeuronAiToolMapper(),
            chatHistoryResolver: $this->createMockChatHistoryResolver(),
            aiConfigurations: $config->getAiConfigurations(),
            aiToolSetPlugins: $this->createToolSets($toolPlugins),
            postPromptPlugins: [],
        );

        $mockVendorProviderPlugin = $this->createMock(VendorProviderPluginInterface::class);
        $mockVendorProviderPlugin->method('getVendorAdapter')->willReturn($neuronAiAdapter);

        $this->tester->setDependency(
            AiFoundationDependencyProvider::PLUGIN_VENDOR_PROVIDER,
            $mockVendorProviderPlugin,
        );

        /** @var \Spryker\Zed\AiFoundation\Business\AiFoundationFacade $aiFoundationFacade */
        $aiFoundationFacade = $this->tester->getFacade();

        return $aiFoundationFacade;
    }

    protected function createMockConfig(): AiFoundationConfig
    {
        $config = $this->createMock(AiFoundationConfig::class);

        $config->method('getAiConfigurations')
            ->willReturn([
                static::TEST_AI_ENGINE => [
                    'provider_name' => AiFoundationConstants::PROVIDER_OLLAMA,
                    'provider_config' => [
                        'url' => static::TEST_OLLAMA_URL,
                        'model' => static::TEST_OLLAMA_MODEL,
                        'parameters' => [],
                    ],
                    'system_prompt' => static::TEST_SYSTEM_PROMPT,
                ],
            ]);

        return $config;
    }

    protected function createNeuronAiMessageMapper(): NeuronAiMessageMapper
    {
        return new NeuronAiMessageMapper(
            $this->createTransferJsonSchemaMapper(),
            new MessageContentExtractor(),
        );
    }

    protected function createTransferJsonSchemaMapper(): TransferJsonSchemaMapperInterface
    {
        return new TransferJsonSchemaMapper();
    }

    protected function createNeuronAiToolMapper(): NeuronAiToolMapperInterface
    {
        return new NeuronAiToolMapper();
    }

    /**
     * @param array<\Spryker\Zed\AiFoundation\Dependency\Tools\ToolPluginInterface> $toolPlugins
     *
     * @return array<\Spryker\Zed\AiFoundation\Dependency\Tools\ToolSetPluginInterface>
     */
    protected function createToolSets(array $toolPlugins): array
    {
        if ($toolPlugins === []) {
            return [];
        }

        $toolSetPlugin = $this->createMock(ToolSetPluginInterface::class);
        $toolSetPlugin->method('getName')->willReturn(static::TEST_TOOL_SET_NAME);
        $toolSetPlugin->method('getTools')->willReturn($toolPlugins);

        return [$toolSetPlugin];
    }

    protected function createMockChatHistoryResolver(): ChatHistoryResolverInterface
    {
        $mockChatHistoryResolver = $this->createMock(ChatHistoryResolverInterface::class);
        $mockChatHistoryResolver->method('resolve')->willReturn(null);

        return $mockChatHistoryResolver;
    }
}
