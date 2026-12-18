<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace SprykerTest\Zed\AiFoundation\Helper;

use Codeception\Module;
use Codeception\Stub;
use NeuronAI\Chat\Messages\Message;
use Spryker\Shared\AiFoundation\AiFoundationConstants;
use Spryker\Zed\AiFoundation\AiFoundationDependencyProvider;
use Spryker\Zed\AiFoundation\Business\AiFoundationBusinessFactory;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\NeuronVendorAiAdapter;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\ProviderResolver\ProviderResolverInterface;
use Spryker\Zed\AiFoundation\Dependency\VendorAdapter\VendorProviderPluginInterface;
use SprykerTest\Shared\Testify\Helper\DependencyHelperTrait;

/**
 * Lets a module test its AI features without a dependency on the AI vendor library.
 */
class AiFoundationHelper extends Module
{
    use DependencyHelperTrait;

    public const string TOOL_NAME = ScriptedAiProvider::TOOL_NAME;

    public const string TOOL_ARGUMENTS = ScriptedAiProvider::TOOL_ARGUMENTS;

    protected ?ScriptedAiProvider $scriptedAiProvider = null;

    /**
     * A string is a final answer, an array is a list of tool calls with the keys `TOOL_NAME` and
     * `TOOL_ARGUMENTS`, and a throwable is a failed request.
     *
     * @param array<\Throwable|array<array<string, mixed>>|string> $aiResponses
     * @param array<\Spryker\Zed\AiFoundation\Dependency\Tools\ToolSetPluginInterface> $toolSetPlugins
     */
    public function haveScriptedAiResponses(array $aiResponses, array $toolSetPlugins = []): void
    {
        $this->scriptedAiProvider = new ScriptedAiProvider($aiResponses);
        $aiFoundationBusinessFactory = new AiFoundationBusinessFactory();

        $neuronVendorAiAdapter = new NeuronVendorAiAdapter(
            providerResolver: Stub::makeEmpty(ProviderResolverInterface::class, ['resolve' => $this->scriptedAiProvider]),
            messageMapper: $aiFoundationBusinessFactory->createNeuronAiMessageMapper(),
            toolMapper: $aiFoundationBusinessFactory->createNeuronAiToolMapper(),
            chatHistoryResolver: $aiFoundationBusinessFactory->createNeuronAiChatHistoryResolver(),
            structuredResponseNormalizer: $aiFoundationBusinessFactory->createStructuredResponseNormalizer(),
            aiConfigurations: [
                AiFoundationConstants::AI_CONFIGURATION_DEFAULT => [
                    'provider_name' => AiFoundationConstants::PROVIDER_BEDROCK,
                    'provider_config' => ['model' => $this->scriptedAiProvider->getModel()],
                ],
            ],
            aiToolSetPlugins: $toolSetPlugins,
            postPromptPlugins: [],
        );

        $this->setDependency(
            AiFoundationDependencyProvider::PLUGIN_VENDOR_PROVIDER,
            Stub::makeEmpty(VendorProviderPluginInterface::class, ['getVendorAdapter' => $neuronVendorAiAdapter]),
        );
    }

    public function seeAiRequestCount(int $expectedRequestCount): void
    {
        $this->assertSame($expectedRequestCount, $this->scriptedAiProvider?->getRequestCount() ?? 0);
    }

    public function seeInLastAiRequest(string $expectedText): void
    {
        $messageContents = array_map(
            static fn (Message $message): string => (string)$message->getContent(),
            $this->scriptedAiProvider?->getLastRequest() ?? [],
        );

        $this->assertStringContainsString($expectedText, implode(PHP_EOL, $messageContents));
    }
}
