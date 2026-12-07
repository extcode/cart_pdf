<?php

declare(strict_types=1);

/*
 * A refund of one chair and the shipping costs of the order in OrderItem.php
 * with its credit note number.
 */
return [
    'tx_cart_domain_model_order_refund' => [
        [
            'uid' => 1,
            'pid' => 1,
            'item' => 1,
            'status' => 'refunded',
            'gross' => 503.90,
            'net' => 423.45,
            'credit_note_number' => 'GS-2026-0003',
            'credit_note_date' => (new DateTimeImmutable('2026-11-20 12:00:00 UTC'))->getTimestamp(),
            'refund_lines' => 2,
        ],
    ],
    'tx_cart_domain_model_order_refund_line' => [
        [
            'uid' => 1,
            'pid' => 1,
            'refund' => 1,
            'type' => 'product',
            'order_product' => 1,
            'title' => 'Größenverstellbarer Bürostuhl „Ägäis“',
            'count' => 1,
            'gross' => 499.00,
            'net' => 419.33,
            'tax' => 79.67,
            'tax_class' => 1,
        ],
        [
            'uid' => 2,
            'pid' => 1,
            'refund' => 1,
            'type' => 'shipping',
            'title' => 'Standardversand',
            'gross' => 4.90,
            'net' => 4.12,
            'tax' => 0.78,
            'tax_class' => 1,
        ],
    ],
];
