<?php

declare(strict_types=1);

namespace Dreamabout\KaikeiEnvelope\Payload;

use Dreamabout\KaikeiEnvelope\PayloadInterface;

/**
 * `order.internal_use` payload (envelope `data` field), v2 only.
 *
 * Goods taken out of stock for the shop's own use rather than sold: given to
 * an influencer, used in a campaign or as a sample, or a photo-shoot or
 * showroom loan that did not come back. There is no invoice, no VAT and no
 * sale. The receiver books the cost price of the lines from stock to the
 * account `purpose` selects.
 *
 * `reversal` is true when the same goods came back via a credit note: the
 * receiver books it the other way at the same cost.
 *
 * Each line is `{sku, quantity, unit_cost}`, `unit_cost` per unit in DKK
 * exclusive of VAT. Invariant (validated by `PayloadValidator`): every
 * `unit_cost` is `> 0`, so a line without a cost is never booked at 0.
 */
final class OrderInternalUsePayload implements PayloadInterface
{
    public const PURPOSES = ['influencer', 'kampagne', 'proever', 'vedligeholdelse', 'foto', 'showroom'];

    /**
     * @param list<array{sku: string, quantity: int, unit_cost: string}> $lines
     */
    public function __construct(
        public readonly string $shopId,
        public readonly string $orderId,
        public readonly string $purpose,
        public readonly bool $reversal,
        public readonly array $lines,
    ) {
    }

    /**
     * @param array<string,mixed> $row
     */
    public static function fromArray(array $row): self
    {
        return new self(
            shopId: (string) ($row['shop_id'] ?? ''),
            orderId: (string) ($row['order_id'] ?? ''),
            purpose: (string) ($row['purpose'] ?? ''),
            reversal: true === ($row['reversal'] ?? false),
            lines: \array_map(self::line(...), PurchaseRows::list($row, 'lines')),
        );
    }

    public function toArray(): array
    {
        return [
            'shop_id'  => $this->shopId,
            'order_id' => $this->orderId,
            'purpose'  => $this->purpose,
            'reversal' => $this->reversal,
            'lines'    => $this->lines,
        ];
    }

    /**
     * @param array<string,mixed> $raw
     *
     * @return array{sku: string, quantity: int, unit_cost: string}
     */
    private static function line(array $raw): array
    {
        return [
            'sku'       => (string) ($raw['sku'] ?? ''),
            'quantity'  => (int) ($raw['quantity'] ?? 0),
            'unit_cost' => (string) ($raw['unit_cost'] ?? ''),
        ];
    }
}
