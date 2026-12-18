<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace Spryker\Zed\AiFoundation\Business;

use NeuronAI\Chat\History\HistoryTrimmer;
use NeuronAI\Chat\History\HistoryTrimmerInterface;
use NeuronAI\Chat\Messages\MessageDeserializer;
use Spryker\Service\AiFoundation\AiFoundationServiceInterface;
use Spryker\Shared\AiFoundation\VendorAdapter\NeuronAI\ChatHistory\ChatHistoryReasoningFilter;
use Spryker\Shared\AiFoundation\VendorAdapter\NeuronAI\ChatHistory\ChatHistoryReasoningFilterInterface;
use Spryker\Zed\AiFoundation\AiFoundationDependencyProvider;
use Spryker\Zed\AiFoundation\Business\AiInteractionLog\ContextBuilder\AiInteractionLogContextBuilder;
use Spryker\Zed\AiFoundation\Business\AiInteractionLog\ContextBuilder\AiInteractionLogContextBuilderInterface;
use Spryker\Zed\AiFoundation\Business\AiInteractionLog\Cost\AiInteractionCostCalculator;
use Spryker\Zed\AiFoundation\Business\AiInteractionLog\Cost\AiInteractionCostCalculatorInterface;
use Spryker\Zed\AiFoundation\Business\AiInteractionLog\Cost\AiPriceReader;
use Spryker\Zed\AiFoundation\Business\AiInteractionLog\Cost\AiPriceReaderInterface;
use Spryker\Zed\AiFoundation\Business\AiInteractionLog\Creator\AiInteractionLogCreator;
use Spryker\Zed\AiFoundation\Business\AiInteractionLog\Creator\AiInteractionLogCreatorInterface;
use Spryker\Zed\AiFoundation\Business\AiInteractionLog\Reader\AiInteractionLogReader;
use Spryker\Zed\AiFoundation\Business\AiInteractionLog\Reader\AiInteractionLogReaderInterface;
use Spryker\Zed\AiFoundation\Business\AiWorkflow\Creator\AiWorkflowItemCreator;
use Spryker\Zed\AiFoundation\Business\AiWorkflow\Creator\AiWorkflowItemCreatorInterface;
use Spryker\Zed\AiFoundation\Business\AiWorkflow\Reader\AiWorkflowItemReader;
use Spryker\Zed\AiFoundation\Business\AiWorkflow\Reader\AiWorkflowItemReaderInterface;
use Spryker\Zed\AiFoundation\Business\AiWorkflow\StateMachineHandler\AiWorkflowStateMachineItemReader;
use Spryker\Zed\AiFoundation\Business\AiWorkflow\StateMachineHandler\AiWorkflowStateMachineItemReaderInterface;
use Spryker\Zed\AiFoundation\Business\AiWorkflow\StateMachineHandler\AiWorkflowStateMachineItemUpdater;
use Spryker\Zed\AiFoundation\Business\AiWorkflow\StateMachineHandler\AiWorkflowStateMachineItemUpdaterInterface;
use Spryker\Zed\AiFoundation\Business\AiWorkflow\Updater\AiWorkflowItemUpdater;
use Spryker\Zed\AiFoundation\Business\AiWorkflow\Updater\AiWorkflowItemUpdaterInterface;
use Spryker\Zed\AiFoundation\Business\ChatSession\ChatSessionInitializer;
use Spryker\Zed\AiFoundation\Business\ChatSession\ChatSessionInitializerInterface;
use Spryker\Zed\AiFoundation\Business\ChatSession\ConversationHistoryDeleter;
use Spryker\Zed\AiFoundation\Business\ChatSession\ConversationHistoryDeleterInterface;
use Spryker\Zed\AiFoundation\Business\ChatSession\ConversationHistoryWriter;
use Spryker\Zed\AiFoundation\Business\ChatSession\ConversationHistoryWriterInterface;
use Spryker\Zed\AiFoundation\Business\Mapper\TransferJsonSchemaMapper;
use Spryker\Zed\AiFoundation\Business\Mapper\TransferJsonSchemaMapperInterface;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\ChatHistoryResolver\ChatHistoryResolverInterface;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\ChatHistoryResolver\DbChatHistoryResolver;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Extractor\MessageContentExtractor;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Extractor\MessageContentExtractorInterface;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Mapper\NeuronAiMessageMapper;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Mapper\NeuronAiMessageMapperInterface;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Mapper\NeuronAiToolMapper;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Mapper\NeuronAiToolMapperInterface;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\NeuronVendorAiAdapter;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Normalizer\StructuredResponseNormalizer;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Normalizer\StructuredResponseNormalizerInterface;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\ProviderResolver\ProviderResolver;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\ProviderResolver\ProviderResolverInterface;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Reader\TransferMetadataReader;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Reader\TransferMetadataReaderInterface;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Validator\StructuredResponseTransferValidator;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Validator\StructuredResponseTransferValidatorInterface;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Validator\StructuredResponseTypeChecker;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Validator\StructuredResponseTypeCheckerInterface;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\VendorAdapterInterface;
use Spryker\Zed\AiFoundation\Dependency\VendorAdapter\VendorProviderPluginInterface;
use Spryker\Zed\Kernel\Business\AbstractBusinessFactory;
use Spryker\Zed\StateMachine\Business\StateMachineFacadeInterface;

