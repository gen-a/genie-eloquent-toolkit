# genie/eloquent-toolkit

Reusable Eloquent traits and query helpers for Laravel applications.

## Requirements

- PHP 8.3+
- Laravel 13.x
- MySQL or MariaDB for `HasFullTextSearch`; other helpers use the database capabilities supported by Laravel's query builder.

## Installation

Install the package using Composer:

```bash
composer require genie/eloquent-toolkit
```

The service provider is registered automatically through Laravel package discovery.

## Configuration

Publish the package configuration when needed:

```bash
php artisan vendor:publish --tag=eloquent-toolkit-config
```

The published file is available at `config/eloquent-toolkit.php`.

## Query helpers

The `Genie\EloquentToolkit\Query` namespace contains helpers that apply a controlled set of request inputs to an existing Eloquent query:

- `IndexInputsToQuery` — search, partial filters, exact-match parameters, ordering, pagination, and key restrictions.
- `HintInputsToQuery` — distinct, alphabetically ordered autocomplete suggestions; extends `IndexInputsToQuery` and reuses its aliases and exact-match parameters.
- `SelectionQuery` — builds more complex selections from configured related filters, related-record counts, and attribute conditions.

All helpers accept an `Illuminate\Database\Eloquent\Builder`. They clone the supplied builder before applying request-specific constraints, preserving the original query.

### IndexInputsToQuery

`IndexInputsToQuery` is configured by the model or scope that owns the query. The application explicitly declares which fields are allowed for each operation. Request fields that have not been enabled are ignored.

```php
use Genie\EloquentToolkit\Query\IndexInputsToQuery;
use Illuminate\Database\Eloquent\Builder;

public function scopeRequested(Builder $builder, array $inputs = []): Builder
{
    return IndexInputsToQuery::query($builder)
        ->setAliases([
            'name' => 'artwork_translations.name',
            'artist' => 'artworks.artist_id',
            'status' => 'lots.status',
            'section' => 'artworks.section_id',
        ])
        ->searchIn(['name', 'technique'])
        ->filterBy(['name', 'technique', 'artist', 'status'])
        ->withParams(['section'])
        ->orderBy(['name', 'status', 'price', 'id'])
        ->apply($inputs);
}
```

Aliases are optional. Use them only when the external input name differs from the SQL column name or when a qualified column is required. For example, `price` and `id` can be configured directly without aliases when those columns are unambiguous in the query.

The fluent configuration methods are:

| Method | Request input | Behavior |
| --- | --- | --- |
| `searchIn([...])` | `search` | Searches every configured field with `%value%`; fields are combined with `OR`. |
| `filterBy([...])` | `filters` | Applies `%value%` `LIKE` conditions to configured fields; multiple filters are combined with `AND`. |
| `withParams([...])` | `params` | Applies exact `field = value` conditions to configured fields. |
| `orderBy([...])` | `order` | Allows ordering only by configured fields. |
| `setAliases([...])` | — | Maps external field names to SQL columns. |
| `primaryKey('...')` | `keys` | Sets the column used by the optional key restriction; defaults to `id`. |

#### Request format

`apply()` accepts an associative array. The supported keys and formats are:

| Key | Type | Example | Description |
| --- | --- | --- | --- |
| `search` | string | `'watercolor'` | Substring search across fields configured by `searchIn()`. |
| `filters` | array | `['status' => 'published']` | Partial-match filters; only fields configured by `filterBy()` are used. |
| `params` | array | `['section' => 4]` | Exact-match conditions; only fields configured by `withParams()` are used. |
| `order` | string | `'name-asc,created_at-desc'` | Comma-separated field/direction clauses. Directions are `asc` or `desc`. |
| `per_page` | numeric | `20` | Page size. Pagination is applied only when both `per_page` and `page` are positive. |
| `page` | numeric | `2` | One-based page number. |
| `keys` | array or string | `[2, 5]` or `'2.5.8'` | Restricts the configured primary key with `whereIn()`. A string uses dots as separators. |

Example request:

```php
$inputs = [
    'search' => 'watercolor',
    'filters' => [
        'status' => 'published',
        'technique' => 'transparent',
    ],
    'params' => [
        'section' => 4,
    ],
    'order' => 'created_at-desc,name-asc',
    'per_page' => 20,
    'page' => 2,
    'keys' => '10.12.15',
];

$records = Artwork::requested($inputs)->get();
```

The request keys are processed in this order: exact `params`, global `search`, partial `filters`, `order`, pagination, and `keys`. Search and filter values and exact parameter values are passed through Laravel query bindings. Only configured fields are used; unknown top-level request keys and unconfigured fields are ignored.

