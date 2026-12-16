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
use NeuronAI\Chat\Messages\Message;
use NeuronAI\Chat\Messages\Usage;
use NeuronAI\Providers\AIProviderInterface;
use NeuronAI\Providers\ProviderResponse;
use RuntimeException;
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
use Spryker\Zed\AiFoundation\Dependency\VendorAdapter\VendorProviderPluginInterface;
use SprykerTest\Zed\AiFoundation\AiFoundationBusinessTester;
use SprykerTest\Zed\AiFoundation\Business\NeuronAi\Transfers\AiResponseBranchInfoTransfer;
use SprykerTest\Zed\AiFoundation\Business\NeuronAi\Transfers\AiResponsePathTransfer;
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
 * @group AiFoundationFacadeStructuredResponseTest
 * Add your own group annotations below this line
 */
class AiFoundationFacadeStructuredResponseTest extends Unit
{
    protected const string TEST_AI_ENGINE = 'test_ollama';

    protected const string TEST_OLLAMA_URL = 'http://localhost:11434/api';

    protected const string TEST_OLLAMA_MODEL = 'llama3.2';

    protected const string TEST_SYSTEM_PROMPT = 'You are a test assistant.';

    protected const string TEST_USER_MESSAGE = 'Analyze this code branch.';

    protected const string INVALID_JSON_CONTENT = 'invalid json';

    protected const int FAILED_ATTEMPT_INPUT_TOKENS = 100;

    protected const int FAILED_ATTEMPT_OUTPUT_TOKENS = 10;

    protected const int SUCCESSFUL_ATTEMPT_INPUT_TOKENS = 150;

    protected const int SUCCESSFUL_ATTEMPT_OUTPUT_TOKENS = 20;

    protected AiFoundationBusinessTester $tester;

    public function testGivenValidStructuredResponseWhenPromptStructuredThenTransferIsPopulated(): void
    {
        // Arrange
        $structuredSchema = new AiResponseTransfer();
        $promptRequestTransfer = $this->createPromptRequestTransfer()
            ->setStructuredMessage($structuredSchema);

        $responseJson = json_encode([
            'rand_string' => 'Test String Value',
            'any_object' => [
                'branch' => 'feature/test-branch',
                'message' => 'Test message',
            ],
            'array_of_strings' => ['php', 'spryker', 'testing'],
            'ai_response_paths' => [
                ['path' => '/src/path/one.php'],
                ['path' => '/src/path/two.php'],
            ],
        ]);

        $mockProvider = $this->createMockProviderReturningStructuredResponse($responseJson);
        $facade = $this->createFacadeWithMockedProvider($mockProvider);

        // Act
        $promptResponse = $facade->prompt($promptRequestTransfer);

        // Assert
        $this->assertTrue($promptResponse->getIsSuccessful());
        $this->assertCount(0, $promptResponse->getErrors());

        $result = $promptResponse->getStructuredMessage();
        $this->assertInstanceOf(AiResponseTransfer::class, $result);
        $this->assertSame('Test String Value', $result->getRandString());
        $this->assertInstanceOf(AiResponseBranchInfoTransfer::class, $result->getAnyObject());
        $this->assertSame('feature/test-branch', $result->getAnyObject()->getBranch());
        $this->assertSame('Test message', $result->getAnyObject()->getMessage());
        $this->assertCount(3, $result->getArrayOfStrings());
        $this->assertSame(['php', 'spryker', 'testing'], $result->getArrayOfStrings());
        $this->assertCount(2, $result->getAiResponsePaths());
        $this->assertSame('/src/path/one.php', $result->getAiResponsePaths()->offsetGet(0)->getPath());
        $this->assertSame('/src/path/two.php', $result->getAiResponsePaths()->offsetGet(1)->getPath());
    }

