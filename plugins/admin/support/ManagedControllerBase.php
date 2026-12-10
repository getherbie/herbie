<?php

declare(strict_types=1);

namespace herbie\plugins\admin\support;

use herbie\plugins\admin\data\DataSchemaService;
use herbie\plugins\admin\support\Responder;
use herbie\plugins\admin\users\Session;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

abstract class ManagedControllerBase
{
    public function __construct(
        protected readonly ManagedConfigService $managedConfig,
        protected readonly DataSchemaService $dataSchema,
        protected readonly Session $session,
        protected readonly Responder $responder,
    ) {}

    /**
     * Shared parse + guards for managed config forms: parse the posted
     * definition and reject identity mismatches and duplicates.
     * Returns the posted identity and definition for the caller's
     * update-or-create branch.
     *
     * @template TDef of array<string, mixed>
     *
     * @param array<string, mixed> $body
     * @param callable(array<string, mixed>): array{0: string, 1: TDef} $parse
     * @return array{0: string, 1: TDef}
     */
    protected function managedFormParse(
        array $body,
        bool $editing,
        string $existing,
        callable $parse,
        string $section,
        string $invalidMessage,
        string $existsMessage,
    ): array {
        [$posted, $definition] = $parse($body);
        if ($editing && $posted !== $existing) {
            throw new InvalidArgumentException($invalidMessage);
        }
        if (!$editing && array_key_exists($posted, $this->managedConfig->entries($section))) {
            throw new InvalidArgumentException($existsMessage);
        }
        return [$posted, $definition];
    }

    /**
     * Success tail for managed config forms: flash, then back to the
     * list (save & close) or to the edit form (save & continue).
     *
     * @param array<string, string|int> $editParams
     */
    protected function managedSaveRedirect(
        ServerRequestInterface $request,
        string $flashKey,
        string $listRoute,
        string $filter,
        string $editRoute,
        array $editParams,
    ): ResponseInterface {
        $this->session->flash('success', $this->responder->translate($flashKey));
        return $this->responder->saveCloseRequested($request)
            ? $this->responder->redirectToList($listRoute, $filter)
            : $this->responder->redirect($editRoute, $editParams + ($filter === 'all' ? [] : ['filter' => $filter]));
    }

    protected function managedEntry(string $section, string $key): ?array
    {
        return $this->managedConfig->entry($section, $key);
    }

    protected function sourceLabel(string $status): string
    {
        return match ($status) {
            'site' => $this->responder->translate('sourceSite'),
            'overridden' => $this->responder->translate('sourceOverridden'),
            default => $this->responder->translate('sourcePlugin'),
        };
    }

    /**
     * @param array<string, string|int> $editParams
     * @return array<string, string>
     */
    protected function managedRowActions(
        string $editRoute,
        array $editParams,
        string $deleteRoute,
        array $managed,
        string $filter,
    ): array {
        return [
            'sourceLabel' => $this->sourceLabel($managed['status']),
            'editUrl' => $this->responder->actionUrl($editRoute, $editParams, $filter),
            'deleteUrl' => $this->responder->actionUrl($deleteRoute, [], $filter),
            'actionLabel' => $this->responder->translate($managed['site'] ? 'edit' : 'overwrite'),
            'deleteLabel' => $this->responder->translate($managed['override'] ? 'restoreDefault' : 'delete'),
            'confirmMessage' => $this->responder->translate($managed['override'] ? 'confirmRestoreDefault' : 'confirmDelete'),
        ];
    }

    protected function overviewContext(string $route, string $filter, string $emptyMessage): array
    {
        return [
            'filter' => $filter,
            'filters' => [
                'all' => $this->responder->translate('filterAll'),
                'site' => $this->responder->translate('filterSite'),
                'overrides' => $this->responder->translate('filterOverrides'),
                'defaults' => $this->responder->translate('filterDefaults'),
            ],
            'filterUrls' => $this->filterUrls($route),
            'indexUrl' => $this->responder->withFilter($this->responder->url($route), $filter),
            'emptyMessage' => $this->responder->translate($filter === 'all' ? $emptyMessage : 'noMatches'),
        ];
    }

    protected function filterUrls(string $route): array
    {
        $url = $this->responder->url($route);
        $urls = [];
        foreach (ManagedConfigService::FILTERS as $filter) {
            $urls[$filter] = $this->responder->withFilter($url, $filter);
        }
        return $urls;
    }

    protected function typeLabel(string $value, array $definition): string
    {
        $label = $definition['label'] ?? $value;
        return $this->responder->translateLabel(is_scalar($label) ? (string)$label : $value);
    }
}
