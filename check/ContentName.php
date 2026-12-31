<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Solr\Query\Content\CriterionVisitor;

use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion;
use Ibexa\Contracts\Core\Repository\Values\Content\Query\CriterionInterface;
use Ibexa\Contracts\Solr\Query\CriterionVisitor;

/**
 * Compares the whole name of a content item. "*" stands for any characters, every other character for itself.
 *
 * @internal
 */
final class ContentName extends CriterionVisitor
{
    private const string SEARCH_FIELD = 'meta_content__name_s';

    public function canVisit(CriterionInterface $criterion): bool
    {
        return $criterion instanceof Criterion\ContentName
            && $criterion->operator === Criterion\Operator::LIKE;
    }

    /**
     * @param Criterion\ContentName $criterion
     */
    public function visit(
        CriterionInterface $criterion,
        ?CriterionVisitor $subVisitor = null
    ): string {
        /** @var string $value */
        $value = $criterion->value;

        if (!str_contains($value, '*')) {
            return self::SEARCH_FIELD . ':"' . $this->escapeQuote($value, true) . '"';
        }

        // A slash would start a regular expression
        return self::SEARCH_FIELD . ':' . str_replace('/', '\\/', (string)$this->escapeExpressions($value, true));
    }
}
