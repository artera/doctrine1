<?php
namespace Tests\Query;

use Doctrine1\Query\Builder;
use Doctrine1\Query\Hint;
use Doctrine1\Query\SemijoinStrategy;
use Doctrine1\Query\SubqueryStrategy;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\Query\Expression;
use InvalidArgumentException;
use Tests\DoctrineUnitTestCase;

class BuilderTest extends DoctrineUnitTestCase
{
    public static function prepareData(): void
    {
    }

    public static function prepareTables(): void
    {
    }

    public function testWhereRaw()
    {
        $sql = static::$connection->iquery()
            ->from('user')
            ->whereRaw('1 = 1 OR 2 = 2')
            ->where('3', '=', '3')
            ->toSql();
        static::assertEquals('select * from "user" where (1 = 1 OR 2 = 2) and "3" = ?', $sql);

        $sql = static::$connection->iquery()
            ->from('user')
            ->whereRaw(new Expression('1 = 1'))
            ->toSql();
        static::assertEquals('select * from "user" where (1 = 1)', $sql);
    }

    public function testWhereExpression()
    {
        $sql = static::$connection->iquery()
            ->from('user')
            ->selectExpression('1 = 1 OR 2 = 2', 'expr')
            ->toSql();
        static::assertEquals('select (1 = 1 OR 2 = 2) as "expr" from "user"', $sql);
    }

    public function testWhereExpressions()
    {
        $sql = static::$connection->iquery()
            ->from('user')
            ->selectExpressions([
                'expr' => '1 = 1 OR 2 = 2',
                'expr2' => new Expression('3 = 3 OR 4 = 4'),
            ])
            ->toSql();
        static::assertEquals('select (1 = 1 OR 2 = 2) as "expr", (3 = 3 OR 4 = 4) as "expr2" from "user"', $sql);
    }

    /**
     * Builder on a MySQL connection that is never opened: toSql() needs only the grammar
     */
    private static function mysqlQuery(): Builder
    {
        $connection = new MySqlConnection(static fn () => throw new \LogicException('no database in this test'), config: ['driver' => 'mysql']);
        return new Builder($connection);
    }

    public function testOptimizerHints()
    {
        $sql = static::mysqlQuery()
            ->optimizerHints(Hint::joinPrefix('g', 'o'), Hint::noMerge(), Hint::maxExecutionTime(1000))
            ->select('id')
            ->from('user')
            ->toSql();
        static::assertEquals('select /*+ JOIN_PREFIX(`g`, `o`) NO_MERGE() MAX_EXECUTION_TIME(1000) */ `id` from `user`', $sql);

        $sql = static::mysqlQuery()
            ->optimizerHints(Hint::raw('BKA', 't1', 't2'))
            ->distinct()
            ->select('id')
            ->from('user')
            ->toSql();
        static::assertEquals('select /*+ BKA(t1, t2) */ distinct `id` from `user`', $sql);
    }

    public function testOptimizerSwitchFlagsAreMergedIntoOneSetVar()
    {
        $sql = static::mysqlQuery()
            ->optimizerHints(Hint::optimizerSwitch(derivedMerge: false), Hint::noMerge('t'))
            ->optimizerHints(Hint::optimizerSwitch(blockNestedLoop: true, derivedMerge: true))
            ->from('user')
            ->toSql();
        static::assertEquals(
            "select /*+ NO_MERGE(`t`) SET_VAR(optimizer_switch = 'derived_merge=on,block_nested_loop=on') */ * from `user`",
            $sql,
        );
    }

    public function testOptimizerHintsBelongToTheirQueryBlock()
    {
        $cte = static::mysqlQuery()->optimizerHints(Hint::joinPrefix('g'))->select('id')->from('user');
        $sql = static::mysqlQuery()
            ->withExpression('u', $cte)
            ->optimizerHints(Hint::optimizerSwitch(derivedMerge: false))
            ->from('u')
            ->toSql();
        static::assertEquals(
            "with `u` as (select /*+ JOIN_PREFIX(`g`) */ `id` from `user`) select /*+ SET_VAR(optimizer_switch = 'derived_merge=off') */ * from `u`",
            $sql,
        );
    }

    public function testOptimizerHintsOnAggregates()
    {
        $query = static::mysqlQuery()->optimizerHints(Hint::maxExecutionTime(500))->from('user');
        $query->aggregate = ['function' => 'count', 'columns' => ['*']];
        static::assertEquals('select /*+ MAX_EXECUTION_TIME(500) */ count(*) as `aggregate` from `user`', $query->toSql());
    }

