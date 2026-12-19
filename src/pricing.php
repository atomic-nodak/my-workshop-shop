<?php
declare(strict_types=1);

function unitPrice(int $base, string $taxClass): int
{
    return intdiv($base * ($taxClass === '食品' ? 108 : 110), 100);
}

function shippingFee(int $subtotal): int
{
    return $subtotal >= 5000 ? 0 : 880;
}

function giftFee(bool $giftWrap): int
{
    return $giftWrap ? 330 : 0;
}

function couponDiscount(array $rows, string $couponCode): int
{
    if ($couponCode === '') {
        return 0;
    }
    if ($couponCode !== 'SANUKI10') {
        throw new DomainException('有効なクーポンコードを入力してください。');
    }

    $eligibleSubtotal = 0;
    foreach ($rows as $row) {
        if ($row['tax_class'] !== 'お酒') {
            $eligibleSubtotal += $row['unit'] * $row['quantity'];
        }
    }
    return intdiv($eligibleSubtotal * 10, 100);
}

function orderQuote(array $rows, bool $giftWrap, string $couponCode = ''): array
{
    $subtotal = 0;
    foreach ($rows as $row) {
        $subtotal += $row['unit'] * $row['quantity'];
    }
    $discount = couponDiscount($rows, $couponCode);
    $shipping = shippingFee($subtotal - $discount);
    $gift = giftFee($giftWrap);

    return [
        'subtotal' => $subtotal,
        'discount' => $discount,
        'shipping' => $shipping,
        'gift_fee' => $gift,
        'total' => $subtotal - $discount + $shipping + $gift,
    ];
}
