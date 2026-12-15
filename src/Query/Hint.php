<?php

namespace Doctrine1\Query;

use Illuminate\Database\Query\Grammars\Grammar;
use InvalidArgumentException;

/**
 * A MySQL optimizer hint, added to a query with Builder::optimizerHints().
 *
 * Hints apply to the query block they are added to (a CTE, a subquery or the main query) and are compiled as a
 * comment right after its SELECT keyword: `select /*+ JOIN_PREFIX(`g`) *\/ ...`. Databases other than MySQL ignore
 * them. Reference: https://dev.mysql.com/doc/refman/9.7/en/optimizer-hints.html
 *
 * Table arguments are table names or aliases, optionally followed by `@query_block_name` (see qbName()).
 */
final readonly class Hint
{
    /**
     * @param list<string> $tables table names or aliases, quoted when compiled
     * @param list<string> $indexes index names of an index-level hint (on its single table), quoted when compiled
     * @param array<string, bool> $optimizerSwitch optimizer_switch flags, merged into a single SET_VAR per query block
     * @param string $arguments any other arguments, compiled as they are
     */
    private function __construct(
        public string $name,
        public array $tables = [],
        public array $indexes = [],
        public array $optimizerSwitch = [],
        public string $arguments = '',
    ) {
        foreach ([...$tables, ...$indexes, $arguments] as $argument) {
            // a */ in an argument would close the hint comment and let the rest through as SQL
            if (str_contains($argument, '*/')) {
                throw new InvalidArgumentException("Invalid optimizer hint argument: $argument");
            }
        }
    }

    // Join-order hints

    /**
     * JOIN_FIXED_ORDER: join the tables in the order they appear in the FROM clause (like STRAIGHT_JOIN)
     */
    public static function joinFixedOrder(): self
    {
        return new self('JOIN_FIXED_ORDER');
    }

    /**
     * JOIN_ORDER: join the given tables in this order
     */
    public static function joinOrder(string $table, string ...$tables): self
    {
        return new self('JOIN_ORDER', tables: [$table, ...array_values($tables)]);
    }

    /**
     * JOIN_PREFIX: join the given tables first, in this order
     */
    public static function joinPrefix(string $table, string ...$tables): self
    {
        return new self('JOIN_PREFIX', tables: [$table, ...array_values($tables)]);
    }

    /**
     * JOIN_SUFFIX: join the given tables last, in this order
     */
    public static function joinSuffix(string $table, string ...$tables): self
    {
        return new self('JOIN_SUFFIX', tables: [$table, ...array_values($tables)]);
    }

    // Table-level hints: with no table they apply to all the tables of the query block

    /**
     * BKA: enable batched key access joins
     */
    public static function bka(string ...$tables): self
    {
        return new self('BKA', tables: array_values($tables));
    }

    /**
     * NO_BKA: disable batched key access joins
     */
    public static function noBka(string ...$tables): self
    {
        return new self('NO_BKA', tables: array_values($tables));
    }

    /**
     * BNL: enable hash joins
     */
    public static function bnl(string ...$tables): self
    {
        return new self('BNL', tables: array_values($tables));
    }

    /**
     * NO_BNL: disable hash joins
     */
    public static function noBnl(string ...$tables): self
    {
        return new self('NO_BNL', tables: array_values($tables));
    }

    /**
     * DERIVED_CONDITION_PUSHDOWN: push outer conditions down into the given derived tables
     */
    public static function derivedConditionPushdown(string ...$tables): self
    {
        return new self('DERIVED_CONDITION_PUSHDOWN', tables: array_values($tables));
    }

    /**
     * NO_DERIVED_CONDITION_PUSHDOWN: do not push outer conditions down into the given derived tables
     */
    public static function noDerivedConditionPushdown(string ...$tables): self
    {
        return new self('NO_DERIVED_CONDITION_PUSHDOWN', tables: array_values($tables));
    }

    /**
     * HASH_JOIN: no effect in MySQL 9.7, use bnl()
     */
    public static function hashJoin(string ...$tables): self
    {
        return new self('HASH_JOIN', tables: array_values($tables));
    }

    /**
     * NO_HASH_JOIN: no effect in MySQL 9.7, use noBnl()
     */
    public static function noHashJoin(string ...$tables): self
    {
        return new self('NO_HASH_JOIN', tables: array_values($tables));
    }

    /**
     * MERGE: merge the given derived tables, views or CTEs into the outer query
     */
    public static function merge(string ...$tables): self
    {
        return new self('MERGE', tables: array_values($tables));
    }

    /**
     * NO_MERGE: materialize the given derived tables, views or CTEs instead of merging them into the outer query
     */
    public static function noMerge(string ...$tables): self
    {
        return new self('NO_MERGE', tables: array_values($tables));
    }

    // Index-level hints: with no index they apply to all the indexes of the table (PRIMARY is the primary key)

    /**
     * GROUP_INDEX: use only the given indexes for GROUP BY (like FORCE INDEX FOR GROUP BY)
     */
    public static function groupIndex(string $table, string ...$indexes): self
    {
        return self::indexLevel('GROUP_INDEX', $table, $indexes);
    }

    /**
     * NO_GROUP_INDEX: do not use the given indexes for GROUP BY (like IGNORE INDEX FOR GROUP BY)
     */
    public static function noGroupIndex(string $table, string ...$indexes): self
    {
        return self::indexLevel('NO_GROUP_INDEX', $table, $indexes);
    }

    /**
     * INDEX: use only the given indexes (like FORCE INDEX)
     */
    public static function index(string $table, string ...$indexes): self
    {
        return self::indexLevel('INDEX', $table, $indexes);
    }

    /**
     * NO_INDEX: do not use the given indexes (like IGNORE INDEX)
     */
    public static function noIndex(string $table, string ...$indexes): self
    {
        return self::indexLevel('NO_INDEX', $table, $indexes);
    }

    /**
     * INDEX_MERGE: use index merge with the given indexes
     */
    public static function indexMerge(string $table, string ...$indexes): self
    {
        return self::indexLevel('INDEX_MERGE', $table, $indexes);
    }

    /**
     * NO_INDEX_MERGE: do not use index merge with the given indexes
     */
    public static function noIndexMerge(string $table, string ...$indexes): self
    {
        return self::indexLevel('NO_INDEX_MERGE', $table, $indexes);
    }

    /**
     * JOIN_INDEX: use only the given indexes for access methods (like FORCE INDEX FOR JOIN)
     */
    public static function joinIndex(string $table, string ...$indexes): self
    {
        return self::indexLevel('JOIN_INDEX', $table, $indexes);
    }

    /**
     * NO_JOIN_INDEX: do not use the given indexes for access methods (like IGNORE INDEX FOR JOIN)
     */
    public static function noJoinIndex(string $table, string ...$indexes): self
    {
        return self::indexLevel('NO_JOIN_INDEX', $table, $indexes);
    }

    /**
     * MRR: use multi-range read (InnoDB and MyISAM only)
     */
    public static function mrr(string $table, string ...$indexes): self
    {
        return self::indexLevel('MRR', $table, $indexes);
    }

    /**
     * NO_MRR: do not use multi-range read
     */
    public static function noMrr(string $table, string ...$indexes): self
    {
        return self::indexLevel('NO_MRR', $table, $indexes);
    }

    /**
     * NO_ICP: disable index condition pushdown
     */
    public static function noIcp(string $table, string ...$indexes): self
    {
        return self::indexLevel('NO_ICP', $table, $indexes);
    }

    /**
     * NO_RANGE_OPTIMIZATION: disable range access (and with it index merge and loose index scan)
     */
    public static function noRangeOptimization(string $table, string ...$indexes): self
    {
        return self::indexLevel('NO_RANGE_OPTIMIZATION', $table, $indexes);
    }

    /**
     * ORDER_INDEX: use only the given indexes for ORDER BY (like FORCE INDEX FOR ORDER BY)
     */
    public static function orderIndex(string $table, string ...$indexes): self
    {
        return self::indexLevel('ORDER_INDEX', $table, $indexes);
    }

    /**
     * NO_ORDER_INDEX: do not use the given indexes for ORDER BY (like IGNORE INDEX FOR ORDER BY)
     */
    public static function noOrderIndex(string $table, string ...$indexes): self
    {
        return self::indexLevel('NO_ORDER_INDEX', $table, $indexes);
    }

    /**
     * SKIP_SCAN: use skip scan with the given indexes
     */
    public static function skipScan(string $table, string ...$indexes): self
    {
        return self::indexLevel('SKIP_SCAN', $table, $indexes);
    }

    /**
     * NO_SKIP_SCAN: do not use skip scan with the given indexes
     */
    public static function noSkipScan(string $table, string ...$indexes): self
    {
        return self::indexLevel('NO_SKIP_SCAN', $table, $indexes);
    }

    // Subquery hints

    /**
     * SEMIJOIN: use semijoin, with one of the given strategies (any strategy when none is given)
     */
    public static function semijoin(SemijoinStrategy ...$strategies): self
    {
        return self::strategies('SEMIJOIN', $strategies);
    }

    /**
     * NO_SEMIJOIN: do not use the given semijoin strategies (no semijoin at all when none is given)
     */
    public static function noSemijoin(SemijoinStrategy ...$strategies): self
    {
        return self::strategies('NO_SEMIJOIN', $strategies);
    }

    /**
     * SUBQUERY: execute the subquery with the given strategy
     */
    public static function subquery(SubqueryStrategy $strategy): self
    {
        return new self('SUBQUERY', arguments: $strategy->value);
    }

    // Statement-level hints

    /**
     * MAX_EXECUTION_TIME: abort the statement after the given time. MySQL honours it only on the top-level SELECT.
     */
    public static function maxExecutionTime(int $milliseconds): self
    {
        if ($milliseconds <= 0) {
            throw new InvalidArgumentException('The maximum execution time must be positive');
        }
        return new self('MAX_EXECUTION_TIME', arguments: (string) $milliseconds);
    }

    /**
     * SET_VAR: set a session system variable for this statement only. MySQL honours it only on the top-level
     * query block, and only the first SET_VAR of each variable. For optimizer_switch use optimizerSwitch().
     */
    public static function setVar(string $variable, string|int|float $value): self
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/i', $variable)) {
            throw new InvalidArgumentException("Invalid system variable name: $variable");
        }
        $value = is_string($value) ? "'" . str_replace(['\\', "'"], ['\\\\', "''"], $value) . "'" : (string) $value;
        return new self('SET_VAR', arguments: "$variable = $value");
    }

    /**
     * SET_VAR(optimizer_switch = ...): turn optimizer_switch flags on or off for this statement.
     *
     * Flags are named arguments in camelCase: `Hint::optimizerSwitch(derivedMerge: false)` compiles to
     * `SET_VAR(optimizer_switch = 'derived_merge=off')`. All the flags of a query block are merged into one SET_VAR.
     */
    public static function optimizerSwitch(bool ...$flags): self
    {
        if ($flags === [] || array_is_list($flags)) {
            throw new InvalidArgumentException('optimizer_switch flags must be passed as named arguments, e.g. derivedMerge: false');
        }

        $switch = [];
        foreach ($flags as $flag => $enabled) {
            $name = strtolower((string) preg_replace('/[A-Z]/', '_$0', (string) $flag));
            if (!preg_match('/^[a-z][a-z_]*$/', $name)) {
                throw new InvalidArgumentException("Invalid optimizer_switch flag: $flag");
            }
            $switch[$name] = $enabled;
        }
        return new self('SET_VAR', optimizerSwitch: $switch);
    }

    /**
     * RESOURCE_GROUP: run the statement in the given resource group
     */
    public static function resourceGroup(string $group): self
    {
        return new self('RESOURCE_GROUP', tables: [$group]);
    }

    /**
     * QB_NAME: name this query block, so that hints of other query blocks can refer to its tables as `table@name`
     */
    public static function qbName(string $name): self
    {
        return new self('QB_NAME', tables: [$name]);
    }

    /**
     * Any other hint, with its arguments compiled as they are (comma separated):
     * `Hint::raw('BKA', 't1', 't2')` compiles to `BKA(t1, t2)`.
     */
    public static function raw(string $name, string ...$arguments): self
    {
        if (!preg_match('/^[A-Z][A-Z_]*$/', $name)) {
            throw new InvalidArgumentException("Invalid optimizer hint name: $name");
        }
        return new self($name, arguments: implode(', ', $arguments));
    }

    /**
     * @param array<string> $indexes
     */
    private static function indexLevel(string $name, string $table, array $indexes): self
    {
        return new self($name, tables: [$table], indexes: array_values($indexes));
    }

    /**
     * @param array<SemijoinStrategy> $strategies
     */
    private static function strategies(string $name, array $strategies): self
    {
        return new self($name, arguments: implode(', ', array_map(fn (SemijoinStrategy $s): string => $s->value, $strategies)));
    }

    /**
     * Compile the hint, without the surrounding comment
     */
    public function compile(Grammar $grammar): string
    {
        if ($this->optimizerSwitch !== []) {
            return self::compileOptimizerSwitch($this->optimizerSwitch);
        }

        $arguments = $this->arguments;
        if ($this->tables !== []) {
            $arguments = implode(', ', array_map(fn (string $table): string => self::wrapTable($table, $grammar), $this->tables));
        }
        if ($this->indexes !== []) {
            $arguments .= ' ' . implode(', ', array_map(
                fn (string $index): string => strtoupper($index) === 'PRIMARY' ? 'PRIMARY' : $grammar->wrap($index),
                $this->indexes,
            ));
        }

        return "{$this->name}($arguments)";
    }

    /**
     * Compile a list of hints into the comment that follows SELECT, merging all the optimizer_switch flags into a
     * single SET_VAR (MySQL honours only the first SET_VAR of each variable)
     *
     * @param list<self> $hints
     */
    public static function compileComment(array $hints, Grammar $grammar): string
    {
        $compiled = [];
        $switch = [];
        foreach ($hints as $hint) {
            if ($hint->optimizerSwitch !== []) {
                $switch = [...$switch, ...$hint->optimizerSwitch];
            } else {
                $compiled[] = $hint->compile($grammar);
            }
        }
        if ($switch !== []) {
            $compiled[] = self::compileOptimizerSwitch($switch);
        }

        return '/*+ ' . implode(' ', $compiled) . ' */';
    }

    /**
     * `table` or `table`@`query_block`
     */
    private static function wrapTable(string $table, Grammar $grammar): string
    {
        return implode('@', array_map(fn (string $part): string => $grammar->wrap($part), explode('@', $table, 2)));
    }

    /**
     * @param array<string, bool> $switch
     */
    private static function compileOptimizerSwitch(array $switch): string
    {
        $flags = [];
        foreach ($switch as $flag => $enabled) {
            $flags[] = $flag . '=' . ($enabled ? 'on' : 'off');
        }
        return "SET_VAR(optimizer_switch = '" . implode(',', $flags) . "')";
    }
}
