<?php

declare(strict_types=1);

namespace JambageCom\TslibFetce\ContentObject;

use Psr\Http\Message\ServerRequestInterface;

use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MathUtility;

use TYPO3\CMS\Frontend\ContentObject\AbstractContentObject;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Contains SEARCHRESULT class object for TYPO3 v14.
 */
class SearchResultContentObject extends AbstractContentObject
{
    public function __construct(
        private readonly Context $context,
        private readonly ConnectionPool $connectionPool,
        private readonly PageRepository $pageRepository,
    ) {}

    /**
     * Rendering the cObject, SEARCHRESULT
     *
     * @param array $conf Array of TypoScript properties
     * @return string Output
     */
    public function render($conf = []): string
    {
        $request = $this->cObj->getRequest();
        $params = $this->getSearchParams($request);
        $sword = trim((string)($params['sword'] ?? ''));

        if ($sword === '') {
            return $this->renderNoResult($conf);
        }

        $allowedCols = $this->parseAllowedCols((string)($conf['allowedCols'] ?? ''));
        $scols = (string)($params['scols'] ?? '');
        $searchTablesAndFields = $this->filterSearchCols($allowedCols, $scols);

        if ($searchTablesAndFields === []) {
            return $this->renderNoResult($conf);
        }

        $range = isset($conf['range']) ? MathUtility::forceIntegerInRange((int)$conf['range'], 1, 500, 20) : 20;
        $pointer = MathUtility::forceIntegerInRange((int)($params['spointer'] ?? 0), 0, 10000, 0);
        $stype = (string)($params['stype'] ?? 'L0');

        $allResults = $this->executeSearch($sword, $searchTablesAndFields, $stype, $conf, $request);
        $totalCount = count($allResults);

        if ($totalCount === 0) {
            return $this->renderNoResult($conf);
        }

        $slicedResults = array_slice($allResults, $pointer * $range, $range);
        $resultOutput = $this->renderResultRows($slicedResults, $sword, $conf);
        $output = $this->renderLayout($resultOutput, $totalCount, $pointer, $range, $sword, $scols, $stype, $conf);

        if (isset($conf['stdWrap.'])) {
            $output = $this->cObj->stdWrap($output, $conf['stdWrap.']);
        }

        return $output;
    }

    /**
     * Extracts search parameters from POST body or GET query params.
     */
    protected function getSearchParams(ServerRequestInterface $request): array
    {
        $parsedBody = $request->getParsedBody();
        $queryParams = $request->getQueryParams();

        return array_merge(
            is_array($queryParams) ? $queryParams : [],
            is_array($parsedBody) ? $parsedBody : []
        );
    }

    /**
     * Parses allowedCols string like "pages.title-subtitle : tt_content.header-bodytext"
     *
     * @return array<string, list<string>>
     */
    protected function parseAllowedCols(string $allowedColsString): array
    {
        $result = [];
        $tableParts = GeneralUtility::trimExplode(':', $allowedColsString, true);
        foreach ($tableParts as $tablePart) {
            if (!str_contains($tablePart, '.')) {
                continue;
            }
            [$table, $fieldsStr] = explode('.', $tablePart, 2);
            $table = trim($table);
            $fields = GeneralUtility::trimExplode('-', $fieldsStr, true);
            if ($table !== '' && $fields !== []) {
                $result[$table] = $fields;
            }
        }
        return $result;
    }

    /**
     * Filters allowed columns against submitted 'scols' parameter.
     *
     * @param array<string, list<string>> $allowedCols
     * @return array<string, list<string>>
     */
    protected function filterSearchCols(array $allowedCols, string $scols): array
    {
        if ($scols === '') {
            return $allowedCols;
        }
        $requested = $this->parseAllowedCols($scols);
        $filtered = [];
        foreach ($requested as $table => $fields) {
            if (!isset($allowedCols[$table])) {
                continue;
            }
            $validFields = array_values(array_intersect($allowedCols[$table], $fields));
            if ($validFields !== []) {
                $filtered[$table] = $validFields;
            }
        }
        return $filtered !== [] ? $filtered : $allowedCols;
    }

