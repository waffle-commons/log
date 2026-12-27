<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Log;

use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use Waffle\Commons\Log\StreamLogger;

#[CoversClass(StreamLogger::class)]
final class StreamLoggerThrowableTest extends AbstractTestCase
{
    public function testItNormalisesAThrowableUnderTheExceptionKey(): void
    {
        $cause = new LogicException('the cause', 7);
        $exception = new RuntimeException('boom', 42, $cause);

        $json = $this->logAndDecode(['exception' => $exception, 'job' => 'mail']);

        $logged = $json['context']['exception'];
        static::assertIsArray($logged);
        static::assertSame(RuntimeException::class, $logged['class']);
        static::assertSame('boom', $logged['message']);
        static::assertSame(42, $logged['code']);
        static::assertSame(__FILE__, $logged['file']);
        static::assertSame($exception->getLine(), $logged['line']);
        static::assertIsArray($logged['trace']);
        static::assertNotEmpty($logged['trace']);
        static::assertContainsOnlyString($logged['trace']);

        $previous = $logged['previous'];
        static::assertIsArray($previous);
        static::assertSame(LogicException::class, $previous['class']);
        static::assertSame('the cause', $previous['message']);
        static::assertSame(7, $previous['code']);
        static::assertArrayNotHasKey('previous', $previous);

        static::assertSame('mail', $json['context']['job']);
    }

    public function testItNormalisesAThrowableUnderAnyKey(): void
    {
        $json = $this->logAndDecode(['error' => new LogicException('other key')]);

        static::assertSame(LogicException::class, $json['context']['error']['class']);
        static::assertSame('other key', $json['context']['error']['message']);
    }

    public function testTheTraceIsBoundedAndCarriesNoArguments(): void
    {
        $exception = $this->deepException(40, 'secret-argument-value');

        $json = $this->logAndDecode(['exception' => $exception]);

        $trace = $json['context']['exception']['trace'];
        static::assertIsArray($trace);
        static::assertLessThanOrEqual(StreamLogger::MAX_TRACE_FRAMES + 1, count($trace));
        static::assertStringNotContainsString('secret-argument-value', (string) json_encode($trace));
    }

    public function testAFrameWithoutAFileIsNamedAsAnInternalFunction(): void
    {
        $exception = null;

        try {
            array_map(static fn(int $id): int => throw new RuntimeException('no row ' . $id), [7]);
        } catch (RuntimeException $caught) {
            $exception = $caught;
        }
        static::assertInstanceOf(RuntimeException::class, $exception);

        $json = $this->logAndDecode(['exception' => $exception]);

        static::assertStringStartsWith('#0 [internal function]: ', (string) $json['context']['exception']['trace'][0]);
    }

    public function testThePreviousChainIsBounded(): void
    {
        $exception = new RuntimeException('level 0');
        for ($i = 1; $i <= 20; $i++) {
            $exception = new RuntimeException('level ' . $i, 0, $exception);
        }

        $json = $this->logAndDecode(['exception' => $exception]);

        $depth = 0;
        $node = $json['context']['exception'];
        while (is_array($node) && array_key_exists('previous', $node)) {
            $node = $node['previous'];
            $depth++;
        }

        static::assertSame(StreamLogger::MAX_PREVIOUS_DEPTH, $depth);
    }

    private function deepException(int $depth, string $marker): RuntimeException
    {
        if ($depth === 0) {
            return new RuntimeException('deep');
        }

        return $this->deepException($depth - 1, $marker);
    }

    /**
     * @param array<string, object|string> $context
     */
    private function logAndDecode(array $context): array
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'waffle_log_throwable');

        try {
            $logger = new StreamLogger($tempFile);
            $logger->error('Failure', $context);
            unset($logger);

            $json = json_decode((string) file_get_contents($tempFile), true);
            static::assertIsArray($json);

            return $json;
        } finally {
            unlink($tempFile);
        }
    }
}
