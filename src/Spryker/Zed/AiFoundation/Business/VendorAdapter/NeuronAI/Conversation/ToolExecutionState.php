<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Conversation;

class ToolExecutionState
{
    /**
     * @var array<string, string>
     */
    protected array $executedToolNames = [];

    /**
     * @var array<string, string>
     */
    protected array $failedToolNames = [];

    /**
     * @var array<string, string>
     */
    protected array $blockedToolNames = [];

    protected int $unknownToolCallCount = 0;

    protected int $blockedToolCallCount = 0;

    /**
     * @param array<string> $readOnlyToolNames
     */
    public function __construct(protected array $readOnlyToolNames)
    {
    }

    public function startAttempt(): void
    {
        $this->blockedToolNames = array_diff($this->executedToolNames, $this->readOnlyToolNames);
    }

    public function addExecutedToolName(string $toolName): void
    {
        $this->executedToolNames[$toolName] = $toolName;
    }

    public function addFailedToolName(string $toolName): void
    {
        $this->addExecutedToolName($toolName);
        $this->failedToolNames[$toolName] = $toolName;
    }

    public function isToolFailed(string $toolName): bool
    {
        return isset($this->failedToolNames[$toolName]);
    }

    public function isToolBlocked(string $toolName): bool
    {
        return isset($this->blockedToolNames[$toolName]);
    }

    public function increaseUnknownToolCallCount(): int
    {
        return ++$this->unknownToolCallCount;
    }

    public function increaseBlockedToolCallCount(): int
    {
        return ++$this->blockedToolCallCount;
    }
}
