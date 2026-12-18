<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace SprykerTest\Zed\AiFoundation\Communication\Table;

use Spryker\Zed\AiFoundation\Communication\Table\AiInteractionLogTable;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;

class AiInteractionLogTableMock extends AiInteractionLogTable
{
    /**
     * @var array<array<string, mixed>>
     */
    protected array $queryRows = [];

    /**
     * @var array<string, mixed>
     */
    protected array $requestParameters = [];

    /**
     * @param array<string, mixed> $requestParameters
     */
    public function setRequestParameters(array $requestParameters): void
    {
        $this->requestParameters = $requestParameters;
    }

    /**
     * @return array<array<string, mixed>>
     */
    public function getQueryRows(): array
    {
        return $this->queryRows;
    }

    public function getPromptCell(string $prompt): string
    {
        return $this->buildPromptCell($prompt);
    }

    /**
     * @return $this
     */
    protected function init()
    {
        $this->request = new Request($this->requestParameters);
        $config = $this->newTableConfiguration();
        $config->setPageLength($this->getLimit());
        $this->setConfiguration($this->configure($config));

        return $this;
    }

    protected function getTranslator(): ?TranslatorInterface
    {
        return null;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    protected function buildRow(array $row): array
    {
        $this->queryRows[] = $row;

        return parent::buildRow($row);
    }
}