    public function testOptimizerHintsOnDoctrineMysqlConnections()
    {
        $manager = \Doctrine1\Manager::getInstance();
        $current = $manager->getCurrentConnection();
        $connection = $manager->openConnection(new \Doctrine1\Adapter\Mock('mysql'), 'optimizer-hints', false);
        try {
            $sql = $connection->iquery()
                ->optimizerHints(Hint::joinPrefix('g'))
                ->from('user')
                ->toSql();
            static::assertEquals('select /*+ JOIN_PREFIX(`g`) */ * from `user`', $sql);
        } finally {
            $manager->closeConnection($connection);
            $manager->setCurrentConnection($current->getName());
        }
    }

    public function testOptimizerHintsAreIgnoredByOtherDatabases()
    {
        $sql = static::$connection->iquery()
            ->optimizerHints(Hint::joinPrefix('g'))
            ->from('user')
            ->toSql();
        static::assertEquals('select * from "user"', $sql);
    }

    public function testOptimizerHintArguments()
    {
        $grammar = static::mysqlQuery()->getGrammar();
        $cases = [
            'JOIN_FIXED_ORDER()' => Hint::joinFixedOrder(),
            'JOIN_ORDER(`t1`, `t2`@`qb1`)' => Hint::joinOrder('t1', 't2@qb1'),
            'JOIN_SUFFIX(`t1`)' => Hint::joinSuffix('t1'),
            'NO_BNL()' => Hint::noBnl(),
            'BKA(`t1`, `t2`)' => Hint::bka('t1', 't2'),
            'NO_DERIVED_CONDITION_PUSHDOWN(`dt`)' => Hint::noDerivedConditionPushdown('dt'),
            'MERGE(`dt`)' => Hint::merge('dt'),
            'INDEX(`t1`)' => Hint::index('t1'),
            'INDEX_MERGE(`t1` `f3`, PRIMARY)' => Hint::indexMerge('t1', 'f3', 'primary'),
            'NO_ORDER_INDEX(`t1`@`qb1` `i_b`, `i_c`)' => Hint::noOrderIndex('t1@qb1', 'i_b', 'i_c'),
            'NO_RANGE_OPTIMIZATION(`t3` PRIMARY, `f2_idx`)' => Hint::noRangeOptimization('t3', 'PRIMARY', 'f2_idx'),
            'SKIP_SCAN(`t1` PRIMARY)' => Hint::skipScan('t1', 'PRIMARY'),
            'SEMIJOIN(FIRSTMATCH, LOOSESCAN)' => Hint::semijoin(SemijoinStrategy::FirstMatch, SemijoinStrategy::LooseScan),
            'NO_SEMIJOIN()' => Hint::noSemijoin(),
            'SUBQUERY(MATERIALIZATION)' => Hint::subquery(SubqueryStrategy::Materialization),
            "SET_VAR(sort_buffer_size = 16777216)" => Hint::setVar('sort_buffer_size', 16777216),
            "SET_VAR(sql_mode = 'NO_ENGINE_SUBSTITUTION,O''REILLY')" => Hint::setVar('sql_mode', "NO_ENGINE_SUBSTITUTION,O'REILLY"),
            'RESOURCE_GROUP(`batch`)' => Hint::resourceGroup('batch'),
            'QB_NAME(`qb1`)' => Hint::qbName('qb1'),
        ];
        foreach ($cases as $expected => $hint) {
            static::assertEquals($expected, $hint->compile($grammar));
        }
    }

    public function testInvalidOptimizerHints()
    {
        foreach ([
            fn () => Hint::optimizerSwitch(false),
            fn () => Hint::optimizerSwitch(),
            fn () => Hint::raw('bka(t1) */ drop table x; /*'),
            fn () => Hint::maxExecutionTime(0),
            fn () => Hint::joinPrefix('t */ drop table x; /*'),
            fn () => Hint::index('t1', 'i */'),
            fn () => Hint::setVar('sql_mode */', 1),
            fn () => Hint::setVar('sql_mode', '*/'),
        ] as $i => $invalid) {
            try {
                $invalid();
                static::fail("invalid hint #$i accepted");
            } catch (InvalidArgumentException) {
            }
        }
        static::assertTrue(true);
    }
}
