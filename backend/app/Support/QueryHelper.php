<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class QueryHelper
{
    public static function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }

    public static function whereLikeInsensitive(Builder $builder, string $column, string $term): Builder
    {
        $escaped = self::escapeLike($term);
        $pattern = "%{$escaped}%";

        if (DB::connection()->getDriverName() === 'pgsql') {
            return $builder->where($column, 'ILIKE', $pattern);
        }

        $wrapped = $builder->getGrammar()->wrap($column);

        return $builder->whereRaw("LOWER({$wrapped}) LIKE LOWER(?)", [$pattern]);
    }

    public static function orWhereLikeInsensitive(Builder $builder, string $column, string $term): Builder
    {
        $escaped = self::escapeLike($term);
        $pattern = "%{$escaped}%";

        if (DB::connection()->getDriverName() === 'pgsql') {
            return $builder->orWhere($column, 'ILIKE', $pattern);
        }

        $wrapped = $builder->getGrammar()->wrap($column);

        return $builder->orWhereRaw("LOWER({$wrapped}) LIKE LOWER(?)", [$pattern]);
    }
}
