<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace Spryker\Zed\AiFoundation\Dependency\Tools;

/**
 * Implement this interface for an AI tool that only reads data and has no side effects.
 *
 * Specification:
 * - Implement it only when the same call with the same arguments returns the same result within one prompt request.
 */
interface ReadOnlyToolPluginInterface extends ToolPluginInterface
{
}
