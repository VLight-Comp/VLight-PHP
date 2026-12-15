<?php
namespace VLight\Database\QueryBuilder;

use VLight\Database\Interfaces\BuilderInterface;

/**
 * Query builder for SQLite (pdo_sqlite, sqlite3). The SQL is built in BaseBuilder;
 * this class only sets the identifier quote.
 */
class SqliteBuilder extends BaseBuilder implements BuilderInterface {
    protected const QUOTE = '"';
}
