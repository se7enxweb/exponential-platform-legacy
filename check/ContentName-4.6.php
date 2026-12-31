<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Solr\Query\Content\CriterionVisitor;

use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion;
use Ibexa\Contracts\Solr\Query\CriterionVisitor;

/**
 * Compares the whole name of a content item. "*" stands for any characters, every other character for itself.
 *
 * @internal
 */
final class ContentName extends CriterionVisitor
{
    private const SEARCH_FIELD = 'meta_content__name_s';

    public function canVisit(Criterion $criterion): bool
    {
        return $criterion instanceof Criterion\ContentName
            && $criterion->operator === Criterion\Operator::LIKE;
    }

    public function visit(
        Criterion $criterion,
        ?CriterionVisitor $subVisitor = null
    ): string {
        /** @var string $value */
        $value = $criterion->value;

        if (strpos($value, '*') === false) {
            return self::SEARCH_FIELD . ':"' . $this->escapeQuote($value, true) . '"';
        }

        // A slash would start a regular expression
        return self::SEARCH_FIELD . ':' . str_replace('/', '\\/', (string)$this->escapeExpressions($value, true));
    }
}
