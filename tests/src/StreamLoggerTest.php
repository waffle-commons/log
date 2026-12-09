<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Log;

use IgorPhp\IgorBundle\Attribute\WorkerSafe;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use Psr\Log\InvalidArgumentException;
use ReflectionProperty;
use Waffle\Commons\Log\StreamLogger;

#[CoversClass(StreamLogger::class)]
final class StreamLoggerTest extends AbstractTestCase
{
    public function testItWritesJsonLogToStream(): void
    {
        // 1. Arrange: Use a temporary file to simulate the stream
        // php://memory is tricky because once closed/destructed, content is lost,
        // and we can't easily share the resource handle with the class being tested.
        $tempFile = tempnam(sys_get_temp_dir(), 'waffle_log_test');

        try {
            $logger = new StreamLogger($tempFile);

            // 2. Act
            $logger->info('User {username} logged in', ['username' => 'waffle_bot', 'id' => 42]);

            // Force destructor (optional, but ensures flush/close) or just read file
            unset($logger);

            // 3. Assert
            $content = file_get_contents($tempFile);
            static::assertNotEmpty($content, 'Log file should not be empty');

            $json = json_decode($content, true);

            static::assertIsArray($json, 'Log output should be valid JSON');
            static::assertSame(200, $json['level']);
            static::assertSame('INFO', $json['level_name']);
            static::assertSame('User waffle_bot logged in', $json['message']);
            static::assertSame('waffle_bot', $json['context']['username']);
            static::assertSame(42, $json['context']['id']);
            static::assertArrayHasKey('datetime', $json);
        } finally {
            // Cleanup
            if (file_exists($tempFile)) {
                unlink($tempFile);
            }
        }
    }

    #[WithoutErrorHandler]
    public function testItThrowsExceptionForInvalidStream(): void
    {
        $this->expectException(InvalidArgumentException::class);
        // Swallow the fopen warning so the test output stays clean; the exception is what we assert on.
        set_error_handler(static fn(): bool => true);
        try {
            new StreamLogger('invalid-protocol://stream');
        } finally {
            restore_error_handler();
        }
    }

    public function testContextInterpolationComplex(): void
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'waffle_log_interpolate');
        $logger = new StreamLogger($tempFile);

        // Test with int, string and object implementing __toString
        $date = new \DateTime('2026-01-01'); // Has no __toString by default? Wait, DateTime doesn't.
        // Let's use a Stringable object
        $stringable = new class implements \Stringable {
            public function __toString(): string
            {
                return 'StringableObj';
            }
        };

        $logger->error('Error: {code} on {obj}', ['code' => 500, 'obj' => $stringable]);

        $content = file_get_contents($tempFile);
        $json = json_decode($content, true);

        static::assertSame('Error: 500 on StringableObj', $json['message']);

        unlink($tempFile);
    }

    public function testSerializationFailureFallback(): void
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'waffle_log_fail');
        $logger = new StreamLogger($tempFile);

        // Create data that fails JSON encoding (binary or infinite recursion)
        $badData = [];
        $badData['loop'] = &$badData;

        $logger->warning('Watch out', ['context_key' => $badData]);

        $content = file_get_contents($tempFile);
        $json = json_decode($content, true);

        static::assertSame('critical', $json['level']);
        static::assertStringContainsString('Log Serialization Failed', $json['message']);

        unlink($tempFile);
    }

    public function testTheStreamIsWorkerSafeSoAContainerMayShareTheLogger(): void
    {
        // A resource has no property type, so the stream cannot be readonly. A container locks on
        // every boot (D-076), and its dev-mode compliance scan (DIAG-02) refuses a shared service's
        // mutable property unless it carries #[WorkerSafe]: without the attribute, an application
        // that registers a StreamLogger instance fails to boot in development.
        $property = new ReflectionProperty(StreamLogger::class, 'stream');

        static::assertCount(1, $property->getAttributes(WorkerSafe::class));
    }
}
