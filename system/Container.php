<?php

declare(strict_types=1);

namespace herbie;

use Psr\Container\ContainerInterface;

final class Container implements ContainerInterface
{
    private array $values = [];

    private array $frozen = [];

    #[\Override]
    public function get(string $id): mixed
    {
        return $this->offsetGet($id);
    }

    private function offsetGet(string $offset): mixed
    {
        if (!$this->offsetExists($offset)) {
            $message = sprintf('Object "%s" is not stored in container', $offset);
            throw new ContainerNotFoundException($message);
        }
        if (array_key_exists($offset, $this->frozen)) {
            return $this->frozen[$offset];
        }
        if (is_callable($this->values[$offset])) {
            $this->frozen[$offset] ??= $this->values[$offset]($this);
            return $this->frozen[$offset];
        }
        $this->frozen[$offset] ??= $this->values[$offset];
        return $this->frozen[$offset];
    }

    private function offsetExists(string $offset): bool
    {
        return array_key_exists($offset, $this->frozen) || array_key_exists($offset, $this->values);
    }

    #[\Override]
    public function has(string $id): bool
    {
        return $this->offsetExists($id);
    }

    public function set(string $id, mixed $service): void
    {
        $this->offsetUnset($id);
        $this->offsetSet($id, $service);
    }

    private function offsetUnset(string $offset): void
    {
        unset($this->frozen[$offset]);
        unset($this->values[$offset]);
    }

    private function offsetSet(string $offset, mixed $value): void
    {
        $this->values[$offset] = $value;
    }
}