    public function testGivenValidJsonSchemaWhenMappingTransferThenCorrectSchemaIsGenerated(): void
    {
        // Arrange
        $structuredSchema = new AiResponseTransfer();
        $promptRequestTransfer = $this->createPromptRequestTransfer()
            ->setStructuredMessage($structuredSchema);

        $mockProvider = $this->createMock(AIProviderInterface::class);
        $mockProvider->method('systemPrompt')->willReturnSelf();

        $mockProvider->expects($this->once())
            ->method('structured')
            ->with(
                $this->anything(),
                AiResponseTransfer::class,
                $this->callback(function (array $schema): bool {
                    $this->assertArrayHasKey('type', $schema);
                    $this->assertSame('object', $schema['type']);
                    $this->assertArrayHasKey('properties', $schema);
                    $this->assertArrayHasKey('rand_string', $schema['properties']);
                    $this->assertArrayHasKey('any_object', $schema['properties']);
                    $this->assertArrayHasKey('array_of_strings', $schema['properties']);
                    $this->assertArrayHasKey('ai_response_paths', $schema['properties']);

                    $this->assertSame('string', $schema['properties']['rand_string']['type']);
                    $this->assertSame('array', $schema['properties']['array_of_strings']['type']);
                    $this->assertSame('array', $schema['properties']['ai_response_paths']['type']);
                    $this->assertArrayHasKey('items', $schema['properties']['ai_response_paths']);

                    return true;
                }),
            )
            ->willReturn(new ProviderResponse(new AssistantMessage($this->createValidStructuredResponseJson())));

        $facade = $this->createFacadeWithMockedProvider($mockProvider);

        // Act
        $facade->prompt($promptRequestTransfer);
    }

    public function testGivenMissingRequiredPropertyWhenPromptStructuredThenReturnsErrorResponse(): void
    {
        // Arrange
        $maxRetries = 3;
        $structuredSchema = new AiResponseTransfer();
        $promptRequestTransfer = $this->createPromptRequestTransfer()
            ->setStructuredMessage($structuredSchema)
            ->setMaxRetries($maxRetries);

        $responseJsonWithMissingProperty = json_encode([
            'any_object' => [
                'branch' => 'test-branch',
                'message' => 'Test message',
            ],
            'array_of_strings' => ['test'],
            'ai_response_paths' => [
                ['path' => '/src/path.php'],
            ],
        ]);

        $mockProvider = $this->createMockProviderReturningStructuredResponse($responseJsonWithMissingProperty);
        $facade = $this->createFacadeWithMockedProvider($mockProvider);

        // Act
        $promptResponse = $facade->prompt($promptRequestTransfer);

        // Assert
        $this->assertFalse($promptResponse->getIsSuccessful());
        $this->assertCount($maxRetries, $promptResponse->getErrors());
        $this->assertStringContainsString('Failed to map structured response', $promptResponse->getErrors()->offsetGet(0)->getMessage());
        $this->assertStringContainsString('Attempt 1 failed', $promptResponse->getErrors()->offsetGet(0)->getMessage());
        $this->assertStringContainsString('Attempt 2 failed', $promptResponse->getErrors()->offsetGet(1)->getMessage());
        $this->assertStringContainsString('Attempt 3 failed', $promptResponse->getErrors()->offsetGet(2)->getMessage());
    }

    public function testGivenEmptyCollectionWhenPromptStructuredThenReturnsErrorResponse(): void
    {
        // Arrange
        $structuredSchema = new AiResponseTransfer();
        $promptRequestTransfer = $this->createPromptRequestTransfer()
            ->setStructuredMessage($structuredSchema);

        $responseJsonWithEmptyCollection = json_encode([
            'rand_string' => 'Test String',
            'any_object' => [
                'branch' => 'test-branch',
                'message' => 'Test message',
            ],
            'array_of_strings' => ['test'],
            'ai_response_paths' => [],
        ]);

        $mockProvider = $this->createMockProviderReturningStructuredResponse($responseJsonWithEmptyCollection);
        $facade = $this->createFacadeWithMockedProvider($mockProvider);

        // Act
        $promptResponse = $facade->prompt($promptRequestTransfer);

        // Assert
        $this->assertFalse($promptResponse->getIsSuccessful());
        $this->assertCount(1, $promptResponse->getErrors());
        $this->assertStringContainsString('empty collection', $promptResponse->getErrors()->offsetGet(0)->getMessage());
    }

    public function testGivenInvalidJsonResponseWhenPromptStructuredThenRetriesThreeTimes(): void
    {
        // Arrange
        $maxRetries = 3;
        $structuredSchema = new AiResponseTransfer();
        $promptRequestTransfer = $this->createPromptRequestTransfer()
            ->setStructuredMessage($structuredSchema)
            ->setMaxRetries($maxRetries);

        $mockProvider = $this->createMock(AIProviderInterface::class);
        $mockProvider->method('systemPrompt')->willReturnSelf();

        $mockProvider->expects($this->exactly($maxRetries))
            ->method('structured')
            ->willReturn(new ProviderResponse(new AssistantMessage('invalid json')));

        $facade = $this->createFacadeWithMockedProvider($mockProvider);

        // Act
        $promptResponse = $facade->prompt($promptRequestTransfer);

        // Assert
        $this->assertFalse($promptResponse->getIsSuccessful());
        $this->assertCount($maxRetries, $promptResponse->getErrors());
    }

