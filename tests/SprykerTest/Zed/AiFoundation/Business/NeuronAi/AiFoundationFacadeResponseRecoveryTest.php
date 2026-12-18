<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace SprykerTest\Zed\AiFoundation\Business\NeuronAi;

use Closure;
use Codeception\Test\Unit;
use Generated\Shared\Transfer\AiToolCallTransfer;
use Generated\Shared\Transfer\ConversationHistoryConditionsTransfer;
use Generated\Shared\Transfer\ConversationHistoryCriteriaTransfer;
use Generated\Shared\Transfer\PromptMessageTransfer;
use Generated\Shared\Transfer\PromptRequestTransfer;
use Generated\Shared\Transfer\PromptResponseTransfer;
use Monolog\Handler\TestHandler;
use NeuronAI\Chat\Messages\Message;
use RuntimeException;
use Spryker\Shared\AiFoundation\AiFoundationConstants;
use Spryker\Shared\Log\LoggerFactory;
use Spryker\Zed\AiFoundation\AiFoundationDependencyProvider;
use Spryker\Zed\AiFoundation\Business\AiFoundationFacadeInterface;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\NeuronVendorAiAdapter;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\ProviderResolver\ProviderResolverInterface;
use Spryker\Zed\AiFoundation\Dependency\Plugin\PostToolCallPluginInterface;
use Spryker\Zed\AiFoundation\Dependency\Tools\ReadOnlyToolPluginInterface;
use Spryker\Zed\AiFoundation\Dependency\Tools\ToolParameter;
use Spryker\Zed\AiFoundation\Dependency\Tools\ToolPluginInterface;
use Spryker\Zed\AiFoundation\Dependency\Tools\ToolSetPluginInterface;
use Spryker\Zed\AiFoundation\Dependency\VendorAdapter\VendorProviderPluginInterface;
use SprykerTest\Zed\AiFoundation\AiFoundationBusinessTester;
use SprykerTest\Zed\AiFoundation\Business\NeuronAi\Transfers\AiResponseTransfer;
use SprykerTest\Zed\AiFoundation\Helper\ScriptedAiProvider;

/**
 * Auto-generated group annotations
 *
 * @group SprykerTest
 * @group Zed
 * @group AiFoundation
 * @group Business
 * @group NeuronAi
 * @group Facade
 * @group AiFoundationFacadeResponseRecoveryTest
 * Add your own group annotations below this line
 */
class AiFoundationFacadeResponseRecoveryTest extends Unit
{
    protected const string AI_CONFIGURATION_NAME = 'response-recovery-test';

    protected const string TOOL_SET_NAME = 'response_recovery_tools';

    protected const string WRITE_TOOL_NAME = 'create_record';

    protected const string SECOND_TOOL_NAME = 'find_record';

    protected const string UNKNOWN_TOOL_NAME = 'invented_tool';

    protected const string WRITE_TOOL_RESULT = 'Record 7 is created.';

    protected const string PARAMETER_TITLE = 'title';

    protected const string FINAL_ANSWER = 'The record is created.';

    protected const string NEXT_QUESTION = 'What is the next step?';

    protected const string NO_MENTION_INSTRUCTION = 'Do not mention';

    protected const string REPORT_FAILURE_INSTRUCTION = 'tell the user what you could not do';

    protected const string NO_SCHEMA_INSTRUCTION = 'not the JSON schema';

    protected const int MAX_REJECTED_ANSWER_LENGTH = 2000;

    protected const string LOG_MESSAGE_FAILURE_AFTER_VALID_ANSWER = 'A step failed after a valid AI answer';

    protected const string LOG_LEVEL_ERROR = 'ERROR';

    protected AiFoundationBusinessTester $tester;

    public function testGivenMissingOptionalPropertyWhenPromptThenAnswerIsAcceptedWithoutExtraCall(): void
    {
        // Arrange
        $provider = new ScriptedAiProvider([$this->encodeAnswer($this->getAnswer([], ['rand_string']))]);
        $promptRequestTransfer = $this->createStructuredPromptRequest()
            ->addOptionalStructuredPropertyName(AiResponseTransfer::RAND_STRING);

        // Act
        $promptResponseTransfer = $this->createFacade($provider)->prompt($promptRequestTransfer);

        // Assert
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
        $this->assertNull($promptResponseTransfer->getStructuredMessage()->getRandString());
        $this->assertSame(1, $provider->getRequestCount());
    }

    /**
     * @dataProvider provideInvalidAnswers
     *
     * @param array<string> $optionalPropertyNames
     */
    public function testGivenInvalidAnswerWhenPromptThenAttemptFailsAndRetryAnswerIsReturned(string $invalidAnswer, array $optionalPropertyNames): void
    {
        // Arrange
        $provider = new ScriptedAiProvider([$invalidAnswer, $this->encodeAnswer($this->getAnswer())]);
        $promptRequestTransfer = $this->createStructuredPromptRequest()
            ->setOptionalStructuredPropertyNames($optionalPropertyNames);

        // Act
        $promptResponseTransfer = $this->createFacade($provider)->prompt($promptRequestTransfer);

        // Assert
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
        $this->assertSame('Value', $promptResponseTransfer->getStructuredMessage()->getRandString());
        $this->assertCount(1, $promptResponseTransfer->getErrors());
        $this->assertSame(2, $provider->getRequestCount());
    }

