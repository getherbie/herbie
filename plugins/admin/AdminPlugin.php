<?php

declare(strict_types=1);

namespace herbie\plugins\admin;

use herbie\AbstractPlugin;
use herbie\Alias;
use herbie\Application;
use herbie\Cache;
use herbie\Config;
use herbie\events\LayoutRenderedEvent;
use herbie\PagePersistenceInterface;
use herbie\PageRepositoryInterface;
use herbie\PageWriterInterface;
use herbie\Plugin;
use herbie\PreviewToken;
use herbie\Translator;
use herbie\TwigRenderer;
use herbie\UrlManager;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;
use Throwable;
use Twig\TwigFunction;

use function herbie\str_explode_filtered;
use function herbie\str_route_from_url;

#[Plugin('admin')]
final class AdminPlugin extends AbstractPlugin
{
    private const array FIELD_GROUPS = ['General', 'Publishing', 'Visibility', 'Media', 'Tags', 'Info', 'Layout'];

    private const array GROUP_LABEL_KEYS = [
        'Tags' => 'groupTags',
    ];

    private const array LABEL_KEYS = [
        'Title' => 'title',
        'Menu title' => 'menuTitle',
        'Date' => 'date',
        'Redirect' => 'redirect',
        'Excerpt' => 'excerpt',
        'Hide in menus' => 'hideInMenus',
        'Layout' => 'layout',
        'Type' => 'type',
        'Format' => 'format',
        'Keep extension' => 'keepExtension',
        'Content type' => 'contentType',
        'HTML' => 'contentTypeHtml',
        'JSON' => 'contentTypeJson',
        'Plain text' => 'contentTypePlain',
        'XML' => 'contentTypeXml',
        'Tags' => 'tags',
        'Categories' => 'categories',
        'Authors' => 'authors',
        'Cached' => 'cached',
        'Created' => 'created',
        'Status' => 'status',
        'Publish at' => 'publishAt',
        'Unpublish at' => 'unpublishAt',
        'Published' => 'published',
        'Draft' => 'draft',
        'Exclude from search' => 'noSearch',
        'Path' => 'path',
        'Twig' => 'twig',
        'General' => 'groupGeneral',
        'Publishing' => 'groupPublishing',
        'Visibility' => 'groupVisibility',
        'Media' => 'navMedia',
        'Info' => 'groupInfo',
        'Content' => 'content',
        'YYYY-MM-DD' => 'datePlaceholder',
        '[Default]' => 'defaultOption',
        'Markdown' => 'optionMarkdown',
        'reStructuredText' => 'optionRst',
        'Textile' => 'optionTextile',
        'Raw' => 'optionRaw',
        'Text' => 'typeText',
        'Textarea' => 'typeTextarea',
        'Checkbox' => 'typeCheckbox',
        'Multi text' => 'typeMultitext',
        'YAML' => 'typeYaml',
        'Dropdown' => 'typeDropdown',
        'Radio list' => 'typeRadiolist',
        'Checkbox list' => 'typeCheckboxlist',
        'Matrix' => 'typeMatrix',
        'Label' => 'typeLabel',
        'Page layout' => 'typePageLayout',
        'Page type' => 'typePageType',
        'Page format' => 'typePageFormat',
        'Media image' => 'typeMediaImage',
        'Date and time' => 'typeDateTime',
        'Page' => 'typePage',
        'Navigation' => 'typeNavigation',
        'Search' => 'typeSearch',
        'RSS' => 'typeRss',
        'Data page' => 'typeData',
        'Site page' => 'typeSite',
    ];

    private const array MESSAGE_KEYS = [
        'Unauthorized.' => 'unauthorized',
        'Not found.' => 'notFound',
        'Invalid CSRF token.' => 'invalidCsrf',
        'Page not found.' => 'pageNotFound',
        'Data file not found.' => 'dataNotFound',
        'Data file is not valid YAML.' => 'invalidYaml',
        'Data file is not valid JSON.' => 'invalidJson',
        'Data file is not a list of records.' => 'notRecordList',
        'No file uploaded.' => 'noUpload',
        'Unsupported language.' => 'unsupportedLanguage',
        'A data file with this name already exists.' => 'dataNameExists',
        'A data file must contain a YAML mapping or list.' => 'dataNotMapping',
        'Data file could not be deleted.' => 'dataDeleteFailed',
        'Data file could not be renamed.' => 'dataRenameFailed',
        'Data file could not be written.' => 'dataWriteFailed',
        'Data file could not be saved.' => 'dataSaveFailed',
        'Invalid data file name.' => 'invalidDataName',
        'Data file points outside of the data directory.' => 'dataOutsideRoot',
        'Data schema is empty.' => 'schemaEmpty',
        'Invalid field key.' => 'invalidFieldKey',
        'Duplicate field key.' => 'duplicateFieldKey',
        'Invalid field type.' => 'invalidFieldType',
        'Invalid field group.' => 'invalidFieldGroup',
        'Invalid field options.' => 'invalidFieldOptions',
        'Invalid matrix fields.' => 'invalidMatrixFields',
        'Data schema already exists.' => 'schemaExists',
        'Invalid layout file name.' => 'invalidLayoutFile',
        'Layout file not found.' => 'layoutFileMissing',
        'Layout already exists.' => 'layoutExists',
        'Invalid layout segment.' => 'invalidSegment',
        'Invalid page type.' => 'invalidPageType',
        'Page type already exists.' => 'typeExists',
        'Page type not found.' => 'typeNotFound',
        'Invalid content type.' => 'invalidContentType',
        'Content type already exists.' => 'contentTypeExists',
        'Content type not found.' => 'contentTypeNotFound',
        'Site config not found.' => 'siteConfigNotFound',
        'Site config section not found.' => 'siteConfigSectionMissing',
        'Site config section not closed.' => 'siteConfigSectionMissing',
        'Site config could not be written.' => 'siteConfigWriteFailed',
        'Invalid cache target.' => 'invalidCacheTarget',
        'Invalid image cache path.' => 'invalidImageCachePath',
        'Image cache could not be cleared.' => 'imageCacheClearFailed',
        'Web assets could not be cleared.' => 'assetsClearFailed',
        'Twig cache could not be cleared.' => 'twigCacheClearFailed',
        'Invalid folder name.' => 'invalidFolderName',
        'This name is already in use.' => 'nameInUse',
        'Folder could not be created.' => 'folderCreateFailed',
        'Folder could not be deleted.' => 'folderDeleteFailed',
        'Media file could not be deleted.' => 'mediaDeleteFailed',
        'Media item could not be moved.' => 'mediaMoveFailed',
        'Media item could not be copied.' => 'mediaCopyFailed',
        'Media clipboard is empty.' => 'mediaClipboardEmpty',
        'The upload failed.' => 'uploadFailed',
        'The file is too large.' => 'fileTooLarge',
        'This file extension is not allowed.' => 'extensionNotAllowed',
        'A file with this name already exists.' => 'fileExists',
        'Invalid directory path.' => 'invalidDirectory',
        'Directory does not exist or is outside of the media root.' => 'directoryOutsideRoot',
        'Invalid file name.' => 'invalidFileName',
        'A page with this name already exists.' => 'pageExists',
        'Page directory could not be created.' => 'pageDirFailed',
        'Page could not be moved.' => 'pageMoveFailed',
        'Page could not be deleted.' => 'pageDeleteFailed',
        'Invalid parent path.' => 'invalidParentPath',
        'Invalid page file name.' => 'invalidPageFileName',
        'Invalid page extension.' => 'invalidPageExtension',
        'Page id must start with @page/.' => 'pageIdPrefix',
        'Invalid page id.' => 'invalidPageId',
        'Page id points outside of the page root.' => 'pageIdOutsideRoot',
        'Invalid segment name or content.' => 'invalidSegment',
        'Invalid user name.' => 'invalidUserName',
        'Invalid avatar.' => 'invalidAvatar',
        'Invalid role.' => 'invalidRole',
        'Invalid password hash.' => 'invalidPasswordHash',
        'User already exists.' => 'userExists',
        'User not found.' => 'userNotFound',
        'Temporary page file could not be created.' => 'tempFileFailed',
        'Page could not be written.' => 'pageWriteFailed',
        'Page could not be saved.' => 'pageSaveFailed',
        'Trash entry not found.' => 'trashNotFound',
        'Trash entry could not be moved.' => 'trashMoveFailed',
        'Invalid trash type.' => 'trashNotFound',
        'Invalid trash path.' => 'trashNotFound',
        'Backup not found.' => 'backupNotFound',
        'Backup could not be saved.' => 'backupSaveFailed',
        'Backup could not be restored.' => 'backupRestoreFailed',
    ];

    /** Messages that belong to a specific form control. */
    private const array ERROR_FIELD_KEYS = [
        'Invalid data file name.' => 'name',
        'A data file with this name already exists.' => 'name',
        'Data schema already exists.' => 'name',
        'Data file points outside of the data directory.' => 'name',
        'Invalid field key.' => 'schema',
        'Duplicate field key.' => 'schema',
        'Invalid field type.' => 'schema',
        'Invalid field options.' => 'schema',
        'Invalid matrix fields.' => 'schema',
        'Data schema is empty.' => 'schema',
        'Invalid parent path.' => 'parent',
        'Invalid page file name.' => 'filename',
        'Invalid page extension.' => 'filename',
        'Page id must start with @page/.' => 'filename',
        'Invalid page id.' => 'filename',
        'Page id points outside of the page root.' => 'filename',
        'Invalid segment name or content.' => 'segments',
        'Current password is incorrect.' => 'currentPassword',
        'The new password must not be empty.' => 'newPassword',
        'The new passwords do not match.' => 'confirmPassword',
    ];

    /** @var array<string, string> SVG path markup by icon name. */
    private const array ICON_PATHS = [
        'pages' => '<path d="M6 3h9l3 3v15H6z"/><path d="M14 3v4h4"/>',
        'home' => '<path d="M5 12l-2 0l9 -9l9 9l-2 0"/><path d="M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2 -2v-7"/><path d="M9 21v-6a2 2 0 0 1 2 -2h2a2 2 0 0 1 2 2v6"/>',
        'fields' => '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>',
        'layout' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/>',
        'types' => '<path d="M4 6h16M4 12h16M4 18h10"/><circle cx="18" cy="18" r="3"/>',
        'contenttypes' => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/>',
        'data' => '<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v14c0 1.7 3.6 3 8 3s8-1.3 8-3V5"/><path d="M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/>',
        'media' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M4 18l5-5 4 4 3-3 4 4"/>',
        'tools' => '<path d="M3 21h4l13 -13a1.5 1.5 0 0 0 -4 -4l-13 13v4"/><path d="M14.5 5.5l4 4"/><path d="M12 8l-5 -5l-4 4l5 5"/><path d="M7 8l-1.5 1.5"/><path d="M16 12l5 5l-4 4l-5 -5"/><path d="M16 17l-1.5 1.5"/>',
        'frontend' => '<path d="M14 4h6v6M20 4l-9 9"/><path d="M19 14v6H4V5h6"/>',
        'external' => '<path d="M12 6h-6a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6"/><path d="M11 13l9-9"/><path d="M15 4h5v5"/>',
        'expand' => '<path d="M4 9V5a1 1 0 0 1 1-1h4M15 4h4a1 1 0 0 1 1 1v4M20 15v4a1 1 0 0 1-1 1h-4M9 20H5a1 1 0 0 1-1-1v-4"/>',
        'shrink' => '<path d="M9 4v4a1 1 0 0 1-1 1H4M20 9h-4a1 1 0 0 1-1-1V4M4 15h4a1 1 0 0 1 1 1v4M15 20v-4a1 1 0 0 1 1-1h4"/>',
        'eye' => '<path d="M10 12a2 2 0 1 0 4 0a2 2 0 0 0 -4 0"/><path d="M21 12c-2.4 4-5.4 6-9 6c-3.6 0-6.6-2-9-6c2.4-4 5.4-6 9-6c3.6 0 6.6 2 9 6"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'password' => '<rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'plus-circle-fill' => '<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>',
        'dash-circle-fill' => '<circle cx="12" cy="12" r="9"/><path d="M8 12h8"/>',
        'save' => '<path d="M5 3h11l3 3v15H5z"/><path d="M8 3v6h8V3M8 21v-7h8v7"/>',
        'save-close' => '<path d="M5 3h11l3 3v15H5z"/><path d="M8 3v6h8V3"/><path d="M8.5 14.5l2.5 2.5 4.5-4.5"/>',
        'search' => '<circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/>',
        'cancel' => '<path d="M6 6l12 12M18 6L6 18"/>',
        'edit' => '<path d="M4 20h4L20 8l-4-4L4 16z"/><path d="M14 6l4 4"/>',
        'rename' => '<path d="M7 20v-12a4 4 0 0 1 4 -4h2a4 4 0 0 1 4 4v12"/><path d="M7 13l10 0"/>',
        'delete' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
        'back' => '<path d="M15 5l-7 7 7 7"/>',
        'move' => '<path d="M12 3v18M3 12h18M12 3l-3 3m3-3 3 3M12 21l-3-3m3 3 3-3M3 12l3-3m-3 3 3 3M21 12l-3-3m3 3-3 3"/>',
        'folder' => '<path d="M5 4h4l3 3h7a2 2 0 0 1 2 2v8a2 2 0 0 1 -2 2h-14a2 2 0 0 1 -2 -2v-11a2 2 0 0 1 2 -2"/>',
        'cut' => '<path d="M3 7a3 3 0 1 0 6 0a3 3 0 1 0 -6 0"/><path d="M3 17a3 3 0 1 0 6 0a3 3 0 1 0 -6 0"/><path d="M8.6 8.6l10.4 10.4"/><path d="M8.6 15.4l10.4 -10.4"/>',
        'copy-file' => '<path d="M15 3v4a1 1 0 0 0 1 1h4"/><path d="M18 17h-7a2 2 0 0 1 -2 -2v-10a2 2 0 0 1 2 -2h4l5 5v7a2 2 0 0 1 -2 2"/><path d="M16 17v2a2 2 0 0 1 -2 2h-7a2 2 0 0 1 -2 -2v-10a2 2 0 0 1 2 -2h2"/>',
        'upload' => '<path d="M12 16V4m0 0L7 9m5-5 5 5M4 16v4h16v-4"/>',
        'download' => '<path d="M12 4v12m0 0l5-5m-5 5l-5-5M4 20h16"/>',
        'copy' => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>',
        'paste' => '<path d="M9 5h-2a2 2 0 0 0 -2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2 -2v-12a2 2 0 0 0 -2 -2h-2"/><path d="M9 5a2 2 0 0 1 2 -2h2a2 2 0 0 1 2 2a2 2 0 0 1 -2 2h-2a2 2 0 0 1 -2 -2"/>',
        'cache' => '<path d="M20 11a8 8 0 1 0-2.3 6.6M20 5v6h-6"/>',
        'code' => '<path d="M7 8l-4 4l4 4"/><path d="M17 8l4 4l-4 4"/><path d="M14 4l-4 16"/>',
        'reformat' => '<path d="M8 4H6a2 2 0 0 0-2 2v3a2 2 0 0 1-2 2 2 2 0 0 1 2 2v3a2 2 0 0 0 2 2h2M16 4h2a2 2 0 0 1 2 2v3a2 2 0 0 0 2 2 2 2 0 0 0-2 2v3a2 2 0 0 1-2 2h-2"/>',
        'logout' => '<path d="M10 4H5v16h5M14 8l4 4-4 4M18 12H9"/>',
        'login' => '<path d="M14 4h5v16h-5M10 8L6 12l4 4M6 12h10"/>',
        // The 'folder', 'cut', 'copy-file' and 'paste' icons above and the file
        // icons from here on ('file', 'filetype-*') are from Tabler Icons
        // (https://tabler.io/icons): MIT License, Copyright (c) 2020-2026 Paweł Kuna.
        // Source: https://github.com/tabler/tabler-icons (icons/outline).
        'file' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M17 21h-10a2 2 0 0 1 -2 -2v-14a2 2 0 0 1 2 -2h7l5 5v11a2 2 0 0 1 -2 2"/>',
        'filetype-unknown' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M17 21h-10a2 2 0 0 1 -2 -2v-14a2 2 0 0 1 2 -2h7l5 5v11a2 2 0 0 1 -2 2"/><path d="M12 17v.01"/><path d="M12 14a1.5 1.5 0 1 0 -1.14 -2.474"/>',
        'filetype-html' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M5 12v-7a2 2 0 0 1 2 -2h7l5 5v4"/><path d="M2 21v-6"/><path d="M5 15v6"/><path d="M2 18h3"/><path d="M20 15v6h2"/><path d="M13 21v-6l2 3l2 -3v6"/><path d="M7.5 15h3"/><path d="M9 15v6"/>',
        'filetype-xml' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M5 12v-7a2 2 0 0 1 2 -2h7l5 5v4"/><path d="M4 15l4 6"/><path d="M4 21l4 -6"/><path d="M19 15v6h3"/><path d="M11 21v-6l2.5 3l2.5 -3v6"/>',
        'filetype-markdown' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M17 21h-10a2 2 0 0 1 -2 -2v-14a2 2 0 0 1 2 -2h7l5 5v11a2 2 0 0 1 -2 2"/><path d="M9 17h6"/><path d="M9 13h6"/>',
        'filetype-text' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M16.5 15h3"/><path d="M5 12v-7a2 2 0 0 1 2 -2h7l5 5v4"/><path d="M4.5 15h3"/><path d="M6 15v6"/><path d="M18 15v6"/><path d="M10 15l4 6"/><path d="M10 21l4 -6"/>',
        'filetype-yaml' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M17 21h-10a2 2 0 0 1 -2 -2v-14a2 2 0 0 1 2 -2h7l5 5v11a2 2 0 0 1 -2 2"/><path d="M9 9l1 0"/><path d="M9 13l6 0"/><path d="M9 17l6 0"/>',
        'filetype-json' => '<path d="M10 12h-1v5h1"/><path d="M14 12h1v5h-1"/><path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M17 21h-10a2 2 0 0 1 -2 -2v-14a2 2 0 0 1 2 -2h7l5 5v11a2 2 0 0 1 -2 2"/>',
        'filetype-pdf' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M5 12v-7a2 2 0 0 1 2 -2h7l5 5v4"/><path d="M5 18h1.5a1.5 1.5 0 0 0 0 -3h-1.5v6"/><path d="M17 18h2"/><path d="M20 15h-3v6"/><path d="M11 15v6h1a2 2 0 0 0 2 -2v-2a2 2 0 0 0 -2 -2h-1"/>',
        'filetype-code' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M17 21h-10a2 2 0 0 1 -2 -2v-14a2 2 0 0 1 2 -2h7l5 5v11a2 2 0 0 1 -2 2"/><path d="M10 13l-1 2l1 2"/><path d="M14 13l1 2l-1 2"/>',
        'filetype-php' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M5 12v-7a2 2 0 0 1 2 -2h7l5 5v4"/><path d="M5 18h1.5a1.5 1.5 0 0 0 0 -3h-1.5v6"/><path d="M17 18h1.5a1.5 1.5 0 0 0 0 -3h-1.5v6"/><path d="M11 21v-6"/><path d="M14 15v6"/><path d="M11 18h3"/>',
        'filetype-css' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M5 12v-7a2 2 0 0 1 2 -2h7l5 5v4"/><path d="M8 16.5a1.5 1.5 0 0 0 -3 0v3a1.5 1.5 0 0 0 3 0"/><path d="M11 20.25c0 .414 .336 .75 .75 .75h1.25a1 1 0 0 0 1 -1v-1a1 1 0 0 0 -1 -1h-1a1 1 0 0 1 -1 -1v-1a1 1 0 0 1 1 -1h1.25a.75 .75 0 0 1 .75 .75"/><path d="M17 20.25c0 .414 .336 .75 .75 .75h1.25a1 1 0 0 0 1 -1v-1a1 1 0 0 0 -1 -1h-1a1 1 0 0 1 -1 -1v-1a1 1 0 0 1 1 -1h1.25a.75 .75 0 0 1 .75 .75"/>',
        'filetype-sql' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M5 20.25c0 .414 .336 .75 .75 .75h1.25a1 1 0 0 0 1 -1v-1a1 1 0 0 0 -1 -1h-1a1 1 0 0 1 -1 -1v-1a1 1 0 0 1 1 -1h1.25a.75 .75 0 0 1 .75 .75"/><path d="M5 12v-7a2 2 0 0 1 2 -2h7l5 5v4"/><path d="M18 15v6h2"/><path d="M13 15a2 2 0 0 1 2 2v2a2 2 0 1 1 -4 0v-2a2 2 0 0 1 2 -2"/><path d="M14 20l1.5 1.5"/>',
        'filetype-rs' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M9 20.25c0 .414 .336 .75 .75 .75h1.25a1 1 0 0 0 1 -1v-1a1 1 0 0 0 -1 -1h-1a1 1 0 0 1 -1 -1v-1a1 1 0 0 1 1 -1h1.25a.75 .75 0 0 1 .75 .75"/><path d="M5 12v-7a2 2 0 0 1 2 -2h7l5 5v11a2 2 0 0 1 -2 2h-1"/><path d="M3 18h1.5a1.5 1.5 0 0 0 0 -3h-1.5v6m3 0l-2 -3"/>',
        'filetype-doc' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M5 12v-7a2 2 0 0 1 2 -2h7l5 5v4"/><path d="M5 15v6h1a2 2 0 0 0 2 -2v-2a2 2 0 0 0 -2 -2h-1"/><path d="M20 16.5a1.5 1.5 0 0 0 -3 0v3a1.5 1.5 0 0 0 3 0"/><path d="M12.5 15a1.5 1.5 0 0 1 1.5 1.5v3a1.5 1.5 0 0 1 -3 0v-3a1.5 1.5 0 0 1 1.5 -1.5"/>',
        'filetype-docx' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M5 12v-7a2 2 0 0 1 2 -2h7l5 5v4"/><path d="M2 15v6h1a2 2 0 0 0 2 -2v-2a2 2 0 0 0 -2 -2h-1"/><path d="M17 16.5a1.5 1.5 0 0 0 -3 0v3a1.5 1.5 0 0 0 3 0"/><path d="M9.5 15a1.5 1.5 0 0 1 1.5 1.5v3a1.5 1.5 0 0 1 -3 0v-3a1.5 1.5 0 0 1 1.5 -1.5"/><path d="M19.5 15l3 6"/><path d="M19.5 21l3 -6"/>',
        'filetype-xls' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M5 12v-7a2 2 0 0 1 2 -2h7l5 5v4"/><path d="M4 15l4 6"/><path d="M4 21l4 -6"/><path d="M17 20.25c0 .414 .336 .75 .75 .75h1.25a1 1 0 0 0 1 -1v-1a1 1 0 0 0 -1 -1h-1a1 1 0 0 1 -1 -1v-1a1 1 0 0 1 1 -1h1.25a.75 .75 0 0 1 .75 .75"/><path d="M11 15v6h3"/>',
        'filetype-csv' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M5 12v-7a2 2 0 0 1 2 -2h7l5 5v4"/><path d="M7 16.5a1.5 1.5 0 0 0 -3 0v3a1.5 1.5 0 0 0 3 0"/><path d="M10 20.25c0 .414 .336 .75 .75 .75h1.25a1 1 0 0 0 1 -1v-1a1 1 0 0 0 -1 -1h-1a1 1 0 0 1 -1 -1v-1a1 1 0 0 1 1 -1h1.25a.75 .75 0 0 1 .75 .75"/><path d="M16 15l2 6l2 -6"/>',
        'filetype-ppt' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M5 18h1.5a1.5 1.5 0 0 0 0 -3h-1.5v6"/><path d="M11 18h1.5a1.5 1.5 0 0 0 0 -3h-1.5v6"/><path d="M16.5 15h3"/><path d="M18 15v6"/><path d="M5 12v-7a2 2 0 0 1 2 -2h7l5 5v4"/>',
        'filetype-jpg' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M5 12v-7a2 2 0 0 1 2 -2h7l5 5v4"/><path d="M11 18h1.5a1.5 1.5 0 0 0 0 -3h-1.5v6"/><path d="M20 15h-1a2 2 0 0 0 -2 2v2a2 2 0 0 0 2 2h1v-3"/><path d="M5 15h3v4.5a1.5 1.5 0 0 1 -3 0"/>',
        'filetype-png' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M5 12v-7a2 2 0 0 1 2 -2h7l5 5v4"/><path d="M20 15h-1a2 2 0 0 0 -2 2v2a2 2 0 0 0 2 2h1v-3"/><path d="M5 18h1.5a1.5 1.5 0 0 0 0 -3h-1.5v6"/><path d="M11 21v-6l3 6v-6"/>',
        'filetype-svg' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M5 12v-7a2 2 0 0 1 2 -2h7l5 5v4"/><path d="M4 20.25c0 .414 .336 .75 .75 .75h1.25a1 1 0 0 0 1 -1v-1a1 1 0 0 0 -1 -1h-1a1 1 0 0 1 -1 -1v-1a1 1 0 0 1 1 -1h1.25a.75 .75 0 0 1 .75 .75"/><path d="M10 15l2 6l2 -6"/><path d="M20 15h-1a2 2 0 0 0 -2 2v2a2 2 0 0 0 2 2h1v-3"/>',
        'filetype-image' => '<path d="M15 8h.01"/><path d="M3 6a3 3 0 0 1 3 -3h12a3 3 0 0 1 3 3v12a3 3 0 0 1 -3 3h-12a3 3 0 0 1 -3 -3v-12"/><path d="M3 16l5 -5c.928 -.893 2.072 -.893 3 0l5 5"/><path d="M14 14l1 -1c.928 -.893 2.072 -.893 3 0l3 3"/>',
        'filetype-audio' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M17 21h-10a2 2 0 0 1 -2 -2v-14a2 2 0 0 1 2 -2h7l5 5v11a2 2 0 0 1 -2 2"/><path d="M10 16a1 1 0 1 0 2 0a1 1 0 1 0 -2 0"/><path d="M12 16l0 -5l2 1"/>',
        'filetype-video' => '<path d="M4 6a2 2 0 0 1 2 -2h12a2 2 0 0 1 2 2v12a2 2 0 0 1 -2 2h-12a2 2 0 0 1 -2 -2l0 -12"/><path d="M8 4l0 16"/><path d="M16 4l0 16"/><path d="M4 8l4 0"/><path d="M4 16l4 0"/><path d="M4 12l16 0"/><path d="M16 8l4 0"/><path d="M16 16l4 0"/>',
        'filetype-zip' => '<path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M5 12v-7a2 2 0 0 1 2 -2h7l5 5v4"/><path d="M16 18h1.5a1.5 1.5 0 0 0 0 -3h-1.5v6"/><path d="M12 15v6"/><path d="M5 15h3l-3 6h3"/>',
        'filetype-archive' => '<path d="M3 6a2 2 0 0 1 2 -2h14a2 2 0 0 1 2 2a2 2 0 0 1 -2 2h-14a2 2 0 0 1 -2 -2"/><path d="M5 8v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2 -2v-10"/><path d="M10 12l4 0"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'dots-vertical' => '<circle cx="12" cy="5" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="12" cy="19" r="1.5"/>',
        'alert-circle' => '<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
        'circle-check' => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
        'moon' => '<path d="M20 14.5A8.5 8.5 0 0 1 9.5 4 8.5 8.5 0 1 0 20 14.5z"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
    ];

