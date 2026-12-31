<?php

/**
 * @copyright Copyright (C) eZ Systems AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace eZ\Publish\Core\Persistence;

/**
 * A location handler that tells a draft made in Exponential from one made here.
 *
 * @internal
 */
interface ExponentialDraftDetection
{
    /**
     * A draft of Exponential holds one language, and the others are added when it is published. A draft made here holds
     * all languages from the start. A draft of content without a location is not recognized.
     */
    public function isDraftMadeInExponential(int $contentId, int $versionNo): bool;
}
