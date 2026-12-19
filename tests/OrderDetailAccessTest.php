<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/pricing.php';
require_once __DIR__ . '/../src/order-detail.php';

final class OrderDetailAccessTest extends TestCase
{
    protected function setUp(): void
    {
        foreach (['orders', 'order_items'] as $table) {
            db()->exec("CREATE TEMPORARY TABLE order_detail_test_schema LIKE $table");
            db()->exec("CREATE TEMPORARY TABLE $table LIKE order_detail_test_schema");
            db()->exec('DROP TEMPORARY TABLE order_detail_test_schema');
        }
    }

    protected function tearDown(): void
    {
        foreach (['order_items', 'orders'] as $table) {
            db()->exec("DROP TEMPORARY TABLE $table");
        }
    }

    private function member(int $id, string $email): array
    {
        return ['id' => $id, 'email' => $email, 'name' => '会員' . $id];
    }

    private function createOrder(int $id, int $memberId, string $note): void
    {
        query(
            'INSERT INTO orders (id,member_id,checkout_key,payment_reference,ordered_at,address,note,subtotal,shipping,status) VALUES (?,?,?,?,NOW(),?,?,?,?,?)',
            [$id, $memberId, str_pad((string) $id, 32, '0', STR_PAD_LEFT), str_pad((string) $id, 29, '0', STR_PAD_LEFT), '見本住所', $note, 1080, 880, '受付済み'],
        );
        query(
            'INSERT INTO order_items (order_id,product_id,name,unit_price,quantity) VALUES (?,?,?,?,1)',
            [$id, 1, '讃岐うどん 乾麺（6人前）', 1080],
        );
    }

    public function testOnlyOwningMemberCanOpenSampleOrder(): void
    {
        self::assertNotNull(loadOrderDetail($this->member(1, 'member-a@example.test'), 1));
        self::assertNull(loadOrderDetail($this->member(2, 'member-b@example.test'), 1));
    }

    public function testOnlyOwningMemberCanOpenNewOrder(): void
    {
        $this->createOrder(6000, 1, '新しい注文のメモ');

        self::assertNotNull(loadOrderDetail($this->member(1, 'member-a@example.test'), 6000));
        self::assertNull(loadOrderDetail($this->member(2, 'member-b@example.test'), 6000));
    }

    public function testTagsInSampleAndNewOrderNotesAreDisplayedAsText(): void
    {
        $sample = loadOrderDetail($this->member(2, 'member-b@example.test'), 2);
        $newNote = '<b>新しい注文のメモ</b>';
        $this->createOrder(6000, 1, $newNote);
        $new = loadOrderDetail($this->member(1, 'member-a@example.test'), 6000);

        self::assertSame('&lt;b&gt;不在時は宅配ボックスへ&lt;/b&gt;', orderNoteHtml($sample['note'], $sample));
        self::assertSame('&lt;b&gt;新しい注文のメモ&lt;/b&gt;', orderNoteHtml($new['note'], $new));
    }
}