    public function testGivenFailureThenSuccessWhenPromptStructuredThenSucceedsOnSecondAttempt(): void
    {
        // Arrange
        $maxRetries = 2;
        $structuredSchema = new AiResponseTransfer();
        $promptRequestTransfer = $this->createPromptRequestTransfer()
            ->setStructuredMessage($structuredSchema)
            ->setMaxRetries($maxRetries);

        $mockProvider = $this->createMock(AIProviderInterface::class);
        $mockProvider->method('systemPrompt')->willReturnSelf();

        $validResponse = new AssistantMessage($this->createValidStructuredResponseJson());

        $mockProvider->expects($this->exactly($maxRetries))
            ->method('structured')
            ->willReturnOnConsecutiveCalls(
                new ProviderResponse(new AssistantMessage('invalid json')),
                new ProviderResponse($validResponse),
            );

        $facade = $this->createFacadeWithMockedProvider($mockProvider);

        // Act
        $promptResponse = $facade->prompt($promptRequestTransfer);

        // Assert
        $this->assertTrue($promptResponse->getIsSuccessful());
        $this->assertCount($maxRetries - 1, $promptResponse->getErrors());

        $result = $promptResponse->getStructuredMessage();
        $this->assertInstanceOf(AiResponseTransfer::class, $result);
        $this->assertNotNull($result->getRandString());
    }

    public function testGivenStructuredResponseErrorWhenPromptStructuredThenErrorContainsDetails(): void
    {
        // Arrange
        $maxRetries = 3;
        $structuredSchema = new AiResponseTransfer();
        $promptRequestTransfer = $this->createPromptRequestTransfer()
            ->setStructuredMessage($structuredSchema)
            ->setMaxRetries($maxRetries);

        $invalidResponseJson = json_encode([
            'any_object' => [
                'branch' => 'test-branch',
                'message' => 'Test message',
            ],
        ]);

        $mockProvider = $this->createMockProviderReturningStructuredResponse($invalidResponseJson);
        $facade = $this->createFacadeWithMockedProvider($mockProvider);

        // Act
        $promptResponse = $facade->prompt($promptRequestTransfer);

        // Assert
        $this->assertFalse($promptResponse->getIsSuccessful());
        $this->assertCount($maxRetries, $promptResponse->getErrors());

        $error = $promptResponse->getErrors()->offsetGet(0);
        $this->assertStringContainsString('Failed to map structured response', $error->getMessage());
        $this->assertStringContainsString('Attempt 1 failed', $error->getMessage());
        $this->assertStringContainsString('Response content:', $error->getMessage());
        $this->assertStringContainsString('AiResponseTransfer', $error->getEntityIdentifier());

        $this->assertStringContainsString('Attempt 2 failed', $promptResponse->getErrors()->offsetGet(1)->getMessage());
        $this->assertStringContainsString('Attempt 3 failed', $promptResponse->getErrors()->offsetGet(2)->getMessage());
    }

    public function testGivenNestedTransferObjectWhenPromptStructuredThenNestedObjectIsPopulated(): void
    {
        // Arrange
        $structuredSchema = new AiResponseTransfer();
        $promptRequestTransfer = $this->createPromptRequestTransfer()
            ->setStructuredMessage($structuredSchema);

        $responseJson = json_encode([
            'rand_string' => 'Nested Test',
            'any_object' => [
                'branch' => 'feature/nested-branch',
                'message' => 'Testing nested object mapping',
            ],
            'array_of_strings' => ['nested'],
            'ai_response_paths' => [
                ['path' => '/src/module.php'],
            ],
        ]);

        $mockProvider = $this->createMockProviderReturningStructuredResponse($responseJson);
        $facade = $this->createFacadeWithMockedProvider($mockProvider);

        // Act
        $promptResponse = $facade->prompt($promptRequestTransfer);
        $result = $promptResponse->getStructuredMessage();

        // Assert
        $this->assertInstanceOf(AiResponseBranchInfoTransfer::class, $result->getAnyObject());
        $this->assertSame('feature/nested-branch', $result->getAnyObject()->getBranch());
        $this->assertSame('Testing nested object mapping', $result->getAnyObject()->getMessage());
    }

