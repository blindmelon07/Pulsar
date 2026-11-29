<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;

/**
 * Builds sequential human-readable codes such as C-00012 for records whose code was left blank.
 */
class CodeGenerator
{
    /**
     * @param  class-string<Model>  $modelClass
     */
    public function next(string $modelClass, string $prefix, string $column = 'code', int $padding = 5): string
    {
        /** @var Model $model */
        $model = new $modelClass;
        $query = $model->newQueryWithoutScopes();

        $sequence = ((int) $query->max($model->getKeyName())) + 1;

        do {
            $code = $prefix.str_pad((string) $sequence, $padding, '0', STR_PAD_LEFT);
            $sequence++;
        } while ($model->newQueryWithoutScopes()->where($column, $code)->exists());

        return $code;
    }
}
