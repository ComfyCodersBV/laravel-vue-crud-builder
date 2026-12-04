<?php

declare(strict_types=1);

namespace TranquilTools\CrudBuilder\Schema;

use Exception;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use TranquilTools\FormBuilder\Fields\BaseField;
use TranquilTools\FormBuilder\Fields\Select;

class ColumnTypeMapper
{
    public const FIELD_NAMESPACE = 'TranquilTools\\FormBuilder\\Fields\\';

    protected const INTEGER_TYPES = [
        'integer',
        'int',
        'bigint',
        'smallint',
        'mediumint',
        'tinyint',
        'int2',
        'int4',
        'int8',
    ];

    protected const DECIMAL_TYPES = [
        'decimal',
        'numeric',
        'float',
        'double',
        'float4',
        'float8',
    ];

    protected const YEAR_TYPES = [
        'year',
    ];

    protected const BOOLEAN_TYPES = [
        'boolean',
        'bool',
    ];

    protected const TEXTAREA_TYPES = [
        'text',
        'mediumtext',
        'longtext',
        'tinytext',
        'json',
        'jsonb',
    ];

    protected const TEXT_TYPES = [
        'varchar',
        'char',
        'string',
        'bpchar',
        'enum',
        'uuid',
    ];

    protected const DATE_TIME_TYPES = [
        'datetime',
        'timestamp',
        'timestamptz',
    ];

    protected const TIME_TYPES = [
        'time',
        'timetz',
    ];

    protected const LABEL_COLUMN_CANDIDATES = [
        'name',
        'title',
        'label',
        'email',
        'username',
        'slug',
    ];

    /**
     * @param  array<int, string>  $exclude
     * @return array<int, BaseField>
     */
    public static function formFields(string $model, array $exclude = []): array
    {
        $table = (new $model)->getTable();
        $fields = [];

        foreach (Schema::getColumns($table) as $column) {
            if (in_array($column['name'], $exclude, true)) {
                continue;
            }

            $field = self::columnToFormField($column['name'], $column['type_name'], (bool) $column['nullable'], $column['type']);

            if (! is_null($field)) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /**
     * @param  array<int, string>  $exclude
     * @return array<int, array{key: string, label: string, sortable: bool}>
     */
    public static function tableColumns(string $model, array $exclude = []): array
    {
        $table = (new $model)->getTable();
        $result = [];

        foreach (Schema::getColumns($table) as $column) {
            if (in_array($column['name'], $exclude, true)) {
                continue;
            }

            $result[] = [
                'key' => $column['name'],
                'label' => Str::headline($column['name']),
                'sortable' => self::isSortable($column['type_name']),
            ];
        }

        return $result;
    }

    public static function fieldKind(string $name, string $typeName, string $columnType = ''): ?string
    {
        if (self::isRelation($name, $typeName, $columnType)) {
            return 'Select';
        }

        if (str_contains($name, 'email')) {
            return 'Email';
        }

        if (str_contains($name, 'password')) {
            return 'Password';
        }

        if (str_contains($name, 'color') || str_contains($name, 'colour')) {
            return 'Color';
        }

        return match (true) {
            self::isBoolean($typeName, $columnType),
            str_starts_with($name, 'is_'),
            str_starts_with($name, 'has_') => 'Toggle',

            in_array($typeName, self::TEXTAREA_TYPES, true) => 'Textarea',

            in_array($typeName, self::INTEGER_TYPES, true),
            in_array($typeName, self::DECIMAL_TYPES, true),
            in_array($typeName, self::YEAR_TYPES, true) => 'Number',

            $typeName === 'date' => 'Date',

            in_array($typeName, self::DATE_TIME_TYPES, true) => 'DateTime',

            in_array($typeName, self::TIME_TYPES, true) => 'Time',

            in_array($typeName, self::TEXT_TYPES, true) => 'Text',

            default => null,
        };
    }

    public static function isRelation(string $name, string $typeName, string $columnType = ''): bool
    {
        if (! str_ends_with($name, '_id')) {
            return false;
        }

        if (! in_array($typeName, self::INTEGER_TYPES, true)) {
            return false;
        }

        return ! self::isBoolean($typeName, $columnType);
    }

    public static function isSortableType(string $typeName): bool
    {
        return in_array($typeName, [
            ...self::TEXT_TYPES,
            ...self::INTEGER_TYPES,
            ...self::DECIMAL_TYPES,
            ...self::YEAR_TYPES,
            ...self::BOOLEAN_TYPES,
            'date',
            ...self::DATE_TIME_TYPES,
        ], true);
    }

    public static function relationName(string $column): string
    {
        return Str::studly(Str::replaceLast('_id', '', $column));
    }

    public static function relationModel(string $column): string
    {
        return config('vue-crud-builder.namespaces.models', 'App\\Models').'\\'.self::relationName($column);
    }

    public static function labelColumn(string $modelFqn): string
    {
        try {
            $table = (new $modelFqn)->getTable();
            $columnNames = array_column(Schema::getColumns($table), 'name');

            foreach (self::LABEL_COLUMN_CANDIDATES as $candidate) {
                if (in_array($candidate, $columnNames, true)) {
                    return $candidate;
                }
            }
        } catch (Exception) {
        }

        return 'id';
    }

    protected static function columnToFormField(string $name, string $type, bool $nullable, string $columnType = ''): ?BaseField
    {
        $kind = self::fieldKind($name, $type, $columnType);

        if (is_null($kind)) {
            return null;
        }

        if ($kind === 'Select') {
            return self::relationField($name, $nullable);
        }

        $fieldClass = self::FIELD_NAMESPACE.$kind;

        return $fieldClass::make($name)
            ->label(Str::headline($name))
            ->required(! $nullable);
    }

    protected static function relationField(string $name, bool $nullable): Select
    {
        $modelFqn = self::relationModel($name);
        $options = class_exists($modelFqn)
            ? $modelFqn::query()->pluck(self::labelColumn($modelFqn), 'id')->toArray()
            : [];

        return Select::make($name)
            ->label(Str::headline(self::relationName($name)))
            ->options($options)
            ->required(! $nullable);
    }

    protected static function isSortable(string $type): bool
    {
        return self::isSortableType($type);
    }

    protected static function isBoolean(string $typeName, string $columnType): bool
    {
        if (in_array($typeName, self::BOOLEAN_TYPES, true)) {
            return true;
        }

        if ($typeName !== 'tinyint') {
            return false;
        }

        return $columnType === '' || str_starts_with($columnType, 'tinyint(1)');
    }
}