Field names received in `filters`, `params`, and `order` are normalized with `Str::snake()` before checking the configured field lists. Configure those lists and alias keys using the corresponding snake_case names.

### HintInputsToQuery

`HintInputsToQuery` is intended for autocomplete or suggestion endpoints. It inherits `setAliases()` and `withParams()` from `IndexInputsToQuery`.

```php
use Genie\EloquentToolkit\Query\HintInputsToQuery;
use Illuminate\Database\Eloquent\Builder;

public function scopeHint(Builder $builder, array $inputs = []): Builder
{
    return HintInputsToQuery::query($builder)
        ->setAliases([
            'name' => 'artwork_translations.name',
            'technique' => 'artwork_translations.technique',
        ])
        ->withParams(['section'])
        ->apply($inputs);
}
```

The request format is:

```php
$inputs = [
    'name' => 'name',       // Configured external field name.
    'value' => 'water',     // Substring to find; "0" is also a valid value.
    'params' => [           // Optional exact-match constraints.
        'section' => 4,
    ],
];
```

When both `name` and `value` are non-empty, the helper:

1. Resolves `name` through the configured aliases, if an alias exists.
2. Validates the resolved field as a simple or qualified SQL identifier.
3. Selects that field as `entry`.
4. Applies `DISTINCT` and a bound `LIKE '%value%'` condition.
5. Orders suggestions by the selected field in ascending order.

The result can be consumed using `pluck('entry')` or as an ordinary Eloquent collection. If `name` or `value` is missing or empty, no hint-specific selection or matching is added; any configured exact `params` constraints are still applied.

### SelectionQuery

`SelectionQuery` applies a compact selection string to an existing query. It supports three independent filter scenarios, which can also be combined in one request:

- `related` — filter records through related/pivot tables, optionally combining multiple related groups;
- `relatedCount` — filter records by the number of related rows;
- `byAttributes` — filter by scalar attributes or numeric ranges, including fields from joined tables.

The selection string is a semicolon-separated list of `input:value` pairs. The `inputs` configuration declares which input names are accepted and which parser (input mutator) converts each value. Unknown input names and malformed fragments without a colon are ignored.

#### Using SelectionQuery in an Eloquent scope

`SelectionQuery::merge()` expects the underlying `Illuminate\Database\Query\Builder`, so pass `$builder->getQuery()`. The method mutates that query by joining the selected keys back to the original query. Return the original Eloquent builder from the scope so the caller retains the Eloquent API:

```php
use Genie\EloquentToolkit\Query\SelectionQuery;
use Illuminate\Database\Eloquent\Builder;

public function scopeBrowse(Builder $builder, array $inputs = []): Builder
{
    if (!empty($inputs['selection'])) {
        (new SelectionQuery(
            $inputs['selection'],
            config('auction.browse.selection.lot')
        ))->merge($builder->getQuery(), 'artwork_id');
    }

    return $builder;
}
```

The second argument to `merge()` is the key used to join the selected keys back to the original query. It defaults to `id`. In this example the selection query returns `artwork_id`, therefore the scope passes `artwork_id` explicitly. This key must match the key selected by the configured builders/adapters and the corresponding column in the original query.

A request can call the scope as usual:

```php
$lots = Lot::query()
    ->browse($request->only('selection'))
    ->get();
```

#### Configuration

The following example demonstrates all three scenarios in one configuration. It follows the schema used by the package tests: lots are connected to artworks by `artwork_id`; sections and tags are stored in pivot tables; image rows are counted by `artwork_id`; and attribute filters can use columns from both `auction_lots` and the joined `auction_artworks` table.

```php
// config/auction.php

return [
    'browse' => [
        'selection' => [
            'inputs' => [
                // Related filters: comma-separated integer IDs.
                'sections' => 'getIntCommaSeparatedInputValue',
                'tags' => 'getIntCommaSeparatedInputValue',

                // Related-count comparison: =, >, >=, <, <=.
                'images' => 'getIntComparisonInputValue',

                // Attribute filters.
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
                        // Optional adapters map the group's result key to
                        // the key used by the original query.
                        // 'adapters' => [
                        //     [
                        //         'table' => 'auction_lots',
                        //         'sourceKey' => 'artwork_id',
                        //         'targetKey' => 'artwork_id',
                        //     ],
                        // ],
                    ],
                ],
                'relatedCount' => [
                    'images' => [
                        'table' => 'auction_artworks_images',
                        'countKey' => 'artwork_id',
                        // Optional adapters use the same sourceKey/targetKey
                        // mapping as related groups.
                    ],
                ],
                'byAttributes' => [
                    [
                        'arguments' => [
                            'table' => 'auction_lots',
                            // Key returned by this attribute restriction.
                            'theKey' => 'artwork_id',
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
        ],
    ],
];
```