    /**
     * Executes the database search across allowed tables and fields.
     *
     * @param array<string, list<string>> $searchTablesAndFields
     * @return list<array<string, mixed>>
     */
    protected function executeSearch(
        string $sword,
        array $searchTablesAndFields,
        string $stype,
        array $conf,
        ServerRequestInterface $request
    ): array {
        $pageInformation = $request->getAttribute('frontend.page.information');
        $rootPageId = $pageInformation !== null ? $pageInformation->getId() : 0;
        $pageIds = $this->getSearchPageIds($rootPageId, $stype);
        if ($pageIds === []) {
            return [];
        }

        $languageId = (int)$this->context->getPropertyFromAspect('language', 'id', 0);
        $words = GeneralUtility::trimExplode(' ', $sword, true);
        if ($words === []) {
            return [];
        }

        $results = [];
        foreach ($searchTablesAndFields as $table => $fields) {
            if (!isset($GLOBALS['TCA'][$table]['columns'])) {
                continue;
            }
            $validFields = array_filter(
                $fields,
                static fn(string $field): bool => isset($GLOBALS['TCA'][$table]['columns'][$field])
            );
            if ($validFields === []) {
                continue;
            }

            $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
            $queryBuilder->setRestrictions(GeneralUtility::makeInstance(FrontendRestrictionContainer::class));
            $queryBuilder->select('*')->from($table);

            if ($table === 'pages') {
                $queryBuilder->andWhere(
                    $queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($pageIds, Connection::PARAM_INT_ARRAY))
                );
            } else {
                $queryBuilder->andWhere(
                    $queryBuilder->expr()->in('pid', $queryBuilder->createNamedParameter($pageIds, Connection::PARAM_INT_ARRAY))
                );
            }

            $languageField = (string)($conf['languageField.'][$table] ?? ($GLOBALS['TCA'][$table]['ctrl']['languageField'] ?? ''));
            if ($languageField !== '' && isset($GLOBALS['TCA'][$table]['columns'][$languageField])) {
                $queryBuilder->andWhere(
                    $queryBuilder->expr()->in(
                        $languageField,
                        $queryBuilder->createNamedParameter([-1, $languageId], Connection::PARAM_INT_ARRAY)
                    )
                );
            }

            foreach ($words as $word) {
                $likePattern = '%' . $queryBuilder->escapeLikeWildcards($word) . '%';
                $orConditions = [];
                foreach ($validFields as $field) {
                    $orConditions[] = $queryBuilder->expr()->like(
                        $field,
                        $queryBuilder->createNamedParameter($likePattern, Connection::PARAM_STR)
                    );
                }
                if ($orConditions !== []) {
                    $queryBuilder->andWhere($queryBuilder->expr()->or(...$orConditions));
                }
            }

            $rows = $queryBuilder->executeQuery()->fetchAllAssociative();
            foreach ($rows as $row) {
                $results[] = $this->normalizeResultRow($table, $row);
            }
        }