    private Session $session;
    /** @var array<string, array<string, mixed>> */
    private readonly array $roles;
    private readonly string $defaultRole;
    private readonly PageRepositoryInterface $pageRepository;
    private PageService $pages;
    private TrashService $safety;
    private readonly int $trashRetentionDays;
    private DataService $data;
    private DataSchemaService $dataSchema;
    private MediaService $media;
    private ToolsService $tools;
    private FieldService $fields;
    private LayoutService $layoutService;
    private ManagedConfigService $managedConfig;
    private PageTypeService $pageTypes;
    private ContentTypeService $contentTypes;
    private bool $frontendBar;
    private string $activeSection = '';
    private Translator $translator;
    private string $messagesPath;
    private string $currentLanguage;

    public function __construct(
        private readonly Config $config,
        Alias $alias,
        Cache $cache,
        PageRepositoryInterface $pageRepository,
        PageWriterInterface $pageWriter,
        PagePersistenceInterface $pagePersistence,
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly TwigRenderer $twigRenderer,
        private readonly UrlManager $urlManager,
        private readonly ClockInterface $clock,
    ) {
        $this->pageRepository = $pageRepository;
        $defaultLanguage = $config->getAsString('plugins.admin.language')
            ?: $config->getAsString('language', 'de');
        $defaults = RoleService::defaults();
        $configuredRoles = $config->getAsArray('plugins.admin.roles');
        $this->roles = RoleService::withDefaults($configuredRoles);
        $this->defaultRole = RoleService::defaultRole(
            $this->roles,
            $config->getAsString('plugins.admin.defaultRole') ?: $defaults['defaultRole'],
        );
        $this->messagesPath = $alias->get('@plugin/admin/messages');
        $this->session = new Session(
            $config->getAsArray('plugins.admin.users'),
            $config->getAsInt('plugins.admin.sessionTimeout', 1800),
            $defaultLanguage,
            $this->roles,
            $alias->get('@site/runtime/admin-login-throttle'),
            $config->getAsInt('plugins.admin.loginMaxAttempts', 5),
            $config->getAsInt('plugins.admin.loginLockoutSeconds', 900),
            $config->getAsInt('plugins.admin.loginIpMaxAttempts', 30),
        );
        $this->translator = $this->createTranslator($defaultLanguage);
        $this->currentLanguage = $defaultLanguage;
        $this->safety = new TrashService($alias);
        $this->trashRetentionDays = $config->getAsInt('plugins.admin.trashRetentionDays', 30);
        $backupKeep = $config->getAsInt('plugins.admin.backupKeep', 5);
        $this->pages = new PageService(
            $pageRepository,
            $pageWriter,
            $pagePersistence,
            $this->clock,
            $alias,
            $this->safety,
            $backupKeep,
        );
        $this->data = new DataService(
            $alias,
            $config->getAsString('components.dataRepository.adapter') === 'json' ? 'json' : 'yml',
            $this->safety,
            $backupKeep,
        );
        $this->dataSchema = new DataSchemaService($alias, $this->roles);
        $pluginDefaults = require $alias->get('@plugin/admin/config.php');
        $pluginDefaults = is_array($pluginDefaults) ? $pluginDefaults : [];
        $pluginPageFields = $this->pluginPageFields($config);
        $pluginDefaults['fields'] = $this->mergePageFields(
            is_array($pluginDefaults['fields'] ?? null) ? $pluginDefaults['fields'] : [],
            $pluginPageFields,
        );
        $this->managedConfig = new ManagedConfigService(
            $pluginDefaults,
            [
                'fields' => $this->dataSchema->pageFields(),
                'layouts' => $this->dataSchema->layouts(),
                'types' => $this->dataSchema->pageTypes(),
                'contentTypes' => $this->dataSchema->contentTypes(),
            ],
        );
        $this->layoutService = new LayoutService($alias, $config);
        $this->pageTypes = new PageTypeService();
        $this->contentTypes = new ContentTypeService();
        $this->media = new MediaService(
            $alias,
            $config,
            $this->safety,
            $config->getAsInt('plugins.admin.mediaBackupKeep', 2),
        );
        $this->tools = new ToolsService($cache, $this->data, $alias, $this->config);
        // "show_raw_data" is the name used by the 2.x admin config.
        $showRawData = $config->getAsBool('plugins.admin.showRawData')
            || $config->get('plugins.admin.show_raw_data') === true;
        $this->fields = new FieldService(
            $this->mergePageFields($config->getAsArray('plugins.admin.fields'), $pluginPageFields),
            $config->getAsArray('plugins.admin.layouts'),
            $config->getAsArray('plugins.admin.data'),
            $showRawData,
            $config->getAsArray('plugins.admin.types'),
            $config->getAsArray('plugins.admin.contentTypes'),
        );
        $this->frontendBar = $config->getAsBool('plugins.admin.frontendBar', true);
    }

    /**
     * Page fields declared by enabled plugins as "pageFields" in their config.
     * Later plugins override earlier ones; site config in plugins.admin.fields
     * still overrides every plugin default.
     *
     * @return array<string, array<string, mixed>>
     */
    private function pluginPageFields(Config $config): array
    {
        $fields = [];
        foreach (str_explode_filtered($config->getAsString('enabledPlugins'), ',') as $pluginKey) {
            $declared = $config->getAsArray(sprintf('plugins.%s.pageFields', $pluginKey));
            foreach ($declared as $key => $field) {
                if (is_string($key) && is_array($field)) {
                    $fields[$key] = $field;
                }
            }
        }
        return $fields;
    }

    /**
     * Appends plugin fields without moving configured fields. Existing values
     * win, so site config and admin defaults override plugin declarations.
     *
     * @param array<string, array<string, mixed>> $fields
     * @param array<string, array<string, mixed>> $pluginFields
     * @return array<string, array<string, mixed>>
     */
    private function mergePageFields(array $fields, array $pluginFields): array
    {
        foreach ($pluginFields as $key => $field) {
            $existing = $fields[$key] ?? null;
            $fields[$key] = is_array($existing)
                ? array_replace_recursive($field, $existing)
                : $field;
        }
        return $fields;
    }

    #[\Override]
    public function consoleCommands(): array
    {
        return [
            CreateUserCommand::class,
            ResetPasswordCommand::class,
            ListUsersCommand::class,
            DoctorCommand::class,
        ];
    }

    #[\Override]
    public function routeMiddlewares(): array
    {
        return [['^admin(/|$)', $this->handle(...)]];
    }

    #[\Override]
    public function eventListeners(): array
    {
        return [[LayoutRenderedEvent::class, $this->onLayoutRendered(...)]];
    }

    #[\Override]
    public function twigFunctions(): array
    {
        return [
            new TwigFunction('admin_t', $this->translate(...)),
            new TwigFunction('admin_can', $this->session->can(...)),
            new TwigFunction('admin_icon', $this->icon(...), ['is_safe' => ['html']]),
            new TwigFunction('admin_file_icon', $this->fileIcon(...), ['is_safe' => ['html']]),
            new TwigFunction('admin_media_url', $this->mediaUrl(...)),
            new TwigFunction('admin_media_thumbnail', $this->media->thumbnailUrl(...)),
        ];
    }

    public function translate(string $key, array $params = []): string
    {
        return $this->translator->t('admin', $key, $params);
    }

    private function createTranslator(string $language): Translator
    {
        $translator = new Translator($language);
        $translator->addPath('admin', $this->messagesPath);
        return $translator->init();
    }

    private function applyLanguage(): void
    {
        $language = $this->session->language();
        if ($language === $this->currentLanguage) {
            return;
        }
        $this->translator = $this->createTranslator($language);
        $this->currentLanguage = $language;
    }

    private function translateLabel(string $value): string
    {
        $key = self::LABEL_KEYS[$value] ?? '';
        return $key === '' ? $value : $this->translate($key);
    }

    /** @param array<string, mixed> $fields */
    private function localizeFields(array $fields): array
    {
        foreach ($fields as &$field) {
            if (!is_array($field)) {
                continue;
            }
            foreach (['label', 'placeholder', 'hint'] as $property) {
                if (isset($field[$property]) && is_string($field[$property])) {
                    $field[$property] = $this->translateLabel($field[$property]);
                }
            }
            if (isset($field['group']) && is_string($field['group'])) {
                $field['group'] = $this->translateGroup($field['group']);
            }
            foreach (['items', 'resolvedItems'] as $list) {
                if (!is_array($field[$list] ?? null)) {
                    continue;
                }
                foreach ($field[$list] as &$label) {
                    if (is_string($label)) {
                        $label = $this->translateLabel($label);
                    }
                }
                unset($label);
            }
        }
        unset($field);
        return $fields;
    }

    /** @return array<string, string> */
    private function groupLabels(): array
    {
        return $this->groupLabelsFor(self::FIELD_GROUPS);
    }

    /**
     * @param array<int, string> $groups
     * @return array<string, string>
     */
    private function groupLabelsFor(array $groups): array
    {
        $labels = [];
        foreach ($groups as $group) {
            $labels[$group] = $this->translateGroup($group);
        }
        return $labels;
    }

    private function translateGroup(string $value): string
    {
        $key = self::GROUP_LABEL_KEYS[$value] ?? '';
        return $key === '' ? $this->translateLabel($value) : $this->translate($key);
    }

    private function translateException(Throwable $e): string
    {
        $message = $e->getMessage();
        if (preg_match('/^Invalid value for field "(.+)"\.$/', $message, $matches) === 1) {
            return $this->translate('invalidValue', ['field' => $matches[1]]);
        }
        if (preg_match('/^Invalid YAML value for field "(.+)"\.$/', $message, $matches) === 1) {
            return $this->translate('invalidYamlValue', ['field' => $matches[1]]);
        }
        $key = self::MESSAGE_KEYS[$message] ?? '';
        return $key === '' ? $message : $this->translate($key);
    }

