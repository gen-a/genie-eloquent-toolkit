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

## Development Status

This package provides an initial Laravel package foundation, including:

- Composer package configuration.
- Laravel service provider.
- Configuration publishing.
- PHPUnit testing environment.
- PHPStan static analysis.
- PHP-CS-Fixer code style configuration.

## Available Concerns

- `HasRelations` — automatically creates, updates, and synchronizes configured Eloquent relationships.
- `HasSiblings` — provides `next()` and `previous()` scopes for navigating records in the order of an Eloquent query. Supports column ordering, multiple order columns, nullable values, and `FIELD()` ordering.

## License

MIT License. See [LICENSE](LICENSE).