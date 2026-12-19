<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../part2/WorkshopOrderTestCase.php';

final class CouponTest extends WorkshopOrderTestCase
{
    public static function baskets(): array
    {
        return [
            'C1 乾麺2点とオリーブオイル' => [[1 => 2, 4 => 1], false, 4752, 475, 880, 0, 5157],
            'C2 地酒と手袋' => [[7 => 1, 9 => 1], false, 6600, 440, 0, 0, 6160],
            'C3 手袋と乾麺' => [[9 => 1, 1 => 1], false, 5480, 548, 880, 0, 5812],
            'C4 のし付き乾麺' => [[1 => 1], true, 1080, 108, 880, 330, 2182],
        ];
    }

    #[DataProvider('baskets')]
    public function testConfirmedCouponOrder(array $cart, bool $wrap, int $subtotal, int $discount, int $shipping, int $giftFee, int $total): void
    {
        $key = bin2hex(random_bytes(16));
        $id = createOrder(1, $cart, $key, cartSignature(cartRows($cart)), '見本のお届け先', '', '', $wrap, 'SANUKI10');
        $order = query('SELECT * FROM orders WHERE id=?', [$id])->fetch();
        $paid = orderConfirmation(1, $order)['total'];
        self::assertSame($total, $paid, 'お支払い合計');
        self::assertSame($subtotal, (int) $order['subtotal'], '税込商品合計');
        self::assertSame($shipping, (int) $order['shipping'], '通常送料');
        self::assertSame($giftFee, (int) $order['gift_fee'], '包装料');
        $paidForProducts = $paid - $order['shipping'] - $order['gift_fee'];
        self::assertSame($discount, $subtotal - $paidForProducts, '商品からの値引き額');
    }

    public function testCouponDetailsAreStoredAndPaymentUsesDiscountedTotal(): void
    {
        $key = bin2hex(random_bytes(16));
        $id = createOrder(1, [1 => 2, 4 => 1], $key, cartSignature(cartRows([1 => 2, 4 => 1])), '見本のお届け先', '', '', false, 'SANUKI10');
        $order = query('SELECT * FROM orders WHERE id=?', [$id])->fetch();

        self::assertSame('SANUKI10', $order['coupon_code']);
        self::assertSame(475, (int) $order['discount']);
        self::assertSame(dummyPayment($key, 5157), $order['payment_reference']);
        self::assertStringContainsString('お支払い合計 5157 円', file_get_contents(
            $this->receipts . '/order-' . $id . '-' . $key . '.txt',
        ));
    }

    public function testInvalidCouponIsRejectedWithoutCreatingOrder(): void
    {
        $beforeStock = (int) query('SELECT stock FROM products WHERE id=1')->fetchColumn();
        $cart = [1 => 1];
        $rejected = false;
        try {
            createOrder(1, $cart, bin2hex(random_bytes(16)), cartSignature(cartRows($cart)), '見本のお届け先', '', '', false, 'WINTER10');
        } catch (DomainException) {
            $rejected = true;
        }

        self::assertTrue($rejected);
        self::assertSame(0, (int) query('SELECT COUNT(*) FROM orders')->fetchColumn());
        self::assertSame($beforeStock, (int) query('SELECT stock FROM products WHERE id=1')->fetchColumn());
    }

    public function testCouponDiscountRoundsDownAndAlcoholOnlyGetsNoDiscount(): void
    {
        $roundedKey = bin2hex(random_bytes(16));
        $roundedId = createOrder(1, [6 => 1], $roundedKey, cartSignature(cartRows([6 => 1])), '見本のお届け先', '', '', false, 'SANUKI10');
        $rounded = query('SELECT * FROM orders WHERE id=?', [$roundedId])->fetch();
        self::assertSame(138, (int) $rounded['discount']);
        self::assertSame(2124, orderConfirmation(1, $rounded)['total']);

        $alcoholKey = bin2hex(random_bytes(16));
        $alcoholId = createOrder(1, [7 => 1], $alcoholKey, cartSignature(cartRows([7 => 1])), '見本のお届け先', '', '', false, 'SANUKI10');
        $alcohol = query('SELECT * FROM orders WHERE id=?', [$alcoholId])->fetch();
        self::assertSame(0, (int) $alcohol['discount']);
        self::assertSame(3080, orderConfirmation(1, $alcohol)['total']);
    }
}