    public function testGivenCollectionOfTransfersWhenPromptStructuredThenAllItemsArePopulated(): void
    {
        // Arrange
        $structuredSchema = new AiResponseTransfer();
        $promptRequestTransfer = $this->createPromptRequestTransfer()
            ->setStructuredMessage($structuredSchema);

        $responseJson = json_encode([
            'rand_string' => 'Collection Test',
            'any_object' => [
                'branch' => 'feature/collection-branch',
                'message' => 'Testing collection of paths',
            ],
            'array_of_strings' => ['collection', 'multiple'],
            'ai_response_paths' => [
                ['path' => '/src/path/one.php'],
                ['path' => '/src/path/two.php'],
                ['path' => '/src/path/three.php'],
            ],
        ]);

        $mockProvider = $this->createMockProviderReturningStructuredResponse($responseJson);
        $facade = $this->createFacadeWithMockedProvider($mockProvider);

        // Act
        $promptResponse = $facade->prompt($promptRequestTransfer);
        $result = $promptResponse->getStructuredMessage();

        // Assert
        $this->assertCount(3, $result->getAiResponsePaths());

        foreach ($result->getAiResponsePaths() as $pathTransfer) {
            $this->assertInstanceOf(AiResponsePathTransfer::class, $pathTransfer);
            $this->assertNotEmpty($pathTransfer->getPath());
        }

        $this->assertSame('/src/path/one.php', $result->getAiResponsePaths()->offsetGet(0)->getPath());
        $this->assertSame('/src/path/two.php', $result->getAiResponsePaths()->offsetGet(1)->getPath());
        $this->assertSame('/src/path/three.php', $result->getAiResponsePaths()->offsetGet(2)->getPath());
    }

    public function testGivenFailedMappingThenSuccessWhenPromptStructuredThenUsageIsSumOfAllAttempts(): void
    {
        // Arrange
        $promptRequestTransfer = $this->createPromptRequestTransfer()->setStructuredMessage(new AiResponseTransfer())->setMaxRetries(2);
        $mockProvider = $this->createMockProviderReturningStructuredMessages([
            $this->createUnmappableMessageWithUsage(),
            (new AssistantMessage($this->createValidStructuredResponseJson()))->setUsage(new Usage(static::SUCCESSFUL_ATTEMPT_INPUT_TOKENS, static::SUCCESSFUL_ATTEMPT_OUTPUT_TOKENS)),
        ]);

        // Act
        $promptResponse = $this->createFacadeWithMockedProvider($mockProvider)->prompt($promptRequestTransfer);

        // Assert
        $this->assertTrue($promptResponse->getIsSuccessful());
        $this->assertSame(static::FAILED_ATTEMPT_INPUT_TOKENS + static::SUCCESSFUL_ATTEMPT_INPUT_TOKENS, $promptResponse->getMessageOrFail()->getUsageOrFail()->getInputTokens());
        $this->assertSame(static::FAILED_ATTEMPT_OUTPUT_TOKENS + static::SUCCESSFUL_ATTEMPT_OUTPUT_TOKENS, $promptResponse->getMessageOrFail()->getUsageOrFail()->getOutputTokens());
    }

    public function testGivenFailedMappingOnEveryAttemptWhenPromptStructuredThenFailedResponseContainsUsageOfAllAttempts(): void
    {
        // Arrange
        $promptRequestTransfer = $this->createPromptRequestTransfer()->setStructuredMessage(new AiResponseTransfer())->setMaxRetries(2);
        $mockProvider = $this->createMockProviderReturningStructuredMessages([
            $this->createUnmappableMessageWithUsage(),
            $this->createUnmappableMessageWithUsage(),
        ]);

        // Act
        $promptResponse = $this->createFacadeWithMockedProvider($mockProvider)->prompt($promptRequestTransfer);

        // Assert
        $this->assertFalse($promptResponse->getIsSuccessful());
        $this->assertSame(static::FAILED_ATTEMPT_INPUT_TOKENS * 2, $promptResponse->getMessageOrFail()->getUsageOrFail()->getInputTokens());
        $this->assertSame(static::FAILED_ATTEMPT_OUTPUT_TOKENS * 2, $promptResponse->getMessageOrFail()->getUsageOrFail()->getOutputTokens());
    }

