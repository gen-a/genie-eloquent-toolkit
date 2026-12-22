# genie/eloquent-toolkit

Laravel package

## Requirements

- PHP 8.3+
- Laravel 13.x

## Installation

Install the package using Composer:

```bash
composer require genie/eloquent-toolkit
```

The service provider is registered automatically through Laravel package discovery.

## Configuration

Publish the default configuration:

```bash
php artisan vendor:publish --tag=eloquent-toolkit-config
```

The configuration file will be available at:

```text
config/eloquent-toolkit.php
```

## Available Concerns

- `HasRelations` — automatically creates, updates, and synchronizes configured Eloquent relationships.
- `HasSiblings` — provides `next()` and `previous()` scopes for navigating records in the order of an Eloquent query. Supports column ordering, multiple order columns, nullable values, and `FIELD()` ordering.
- `HasPosition` — maintains contiguous one-based positions, optionally within one or more group columns, including reinsertion on soft-delete restore.

## License

MIT License. See [LICENSE](LICENSE).