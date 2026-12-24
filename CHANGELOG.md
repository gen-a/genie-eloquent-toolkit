# Changelog

All notable changes to genie/eloquent-toolkit will be documented here.

## [Unreleased]

### Added
- `HasPosition` for contiguous one-based positions, optional grouping, and soft-delete restoration.
- `HasRelations` for relationship synchronization.
- `HasSiblings` with `next()` and `previous()` query scopes.
- `HasFullTextSearch` for MySQL/MariaDB Boolean Full-Text Search with bound search expressions and prefix matching.
- `HasBbcText` for converting the supported BBC-style markup to plain text or safe HTML.
- `HasComplexQuery` for reusable Eloquent query composition.
- `IndexInputsToQuery` for configured search, filters, exact parameters, ordering, pagination, and key restrictions.
- `HintInputsToQuery` for configured autocomplete suggestions.
- `SelectionQuery` for related filters, related-record counts, and attribute/range restrictions.
- Laravel service provider, package configuration publishing, PHPUnit/Testbench test environment, PHPStan configuration, and PHP-CS-Fixer configuration.

### Changed
- `HasFullTextSearch` declares its `$searchable` property contract as `list<string>`.
- Boolean full-text input sanitization removes user-supplied `*` and `"` characters before assembling the search expression.

### Documentation
- Added package installation, configuration, query-helper, model-concern, and development documentation.
- Documented MySQL/MariaDB requirements for Boolean Full-Text Search and test database environment configuration.
- Clarified that applications requiring strict ordering under concurrent writes must serialize position-changing operations within the same group.
