<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace Spryker\Zed\AiFoundation\Communication\Log;

use Generated\Shared\Transfer\AiInteractionLogCollectionRequestTransfer;
use Generated\Shared\Transfer\AiInteractionLogCollectionTransfer;
use Generated\Shared\Transfer\AiInteractionLogTransfer;
use Monolog\Handler\AbstractProcessingHandler;
use Spryker\Shared\AiFoundation\AiFoundationConstants;
use Spryker\Shared\Log\LoggerTrait;
use Spryker\Zed\AiFoundation\Business\AiFoundationFacadeInterface;
use Throwable;

class AiInteractionDbHandler extends AbstractProcessingHandler
{
    use LoggerTrait;

    protected const string LOG_MESSAGE_WRITE_FAILED = 'The AI interaction log entry was not saved.';

    public function __construct(protected AiFoundationFacadeInterface $aiFoundationFacade)
    {
        parent::__construct();
    }

    /**
     * @param \Monolog\LogRecord|array<string, mixed> $record
     */
    protected function write($record): void
    {
        $context = is_array($record) ? ($record['context'] ?? []) : $record->context;

        /** @var \Generated\Shared\Transfer\AiInteractionLogTransfer|null $aiInteractionLogTransfer */
        $aiInteractionLogTransfer = $context[AiFoundationConstants::AUDIT_LOG_CONTEXT_KEY_TRANSFER] ?? null;

        if ($aiInteractionLogTransfer === null) {
            return;
        }

        try {
            $this->aiFoundationFacade->createAiInteractionLogCollection(
                (new AiInteractionLogCollectionRequestTransfer())
                    ->setAiInteractionLogCollection(
                        (new AiInteractionLogCollectionTransfer())
                            ->addAiInteractionLog($aiInteractionLogTransfer),
                    ),
            );
        } catch (Throwable $throwable) {
            $this->logWriteFailure($throwable, $aiInteractionLogTransfer);
        }
    }

    protected function logWriteFailure(Throwable $throwable, AiInteractionLogTransfer $aiInteractionLogTransfer): void
    {
        $context = [
            'causes' => $this->getCauses($throwable),
            'configuration_name' => $aiInteractionLogTransfer->getConfigurationName(),
            'provider' => $aiInteractionLogTransfer->getProvider(),
            'model' => $aiInteractionLogTransfer->getModel(),
            'conversation_reference' => $aiInteractionLogTransfer->getConversationReference(),
        ];

        $this->getLogger()->error(static::LOG_MESSAGE_WRITE_FAILED, $context);
    }

    /**
     * The exception message is left out because a database can put the values of the row into it.
     *
     * @return array<string>
     */
    protected function getCauses(?Throwable $throwable): array
    {
        $causes = [];

        while ($throwable !== null) {
            $causes[] = sprintf('%s (code %s) at %s:%d', $throwable::class, $throwable->getCode(), $throwable->getFile(), $throwable->getLine());
            $throwable = $throwable->getPrevious();
        }

        return $causes;
    }
}