    public function testGivenProviderThrowsOnEveryAttemptWhenPromptStructuredThenFailedResponseHasNoMessage(): void
    {
        // Arrange
        $promptRequestTransfer = $this->createPromptRequestTransfer()->setStructuredMessage(new AiResponseTransfer())->setMaxRetries(2);
        $mockProvider = $this->createMock(AIProviderInterface::class);
        $mockProvider->method('structured')->willThrowException(new RuntimeException('Provider is not available.'));

        // Act
        $promptResponse = $this->createFacadeWithMockedProvider($mockProvider)->prompt($promptRequestTransfer);

        // Assert
        $this->assertFalse($promptResponse->getIsSuccessful());
        $this->assertCount(2, $promptResponse->getErrors());
        $this->assertNull($promptResponse->getMessage());
    }

    protected function createPromptRequestTransfer(): PromptRequestTransfer
    {
        $promptMessageTransfer = (new PromptMessageTransfer())
            ->setContent(static::TEST_USER_MESSAGE);

        return (new PromptRequestTransfer())
            ->setAiConfigurationName(static::TEST_AI_ENGINE)
            ->setPromptMessage($promptMessageTransfer);
    }

    protected function createFacadeWithMockedProvider(AIProviderInterface $mockProvider): AiFoundationFacadeInterface
    {
        $mockProviderResolver = $this->createMock(ProviderResolverInterface::class);
        $mockProviderResolver->method('resolve')->willReturn($mockProvider);

        $config = $this->createMockConfig();

        $neuronAiAdapter = new NeuronVendorAiAdapter(
            providerResolver: $mockProviderResolver,
            messageMapper: $this->createNeuronAiMessageMapper(),
            toolMapper: $this->createNeuronAiToolMapper(),
            chatHistoryResolver: $this->createMockChatHistoryResolver(),
            aiConfigurations: $config->getAiConfigurations(),
            aiToolSetPlugins: [],
            postPromptPlugins: [],
        );

        $mockVendorProviderPlugin = $this->createMock(VendorProviderPluginInterface::class);
        $mockVendorProviderPlugin->method('getVendorAdapter')->willReturn($neuronAiAdapter);

        $this->tester->setDependency(
            AiFoundationDependencyProvider::PLUGIN_VENDOR_PROVIDER,
            $mockVendorProviderPlugin,
        );

        return $this->tester->getFacade();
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

    protected function createMockProviderReturningStructuredResponse(string $responseJson): AIProviderInterface
    {
        $mockProvider = $this->createMock(AIProviderInterface::class);
        $mockProvider->method('systemPrompt')->willReturnSelf();
        $mockProvider->method('structured')->willReturn(new ProviderResponse(new AssistantMessage($responseJson)));

        return $mockProvider;
    }

    /**
     * @param list<\NeuronAI\Chat\Messages\Message> $messages
     */
    protected function createMockProviderReturningStructuredMessages(array $messages): AIProviderInterface
    {
        $mockProvider = $this->createMock(AIProviderInterface::class);
        $mockProvider->method('systemPrompt')->willReturnSelf();
        $mockProvider->expects($this->exactly(count($messages)))
            ->method('structured')
            ->willReturnOnConsecutiveCalls(...array_map(static fn (Message $message): ProviderResponse => new ProviderResponse($message), $messages));

        return $mockProvider;
    }

    protected function createUnmappableMessageWithUsage(): AssistantMessage
    {
        $message = new AssistantMessage(static::INVALID_JSON_CONTENT);
        $message->setUsage(new Usage(static::FAILED_ATTEMPT_INPUT_TOKENS, static::FAILED_ATTEMPT_OUTPUT_TOKENS));

        return $message;
    }

    protected function createValidStructuredResponseJson(): string
    {
        return json_encode([
            'rand_string' => 'AI Foundation Implementation',
            'any_object' => [
                'branch' => 'feature/structured-response',
                'message' => 'Structured response implementation for AI foundation',
            ],
            'array_of_strings' => ['ai', 'foundation', 'structured-response'],
            'ai_response_paths' => [
                ['path' => '/src/AiFoundationClient.php'],
                ['path' => '/src/NeuronVendorAiAdapter.php'],
            ],
        ]);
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

    public function createNeuronAiToolMapper(): NeuronAiToolMapperInterface
    {
        return new NeuronAiToolMapper();
    }

    protected function createMockChatHistoryResolver(): ChatHistoryResolverInterface
    {
        $mockChatHistoryResolver = $this->createMock(ChatHistoryResolverInterface::class);
        $mockChatHistoryResolver->method('resolve')->willReturn(null);

        return $mockChatHistoryResolver;
    }
}
