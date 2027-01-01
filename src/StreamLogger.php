<?php

declare(strict_types=1);

namespace Waffle\Commons\Log;

use DateTimeImmutable;
use DateTimeInterface;
use IgorPhp\IgorBundle\Attribute\WorkerSafe;
use Psr\Log\AbstractLogger;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LogLevel;
use Stringable;
use Throwable;
use Waffle\Commons\Log\Channel\LogChannel;

/**
 * A strict PSR-3 logger that writes JSON-formatted logs to a stream.
 * Optimized for Docker/Kubernetes environments (stdout/stderr).
 */
final class StreamLogger extends AbstractLogger
{
    /**
     * Standard Monolog/RFC 5424 log levels.
     */
    private const array LEVELS = [
        LogLevel::DEBUG => 100,
        LogLevel::INFO => 200,
        LogLevel::NOTICE => 250,
        LogLevel::WARNING => 300,
        LogLevel::ERROR => 400,
        LogLevel::CRITICAL => 500,
        LogLevel::ALERT => 550,
        LogLevel::EMERGENCY => 600,
    ];

    /**
     * Slashes and Unicode stay readable in a console. An invalid UTF-8 byte becomes U+FFFD, so one bad byte in a value
     * a client sent does not erase the record.
     */
    private const int JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    /**
     * Stack frames kept per Throwable in a record; the rest is summarised in one line.
     */
    public const int MAX_TRACE_FRAMES = 20;

    /**
     * Causes kept along a Throwable's previous chain.
     */
    public const int MAX_PREVIOUS_DEPTH = 5;