    /**
     * @return array<string, array<mixed>>
     */
    public static function provideInvalidAnswers(): array
    {
        $schemaEcho = '{"type":"object","properties":{"rand_string":{"type":"string","description":"Random string"}},"required":["rand_string"]}';
        $allProperties = [AiResponseTransfer::RAND_STRING, AiResponseTransfer::ANY_OBJECT, AiResponseTransfer::ARRAY_OF_STRINGS, AiResponseTransfer::AI_RESPONSE_PATHS];

        return [
            'plain text' => ['The record is created.', []],
            'plain text with optional properties' => ['The record is created.', [AiResponseTransfer::RAND_STRING]],
            'schema echo' => [$schemaEcho, []],
            'empty wrapped answer' => ['{"type":"object","properties":{}}', []],
            'missing required property' => ['{"rand_string":"Value"}', [AiResponseTransfer::RAND_STRING]],
            'empty values although all properties are optional' => ['{"rand_string":" ","ai_response_paths":[]}', $allProperties],
        ];
    }

    /**
     * @dataProvider provideRejectedAnswers
     *
     * @param array<string> $optionalPropertyNames
     */
    public function testGivenRejectedAnswerWhenPromptThenRetryHasTheAnswerAndTheReason(
        string $rejectedAnswer,
        string $expectedReason,
        array $optionalPropertyNames = []
    ): void {
        // Arrange
        $provider = new ScriptedAiProvider([$rejectedAnswer, $this->encodeAnswer($this->getAnswer())]);
        $promptRequestTransfer = $this->createStructuredPromptRequest()->setOptionalStructuredPropertyNames($optionalPropertyNames);

        // Act
        $promptResponseTransfer = $this->createFacade($provider)->prompt($promptRequestTransfer);

        // Assert
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
        $this->assertStringContainsString($expectedReason, (string)$promptResponseTransfer->getErrors()->offsetGet(0)->getMessage());
        $this->assertSame(['user', 'assistant', 'user'], $provider->getLastRequestRoles());
        $this->assertSame($rejectedAnswer, $this->getContent($provider->getLastRequest()[1]));
        $this->assertStringContainsString($expectedReason, $this->getContent($provider->getLastRequest()[2]));
        $this->assertStringContainsString(static::NO_SCHEMA_INSTRUCTION, $this->getContent($provider->getLastRequest()[2]));
        $this->assertStringContainsString(static::NO_MENTION_INSTRUCTION, $this->getContent($provider->getLastRequest()[2]));
    }

    /**
     * @return array<string, array<mixed>>
     */
    public static function provideRejectedAnswers(): array
    {
        $validProperties = '"any_object":{"branch":"feature","message":"Text"},"array_of_strings":["one"],"ai_response_paths":[{"path":"/src/one.php"}]';

        return [
            'plain text' => ['The record is created.', 'It is not a valid JSON object.'],
            'repaired answer without a required property' => [sprintf('{"type":"object","properties":{%s}', $validProperties), 'Missing or empty properties: rand_string.'],
            'repaired answer with a definition' => [sprintf('{"type":"object","properties":{"rand_string":{"type":"string"},%s}', $validProperties), 'Properties with a wrong type: rand_string.'],
            'empty object' => ['{}', 'Missing or empty properties: rand_string, any_object, ai_response_paths (empty collection).'],
            'missing property and wrong type' => ['{"rand_string":{"type":"string"},"array_of_strings":["one"]}', 'Missing or empty properties: any_object, ai_response_paths (empty collection). Properties with a wrong type: rand_string.'],
            'blank value although all properties are optional' => [
                '{"rand_string":" ","ai_response_paths":[]}',
                'All properties are empty.',
                [AiResponseTransfer::RAND_STRING, AiResponseTransfer::ANY_OBJECT, AiResponseTransfer::ARRAY_OF_STRINGS, AiResponseTransfer::AI_RESPONSE_PATHS],
            ],
            'wrapped definition without description' => [
                sprintf('{"type":"object","properties":{"rand_string":{"type":"string"},%s}}', $validProperties),
                'Properties with a wrong type: rand_string.',
            ],
            'wrapped definition without type' => [
                sprintf('{"type":"object","properties":{"rand_string":{"description":"Random string"},%s}}', $validProperties),
                'Properties with a wrong type: rand_string.',
            ],
            'definitions without wrapper' => [
                '{"rand_string":{"type":"string","description":"Random string"},"any_object":{"type":"object","properties":{"branch":{"type":"string"}}},"array_of_strings":{"type":"array","items":{"type":"string"}},"ai_response_paths":{"type":"array","items":{"type":"object"}}}',
                'Properties with a wrong type: rand_string, any_object, array_of_strings, ai_response_paths.',
            ],
            'definition in a nested object' => [
                '{"rand_string":"Value","any_object":{"branch":{"type":"string"},"message":"Text"},"array_of_strings":["one"],"ai_response_paths":[{"path":"/src/one.php"}]}',
                'Properties with a wrong type: any_object.branch.',
            ],
            'definition in a list item' => [
                '{"rand_string":"Value","any_object":{"branch":"feature","message":"Text"},"array_of_strings":["one"],"ai_response_paths":[{"path":{"type":"string"}}]}',
                'Properties with a wrong type: ai_response_paths.path.',
            ],
            'text instead of objects' => [
                '{"rand_string":"Value","any_object":"feature","array_of_strings":"one","ai_response_paths":["/src/one.php"]}',
                'Properties with a wrong type: any_object, array_of_strings, ai_response_paths.',
            ],
        ];
    }

    public function testGivenEmptyAnswerWhenPromptThenRetryHasNoEmptyMessage(): void
    {
        // Arrange
        $provider = new ScriptedAiProvider([' ', $this->encodeAnswer($this->getAnswer())]);

        // Act
        $promptResponseTransfer = $this->createFacade($provider)->prompt($this->createStructuredPromptRequest());

        // Assert
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
        $this->assertSame(['user', 'assistant', 'user'], $provider->getLastRequestRoles());
        $this->assertNotSame('', trim($this->getContent($provider->getLastRequest()[1])));
    }

