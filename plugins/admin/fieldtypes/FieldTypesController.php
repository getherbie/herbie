<?php

declare(strict_types=1);

namespace herbie\plugins\admin\fieldtypes;

use herbie\plugins\admin\data\DataSchemaService;
use herbie\plugins\admin\fields\FieldService;
use herbie\plugins\admin\support\Responder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class FieldTypesController
{
    public function __construct(
        private readonly FieldService $fields,
        private readonly DataSchemaService $dataSchema,
        private readonly Responder $responder,
    ) {}

    public function fieldTypes(ServerRequestInterface $request, string $action): ResponseInterface
    {
        switch ($action) {
            case 'index':
                return $this->fieldTypesIndex($request);
            default:
                return $this->responder->error($this->responder->translate('notFound'), 404);
        }
    }

    /**
     * Readonly reference of all usable field types, merged from the page
     * field types and the data schema types.
     */
    public function fieldTypesIndex(ServerRequestInterface $request): ResponseInterface
    {
        $this->responder->setActiveSection('fieldtypes');
        $filter = (string)($this->responder->query($request)['filter'] ?? 'all');
        if (!in_array($filter, ['all', 'page', 'data'], true)) {
            $filter = 'all';
        }
        $pageTypes = $this->fields->pageTypeCatalog();
        $dataTypes = $this->dataSchema->dataFieldTypeCatalog();
        $types = [];
        foreach (array_keys($pageTypes + $dataTypes) as $type) {
            $pageType = $pageTypes[$type] ?? null;
            $dataType = $dataTypes[$type] ?? null;
            $constraints = array_values(array_unique([
                ...($pageType['constraints'] ?? []),
                ...($dataType['constraints'] ?? []),
            ]));
            $types[$type] = [
                'key' => $type,
                'label' => $this->responder->translateLabel($pageType['label'] ?? $dataType['label'] ?? $type),
                'page' => $pageType !== null,
                'data' => $dataType !== null,
                'context' => $pageType !== null && $dataType !== null
                    ? 'fieldTypeContextBoth'
                    : ($pageType !== null ? 'fieldTypeContextPage' : 'fieldTypeContextData'),
                'constraints' => array_map(
                    fn(string $key): string => $this->responder->translate($key),
                    $constraints,
                ),
            ];
        }
        ksort($types);
        if ($filter !== 'all') {
            $types = array_filter(
                $types,
                fn(array $type): bool => $filter === 'page' ? $type['page'] : $type['data'],
            );
        }
        $filterUrls = [];
        foreach (['all', 'page', 'data'] as $value) {
            $filterUrls[$value] = $this->responder->withFilter($this->responder->url('fieldtypes/index'), $value);
        }

        return $this->responder->render('fieldtypes/index.twig', [
            'fieldTypes' => array_values($types),
            'filter' => $filter,
            'filters' => [
                'all' => $this->responder->translate('filterAll'),
                'page' => $this->responder->translate('fieldTypeContextPage'),
                'data' => $this->responder->translate('fieldTypeContextData'),
            ],
            'filterUrls' => $filterUrls,
        ]);
    }
}
