<?php

declare(strict_types=1);

namespace herbie;

use DateTimeImmutable;
use DomainException;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use RuntimeException;
use Stringable;
use Throwable;

use const JSON_UNESCAPED_SLASHES;
use const PHP_EOL;

final class FileLogger implements LoggerInterface
{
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

    #[\Override]
    public function debug(string|Stringable $message, array $context = []): void
    {
        if ($this->logAtThisLevel(LogLevel::DEBUG)) {
            $this->log(LogLevel::DEBUG, $message, $context);
        }
    }

    private function logAtThisLevel(string $level): bool
    {
        return self::LEVELS[$level] >= $this->level;
    }

    #[\Override]
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $message = (string)$message;

        // Build log line
        $pid = (int)getmypid();
        [$exception, $data] = $this->handleException($context);
        $data = $data ? json_encode($data, JSON_UNESCAPED_SLASHES) : '{}';
        $data = $data ?: '{}'; // Fail-safe in case json_encode fails.
        $line = $this->formatLine($level, $pid, $message, $data, $exception);

        // Log to file
        try {
            $fh = fopen($this->file, 'a');
            if (!$fh) {
                throw new RuntimeException('File open failed.');
            }
            fwrite($fh, $line);
            fclose($fh);
        } catch (Throwable $e) {
            $message = "Could not open log file {$this->file} for writing to channel {$this->channel}!";
            throw new RuntimeException($message, 0, $e);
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
        return $exceptionData ?: '{"message":"' . $e->getMessage() . '"}';
    }

    private function formatLine(string $level, int $pid, string $message, string $data, string $exception_data): string
    {
        return
            $this->getTime() . self::TAB
            . "[$level]" . self::TAB
            . "[{$this->channel}]" . self::TAB
            . "[pid:$pid]" . self::TAB
            . str_replace(PHP_EOL, '   ', trim($message)) . self::TAB
            . str_replace(PHP_EOL, '   ', $data) . self::TAB
            . str_replace(PHP_EOL, '   ', $exception_data) . PHP_EOL;
    }

    private function getTime(): string
    {
        return (new DateTimeImmutable('now'))->format('Y-m-d H:i:s.u');
    }

    #[\Override]
    public function info(string|Stringable $message, array $context = []): void
    {
        if ($this->logAtThisLevel(LogLevel::INFO)) {
            $this->log(LogLevel::INFO, $message, $context);
        }
    }

    #[\Override]
    public function notice(string|Stringable $message, array $context = []): void
    {
        if ($this->logAtThisLevel(LogLevel::NOTICE)) {
            $this->log(LogLevel::NOTICE, $message, $context);
        }
    }

    #[\Override]
    public function warning(string|Stringable $message, array $context = []): void
    {
        if ($this->logAtThisLevel(LogLevel::WARNING)) {
            $this->log(LogLevel::WARNING, $message, $context);
        }
    }

    #[\Override]
    public function error(string|Stringable $message, array $context = []): void
    {
        if ($this->logAtThisLevel(LogLevel::ERROR)) {
            $this->log(LogLevel::ERROR, $message, $context);
        }
    }

    #[\Override]
    public function critical(string|Stringable $message, array $context = []): void
    {
        if ($this->logAtThisLevel(LogLevel::CRITICAL)) {
            $this->log(LogLevel::CRITICAL, $message, $context);
        }
    }

    #[\Override]
    public function alert(string|Stringable $message, array $context = []): void
    {
        if ($this->logAtThisLevel(LogLevel::ALERT)) {
            $this->log(LogLevel::ALERT, $message, $context);
        }
    }

    #[\Override]
    public function emergency(string|Stringable $message, array $context = []): void
    {
        if ($this->logAtThisLevel(LogLevel::EMERGENCY)) {
            $this->log(LogLevel::EMERGENCY, $message, $context);
        }
    }
}