    public function testGivenLongRejectedAnswerWhenPromptThenRetryHasOnlyItsStart(): void
    {
        // Arrange
        $provider = new ScriptedAiProvider([str_repeat('ä', 5000), $this->encodeAnswer($this->getAnswer())]);

        // Act
        $this->createFacade($provider)->prompt($this->createStructuredPromptRequest());

        // Assert
        $this->assertSame(str_repeat('ä', static::MAX_REJECTED_ANSWER_LENGTH), $this->getContent($provider->getLastRequest()[1]));
    }

    public function testGivenRejectedAnswerWhenPromptThenHistoryHasOnlyTheQuestionAndTheValidAnswer(): void
    {
        // Arrange
        $conversationReference = uniqid('response-recovery-');
        $provider = new ScriptedAiProvider([static::FINAL_ANSWER, $this->encodeAnswer($this->getAnswer())]);
        $facade = $this->createFacade($provider);

        // Act
        $facade->prompt($this->createStructuredPromptRequest()->setConversationReference($conversationReference));

        // Assert
        $this->assertCount(3, $provider->getLastRequest());
        $this->assertSame(
            [AiFoundationConstants::MESSAGE_TYPE_USER, AiFoundationConstants::MESSAGE_TYPE_ASSISTANT],
            $this->getHistoryMessageTypes($facade, $conversationReference),
        );
        $this->assertSame($this->getAnswer(), json_decode($this->getLastHistoryContent($facade, $conversationReference), true));
    }

    public function testGivenRejectedAnswerInConversationWhenNextPromptThenModelGetsNoCorrection(): void
    {
        // Arrange
        $conversationReference = uniqid('response-recovery-');
        $provider = new ScriptedAiProvider([static::FINAL_ANSWER, $this->encodeAnswer($this->getAnswer()), $this->encodeAnswer($this->getAnswer())]);
        $facade = $this->createFacade($provider);
        $facade->prompt($this->createStructuredPromptRequest()->setConversationReference($conversationReference));
        $nextPromptRequestTransfer = $this->createStructuredPromptRequest()->setConversationReference($conversationReference);
        $nextPromptRequestTransfer->getPromptMessageOrFail()->setContent(static::NEXT_QUESTION);

        // Act
        $facade->prompt($nextPromptRequestTransfer);

        // Assert
        $this->assertSame(3, $provider->getRequestCount());
        $this->assertSame(['user', 'assistant', 'user'], $provider->getLastRequestRoles());
        $this->assertSame($this->createPromptRequest()->getPromptMessageOrFail()->getContent(), $this->getContent($provider->getLastRequest()[0]));
        $this->assertSame($this->getAnswer(), json_decode($this->getContent($provider->getLastRequest()[1]), true));
        $this->assertSame(static::NEXT_QUESTION, $this->getContent($provider->getLastRequest()[2]));
    }

    public function testGivenAnswerWrappedInSchemaWhenPromptThenAnswerIsUnwrappedInResponseAndHistory(): void
    {
        // Arrange
        $conversationReference = uniqid('response-recovery-');
        $answer = $this->getAnswer();
        $provider = new ScriptedAiProvider([$this->encodeAnswer(['type' => 'object', 'properties' => $answer])]);
        $facade = $this->createFacade($provider);

        // Act
        $promptResponseTransfer = $facade->prompt($this->createStructuredPromptRequest()->setConversationReference($conversationReference));

        // Assert
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
        $this->assertSame('Value', $promptResponseTransfer->getStructuredMessage()->getRandString());
        $this->assertSame(1, $provider->getRequestCount());
        $this->assertSame($answer, json_decode((string)$promptResponseTransfer->getMessage()->getContent(), true));
        $this->assertSame($answer, json_decode($this->getLastHistoryContent($facade, $conversationReference), true));
    }

    /**
     * @dataProvider provideWrappedAnswersWithoutLastClosingBrace
     */
    public function testGivenWrappedAnswerWithoutItsLastClosingBraceWhenPromptThenAnswerIsRepairedWithoutExtraCall(string $answer): void
    {
        // Arrange
        $conversationReference = uniqid('response-recovery-');
        $provider = new ScriptedAiProvider([$answer]);
        $facade = $this->createFacade($provider);

        // Act
        $promptResponseTransfer = $facade->prompt($this->createStructuredPromptRequest()->setConversationReference($conversationReference));

        // Assert
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
        $this->assertCount(0, $promptResponseTransfer->getErrors());
        $this->assertSame(1, $provider->getRequestCount());
        $this->assertEquals($this->getAnswer(), json_decode((string)$promptResponseTransfer->getMessage()->getContent(), true));
        $this->assertEquals($this->getAnswer(), json_decode($this->getLastHistoryContent($facade, $conversationReference), true));
    }

    /**
     * @return array<string, array<string>>
     */
    public static function provideWrappedAnswersWithoutLastClosingBrace(): array
    {
        return [
            'wrapped answer' => ['{"type":"object","properties":{"rand_string":"Value","any_object":{"branch":"feature","message":"Text"},"array_of_strings":["one"],"ai_response_paths":[{"path":"/src/one.php"}]}'],
            'wrapped answer without type' => ['{"properties":{"rand_string":"Value","any_object":{"branch":"feature","message":"Text"},"array_of_strings":["one"],"ai_response_paths":[{"path":"/src/one.php"}]}'],
            'wrapped answer with a line break at its end' => ['{"type":"object","properties":{"rand_string":"Value","any_object":{"branch":"feature","message":"Text"},"array_of_strings":["one"],"ai_response_paths":[{"path":"/src/one.php"}]}' . PHP_EOL],
        ];
    }

