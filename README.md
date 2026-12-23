# genie/eloquent-toolkit

A collection of independent Laravel Eloquent and query-building components. Each concern can be added to a model only when it is needed; the package does not require a shared base model.

## Requirements

- PHP 8.3+
- Laravel 13.x

## Installation

```bash
composer require genie/eloquent-toolkit
```

Laravel package discovery registers the service provider automatically.

The package publishes a small package configuration file:

```bash
php artisan vendor:publish --tag=eloquent-toolkit-config
```

This creates `config/eloquent-toolkit.php`. The current configuration contains the package-level `enabled` option. Components such as `SelectionQuery` receive their own configuration array from the application; their selection definitions are not stored in the package config file automatically.

## Components

### `SelectionQuery`

`Genie\EloquentToolkit\Query\SelectionQuery` builds a selection query from a compact input string and an application-defined configuration. It supports three independent types of restrictions:

- `related` — filters records through related/pivot tables, with optional key adapters and intersection of named groups.
- `relatedCount` — filters records by the number of related rows, using comparison operators.
- `byAttributes` — filters by scalar attributes or inclusive numeric ranges, with optional joins.

The three builders can be combined in one `SelectionQuery`. Call `merge()` to apply the resulting restrictions to an existing `Illuminate\Database\Query\Builder`.

#### Basic usage

```php
use Genie\EloquentToolkit\Query\SelectionQuery;
use Illuminate\Database\Query\Builder;

public function scopeBrowse(Builder $builder, array $inputs = []): void
{
    (new SelectionQuery(
        $inputs['selection'] ?? '',
        config('auction.browse.selection.lot')
    ))->merge($builder);
}
```

`merge()` modifies the supplied query builder and returns it. The optional second argument identifies the key in the outer query that is matched against the selection subquery. It defaults to `id`.

`getQuery()` returns the key-selection query for active `related` and `byAttributes` restrictions, or `null` if neither produces a query. `relatedCount` restrictions are applied by `merge()`, because they also need the key domain of the outer query when no other restriction is active.

#### Input string syntax

The input string consists of semicolon-separated `key:value` pairs:

```text
sections:10,12;tags:7;images:>=2;price:100-300;status:available
```

- `;` separates input parameters.
- The first `:` separates the parameter name from its value.
- Parameter names must exist in the `inputs` configuration.
- Unknown parameter names and malformed parts without `:` are ignored.
- The configured mutator converts each value before the builders use it.

Built-in input mutators:

| Mutator | Input example | Result |
| --- | --- | --- |
| `getCommaSeparatedInputValue` | `red,blue` | `['red', 'blue']` |
| `getIntCommaSeparatedInputValue` | `10,12` | `[10, 12]` |
| `getIntRangeInputValue` | `100-300` | `['min' => 100, 'max' => '300']` |
| `getStringInputValue` | `available` | `'available'` |
| `getIntInputValue` | `5` | `5` |
| `getIntComparisonInputValue` | `>=2` | `['operator' => '>=', 'value' => 2]` |

The mutator names refer to protected methods on `SelectionQuery`. The application selects a mutator for each accepted input key in the `inputs` section.

#### Configuration structure

All three builders are configured under `builders`. The following is a complete illustrative configuration showing how the sections fit together. Table and column names are examples and should be replaced with the application's schema.

```php
return [
    'inputs' => [
        'sections' => 'getIntCommaSeparatedInputValue',
        'tags' => 'getIntCommaSeparatedInputValue',
        'images' => 'getIntComparisonInputValue',
        'price' => 'getIntRangeInputValue',
        'status' => 'getStringInputValue',
        'artist' => 'getIntInputValue',
    ],

    'builders' => [
        'related' => [
            'artwork' => [
                'filters' => [
                    'sections' => [
                        'table' => 'auction_artwork_section',
                        'resultKey' => 'artwork_id',
                        'filterKey' => 'section_id',
                    ],
                    'tags' => [
                        'table' => 'auction_artwork_tag',
                        'resultKey' => 'artwork_id',
                        'filterKey' => 'tag_id',
                    ],
                ],
                'adapters' => [
                    [
                        'table' => 'auction_lots',
                        'sourceKey' => 'artwork_id',
                        'targetKey' => 'id',
                    ],
                ],
            ],
        ],

        'relatedCount' => [
            'images' => [
                'table' => 'auction_artworks_images',
                'countKey' => 'artwork_id',
                'adapters' => [
                    [
                        'table' => 'auction_lots',
                        'sourceKey' => 'artwork_id',
                        'targetKey' => 'artwork_id',
                    ],
                ],
            ],
        ],

        'byAttributes' => [
            [
                'arguments' => [
                    'table' => 'auction_lots',
                    'theKey' => 'id',
                    'inputToFieldMap' => [
                        'price' => 'auction_lots.price',
                        'status' => 'auction_lots.status',
                        'artist' => 'auction_artworks.artist_id',
                    ],
                    'joins' => [
                        [
                            'auction_artworks',
                            'auction_lots.artwork_id',
                            '=',
                            'auction_artworks.id',
                        ],
                    ],
                ],
            ],
        ],
    ],
];
```

