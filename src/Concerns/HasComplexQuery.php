<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Concerns;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

trait HasComplexQuery
{
    /**
     * Attach eloquent builder to subQuery builder that limit keys range for the records
     *
     * @param \Illuminate\Database\Eloquent\Builder $builder
     * @param Builder|null $subQuery
     * @return Builder
     */
    protected function attachToRestrictedBuilder(
        \Illuminate\Database\Eloquent\Builder $builder,
        ?Builder $subQuery = null
    ): Builder {
        $model = $builder->getModel();

        $query = $this->joinToSubSelect(
            $subQuery ?? DB::table($model->getTable())
                ->select($model->getKeyName() . ' as ___key'),
            $builder->getQuery(),
            '___key',
            'id'
        );

        return $query;
    }

    /**
     * @param Builder $source
     * @param string $tableName
     * @param string $inputKey
     * @param string $outputKey
     * @param string $outputKeyAlias
     * @param string $tableAlias
     * @return Builder
     */
    private function applySubSelectAdapter(Builder $source, $tableName, $inputKey, $outputKey, $outputKeyAlias = '___key', $tableAlias = '___sub')
    {
        $builder = $this->createSubSelectBuilder($source, $tableAlias);

        $builder->join($tableName, function ($join) use ($tableName, $outputKeyAlias, $inputKey, $tableAlias) {
            $join->on("{$tableAlias}.{$outputKeyAlias}", '=', "{$tableName}.{$inputKey}");
        }, null, null, 'inner')->select("{$tableName}.{$outputKey} as {$outputKeyAlias}");

        return $builder;


    }

    /**
     * @param Builder $subSelect
     * @param Builder $builder
     * @param string $subSelectKey
     * @param string $builderKey
     * @param string $type
     * @return Builder
     */
    protected function joinToSubSelect(
        ?Builder $subSelect,
        Builder $builder,
        $subSelectKey = 'id',
        $builderKey = 'id',
        $type = 'inner'
    ) {
        if ($subSelect === null) {
            throw new \InvalidArgumentException('$subSelect cannot be null.');
        }

        $table = $builder->from;
        $builder->fromSub($subSelect, '___sub');
        $builder->join($table, function ($join) use ($table, $subSelectKey, $builderKey) {
            $join->on("___sub.{$subSelectKey}", '=', "{$table}.{$builderKey}");
        }, null, null, $type);
        return $builder;
    }

    /**
     * @param Builder $source
     * @param string $sourceKey
     * @param string $tableName
     * @param string $tableKey
     * @param string $joinType
     * @return Builder
     */
    protected function joinTableToSubSelect(Builder $source, $sourceKey, $tableName, $tableKey, $joinType = 'inner')
    {
        $builder = $this->createSubSelectBuilder($source, '___sub');
        $builder->join($tableName, function ($join) use ($tableName, $sourceKey, $tableKey) {
            $join->on("___sub.{$sourceKey}", '=', "{$tableName}.{$tableKey}");
        }, null, null, $joinType);
        //$builder->select("{$tableName}.*");
        return $builder;
    }


    /**
     * @param Builder|null $builder
     * @param string $tableName
     * @param string $tableJoinKey
     * @param string $tableSelectKey
     * @param string $sourceKey
     * @return Builder
     */
    protected function createRestrictionBuilder(?Builder $builder, $tableName, $tableJoinKey, $tableSelectKey = '', $sourceKey = '___key')
    {
        if (is_null($builder)) {
            return DB::table($tableName)
                ->distinct()
                ->select([$tableName . '.' . (empty($tableSelectKey) ? $tableJoinKey : $tableSelectKey) . ' as ___key']);
        }
        return $this->joinTableToSubSelect($builder, $sourceKey, $tableName, $tableJoinKey)
            ->distinct()
            ->select(['___sub.*']);
    }

    /**
     * @param Builder $source
     * @param string $tableAlias
     * @return Builder
     */
    private function createSubSelectBuilder(Builder $source, $tableAlias = '___sub')
    {
        return DB::table(DB::raw('(' . $source->toSql() . ') as ' . $tableAlias))
            ->setBindings($source->getBindings(), 'from');
    }
}