    /**
     * @dataProvider provideCutAnswers
     */
    public function testGivenCutAnswerWhenPromptThenAnswerIsNotRepaired(string $cutAnswer): void
    {
        // Arrange
        $provider = new ScriptedAiProvider([$cutAnswer, $this->encodeAnswer($this->getAnswer())]);
        $promptRequestTransfer = $this->createStructuredPromptRequest()
            ->addOptionalStructuredPropertyName(AiResponseTransfer::RAND_STRING);

        // Act
        $promptResponseTransfer = $this->createFacade($provider)->prompt($promptRequestTransfer);

        // Assert
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
        $this->assertSame('Value', $promptResponseTransfer->getStructuredMessage()->getRandString());
        $this->assertSame(2, $provider->getRequestCount());
        $this->assertStringContainsString('It is not a valid JSON object.', $this->getContent($provider->getLastRequest()[2]));
    }

    /**
     * @return array<string, array<string>>
     */
    public static function provideCutAnswers(): array
    {
        $start = '{"type":"object","properties":{"any_object":{"branch":"feature","message":"Text"},"array_of_strings":["one"],';

        return [
            'in a string' => [$start . '"ai_response_paths":[{"path":"/src/one.php"}],"rand_string":"Val'],
            'in a string after a brace' => [$start . '"ai_response_paths":[{"path":"/src/one.php"}],"rand_string":"Use {id}'],
            'in a list' => [$start . '"rand_string":"Value","ai_response_paths":[{"path":"/src/one.php"}'],
            'after a comma' => [$start . '"rand_string":"Value","ai_response_paths":[{"path":"/src/one.php"}],'],
            'after a property name' => [$start . '"rand_string":'],
            'after a value' => [$start . '"ai_response_paths":[{"path":"/src/one.php"}],"rand_string":"Value"'],
            'after a nested object' => ['{"array_of_strings":["one"],"ai_response_paths":[{"path":"/src/one.php"}],"any_object":{"branch":"feature","message":"Text"}'],
            'after a nested object in the wrapper' => ['{"type":"object","properties":{"array_of_strings":["one"],"ai_response_paths":[{"path":"/src/one.php"}],"any_object":{"branch":"feature","message":"Text"}'],
            'with text before the answer' => ['The answer: ' . $start . '"rand_string":"Value","ai_response_paths":[{"path":"/src/one.php"}]}'],
        ];
    }

    public function testGivenPlainPromptWhenAnswerHasNoLastClosingBraceThenContentIsNotChanged(): void
    {
        // Arrange
        $provider = new ScriptedAiProvider(['{"title":{"en":"Text"}']);

        // Act
        $promptResponseTransfer = $this->createFacade($provider)->prompt($this->createPromptRequest());

        // Assert
        $this->assertSame('{"title":{"en":"Text"}', $promptResponseTransfer->getMessage()->getContent());
    }

    public function testGivenAnswerThatHasAnUndeclaredPropertiesFieldWhenPromptThenAnswerIsNotUnwrapped(): void
    {
        // Arrange
        $answer = $this->getAnswer() + ['type' => 'object', 'properties' => ['rand_string' => 'Other']];
        $provider = new ScriptedAiProvider([$this->encodeAnswer($answer)]);

        // Act
        $promptResponseTransfer = $this->createFacade($provider)->prompt($this->createStructuredPromptRequest());

        // Assert
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
        $this->assertSame('Value', $promptResponseTransfer->getStructuredMessage()->getRandString());
    }

    public function testGivenInvalidAnswerAfterWriteToolWhenPromptThenRetryRequestsOnlyTheFinalAnswer(): void
    {
        // Arrange
        $executionCount = 0;
        $conversationReference = uniqid('response-recovery-');
        $provider = new ScriptedAiProvider([
            [$this->createWriteToolCall()],
            static::FINAL_ANSWER,
            $this->encodeAnswer($this->getAnswer()),
        ]);
        $facade = $this->createFacade($provider, [$this->createCountingTool(static::WRITE_TOOL_NAME, $executionCount)]);

        // Act
        $promptResponseTransfer = $facade->prompt($this->createStructuredPromptRequest()->setConversationReference($conversationReference));

        // Assert
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
        $this->assertSame(1, $executionCount);
        $this->assertSame(['user', 'assistant', 'user', 'assistant', 'user'], $provider->getLastRequestRoles());
        $this->assertSame(static::FINAL_ANSWER, $this->getContent($provider->getLastRequest()[3]));
        $this->assertStringContainsString('It is not a valid JSON object', $this->getContent($provider->getLastRequest()[4]));
        $this->assertStringContainsString(static::NO_MENTION_INSTRUCTION, $this->getContent($provider->getLastRequest()[4]));
        $this->assertSame(static::WRITE_TOOL_RESULT, $provider->getLastRequest()[2]->getToolCalls()[0]->getResult());
        $this->assertSame(
            [AiFoundationConstants::MESSAGE_TYPE_USER, AiFoundationConstants::MESSAGE_TYPE_TOOL_CALL, AiFoundationConstants::MESSAGE_TYPE_TOOL_RESULT, AiFoundationConstants::MESSAGE_TYPE_ASSISTANT],
            $this->getHistoryMessageTypes($facade, $conversationReference),
        );
    }