`byAttributes` is an array because multiple independent attribute restriction definitions can be configured. Each entry has an `arguments` array containing:

- `table` — the table used to build the restriction;
- `theKey` — the key selected as `___key` and passed through to the final merge;
- `inputToFieldMap` — maps accepted input names to SQL columns;
- `joins` — optional arrays passed to the query builder's `leftJoin()` method.

Only attribute inputs present in `inputToFieldMap` activate that definition. A scalar input produces an equality condition. A range input produces inclusive `>=` and `<=` conditions when both bounds are valid and the maximum is greater than the minimum; equal non-zero bounds produce equality.

#### Request examples: related

The `related` scenario filters through the configured pivot/related tables. Each related group can contain multiple filters; filters in the same group are combined, and different active groups are intersected. Values are parsed according to the corresponding `inputs` mutator.

HTTP request:

```http
GET /api/lots?selection=sections%3A10%2C12%3Btags%3A7%2C9
```

Decoded selection value:

```text
sections:10,12;tags:7,9
```

Equivalent PHP request data:

```php
$inputs = [
    'selection' => 'sections:10,12;tags:7,9',
];

$lots = Lot::browse($inputs)->get();
```

This selects lots whose artwork is associated with section IDs `10` or `12` and tag IDs `7` or `9`. The filter definitions determine the pivot table, the returned key (`resultKey`) and the filtered column (`filterKey`).

#### Request examples: relatedCount

The `relatedCount` scenario compares the number of rows in a related table. The input value can use these operators:

| Selection fragment | Meaning |
| --- | --- |
| `images:3` | Exactly 3 related rows (the operator defaults to `=`). |
| `images:=3` | Exactly 3 related rows. |
| `images:>3` | More than 3 related rows. |
| `images:>=3` | At least 3 related rows. |
| `images:<3` | Fewer than 3 related rows. |
| `images:<=3` | At most 3 related rows. |

HTTP request:

```http
GET /api/lots?selection=images%3A%3E%3D3
```

Decoded selection value: `images:>=3`.

Equivalent PHP request data:

```php
$inputs = [
    'selection' => 'images:>=3',
];

$lots = Lot::browse($inputs)->get();
```

The count comparison value is passed as a query binding. Only the supported integer comparison operators are accepted. The configured `countKey` is the column used to count related rows and join them to the selection key. Optional adapters can translate that key when the related table and original query use different key domains.

#### Request examples: byAttributes

The `byAttributes` scenario filters scalar values and ranges using the configured `inputToFieldMap`:

HTTP request:

```http
GET /api/lots?selection=price%3A100-300%3Bstatus%3Aavailable%3Bartist%3A5
```

Decoded selection value:

```text
price:100-300;status:available;artist:5
```

Equivalent PHP request data:

```php
$inputs = [
    'selection' => 'price:100-300;status:available;artist:5',
];

$lots = Lot::browse($inputs)->get();
```

This applies an inclusive price range, an exact status match, and an exact artist ID match. The `joins` configured for the attribute definition make the artist column available to the restriction query.

#### Combining all three scenarios

All configured input types can be used in one selection string. For the configuration above:

HTTP request:

```http
GET /api/lots?selection=sections%3A10%3Btags%3A7%3Bimages%3A%3E%3D2%3Bprice%3A100-300%3Bstatus%3Aavailable%3Bartist%3A5
```

Decoded selection value:

```text
sections:10;tags:7;images:>=2;price:100-300;status:available;artist:5
```

Equivalent PHP request data:

```php
$inputs = [
    'selection' => 'sections:10;tags:7;images:>=2;price:100-300;status:available;artist:5',
];

$lots = Lot::browse($inputs)->get();
```

The resulting query intersects the selected artwork keys from the related filters, the related image-count condition, and the attribute restrictions. All values are passed through query bindings; table and column names come from trusted application configuration, not from request values.

#### Built-in input mutators

| Mutator | Input | Parsed value |
| --- | --- | --- |
| `getCommaSeparatedInputValue` | `1,2,3` | `['1', '2', '3']` |
| `getIntCommaSeparatedInputValue` | `1,2,3` | `[1, 2, 3]` |
| `getIntRangeInputValue` | `100-300` | `['min' => 100, 'max' => '300']` |
| `getIntComparisonInputValue` | `>=3` | `['operator' => '>=', 'value' => 3]` |
| `getStringInputValue` | `available` | `'available'` |
| `getIntInputValue` | `5` | `5` |

The parser methods are protected and can be reused by subclasses or extended with additional mutators in a custom `SelectionQuery` subclass. Configure only mutator method names that exist on the class.

## Model concerns

### HasFullTextSearch