##### `related`

`related` contains named groups. Each group is evaluated independently, and all active filters inside one group are intersected (logical AND).

Each filter is keyed by the input name and defines:

- `table` — table containing the relation/filter rows.
- `resultKey` — column selected from that table as the group's result key (`___key`).
- `filterKey` — column compared with the parsed input values using `WHERE IN`.

Optional group `adapters` transform the key domain after all filters in that group have been combined. Each adapter defines:

- `table` — table used to translate the key.
- `sourceKey` — column in that table matched against the current `___key`.
- `targetKey` — column selected as the new `___key`.

Adapters run in the configured order. Use them when the relation table identifies one entity (for example, an artwork) but the outer query is based on another (for example, auction lots).

Different named groups are intersected with each other by their `___key`. Group names become SQL aliases prefixed with `___`; use only letters, numbers, and underscores. A single active group is returned without an extra group-intersection wrapper.

##### `relatedCount`

`relatedCount` is keyed by the input name. Each definition contains:

- `table` — table containing the rows to count.
- `countKey` — column in that table used to associate/count related rows.
- `adapters` — optional ordered key translations, using the same `table`, `sourceKey`, and `targetKey` meanings described above.

Supported integer comparisons:

| Input | Meaning |
| --- | --- |
| `images:3` | Count equals 3 (legacy shorthand for `=3`) |
| `images:=3` | Count equals 3 |
| `images:>3` | Count is greater than 3 |
| `images:>=3` | Count is greater than or equal to 3 |
| `images:<3` | Count is less than 3 |
| `images:<=3` | Count is less than or equal to 3 |

Only non-negative integer values and the operators shown above are accepted. The value is passed as a query binding; the operator is validated against an allowlist.

##### `byAttributes`

`byAttributes` is a list because multiple attribute-restriction definitions can be applied sequentially. Each item has an `arguments` array containing:

- `table` — table from which the selected key is taken.
- `theKey` — key selected as `___key`; it must correspond to the key domain expected by the outer query or by the next restriction.
- `inputToFieldMap` — map of accepted input names to fully qualified database columns.
- `joins` — optional list of Laravel `leftJoin()` argument arrays. Each join is applied when at least one input mapped by this definition is active.

A scalar input produces an equality condition. A range input produced by `getIntRangeInputValue` applies inclusive `<= max` and `>= min` conditions; equal non-zero bounds produce an equality condition. Multiple active attribute conditions are combined with AND.

#### Combining restrictions and key mapping

A typical application may use all three builders together:

```php
$selection = new SelectionQuery(
    'sections:10;tags:7;images:>=2;price:100-300;status:available',
    $config
);

$selection->merge($builder, 'artwork_id');
```

The second argument to `merge()` must match the final key domain produced by the active selection restrictions. For example, if the adapters finish with `auction_lots.artwork_id`, pass `artwork_id`; if they finish with the lot primary key, the default `id` may be appropriate.

Values are passed through Laravel query bindings. Table names, column names, aliases, and join definitions come from trusted application configuration and should not be built from untrusted request input.

### Eloquent concerns

Concerns are independent and can be added to models as needed.

- `HasRelations` — automatically creates, updates, and synchronizes configured Eloquent relationships, including supported `HasOne`, `HasMany`, and `BelongsToMany` relations.
- `HasSiblings` — provides `next()` and `previous()` for navigating records in the order of an Eloquent query. Supports multiple order columns, ASC/DESC, nullable values, custom order-to-attribute mapping, and `FIELD()` ordering.
- `HasPosition` — maintains contiguous one-based positions, optionally within one or more group columns, including insertion, movement, deletion, and restoration of soft-deleted records.

## Development

Install development dependencies:

```bash
composer install
```

Run tests:

```bash
composer test
```

Run static analysis:

```bash
composer analyse
```

Check code style:

```bash
composer format
```

Apply code formatting:

```bash
composer format:fix
```

Run all checks:

```bash
composer checkup
```

## License

MIT License. See [LICENSE](LICENSE).
