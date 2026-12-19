<?php
declare(strict_types=1);
require __DIR__ . '/../src/web.php';
require __DIR__ . '/../src/orders.php';
$_SESSION['cart'] ??= [];
$error = '';
$couponInput = $_SESSION['coupon_code'] ?? '';
if (isPost()) {
    $id = integer(input($_POST, 'id')) ?? 0;
    $item = product($id);
    $action = input($_POST, 'action');
    $quantity = integer(input($_POST, 'quantity'), 0);
    if ($action === 'coupon') {
        $couponInput = input($_POST, 'coupon_code');
        if ($couponInput !== '' && $couponInput !== 'SANUKI10') {
            $error = '有効なクーポンコードを入力してください。';
        } elseif ($couponInput === '') {
            unset($_SESSION['coupon_code']);
        } else {
            $_SESSION['coupon_code'] = $couponInput;
        }
    } elseif ($action === 'gift') {
        $choice = input($_POST, 'gift_wrap');
        if (!in_array($choice, ['0', '1'], true)) {
            $error = 'ギフト包装を確認してください。';
        } else {
            $_SESSION['gift_wrap'] = $choice === '1';
        }
    } elseif ($action === 'remove') {
        unset($_SESSION['cart'][$id]);
    } elseif (
        !$item ||
        $quantity === null ||
        $quantity < 1 ||
        !in_array($action, ['add', 'set'], true)
    ) {
        $error = '商品と数量を確認してください。';
    } else {
        $new = $action === 'add' ? ($_SESSION['cart'][$id] ?? 0) + $quantity : $quantity;
        if ($new > MAX_ORDER_QUANTITY) {
            $error = '1商品につき10点まで注文できます。';
        } elseif ($new > $item['stock']) {
            $error = '在庫を超える数量は指定できません。';
        } else {
            $_SESSION['cart'][$id] = $new;
        }
    }
    if ($error === '') {
        if (!$_SESSION['cart']) {
            unset($_SESSION['gift_wrap'], $_SESSION['coupon_code']);
        }
        unset($_SESSION['checkout']);
        redirect('/cart.php');
    }
}
$rows = cartRows($_SESSION['cart']);
pageStart('カート');
?>
<h1>カート</h1><?php if ($error): ?>
<p class="error" role="alert"><?= h($error) ?></p>
<?php endif; ?>
<?php if (!$rows): ?><p>カートは空です。</p>
<a href="/">商品を探す</a>
<?php else: $couponCode = $_SESSION['coupon_code'] ?? ''; $quote = orderQuote(
    $rows,
    $_SESSION['gift_wrap'] ?? false,
    $couponCode,
    ); $gift = $quote['gift_fee']; foreach ($rows as $row):
    $unit = $row['unit']; ?>
<article class="cartrow">
    <div class="photo thumb <?= h($row['photo']) ?>"></div>
    <div>
        <a href="/product.php?id=<?= $row['id'] ?>"><?= h($row['name']) ?></a>
        <p><?= yen($unit) ?> / 点</p>
    </div>
    <form class="inline" method="post"><?= csrfField() ?>
        <input type="hidden" name="id" value="<?= $row['id'] ?>">
        <label>数量
            <input type="number" name="quantity" min="1" max="<?= min((int) $row['stock'], MAX_ORDER_QUANTITY) ?>" value="<?= $row['quantity'] ?>" required>
        </label>
        <button name="action" value="set" class="secondary">更新</button>
        <button name="action" value="remove" class="link" formnovalidate>削除</button>
    </form>
</article>
<?php endforeach; ?>
<section class="summary">
    <form method="post" class="inline"><?= csrfField() ?>
        <label>お歳暮のし付きギフト包装
            <select name="gift_wrap">
                <option value="0" <?= $gift === 0 ? 'selected' : '' ?>>包装なし</option>
                <option value="1" <?= $gift > 0 ? 'selected' : '' ?>>包装あり（税込330円）</option>
            </select>
        </label>
        <button name="action" value="gift" class="secondary">包装を変更</button>
    </form>
    <form method="post" class="inline"><?= csrfField() ?>
        <label>クーポンコード
            <input name="coupon_code" value="<?= h($couponInput) ?>" maxlength="20">
        </label>
        <button name="action" value="coupon" class="secondary">クーポンを適用</button>
    </form>
    <p>商品合計 <b><?= yen($quote['subtotal']) ?></b></p>
    <?php if ($quote['discount'] > 0): ?>
    <p>クーポン割引 <b>-<?= yen($quote['discount']) ?></b></p>
    <?php endif; ?>
    <?php if ($quote['shipping'] > 0): ?>
    <p>あと<?= yen(5000 - ($quote['subtotal'] - $quote['discount'])) ?>で送料無料</p>
    <?php endif; ?>
    <p>送料 <b><?= yen($quote['shipping']) ?></b></p>
    <p>ギフト包装料 <b><?= yen($quote['gift_fee']) ?></b></p>
    <p>お支払い合計 <strong><?= yen($quote['total']) ?></strong></p>
    <a class="button" href="/checkout.php">注文手続きへ</a>
</section>
<?php endif; pageEnd(); ?>