`HasFullTextSearch` adds MySQL/MariaDB Boolean Full-Text Search to an Eloquent model. The model defines the searchable SQL columns in a `$searchable` property:

```php
use Genie\EloquentToolkit\Concerns\HasFullTextSearch;
use Illuminate\Database\Eloquent\Model;

class Article extends Model
{
    use HasFullTextSearch;

    /** @var list<string> */
    protected array $searchable = [
        'title',
        'description',
    ];
}
```

Create a compatible FULLTEXT index for those columns in the database migration:

```php
Schema::table('articles', function (Blueprint $table): void {
    $table->fullText(['title', 'description']);
});
```

The columns passed to `$searchable` must correspond to a FULLTEXT index available to the query. For a multi-column search, create a composite FULLTEXT index covering the configured columns. The property is application configuration; do not populate it from request input.

Use the `search` local scope as follows:

```php
$articles = Article::query()
    ->search('watercolor landscape')
    ->get();
```

The trait converts the phrase to Boolean Mode terms. Words containing at least three bytes are prefixed with `+` and receive the trailing prefix wildcard `*`; shorter words remain unprefixed. Boolean operator characters supplied by the user are removed before the expression is built. The generated expression is bound to SQL twice: once for `fulltext_search_score` and once for the `WHERE MATCH ... AGAINST` condition. Results are ordered by `fulltext_search_score` descending.

An empty or whitespace-only term leaves the Eloquent builder unchanged. A model using the trait must define at least one searchable column before performing a non-empty search.

### HasBbcText

`HasBbcText` provides two private helper methods for models that store text using a small BBC-style markup:

- `clearBbc(string $source): string` removes supported BBC tags and preserves their text. `[br]` becomes a space.
- `bbcToHtml(string $source): string` converts supported tags to HTML.

The helpers are private implementation details of the model using the trait. Expose them through model accessors or other model methods when the application needs them:

```php
use Genie\EloquentToolkit\Concerns\HasBbcText;
use Illuminate\Database\Eloquent\Model;

class Article extends Model
{
    use HasBbcText;

    public function getBodyHtmlAttribute(): string
    {
        return $this->bbcToHtml((string) $this->body);
    }

    public function getBodyTextAttribute(): string
    {
        return $this->clearBbc((string) $this->body);
    }
}
```

Supported markup:

| BBC markup | HTML output |
| --- | --- |
| `[b]text[/b]` | `<strong>text</strong>` |
| `[i]text[/i]` | `<em>text</em>` |
| `[u]text[/u]` | `<u>text</u>` |
| `[ul]...[/ul]` | `<ul>...</ul>` |
| `[li]...[/li]` | `<li>...</li>` |
| `[br]` | `<br>` |
| `[url=https://example.com]label[/url]` | Link with the supplied label |
| `[url]https://example.com[/url]` | Link whose label is the URL |

Nested supported tags are handled. In HTML output, ordinary text and URL attributes are escaped. Links are allowed only for HTTP(S) URLs and relative URLs (including paths, query strings, and fragments). Protocol-relative URLs (`//host`), URI schemes such as `javascript:` and `data:`, whitespace/control characters, and backslashes are rejected; unsafe links render as their text content. Generated links use `target="_blank"` with `rel="noopener noreferrer"`.

Unknown and malformed markup is not interpreted as HTML. In HTML output it is escaped and displayed as text. `clearBbc()` removes only supported tags; unknown tags remain in the returned plain text.

### Other concerns

- `HasRelations` — automatically creates, updates, and synchronizes configured Eloquent relationships.
- `HasSiblings` — provides `next()` and `previous()` scopes for navigating records in the order of an Eloquent query. Supports column ordering, multiple order columns, nullable values, and `FIELD()` ordering.
- `HasPosition` — maintains contiguous one-based positions, optionally within one or more group columns, including reinsertion on soft-delete restore. Its updates run in database transactions, but applications must serialize concurrent position-changing operations within the same group when strict ordering is required; the trait does not acquire a portable group-level lock.

## Development

Install development dependencies:

```bash
composer install
```

The PHPUnit suite uses a MySQL connection by default and expects a test database named
`genie_eloquent_toolkit_test` with a user that can create, modify, and drop test tables.
Set `DB_USERNAME`, `DB_DATABASE`, `DB_HOST`, `DB_PORT`, and `DB_PASSWORD` in the environment
when your local test database uses different credentials. Do not commit database passwords.

For example:

```bash
export DB_USERNAME=genie_eloquent_toolkit_test_user
export DB_DATABASE=genie_eloquent_toolkit_test
export DB_HOST=127.0.0.1
export DB_PORT=3306
export DB_PASSWORD='your-local-test-password'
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

## License

MIT License. See [LICENSE](LICENSE).
