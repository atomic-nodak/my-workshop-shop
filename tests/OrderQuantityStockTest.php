<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/pricing.php';
require_once __DIR__ . '/../src/orders.php';

final class OrderQuantityStockTest extends TestCase
{
    private string|false $previousStorage;
    private string $receipts;

    protected function setUp(): void
    {
        foreach (['products', 'orders', 'order_items'] as $table) {
            db()->exec("CREATE TEMPORARY TABLE quantity_test_schema LIKE $table");
            db()->exec("CREATE TEMPORARY TABLE $table LIKE quantity_test_schema");
            db()->exec('DROP TEMPORARY TABLE quantity_test_schema');
        }
        $products = require __DIR__ . '/../database/products.php';
        foreach ($products as $index => $product) {
            query(
                'INSERT INTO products (id,name,category,tax_class,base_price,stock,chilled,photo,description) VALUES (?,?,?,?,?,?,?,?,?)',
                [$index + 1, ...$product],
            );
        }
        $this->previousStorage = getenv('APP_STORAGE_DIR');
        $this->receipts = sys_get_temp_dir() . '/quantity-order-' . bin2hex(random_bytes(8));
        putenv('APP_STORAGE_DIR=' . $this->receipts);
    }

    protected function tearDown(): void
    {
        putenv($this->previousStorage === false ? 'APP_STORAGE_DIR' : 'APP_STORAGE_DIR=' . $this->previousStorage);
        foreach (glob($this->receipts . '/order-*.txt') as $file) {
            unlink($file);
        }
        if (is_dir($this->receipts)) {
            rmdir($this->receipts);
        }
        foreach (['order_items', 'orders', 'products'] as $table) {
            db()->exec("DROP TEMPORARY TABLE $table");
        }
    }

    private function order(array $cart, ?string $quote = null): int
    {
        return createOrder(
            1,
            $cart,
            bin2hex(random_bytes(16)),
            $quote ?? cartSignature(cartRows($cart)),
            '架空のお届け先',
            '',
            '',
        );
    }

    private function stocks(): array
    {
        return query('SELECT id, stock FROM products ORDER BY id')->fetchAll();
    }

    public function testTenOfEachProductCanBeOrderedAndStockDecreases(): void
    {
        $id = $this->order([1 => 10, 2 => 10]);

        self::assertSame(1, (int) query('SELECT COUNT(*) FROM orders WHERE id=?', [$id])->fetchColumn());
        self::assertSame([10, 10], array_map(
            'intval',
            query('SELECT quantity FROM order_items WHERE order_id=? ORDER BY product_id', [$id])->fetchAll(PDO::FETCH_COLUMN),
        ));
        self::assertSame(40, (int) query('SELECT stock FROM products WHERE id=1')->fetchColumn());
        self::assertSame(20, (int) query('SELECT stock FROM products WHERE id=2')->fetchColumn());
    }

    public static function overLimitCarts(): array
    {
        return [
            '単品11個' => [[1 => 11]],
            '複数商品のうち1商品が11個' => [[1 => 1, 2 => 11]],
            '数量0個' => [[1 => 0]],
            '負の数量' => [[1 => -1]],
        ];
    }

    #[DataProvider('overLimitCarts')]
    public function testInvalidQuantityIsRejectedWithoutChangingStock(array $cart): void
    {
        $before = $this->stocks();
        $rejected = false;
        try {
            $this->order($cart);
        } catch (DomainException $error) {
            $rejected = true;
        }

        self::assertTrue($rejected, '1商品につき1点から10点まで注文できる');
        self::assertSame($before, $this->stocks());
        self::assertSame(0, (int) query('SELECT COUNT(*) FROM orders')->fetchColumn());
        self::assertSame(0, (int) query('SELECT COUNT(*) FROM order_items')->fetchColumn());
    }

    public function testExactStockCanBeOrdered(): void
    {
        $this->order([9 => 3]);

        self::assertSame(0, (int) query('SELECT stock FROM products WHERE id=9')->fetchColumn());
    }

    public function testStockShortageAfterQuoteRejectsEntireOrder(): void
    {
        $cart = [1 => 2, 9 => 3];
        $quote = cartSignature(cartRows($cart));
        query('UPDATE products SET stock=2 WHERE id=9');
        $before = $this->stocks();
        $rejected = false;
        try {
            $this->order($cart, $quote);
        } catch (DomainException $error) {
            $rejected = true;
        }

        self::assertTrue($rejected, '在庫不足の注文は受け付けない');
        self::assertSame($before, $this->stocks());
        self::assertSame(0, (int) query('SELECT COUNT(*) FROM orders')->fetchColumn());
        self::assertSame(0, (int) query('SELECT COUNT(*) FROM order_items')->fetchColumn());
    }
}