        return $results;
    }

    /**
     * Collects accessible page UIDs based on stype (L0 = current page + subpages, etc.).
     *
     * @return list<int>
     */
    protected function getSearchPageIds(int $startPageId, string $stype): array
    {
        if ($startPageId <= 0) {
            return [];
        }

        $depth = 99;
        if (str_starts_with($stype, 'L') && MathUtility::canBeInterpretedAsInteger(substr($stype, 1))) {
            $level = (int)substr($stype, 1);
            $depth = $level === 0 ? 99 : $level;
        }

        $ids = [$startPageId];
        $this->collectSubpageIds($startPageId, $depth, $ids);
        return array_values(array_unique($ids));
    }

    /**
     * Recursively collects visible subpage UIDs.
     *
     * @param list<int> $ids
     */
    protected function collectSubpageIds(int $parentUid, int $depth, array &$ids): void
    {
        if ($depth <= 0) {
            return;
        }

        $subPages = $this->pageRepository->getMenu($parentUid, 'uid,doktype,no_search');
        foreach ($subPages as $subPage) {
            $uid = (int)($subPage['uid'] ?? 0);
            if ($uid > 0 && empty($subPage['no_search'])) {
                $ids[] = $uid;
                $this->collectSubpageIds($uid, $depth - 1, $ids);
            }
        }
    }

    /**
     * Normalizes row keys to match classic SEARCHRESULT expectations (pages_title, tt_content_bodytext, uid).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    protected function normalizeResultRow(string $table, array $row): array
    {
        $normalized = $row;
        $pageId = $table === 'pages' ? (int)($row['uid'] ?? 0) : (int)($row['pid'] ?? 0);
        $normalized['uid'] = $pageId;

        if ($table === 'pages') {
            $normalized['pages_title'] = (string)($row['title'] ?? '');
            $normalized['tt_content_bodytext'] = (string)($row['abstract'] ?? $row['description'] ?? '');
        } else {
            $pageRecord = $pageId > 0 ? $this->pageRepository->getPage($pageId) : [];
            $normalized['pages_title'] = (string)($pageRecord['title'] ?? '');
            foreach ($row as $field => $value) {
                $normalized[$table . '_' . $field] = $value;
            }
            if (!isset($normalized['tt_content_bodytext'])) {
                $labelField = (string)($GLOBALS['TCA'][$table]['ctrl']['label'] ?? '');
                $normalized['tt_content_bodytext'] = $labelField !== '' ? (string)($row[$labelField] ?? '') : '';
            }
        }

        return $normalized;
    }

    /**
     * Renders each result row using TypoScript renderObj.
     *
     * @param list<array<string, mixed>> $rows
     */
    protected function renderResultRows(array $rows, string $sword, array $conf): string
    {
        if (!isset($conf['renderObj'], $conf['renderObj.'])) {
            return '';
        }

        $rowContentRenderer = GeneralUtility::makeInstance(ContentObjectRenderer::class);
        $rowContentRenderer->setRequest($this->cObj->getRequest());

        $output = '';
        foreach ($rows as $row) {
            $rowContentRenderer->start($row, 'pages');
            $renderedRow = $rowContentRenderer->cObjGetSingle((string)$conf['renderObj'], $conf['renderObj.'], 'renderObj');
            $renderedRow = preg_replace_callback(
                '/(<a\b[^>]*href=")([^"]+)(")/i',
                static function (array $matches) use ($sword): string {
                    $separator = str_contains($matches[2], '?') ? '&amp;' : '?';
                    return $matches[1] . $matches[2] . $separator . 'sword=' . rawurlencode($sword) . $matches[3];
                },
                $renderedRow
            ) ?? $renderedRow;
            $output .= $renderedRow;
        }

        return $output;
    }

    /**
     * Renders the surrounding search result layout with ###RESULT###, ###PREV### and ###NEXT### markers.
     */
    protected function renderLayout(
        string $resultOutput,
        int $totalCount,
        int $pointer,
        int $range,
        string $sword,
        string $scols,
        string $stype,
        array $conf
    ): string {
        $layout = isset($conf['layout'], $conf['layout.'])
            ? $this->cObj->cObjGetSingle((string)$conf['layout'], $conf['layout.'], 'layout')
            : '###RESULT###';

        $prevLabel = isset($conf['prev'])
            ? (isset($conf['prev.']) ? $this->cObj->cObjGetSingle((string)$conf['prev'], $conf['prev.'], 'prev') : (string)$conf['prev'])
            : 'Prev';
        $nextLabel = isset($conf['next'])
            ? (isset($conf['next.']) ? $this->cObj->cObjGetSingle((string)$conf['next'], $conf['next.'], 'next') : (string)$conf['next'])
            : 'Next';

        $prevLink = $pointer > 0
            ? $this->buildPaginationLink($prevLabel, $pointer - 1, $sword, $scols, $stype)
            : '';
        $nextLink = (($pointer + 1) * $range) < $totalCount
            ? $this->buildPaginationLink($nextLabel, $pointer + 1, $sword, $scols, $stype)
            : '';

        $from = ($pointer * $range) + 1;
        $to = min($totalCount, ($pointer + 1) * $range);
        return str_replace(
            ['###RESULT###', '###PREV###', '###NEXT###', '###FROM###', '###TO###', '###TOTAL###'],
            [$resultOutput, $prevLink, $nextLink, (string)$from, (string)$to, (string)$totalCount],
            $layout
        );
    }

    /**
     * Builds a pagination link preserving search parameters.
     */
    protected function buildPaginationLink(string $label, int $pointer, string $sword, string $scols, string $stype): string
    {
        $pageInformation = $this->cObj->getRequest()->getAttribute('frontend.page.information');
        $pageId = $pageInformation !== null ? $pageInformation->getId() : 0;

        $queryParams = [
            'sword' => $sword,
            'spointer' => $pointer,
        ];
        if ($scols !== '') {
            $queryParams['scols'] = $scols;
        }
        if ($stype !== '') {
            $queryParams['stype'] = $stype;
        }

        return $this->cObj->typoLink($label, [
            'parameter' => $pageId,
            'additionalParams' => '&' . http_build_query($queryParams),
        ]);
    }

    /**
     * Renders the noResultObj when no search term or no matches were found.
     */
    protected function renderNoResult(array $conf): string
    {
        if (isset($conf['noResultObj'], $conf['noResultObj.'])) {
            return $this->cObj->cObjGetSingle((string)$conf['noResultObj'], $conf['noResultObj.'], 'noResultObj');
        }
        return '';
    }
}

