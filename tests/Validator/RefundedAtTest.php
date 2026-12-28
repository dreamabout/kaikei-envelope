<?php

declare(strict_types=1);

namespace Dreamabout\KaikeiEnvelope\Tests\Validator;

use Dreamabout\KaikeiEnvelope\Payload\OrderRefundedPayload;
use Dreamabout\KaikeiEnvelope\Validator\FieldError;
use Dreamabout\KaikeiEnvelope\Validator\PayloadValidator;
use Dreamabout\KaikeiEnvelope\Validator\ValidationResult;
use PHPUnit\Framework\TestCase;

/**
 * 1.22.0: an optional `refunded_at` on each `order.refunded` refund payment, v2 only.
 *
 * The credit note is booked on the event's date; each refund leg is booked on the
 * day its money actually went back, which can be weeks later. The field is
 * optional, so events from producers that do not send it stay valid, and the
 * receiver falls back to its own date for such a leg.
 */
final class RefundedAtTest extends TestCase
{
    private const VALID_EVENT_ID = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
    private const FIXTURES       = __DIR__ . '/../fixtures/v2';

    public function testALegWithRefundedAtValidates(): void
    {
        $result = $this->validate($this->fixture('order_refunded/valid_refunded_at.json'));

        self::assertTrue($result->isValid(), $this->dump($result));
    }

    public function testALegWithoutRefundedAtStillValidates(): void
    {
        $result = $this->validate($this->fixture('order_refunded/valid.json'));

        self::assertTrue($result->isValid(), $this->dump($result));
    }

    public function testFractionalSecondsAreAccepted(): void
    {
        $data                                      = $this->fixture('order_refunded/valid_refunded_at.json');
        $data['refund_payments'][1]['refunded_at'] = '2026-12-27T19:00:00.123Z';

        self::assertTrue($this->validate($data)->isValid());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function notADate(): iterable
    {
        yield 'danish date'        => ['27.12.2026'];
        yield 'date without time'  => ['2026-12-27'];
        yield 'no such day'        => ['2026-02-30T10:00:00Z'];
        yield 'no such hour'       => ['2026-12-27T25:00:00Z'];
        yield 'empty'              => [''];
        yield 'unix timestamp'     => [1767207600];
        yield 'null'               => [null];
        yield 'no time zone'       => ['2026-12-31T23:30:00'];
        yield 'lower-case t and z' => ['2026-12-31t23:30:00z'];
        yield 'lower-case z'       => ['2026-12-31T23:30:00z'];
        yield 'offset, not UTC'    => ['2026-12-31T23:30:00+01:00'];
        yield 'leap second'        => ['2026-12-31T23:59:60Z'];
        yield 'space for T'        => ['2026-12-31 23:30:00Z'];
    }

    /**
     * @dataProvider notADate
     */
    public function testALegWhoseRefundedAtIsNotADateIsRejected(mixed $value): void
    {
        $data                                      = $this->fixture('order_refunded/valid_refunded_at.json');
        $data['refund_payments'][1]['refunded_at'] = $value;

        $result = $this->validate($data);

        self::assertSame(ValidationResult::HTTP_UNPROCESSABLE, $result->httpStatus);
        self::assertContainsError($result, 'data.refund_payments[1].refunded_at', 'invalid_data');
    }

    public function testTheRefundedDtoRoundTripsRefundedAt(): void
    {
        $data = $this->fixture('order_refunded/valid_refunded_at.json');

        self::assertEquals($data, OrderRefundedPayload::fromArray($data)->toArray());
    }

    // ----- helpers -------------------------------------------------

    private static function assertContainsError(ValidationResult $result, string $field, string $code): void
    {
        $found = \array_map(static fn (FieldError $e): string => "{$e->field} {$e->code}", $result->getErrors());

        self::assertContains("{$field} {$code}", $found, 'got: ' . \implode('; ', $found));
    }

    /**
     * @param array<string,mixed> $data
     */
    private function validate(array $data): ValidationResult
    {
        return (new PayloadValidator())->validate([
            'event_id'       => self::VALID_EVENT_ID,
            'event_type'     => 'order.refunded',
            'schema_version' => 2,
            'occurred_at'    => '2026-11-18T10:00:00Z',
            'data'           => $data,
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    private function fixture(string $path): array
    {
        /** @var array<string,mixed> $data */
        $data = \json_decode((string)\file_get_contents(self::FIXTURES . '/' . $path), true, 512, \JSON_THROW_ON_ERROR);

        return $data;
    }

    private function dump(ValidationResult $result): string
    {
        return \implode('; ', \array_map(static fn (FieldError $e): string => "{$e->field} {$e->code}: {$e->message}", $result->getErrors()));
    }
}
