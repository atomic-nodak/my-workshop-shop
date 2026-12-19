<?php
declare(strict_types=1);

function repairInitialProductTaxClass(): void
{
    query(
        'UPDATE products SET tax_class=?, revision=revision+1 WHERE name=? AND category=? AND tax_class<>?',
        ['お酒', '香川の地酒（720ml）', '地酒', 'お酒'],
    );
}
