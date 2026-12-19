<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/pricing.php';
require_once __DIR__ . '/../src/orders.php';
require_once __DIR__ . '/../src/order-confirmation.php';

final class GiftOrderIntegrationTest extends TestCase
{
    private string|false $previousStorage;
    private string $receipts;

    protected function setUp(): void
    {
        foreach (['products', 'orders', 'order_items'] as $table) {
            db()->exec("CREATE TEMPORARY TABLE gift_test_schema LIKE $table");
            db()->exec("CREATE TEMPORARY TABLE $table LIKE gift_test_schema");
            db()->exec('DROP TEMPORARY TABLE gift_test_schema');
        }
        $products = require __DIR__ . '/../database/products.php';
        foreach ($products as $index => $product) {
            query(
                'INSERT INTO products (id,name,category,tax_class,base_price,stock,chilled,photo,description) VALUES (?,?,?,?,?,?,?,?,?)',
                [$index + 1, ...$product],
            );
        }
        $this->previousStorage = getenv('APP_STORAGE_DIR');
        $this->receipts = sys_get_temp_dir() . '/gift-order-' . bin2hex(random_bytes(8));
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

    private function placeOrder(array $cart, bool $giftWrap): array
    {
        $key = bin2hex(random_bytes(16));
        $id = createOrder(1, $cart, $key, cartSignature(cartRows($cart)), '架空のお届け先', '', '', $giftWrap);
        return query('SELECT * FROM orders WHERE id=?', [$id])->fetch();
    }

    public function testWrappingDoesNotCountTowardFreeShipping(): void
    {
        $order = $this->placeOrder([1 => 4], true);

        self::assertSame(4320, (int) $order['subtotal']);
        self::assertSame(880, (int) $order['shipping']);
        self::assertSame(330, (int) $order['gift_fee']);
        self::assertSame(5530, orderConfirmation(1, $order)['total']);
        self::assertStringContainsString('お支払い合計 5530 円', file_get_contents(
            $this->receipts . '/order-' . $order['id'] . '-' . $order['checkout_key'] . '.txt',
        ));
    }

    public function testWrappingIsChargedWithFreeShipping(): void
    {
        $order = $this->placeOrder([1 => 5], true);

        self::assertSame(0, (int) $order['shipping']);
        self::assertSame(330, (int) $order['gift_fee']);
        self::assertSame(5730, orderConfirmation(1, $order)['total']);
        self::assertSame(dummyPayment($order['checkout_key'], 5730), $order['payment_reference']);
    }

    public function testLegacyOrderWithoutGiftFeeHasOriginalTotal(): void
    {
        self::assertSame(1960, orderConfirmation(1, [
            'subtotal' => 1080,
            'shipping' => 880,
            'note' => '',
        ])['total']);
    }
}
