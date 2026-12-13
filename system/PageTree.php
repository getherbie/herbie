<?php

declare(strict_types=1);

namespace herbie;

final class PageTree extends AbstractNode implements \Stringable
{
    #[\Override]
    public function __toString(): string
    {
        $menuItem = $this->getMenuItem();
        return (string)($menuItem?->getTitle() ?? '');
    }

    public function getMenuItem(): ?Page
    {
        $value = $this->getValue();
        return $value instanceof Page ? $value : null;
    }

    public function findByRoute(string $route): ?PageTree
    {
        if (empty($route)) {
            $root = $this->root();
            assert($root instanceof PageTree);
            return $root;
        }
        $menuItem = $this->getMenuItem();
        if (isset($menuItem) && ($menuItem->getRoute() === $route)) {
            return $this;
        }
        foreach ($this->getChildren() as $child) {
            if ($child instanceof PageTree) {
                $node = $child->findByRoute($route);
                if ($node) {
                    return $node;
                }
            }
        }
        return null;
    }

    /**
     * @param mixed $value
     * @return PageTree|bool
     */
    public function findBy(string $name, $value)
    {
        $menuItem = $this->getMenuItem();
        if (isset($menuItem) && ($menuItem->$name === $value)) {
            return $this;
        }
        foreach ($this->getChildren() as $child) {
            /** @var PageTree $child */
            $node = $child->findBy($name, $value);
            if ($node) {
                return $node;
            }
        }
        return false;
    }
}
