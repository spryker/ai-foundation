<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace Spryker\Shared\AiFoundation\VendorAdapter\NeuronAI\Tool;

use Closure;
use NeuronAI\Tools\Tool;

class CallableTool extends Tool
{
    public function __construct(string $name, ?string $description, protected Closure $callback)
    {
        $this->name = $name;
        $this->description = $description;
    }

    public function __invoke(mixed ...$arguments): mixed
    {
        return ($this->callback)(...$arguments);
    }

    /**
     * @param array<string, mixed>|null $inputs
     */
    public function setInputs(?array $inputs): static
    {
        $this->inputs = $inputs ?? [];
        $this->invalidInput = null;

        return $this;
    }
}
