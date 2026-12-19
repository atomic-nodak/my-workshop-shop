<?php
declare(strict_types=1);
require __DIR__ . '/../../src/web.php';
requireMember(true);

$rows = query(
    "SELECT
        DATE_FORMAT(ordered_at, '%Y-%m') AS month_key,
        COUNT(*) AS order_count,
        COALESCE(SUM(subtotal), 0) AS subtotal,
        COALESCE(SUM(shipping), 0) AS shipping,
        COALESCE(SUM(gift_fee), 0) AS gift_fee,
        COALESCE(SUM(subtotal + shipping + gift_fee), 0) AS total
    FROM orders
    GROUP BY DATE_FORMAT(ordered_at, '%Y-%m')
    ORDER BY month_key DESC",
)->fetchAll();

pageStart('月別売上集計');
?>
<a class="back" href="/admin/index.php">← 商品管理</a>
<h1>月別売上集計</h1>
<p>注文日に基づく集計です。金額はすべて税込です。</p>
<?php if (!$rows): ?>
<p>注文はありません。</p>
<?php else: ?>
<div class="tablewrap">
    <table>
        <thead>
            <tr>
                <th>月</th>
                <th>注文件数</th>
                <th>商品合計（税込）</th>
                <th>送料合計（税込）</th>
                <th>包装料合計（税込）</th>
                <th>お支払い合計（税込）</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $row): ?>
            <tr>
                <th scope="row"><?= h($row['month_key']) ?></th>
                <td><?= $row['order_count'] ?>件</td>
                <td><?= yen((int) $row['subtotal']) ?></td>
                <td><?= yen((int) $row['shipping']) ?></td>
                <td><?= yen((int) $row['gift_fee']) ?></td>
                <td><?= yen((int) $row['total']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
<?php pageEnd(); ?>
