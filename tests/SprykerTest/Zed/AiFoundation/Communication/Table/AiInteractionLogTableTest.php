<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace SprykerTest\Zed\AiFoundation\Communication\Table;

use Codeception\Test\Unit;
use Generated\Shared\Transfer\AiPriceMapTransfer;
use Orm\Zed\AiFoundation\Persistence\Map\SpyAiInteractionLogTableMap;
use Orm\Zed\AiFoundation\Persistence\SpyAiInteractionLog;
use Spryker\Zed\AiFoundation\Communication\Cost\AiInteractionCostFormatterInterface;
use SprykerTest\Zed\AiFoundation\AiFoundationCommunicationTester;

/**
 * Auto-generated group annotations
 *
 * @group SprykerTest
 * @group Zed
 * @group AiFoundation
 * @group Communication
 * @group Table
 * @group AiInteractionLogTableTest
 * Add your own group annotations below this line
 */
class AiInteractionLogTableTest extends Unit
{
    protected const int MAX_CELL_LENGTH = 2000;

    protected const int MAX_TITLE_LENGTH = 1000;

    protected const int COLUMN_INDEX_PROMPT = 0;

    protected const int COLUMN_INDEX_CREATED_AT = 9;

    protected AiFoundationCommunicationTester $tester;

    public function testGivenLargePromptWhenPromptCellIsBuiltThenTitleIsCut(): void
    {
        // Arrange
        $prompt = str_repeat('ü', 100000);

        // Act
        $promptCell = $this->createAiInteractionLogTable()->getPromptCell($prompt);

        // Assert
        $this->assertLessThan(static::MAX_CELL_LENGTH, mb_strlen($promptCell));
        $this->assertStringContainsString('title="üüü', $promptCell);
        $this->assertStringContainsString('ü..."', $promptCell);
    }

    public function testGivenPromptLongerThanTheVisibleTextWhenPromptCellIsBuiltThenTitleHasTheFullPrompt(): void
    {
        // Arrange
        $prompt = sprintf('%s "end"', str_repeat('a', 200));

        // Act
        $promptCell = $this->createAiInteractionLogTable()->getPromptCell($prompt);

        // Assert
        $this->assertStringContainsString(sprintf('title="%s"', htmlspecialchars($prompt)), $promptCell);
    }

    public function testGivenLargeTextsWhenTableDataIsFetchedThenRowHasOnlyTheStartOfThePrompt(): void
    {
        // Arrange
        $configurationName = uniqid('table-test-', true);
        $this->haveAiInteractionLog($configurationName, str_repeat('ü', 5000));
        $aiInteractionLogTable = $this->createAiInteractionLogTable();
        $aiInteractionLogTable->applyCriteria(['configuration_name' => $configurationName]);

        // Act
        $tableData = $aiInteractionLogTable->fetchData();

        // Assert
        $row = $aiInteractionLogTable->getQueryRows()[0];
        $this->assertArrayNotHasKey(SpyAiInteractionLogTableMap::COL_RESPONSE, $row);
        $this->assertArrayNotHasKey(SpyAiInteractionLogTableMap::COL_METADATA, $row);
        $this->assertSame(str_repeat('ü', static::MAX_TITLE_LENGTH + 1), $row[SpyAiInteractionLogTableMap::COL_PROMPT]);
        $this->assertStringContainsString(
            sprintf('title="%s..."', str_repeat('ü', static::MAX_TITLE_LENGTH)),
            $tableData['data'][0][static::COLUMN_INDEX_PROMPT],
        );
    }

    public function testGivenPromptWithTheMaximumTitleLengthWhenTableDataIsFetchedThenTitleIsNotCut(): void
    {
        // Arrange
        $configurationName = uniqid('table-test-', true);
        $prompt = str_repeat('ü', static::MAX_TITLE_LENGTH);
        $this->haveAiInteractionLog($configurationName, $prompt);
        $aiInteractionLogTable = $this->createAiInteractionLogTable();
        $aiInteractionLogTable->applyCriteria(['configuration_name' => $configurationName]);

        // Act
        $tableData = $aiInteractionLogTable->fetchData();

        // Assert
        $this->assertStringContainsString(sprintf('title="%s"', $prompt), $tableData['data'][0][static::COLUMN_INDEX_PROMPT]);
    }

    public function testGivenFilterSortAndPageWhenTableDataIsFetchedThenPageAndTotalCountAreCorrect(): void
    {
        // Arrange
        $configurationName = uniqid('table-test-', true);
        $this->haveAiInteractionLog($configurationName, 'Newest prompt', '2026-01-03 10:00:00');
        $this->haveAiInteractionLog($configurationName, 'Oldest prompt', '2026-01-01 10:00:00');
        $this->haveAiInteractionLog($configurationName, 'Failed prompt', '2026-01-02 10:00:00', false);
        $aiInteractionLogTable = $this->createAiInteractionLogTable([
            'start' => 1,
            'length' => 1,
            'order' => [['column' => static::COLUMN_INDEX_CREATED_AT, 'dir' => 'asc']],
        ]);
        $aiInteractionLogTable->applyCriteria(['configuration_name' => $configurationName, 'is_successful' => '1']);

        // Act
        $tableData = $aiInteractionLogTable->fetchData();

        // Assert
        $this->assertSame(2, $tableData['recordsTotal']);
        $this->assertSame(2, $tableData['recordsFiltered']);
        $this->assertCount(1, $tableData['data']);
        $this->assertStringContainsString('Newest prompt', $tableData['data'][0][static::COLUMN_INDEX_PROMPT]);
        $this->assertSame('2026-01-03 10:00:00', $tableData['data'][0][static::COLUMN_INDEX_CREATED_AT]);
    }

    protected function haveAiInteractionLog(
        string $configurationName,
        string $prompt,
        string $createdAt = '2026-01-01 10:00:00',
        bool $isSuccessful = true
    ): void {
        (new SpyAiInteractionLog())
            ->setConfigurationName($configurationName)
            ->setPrompt($prompt)
            ->setResponse('Response')
            ->setMetadata('{"errors":[]}')
            ->setIsSuccessful($isSuccessful)
            ->setCreatedAt($createdAt)
            ->save();
    }

    /**
     * @param array<string, mixed> $requestParameters
     */
    protected function createAiInteractionLogTable(array $requestParameters = []): AiInteractionLogTableMock
    {
        $aiInteractionLogTable = new AiInteractionLogTableMock(
            new AiPriceMapTransfer(),
            $this->createMock(AiInteractionCostFormatterInterface::class),
        );
        $aiInteractionLogTable->setRequestParameters($requestParameters);

        return $aiInteractionLogTable;
    }
}
