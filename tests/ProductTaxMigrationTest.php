<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/pricing.php';
require_once __DIR__ . '/../src/product-migration.php';

final class ProductTaxMigrationTest extends TestCase
{
    public function testInitialSakeUsesAlcoholTax(): void
    {
        $products = require __DIR__ . '/../database/products.php';
        $sake = $products[6];

        self::assertSame('香川の地酒（720ml）', $sake[0]);
        self::assertSame('お酒', $sake[2]);
        self::assertSame(2200, unitPrice($sake[3], $sake[2]));
    }

    public function testMigrationUpdatesOnlyMatchingProductAndIsIdempotent(): void
    {
        db()->exec('CREATE TEMPORARY TABLE tax_test_schema LIKE products');
        db()->exec('CREATE TEMPORARY TABLE products LIKE tax_test_schema');
        db()->exec('DROP TEMPORARY TABLE tax_test_schema');
        try {
            $products = require __DIR__ . '/../database/products.php';
            $sake = $products[6];
            $sake[2] = '食品';
            foreach ([[$sake, 1], [$products[0], 2]] as [$product, $id]) {
                query(
                    'INSERT INTO products (id,name,category,tax_class,base_price,stock,chilled,photo,description) VALUES (?,?,?,?,?,?,?,?,?)',
                    [$id, ...$product],
                );
            }
            $before = query('SELECT * FROM products ORDER BY id')->fetchAll();

            repairInitialProductTaxClass();
            $after = query('SELECT * FROM products ORDER BY id')->fetchAll();
            self::assertSame('お酒', $after[0]['tax_class']);
            self::assertSame((int) $before[0]['revision'] + 1, (int) $after[0]['revision']);
            $before[0]['tax_class'] = $after[0]['tax_class'];
            $before[0]['revision'] = $after[0]['revision'];
            self::assertSame($before, $after);

            repairInitialProductTaxClass();
            self::assertSame($after, query('SELECT * FROM products ORDER BY id')->fetchAll());
        } finally {
            db()->exec('DROP TEMPORARY TABLE products');
        }
    }
}