    /**
     * @dataProvider provideRetryCauses
     *
     * @param array<mixed> $failedAttempt
     */
    public function testGivenModelRepeatsWriteToolInRetryWhenPromptThenToolRunsOnce(array $failedAttempt): void
    {
        // Arrange
        $executionCount = 0;
        $provider = new ScriptedAiProvider([
            [$this->createWriteToolCall('First title')],
            ...$failedAttempt,
            [$this->createWriteToolCall('Other title')],
            $this->encodeAnswer($this->getAnswer()),
        ]);
        $facade = $this->createFacade($provider, [$this->createCountingTool(static::WRITE_TOOL_NAME, $executionCount)]);

        // Act
        $promptResponseTransfer = $facade->prompt($this->createStructuredPromptRequest());

        // Assert
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
        $this->assertSame(1, $executionCount);
        $this->assertStringContainsString(static::NO_MENTION_INSTRUCTION, $this->getLastToolResult($provider));
    }

    /**
     * @return array<string, array<mixed>>
     */
    public static function provideRetryCauses(): array
    {
        $cutWrappedAnswer = '{"type":"object","properties":{"rand_string":"Value","any_object":{"branch":"feature","message":"Text"},"array_of_strings":["one"],"ai_response_paths":[{"path":"/src/one.php"}';

        return [
            'invalid final answer' => [[static::FINAL_ANSWER]],
            'wrapped answer that is cut in a list' => [[$cutWrappedAnswer]],
            'failed provider request' => [[new RuntimeException('The provider is not available.')]],
        ];
    }

    public function testGivenProviderFailsAfterWriteToolWhenPlainPromptThenRetryKeepsTheToolResult(): void
    {
        // Arrange
        $executionCount = 0;
        $provider = new ScriptedAiProvider([
            [$this->createWriteToolCall()],
            new RuntimeException('The provider is not available.'),
            static::FINAL_ANSWER,
        ]);
        $facade = $this->createFacade($provider, [$this->createCountingTool(static::WRITE_TOOL_NAME, $executionCount)]);

        // Act
        $promptResponseTransfer = $facade->prompt($this->createPromptRequest());

        // Assert
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
        $this->assertSame(static::FINAL_ANSWER, $promptResponseTransfer->getMessage()->getContent());
        $this->assertSame(1, $executionCount);
        $this->assertSame(static::WRITE_TOOL_RESULT, $provider->getLastRequest()[2]->getToolCalls()[0]->getResult());
    }

    public function testGivenSecondToolOfOneMessageFailsWhenPromptThenRetryDoesNotRepeatTheFirstTool(): void
    {
        // Arrange
        $executionCount = 0;
        $provider = new ScriptedAiProvider([
            [$this->createWriteToolCall(), [ScriptedAiProvider::TOOL_NAME => static::SECOND_TOOL_NAME]],
            [$this->createWriteToolCall()],
            static::FINAL_ANSWER,
        ]);
        $facade = $this->createFacade($provider, [
            $this->createCountingTool(static::WRITE_TOOL_NAME, $executionCount),
            $this->createTool(static::SECOND_TOOL_NAME, static fn (): string => throw new RuntimeException('Secret database host.')),
        ]);

        // Act
        $promptResponseTransfer = $facade->prompt($this->createPromptRequest());

        // Assert
        $failedToolResult = (string)$provider->getLastRequest()[2]->getToolCalls()[1]->getResult();
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
        $this->assertSame(1, $executionCount);
        $this->assertStringNotContainsString('Secret', $failedToolResult);
        $this->assertStringContainsString(static::NO_MENTION_INSTRUCTION, $failedToolResult);
        $this->assertStringContainsString(static::REPORT_FAILURE_INSTRUCTION, $failedToolResult);
    }

    public function testGivenToolFailsWhenPromptThenRetryDoesNotRepeatTheFailedTool(): void
    {
        // Arrange
        $executionCount = 0;
        $failingTool = $this->createTool(static::SECOND_TOOL_NAME, static function () use (&$executionCount): string {
            $executionCount++;

            throw new RuntimeException('The connection was lost after the write.');
        });
        $failingToolCall = [ScriptedAiProvider::TOOL_NAME => static::SECOND_TOOL_NAME];
        $provider = new ScriptedAiProvider([[$failingToolCall], [$failingToolCall], static::FINAL_ANSWER]);

        // Act
        $promptResponseTransfer = $this->createFacade($provider, [$failingTool])->prompt($this->createPromptRequest());

        // Assert
        $refusedToolResult = (string)$provider->getLastRequest()[4]->getToolCalls()[0]->getResult();
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
        $this->assertSame(1, $executionCount);
        $this->assertStringContainsString('failed', $refusedToolResult);
        $this->assertStringNotContainsString('earlier result', $refusedToolResult);
        $this->assertStringContainsString(static::NO_MENTION_INSTRUCTION, $refusedToolResult);
        $this->assertStringContainsString(static::REPORT_FAILURE_INSTRUCTION, $refusedToolResult);
    }

    /**
     * @dataProvider provideReadToolTitles
     */
    public function testGivenModelRepeatsReadToolInRetryWhenPromptThenToolRunsAgain(string $titleInRetry): void
    {
        // Arrange
        $titles = [];
        $readTool = $this->createReadTool(static::WRITE_TOOL_NAME, static function (string $title) use (&$titles): string {
            $titles[] = $title;

            return sprintf('Result of %s', $title);
        }, [new ToolParameter(static::PARAMETER_TITLE, 'string', 'The title', true)]);
        $provider = new ScriptedAiProvider([
            [$this->createWriteToolCall('First title')],
            new RuntimeException('The provider is not available.'),
            [$this->createWriteToolCall($titleInRetry)],
            static::FINAL_ANSWER,
        ]);

        // Act
        $promptResponseTransfer = $this->createFacade($provider, [$readTool])->prompt($this->createPromptRequest());

        // Assert
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
        $this->assertSame(['First title', $titleInRetry], $titles);
        $this->assertSame(sprintf('Result of %s', $titleInRetry), $provider->getLastRequest()[4]->getToolCalls()[0]->getResult());
    }

