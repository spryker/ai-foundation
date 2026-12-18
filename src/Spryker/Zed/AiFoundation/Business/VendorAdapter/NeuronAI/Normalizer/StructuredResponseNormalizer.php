<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Normalizer;

use NeuronAI\Chat\Messages\ContentBlocks\ContentBlockInterface;
use NeuronAI\Chat\Messages\ContentBlocks\ReasoningContent;
use NeuronAI\Chat\Messages\ContentBlocks\TextContent;
use NeuronAI\Chat\Messages\Message;
use Spryker\Shared\Kernel\Transfer\AbstractTransfer;
use Spryker\Zed\AiFoundation\Business\Mapper\TransferJsonSchemaMapperInterface;
use Spryker\Zed\AiFoundation\Business\VendorAdapter\NeuronAI\Extractor\MessageContentExtractorInterface;

class StructuredResponseNormalizer implements StructuredResponseNormalizerInterface
{
    public const string KEY_TYPE = 'type';

    public const string KEY_PROPERTIES = 'properties';

    protected const string KEY_DESCRIPTION = 'description';

    protected const string TYPE_OBJECT = 'object';

    public function __construct(
        protected TransferJsonSchemaMapperInterface $transferJsonSchemaMapper,
        protected MessageContentExtractorInterface $messageContentExtractor,
    ) {
    }

    public function normalize(Message $message, AbstractTransfer $structuredResponseTransfer): Message
    {
        $text = (string)$this->messageContentExtractor->extractFinalText($message);
        $content = $this->transferJsonSchemaMapper->extractJsonFromText($text);

        if ($content === []) {
            $content = $this->decodeWithMissingClosingBrace($text);
        }

        if (!is_array($content[static::KEY_PROPERTIES] ?? null)) {
            return $message;
        }

        $propertySchemas = $this->getPropertySchemas($structuredResponseTransfer);

        if (!$this->isWrappedAnswer($content, $propertySchemas)) {
            return $message;
        }

        return $this->replaceText($message, json_encode(
            $this->removeSchemaDefinitions($content[static::KEY_PROPERTIES], $propertySchemas),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        ));
    }

    /**
     * @return array<string, mixed>
     */
    protected function decodeWithMissingClosingBrace(string $text): array
    {
        $text = trim($text);

        if (!str_ends_with($text, '}')) {
            return [];
        }

        return json_decode(sprintf('%s}', $text), true) ?? [];
    }

    /**
     * @param array<string, mixed> $content
     * @param array<string, array<string, mixed>> $propertySchemas
     */
    protected function isWrappedAnswer(array $content, array $propertySchemas): bool
    {
        if (isset($propertySchemas[static::KEY_PROPERTIES])) {
            return false;
        }

        if (($content[static::KEY_TYPE] ?? null) === static::TYPE_OBJECT) {
            unset($content[static::KEY_TYPE]);
        }

        return array_intersect_key($this->normalizeKeys($content), $propertySchemas) === [];
    }

    /**
     * @param array<string, mixed> $properties
     * @param array<string, array<string, mixed>> $propertySchemas
     *
     * @return array<string, mixed>
     */
    protected function removeSchemaDefinitions(array $properties, array $propertySchemas): array
    {
        return array_filter(
            $properties,
            fn (mixed $value, int|string $name): bool => !$this->isSchemaDefinition($value, $propertySchemas[$this->normalizeKey((string)$name)] ?? []),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * @param array<string, mixed> $propertySchema
     */
    protected function isSchemaDefinition(mixed $value, array $propertySchema): bool
    {
        return is_array($value)
            && isset($value[static::KEY_TYPE], $value[static::KEY_DESCRIPTION])
            && $value[static::KEY_DESCRIPTION] === ($propertySchema[static::KEY_DESCRIPTION] ?? null);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function getPropertySchemas(AbstractTransfer $structuredResponseTransfer): array
    {
        return $this->normalizeKeys(
            $this->transferJsonSchemaMapper->buildJsonSchema($structuredResponseTransfer)[static::KEY_PROPERTIES],
        );
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    protected function normalizeKeys(array $values): array
    {
        $normalizedValues = [];

        foreach ($values as $key => $value) {
            $normalizedValues[$this->normalizeKey((string)$key)] = $value;
        }

        return $normalizedValues;
    }

    protected function normalizeKey(string $key): string
    {
        return strtolower(str_replace('_', '', $key));
    }

    protected function replaceText(Message $message, string $text): Message
    {
        $contentBlocks = array_filter(
            $message->getContentBlocks(),
            static fn (ContentBlockInterface $contentBlock): bool => !$contentBlock instanceof TextContent || $contentBlock instanceof ReasoningContent,
        );

        return (clone $message)->setContents([...$contentBlocks, new TextContent($text)]);
    }
}
