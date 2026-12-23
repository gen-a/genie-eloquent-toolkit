<?php

declare(strict_types=1);

namespace Genie\EloquentToolkit\Tests\Fixtures;

use Genie\EloquentToolkit\Concerns\HasComplexQuery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;

class ComplexQueryRecord extends Model
{
    use HasComplexQuery;

    public $timestamps = false;

    protected $table = 'complex_query_records';

    protected $guarded = [];

    public function attachRestricted(Builder $subQuery): Builder
    {
        return $this->attachToRestrictedBuilder($this->newQuery(), $subQuery);
    }

    public function joinSubSelect(Builder $subQuery, Builder $builder, string $subSelectKey = 'id', string $builderKey = 'id', string $type = 'inner'): Builder
    {
        return $this->joinToSubSelect($subQuery, $builder, $subSelectKey, $builderKey, $type);
    }

    public function joinTableSubSelect(Builder $source, string $sourceKey, string $tableName, string $tableKey, string $joinType = 'inner'): Builder
    {
        return $this->joinTableToSubSelect($source, $sourceKey, $tableName, $tableKey, $joinType);
    }

    public function restrictionBuilder(?Builder $builder, string $tableName, string $tableJoinKey, string $tableSelectKey = '', string $sourceKey = '___key'): Builder
    {
        return $this->createRestrictionBuilder($builder, $tableName, $tableJoinKey, $tableSelectKey, $sourceKey);
    }

    public function subSelectBuilder(Builder $source, string $tableAlias = '___sub'): Builder
    {
        return $this->createSubSelectBuilder($source, $tableAlias);
    }

    public function adaptSubSelect(Builder $source, string $tableName, string $inputKey, string $outputKey, string $outputKeyAlias = '___key', string $tableAlias = '___sub'): Builder
    {
        return $this->applySubSelectAdapter($source, $tableName, $inputKey, $outputKey, $outputKeyAlias, $tableAlias);
    }
}