    /** @return array<string, string> */
    private function fieldErrors(Throwable $e): array
    {
        $message = $this->translateException($e);
        $raw = $e->getMessage();
        if (preg_match('/^Invalid (?:YAML )?value for field "(.+)"\.$/', $raw, $matches) === 1) {
            $key = $matches[1];
        } else {
            $key = self::ERROR_FIELD_KEYS[$raw] ?? '';
        }
        if ($key === '') {
            return ['common' => $message];
        }
        return [$key => $message, 'data[' . $key . ']' => $message];
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function schemaErrorKey(array $rows, string $message): string
    {
        $seen = [];
        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                continue;
            }
            $key = trim((string)($row['key'] ?? ''));
            $type = (string)($row['type'] ?? 'text');
            if ($message === 'Invalid field key.' && $key !== '' && preg_match('/^[a-z][a-z0-9_]*$/', $key) !== 1) {
                return "schema[$index][key]";
            }
            if ($message === 'Duplicate field key.' && isset($seen[$key])) {
                return "schema[$index][key]";
            }
            if ($key !== '') {
                $seen[$key] = true;
            }
            if ($message === 'Invalid field type.' && !array_key_exists($type, $this->dataSchema->types())) {
                return "schema[$index][type]";
            }
            if ($message === 'Invalid field options.' && in_array($type, ['dropdownlist', 'radiolist', 'checkboxlist'], true)) {
                return "schema[$index][items]";
            }
            if ($message === 'Invalid matrix fields.' && $type === 'matrix') {
                return "schema[$index][config]";
            }
        }
        return '';
    }

    private function listFilter(ServerRequestInterface $request): string
    {
        $filter = (string)($this->query($request)['filter'] ?? $this->body($request)['filter'] ?? 'all');
        return in_array($filter, ManagedConfigService::FILTERS, true) ? $filter : 'all';
    }

    /** @return array<string, array<string, string>|string> */
    private function overviewContext(string $route, string $filter, string $emptyMessage): array
    {
        return [
            'filter' => $filter,
            'filters' => [
                'all' => $this->translate('filterAll'),
                'site' => $this->translate('filterSite'),
                'overrides' => $this->translate('filterOverrides'),
                'defaults' => $this->translate('filterDefaults'),
            ],
            'filterUrls' => $this->filterUrls($route),
            'indexUrl' => $this->withFilter($this->url($route), $filter),
            'emptyMessage' => $this->translate($filter === 'all' ? $emptyMessage : 'noMatches'),
        ];
    }

    /** @return array<string, string> */
    private function filterUrls(string $route): array
    {
        $url = $this->url($route);
        $urls = [];
        foreach (ManagedConfigService::FILTERS as $filter) {
            $urls[$filter] = $this->withFilter($url, $filter);
        }
        return $urls;
    }

    /** @param array<string, string|int> $params */
    private function actionUrl(string $route, array $params, string $filter): string
    {
        if ($filter !== 'all') {
            $params['filter'] = $filter;
        }
        $url = $this->url($route);
        return $params === [] ? $url : $url . '?' . http_build_query($params);
    }

    private function withFilter(string $url, string $filter): string
    {
        if ($filter === 'all') {
            return $url;
        }
        return $url . (str_contains($url, '?') ? '&' : '?') . 'filter=' . urlencode($filter);
    }

    private function redirectToList(string $route, string $filter): ResponseInterface
    {
        return $this->redirect($route, $filter === 'all' ? [] : ['filter' => $filter]);
    }

    private function mediaIndexRedirect(string $dir): ResponseInterface
    {
        return $this->redirect('media/index', ['dir' => $dir]);
    }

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
    private function managedFormParse(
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
    private function managedSaveRedirect(
        ServerRequestInterface $request,
        string $flashKey,
        string $listRoute,
        string $filter,
        string $editRoute,
        array $editParams,
    ): ResponseInterface {
        $this->session->flash('success', $this->translate($flashKey));
        return $this->saveCloseRequested($request)
            ? $this->redirectToList($listRoute, $filter)
            : $this->redirect($editRoute, $editParams + ($filter === 'all' ? [] : ['filter' => $filter]));
    }

    /** @return array{definition: array<string, mixed>, default: bool, site: bool, override: bool, source: string, status: string}|null */
    private function managedEntry(string $section, string $key): ?array
    {
        return $this->managedConfig->entry($section, $key);
    }

    private function sourceLabel(string $status): string
    {
        return match ($status) {
            'site' => $this->translate('sourceSite'),
            'overridden' => $this->translate('sourceOverridden'),
            default => $this->translate('sourcePlugin'),
        };
    }

    /**
     * @param array<string, string|int> $editParams
     * @return array<string, string>
     */
    private function managedRowActions(
        string $editRoute,
        array $editParams,
        string $deleteRoute,
        array $managed,
        string $filter,
    ): array {
        return [
            'sourceLabel' => $this->sourceLabel($managed['status']),
            'editUrl' => $this->actionUrl($editRoute, $editParams, $filter),
            'deleteUrl' => $this->actionUrl($deleteRoute, [], $filter),
            'actionLabel' => $this->translate($managed['site'] ? 'edit' : 'overwrite'),
            'deleteLabel' => $this->translate($managed['override'] ? 'restoreDefault' : 'delete'),
            'confirmMessage' => $this->translate($managed['override'] ? 'confirmRestoreDefault' : 'confirmDelete'),
        ];
    }

    public function icon(string $name): string
    {
        $path = self::ICON_PATHS[$name] ?? self::ICON_PATHS['pages'];
        return '<svg class="admin-icon" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $path . '</svg>';
    }

    public function fileIcon(string $path): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $icon = match ($extension) {
            'htm', 'html', 'xhtml' => 'filetype-html',
            'xml' => 'filetype-xml',
            'md', 'markdown' => 'filetype-markdown',
            'yaml', 'yml' => 'filetype-yaml',
            'json' => 'filetype-json',
            'pdf' => 'filetype-pdf',
            'txt', 'text', 'log' => 'filetype-text',
            'doc', 'odt', 'rtf' => 'filetype-doc',
            'docx' => 'filetype-docx',
            'csv', 'tsv' => 'filetype-csv',
            'xls', 'xlsx', 'ods' => 'filetype-xls',
            'ppt', 'pptx' => 'filetype-ppt',
            'php' => 'filetype-php',
            'css', 'less', 'scss' => 'filetype-css',
            'sql' => 'filetype-sql',
            'rs' => 'filetype-rs',
            'c', 'cc', 'cpp', 'cs', 'go', 'java', 'js', 'jsx', 'mjs', 'py', 'rb', 'sh', 'ts', 'tsx' => 'filetype-code',
            'jpg', 'jpeg' => 'filetype-jpg',
            'png' => 'filetype-png',
            'svg' => 'filetype-svg',
            'avif', 'bmp', 'gif', 'heic', 'ico', 'tif', 'tiff', 'webp' => 'filetype-image',
            'aac', 'flac', 'm4a', 'mp3', 'oga', 'ogg', 'opus', 'wav' => 'filetype-audio',
            'avi', 'm4v', 'mkv', 'mov', 'mp4', 'ogv', 'webm' => 'filetype-video',
            'zip' => 'filetype-zip',
            '7z', 'bz2', 'gz', 'rar', 'tar', 'tgz', 'xz' => 'filetype-archive',
            default => 'filetype-unknown',
        };
        return $this->icon($icon);
    }

    public function mediaUrl(string $path): string
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');
        if ($path === '' || preg_match('~^([a-z][a-z0-9+.-]*:|//)~i', $path) === 1) {
            return '';
        }
        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                continue;
            }
            $segments[] = rawurlencode($segment);
        }
        $route = trim(str_route_from_url(
            $this->config->getAsString('urls.media'),
            $this->config->getAsString('urls.web'),
        ), '/');
        if ($segments === [] || $route === '') {
            return '';
        }
        return $this->urlManager->createUrl($route . '/' . implode('/', $segments));
    }

    public function handle(ServerRequestInterface $request, RequestHandlerInterface $next): ResponseInterface
    {
        $this->session->start();
        $this->applyLanguage();
        $segments = explode('/', trim($this->urlManager->parseRequest()[0], '/'));
        array_shift($segments); // "admin"
        $action = $segments[0] ?? '';

        if ($action === 'language') {
            return $this->changeLanguage($request);
        }
        if ($action === 'login') {
            return $this->login($request);
        }
        if (!$this->session->isLoggedIn()) {
            return $request->getMethod() === 'GET'
                ? $this->redirect('login')
                : $this->error($this->translate('unauthorized'), 401);
        }
        if ($action === 'logout') {
            return $this->logout($request);
        }
        $permission = RoleService::ROUTE_PERMISSIONS[$action][$segments[1] ?? 'index'] ?? null;
        if ($permission !== null && !$this->session->can($permission)) {
            return $this->error($this->translate('accessDenied'), 403);
        }

        $this->activeSection = $action;

        return match ($action) {
            '', 'index' => $this->dashboard(),
            'password' => $this->passwordAction($request),
            'pages' => $this->pagesAction($request, $segments[1] ?? 'index'),
            'fields' => $this->fieldsAction($request, $segments[1] ?? 'index'),
            'layouts' => $this->layoutsAction($request, $segments[1] ?? 'index'),
            'types' => $this->typesAction($request, $segments[1] ?? 'index'),
            'contenttypes' => $this->contentTypesAction($request, $segments[1] ?? 'index'),
            'users' => $this->usersAction($request, $segments[1] ?? 'index'),
            'data' => $this->dataAction($request, $segments[1] ?? 'index'),
            'media' => $this->mediaAction($request, $segments[1] ?? 'index'),
            'tools' => $this->toolsAction($request, $segments[1] ?? 'index'),
            'trash' => $this->trashAction($request, $segments[1] ?? 'index'),
            default => $this->error($this->translate('notFound'), 404),
        };
    }

    private function changeLanguage(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        if (!$this->session->setLanguage((string)($this->body($request)['language'] ?? ''))) {
            return $this->error($this->translate('unsupportedLanguage'), 400);
        }
        $this->applyLanguage();
        $this->session->flash('success', $this->translate('languageChanged'));
        return $this->redirect($this->session->isLoggedIn() ? 'index' : 'login');
    }

    private function login(ServerRequestInterface $request): ResponseInterface
    {
        if ($this->session->isLoggedIn()) {
            return $this->redirect('index');
        }
        if ($request->getMethod() === 'GET') {
            return $this->render('login.twig', []);
        }
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $body = $this->body($request);
        $username = (string)($body['username'] ?? '');
        if ($this->session->login($username, (string)($body['password'] ?? ''))) {
            $this->applyLanguage();
            $this->session->flash('success', $this->translate('loginSuccess'));
            return $this->redirect('index');
        }
        // The lockout message is shown for locked user names or IPs only;
        // because unknown user names are throttled too, it reveals nothing
        // about whether the account exists. Post/Redirect/Get: flashing the
        // error and redirecting to the plain GET form keeps a browser
        // refresh (Ctrl+R) from resubmitting the POST (and counting it as
        // another failed attempt).
        $messageKey = $this->session->isLoginLocked($username) || $this->session->isIpLocked()
            ? 'loginLocked'
            : 'loginFailed';
        $this->session->flash('danger', $this->translate($messageKey));
        return $this->redirect('login');
    }

    private function logout(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $this->session->logout();
        $this->session->flash('success', $this->translate('logoutSuccess'));
        return $this->redirect('login');
    }

    private function fieldsAction(ServerRequestInterface $request, string $action): ResponseInterface
    {
        return match ($action) {
            'index' => $this->pageFieldsIndex($request),
            'new' => $this->pageFieldForm($request, ''),
            'edit' => $this->pageFieldForm($request, $this->pageFieldKey($request)),
            'delete' => $this->pageFieldDelete($request),
            default => $this->error($this->translate('notFound'), 404),
        };
    }

    private function pageFieldsIndex(ServerRequestInterface $request): ResponseInterface
    {
        $filter = $this->listFilter($request);
        $fields = [];
        foreach ($this->managedConfig->entries('fields', $filter) as $key => $managed) {
            $row = $this->pageFieldRow($key, $managed['definition']);
            $row['managed'] = $managed;
            $row = array_replace($row, $this->managedRowActions(
                'fields/edit',
                ['key' => $key],
                'fields/delete',
                $managed,
                $filter,
            ));
            $fields[] = $row;
        }
        return $this->render('fields/index.twig', array_replace([
            'fields' => $fields,
        ], $this->overviewContext('fields/index', $filter, 'noPageFields')));
    }

    /**
     * @param array<string, mixed> $field
     * @return array<string, string>
     */
    private function pageFieldRow(string $key, array $field): array
    {
        return [
            'key' => $key,
            'label' => (string)($field['label'] ?? ''),
            'type' => (string)($field['type'] ?? 'text'),
            'group' => (string)($field['group'] ?? ''),
            'placeholder' => (string)($field['placeholder'] ?? ''),
            'hint' => (string)($field['hint'] ?? ''),
        ];
    }

    /**
     * @param array<string, string> $map
     * @return array<string, string>
     */
    private function translateMap(array $map): array
    {
        $translated = [];
        foreach ($map as $key => $label) {
            $translated[$key] = $this->translateLabel($label);
        }
        return $translated;
    }

    /**
     * @param array<string, string> $row
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    private function pageFieldFormContext(
        array $row,
        array $errors,
        string $action,
        string $heading,
        bool $editing,
        string $filter = 'all',
        ?array $managed = null,
    ): array {
        return [
            'row' => $row,
            'errors' => $errors,
            'formAction' => $action,
            'heading' => $heading,
            'editing' => $editing,
            'filter' => $filter,
            'managed' => $managed,
            'indexUrl' => $this->withFilter($this->url('fields/index'), $filter),
            'types' => $this->translateMap(FieldService::PAGE_TYPES),
            'groups' => $this->groupLabelsFor(FieldService::PAGE_GROUPS),
        ];
    }

    private function pageFieldKey(ServerRequestInterface $request): string
    {
        return trim((string)($this->query($request)['key'] ?? $this->body($request)['key'] ?? ''));
    }

    private function pageFieldForm(ServerRequestInterface $request, string $key): ResponseInterface
    {
        $filter = $this->listFilter($request);
        $editing = $key !== '';
        $managed = $editing ? $this->managedEntry('fields', $key) : null;
        if ($editing && $managed === null) {
            return $this->error($this->translate('fieldNotFound'), 404);
        }
        $action = $this->actionUrl(
            $editing ? 'fields/edit' : 'fields/new',
            $editing ? ['key' => $key] : [],
            $filter,
        );
        $heading = $this->translate($editing
            ? ($managed['site'] ? 'editField' : 'overwriteField')
            : 'addField');
        if ($request->getMethod() === 'GET') {
            return $this->render('fields/form.twig', $this->pageFieldFormContext(
                $this->pageFieldRow($key, $editing ? $managed['definition'] : []),
                [],
                $action,
                $heading,
                $editing,
                $filter,
                $managed,
            ));
        }
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $body = $this->body($request);
        try {
            [$postedKey, $field] = $this->managedFormParse(
                $body,
                $editing,
                $key,
                fn(array $b): array => $this->fields->pageField($b),
                'fields',
                'Invalid field key.',
                'Duplicate field key.',
            );
            if ($managed !== null && $managed['site']) {
                if (!$this->dataSchema->updatePageField($key, $field)) {
                    throw new RuntimeException('Site config section not found.');
                }
            } else {
                $this->dataSchema->savePageField($postedKey, $field);
            }
        } catch (Throwable $e) {
            return $this->render('fields/form.twig', $this->pageFieldFormContext(
                $this->pageFieldRow($editing ? $key : (string)($body['key'] ?? ''), $body),
                $this->pageFieldErrors($e),
                $action,
                $heading,
                $editing,
                $filter,
                $managed,
            ), 400);
        }
        return $this->managedSaveRedirect(
            $request,
            'fieldSaved',
            'fields/index',
            $filter,
            'fields/edit',
            ['key' => $postedKey],
        );
    }

    /** @return array<string, string> */
    private function pageFieldErrors(Throwable $e): array
    {
        $key = match ($e->getMessage()) {
            'Invalid field key.', 'Duplicate field key.' => 'key',
            'Invalid field type.' => 'type',
            'Invalid field group.' => 'group',
            default => 'common',
        };
        return [$key => $this->translateException($e)];
    }

    private function pageFieldDelete(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $key = trim((string)($this->body($request)['key'] ?? ''));
        $filter = $this->listFilter($request);
        $managed = $this->managedEntry('fields', $key);
        if ($managed === null) {
            return $this->error($this->translate('fieldNotFound'), 404);
        }
        if (!$managed['site']) {
            return $this->error($this->translate('fieldCannotDelete'), 400);
        }
        if (!$this->dataSchema->removePageField($key)) {
            return $this->error($this->translate('fieldNotFound'), 404);
        }
        $this->session->flash('success', $this->translate(
            $managed['override'] ? 'fieldDefaultRestored' : 'fieldDeleted',
        ));
        return $this->redirectToList('fields/index', $filter);
    }

    private function layoutsAction(ServerRequestInterface $request, string $action): ResponseInterface
    {
        return match ($action) {
            'index' => $this->layoutsIndex($request),
            'new' => $this->layoutForm($request, ''),
            'edit' => $this->layoutForm($request, $this->layoutFile($request)),
            'delete' => $this->layoutDelete($request),
            default => $this->error($this->translate('notFound'), 404),
        };
    }

    private function layoutsIndex(ServerRequestInterface $request): ResponseInterface
    {
        $filter = $this->listFilter($request);
        $layouts = [];
        foreach ($this->managedConfig->entries('layouts', $filter) as $file => $managed) {
            $layouts[] = array_replace([
                'file' => (string)$file,
                'name' => pathinfo((string)$file, PATHINFO_FILENAME),
                'segments' => $this->layoutSegments($managed['definition']),
                'exists' => $this->layoutService->exists((string)$file),
                'managed' => $managed,
            ], $this->managedRowActions(
                'layouts/edit',
                ['file' => $file],
                'layouts/delete',
                $managed,
                $filter,
            ));
        }
        return $this->render('layouts/index.twig', array_replace([
            'layouts' => $layouts,
        ], $this->overviewContext('layouts/index', $filter, 'noLayouts')));
    }

    private function layoutFile(ServerRequestInterface $request): string
    {
        return trim((string)($this->query($request)['file'] ?? $this->body($request)['file'] ?? ''));
    }

    /**
     * @param array<int, array{key: string, label: string}> $segments
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    private function layoutFormContext(
        string $file,
        array $segments,
        array $errors,
        string $action,
        string $heading,
        bool $editing,
        string $filter = 'all',
        ?array $managed = null,
    ): array {
        return [
            'file' => $file,
            'layoutName' => $file !== '' ? pathinfo($file, PATHINFO_FILENAME) : '',
            'segments' => $segments,
            'errors' => $errors,
            'formAction' => $action,
            'heading' => $heading,
            'editing' => $editing,
            'filter' => $filter,
            'managed' => $managed,
            'indexUrl' => $this->withFilter($this->url('layouts/index'), $filter),
        ];
    }

    private function layoutForm(ServerRequestInterface $request, string $file): ResponseInterface
    {
        $filter = $this->listFilter($request);
        $editing = $file !== '';
        $managed = $editing ? $this->managedEntry('layouts', $file) : null;
        if ($editing && $managed === null) {
            return $this->error($this->translate('layoutNotFound'), 404);
        }
        $action = $this->actionUrl(
            $editing ? 'layouts/edit' : 'layouts/new',
            $editing ? ['file' => $file] : [],
            $filter,
        );
        $heading = $this->translate($editing
            ? ($managed['site'] ? 'editLayout' : 'overwriteLayout')
            : 'addLayout');
        if ($request->getMethod() === 'GET') {
            $segments = $editing
                ? $this->layoutSegments($managed['definition'])
                : [['key' => '', 'label' => $this->translateLabel('Content')]];
            return $this->render('layouts/form.twig', $this->layoutFormContext(
                $file,
                $segments,
                [],
                $action,
                $heading,
                $editing,
                $filter,
                $managed,
            ));
        }
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $body = $this->body($request);
        try {
            [$postedFile, $layout] = $this->managedFormParse(
                $body,
                $editing,
                $file,
                fn(array $b): array => $this->layoutService->layout($b),
                'layouts',
                'Invalid layout file name.',
                'Layout already exists.',
            );
            if ($managed !== null && $managed['site']) {
                if (!$this->dataSchema->updateLayout($file, $layout)) {
                    throw new RuntimeException('Site config section not found.');
                }
            } else {
                $this->dataSchema->saveLayout($postedFile, $layout);
            }
        } catch (Throwable $e) {
            return $this->render('layouts/form.twig', $this->layoutFormContext(
                $editing ? $file : (string)($body['file'] ?? ''),
                $this->postedSegmentRows($body),
                $this->layoutErrors($e),
                $action,
                $heading,
                $editing,
                $filter,
                $managed,
            ), 400);
        }
        return $this->managedSaveRedirect(
            $request,
            'layoutSaved',
            'layouts/index',
            $filter,
            'layouts/edit',
            ['file' => $postedFile],
        );
    }

    /** @param array<string, mixed> $body */
    private function postedSegmentRows(array $body): array
    {
        $posted = is_array($body['segments'] ?? null) ? array_values($body['segments']) : [];
        $rows = [];
        foreach ($posted as $row) {
            if (is_array($row)) {
                $rows[] = [
                    'key' => (string)($row['key'] ?? ''),
                    'label' => (string)($row['label'] ?? ''),
                ];
            }
        }
        return $rows === [] ? [['key' => '', 'label' => '']] : $rows;
    }

    /**
     * @param array<string, mixed> $layout
     * @return array<int, array{key: string, label: string}>
     */
    private function layoutSegments(array $layout): array
    {
        $segments = $layout['segments'] ?? [];
        $rows = [];
        foreach (is_array($segments) ? $segments : [] as $key => $label) {
            $rows[] = [
                'key' => (string)$key,
                'label' => $this->translateLabel(is_scalar($label) ? (string)$label : (string)$key),
            ];
        }
        return $rows === [] ? [['key' => '', 'label' => $this->translateLabel('Content')]] : $rows;
    }

    /** @return array<string, string> */
    private function layoutErrors(Throwable $e): array
    {
        $key = match ($e->getMessage()) {
            'Invalid layout file name.', 'Layout file not found.', 'Layout already exists.' => 'file',
            'Invalid layout segment.' => 'segments',
            default => 'common',
        };
        return [$key => $this->translateException($e)];
    }

    private function layoutDelete(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $file = $this->layoutFile($request);
        $filter = $this->listFilter($request);
        $managed = $this->managedEntry('layouts', $file);
        if ($managed === null) {
            return $this->error($this->translate('layoutNotFound'), 404);
        }
        if (!$managed['site']) {
            return $this->error($this->translate('layoutCannotDelete'), 400);
        }
        if (!$this->dataSchema->removeLayout($file)) {
            return $this->error($this->translate('layoutNotFound'), 404);
        }
        $this->session->flash('success', $this->translate(
            $managed['override'] ? 'layoutDefaultRestored' : 'layoutDeleted',
        ));
        return $this->redirectToList('layouts/index', $filter);
    }

    private function typesAction(ServerRequestInterface $request, string $action): ResponseInterface
    {
        return match ($action) {
            'index' => $this->typesIndex($request),
            'new' => $this->typeForm($request, ''),
            'edit' => $this->typeForm($request, $this->typeValue($request)),
            'delete' => $this->typeDelete($request),
            default => $this->error($this->translate('notFound'), 404),
        };
    }

    private function typesIndex(ServerRequestInterface $request): ResponseInterface
    {
        $filter = $this->listFilter($request);
        $types = [];
        foreach ($this->managedConfig->entries('types', $filter) as $value => $managed) {
            $types[] = array_replace([
                'value' => (string)$value,
                'label' => $this->typeLabel($value, $managed['definition']),
                'managed' => $managed,
            ], $this->managedRowActions(
                'types/edit',
                ['value' => $value],
                'types/delete',
                $managed,
                $filter,
            ));
        }
        return $this->render('types/index.twig', array_replace([
            'types' => $types,
        ], $this->overviewContext('types/index', $filter, 'noTypes')));
    }

    private function typeValue(ServerRequestInterface $request): string
    {
        return trim((string)($this->query($request)['value'] ?? $this->body($request)['value'] ?? ''));
    }

    /** @param array<string, mixed> $definition */
    private function typeLabel(string $value, array $definition): string
    {
        $label = $definition['label'] ?? $value;
        return $this->translateLabel(is_scalar($label) ? (string)$label : $value);
    }

    /**
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    private function typeFormContext(
        string $value,
        string $label,
        array $errors,
        string $action,
        string $heading,
        bool $editing,
        string $filter = 'all',
        ?array $managed = null,
    ): array {
        return [
            'value' => $value,
            'label' => $label,
            'errors' => $errors,
            'formAction' => $action,
            'heading' => $heading,
            'editing' => $editing,
            'filter' => $filter,
            'managed' => $managed,
            'indexUrl' => $this->withFilter($this->url('types/index'), $filter),
        ];
    }

    private function typeForm(ServerRequestInterface $request, string $value): ResponseInterface
    {
        $filter = $this->listFilter($request);
        $editing = $value !== '';
        $managed = $editing ? $this->managedEntry('types', $value) : null;
        if ($editing && $managed === null) {
            return $this->error($this->translate('typeNotFound'), 404);
        }
        $action = $this->actionUrl(
            $editing ? 'types/edit' : 'types/new',
            $editing ? ['value' => $value] : [],
            $filter,
        );
        $heading = $this->translate($editing
            ? ($managed['site'] ? 'editType' : 'overwriteType')
            : 'addType');
        if ($request->getMethod() === 'GET') {
            $label = $editing ? $this->typeLabel($value, $managed['definition']) : '';
            return $this->render('types/form.twig', $this->typeFormContext(
                $value,
                $label,
                [],
                $action,
                $heading,
                $editing,
                $filter,
                $managed,
            ));
        }
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $body = $this->body($request);
        try {
            [$postedValue, $type] = $this->managedFormParse(
                $body,
                $editing,
                $value,
                fn(array $b): array => $this->pageTypes->type($b),
                'types',
                'Invalid page type.',
                'Page type already exists.',
            );
            if ($managed !== null && $managed['site']) {
                if (!$this->dataSchema->updatePageType($value, $type)) {
                    throw new RuntimeException('Site config section not found.');
                }
            } else {
                $this->dataSchema->savePageType($postedValue, $type);
            }
        } catch (Throwable $e) {
            return $this->render('types/form.twig', $this->typeFormContext(
                $editing ? $value : (string)($body['value'] ?? ''),
                (string)($body['label'] ?? ''),
                $this->typeErrors($e),
                $action,
                $heading,
                $editing,
                $filter,
                $managed,
            ), 400);
        }
        return $this->managedSaveRedirect(
            $request,
            'typeSaved',
            'types/index',
            $filter,
            'types/edit',
            ['value' => $postedValue],
        );
    }

    /** @return array<string, string> */
    private function typeErrors(Throwable $e): array
    {
        $key = match ($e->getMessage()) {
            'Invalid page type.', 'Page type already exists.' => 'value',
            default => 'common',
        };
        return [$key => $this->translateException($e)];
    }

    private function typeDelete(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $value = $this->typeValue($request);
        $filter = $this->listFilter($request);
        $managed = $this->managedEntry('types', $value);
        if ($managed === null) {
            return $this->error($this->translate('typeNotFound'), 404);
        }
        if (!$managed['site']) {
            return $this->error($this->translate('typeCannotDelete'), 400);
        }
        if (!$this->dataSchema->removePageType($value)) {
            return $this->error($this->translate('typeNotFound'), 404);
        }
        $this->session->flash('success', $this->translate(
            $managed['override'] ? 'typeDefaultRestored' : 'typeDeleted',
        ));
        return $this->redirectToList('types/index', $filter);
    }

    private function contentTypesAction(ServerRequestInterface $request, string $action): ResponseInterface
    {
        return match ($action) {
            'index' => $this->contentTypesIndex($request),
            'new' => $this->contentTypeForm($request, ''),
            'edit' => $this->contentTypeForm($request, $this->contentTypeValue($request)),
            'delete' => $this->contentTypeDelete($request),
            default => $this->error($this->translate('notFound'), 404),
        };
    }

    private function contentTypesIndex(ServerRequestInterface $request): ResponseInterface
    {
        $filter = $this->listFilter($request);
        $contentTypes = [];
        foreach ($this->managedConfig->entries('contentTypes', $filter) as $value => $managed) {
            $contentTypes[] = array_replace([
                'value' => (string)$value,
                'label' => $this->typeLabel($value, $managed['definition']),
                'managed' => $managed,
            ], $this->managedRowActions(
                'contenttypes/edit',
                ['value' => $value],
                'contenttypes/delete',
                $managed,
                $filter,
            ));
        }
        return $this->render('content-types/index.twig', array_replace([
            'contentTypes' => $contentTypes,
        ], $this->overviewContext('contenttypes/index', $filter, 'noContentTypes')));
    }

    private function contentTypeValue(ServerRequestInterface $request): string
    {
        return trim((string)($this->query($request)['value'] ?? $this->body($request)['value'] ?? ''));
    }

    /**
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    private function contentTypeFormContext(
        string $value,
        string $label,
        array $errors,
        string $action,
        string $heading,
        bool $editing,
        string $filter = 'all',
        ?array $managed = null,
    ): array {
        return [
            'value' => $value,
            'label' => $label,
            'errors' => $errors,
            'formAction' => $action,
            'heading' => $heading,
            'editing' => $editing,
            'filter' => $filter,
            'managed' => $managed,
            'indexUrl' => $this->withFilter($this->url('contenttypes/index'), $filter),
        ];
    }

    private function contentTypeForm(ServerRequestInterface $request, string $value): ResponseInterface
    {
        $filter = $this->listFilter($request);
        $editing = $value !== '';
        $managed = $editing ? $this->managedEntry('contentTypes', $value) : null;
        if ($editing && $managed === null) {
            return $this->error($this->translate('contentTypeNotFound'), 404);
        }
        $action = $this->actionUrl(
            $editing ? 'contenttypes/edit' : 'contenttypes/new',
            $editing ? ['value' => $value] : [],
            $filter,
        );
        $heading = $this->translate($editing
            ? ($managed['site'] ? 'editContentType' : 'overwriteContentType')
            : 'addContentType');
        if ($request->getMethod() === 'GET') {
            $label = $editing ? $this->typeLabel($value, $managed['definition']) : '';
            return $this->render('content-types/form.twig', $this->contentTypeFormContext(
                $value,
                $label,
                [],
                $action,
                $heading,
                $editing,
                $filter,
                $managed,
            ));
        }
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $body = $this->body($request);
        try {
            [$postedValue, $contentType] = $this->managedFormParse(
                $body,
                $editing,
                $value,
                fn(array $b): array => $this->contentTypes->type($b),
                'contentTypes',
                'Invalid content type.',
                'Content type already exists.',
            );
            if ($managed !== null && $managed['site']) {
                if (!$this->dataSchema->updateContentType($value, $contentType)) {
                    throw new RuntimeException('Site config section not found.');
                }
            } else {
                $this->dataSchema->saveContentType($postedValue, $contentType);
            }
        } catch (Throwable $e) {
            return $this->render('content-types/form.twig', $this->contentTypeFormContext(
                $editing ? $value : (string)($body['value'] ?? ''),
                (string)($body['label'] ?? ''),
                $this->contentTypeErrors($e),
                $action,
                $heading,
                $editing,
                $filter,
                $managed,
            ), 400);
        }
        return $this->managedSaveRedirect(
            $request,
            'contentTypeSaved',
            'contenttypes/index',
            $filter,
            'contenttypes/edit',
            ['value' => $postedValue],
        );
    }

    /** @return array<string, string> */
    private function contentTypeErrors(Throwable $e): array
    {
        $key = match ($e->getMessage()) {
            'Invalid content type.', 'Content type already exists.' => 'value',
            default => 'common',
        };
        return [$key => $this->translateException($e)];
    }

    private function contentTypeDelete(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $value = $this->contentTypeValue($request);
        $filter = $this->listFilter($request);
        $managed = $this->managedEntry('contentTypes', $value);
        if ($managed === null) {
            return $this->error($this->translate('contentTypeNotFound'), 404);
        }
        if (!$managed['site']) {
            return $this->error($this->translate('contentTypeCannotDelete'), 400);
        }
        if (!$this->dataSchema->removeContentType($value)) {
            return $this->error($this->translate('contentTypeNotFound'), 404);
        }
        $this->session->flash('success', $this->translate(
            $managed['override'] ? 'contentTypeDefaultRestored' : 'contentTypeDeleted',
        ));
        return $this->redirectToList('contenttypes/index', $filter);
    }

    private function usersAction(ServerRequestInterface $request, string $action): ResponseInterface
    {
        return match ($action) {
            'index' => $this->usersIndex(),
            'new' => $this->userForm($request, ''),
            'edit' => $this->userForm($request, $this->userFromRequest($request)),
            'delete' => $this->userDelete($request),
            default => $this->error($this->translate('notFound'), 404),
        };
    }

    private function usersIndex(): ResponseInterface
    {
        $users = [];
        foreach ($this->dataSchema->users() as $username => $user) {
            $users[] = [
                'user' => (string)$username,
                'role' => $user['role'],
                'language' => $user['language'],
                'firstName' => $user['firstName'],
                'lastName' => $user['lastName'],
                'displayName' => trim($user['firstName'] . ' ' . $user['lastName']),
                'initials' => $this->userInitials($user, (string)$username),
                'avatar' => $this->userAvatarUrl($user['avatar']),
            ];
        }
        return $this->render('users/index.twig', [
            'users' => $users,
            'languages' => Languages::all(),
            'roleLabels' => $this->roleOptions(),
            'currentUser' => $this->session->user(),
        ]);
    }

    /** @param array{password: string, language: string, firstName: string, lastName: string, avatar: string, role: string} $user */
    private function userInitials(array $user, string $username): string
    {
        $initials = '';
        if ($user['firstName'] !== '') {
            $initials .= $user['firstName'][0];
        }
        if ($user['lastName'] !== '') {
            $initials .= $user['lastName'][0];
        }
        if ($initials === '') {
            $clean = preg_replace('~[^A-Za-z0-9]~', '', $username) ?? '';
            $initials = substr($clean, 0, 2);
        }
        return strtoupper($initials);
    }

    private function userAvatarUrl(string $avatar): string
    {
        if ($avatar === '') {
            return '';
        }
        if (preg_match('~^https?://~i', $avatar) === 1) {
            return $avatar;
        }
        return $this->mediaUrl($avatar);
    }

    private function userFromRequest(ServerRequestInterface $request): string
    {
        return trim((string)($this->query($request)['user'] ?? $this->body($request)['user'] ?? ''));
    }

    /**
     * @param array<string, string> $row
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    private function userFormContext(array $row, array $errors, string $action, string $heading, bool $editing): array
    {
        return [
            'row' => $row,
            'errors' => $errors,
            'formAction' => $action,
            'heading' => $heading,
            'editing' => $editing,
            'languages' => Languages::all(),
            'roles' => $this->roleOptions(),
        ];
    }

    /** @return array<string, string> */
    private function roleOptions(): array
    {
        $options = [];
        foreach ($this->roles as $role => $definition) {
            $labelKey = (string)($definition['labelKey'] ?? '');
            $options[$role] = $labelKey !== ''
                ? $this->translate($labelKey)
                : RoleService::label($role, $definition);
        }
        return $options;
    }

    /** @param array<string, array{role: string}> $users */
    private function userManagerCount(array $users): int
    {
        return count(array_filter(
            $users,
            fn(array $user): bool => RoleService::can($this->roles, $user['role'], 'users.update'),
        ));
    }

    /** @param array{password: string, language: string, firstName: string, lastName: string, avatar: string, role: string} $user */
    private function userFormRow(string $username, array $user): array
    {
        return [
            'user' => $username,
            'role' => $user['role'],
            'firstName' => $user['firstName'],
            'lastName' => $user['lastName'],
            'avatar' => $user['avatar'],
            'language' => $user['language'],
        ];
    }

    /**
     * Authorization and identity guards for the user form, in check
     * order: role changes, last-admin protection, name identity and
     * duplicates. Throws with the messages the form error mapping
     * expects.
     *
     * @param array<string, array{password: string, language: string, firstName: string, lastName: string, avatar: string, role: string}> $users
     * @param array{password: string, language: string, firstName: string, lastName: string, avatar: string, role: string} $user
     */
    private function assertUserFormGuards(bool $editing, string $username, array $users, array $user, string $postedUser): void
    {
        if (
            $editing
            && $user['role'] !== ($users[$username]['role'] ?? '')
            && ($username === $this->session->user() || !$this->session->can('*'))
        ) {
            throw new InvalidArgumentException('Invalid role.');
        }
        if (
            !$editing
            && $user['role'] !== $this->defaultRole
            && !$this->session->can('*')
        ) {
            throw new InvalidArgumentException('Invalid role.');
        }
        if (
            $editing
            && RoleService::can($this->roles, $users[$username]['role'], 'users.update')
            && !RoleService::can($this->roles, $user['role'], 'users.update')
            && $this->userManagerCount($users) <= 1
        ) {
            throw new InvalidArgumentException('Cannot remove last admin.');
        }
        if ($editing && $postedUser !== $username) {
            throw new InvalidArgumentException('Invalid user name.');
        }
        if (!$editing && array_key_exists($postedUser, $users)) {
            throw new InvalidArgumentException('User already exists.');
        }
    }

    private function userForm(ServerRequestInterface $request, string $username): ResponseInterface
    {
        $editing = $username !== '';
        $users = $this->dataSchema->users();
        if ($editing && !isset($users[$username])) {
            return $this->error($this->translate('userNotFound'), 404);
        }
        $action = $this->url($editing ? 'users/edit' : 'users/new');
        if ($editing) {
            $action .= '?user=' . urlencode($username);
        }
        $heading = $this->translate($editing ? 'editUser' : 'addUser');
        if ($request->getMethod() === 'GET') {
            return $this->render('users/form.twig', $this->userFormContext(
                $editing
                    ? $this->userFormRow($username, $users[$username])
                    : [
                        'user' => '',
                        'role' => $this->defaultRole,
                        'firstName' => '',
                        'lastName' => '',
                        'avatar' => '',
                        'language' => $this->session->language(),
                    ],
                [],
                $action,
                $heading,
                $editing,
            ));
        }
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $body = $this->body($request);
        try {
            [$postedUser, $user] = UserService::fromForm(
                $body,
                $editing ? $users[$username]['password'] : '',
                $this->roles,
                $this->defaultRole,
            );
            $this->assertUserFormGuards($editing, $username, $users, $user, $postedUser);
            if ($editing && !$this->dataSchema->updateUser($username, $user)) {
                throw new RuntimeException('Site config section not found.');
            }
            if (!$editing) {
                $this->dataSchema->saveUser($postedUser, $user);
            }
        } catch (Throwable $e) {
            return $this->render('users/form.twig', $this->userFormContext(
                [
                    'user' => (string)($body['user'] ?? ''),
                    'role' => (string)($body['role'] ?? ''),
                    'firstName' => (string)($body['firstName'] ?? ''),
                    'lastName' => (string)($body['lastName'] ?? ''),
                    'avatar' => (string)($body['avatar'] ?? ''),
                    'language' => (string)($body['language'] ?? ''),
                ],
                $this->userErrors($e),
                $action,
                $heading,
                $editing,
            ), 400);
        }
        $this->session->flash('success', $this->translate('userSaved'));
        return $this->saveCloseRequested($request)
            ? $this->redirect('users/index')
            : $this->redirect('users/edit', ['user' => $postedUser]);
    }

    /** @return array<string, string> */
    private function userErrors(Throwable $e): array
    {
        $key = match ($e->getMessage()) {
            'Invalid user name.', 'User already exists.' => 'user',
            'Invalid role.', 'Cannot remove last admin.' => 'role',
            'Unsupported language.' => 'language',
            'Invalid avatar.' => 'avatar',
            'The new password must not be empty.' => 'password',
            'The new passwords do not match.' => 'confirmPassword',
            default => 'common',
        };
        return [$key => $this->translateException($e)];
    }

    private function userDelete(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $username = trim((string)($this->body($request)['user'] ?? ''));
        $users = $this->dataSchema->users();
        if ($username === '' || !isset($users[$username])) {
            return $this->error($this->translate('userNotFound'), 404);
        }
        if ($username === $this->session->user()) {
            return $this->error($this->translate('cannotDeleteOwnUser'), 400);
        }
        if (count($users) <= 1) {
            return $this->error($this->translate('cannotDeleteLastUser'), 400);
        }
        if (
            RoleService::can($this->roles, $users[$username]['role'], 'users.update')
            && $this->userManagerCount($users) <= 1
        ) {
            return $this->error($this->translate('lastAdmin'), 400);
        }
        if (!$this->dataSchema->removeUser($username)) {
            return $this->error($this->translate('userNotFound'), 404);
        }
        $this->session->flash('success', $this->translate('userDeleted'));
        return $this->redirect('users/index');
    }

    private function passwordAction(ServerRequestInterface $request): ResponseInterface
    {
        $username = $this->session->user();
        $profile = $this->session->profile();
        $row = [
            'user' => $username,
            'role' => $profile['role'],
            'language' => $this->session->language(),
            'firstName' => $profile['firstName'],
            'lastName' => $profile['lastName'],
            'avatar' => $profile['avatar'],
        ];
        if ($request->getMethod() === 'GET') {
            return $this->render('password.twig', $this->profileContext([], $row));
        }
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $body = $this->body($request);
        $current = (string)($body['currentPassword'] ?? '');
        $new = (string)($body['newPassword'] ?? '');
        $confirm = (string)($body['confirmPassword'] ?? '');
        $row['firstName'] = trim((string)($body['firstName'] ?? ''));
        $row['lastName'] = trim((string)($body['lastName'] ?? ''));
        $row['avatar'] = trim((string)($body['avatar'] ?? ''));
        $row['language'] = trim((string)($body['language'] ?? ''));
        $errors = [];
        if (!$this->session->verifyPassword($current)) {
            $errors['currentPassword'] = $this->translate('currentPasswordInvalid');
        }
        if ($new !== '' && $confirm !== $new) {
            $errors['confirmPassword'] = $this->translate('passwordMismatch');
        }
        if (!Languages::isSupported($row['language'])) {
            $errors['language'] = $this->translate('unsupportedLanguage');
        }
        try {
            $row['avatar'] = UserService::validateAvatar($row['avatar']);
        } catch (Throwable $e) {
            $errors['avatar'] = $this->fieldErrors($e)['avatar'] ?? $this->translateException($e);
        }
        if ($errors !== []) {
            return $this->render('password.twig', $this->profileContext($errors, $row), 400);
        }
        $user = [
            'password' => $new !== '' ? password_hash($new, PASSWORD_DEFAULT) : $profile['password'],
            'language' => $row['language'],
            'firstName' => $row['firstName'],
            'lastName' => $row['lastName'],
            'avatar' => $row['avatar'],
            'role' => $profile['role'],
        ];
        try {
            if (!$this->dataSchema->updateUser($username, $user)) {
                throw new RuntimeException('Site config could not be written.');
            }
            $this->session->setLanguage($row['language']);
        } catch (Throwable $e) {
            $errors = $this->fieldErrors($e);
            return $this->render('password.twig', $this->profileContext($errors, $row), 400);
        }
        $this->session->regenerate();
        $this->session->flash('success', $this->translate('profileChanged'));
        return $this->saveCloseRequested($request)
            ? $this->redirect('index')
            : $this->redirect('password');
    }

    /**
     * @param array<string, string> $errors
     * @param array<string, string> $row
     * @return array<string, mixed>
     */
    private function profileContext(array $errors, array $row): array
    {
        return [
            'errors' => $errors,
            'row' => $row,
            'languages' => Languages::all(),
            'roles' => $this->roleOptions(),
        ];
    }

    private function dashboard(): ResponseInterface
    {
        $media = $this->media->counts();
        $recent = [];
        foreach ($this->pages->recent(5) as $page) {
            $recent[] = [
                'label' => $page['title'],
                'typeKey' => 'navPages',
                'modified' => $page['modified'],
                'url' => $this->url('pages/edit') . '?id=' . urlencode($page['id']),
            ];
        }
        foreach ($this->data->recent(5) as $file) {
            $recent[] = [
                'label' => $file['name'],
                'typeKey' => 'navData',
                'modified' => $file['modified'],
                'url' => $this->url('data/edit') . '?name=' . urlencode($file['name']),
            ];
        }
        usort($recent, fn(array $a, array $b): int => $b['modified'] <=> $a['modified']);

        return $this->render('dashboard.twig', array_replace([
            'stats' => [
                'pages' => count($this->pages->all()),
                'data' => count($this->data->all()),
                'media' => $media['files'],
                'folders' => $media['folders'],
                'trash' => $this->session->can('trash.view') ? count($this->restorableTrashEntries()) : 0,
            ],
            'recent' => array_slice($recent, 0, 5),
        ], $this->systemContext()));
    }

    /**
     * @return array{
     *     systemInfo: array<int, array{labelKey: string, value?: string, valueKey?: string}>,
     *     cacheSizes: array<int, array{labelKey: string, value: string}>,
     *     activePlugins: string
     * }
     */
    private function systemContext(): array
    {
        $systemInfo = $this->tools->systemInfo(Application::VERSION_SEMVER);
        $systemInfo[0]['labelKey'] = 'herbieVersion';
        $sizes = $this->tools->cacheSizes();
        $plugins = array_filter(array_map('trim', explode(',', $this->config->getAsString('enabledPlugins'))));

        return [
            'systemInfo' => $systemInfo,
            'cacheSizes' => [
                ['labelKey' => 'systemCache', 'value' => $this->formatBytes($sizes['system'])],
                ['labelKey' => 'twigCache', 'value' => $this->formatBytes($sizes['twig'])],
                ['labelKey' => 'imageCache', 'value' => $this->formatBytes($sizes['images'])],
                ['labelKey' => 'webAssets', 'value' => $this->formatBytes($sizes['assets'])],
            ],
            'activePlugins' => implode(', ', $plugins),
        ];
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return (string)round($bytes / 1024) . ' KB';
        }
        return number_format($bytes / 1048576, 1, '.', '') . ' MB';
    }

    private function pagesAction(ServerRequestInterface $request, string $action): ResponseInterface
    {
        return match ($action) {
            'index' => $this->render('pages/index.twig', $this->pageIndexContext($request)),
            'new' => $this->pageForm($request, ''),
            'edit' => $this->pageForm($request, $this->id($request)),
            'move' => $this->pageMove($request),
            'delete' => $this->pageDelete($request),
            'restore_backup' => $this->pageRestoreBackup($request),
            default => $this->error($this->translate('notFound'), 404),
        };
    }

    /**
     * Index page rows by id and group child ids by parent; pages
     * without a parent are roots, pages whose parent is missing are
     * orphans. Input order is preserved in every list.
     *
     * @param array<int, array<string, mixed>> $pages
     * @return array{byId: array<string, array<string, mixed>>, children: array<string, array<int, string>>, roots: array<int, string>, orphans: array<int, string>}
     */
    private function pageTree(array $pages): array
    {
        $byId = [];
        foreach ($pages as $page) {
            $byId[(string)$page['id']] = $page;
        }
        $children = [];
        $roots = [];
        $orphans = [];
        foreach ($pages as $page) {
            $parentId = (string)$page['parentId'];
            if ($parentId === '') {
                $roots[] = (string)$page['id'];
                continue;
            }
            if (!isset($byId[$parentId])) {
                $orphans[] = (string)$page['id'];
                continue;
            }
            $children[$parentId][] = (string)$page['id'];
        }
        return [
            'byId' => $byId,
            'children' => $children,
            'roots' => $roots,
            'orphans' => $orphans,
        ];
    }

    /**
     * Breadcrumb trail from the selected parent up to the topmost
     * ancestor (the implicit root is skipped), guarded against
     * parent cycles and capped at 20 entries.
     *
     * @param array<string, array<string, mixed>> $byId
     * @return array<int, array{id: string, title: mixed}>
     */
    private function pageTrail(array $byId, string $parent, string $implicitRoot): array
    {
        $trail = [];
        $seen = [];
        $cursor = $parent;
        while ($cursor !== '' && isset($byId[$cursor]) && !isset($seen[$cursor]) && count($trail) < 20) {
            if ($cursor !== $implicitRoot) {
                array_unshift($trail, ['id' => $cursor, 'title' => $byId[$cursor]['title']]);
            }
            $seen[$cursor] = true;
            $cursor = (string)$byId[$cursor]['parentId'];
        }
        return $trail;
    }

    /**
     * Rows shown in the page list plus the effective view: a search
     * always shows the flat result (and reports view "flat"), flat
     * view keeps every page, tree view drills into the selected
     * parent (with the implicit root kept as a row at the top level).
     *
     * @param array<int, array<string, mixed>> $pages
     * @param array<string, array<string, mixed>> $byId
     * @param array<string, array<int, string>> $children
     * @param array<int, string> $roots
     * @return array{0: array<int, array<string, mixed>>, 1: string}
     */
    private function visiblePages(
        array $pages,
        array $byId,
        array $children,
        array $roots,
        string $view,
        string $parent,
        string $implicitRoot,
        string $search,
    ): array {
        // Tree view is a folder drilldown: only direct children of the selected
        // parent are shown. Flat view keeps the full finder order.
        $visibleIds = $parent === ''
            ? ($implicitRoot !== '' ? ($children[$implicitRoot] ?? []) : $roots)
            : ($children[$parent] ?? []);
        // The implicit root is still a real page, so keep it reachable in tree
        // view as a normal row above its children.
        if ($view === 'tree' && $parent === '' && $implicitRoot !== '') {
            array_unshift($visibleIds, $implicitRoot);
        }
        $visible = $search !== ''
            ? array_values(array_filter(
                $pages,
                static fn(array $page): bool => mb_stripos((string)($page['title'] ?? ''), $search) !== false
                    || mb_stripos((string)($page['route'] ?? ''), $search) !== false,
            ))
            : ($view === 'flat'
                ? $pages
                : array_map(static function (string $id) use ($byId): array {
                    $page = $byId[$id];
                    $page['depth'] = 0;
                    return $page;
                }, $visibleIds));
        if ($search !== '') {
            $view = 'flat';
        }
        return [$visible, $view];
    }

    /** @return array<string, mixed> */
    private function pageIndexContext(ServerRequestInterface $request): array
    {
        $query = $this->query($request);
        $view = ($query['view'] ?? '') === 'flat' ? 'flat' : 'tree';
        $originView = $view;
        $parent = (string)($query['parent'] ?? '');
        $search = trim((string)($query['q'] ?? ''));
        $pages = $this->pages->all();
        $previewToken = $this->previewToken();
        foreach ($pages as &$page) {
            $page['previewUrl'] = ($page['publicationState'] ?? 'published') !== 'published'
                ? $this->previewUrl((string)($page['route'] ?? ''), $previewToken)
                : '';
        }
        unset($page);

        ['byId' => $byId, 'children' => $children, 'roots' => $roots, 'orphans' => $orphans] = $this->pageTree($pages);
        // A single root page (usually the homepage) is an implementation detail
        // of the file layout, not a real folder level. Skip it in tree view.
        $implicitRoot = count($roots) === 1 ? $roots[0] : '';
        if ($parent === $implicitRoot) {
            $parent = '';
        }
        if ($parent !== '' && !isset($byId[$parent])) {
            $parent = '';
        }

        $trail = $this->pageTrail($byId, $parent, $implicitRoot);

        [$visible, $view] = $this->visiblePages($pages, $byId, $children, $roots, $view, $parent, $implicitRoot, $search);

        $listUrl = $this->url('pages/index');
        $flatUrl = $listUrl . '?view=flat';
        $treeUrl = $listUrl . '?view=tree' . ($parent === '' ? '' : '&parent=' . rawurlencode($parent));
        $upParent = $parent === '' ? '' : $byId[$parent]['parentId'];
        $upParam = $upParent === '' || $upParent === $implicitRoot || !isset($byId[$upParent])
            ? ''
            : '&parent=' . rawurlencode($upParent);

        return [
            'pages' => $visible,
            'view' => $view,
            'parent' => $parent,
            'parentTitle' => $parent === '' ? '' : $byId[$parent]['title'],
            'homepageId' => $view === 'tree' ? $implicitRoot : '',
            'breadcrumb' => $trail,
            'flatUrl' => $flatUrl,
            'treeUrl' => $treeUrl,
            'upUrl' => $listUrl . '?view=tree' . $upParam,
            // Resetting a search returns to the view it was started from.
            'returnUrl' => $originView === 'tree' ? $treeUrl : $flatUrl,
            'originView' => $originView,
            'originParent' => $originView === 'tree' ? $parent : '',
            'query' => $search,
            'orphanPages' => array_map(static fn(string $id): array => $byId[$id], $orphans),
            'duplicateRoutes' => $this->pages->duplicateRoutes(),
        ];
    }

    /**
     * Required-field errors for the page form: a non-empty title is
     * always required (under both error keys the template reads),
     * a file name only when creating a page.
     *
     * @param array<string, mixed> $values
     * @return array<string, string>
     */
    private function pageFormErrors(array $values, bool $isNew): array
    {
        $errors = [];
        $required = $this->translate('requiredFields');
        $title = $values['data']['title'] ?? '';
        if (!is_string($title) || trim($title) === '') {
            $errors['title'] = $required;
            $errors['data[title]'] = $required;
        }
        if ($isNew && $values['filename'] === '') {
            $errors['filename'] = $required;
        }
        return $errors;
    }

    private function pageForm(ServerRequestInterface $request, string $id): ResponseInterface
    {
        $isNew = $id === '';
        if ($request->getMethod() === 'GET') {
            $values = $isNew ? $this->emptyPageValues() : $this->pageValues($id);
            if ($values === null) {
                return $this->error($this->translate('pageNotFound'), 404);
            }
            if ($isNew && array_key_exists('status', $values['data'])) {
                $values['data']['status'] = 'draft';
            }
            return $this->render('pages/form.twig', $this->pageContext($values, $id, [], $isNew));
        }
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $body = $this->body($request);
        $original = $isNew ? null : $this->pageValues($id);
        $legacyType = $this->legacyPageValue($body, $original, 'type');
        $legacyContentType = $this->legacyPageValue($body, $original, 'content_type');
        $values = $this->pageFormValues($body, $legacyType, $legacyContentType);
        if (!$isNew && $this->pages->find($id) === null) {
            return $this->error($this->translate('pageNotFound'), 404);
        }
        if (($body['layout_preview'] ?? '') === '1') {
            $values['segments'] = $this->segmentsForLayout($values);
            foreach ($values['segments'] as $segment) {
                if ($segment['key'] === 'default') {
                    $values['content'] = $segment['content'];
                }
            }
            return $this->render('pages/form.twig', $this->pageContext($values, $id, [], $isNew));
        }
        $errors = $this->pageFormErrors($values, $isNew);
        if ($errors !== []) {
            return $this->render('pages/form.twig', $this->pageContext(
                $values,
                $id,
                $errors,
                $isNew,
            ), 400);
        }
        try {
            $data = $this->pageData($values);
            if ($isNew) {
                $savedId = $this->pages->create($values['parent'], $values['filename'], $data, $values['content']);
            } else {
                $this->pages->update($id, $data, $this->pageSegments($values), $this->session->user());
                $savedId = $id;
            }
        } catch (Throwable $e) {
            return $this->render('pages/form.twig', $this->pageContext(
                $values,
                $id,
                $this->fieldErrors($e),
                $isNew,
            ), 400);
        }
        $this->session->flash('success', $this->translate($isNew ? 'pageCreated' : 'pageUpdated'));
        return $this->saveCloseRequested($request)
            ? $this->redirect('pages/index')
            : $this->redirect('pages/edit', ['id' => $savedId]);
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    private function pageContext(array $values, string $id, array $errors, bool $isNew): array
    {
        $type = $values['data']['type'] ?? null;
        $contentType = $values['data']['content_type'] ?? null;
        $layout = is_string($values['data']['layout'] ?? null) ? $values['data']['layout'] : '';
        $labels = $this->fields->segmentLabels($layout);
        foreach ($values['segments'] as &$segment) {
            $segment['orphan'] = !array_key_exists((string)($segment['key'] ?? ''), $labels);
        }
        unset($segment);
        return [
            'values' => $values,
            'id' => $id,
            'isNew' => $isNew,
            'errors' => $errors,
            'action' => $this->url($isNew ? 'pages/new' : 'pages/edit'),
            'fields' => $this->fieldDefinitions(
                is_string($type) ? $type : null,
                is_string($contentType) ? $contentType : null,
            ),
            'fieldGroups' => $this->groupLabels(),
            'showRawData' => $this->fields->showRawData(),
            'parentOptions' => $this->pages->parentOptions($isNew ? '' : $id),
            'previewUrl' => $this->pagePreviewUrl($id),
            'backups' => $id !== '' ? $this->pages->backups($id) : [],
            'backupRestoreUrl' => $this->url('pages/restore_backup'),
            'backupHidden' => ['id' => $id],
            'milkdown' => $this->milkdownBundleAvailable() && $this->isMarkdownPage($values, $id),
            'milkdownFlavor' => $this->milkdownFlavor(),
            'milkdownMediaPathBase' => $this->milkdownCanonicalBase('/media/'),
            'milkdownRoutePathBase' => $this->milkdownCanonicalBase('/', true),
            'editorImageFiles' => $this->media->imageFileEntries(),
            'editorMediaFiles' => $this->media->allFileEntries(),
            'uploadMaxSize' => $this->uploadMaxSize(),
            'editorPages' => $this->editorPageOptions(),
        ];
    }

    /**
     * The Milkdown bundle is built on demand (see assets-src/milkdown) and
     * is not part of the distributed files. Without it, the page forms fall
     * back to plain textareas.
     */
    private function milkdownBundleAvailable(): bool
    {
        $dir = __DIR__ . '/assets/vendor/milkdown';

        return is_file($dir . '/milkdown.min.js') && is_file($dir . '/milkdown.min.css');
    }

    /**
     * Only Markdown pages may round-trip through the Milkdown editor. Other
     * formats (txt, textile, rst, html, xml, ...) would be rewritten as
     * Markdown on save and lose their native syntax.
     *
     * @param array<string, mixed> $values
     */
    private function isMarkdownPage(array $values, string $id): bool
    {
        $filename = $id !== '' ? $id : (is_string($values['filename'] ?? null) ? $values['filename'] : '');
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        // New pages without a file name yet default to Markdown.
        return $extension === '' || $extension === 'md' || $extension === 'markdown';
    }

    /**
     * Resolves which Milkdown preset the editor must use so its dialect
     * matches the website renderer: GFM when the Markdown plugin renders
     * the GFM constructs (flavor or equivalent extensions), CommonMark
     * otherwise. Unknown flavors fall back to CommonMark, mirroring
     * MarkdownPlugin.
     */
    private function milkdownFlavor(): string
    {
        $flavor = $this->config->getAsString('plugins.markdown.flavor', 'commonmark');
        if ($flavor === 'gfm') {
            return 'gfm';
        }

        $extensions = $this->config->getAsArray('plugins.markdown.extensions');
        $hasBundleExtension = in_array(
            \League\CommonMark\Extension\GithubFlavoredMarkdownExtension::class,
            $extensions,
            true,
        );
        $hasIndividualExtensions = array_diff([
            \League\CommonMark\Extension\Table\TableExtension::class,
            \League\CommonMark\Extension\Strikethrough\StrikethroughExtension::class,
            \League\CommonMark\Extension\TaskList\TaskListExtension::class,
            \League\CommonMark\Extension\Autolink\AutolinkExtension::class,
        ], $extensions) === [];

        return ($hasBundleExtension || $hasIndividualExtensions) ? 'gfm' : 'commonmark';
    }

    /**
     * Canonical (script-name-free) base for path insertions by the editor
     * picker: the media route (or page route) below the web root, e.g.
     * "/media/" or, in a subdirectory installation, "/blog/media/".
     */
    private function milkdownCanonicalBase(string $fallback, bool $route = false): string
    {
        $sample = '__milkdown_preview__';
        if ($route) {
            $url = $this->urlManager->createWebUrl($sample);
        } else {
            $mediaRoute = trim(str_route_from_url(
                $this->config->getAsString('urls.media'),
                $this->config->getAsString('urls.web'),
            ), '/');
            if ($mediaRoute === '') {
                return $fallback;
            }
            $url = $this->urlManager->createWebUrl($mediaRoute . '/' . $sample);
        }
        $base = str_ends_with($url, $sample) ? substr($url, 0, -strlen($sample)) : '';

        return $base === '' ? $fallback : $base;
    }

    /**
     * Pages offered by the editor link picker (route + title).
     *
     * @return array<int, array{route: string, title: string}>
     */
    private function editorPageOptions(): array
    {
        $pages = [];
        foreach ($this->pages->all() as $page) {
            $route = trim((string)($page['route'] ?? ''), '/');
            if ($route === '') {
                continue;
            }
            $pages[] = [
                'route' => $route,
                'title' => trim((string)($page['title'] ?? '')) ?: $route,
                'id' => (string)($page['id'] ?? ''),
                'hasChildren' => (bool)($page['hasChildren'] ?? false),
            ];
        }
        usort($pages, static fn(array $a, array $b): int => strcmp($a['route'], $b['route']));

        return $pages;
    }

    private function jsonResponse(array $data, int $status = 200): ResponseInterface
    {
        $body = json_encode($data, JSON_UNESCAPED_SLASHES) ?: '{}';
        $response = $this->responseFactory->createResponse($status);
        $response->getBody()->write($body);

        return $response->withHeader('Content-Type', 'application/json');
    }

    private function previewToken(): string
    {
        $token = new PreviewToken($this->config, $this->clock);
        if (!$token->isConfigured()) {
            return '';
        }
        try {
            return $token->create();
        } catch (Throwable) {
            return '';
        }
    }

    private function previewUrl(string $route, string $token): string
    {
        if ($token === '') {
            return '';
        }
        $url = $this->urlManager->createUrl($route);
        $separator = str_contains($url, '?') ? '&' : '?';
        return $url . $separator . 'preview=' . rawurlencode($token);
    }

    private function pagePreviewUrl(string $id): string
    {
        if ($id === '') {
            return '';
        }
        foreach ($this->pages->all() as $page) {
            if ($page['id'] === $id) {
                return ($page['publicationState'] ?? 'published') !== 'published'
                    ? $this->previewUrl((string)($page['route'] ?? ''), $this->previewToken())
                    : '';
            }
        }
        return '';
    }

    /** @return array{filename: string, parent: string} */
    private function pageLocation(string $id): array
    {
        if (!str_starts_with($id, '@page/')) {
            return ['filename' => '', 'parent' => ''];
        }
        $relative = substr($id, 6);
        $parent = dirname($relative);
        return [
            'filename' => basename($relative),
            'parent' => $parent === '.' || $parent === '/' ? '' : $parent,
        ];
    }

    private function pageMove(ServerRequestInterface $request): ResponseInterface
    {
        if ($request->getMethod() === 'GET') {
            $id = $this->id($request);
            if ($id === '' || $this->pages->find($id) === null) {
                return $this->error($this->translate('pageNotFound'), 404);
            }
            $location = $this->pageLocation($id);
            return $this->render('pages/move.twig', [
                'id' => $id,
                'filename' => $location['filename'],
                'parent' => $location['parent'],
                'action' => $this->url('pages/move'),
                'hasDescendants' => $this->pages->hasDescendants($id),
                'parentOptions' => $this->pages->parentOptions($id),
            ]);
        }
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $body = $this->body($request);
        $id = (string)($body['id'] ?? '');
        if ($id === '' || $this->pages->find($id) === null) {
            return $this->error($this->translate('pageNotFound'), 404);
        }
        if ($this->pages->hasDescendants($id)) {
            return $this->error($this->translate('pageHasChildrenMove'), 409);
        }
        $parentPath = (string)($body['parent'] ?? '');
        try {
            $this->pages->move($id, $parentPath, (string)($body['filename'] ?? ''));
        } catch (Throwable $e) {
            return $this->error($this->translateException($e), 400);
        }
        $this->session->flash('success', $this->translate('pageMoved'));
        return $this->redirect('pages/index');
    }

    private function pageDelete(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $id = (string)($this->body($request)['id'] ?? '');
        if ($id === '' || $this->pages->find($id) === null) {
            return $this->error($this->translate('pageNotFound'), 404);
        }
        if ($this->pages->hasDescendants($id)) {
            return $this->error($this->translate('pageHasChildren'), 409);
        }
        try {
            $this->pages->delete($id, $this->session->user());
        } catch (Throwable $e) {
            return $this->error($this->translateException($e), 400);
        }
        $this->session->flash('success', $this->translate('pageTrashed'));
        return $this->redirect('pages/index');
    }

    private function pageRestoreBackup(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $body = $this->body($request);
        $id = (string)($body['id'] ?? '');
        if ($id === '' || $this->pages->find($id) === null) {
            return $this->error($this->translate('pageNotFound'), 404);
        }
        try {
            $this->pages->restoreBackup($id, (string)($body['backup'] ?? ''), $this->session->user());
        } catch (Throwable $e) {
            return $this->error($this->translateException($e), 400);
        }
        $this->session->flash('success', $this->translate('backupRestored'));
        return $this->redirect('pages/edit', ['id' => $id]);
    }

    /**
     * @return array{
     *     id: string, parent: string, filename: string,
     *     data: array<string, mixed>, unconfigured: array<string, mixed>,
     *     content: string, segments: array<int, array{key: string, label: string, content: string}>
     * }
     */
    private function emptyPageValues(): array
    {
        $values = [
            'id' => '',
            'parent' => '',
            'filename' => '',
            'data' => $this->fields->emptyValues($this->fields->fields()),
            'unconfigured' => [],
            'content' => '',
            'segments' => [],
        ];
        if (array_key_exists('twig', $values['data'])) {
            $values['data']['twig'] = true;
        }
        if (array_key_exists('cached', $values['data'])) {
            $values['data']['cached'] = true;
        }
        return $values;
    }

    /** @return array<string, mixed>|null */
    private function pageValues(string $id): ?array
    {
        $page = $this->pages->find($id);
        if ($page === null) {
            return null;
        }
        $values = $this->emptyPageValues();
        $data = is_array($page['data'] ?? null) ? $page['data'] : [];
        $configured = $this->fields->fields();
        foreach ($configured as $key => $field) {
            if (array_key_exists($key, $data)) {
                $values['data'][$key] = $data[$key];
            }
        }
        $values['data'] = $this->fields->displayValues($configured, $values['data']);
        $known = ['title', 'menu_title', 'layout', 'type', 'date', 'redirect', 'hidden', 'format', 'path', 'modified', 'route', 'parent_route', 'id', 'parent_id', 'created', 'cached', 'twig'];
        foreach ($data as $key => $value) {
            if (!array_key_exists($key, $configured) && !in_array($key, $known, true)) {
                $values['unconfigured'][$key] = $value;
            }
        }
        if (str_starts_with($id, '@page/')) {
            $relative = substr($id, 6);
            $values['filename'] = basename($relative);
            $parent = dirname($relative);
            $values['parent'] = $parent === '.' || $parent === '/' ? '' : $parent;
        }
        $segments = is_array($page['segments'] ?? null) ? $page['segments'] : [];
        $values['content'] = is_string($segments['default'] ?? null) ? $segments['default'] : '';
        $layout = is_string($data['layout'] ?? null) ? $data['layout'] : '';
        $labels = $this->fields->segmentLabels($layout);
        foreach ($labels as $key => $label) {
            $values['segments'][] = [
                'key' => $key,
                'label' => $this->translateLabel($label),
                'content' => is_string($segments[$key] ?? null) ? $segments[$key] : '',
            ];
        }
        foreach ($segments as $key => $content) {
            $key = (string)$key;
            if ($key === 'default' || array_key_exists($key, $labels) || !is_string($content)) {
                continue;
            }
            $values['segments'][] = ['key' => $key, 'label' => $key, 'content' => $content];
        }
        return $values;
    }

    /** @param array<string, mixed>|null $original */
    private function legacyPageValue(array $body, ?array $original, string $key): ?string
    {
        if ($original === null) {
            return null;
        }
        $posted = is_array($body['data'] ?? null) ? ($body['data'][$key] ?? null) : null;
        if (!is_string($posted) || $posted === '' || ($original['data'][$key] ?? null) !== $posted) {
            return null;
        }
        return $posted;
    }

    /**
     * @param array<string, mixed> $body
     * @param string|null $legacyType A stored page type that is no longer managed.
     * @param string|null $legacyContentType A stored content type that is no longer managed.
     * @return array<string, mixed>
     */
    private function pageFormValues(
        array $body,
        ?string $legacyType = null,
        ?string $legacyContentType = null,
    ): array {
        $values = $this->emptyPageValues();
        $values['id'] = is_string($body['id'] ?? null) ? $body['id'] : '';
        $values['parent'] = is_string($body['parent'] ?? null) ? $body['parent'] : '';
        $values['filename'] = is_string($body['filename'] ?? null) ? $body['filename'] : '';
        $postedData = is_array($body['data'] ?? null) ? $body['data'] : [];
        $values['data'] = $this->fields->values(
            $this->fieldDefinitions($legacyType, $legacyContentType),
            $postedData,
        );
        $values['unconfigured'] = $this->decodeMap($body['unconfigured'] ?? []);
        $postedSegments = is_array($body['segments'] ?? null) ? $body['segments'] : [];
        foreach ($postedSegments as $key => $segment) {
            $key = (string)$key;
            if (!is_array($segment)) {
                continue;
            }
            $values['segments'][] = [
                'key' => $key,
                'label' => is_string($segment['label'] ?? null) ? $segment['label'] : $key,
                'content' => is_string($segment['content'] ?? null) ? $segment['content'] : '',
            ];
        }
        return $values;
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function pageData(array $values): array
    {
        $data = array_filter(
            $values['data'],
            static fn(mixed $value): bool => $value !== '' && $value !== [] && $value !== null,
        );
        return array_replace($data, $values['unconfigured']);
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, string>
     */
    private function pageSegments(array $values): array
    {
        $segments = [];
        foreach ($values['segments'] as $segment) {
            $key = trim($segment['key']);
            if ($key === '') {
                $key = 'default';
            }
            if (preg_match('/^[A-Za-z0-9_-]+$/', $key) === 1) {
                $segments[$key] = $segment['content'];
            }
        }
        if (!isset($segments['default'])) {
            $segments['default'] = $values['content'];
        }
        return $segments;
    }

    /**
     * Rebuilds the segment editors for the posted layout, keeping posted
     * contents by segment key. Segments not defined by the layout are kept.
     *
     * @param array<string, mixed> $values
     * @return array<int, array{key: string, label: string, content: string}>
     */
    private function segmentsForLayout(array $values): array
    {
        $posted = [];
        foreach ($values['segments'] as $segment) {
            $key = trim((string)($segment['key'] ?? ''));
            if ($key === '') {
                $key = 'default';
            }
            $posted[$key] = [
                'label' => (string)($segment['label'] ?? $key),
                'content' => (string)($segment['content'] ?? ''),
            ];
        }
        $layout = is_string($values['data']['layout'] ?? null) ? $values['data']['layout'] : '';
        $segments = [];
        foreach ($this->fields->segmentLabels($layout) as $key => $label) {
            $segments[] = [
                'key' => $key,
                'label' => $this->translateLabel($label),
                'content' => $posted[$key]['content'] ?? '',
            ];
            unset($posted[$key]);
        }
        foreach ($posted as $key => $segment) {
            $segments[] = [
                'key' => $key,
                'label' => $segment['label'],
                'content' => $segment['content'],
            ];
        }
        return $segments;
    }

    /**
     * @param string|null $legacyType A stored page type that is no longer managed.
     * @param string|null $legacyContentType A stored content type that is no longer managed.
     * @return array<string, array<string, mixed>>
     */
    private function fieldDefinitions(
        ?string $legacyType = null,
        ?string $legacyContentType = null,
    ): array {
        $fields = $this->localizeFields($this->fields->withItems($this->fields->fields(), $this->imageFiles()));
        $fields = $this->withLegacyItem($fields, 'type', $legacyType);
        return $this->withLegacyItem($fields, 'content_type', $legacyContentType);
    }

    /**
     * @param array<string, array<string, mixed>> $fields
     * @return array<string, array<string, mixed>>
     */
    private function withLegacyItem(array $fields, string $key, ?string $value): array
    {
        if ($value === null || $value === '' || !isset($fields[$key]['resolvedItems'])) {
            return $fields;
        }
        $items = is_array($fields[$key]['resolvedItems']) ? $fields[$key]['resolvedItems'] : [];
        if (!array_key_exists($value, $items)) {
            $items[$value] = $value;
            $fields[$key]['resolvedItems'] = $items;
        }
        return $fields;
    }

    /** @return array<int, string> */
    private function imageFiles(): array
    {
        return $this->media->imageFiles();
    }

    private function dataAction(ServerRequestInterface $request, string $action): ResponseInterface
    {
        return match ($action) {
            'index' => $this->dataIndex($request),
            'remove_orphan' => $this->dataRemoveOrphan($request),
            'create_empty' => $this->dataCreateEmpty($request),
            'edit_orphan' => $this->dataEditOrphan($request),
            'new' => $this->dataNew($request),
            'edit' => $this->dataForm($request, (string)($this->query($request)['name'] ?? '')),
            'rename' => $this->dataRename($request),
            'delete' => $this->dataDelete($request),
            'record_new' => $this->dataRecordNew($request),
            'record_edit' => $this->dataRecordEdit($request),
            'record_delete' => $this->dataRecordDelete($request),
            'restore_backup' => $this->dataRestoreBackup($request),
            default => $this->error($this->translate('notFound'), 404),
        };
    }

    private function dataIndex(ServerRequestInterface $request): ResponseInterface
    {
        $allFiles = $this->data->all();
        $query = trim((string)($this->query($request)['q'] ?? ''));
        $files = $query === ''
            ? $allFiles
            : array_values(array_filter(
                $allFiles,
                static fn(array $file): bool => mb_stripos($file['name'], $query) !== false,
            ));
        return $this->render('data/index.twig', [
            'files' => $files,
            'orphans' => $this->dataSchema->orphans(array_column($allFiles, 'name')),
            'mismatchedFiles' => $this->data->mismatchedFiles(),
            'query' => $query,
        ]);
    }

    private function dataRemoveOrphan(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $name = (string)($this->body($request)['name'] ?? '');
        $orphans = $this->dataSchema->orphans(array_column($this->data->all(), 'name'));
        if (!in_array($name, $orphans, true)) {
            return $this->error($this->translate('notFound'), 400);
        }
        try {
            $removed = $this->dataSchema->remove($name . '.yml');
        } catch (Throwable $e) {
            return $this->error($this->translateException($e), 400);
        }
        if (!$removed) {
            return $this->error($this->translate('notFound'), 400);
        }
        $this->session->flash('success', $this->translate('orphanEntryRemoved', ['name' => $name]));
        return $this->redirect('data/index');
    }

    private function dataCreateEmpty(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $name = (string)($this->body($request)['name'] ?? '');
        $orphans = $this->dataSchema->orphans(array_column($this->data->all(), 'name'));
        if (!in_array($name, $orphans, true)) {
            return $this->error($this->translate('notFound'), 400);
        }
        $fileName = $name . '.' . $this->data->defaultExtension();
        try {
            $this->data->create($fileName);
        } catch (Throwable $e) {
            return $this->error($this->translateException($e), 400);
        }
        $this->session->flash('success', $this->translate('orphanFileCreated', ['name' => $fileName]));
        return $this->redirect('data/index');
    }

    private function dataEditOrphan(ServerRequestInterface $request): ResponseInterface
    {
        $types = array_map(fn(string $label): string => $this->translateLabel($label), $this->dataSchema->types());
        $orphans = $this->dataSchema->orphans(array_column($this->data->all(), 'name'));
        $name = (string)($this->query($request)['name'] ?? '');

        if ($request->getMethod() === 'GET') {
            if (!in_array($name, $orphans, true)) {
                return $this->error($this->translate('notFound'), 404);
            }
            $schema = $this->dataSchema->schemaFor($name . '.yml');
            if ($schema === null) {
                return $this->error($this->translate('notFound'), 404);
            }
            return $this->render('data/new.twig', $this->schemaFormContext($name, $schema, $types, [], true));
        }

        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $body = $this->body($request);
        $name = pathinfo(is_string($body['name'] ?? null) ? $body['name'] : '', PATHINFO_FILENAME);
        if (!in_array($name, $orphans, true)) {
            return $this->error($this->translate('notFound'), 400);
        }
        $posted = is_array($body['schema'] ?? null) ? array_values($body['schema']) : [];
        $rows = array_map(static fn(mixed $row): array => is_array($row) ? $row : [], $posted);
        try {
            $schema = $this->dataSchema->schema($rows);
            if (!$this->dataSchema->update($name . '.yml', $schema)) {
                throw new RuntimeException('Schema entry not found.');
            }
        } catch (Throwable $e) {
            $errors = $this->fieldErrors($e);
            $rowKey = $this->schemaErrorKey($rows, $e->getMessage());
            if ($rowKey !== '') {
                $errors = [$rowKey => $errors['schema'] ?? ''];
            }
            return $this->render('data/new.twig', $this->schemaFormContext($name, $rows, $types, $errors, true), 400);
        }
        $this->session->flash('success', $this->translate('orphanSchemaSaved', ['name' => $name]));
        return $this->saveCloseRequested($request)
            ? $this->redirect('data/index')
            : $this->redirect('data/edit_orphan', ['name' => $name]);
    }

    /**
     * @param array<array-key, mixed> $schema
     * @param array<string, string> $types
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    private function schemaFormContext(
        string $name,
        array $schema,
        array $types,
        array $errors,
        bool $editing,
        ?array $rows = null,
    ): array {
        return [
            'name' => $name === '' ? '' : ($editing ? $name . '.' . $this->data->defaultExtension() : $name),
            'defaultExtension' => $this->data->defaultExtension(),
            'types' => $types,
            'schemaRows' => $rows ?? $this->schemaRows($schema),
            'errors' => $errors,
            'formTitle' => $this->translate($editing ? 'editOrphan' : 'newData'),
            'formAction' => $this->url($editing ? 'data/edit_orphan' : 'data/new'),
            'nameReadOnly' => $editing,
        ];
    }

    /** @param array<array-key, mixed> $schema */
    private function schemaRows(array $schema): array
    {
        $rows = [];
        foreach ($schema as $key => $field) {
            if (!is_array($field)) {
                continue;
            }
            $row = ['key' => (string)$key] + $field;
            if (isset($field['items']) && is_array($field['items'])) {
                $row['items'] = $this->mapToText($field['items']);
            }
            if (isset($field['config']) && is_array($field['config'])) {
                $columns = [];
                foreach ($field['config'] as $column => $definition) {
                    $columns[$column] = is_array($definition) ? ($definition['type'] ?? 'text') : (string)$definition;
                }
                $row['config'] = $this->mapToText($columns);
            }
            $rows[] = $row;
        }
        return $rows === [] ? [[]] : $rows;
    }

    /** @param array<string, mixed> $map */
    private function mapToText(array $map): string
    {
        $lines = [];
        foreach ($map as $key => $value) {
            $lines[] = $key . ': ' . (is_scalar($value) ? (string)$value : '');
        }
        return implode("\n", $lines);
    }

    private function dataNew(ServerRequestInterface $request): ResponseInterface
    {
        $types = array_map(fn(string $label): string => $this->translateLabel($label), $this->dataSchema->types());
        if ($request->getMethod() === 'GET') {
            return $this->render('data/new.twig', $this->schemaFormContext('', [], $types, [], false));
        }
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $body = $this->body($request);
        $rawName = trim(is_string($body['name'] ?? null) ? $body['name'] : '');
        $baseName = pathinfo($rawName, PATHINFO_FILENAME);
        $name = $baseName . '.' . $this->data->defaultExtension();
        $posted = is_array($body['schema'] ?? null) ? array_values($body['schema']) : [];
        $rows = array_map(static fn(mixed $row): array => is_array($row) ? $row : [], $posted);
        try {
            if (preg_match('/^[a-z0-9][a-z0-9_-]*$/', $rawName) !== 1) {
                throw new InvalidArgumentException('Invalid data file name.');
            }
            $schema = $this->dataSchema->schema($rows);
            if ($this->data->read($name) !== null) {
                throw new InvalidArgumentException('A data file with this name already exists.');
            }
            $this->dataSchema->remove($name);
            $this->dataSchema->save($name, $schema);
            $this->data->create($name);
        } catch (Throwable $e) {
            $errors = $this->fieldErrors($e);
            $rowKey = $this->schemaErrorKey($rows, $e->getMessage());
            if ($rowKey !== '') {
                $errors = [$rowKey => $errors['schema'] ?? ''];
            }
            return $this->render('data/new.twig', $this->schemaFormContext($baseName, [], $types, $errors, false, $rows), 400);
        }
        $this->session->flash('success', $this->translate('dataCreated'));
        return $this->saveCloseRequested($request)
            ? $this->redirect('data/index')
            : $this->redirect('data/edit', ['name' => $name]);
    }

    private function dataForm(ServerRequestInterface $request, string $name): ResponseInterface
    {
        $configured = $this->fields->dataFields($name);
        $fields = $this->localizeFields($this->fields->withItems($configured, $this->imageFiles()));
        if ($request->getMethod() === 'GET') {
            $yaml = $this->data->read($name);
            if ($yaml === null) {
                return $this->error($this->translate('dataNotFound'), 404);
            }
            try {
                $parsed = $this->data->parse($name, $yaml);
            } catch (Throwable) {
                $key = str_ends_with(strtolower($name), '.json') ? 'invalidJson' : 'invalidYaml';
                return $this->error($this->translate($key), 400);
            }
            if ($fields === []) {
                return $this->render('data/form.twig', $this->dataContext($name, [], $yaml, $fields, $configured));
            }
            if (!is_array($parsed) || !array_is_list($parsed)) {
                return $this->error($this->translate('notRecordList'), 400);
            }
            $mode = (string)($this->query($request)['mode'] ?? '');
            if ($mode === 'records') {
                return $this->render('data/records.twig', $this->dataRecordListContext($name, $parsed, $configured));
            }
            $records = $this->recordsFromYaml($parsed, $configured);
            if ($records === []) {
                $records = [$this->fields->emptyValues($configured)];
            }
            return $this->render('data/form.twig', $this->dataContext($name, $records, '', $fields, $configured));
        }
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $body = $this->body($request);
        $name = is_string($body['name'] ?? null) ? $body['name'] : $name;
        $configured = $this->fields->dataFields($name);
        $fields = $this->localizeFields($this->fields->withItems($configured, $this->imageFiles()));
        try {
            if ($fields === []) {
                $this->data->write($name, (string)($body['raw'] ?? ''), $this->session->user());
            } else {
                $posted = is_array($body['records'] ?? null) ? $body['records'] : [];
                $this->data->writeRecords($name, $this->postedRecords($posted, $configured, $fields), $this->session->user());
            }
        } catch (Throwable $e) {
            $yaml = $this->data->read($name) ?? '';
            try {
                $parsed = $this->data->parse($name, $yaml);
            } catch (Throwable) {
                $parsed = null;
            }
            $records = is_array($parsed) && array_is_list($parsed) ? $this->recordsFromYaml($parsed, $configured) : [];
            return $this->render('data/form.twig', $this->dataContext($name, $records, $yaml, $fields, $configured, $this->fieldErrors($e)), 400);
        }
        $this->session->flash('success', $this->translate('dataSaved'));
        return $this->saveCloseRequested($request)
            ? $this->redirect('data/index')
            : $this->redirect('data/edit', ['name' => $name]);
    }

    private function dataRecordNew(ServerRequestInterface $request): ResponseInterface
    {
        $name = (string)($this->query($request)['name'] ?? $this->body($request)['name'] ?? '');
        if ($request->getMethod() === 'GET') {
            $list = $this->dataList($name);
            if ($list instanceof ResponseInterface) {
                return $list;
            }
            return $this->render('data/record_form.twig', $this->dataRecordContext(
                $name,
                $this->fields->emptyValues($list['configured']),
                $list['fields'],
                $list['configured'],
                null,
                $this->url('data/record_new'),
            ));
        }
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        return $this->saveDataRecord($request, null);
    }

    private function dataRecordEdit(ServerRequestInterface $request): ResponseInterface
    {
        if ($request->getMethod() === 'GET') {
            $name = (string)($this->query($request)['name'] ?? '');
            $index = $this->recordIndex($request);
            $list = $this->dataList($name);
            if ($list instanceof ResponseInterface) {
                return $list;
            }
            $rawRecord = $index !== null ? ($list['records'][$index] ?? null) : null;
            if (!is_array($rawRecord)) {
                return $this->error($this->translate('notFound'), 404);
            }
            $record = $this->fields->displayValues(
                $list['configured'],
                array_replace($this->fields->emptyValues($list['configured']), $rawRecord),
            );
            return $this->render('data/record_form.twig', $this->dataRecordContext(
                $name,
                $record,
                $list['fields'],
                $list['configured'],
                $index,
                $this->url('data/record_edit'),
            ));
        }
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        return $this->saveDataRecord($request, $this->recordIndex($request));
    }

    private function dataRecordDelete(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $body = $this->body($request);
        $name = is_string($body['name'] ?? null) ? $body['name'] : '';
        $index = $this->recordIndex($request);
        $list = $this->dataList($name);
        if ($list instanceof ResponseInterface) {
            return $list;
        }
        if ($index === null || !array_key_exists($index, $list['records'])) {
            return $this->error($this->translate('notFound'), 404);
        }
        $records = $list['records'];
        array_splice($records, $index, 1);
        try {
            $this->data->writeRecords($name, array_values($records), $this->session->user());
        } catch (Throwable $e) {
            return $this->error($this->translateException($e), 400);
        }
        $this->session->flash('success', $this->translate('recordDeleted'));
        return $this->redirect('data/edit', ['name' => $name, 'mode' => 'records']);
    }

    private function saveDataRecord(ServerRequestInterface $request, ?int $index): ResponseInterface
    {
        $body = $this->body($request);
        $name = is_string($body['name'] ?? null) ? $body['name'] : '';
        $list = $this->dataList($name);
        if ($list instanceof ResponseInterface) {
            return $list;
        }
        if ($index !== null && !array_key_exists($index, $list['records'])) {
            return $this->error($this->translate('notFound'), 404);
        }
        $posted = is_array($body['records'] ?? null) ? $body['records'] : [];
        $postedRecord = is_array($posted[0] ?? null) ? $posted[0] : [];
        $records = $list['records'];
        try {
            $validated = $this->postedRecords([$postedRecord], $list['configured'], $list['fields']);
            $value = $validated[0] ?? [];
            if ($index === null) {
                $records[] = $value;
            } else {
                $records[$index] = $value;
            }
            $this->data->writeRecords($name, $records, $this->session->user());
        } catch (Throwable $e) {
            $rawRecord = $index !== null ? ($records[$index] ?? null) : null;
            $record = is_array($rawRecord)
                ? $this->fields->displayValues(
                    $list['configured'],
                    array_replace($this->fields->emptyValues($list['configured']), $rawRecord),
                )
                : $this->fields->emptyValues($list['configured']);
            return $this->render('data/record_form.twig', $this->dataRecordContext(
                $name,
                $record,
                $list['fields'],
                $list['configured'],
                $index,
                $index === null ? $this->url('data/record_new') : $this->url('data/record_edit'),
                $this->fieldErrors($e),
            ), 400);
        }
        $recordIndex = $index ?? count($records) - 1;
        $this->session->flash('success', $this->translate('dataSaved'));
        return $this->saveCloseRequested($request)
            ? $this->redirect('data/edit', ['name' => $name, 'mode' => 'records'])
            : $this->redirect('data/record_edit', ['name' => $name, 'index' => $recordIndex]);
    }

    private function recordIndex(ServerRequestInterface $request): ?int
    {
        $raw = $this->body($request)['index'] ?? $this->query($request)['index'] ?? null;
        if (is_int($raw)) {
            return $raw >= 0 ? $raw : null;
        }
        return is_string($raw) && ctype_digit($raw) ? (int)$raw : null;
    }

    /**
     * @return array{records: array<int, mixed>, configured: array<string, mixed>, fields: array<string, mixed>}|ResponseInterface
     */
    private function dataList(string $name): array|ResponseInterface
    {
        $configured = $this->fields->dataFields($name);
        $fields = $this->localizeFields($this->fields->withItems($configured, $this->imageFiles()));
        $content = $this->data->read($name);
        if ($content === null) {
            return $this->error($this->translate('dataNotFound'), 404);
        }
        if ($fields === []) {
            return $this->error($this->translate('notRecordList'), 400);
        }
        try {
            $parsed = $this->data->parse($name, $content);
        } catch (Throwable) {
            $key = str_ends_with(strtolower($name), '.json') ? 'invalidJson' : 'invalidYaml';
            return $this->error($this->translate($key), 400);
        }
        if (!is_array($parsed) || !array_is_list($parsed)) {
            return $this->error($this->translate('notRecordList'), 400);
        }
        return ['records' => $parsed, 'configured' => $configured, 'fields' => $fields];
    }

    /**
     * @param array<int, mixed> $parsed
     * @param array<string, array<string, mixed>> $configured
     * @return array<string, mixed>
     */
    private function dataRecordListContext(string $name, array $parsed, array $configured): array
    {
        $empty = $this->fields->emptyValues($configured);
        $records = [];
        foreach ($parsed as $index => $record) {
            if (!is_array($record)) {
                continue;
            }
            $display = $this->fields->displayValues($configured, array_replace($empty, $record));
            $label = '#' . ($index + 1);
            foreach ($display as $value) {
                if (is_scalar($value) && trim((string)$value) !== '') {
                    $label = (string)$value;
                    break;
                }
            }
            $records[] = ['index' => $index, 'label' => $label];
        }
        return [
            'name' => $name,
            'records' => $records,
            'backups' => $this->data->backups($name),
            'backupRestoreUrl' => $this->url('data/restore_backup'),
            'backupHidden' => ['name' => $name],
        ];
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, array<string, mixed>> $fields
     * @param array<string, array<string, mixed>> $configured
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    private function dataRecordContext(string $name, array $record, array $fields, array $configured, ?int $index, string $action, array $errors = []): array
    {
        return [
            'name' => $name,
            'record' => $record,
            'fields' => $fields,
            'configured' => $configured,
            'fieldGroups' => $this->groupLabels(),
            'errors' => $errors,
            'action' => $action,
            'index' => $index,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $records
     * @param array<string, array<string, mixed>> $fields
     * @param array<string, mixed> $configured
     * @param array<string, string> $errors
     * @return array<string, mixed>
     */
    private function dataContext(
        string $name,
        array $records,
        string $raw,
        array $fields,
        array $configured,
        array $errors = [],
    ): array {
        return [
            'name' => $name,
            'records' => $records,
            'raw' => $raw,
            'fields' => $fields,
            'configured' => $configured,
            'emptyRecord' => $this->fields->emptyValues($configured),
            'fieldGroups' => $this->groupLabels(),
            'errors' => $errors,
            'action' => $this->url('data/edit'),
            'backups' => $name !== '' ? $this->data->backups($name) : [],
            'backupRestoreUrl' => $this->url('data/restore_backup'),
            'backupHidden' => ['name' => $name],
        ];
    }

    /**
     * @param array<int, mixed> $parsed
     * @param array<string, array<string, mixed>> $configured
     * @return array<int, array<string, mixed>>
     */
    private function recordsFromYaml(array $parsed, array $configured): array
    {
        $empty = $this->fields->emptyValues($configured);
        $records = [];
        foreach ($parsed as $record) {
            if (is_array($record)) {
                $records[] = $this->fields->displayValues($configured, array_replace($empty, $record));
            }
        }
        return $records;
    }

    /**
     * @param array<int, mixed> $posted
     * @param array<string, array<string, mixed>> $configured
     * @param array<string, array<string, mixed>> $fields
     * @return array<int, array<string, mixed>>
     */
    private function postedRecords(array $posted, array $configured, array $fields): array
    {
        $records = [];
        foreach ($posted as $record) {
            if (!is_array($record)) {
                continue;
            }
            $values = $this->fields->values($fields, $record);
            $extra = $this->decodeMap($record['__extra'] ?? []);
            $records[] = array_replace($values, $extra);
        }
        return $records;
    }

    /** @return array<string, mixed> */
    private function decodeMap(mixed $posted): array
    {
        $result = [];
        if (!is_array($posted)) {
            return $result;
        }
        foreach ($posted as $key => $value) {
            if (!is_string($key) || $key === '') {
                continue;
            }
            $json = is_scalar($value) ? (string)$value : '';
            try {
                $result[$key] = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            } catch (Throwable) {
                $result[$key] = $json;
            }
        }
        return $result;
    }

    private function dataRename(ServerRequestInterface $request): ResponseInterface
    {
        $name = (string)($this->query($request)['name'] ?? $this->body($request)['name'] ?? '');

        if ($request->getMethod() === 'GET') {
            try {
                $exists = $this->data->read($name) !== null;
            } catch (Throwable) {
                $exists = false;
            }
            if (!$exists) {
                return $this->error($this->translate('dataNotFound'), 404);
            }
            return $this->render('data/rename.twig', [
                'name' => $name,
                'baseName' => pathinfo($name, PATHINFO_FILENAME),
                'extension' => pathinfo($name, PATHINFO_EXTENSION),
                'action' => $this->url('data/rename'),
            ]);
        }

        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $body = $this->body($request);
        $name = is_string($body['name'] ?? null) ? $body['name'] : $name;
        $newBase = trim(is_string($body['newName'] ?? null) ? $body['newName'] : '');
        $names = array_column($this->data->all(), 'name');
        if (!in_array($name, $names, true)) {
            return $this->error($this->translate('dataNotFound'), 400);
        }
        if (preg_match('/^[a-z0-9][a-z0-9_-]*$/', $newBase) !== 1) {
            return $this->error($this->translate('invalidDataName'), 400);
        }
        $newName = $newBase . '.' . pathinfo($name, PATHINFO_EXTENSION);
        if ($newName !== $name && in_array($newName, $names, true)) {
            return $this->error($this->translate('dataNameExists'), 400);
        }

        try {
            $this->dataSchema->renameSchema($name, $newName);
            $this->data->rename($name, $newName);
        } catch (Throwable $e) {
            return $this->error($this->translateException($e), 400);
        }
        $this->session->flash('success', $this->translate('dataRenamed'));
        return $this->redirect('data/index');
    }

    private function dataDelete(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        try {
            $this->data->delete((string)($this->body($request)['name'] ?? ''), $this->session->user());
        } catch (Throwable $e) {
            return $this->error($this->translateException($e), 400);
        }
        $this->session->flash('success', $this->translate('dataTrashed'));
        return $this->redirect('data/index');
    }

    private function dataRestoreBackup(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $body = $this->body($request);
        $name = is_string($body['name'] ?? null) ? $body['name'] : '';
        try {
            $this->data->restoreBackup($name, (string)($body['backup'] ?? ''), $this->session->user());
        } catch (Throwable $e) {
            return $this->error($this->translateException($e), 400);
        }
        $this->session->flash('success', $this->translate('backupRestored'));
        return $this->redirect('data/edit', ['name' => $name]);
    }

    private function trashAction(ServerRequestInterface $request, string $action): ResponseInterface
    {
        return match ($action) {
            'index' => $this->trashIndex(),
            'restore' => $this->trashRestore($request),
            'purge' => $this->trashPurge($request, false),
            'purge_all' => $this->trashPurge($request, true),
            default => $this->error($this->translate('notFound'), 404),
        };
    }

    private function trashIndex(): ResponseInterface
    {
        $this->safety->purgeExpired($this->trashRetentionDays);
        return $this->render('trash/index.twig', [
            'entries' => $this->restorableTrashEntries(),
        ]);
    }

    /**
     * Restoring a trash entry undoes a deletion, so it requires the delete
     * permission of the entry's area (on top of `trash.update`); purging
     * permanently stays behind `trash.delete` (route gate).
     *
     * @param array{type: string} $entry
     */
    private function canRestoreTrashEntry(array $entry): bool
    {
        return match ($entry['type']) {
            'page' => $this->session->can('pages.delete'),
            'media' => $this->session->can('media.delete'),
            'data' => $this->session->can('data.record.delete'),
            default => false,
        };
    }

    /** @return array<int, array{id: string, type: string, original: string, name: string, isDir: bool, deletedAt: string, deletedBy: string}> */
    private function restorableTrashEntries(): array
    {
        return array_values(array_filter(
            $this->safety->entries(),
            fn(array $entry): bool => $this->canRestoreTrashEntry($entry),
        ));
    }

    private function trashRestore(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $trashId = (string)($this->body($request)['id'] ?? '');
        foreach ($this->safety->entries() as $entry) {
            if ($entry['id'] === $trashId && !$this->canRestoreTrashEntry($entry)) {
                return $this->error($this->translate('accessDenied'), 403);
            }
        }
        try {
            $restored = $this->safety->restore($trashId);
            if ($restored['type'] === 'page') {
                $this->pages->refresh($restored['restored']);
            }
        } catch (Throwable $e) {
            return $this->error($this->translateException($e), 400);
        }
        $this->session->flash('success', $this->translate('trashRestored'));
        return $this->redirect('trash/index');
    }

    private function trashPurge(ServerRequestInterface $request, bool $all): ResponseInterface
    {
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        try {
            if ($all) {
                foreach ($this->safety->entries() as $entry) {
                    $this->safety->purge($entry['id']);
                }
            } else {
                $this->safety->purge((string)($this->body($request)['id'] ?? ''));
            }
        } catch (Throwable $e) {
            return $this->error($this->translateException($e), 400);
        }
        $this->session->flash('success', $this->translate('trashPurged'));
        return $this->redirect('trash/index');
    }

    /** @return array{isDir: bool, path: string}|null */
    private function mediaEntry(string $dir, string $name): ?array
    {
        $listing = $this->media->all($dir);
        $isDir = in_array($name, $listing['dirs'], true);
        $exists = $isDir;
        foreach ($listing['files'] as $listedFile) {
            $exists = $exists || $listedFile['name'] === $name;
        }
        if ($name === '' || !$exists) {
            return null;
        }
        return [
            'isDir' => $isDir,
            'path' => $dir === '' ? $name : $dir . '/' . $name,
        ];
    }

    private function mediaUpload(ServerRequestInterface $request, string $dir, bool $postTooLarge): ResponseInterface
    {
        $wantsJson = str_contains($request->getHeaderLine('Accept'), 'application/json');
        if ($postTooLarge) {
            if ($wantsJson) {
                return $this->jsonResponse(['files' => [], 'errors' => [$this->translate('fileTooLarge')]], 413);
            }
            $this->session->flash('danger', $this->translate('fileTooLarge'));
            return $this->mediaIndexRedirect($dir);
        }
        try {
            $uploadResult = $this->upload($dir, $request);
        } catch (\InvalidArgumentException $e) {
            if ($wantsJson) {
                return $this->jsonResponse(['files' => [], 'errors' => [$this->translateException($e)]], 422);
            }
            throw $e;
        }
        if ($wantsJson) {
            $fileIcon = $this->fileIcon(...);
            $files = array_map(
                fn(string $path): array => [
                    'name' => basename($path),
                    'path' => $path,
                    'icon' => $fileIcon($path),
                ],
                $uploadResult['files'] ?? [],
            );
            return $this->jsonResponse(
                ['files' => $files, 'errors' => $uploadResult['errors']],
                $uploadResult['errors'] === [] ? 200 : 422,
            );
        }
        if ($uploadResult['uploaded'] > 0) {
            $this->session->flash('success', $this->translate('uploadSuccess'));
        }
        if ($uploadResult['errors'] !== []) {
            $this->session->flash(
                'danger',
                $this->translate('uploadErrors') . ' ' . implode(', ', $uploadResult['errors']) . '.',
            );
        }
        return $this->mediaIndexRedirect($dir);
    }

    private function mediaIndex(ServerRequestInterface $request, string $dir): ResponseInterface
    {
        $listing = $this->media->all($dir);
        $query = trim((string)($this->query($request)['q'] ?? ''));
        if ($query !== '') {
            $listing['dirs'] = array_values(array_filter(
                $listing['dirs'],
                static fn(string $name): bool => mb_stripos($name, $query) !== false,
            ));
            $listing['files'] = array_values(array_filter(
                $listing['files'],
                static fn(array $file): bool => mb_stripos((string)$file['name'], $query) !== false,
            ));
        }
        $uploadMaxSize = $this->uploadMaxSize();
        $uploadPostMaxSize = $this->uploadPostMaxSize();
        return $this->render('media/index.twig', [
            'dir' => $dir,
            'query' => $query,
            'clipboard' => $this->session->mediaClipboard(),
            'uploadMaxSize' => $uploadMaxSize,
            'uploadPostMaxSize' => $uploadPostMaxSize,
        ] + $listing);
    }

    private function mediaRename(ServerRequestInterface $request, string $dir): ResponseInterface
    {
        if ($request->getMethod() === 'GET') {
            $name = (string)($this->query($request)['name'] ?? '');
            $entry = $this->mediaEntry($dir, $name);
            if ($entry === null) {
                return $this->error($this->translate('notFound'), 404);
            }
            $actionUrl = $this->url('media/rename');
            return $this->render('media/rename.twig', [
                'dir' => $dir,
                'name' => $name,
                'isDir' => $entry['isDir'],
                'action' => $actionUrl,
            ]);
        }
        $this->media->rename(
            $dir,
            (string)($this->body($request)['name'] ?? ''),
            (string)($this->body($request)['newName'] ?? ''),
        );
        $this->session->flash('success', $this->translate('mediaRenamed'));
        return $this->mediaIndexRedirect($dir);
    }

    private function mediaReferences(ServerRequestInterface $request, string $dir): ResponseInterface
    {
        if ($request->getMethod() !== 'GET') {
            return $this->error($this->translate('notFound'), 404);
        }
        $name = (string)($this->query($request)['name'] ?? '');
        $entry = $this->mediaEntry($dir, $name);
        if ($entry === null) {
            return $this->error($this->translate('notFound'), 404);
        }

        return $this->render('media/references.twig', [
            'dir' => $dir,
            'name' => $name,
            'isDir' => $entry['isDir'],
            'path' => $entry['path'],
            'references' => $this->media->references($entry['path']),
        ]);
    }

    private function mediaAction(ServerRequestInterface $request, string $action): ResponseInterface
    {
        // An oversized POST body is discarded by PHP including the CSRF token;
        // the upload case below then reports the size problem instead of a 403.
        $postTooLarge = $action === 'upload' && $this->exceedsPostSizeLimit($request);
        if (
            $action !== 'index'
            && !($action === 'rename' && $request->getMethod() === 'GET')
            && !($action === 'references' && $request->getMethod() === 'GET')
            && !$postTooLarge
        ) {
            if (!$this->isPostWithValidCsrf($request)) {
                return $this->error($this->translate('invalidCsrf'), 403);
            }
        }
        $dir = (string)($this->body($request)['dir'] ?? $this->query($request)['dir'] ?? '');
        try {
            switch ($action) {
                case 'index':
                    return $this->mediaIndex($request, $dir);
                case 'folder':
                    $this->media->createFolder($dir, (string)($this->body($request)['name'] ?? ''));
                    $this->session->flash('success', $this->translate('folderCreated'));
                    return $this->mediaIndexRedirect($dir);
                case 'upload':
                    return $this->mediaUpload($request, $dir, $postTooLarge);
                case 'delete':
                    $this->media->delete($dir, (string)($this->body($request)['name'] ?? ''), $this->session->user());
                    $this->session->flash('success', $this->translate('mediaTrashed'));
                    return $this->mediaIndexRedirect($dir);
                case 'references':
                    return $this->mediaReferences($request, $dir);
                case 'rename':
                    return $this->mediaRename($request, $dir);
                case 'clipboard':
                    $mode = (string)($this->body($request)['mode'] ?? '');
                    if ($mode === 'cut' || $mode === 'copy') {
                        $clipName = (string)($this->body($request)['name'] ?? '');
                        $isDir = in_array($clipName, $this->media->all($dir)['dirs'], true);
                        $this->session->setMediaClipboard($dir, $clipName, $mode, $isDir);
                    } else {
                        $this->session->clearMediaClipboard();
                    }
                    return $this->mediaIndexRedirect($dir);
                case 'paste':
                    $clipboard = $this->session->mediaClipboard();
                    if ($clipboard === null) {
                        throw new \InvalidArgumentException('Media clipboard is empty.');
                    }
                    $targetName = (string)($this->body($request)['targetName'] ?? $clipboard['name']);
                    if ($clipboard['mode'] === 'cut') {
                        $target = ($dir === '' ? '' : $dir . '/') . $targetName;
                        $this->media->move($clipboard['dir'], $clipboard['name'], $target);
                        $this->session->clearMediaClipboard();
                        $this->session->flash('success', $this->translate('mediaMoved'));
                    } else {
                        $this->media->copy($clipboard['dir'], $clipboard['name'], $dir, $targetName);
                        $this->session->flash('success', $this->translate('mediaCopied'));
                    }
                    return $this->mediaIndexRedirect($dir);
                default:
                    return $this->error($this->translate('notFound'), 404);
            }
        } catch (Throwable $e) {
            return $this->error($this->translateException($e), 400);
        }
    }

    private function exceedsPostSizeLimit(ServerRequestInterface $request): bool
    {
        $length = $request->getHeaderLine('Content-Length');
        if ($length === '' || !ctype_digit($length)) {
            return false;
        }
        return (int)$length > $this->parseIniSize((string)ini_get('post_max_size'));
    }

    /**
     * Effective per-file upload limit in bytes: the smallest of the app
     * limit (when enabled) and the PHP ini limits, as enforced by
     * MediaService::upload() plus the SAPI layer above it.
     */
    private function uploadMaxSize(): int
    {
        $limits = [
            $this->parseIniSize((string)ini_get('upload_max_filesize')),
            $this->parseIniSize((string)ini_get('post_max_size')),
        ];
        $appLimit = $this->config->getAsInt('plugins.admin.mediaMaxSize');
        if ($appLimit > 0) {
            $limits[] = $appLimit;
        }
        return min($limits);
    }

    /**
     * Total request limit (post_max_size) in bytes for multi-file
     * uploads, or 0 when unlimited.
     */
    private function uploadPostMaxSize(): int
    {
        $size = $this->parseIniSize((string)ini_get('post_max_size'));
        return $size === PHP_INT_MAX ? 0 : $size;
    }

    private function parseIniSize(string $value): int
    {
        $value = trim($value);
        $bytes = (int)$value;
        if ($bytes <= 0) {
            return PHP_INT_MAX;
        }
        $factor = match (strtolower(substr($value, -1))) {
            'g' => 1024 * 1024 * 1024,
            'm' => 1024 * 1024,
            'k' => 1024,
            default => 1,
        };
        if ($bytes > intdiv(PHP_INT_MAX, $factor)) {
            return PHP_INT_MAX;
        }
        return $bytes * $factor;
    }

    /** @return array{uploaded: int, errors: array<int, string>} */
    private function upload(string $dir, ServerRequestInterface $request): array
    {
        $uploaded = $request->getUploadedFiles()['files'] ?? null;
        if ($uploaded instanceof UploadedFileInterface) {
            $uploaded = [$uploaded];
        }
        if (!is_array($uploaded) || $uploaded === []) {
            throw new \InvalidArgumentException('No file uploaded.');
        }
        $overwrite = ($this->body($request)['overwrite'] ?? '') === '1';
        $result = ['uploaded' => 0, 'errors' => [], 'files' => []];
        foreach ($uploaded as $file) {
            if (!$file instanceof UploadedFileInterface) {
                continue;
            }
            try {
                $name = $this->media->upload($dir, $file, $overwrite, $this->session->user());
                $result['uploaded']++;
                $result['files'][] = $dir === '' ? $name : $dir . '/' . $name;
            } catch (Throwable $exception) {
                $clientName = (string)$file->getClientFilename();
                $result['errors'][] = ($clientName === '' ? 'file' : $clientName)
                    . ' (' . $this->translateException($exception) . ')';
            }
        }
        return $result;
    }

    private function toolsAction(ServerRequestInterface $request, string $action): ResponseInterface
    {
        if ($action === 'index') {
            return $this->render('tools/index.twig', array_replace([
                'files' => $this->tools->dataFiles(),
                'allValue' => ToolsService::REFORMAT_ALL,
            ], $this->systemContext()));
        }
        if (!$this->isPostWithValidCsrf($request)) {
            return $this->error($this->translate('invalidCsrf'), 403);
        }
        $body = $this->body($request);
        try {
            if ($action === 'reformat') {
                $name = (string)($body['name'] ?? '');
                if ($name === ToolsService::REFORMAT_ALL) {
                    $this->tools->reformatAll();
                    $messageKey = 'allDataReformatted';
                } else {
                    $this->tools->reformat($name);
                    $messageKey = 'dataReformatted';
                }
            } elseif ($action === 'clear' || $action === 'cache' || $action === 'twig_cache') {
                $target = $action === 'clear'
                    ? (string)($body['target'] ?? 'all')
                    : ($action === 'cache' ? 'system' : 'twig');
                if (!in_array($target, ToolsService::CLEAR_TARGETS, true)) {
                    return $this->error($this->translate('invalidCacheTarget'), 400);
                }
                $this->tools->clear($target);
                $messageKey = [
                    'system' => 'cacheCleared',
                    'twig' => 'twigCacheCleared',
                    'images' => 'imageCacheCleared',
                    'assets' => 'assetsCleared',
                    'all' => 'allCachesCleared',
                ][$target];
            } else {
                return $this->error($this->translate('notFound'), 404);
            }
        } catch (Throwable $e) {
            return $this->error($this->translateException($e), 400);
        }
        $this->session->flash('success', $this->translate($messageKey));
        return $this->redirect('tools/index');
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context, int $status = 200): ResponseInterface
    {
        $flashes = $this->session->takeFlashes();
        $username = $this->session->user();
        $profile = $this->session->profile();
        $displayName = trim($profile['firstName'] . ' ' . $profile['lastName']);
        $context = array_replace([
            'urls' => $this->urls(),
            'user' => $username,
            'userRole' => $profile['role'],
            'userAvatar' => $this->userAvatarUrl($profile['avatar']),
            'userInitials' => $this->userInitials($profile, $username),
            'userDisplayName' => $displayName,
            'csrfToken' => $this->session->csrfToken(),
            'active' => $this->activeSection,
            'adminLanguage' => $this->currentLanguage,
            'adminLanguages' => Languages::all(),
            'version' => Application::VERSION_SEMVER,
        ], $context);
        $inlineAlerts = $context['alerts'] ?? [];
        $context['alerts'] = array_merge(array_reverse($flashes), is_array($inlineAlerts) ? $inlineAlerts : []);
        $commonError = $context['errors']['common'] ?? null;
        if (is_string($commonError) && $commonError !== '') {
            $context['alerts'] = array_merge(
                [['type' => 'danger', 'message' => $commonError]],
                $context['alerts'],
            );
        }
        $content = $this->twigRenderer->renderTemplate('@plugin/admin/templates/' . $template, $context);
        $response = $this->responseFactory->createResponse($status);
        $response->getBody()->write($content);
        return $response->withHeader('Content-Type', 'text/html; charset=utf-8');
    }

    private function saveCloseRequested(ServerRequestInterface $request): bool
    {
        return ($this->body($request)['save_close'] ?? '') === '1';
    }

    /** @param array<string, string|int> $params */
    private function redirect(string $route, array $params = []): ResponseInterface
    {
        $url = $this->url($route);
        if ($params !== []) {
            $url .= '?' . http_build_query($params);
        }
        return $this->responseFactory
            ->createResponse(303)
            ->withHeader('Location', $url);
    }

    private function error(string $message, int $status): ResponseInterface
    {
        return $this->render('error.twig', [
            'message' => $message,
            'status' => $status,
        ], $status);
    }

    /** @return array<string, string> */
    private function urls(): array
    {
        $urls = [];
        foreach (['index', 'login', 'logout', 'language', 'password', 'pages/index', 'pages/new', 'pages/edit', 'pages/move', 'pages/delete', 'fields/index', 'fields/new', 'fields/edit', 'fields/delete', 'layouts/index', 'layouts/new', 'layouts/edit', 'layouts/delete', 'types/index', 'types/new', 'types/edit', 'types/delete', 'contenttypes/index', 'contenttypes/new', 'contenttypes/edit', 'contenttypes/delete', 'users/index', 'users/new', 'users/edit', 'users/delete', 'data/index', 'data/remove_orphan', 'data/create_empty', 'data/edit_orphan', 'data/new', 'data/edit', 'data/rename', 'data/delete', 'data/record_new', 'data/record_edit', 'data/record_delete', 'media/index', 'media/folder', 'media/upload', 'media/delete', 'media/rename', 'media/references', 'media/clipboard', 'media/paste', 'tools/index', 'tools/clear', 'tools/cache', 'tools/twig_cache', 'tools/reformat', 'trash/index', 'trash/restore', 'trash/purge', 'trash/purge_all', 'pages/restore_backup', 'data/restore_backup'] as $route) {
            $urls[str_replace('/', '_', $route)] = $this->url($route);
        }
        $urls['frontend'] = $this->urlManager->createUrl('');
        return $urls;
    }

    private function url(string $route): string
    {
        return $this->urlManager->createUrl('admin/' . $route);
    }

    private function body(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();
        return is_array($body) ? $body : [];
    }

    private function query(ServerRequestInterface $request): array
    {
        return $request->getQueryParams();
    }

    private function id(ServerRequestInterface $request): string
    {
        return (string)($this->query($request)['id'] ?? $this->body($request)['id'] ?? '');
    }

    private function isCsrfValid(ServerRequestInterface $request): bool
    {
        return $this->session->isCsrfValid($this->body($request)['_csrf'] ?? null);
    }

    private function isPostWithValidCsrf(ServerRequestInterface $request): bool
    {
        return $request->getMethod() === 'POST' && $this->isCsrfValid($request);
    }

    public function onLayoutRendered(LayoutRenderedEvent $event): void
    {
        if (!$this->frontendBar) {
            return;
        }
        if (!$this->session->hasSessionCookie()) {
            return;
        }
        $this->session->start();
        $this->applyLanguage();
        if (!$this->session->isLoggedIn()) {
            return;
        }
        $content = $event->getContent();
        if (!str_contains($content, '</body>')) {
            return;
        }
        [$route] = $this->urlManager->parseRequest();
        $page = $this->pageRepository->findAll()->getItem($route);
        $edit = '';
        if ($page !== null && $page->getId() !== '' && $this->session->can('pages.update')) {
            $edit = '<a class="admin-icon-label" href="' . htmlspecialchars($this->url('pages/edit') . '?id=' . urlencode($page->getId()), ENT_QUOTES) . '">'
                . $this->icon('edit') . $this->translate('editPage') . '</a>';
        }
        $bar = '<div class="admin-bar"><a class="admin-icon-label" href="' . htmlspecialchars($this->url('index'), ENT_QUOTES) . '">'
            . $this->icon('pages') . $this->translate('admin') . '</a>'
            . $edit . '<form method="post" action="' . htmlspecialchars($this->url('logout'), ENT_QUOTES) . '" class="admin-logout">'
            . '<input type="hidden" name="_csrf" value="' . htmlspecialchars($this->session->csrfToken(), ENT_QUOTES) . '">'
            . '<button type="submit" class="admin-icon-label">' . $this->icon('logout') . $this->translate('logout') . '</button></form></div>';
        // Frontend layouts do not load admin.css, so ship the bar styles inline.
        $style = '<style>'
            . '.admin-bar{position:fixed;right:1rem;bottom:1rem;display:flex;align-items:center;gap:.75rem;padding:.5rem .75rem;background:#1f2d3d;color:#fff;border-radius:6px;box-shadow:0 4px 12px rgb(0 0 0 / 25%);font:13px/1.45 system-ui,sans-serif;z-index:9999}'
            . '.admin-bar a,.admin-bar button{display:inline-flex;align-items:center;gap:.5rem;color:#fff;text-decoration:none}'
            . '.admin-bar a:hover,.admin-bar a:focus{text-decoration:underline}'
            . '.admin-bar form{margin:0}'
            . '.admin-bar button{border:0;background:none;cursor:pointer;font:inherit;padding:0}'
            . '.admin-bar .admin-icon{width:1em;height:1em;flex:none;vertical-align:-.15em;pointer-events:none}'
            . '</style>';
        $content = str_ireplace('</head>', $style . '</head>', $content, $headCount);
        if ($headCount === 0) {
            $bar = $style . $bar;
        }
        $event->setContent(str_ireplace('</body>', $bar . '</body>', $content));
    }
}
