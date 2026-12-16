<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace Spryker\Client\AiFoundation\VendorAdapter\NeuronAI\Mapper;

use NeuronAI\Tools\PropertyType;
use NeuronAI\Tools\ToolInterface;
use NeuronAI\Tools\ToolProperty;
use Spryker\Client\AiFoundationExtension\Dependency\Tools\ToolParameterInterface;
use Spryker\Client\AiFoundationExtension\Dependency\Tools\ToolPluginInterface;
use Spryker\Shared\AiFoundation\VendorAdapter\NeuronAI\Tool\CallableTool;

class ClientNeuronAiToolMapper implements ClientNeuronAiToolMapperInterface
{
    /**
     * @param array<\Spryker\Client\AiFoundationExtension\Dependency\Tools\ToolPluginInterface> $tools
     *
     * @return array<\NeuronAI\Tools\ToolInterface>
     */
    public function mapToolsToNeuronTools(array $tools): array
    {
        $neuronTools = [];

        foreach ($tools as $tool) {
            $neuronTools[] = $this->mapToolToNeuronTool($tool);
        }

        return $neuronTools;
    }

    protected function mapToolToNeuronTool(ToolPluginInterface $tool): ToolInterface
    {
        $neuronTool = new CallableTool(
            name: $tool->getName(),
            description: $tool->getDescription(),
            callback: static fn (mixed ...$arguments): mixed => $tool->execute(...$arguments),
        );

        foreach ($tool->getParameters() as $parameter) {
            $neuronTool->addProperty($this->mapParameterToToolProperty($parameter));
        }

        return $neuronTool;
    }

    protected function mapParameterToToolProperty(ToolParameterInterface $parameter): ToolProperty
    {
        return new ToolProperty(
            name: $parameter->getName(),
            type: PropertyType::from($parameter->getType()->value),
            description: $parameter->getDescription(),
            required: $parameter->isRequired(),
        );
    }
}
