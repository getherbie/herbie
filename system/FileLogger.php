<?php

declare(strict_types=1);

namespace herbie;

use DateTimeImmutable;
use DomainException;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;
use Psr\Log\LogLevel;
use RuntimeException;
use Stringable;
use Throwable;

use const JSON_UNESCAPED_SLASHES;
use const PHP_EOL;

final class FileLogger implements LoggerInterface
{
    use LoggerTrait;

    private const string TAB = "\t";
    private const array LEVELS = [
        LogLevel::DEBUG => 0,
        LogLevel::INFO => 1,
        LogLevel::NOTICE => 2,
        LogLevel::WARNING => 3,
        LogLevel::ERROR => 4,
        LogLevel::CRITICAL => 5,
        LogLevel::ALERT => 6,
        LogLevel::EMERGENCY => 7,
    ];
    private int $level;

    public function __construct(
        private readonly string $file,
        private readonly string $channel,
        string $level = LogLevel::DEBUG,
    ) {
        $this->setLevel($level);
    }

    public function setLevel(string $level): void
    {
        if (!array_key_exists($level, self::LEVELS)) {
            $message = "Log level $level is not a valid log level.";
            $message .= " Must be one of (" . implode(', ', array_keys(self::LEVELS)) . ')';
            throw new DomainException($message);
        }

        $this->level = self::LEVELS[$level];
    }

    private function logAtThisLevel(string $level): bool
    {
        return self::LEVELS[$level] >= $this->level;
    }

    #[\Override]
    public function log($level, string|Stringable $message, array $context = []): void
    {
        if (!is_string($level) || !array_key_exists($level, self::LEVELS)) {
            throw new InvalidArgumentException('The log level must be one of (' . implode(', ', array_keys(self::LEVELS)) . ')');
        }
        if (!$this->logAtThisLevel($level)) {
            return;
        }

        $message = (string)$message;

        // Build log line
        $pid = (int)getmypid();
        [$exception, $data] = $this->handleException($context);
        $data = $data ? json_encode($data, JSON_UNESCAPED_SLASHES) : '{}';
        $data = $data ?: '{}'; // Fail-safe in case json_encode fails.
        $line = $this->formatLine($level, $pid, $message, $data, $exception);

        // Log to file
        $fh = null;
        try {
            $fh = fopen($this->file, 'a');
            if (!$fh) {
                throw new RuntimeException('File open failed.');
            }
            fwrite($fh, $line);
        } catch (Throwable $e) {
            $message = "Could not open log file {$this->file} for writing to channel {$this->channel}!";
            throw new RuntimeException($message, 0, $e);
        } finally {
            if (is_resource($fh)) {
                fclose($fh);
            }
        }
    }

    private function handleException(array $data = []): array
    {
        if (isset($data['exception']) && $data['exception'] instanceof Throwable) {
            $exception = $data['exception'];
            $exceptionData = $this->buildExceptionData($exception);
            unset($data['exception']);
        } else {
            $exceptionData = '{}';
        }

        return [$exceptionData, $data];
    }

    private function buildExceptionData(Throwable $e): string
    {
        $exceptionData = json_encode(
            [
                'message' => $e->getMessage(),
                'code' => $e->getCode(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTrace(),
            ],
            JSON_UNESCAPED_SLASHES,
        );

        // Fail-safe in case json_encode failed
        return $exceptionData ?: (json_encode(['message' => $e->getMessage()], JSON_UNESCAPED_SLASHES) ?: '{}');
    }

    private function formatLine(string $level, int $pid, string $message, string $data, string $exceptionData): string
    {
        return
            $this->getTime() . self::TAB
            . "[$level]" . self::TAB
            . "[{$this->channel}]" . self::TAB
            . "[pid:$pid]" . self::TAB
            . str_replace(PHP_EOL, '   ', trim($message)) . self::TAB
            . str_replace(PHP_EOL, '   ', $data) . self::TAB
            . str_replace(PHP_EOL, '   ', $exceptionData) . PHP_EOL;
    }

    private function getTime(): string
    {
        return (new DateTimeImmutable('now'))->format('Y-m-d H:i:s.u');
    }
}