/**
 * @method \Spryker\Zed\AiFoundation\AiFoundationConfig getConfig()
 * @method \Spryker\Zed\AiFoundation\Persistence\AiFoundationEntityManagerInterface getEntityManager()
 * @method \Spryker\Zed\AiFoundation\Persistence\AiFoundationRepositoryInterface getRepository()
 */
class AiFoundationBusinessFactory extends AbstractBusinessFactory
{
    public function createChatSessionInitializer(): ChatSessionInitializerInterface
    {
        return new ChatSessionInitializer(
            repository: $this->getRepository(),
            config: $this->getConfig(),
        );
    }

    public function createConversationHistoryWriter(): ConversationHistoryWriterInterface
    {
        return new ConversationHistoryWriter(
            entityManager: $this->getEntityManager(),
        );
    }

    public function createConversationHistoryDeleter(): ConversationHistoryDeleterInterface
    {
        return new ConversationHistoryDeleter(
            entityManager: $this->getEntityManager(),
        );
    }

    public function getVendorAdapterPlugin(): VendorProviderPluginInterface
    {
        return $this->getProvidedDependency(AiFoundationDependencyProvider::PLUGIN_VENDOR_PROVIDER);
    }

    public function createNeuronAiVendorAdapter(): VendorAdapterInterface
    {
        return new NeuronVendorAiAdapter(
            providerResolver: $this->createNeuronAiProviderResolver(),
            messageMapper: $this->createNeuronAiMessageMapper(),
            toolMapper: $this->createNeuronAiToolMapper(),
            chatHistoryResolver: $this->createNeuronAiChatHistoryResolver(),
            structuredResponseNormalizer: $this->createStructuredResponseNormalizer(),
            aiConfigurations: $this->getConfig()->getAiConfigurations(),
            aiToolSetPlugins: $this->getAiToolSetPlugins(),
            postPromptPlugins: $this->getPostPromptPlugins(),
            preToolCallPlugins: $this->getPreToolCallPlugins(),
            postToolCallPlugins: $this->getPostToolCallPlugins(),
        );
    }

    public function createNeuronAiProviderResolver(): ProviderResolverInterface
    {
        return new ProviderResolver();
    }

    public function createNeuronAiMessageMapper(): NeuronAiMessageMapperInterface
    {
        return new NeuronAiMessageMapper(
            transferJsonSchemaMapper: $this->createTransferToJsonSchemaMapper(),
            messageContentExtractor: $this->createMessageContentExtractor(),
            structuredResponseTransferValidator: $this->createStructuredResponseTransferValidator(),
            structuredResponseTypeChecker: $this->createStructuredResponseTypeChecker(),
        );
    }

    public function createStructuredResponseTransferValidator(): StructuredResponseTransferValidatorInterface
    {
        return new StructuredResponseTransferValidator(
            transferMetadataReader: $this->createTransferMetadataReader(),
        );
    }

    public function createStructuredResponseTypeChecker(): StructuredResponseTypeCheckerInterface
    {
        return new StructuredResponseTypeChecker(
            transferMetadataReader: $this->createTransferMetadataReader(),
        );
    }

    public function createTransferMetadataReader(): TransferMetadataReaderInterface
    {
        return new TransferMetadataReader();
    }

    public function createStructuredResponseNormalizer(): StructuredResponseNormalizerInterface
    {
        return new StructuredResponseNormalizer(
            transferJsonSchemaMapper: $this->createTransferToJsonSchemaMapper(),
            messageContentExtractor: $this->createMessageContentExtractor(),
        );
    }

    public function createMessageContentExtractor(): MessageContentExtractorInterface
    {
        return new MessageContentExtractor();
    }

    public function createNeuronAiToolMapper(): NeuronAiToolMapperInterface
    {
        return new NeuronAiToolMapper();
    }

    public function createNeuronAiChatHistoryResolver(): ChatHistoryResolverInterface
    {
        return new DbChatHistoryResolver(
            entityManager: $this->getEntityManager(),
            repository: $this->getRepository(),
            messageMapper: $this->createNeuronAiMessageMapper(),
            config: $this->getConfig(),
            historyTrimmer: $this->createHistoryTrimmer(),
            messageDeserializer: $this->createMessageDeserializer(),
            chatHistoryReasoningFilter: $this->createChatHistoryReasoningFilter(),
        );
    }