    /**
     * @return array<string, array<string>>
     */
    public static function provideReadToolTitles(): array
    {
        return [
            'other arguments' => ['Other title'],
            'same arguments' => ['First title'],
        ];
    }

    public function testGivenReadToolFailsWhenPromptThenRetryRunsItAgain(): void
    {
        // Arrange
        $executionCount = 0;
        $readTool = $this->createReadTool(static::SECOND_TOOL_NAME, static function () use (&$executionCount): string {
            $executionCount++;

            return $executionCount === 1 ? throw new RuntimeException('The connection was lost.') : static::WRITE_TOOL_RESULT;
        });
        $readToolCall = [ScriptedAiProvider::TOOL_NAME => static::SECOND_TOOL_NAME];
        $provider = new ScriptedAiProvider([[$readToolCall], [$readToolCall], static::FINAL_ANSWER]);

        // Act
        $promptResponseTransfer = $this->createFacade($provider, [$readTool])->prompt($this->createPromptRequest());

        // Assert
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
        $this->assertSame(2, $executionCount);
        $this->assertSame(static::WRITE_TOOL_RESULT, $provider->getLastRequest()[4]->getToolCalls()[0]->getResult());
    }

    public function testGivenModelRepeatsRefusedToolWhenPromptThenPromptFailsAfterALimitedNumberOfRequests(): void
    {
        // Arrange
        $executionCount = 0;
        $provider = new ScriptedAiProvider([
            [$this->createWriteToolCall()],
            new RuntimeException('The provider is not available.'),
            ...array_fill(0, 20, [$this->createWriteToolCall()]),
        ]);
        $facade = $this->createFacade($provider, [$this->createCountingTool(static::WRITE_TOOL_NAME, $executionCount)]);

        // Act
        $promptResponseTransfer = $facade->prompt($this->createPromptRequest());

        // Assert
        $this->assertFalse($promptResponseTransfer->getIsSuccessful());
        $this->assertStringContainsString(static::WRITE_TOOL_NAME, $promptResponseTransfer->getErrors()->offsetGet(1)->getMessage());
        $this->assertSame(1, $executionCount);
        $this->assertSame(5, $provider->getRequestCount());
    }

    public function testGivenHistoryWriteFailsWhenPromptThenValidAnswerIsReturnedWithoutExtraCall(): void
    {
        // Arrange
        $provider = new ScriptedAiProvider([$this->encodeAnswer($this->getAnswer()), $this->encodeAnswer($this->getAnswer())]);
        $promptRequestTransfer = $this->createStructuredPromptRequest()->setConversationReference(str_repeat('a', 1000));
        $testHandler = new TestHandler();

        // Act
        $promptResponseTransfer = $this->promptWithLogHandler($this->createFacade($provider), $promptRequestTransfer, $testHandler);

        // Assert
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
        $this->assertGreaterThan(0, $promptResponseTransfer->getErrors()->count());
        $this->assertSame(1, $provider->getRequestCount());
        $this->assertCount(1, $this->getErrorLogMessagesContaining($testHandler, static::LOG_MESSAGE_FAILURE_AFTER_VALID_ANSWER));
    }

    protected function promptWithLogHandler(
        AiFoundationFacadeInterface $aiFoundationFacade,
        PromptRequestTransfer $promptRequestTransfer,
        TestHandler $testHandler
    ): PromptResponseTransfer {
        /** @var \Monolog\Logger $logger */
        $logger = LoggerFactory::getInstance();
        $logger->pushHandler($testHandler);

        try {
            return $aiFoundationFacade->prompt($promptRequestTransfer);
        } finally {
            $logger->popHandler();
        }
    }

    /**
     * @return array<string>
     */
    protected function getErrorLogMessagesContaining(TestHandler $testHandler, string $text): array
    {
        $messages = [];

        foreach ($testHandler->getRecords() as $record) {
            if ($record['level_name'] === static::LOG_LEVEL_ERROR && str_contains($record['message'], $text)) {
                $messages[] = $record['message'];
            }
        }

        return $messages;
    }

    public function testGivenPostToolCallPluginFailsWhenPromptThenRetryDoesNotRepeatTheTool(): void
    {
        // Arrange
        $executionCount = 0;
        $postToolCallPluginMock = $this->createMock(PostToolCallPluginInterface::class);
        $postToolCallPluginMock->method('postToolCall')->willReturnOnConsecutiveCalls(
            $this->throwException(new RuntimeException('The plugin failed.')),
        );
        $provider = new ScriptedAiProvider([[$this->createWriteToolCall()], static::FINAL_ANSWER]);
        $facade = $this->createFacade(
            $provider,
            [$this->createCountingTool(static::WRITE_TOOL_NAME, $executionCount)],
            [$postToolCallPluginMock],
        );

        // Act
        $promptResponseTransfer = $facade->prompt($this->createPromptRequest());

        // Assert
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
        $this->assertSame(1, $executionCount);
        $this->assertSame(static::WRITE_TOOL_RESULT, $provider->getLastRequest()[2]->getToolCalls()[0]->getResult());
    }