    /** @var resource */
    #[WorkerSafe(
        reason: 'the process-lifetime stream: opened once in the constructor, never reassigned; a resource has no property type, so it cannot be readonly',
    )]
    private $stream;

    /**
     * @param string $streamPath The path to the stream (e.g., 'php://stderr', 'php://stdout', '/var/log/app.log').
     * @param string $channel The log channel name (e.g. 'app', 'security').
     * @param int $permissions UNIX permissions if creating a file (default 0644).
     * @throws InvalidArgumentException If the stream cannot be opened.
     */
    public function __construct(
        private(set) readonly string $streamPath = 'php://stderr',
        private(set) readonly string $channel = LogChannel::APP,
        private(set) readonly int $permissions = 0o644,
    ) {
        // 'a' mode: Open for writing only; place the file pointer at the end of the file.
        // 'b' mode: Binary safe mode.
        // If the file does not exist, attempt to create it.
        $resource = fopen($this->streamPath, 'ab');

        if (!is_resource($resource)) {
            throw new InvalidArgumentException(sprintf('The stream "%s" could not be opened.', $this->streamPath));
        }

        // Apply permissions if it's a regular file and we just created/opened it
        // We do not chmod streams like php://stdout
        if (str_starts_with($this->streamPath, 'php://') === false && file_exists($this->streamPath)) {
            chmod($this->streamPath, $this->permissions);
        }

        $this->stream = $resource;
    }

    /**
     * Closes the resource when the logger is destroyed to prevent leaks in long-running processes.
     */
    #[WorkerSafe(
        reason: 'every record is written immediately (no buffer); the destructor only closes the process-lifetime stream at worker shutdown',
    )]
    public function __destruct()
    {
        if (is_resource($this->stream)) {
            fclose($this->stream);
        }
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $timestamp = new DateTimeImmutable();

        // 1. Interpolate message with context (PSR-3 Requirement 1.2)
        $interpolatedMessage = $this->interpolate((string) $message, $context);
        $levelStr = (string) $level;

        // 2. Build Symfony/Monolog compatible payload
        // We force 'context' and 'extra' to be objects {} in JSON if empty, rather than []
        $payload = [
            'channel' => $this->channel,
            'message' => $interpolatedMessage,
            'context' => $this->normalizeContext($context),
            'level' => self::LEVELS[$levelStr] ?? 0,
            'level_name' => strtoupper($levelStr),
            'datetime' => $timestamp->format(DateTimeInterface::RFC3339_EXTENDED),
            'extra' => [], // Placeholder for future extensibility
        ];

        // 3. Encode to JSON
        try {
            $line = json_encode($payload, JSON_THROW_ON_ERROR | self::JSON_FLAGS);
        } catch (Throwable $e) {
            // What substitution cannot fix: a recursion, a resource, NAN, an object whose jsonSerialize() throws. A
            // context value never makes a logger throw (PSR-3, 1.3), and costs only the context: the record keeps its
            // channel, level and message.
            $payload['context'] = ['log_error' => 'Log Serialization Failed: ' . $e->getMessage()];
            $line = json_encode($payload, JSON_THROW_ON_ERROR | self::JSON_FLAGS);
        }

        // 4. Write to stream (Atomic write attempt)
        if (is_resource($this->stream)) {
            fwrite($this->stream, $line . PHP_EOL);
        }
    }

    /**
     * Replaces every Throwable value of the context with an encodable description, since json_encode()
     * renders a Throwable as an empty object.
     */
    private function normalizeContext(array $context): array
    {
        $normalized = [];
        foreach ($context as $key => $value) {
            $normalized[$key] = $value instanceof Throwable ? $this->normalizeThrowable($value, 0) : $value;
        }

        return $normalized;
    }

    /**
     * Describes a Throwable: class, message, code, file, line, a bounded trace without call arguments
     * (they may hold credentials) and a bounded previous chain.
     *
     * @return array<string, int|string|list<string>|array<string, int|string|list<string>|array>>
     */
    private function normalizeThrowable(Throwable $throwable, int $depth): array
    {
        $normalized = [
            'class' => $throwable::class,
            'message' => $throwable->getMessage(),
            'code' => $throwable->getCode(),
            'file' => $throwable->getFile(),
            'line' => $throwable->getLine(),
            'trace' => $this->normalizeTrace($throwable),
        ];

        $previous = $throwable->getPrevious();
        if ($previous !== null && $depth < self::MAX_PREVIOUS_DEPTH) {
            $normalized['previous'] = $this->normalizeThrowable($previous, $depth + 1);
        }

        return $normalized;
    }

    /**
     * @return list<string>
     */
    private function normalizeTrace(Throwable $throwable): array
    {
        $frames = $throwable->getTrace();
        $lines = [];
        foreach (array_slice($frames, 0, self::MAX_TRACE_FRAMES) as $index => $frame) {
            $entry = is_array($frame) ? $frame : [];
            $lines[] = sprintf(
                '#%d %s: %s%s%s()',
                $index,
                $this->frameLocation($entry),
                $this->frameString($entry, 'class'),
                $this->frameString($entry, 'type'),
                $this->frameString($entry, 'function'),
            );
        }

        $omitted = count($frames) - self::MAX_TRACE_FRAMES;
        if ($omitted > 0) {
            $lines[] = sprintf('... %d more frames', $omitted);
        }

        return $lines;
    }

    private function frameLocation(array $frame): string
    {
        $file = $this->frameString($frame, 'file');
        if ($file === '') {
            return '[internal function]';
        }

        $line = $frame['line'] ?? 0;

        return $file . '(' . (is_int($line) ? $line : 0) . ')';
    }

    private function frameString(array $frame, string $key): string
    {
        $value = $frame[$key] ?? '';

        return is_string($value) ? $value : '';
    }

    /**
     * Interpolates context values into the message placeholders.
     * Logic strictly follows PSR-3 specification.
     */
    private function interpolate(string $message, array $context = []): string
    {
        // If context is empty, no replacement needed (Performance optimization)
        if ($context === []) {
            return $message;
        }

        $replace = [];
        foreach ($context as $key => $val) {
            // Check that the value can be cast to string
            if (!(!is_array($val) && (!is_object($val) || method_exists($val, '__toString')))) {
                continue;
            }

            $replace['{' . $key . '}'] = (string) $val;
        }

        return strtr($message, $replace);
    }
}
