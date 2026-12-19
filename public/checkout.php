<?php
declare(strict_types=1);
require __DIR__ . '/../src/web.php';
require __DIR__ . '/../src/orders.php';
$member = requireMember();
$post = isPost();
$action = input($_POST, 'action');
$key = input($_POST, 'key');
if ($post && $action !== 'gift' && $key !== '') {
    $existing = query('SELECT id FROM orders WHERE checkout_key=? AND member_id=?', [
        $key,
        $member['id'],
    ])->fetchColumn();
    if ($existing) {
        redirect('/order.php?id=' . $existing);
    }
}
$cart = $_SESSION['cart'] ?? [];
if (!$cart) {
    redirect('/cart.php');
}
$rows = cartRows($cart);
$couponCode = $_SESSION['coupon_code'] ?? '';
$couponInput = $couponCode;
$address = input($_POST, 'address');
$date = input($_POST, 'delivery_date');
$note = input($_POST, 'note');
$tomorrow = (new DateTimeImmutable('tomorrow'))->format('Y-m-d');
$error = '';
if ($post && $action === 'coupon') {
    $couponInput = input($_POST, 'coupon_code');
    if ($couponInput !== '' && $couponInput !== 'SANUKI10') {
        $error = '有効なクーポンコードを入力してください。';
    } elseif ($couponInput === '') {
        unset($_SESSION['coupon_code']);
        $couponCode = '';
    } else {
        $_SESSION['coupon_code'] = $couponInput;
        $couponCode = $couponInput;
    }
} elseif ($post && $action === 'gift') {
    $choice = input($_POST, 'gift_wrap');
    if (in_array($choice, ['0', '1'], true)) {
        $_SESSION['gift_wrap'] = $choice === '1';
    } else {
        $error = 'ギフト包装を確認してください。';
    }
} elseif ($post) {
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (empty($_SESSION['checkout']) || !hash_equals($_SESSION['checkout']['key'], $key)) {
        $error = 'カートの内容を確認して、もう一度注文してください。';
    } elseif (input($_POST, 'coupon_code') !== $couponCode) {
        $couponInput = input($_POST, 'coupon_code');
        $error = 'クーポンを適用して、金額を確認してから注文してください。';
    } elseif (!in_array(input($_POST, 'gift_wrap'), ['0', '1'], true)) {
        $error = 'ギフト包装を確認してください。';
    } elseif ((input($_POST, 'gift_wrap') === '1') !== ($_SESSION['gift_wrap'] ?? false)) {
        $_SESSION['gift_wrap'] = input($_POST, 'gift_wrap') === '1';
        $error = 'ギフト包装を変更しました。金額を確認して、もう一度注文してください。';
    } elseif ($address === '' || mb_strlen($address) > 200 || mb_strlen($note) > 500) {
        $error = 'お届け先は200文字以内、配送メモは500文字以内で入力してください。';
    } elseif ($date !== '' && (!$parsed || $parsed->format('Y-m-d') !== $date || $date < $tomorrow)) {
        $error = 'お届け希望日は明日以降の日付を選んでください。';
    } else {
        try {
            $id = createOrder(
                (int) $member['id'],
                $cart,
                $key,
                $_SESSION['checkout']['quote'],
                $address,
                $date,
                $note,
                $_SESSION['gift_wrap'] ?? false,
                $couponCode,
            );
            unset($_SESSION['cart'], $_SESSION['checkout'], $_SESSION['gift_wrap'], $_SESSION['coupon_code']);
            redirect('/order.php?id=' . $id);
        } catch (DomainException $e) {
            $error = $e->getMessage();
        }
    }
}
$quote = orderQuote($rows, $_SESSION['gift_wrap'] ?? false, $couponCode);
$gift = $quote['gift_fee'];
$_SESSION['checkout'] = ['key' => bin2hex(random_bytes(16)), 'quote' => cartSignature($rows)];
pageStart('注文手続き');
?>
<a class="back" href="/cart.php">← カート</a>
<h1>注文手続き</h1>
<div class="columns">
    <form id="checkout-form" method="post" class="panel form"><?= csrfField() ?>
        <input type="hidden" name="key" value="<?= h($_SESSION['checkout']['key']) ?>">
        <?php if ($error): ?>
        <p role="alert" class="error"><?= h($error) ?></p>
        <?php endif; ?>
        <label>お届け先（架空の住所）
            <input name="address" maxlength="200" value="<?= h($address) ?>" required>
        </label>
        <label>お届け希望日（任意）
            <input name="delivery_date" type="date" min="<?= $tomorrow ?>" value="<?= h($date) ?>">
        </label>
        <label>配送メモ（任意）<textarea name="note" maxlength="500"><?= h($note) ?></textarea>
        </label>
        <p>決済方法は研修用ダミー決済です。</p>
        <button>注文を確定する</button>
    </form>
    <section class="summary">
        <h2>注文内容</h2><?php foreach ($rows as $row): ?><p><?= h($row['name']) ?> × <?= $row['quantity'] ?>
            <b><?= yen($row['unit'] * $row['quantity']) ?></b></p>
        <?php endforeach; ?>
        <label>お歳暮のし付きギフト包装
            <select name="gift_wrap" form="checkout-form">
                <option value="0" <?= $gift === 0 ? 'selected' : '' ?>>包装なし</option>
                <option value="1" <?= $gift > 0 ? 'selected' : '' ?>>包装あり（税込330円）</option>
            </select>
        </label>
        <button form="checkout-form" name="action" value="gift" class="secondary" formnovalidate>包装を変更</button>
        <label>クーポンコード
            <input name="coupon_code" form="checkout-form" value="<?= h($couponInput) ?>" maxlength="20">
        </label>
        <button form="checkout-form" name="action" value="coupon" class="secondary" formnovalidate>クーポンを適用</button>
        <p>商品合計 <b><?= yen($quote['subtotal']) ?></b></p>
        <?php if ($quote['discount'] > 0): ?>
        <p>クーポン割引 <b>-<?= yen($quote['discount']) ?></b></p>
        <?php endif; ?>
        <p>送料 <b><?= yen($quote['shipping']) ?></b></p>
        <p>ギフト包装料 <b><?= yen($quote['gift_fee']) ?></b></p>
        <p>お支払い合計 <strong><?= yen($quote['total']) ?></strong></p>
    </section>
</div>
<?php pageEnd(); ?>