    public function createHistoryTrimmer(): HistoryTrimmerInterface
    {
        return new HistoryTrimmer();
    }

    public function createMessageDeserializer(): MessageDeserializer
    {
        return new MessageDeserializer();
    }

    public function createChatHistoryReasoningFilter(): ChatHistoryReasoningFilterInterface
    {
        return new ChatHistoryReasoningFilter();
    }

    /**
     * @return array<\Spryker\Zed\AiFoundation\Dependency\Tools\ToolSetPluginInterface>
     */
    public function getAiToolSetPlugins(): array
    {
        return $this->getProvidedDependency(AiFoundationDependencyProvider::PLUGINS_AI_TOOL_SET);
    }

    /**
     * @return array<\Spryker\Zed\AiFoundation\Dependency\Plugin\PreToolCallPluginInterface>
     */
    public function getPreToolCallPlugins(): array
    {
        return $this->getProvidedDependency(AiFoundationDependencyProvider::PLUGINS_PRE_TOOL_CALL);
    }

    /**
     * @return array<\Spryker\Zed\AiFoundation\Dependency\Plugin\PostToolCallPluginInterface>
     */
    public function getPostToolCallPlugins(): array
    {
        return $this->getProvidedDependency(AiFoundationDependencyProvider::PLUGINS_POST_TOOL_CALL);
    }

    // NeuronAi related methods finish

    public function createTransferToJsonSchemaMapper(): TransferJsonSchemaMapperInterface
    {
        return new TransferJsonSchemaMapper();
    }

    public function createAiInteractionLogContextBuilder(): AiInteractionLogContextBuilderInterface
    {
        return new AiInteractionLogContextBuilder();
    }

    public function createAiInteractionLogCreator(): AiInteractionLogCreatorInterface
    {
        return new AiInteractionLogCreator(
            entityManager: $this->getEntityManager(),
        );
    }

    public function createAiInteractionLogReader(): AiInteractionLogReaderInterface
    {
        return new AiInteractionLogReader(
            aiFoundationRepository: $this->getRepository(),
            aiPriceReader: $this->createAiPriceReader(),
            aiInteractionCostCalculator: $this->createAiInteractionCostCalculator(),
        );
    }

    public function createAiPriceReader(): AiPriceReaderInterface
    {
        return new AiPriceReader(
            aiFoundationConfig: $this->getConfig(),
        );
    }

    public function createAiInteractionCostCalculator(): AiInteractionCostCalculatorInterface
    {
        return new AiInteractionCostCalculator(
            aiFoundationService: $this->getAiFoundationService(),
            aiFoundationConfig: $this->getConfig(),
        );
    }

    public function getAiFoundationService(): AiFoundationServiceInterface
    {
        return $this->getProvidedDependency(AiFoundationDependencyProvider::SERVICE_AI_FOUNDATION);
    }

    /**
     * @return array<\Spryker\Zed\AiFoundation\Dependency\Plugin\PostPromptPluginInterface>
     */
    public function getPostPromptPlugins(): array
    {
        return $this->getProvidedDependency(AiFoundationDependencyProvider::PLUGINS_POST_PROMPT);
    }

    public function createAiWorkflowItemCreator(): AiWorkflowItemCreatorInterface
    {
        return new AiWorkflowItemCreator(
            entityManager: $this->getEntityManager(),
        );
    }

    public function createAiWorkflowItemReader(): AiWorkflowItemReaderInterface
    {
        return new AiWorkflowItemReader(
            aiWorkflowItemRepository: $this->getRepository(),
        );
    }

    public function createAiWorkflowItemUpdater(): AiWorkflowItemUpdaterInterface
    {
        return new AiWorkflowItemUpdater(
            entityManager: $this->getEntityManager(),
        );
    }

    public function createAiWorkflowStateMachineItemReader(): AiWorkflowStateMachineItemReaderInterface
    {
        return new AiWorkflowStateMachineItemReader(
            repository: $this->getRepository(),
        );
    }

    public function createAiWorkflowStateMachineItemUpdater(): AiWorkflowStateMachineItemUpdaterInterface
    {
        return new AiWorkflowStateMachineItemUpdater(
            repository: $this->getRepository(),
            entityManager: $this->getEntityManager(),
        );
    }

    public function getStateMachineFacade(): StateMachineFacadeInterface
    {
        return $this->getProvidedDependency(AiFoundationDependencyProvider::FACADE_STATE_MACHINE);
    }
}
