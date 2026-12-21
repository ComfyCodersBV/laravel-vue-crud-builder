<?php

declare(strict_types=1);

namespace TranquilTools\CrudBuilder\Schema;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use TranquilTools\FormBuilder\Fields\BaseField;
use TranquilTools\FormBuilder\Fields\Toggle;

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

            $field = self::columnToFormField($column['name'], self::typeName($column), (bool) $column['nullable']);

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

    /**
     * @param  array{type_name: string, type?: string}  $column
     */
    public static function typeName(array $column): string
    {
        if (str_starts_with($column['type'] ?? '', 'tinyint(1)')) {
            return 'boolean';
        }

        return $column['type_name'];
    }

    public static function fieldKind(string $name, string $typeName): ?string
    {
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
            in_array($typeName, self::BOOLEAN_TYPES, true),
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

    public static function isIntegerType(string $typeName): bool
    {
        return in_array($typeName, self::INTEGER_TYPES, true);
    }

    public static function isDecimalType(string $typeName): bool
    {
        return in_array($typeName, self::DECIMAL_TYPES, true);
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

    protected static function columnToFormField(string $name, string $type, bool $nullable): ?BaseField
    {
        $kind = self::fieldKind($name, $type);

        if (is_null($kind)) {
            return null;
        }

        if ($kind === 'Toggle') {
            return Toggle::make($name)
                ->label(Str::headline($name));
        }

        $fieldClass = self::FIELD_NAMESPACE.$kind;

        return $fieldClass::make($name)
            ->label(Str::headline($name))
            ->required(! $nullable);
    }

    protected static function isSortable(string $type): bool
    {
        return self::isSortableType($type);
    }
}
