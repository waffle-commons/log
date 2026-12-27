<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Log;

use JsonSerializable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Waffle\Commons\Log\Channel\LogChannel;
use Waffle\Commons\Log\StreamLogger;

/**
 * S-A05-01: a value json_encode() refuses costs that value, never the record.
 */
#[CoversClass(StreamLogger::class)]
final class StreamLoggerEncodingTest extends AbstractTestCase
{
    /**
     * @return iterable<string, array{string, array<string, string|RuntimeException>, list<string>, string}>
     */
    public static function invalidBytes(): iterable
    {
        yield 'in the message' => ["bad \xFF token", ['ip' => '203.0.113.7'], ['message'], "bad \u{FFFD} token"];
        yield 'in a value the message interpolates' => [
            'user {user} refused',
            ['ip' => '203.0.113.7', 'user' => "\xFF"],
            ['message'],
            "user \u{FFFD} refused",
        ];
        yield 'in a context value' => [
            'refused',
            ['ip' => '203.0.113.7', 'agent' => "curl\xC3"],
            ['context', 'agent'],
            "curl\u{FFFD}",
        ];
        yield 'in the message of an exception of the context' => [
            'refused',
            ['ip' => '203.0.113.7', 'exception' => new RuntimeException("Unknown key \xFF")],
            ['context', 'exception', 'message'],
            "Unknown key \u{FFFD}",
        ];
    }

    /**
     * @param array<string, string|RuntimeException> $context
     * @param list<string> $path
     */
    #[DataProvider('invalidBytes')]
    public function testAnInvalidByteIsReplacedAndTheRecordIsKept(
        string $message,
        array $context,
        array $path,
        string $expected,
    ): void {
        $json = $this->logAndDecode($message, $context);

        static::assertSame(LogChannel::SECURITY, $json['channel']);
        static::assertSame(300, $json['level']);
        static::assertSame('WARNING', $json['level_name']);
        static::assertSame('203.0.113.7', $json['context']['ip']);

        $value = $json;
        foreach ($path as $key) {
            static::assertIsArray($value);
            $value = $value[$key];
        }
        static::assertSame($expected, $value);
    }

    public function testAContextThatCannotBeEncodedKeepsTheRecordsChannelLevelAndMessage(): void
    {
        $loop = [];
        $loop['loop'] = &$loop;

        $json = $this->logAndDecode("denied \xFF", ['data' => $loop]);

        static::assertSame(LogChannel::SECURITY, $json['channel']);
        static::assertSame(300, $json['level']);
        static::assertSame('WARNING', $json['level_name']);
        static::assertSame("denied \u{FFFD}", $json['message']);
        static::assertArrayHasKey('datetime', $json);
        static::assertSame(['log_error'], array_keys($json['context']));
        static::assertStringStartsWith('Log Serialization Failed: ', $json['context']['log_error']);
    }

    public function testAContextObjectWhoseSerializerThrowsNeverReachesTheApplication(): void
    {
        $broken = new class implements JsonSerializable {
            #[\Override]
            public function jsonSerialize(): string
            {
                throw new RuntimeException('not loaded');
            }
        };

        $json = $this->logAndDecode('saved', ['entity' => $broken]);

        static::assertSame('saved', $json['message']);
        static::assertSame('Log Serialization Failed: not loaded', $json['context']['log_error']);
    }

    /**
     * @param array<string, array|string|object> $context
     *
     * @return array{channel: string, level: int, level_name: string, message: string, datetime: string, context: array}
     */
    private function logAndDecode(string $message, array $context): array
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'waffle_log_encoding');

        try {
            new StreamLogger($file, LogChannel::SECURITY)->warning($message, $context);

            /** @var array{channel: string, level: int, level_name: string, message: string, datetime: string, context: array} $json */
            $json = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        } finally {
            unlink($file);
        }

        return $json;
    }
}