    public function testGivenToolCallWithoutRequiredParameterWhenPromptThenModelCanCorrectTheCallInTheRetry(): void
    {
        // Arrange
        $executionCount = 0;
        $provider = new ScriptedAiProvider([
            [[ScriptedAiProvider::TOOL_NAME => static::WRITE_TOOL_NAME]],
            [$this->createWriteToolCall()],
            static::FINAL_ANSWER,
        ]);
        $facade = $this->createFacade($provider, [$this->createCountingTool(static::WRITE_TOOL_NAME, $executionCount)]);

        // Act
        $promptResponseTransfer = $facade->prompt($this->createPromptRequest());

        // Assert
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
        $this->assertSame(1, $executionCount);
        $this->assertStringContainsString(static::PARAMETER_TITLE, (string)$provider->getLastRequest()[2]->getToolCalls()[0]->getResult());
    }

    public function testGivenUnknownToolWhenPromptThenModelIsInformedAndTheAttemptContinues(): void
    {
        // Arrange
        $executionCount = 0;
        $provider = new ScriptedAiProvider([
            [$this->createWriteToolCall(), [ScriptedAiProvider::TOOL_NAME => static::UNKNOWN_TOOL_NAME]],
            [$this->createWriteToolCall()],
            static::FINAL_ANSWER,
        ]);
        $facade = $this->createFacade($provider, [$this->createCountingTool(static::WRITE_TOOL_NAME, $executionCount)]);

        // Act
        $promptResponseTransfer = $facade->prompt($this->createPromptRequest()->setMaxRetries(1));

        // Assert
        $this->assertTrue($promptResponseTransfer->getIsSuccessful());
        $this->assertCount(0, $promptResponseTransfer->getErrors());
        $this->assertSame(1, $executionCount);
        $this->assertSame(['user', 'assistant', 'user', 'assistant', 'user'], $provider->getLastRequestRoles());
        $this->assertStringContainsString(static::UNKNOWN_TOOL_NAME, $this->getContent($provider->getLastRequest()[2]));
        $this->assertStringContainsString(static::NO_MENTION_INSTRUCTION, $this->getContent($provider->getLastRequest()[2]));
    }

    public function testGivenModelRepeatsUnknownToolWhenPromptThenPromptFailsAfterALimitedNumberOfRequests(): void
    {
        // Arrange
        $provider = new ScriptedAiProvider(array_fill(0, 20, [[ScriptedAiProvider::TOOL_NAME => static::UNKNOWN_TOOL_NAME]]));

        // Act
        $promptResponseTransfer = $this->createFacade($provider)->prompt($this->createPromptRequest());

        // Assert
        $this->assertFalse($promptResponseTransfer->getIsSuccessful());
        $this->assertStringContainsString(static::UNKNOWN_TOOL_NAME, $promptResponseTransfer->getErrors()->offsetGet(0)->getMessage());
        $this->assertSame(4, $provider->getRequestCount());
    }

    public function testGivenToolRefusedInRetryWhenPromptThenPostToolCallPluginReceivesARefusedCall(): void
    {
        // Arrange
        $executionCount = 0;
        $executionFlags = [];
        $postToolCallPluginMock = $this->createMock(PostToolCallPluginInterface::class);
        $postToolCallPluginMock->method('postToolCall')->willReturnCallback(
            static function (AiToolCallTransfer $aiToolCallTransfer) use (&$executionFlags): void {
                $executionFlags[] = $aiToolCallTransfer->getIsExecutionAllowed();
            },
        );
        $provider = new ScriptedAiProvider([
            [$this->createWriteToolCall()],
            static::FINAL_ANSWER,
            [$this->createWriteToolCall()],
            $this->encodeAnswer($this->getAnswer()),
        ]);

        // Act
        $this->createFacade(
            $provider,
            [$this->createCountingTool(static::WRITE_TOOL_NAME, $executionCount)],
            [$postToolCallPluginMock],
        )->prompt($this->createStructuredPromptRequest());

        // Assert
        $this->assertSame([true, false], $executionFlags);
    }

    /**
     * @param array<string, mixed> $overrides
     * @param array<string> $removedKeys
     *
     * @return array<string, mixed>
     */
    protected function getAnswer(array $overrides = [], array $removedKeys = []): array
    {
        return array_diff_key(array_merge([
            'rand_string' => 'Value',
            'any_object' => ['branch' => 'feature', 'message' => 'Text'],
            'array_of_strings' => ['one'],
            'ai_response_paths' => [['path' => '/src/one.php']],
        ], $overrides), array_flip($removedKeys));
    }

    /**
     * @param array<string, mixed> $answer
     */
    protected function encodeAnswer(array $answer): string
    {
        return (string)json_encode($answer);
    }

    protected function getLastToolResult(ScriptedAiProvider $provider): string
    {
        $messages = $provider->getLastRequest();

        return (string)$messages[array_key_last($messages)]->getToolCalls()[0]->getResult();
    }

    protected function getContent(Message $message): string
    {
        return (string)$message->getContent();
    }

    /**
     * @return array<string, mixed>
     */
    protected function createWriteToolCall(string $title = 'Title'): array
    {
        return [
            ScriptedAiProvider::TOOL_NAME => static::WRITE_TOOL_NAME,
            ScriptedAiProvider::TOOL_ARGUMENTS => [static::PARAMETER_TITLE => $title],
        ];
    }

    protected function createCountingTool(string $name, int &$executionCount): ToolPluginInterface
    {
        return $this->createTool($name, static function () use (&$executionCount): string {
            $executionCount++;

            return static::WRITE_TOOL_RESULT;
        }, [new ToolParameter(static::PARAMETER_TITLE, 'string', 'The title', true)]);
    }

