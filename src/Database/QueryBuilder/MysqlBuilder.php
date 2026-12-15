<?php

namespace VLight\Database\QueryBuilder;

use VLight\Database\Interfaces\BuilderInterface;

/**
 * Query builder for MySQL (pdo_mysql, mysqli). The SQL is built in BaseBuilder;
 * this class only sets the identifier quote.
 */
class MysqlBuilder extends BaseBuilder implements BuilderInterface {
    protected const QUOTE = '`';
}
