<?php

declare(strict_types=1);

use TranquilTools\CrudBuilder\Schema\ColumnEditor;

it('writes the editor that fits the column type', function (array $column, ?string $expected): void {
    expect(ColumnEditor::code([
        'nullable' => false,
        ...$column,
    ]))->toBe($expected);
})->with([
    'required varchar with a length' => [
        [
            'name' => 'title',
            'type_name' => 'varchar',
            'type' => 'varchar(120)',
        ],
        "Editable::text()->rules([\n                'required',\n                'max:120',\n            ])",
    ],
    'nullable varchar without a length' => [
        [
            'name' => 'subtitle',
            'type_name' => 'varchar',
            'type' => 'varchar',
            'nullable' => true,
        ],
        'Editable::text()',
    ],
    'email' => [
        [
            'name' => 'email',
            'type_name' => 'varchar',
            'type' => 'varchar',
            'nullable' => true,
        ],
        "Editable::text()->rules([\n                'email',\n            ])",
    ],
    'unsigned integer' => [
        [
            'name' => 'stock',
            'type_name' => 'int',
            'type' => 'int unsigned',
            'nullable' => true,
        ],
        'Editable::number(min: 0)',
    ],
    'signed decimal with precision' => [
        [
            'name' => 'price',
            'type_name' => 'decimal',
            'type' => 'decimal(8,2)',
            'nullable' => true,
        ],
        'Editable::number(decimals: 2, min: -999999.99, max: 999999.99)',
    ],
    'unsigned decimal with precision' => [
        [
            'name' => 'price',
            'type_name' => 'decimal',
            'type' => 'decimal(5,3) unsigned',
            'nullable' => true,
        ],
        'Editable::number(decimals: 3, min: 0, max: 99.999)',
    ],
    'decimal without precision' => [
        [
            'name' => 'rating',
            'type_name' => 'float8',
            'type' => 'double precision',
            'nullable' => true,
        ],
        'Editable::number(decimals: 2)',
    ],
    'boolean' => [
        [
            'name' => 'active',
            'type_name' => 'tinyint',
            'type' => 'tinyint(1)',
        ],
        'Editable::toggle()',
    ],
    'enum' => [
        [
            'name' => 'status',
            'type_name' => 'enum',
            'type' => "enum('draft','in_review','it''s done')",
        ],
        "Editable::select([\n                'draft' => 'Draft',\n                'in_review' => 'In Review',\n                'it\\'s done' => 'It\\'s Done',\n            ])->rules([\n                'required',\n            ])",
    ],
    'text' => [
        [
            'name' => 'body',
            'type_name' => 'text',
            'type' => 'text',
        ],
        null,
    ],
    'date' => [
        [
            'name' => 'published_on',
            'type_name' => 'date',
            'type' => 'date',
        ],
        null,
    ],
    'uuid' => [
        [
            'name' => 'reference',
            'type_name' => 'uuid',
            'type' => 'uuid',
        ],
        null,
    ],
    'relation' => [
        [
            'name' => 'author_id',
            'type_name' => 'bigint',
            'type' => 'bigint unsigned',
        ],
        null,
    ],
    'auto increment' => [
        [
            'name' => 'number',
            'type_name' => 'integer',
            'type' => 'integer',
            'auto_increment' => true,
        ],
        null,
    ],
]);
