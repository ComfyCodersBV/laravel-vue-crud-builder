<?php

declare(strict_types=1);

namespace TranquilTools\CrudBuilder\Schema;

use Illuminate\Support\Str;

final class ColumnEditor
{
    public const IMPORT = 'TranquilTools\\TableBuilder\\Components\\Editable';

    private const DEFAULT_DECIMALS = 2;

    private const TEXT_KINDS = [
        'Text',
        'Email',
        'Color',
    ];

    private const SKIPPED_TYPES = [
        'uuid',
    ];

    /**
     * @param  array{name: string, type_name: string, type?: string, nullable: bool|int, auto_increment?: bool|int}  $column
     */
    public static function supports(array $column): bool
    {
        return ! is_null(self::code($column));
    }

    /**
     * @param  array{name: string, type_name: string, type?: string, nullable: bool|int, auto_increment?: bool|int}  $column
     */
    public static function isBoolean(array $column): bool
    {
        return ColumnTypeMapper::fieldKind($column['name'], ColumnTypeMapper::typeName($column)) === 'Toggle';
    }

    /**
     * @param  array{name: string, type_name: string, type?: string, nullable: bool|int, auto_increment?: bool|int}  $column
     */
    public static function code(array $column): ?string
    {
        $name = $column['name'];
        $typeName = ColumnTypeMapper::typeName($column);

        if ((bool) ($column['auto_increment'] ?? false)) {
            return null;
        }

        if (str_ends_with($name, '_id') && ColumnTypeMapper::isIntegerType($typeName)) {
            return null;
        }

        if (in_array($typeName, self::SKIPPED_TYPES, true)) {
            return null;
        }

        $kind = ColumnTypeMapper::fieldKind($name, $typeName);
        $required = ! (bool) $column['nullable'];
        $type = $column['type'] ?? $typeName;

        if ($kind === 'Toggle') {
            return 'Editable::toggle()';
        }

        if ($kind === 'Number') {
            return self::numberCode($typeName, $type, $required);
        }

        if (! in_array($kind, self::TEXT_KINDS, true)) {
            return null;
        }

        $options = self::enumOptions($type);

        if ($options !== []) {
            return self::selectCode($options, $required);
        }

        return self::textCode($kind, $type, $required);
    }

    private static function numberCode(string $typeName, string $type, bool $required): string
    {
        $unsigned = str_contains(strtolower($type), 'unsigned');
        $arguments = ColumnTypeMapper::isDecimalType($typeName)
            ? self::decimalArguments($type, $unsigned)
            : ($unsigned ? ['min: 0'] : []);

        return sprintf('Editable::number(%s)', implode(', ', $arguments)).self::rulesCode($required ? ['required'] : []);
    }

    /**
     * @return array<int, string>
     */
    private static function decimalArguments(string $type, bool $unsigned): array
    {
        [$decimals, $maximum] = self::decimalBounds($type);
        $arguments = [
            sprintf('decimals: %d', $decimals),
        ];

        if ($unsigned) {
            $arguments[] = 'min: 0';
        }

        if (is_null($maximum)) {
            return $arguments;
        }

        if (! $unsigned) {
            $arguments[] = sprintf('min: -%s', $maximum);
        }

        $arguments[] = sprintf('max: %s', $maximum);

        return $arguments;
    }

    /**
     * @return array{0: int, 1: ?string}
     */
    private static function decimalBounds(string $type): array
    {
        if (preg_match('/\((\d+)\s*,\s*(\d+)\)/', $type, $matches) !== 1) {
            return [
                self::DEFAULT_DECIMALS,
                null,
            ];
        }

        $precision = (int) $matches[1];
        $decimals = (int) $matches[2];
        $integerDigits = $precision - $decimals;
        $whole = $integerDigits > 0 ? str_repeat('9', $integerDigits) : '0';
        $maximum = $decimals > 0 ? sprintf('%s.%s', $whole, str_repeat('9', $decimals)) : $whole;

        return [
            $decimals,
            $maximum,
        ];
    }

    private static function textCode(string $kind, string $type, bool $required): string
    {
        $rules = $required ? ['required'] : [];

        if ($kind === 'Email') {
            $rules[] = 'email';
        }

        if (preg_match('/\((\d+)\)/', $type, $matches) === 1) {
            $rules[] = sprintf('max:%d', $matches[1]);
        }

        return 'Editable::text()'.self::rulesCode($rules);
    }

    /**
     * @param  array<int, string>  $options
     */
    private static function selectCode(array $options, bool $required): string
    {
        $lines = array_map(
            fn (string $option): string => sprintf(
                '                %s => %s,',
                var_export($option, true),
                var_export(Str::headline($option), true),
            ),
            $options,
        );

        return sprintf("Editable::select([\n%s\n            ])", implode("\n", $lines)).self::rulesCode($required ? ['required'] : []);
    }

    /**
     * @return array<int, string>
     */
    private static function enumOptions(string $type): array
    {
        if (preg_match('/^enum\((.*)\)$/is', $type, $matches) !== 1) {
            return [];
        }

        return array_values(array_filter(
            str_getcsv($matches[1], ',', "'", ''),
            fn (?string $option): bool => ! is_null($option) && $option !== '',
        ));
    }

    /**
     * @param  array<int, string>  $rules
     */
    private static function rulesCode(array $rules): string
    {
        if ($rules === []) {
            return '';
        }

        $lines = array_map(
            fn (string $rule): string => sprintf('                %s,', var_export($rule, true)),
            $rules,
        );

        return sprintf("->rules([\n%s\n            ])", implode("\n", $lines));
    }
}