    /**
     * @param array<\Spryker\Zed\AiFoundation\Dependency\Tools\ToolParameterInterface> $parameters
     */
    protected function createTool(string $name, Closure $callback, array $parameters = []): ToolPluginInterface
    {
        $toolPluginMock = $this->createMock(ToolPluginInterface::class);
        $toolPluginMock->method('getName')->willReturn($name);
        $toolPluginMock->method('getDescription')->willReturn('A test tool');
        $toolPluginMock->method('getParameters')->willReturn($parameters);
        $toolPluginMock->method('execute')->willReturnCallback(static fn (mixed ...$arguments): string => $callback());

        return $toolPluginMock;
    }

    /**
     * @param array<\Spryker\Zed\AiFoundation\Dependency\Tools\ToolParameterInterface> $parameters
     */
    protected function createReadTool(string $name, Closure $callback, array $parameters = []): ReadOnlyToolPluginInterface
    {
        return new class ($name, $callback, $parameters) implements ReadOnlyToolPluginInterface {
            /**
             * @param array<\Spryker\Zed\AiFoundation\Dependency\Tools\ToolParameterInterface> $parameters
             */
            public function __construct(protected string $name, protected Closure $callback, protected array $parameters)
            {
            }

            public function getName(): string
            {
                return $this->name;
            }

            public function getDescription(): string
            {
                return 'A test tool that only reads data';
            }

            /**
             * @return array<\Spryker\Zed\AiFoundation\Dependency\Tools\ToolParameterInterface>
             */
            public function getParameters(): array
            {
                return $this->parameters;
            }

            public function execute(mixed ...$arguments): mixed
            {
                return ($this->callback)(...$arguments);
            }
        };
    }

    protected function createPromptRequest(): PromptRequestTransfer
    {
        return (new PromptRequestTransfer())
            ->setAiConfigurationName(static::AI_CONFIGURATION_NAME)
            ->setPromptMessage((new PromptMessageTransfer())->setContent('Create a record.'))
            ->addToolSetName(static::TOOL_SET_NAME)
            ->setMaxRetries(2);
    }

    protected function createStructuredPromptRequest(): PromptRequestTransfer
    {
        return $this->createPromptRequest()->setStructuredMessage(new AiResponseTransfer());
    }

    protected function getLastHistoryContent(AiFoundationFacadeInterface $facade, string $conversationReference): string
    {
        $messages = $this->getHistoryMessages($facade, $conversationReference);

        return (string)end($messages)->getContent();
    }

    /**
     * @return array<string|null>
     */
    protected function getHistoryMessageTypes(AiFoundationFacadeInterface $facade, string $conversationReference): array
    {
        return array_map(
            static fn (PromptMessageTransfer $promptMessageTransfer): ?string => $promptMessageTransfer->getType(),
            $this->getHistoryMessages($facade, $conversationReference),
        );
    }

    /**
     * @return array<\Generated\Shared\Transfer\PromptMessageTransfer>
     */
    protected function getHistoryMessages(AiFoundationFacadeInterface $facade, string $conversationReference): array
    {
        $conversationHistoryCollectionTransfer = $facade->getConversationHistoryCollection(
            (new ConversationHistoryCriteriaTransfer())->setConversationHistoryConditions(
                (new ConversationHistoryConditionsTransfer())->addConversationReference($conversationReference),
            ),
        );

        return $conversationHistoryCollectionTransfer->getConversationHistories()->offsetGet(0)->getMessages()->getArrayCopy();
    }

    /**
     * @param array<\Spryker\Zed\AiFoundation\Dependency\Tools\ToolPluginInterface> $toolPlugins
     * @param array<\Spryker\Zed\AiFoundation\Dependency\Plugin\PostToolCallPluginInterface> $postToolCallPlugins
     */
    protected function createFacade(
        ScriptedAiProvider $provider,
        array $toolPlugins = [],
        array $postToolCallPlugins = []
    ): AiFoundationFacadeInterface {
        $providerResolverMock = $this->createMock(ProviderResolverInterface::class);
        $providerResolverMock->method('resolve')->willReturn($provider);

        $toolSetPluginMock = $this->createMock(ToolSetPluginInterface::class);
        $toolSetPluginMock->method('getName')->willReturn(static::TOOL_SET_NAME);
        $toolSetPluginMock->method('getTools')->willReturn($toolPlugins);

        $vendorProviderPluginMock = $this->createMock(VendorProviderPluginInterface::class);
        $vendorProviderPluginMock->method('getVendorAdapter')->willReturn(new NeuronVendorAiAdapter(
            providerResolver: $providerResolverMock,
            messageMapper: $this->tester->getFactory()->createNeuronAiMessageMapper(),
            toolMapper: $this->tester->getFactory()->createNeuronAiToolMapper(),
            chatHistoryResolver: $this->tester->getFactory()->createNeuronAiChatHistoryResolver(),
            structuredResponseNormalizer: $this->tester->getFactory()->createStructuredResponseNormalizer(),
            aiConfigurations: [
            static::AI_CONFIGURATION_NAME => [
                'provider_name' => AiFoundationConstants::PROVIDER_BEDROCK,
                'provider_config' => ['model' => 'scripted-model'],
            ]],
            aiToolSetPlugins: [$toolSetPluginMock],
            postPromptPlugins: [],
            postToolCallPlugins: $postToolCallPlugins,
        ));

        $this->tester->setDependency(AiFoundationDependencyProvider::PLUGIN_VENDOR_PROVIDER, $vendorProviderPluginMock);

        return $this->tester->getFacade();
    }
}
