<?php

namespace Doctrine1\Query\Grammars;

use Doctrine1\Query\Builder as Doctrine1Builder;
use Doctrine1\Query\Hint;
use Illuminate\Database\Query\Builder;
use Staudenmeir\LaravelCte\Query\Grammars\MySqlGrammar as Base;

/**
 * MySQL grammar with optimizer hints (Builder::optimizerHints()) right after the SELECT keyword
 */
class MySqlGrammar extends Base
{
    protected function compileColumns(Builder $query, $columns)
    {
        // null for aggregate queries, compiled by compileAggregate()
        $select = parent::compileColumns($query, $columns);
        return $select === null ? null : $this->withOptimizerHints($query, $select);
    }

    protected function compileAggregate(Builder $query, $aggregate)
    {
        return $this->withOptimizerHints($query, parent::compileAggregate($query, $aggregate));
    }

    private function withOptimizerHints(Builder $query, string $select): string
    {
        if (!$query instanceof Doctrine1Builder || $query->optimizerHints === []) {
            return $select;
        }

        return 'select ' . Hint::compileComment($query->optimizerHints, $this) . ' ' . substr($select, strlen('select '));
    }
}
