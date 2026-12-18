<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace SprykerTest\Zed\AiFoundation\Business\NeuronAi;

use Codeception\Test\Unit;
use Generated\Shared\Transfer\PromptRequestTransfer;
use Generated\Shared\Transfer\ToolInvocationTransfer;
use SprykerTest\Zed\AiFoundation\AiFoundationBusinessTester;

/**
 * Auto-generated group annotations
 *
 * @group SprykerTest
 * @group Zed
 * @group AiFoundation
 * @group Business
 * @group NeuronAi
 * @group StructuredResponseTypeCheckerTest
 * Add your own group annotations below this line
 */
class StructuredResponseTypeCheckerTest extends Unit
{
    protected AiFoundationBusinessTester $tester;

    /**
     * @dataProvider provideContents
     *
     * @param array<string, mixed> $content
     * @param array<string, array<string>> $expectedProperties
     */
    public function testGivenContentWhenTypesAreCheckedThenOnlyWrongTypesAreFound(array $content, array $expectedProperties): void
    {
        // Act
        $propertiesWithWrongType = $this->tester->getFactory()
            ->createStructuredResponseTypeChecker()
            ->findPropertiesWithWrongType(new PromptRequestTransfer(), $content);

        // Assert
        $this->assertSame($expectedProperties, $propertiesWithWrongType);
    }

    public function testGivenDataWithTypeAndItemsWhenTypesAreCheckedThenOpenArrayPropertyIsAccepted(): void
    {
        // Act
        $propertiesWithWrongType = $this->tester->getFactory()
            ->createStructuredResponseTypeChecker()
            ->findPropertiesWithWrongType(new ToolInvocationTransfer(), ['arguments' => ['type' => 'filter', 'items' => ['a']]]);

        // Assert
        $this->assertSame([], $propertiesWithWrongType);
    }

    /**
     * @return array<string, array<array<string, mixed>>>
     */
    public static function provideContents(): array
    {
        return [
            'list of strings' => [['tool_set_names' => ['one', 'two']], []],
            'empty list' => [['toolSetNames' => []], []],
            'null value' => [['tool_set_names' => null, 'prompt_message' => null], []],
            'number as text' => [['max_retries' => '3'], []],
            'number instead of text' => [['ai_configuration_name' => 3], []],
            'unknown property' => [['unknown' => ['type' => 'string']], []],
            'nested object' => [['prompt_message' => ['content' => 'Text', 'attachments' => [['content' => 'Text']]]], []],
            'definition of a list' => [['tool_set_names' => ['type' => 'array', 'items' => ['type' => 'string']]], ['tool_set_names' => ['tool_set_names']]],
            'data of a list with type and items' => [['tool_set_names' => ['type' => 'filter', 'items' => ['a']]], []],
            'data of a list with type array' => [['tool_set_names' => ['type' => 'array', 'items' => ['a']]], []],
            'text instead of a list' => [['toolSetNames' => 'one'], ['toolSetNames' => ['tool_set_names']]],
            'text instead of a number' => [['max_retries' => 'three'], ['max_retries' => ['max_retries']]],
            'definition of a text' => [['ai_configuration_name' => ['type' => 'string']], ['ai_configuration_name' => ['ai_configuration_name']]],
            'definition in a nested list' => [
                ['prompt_message' => ['attachments' => [['content' => ['type' => 'string']], ['content' => ['type' => 'string']]]]],
                ['prompt_message' => ['prompt_message.attachments.content']],
            ],
        ];
    }
}
