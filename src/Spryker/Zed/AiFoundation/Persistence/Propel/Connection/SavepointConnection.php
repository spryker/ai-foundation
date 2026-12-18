<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

declare(strict_types=1);

namespace Spryker\Zed\AiFoundation\Persistence\Propel\Connection;

use Propel\Runtime\Connection\ConnectionWrapper;

class SavepointConnection extends ConnectionWrapper
{
    protected const string SAVEPOINT_NAME = 'ai_foundation_savepoint';

    public function beginTransaction(): bool
    {
        $this->exec(sprintf('SAVEPOINT %s', static::SAVEPOINT_NAME));

        return true;
    }

    public function commit(): bool
    {
        $this->exec(sprintf('RELEASE SAVEPOINT %s', static::SAVEPOINT_NAME));

        return true;
    }

    public function rollBack(): bool
    {
        $this->exec(sprintf('ROLLBACK TO SAVEPOINT %s', static::SAVEPOINT_NAME));

        return true;
    }
}
