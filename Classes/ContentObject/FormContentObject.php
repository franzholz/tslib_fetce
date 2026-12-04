<?php

declare(strict_types=1);

namespace JambageCom\TslibFetce\ContentObject;

use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Type\DocType;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MathUtility;

use TYPO3\CMS\Frontend\ContentObject\AbstractContentObject;
use TYPO3\CMS\Frontend\Typolink\LinkResultInterface;
use TYPO3\CMS\Frontend\Typolink\PageLinkBuilder;

use JambageCom\Div2007\Utility\HtmlUtility;

use JambageCom\TslibFetce\Utility\FormUtility;

/**
 * Contains FORM class object.
 */
class FormContentObject extends AbstractContentObject
{
    public function __construct(
        private readonly Context $context,
        private readonly PageRepository $pageRepository,
        private readonly PageLinkBuilder $pageLinkBuilder,
        private readonly PageRenderer $pageRenderer,
        private readonly HashService $hashService,
    ) {}

    /**
     * Builds a TypoLink to a certain page
     */
    protected function buildLinks(mixed $theRedirect, array $page, string $target): LinkResultInterface
    {
        $request = $this->cObj->getRequest();

        if (MathUtility::canBeInterpretedAsInteger($theRedirect)) {
            $targetPage = $this->pageRepository->getPage_noCheck((int)$theRedirect);
            if ($targetPage !== []) {
                $page = $targetPage;
            }
        }

        return $this->pageLinkBuilder->buildLink($page, [], $request, $target);
    }

    /**
     * Builds a TypoLink to a certain page
     */
    protected function buildActionLink(
        string &$actionTarget,
        array $page,
        mixed $theRedirect,
        string $target,
        mixed $formtype,
        LinkResultInterface $previousLinkedResult
    ): string {
        $linkedResult = null;
        $action = '';
        $actionTarget = '';
        $request = $this->cObj->getRequest();

        if (MathUtility::canBeInterpretedAsInteger($formtype)) {
            $targetPage = $this->pageRepository->getPage_noCheck((int)$formtype);
            if ($targetPage !== []) {
                $page = $targetPage;
            }
            $page['pagetype'] = '';
            $linkedResult = $this->pageLinkBuilder->buildLink($page, [], $request, $target);
        } elseif (!empty($formtype)) {
            $action = (string)$formtype;
        } elseif (MathUtility::canBeInterpretedAsInteger($theRedirect)) {
            $linkedResult = $previousLinkedResult;
        } else {
            $page['pagetype'] = '';
            $linkedResult = $this->pageLinkBuilder->buildLink($page, [], $request, $target);
        }

        if ($linkedResult instanceof LinkResultInterface) {
            $action = $linkedResult->getUrl();
            $actionTarget = $linkedResult->getTarget();
        }

        return $action;
    }

    /**
     * Rendering the cObject, FORM
     *
     * @param array $conf Array of TypoScript properties
     * @param array|string $formData Alternative formdata overriding whatever comes from TypoScript
     * @return string Output
     */
    public function render($conf = [], $formData = ''): string
    {
        $content = '';
        $xhtmlFix = HtmlUtility::determineXhtmlFix();
        $request = $this->cObj->getRequest();
        $pageInformation = $request->getAttribute('frontend.page.information');

        if (is_array($formData)) {
            $dataArray = $formData;
            $labelArray = [];
        } else {
            $data = '';
            if (isset($conf['data'])) {
                $data = isset($conf['data.'])
                    ? $this->cObj->stdWrap($conf['data'], $conf['data.'])
                    : $conf['data'];
            }
            $dataArray = [];
            if (trim((string)$data) !== '') {
                $data = str_replace(LF, '||', (string)$data);
                $dataArray = explode('||', $data);
            }

            if (isset($conf['dataArray.']) && is_array($conf['dataArray.'])) {
                $sortedKeyArray = ArrayUtility::filterAndSortByNumericKeys($conf['dataArray.'], true);
                $dataKey = 0;
                foreach ($sortedKeyArray as $theKey) {
                    $singleKeyArray = $conf['dataArray.'][$theKey . '.'] ?? null;
                    if (is_array($singleKeyArray)) {
                        $temp = [];
                        $label = '';
                        if (isset($singleKeyArray['label'])) {
                            $label = str_replace(':', '', (string)$singleKeyArray['label']);
                        }
                        $labelArray[$dataKey] = $label;
                        $label = '';
                        if (isset($singleKeyArray['label']) || isset($singleKeyArray['label.'])) {
                            $label = isset($singleKeyArray['label.'])
                                ? $this->cObj->stdWrap($singleKeyArray['label'] ?? '', $singleKeyArray['label.'])
                                : (string)$singleKeyArray['label'];
                        }
                        $temp[] = explode('|', (string)$label)[0];
                        $type = '';
                        if (isset($singleKeyArray['type']) || isset($singleKeyArray['type.'])) {
                            $type = isset($singleKeyArray['type.'])
                                ? $this->cObj->stdWrap($singleKeyArray['type'] ?? '', $singleKeyArray['type.'])
                                : (string)$singleKeyArray['type'];
                        }
                        $temp[] = explode('|', (string)$type)[0];
                        $required = '';
                        if (isset($singleKeyArray['required']) || isset($singleKeyArray['required.'])) {
                            $required = isset($singleKeyArray['required.'])
                                ? $this->cObj->stdWrap($singleKeyArray['required'] ?? '', $singleKeyArray['required.'])
                                : (string)$singleKeyArray['required'];
                        }
                        if ($required) {
                            $temp[1] = '*' . $temp[1];
                        }
                        $singleValue = '';
                        if (isset($singleKeyArray['value']) || isset($singleKeyArray['value.'])) {
                            $singleValue = isset($singleKeyArray['value.'])
                                ? $this->cObj->stdWrap($singleKeyArray['value'] ?? '', $singleKeyArray['value.'])
                                : (string)$singleKeyArray['value'];
                        }
                        $temp[] = explode('|', (string)$singleValue)[0];
                        if (
                            isset($singleKeyArray['valueArray.']) &&
                            is_array($singleKeyArray['valueArray.'])
                        ) {
                            $temp_accumulated = [];
                            foreach ($singleKeyArray['valueArray.'] as $singleKey => $singleKey_valueArray) {
                                if (is_array($singleKey_valueArray) && (int)$singleKey . '.' === (string)$singleKey) {
                                    $temp_valueArray = [];
                                    $valueArrayLabel = '';
                                    if (isset($singleKey_valueArray['label']) || isset($singleKey_valueArray['label.'])) {
                                        $valueArrayLabel = isset($singleKey_valueArray['label.'])
                                            ? $this->cObj->stdWrap($singleKey_valueArray['label'] ?? '', $singleKey_valueArray['label.'])
                                            : (string)$singleKey_valueArray['label'];
                                    }
                                    $temp_valueArray[] = explode('=', (string)$valueArrayLabel)[0];
                                    $selected = '';
                                    if (isset($singleKey_valueArray['selected']) || isset($singleKey_valueArray['selected.'])) {
                                        $selected = isset($singleKey_valueArray['selected.'])
                                            ? $this->cObj->stdWrap($singleKey_valueArray['selected'] ?? '', $singleKey_valueArray['selected.'])
                                            : (string)$singleKey_valueArray['selected'];
                                    }
                                    if ($selected) {
                                        $temp_valueArray[0] = '*' . $temp_valueArray[0];
                                    }
                                    $singleKeyValue = '';
                                    if (isset($singleKey_valueArray['value']) || isset($singleKey_valueArray['value.'])) {
                                        $singleKeyValue = isset($singleKey_valueArray['value.'])
                                            ? $this->cObj->stdWrap($singleKey_valueArray['value'] ?? '', $singleKey_valueArray['value.'])
                                            : (string)$singleKey_valueArray['value'];
                                    }
                                    $temp_valueArray[] = explode(',', (string)$singleKeyValue)[0];
                                    $temp_accumulated[] = implode('=', $temp_valueArray);
                                }
                            }
                            $temp[2] = implode(',', $temp_accumulated);
                        }
                        $specialEval = '';
                        if (isset($singleKeyArray['specialEval']) || isset($singleKeyArray['specialEval.'])) {
                            $specialEval = isset($singleKeyArray['specialEval.'])
                                ? $this->cObj->stdWrap($singleKeyArray['specialEval'] ?? '', $singleKeyArray['specialEval.'])
                                : (string)$singleKeyArray['specialEval'];
                        }
                        $temp[] = explode('|', (string)$specialEval)[0];
                        $dataArray[$dataKey] = implode('|', $temp);
                        $dataKey++;
                    }
                }
            }
        }

        $attachmentCounter = '';
        $hiddenfields = '';
        $fieldlist = [];
        $propertyOverride = [];
        $fieldname_hashArray = [];
        $counter = 0;
        $docType = $this->pageRenderer->getDocType();
        $xhtmlStrict = in_array($docType, [DocType::xhtmlStrict, DocType::xhtml11, DocType::xhtmlRdfa10], true);
        // Formname
        $formName = isset($conf['formName.'])
            ? $this->cObj->stdWrap($conf['formName'] ?? '', $conf['formName.'])
            : ($conf['formName'] ?? '');
        $formName = $this->cleanFormName((string)$formName);
        $dontXssArray = [];
        if (!empty($conf['dontXssFieldNames'])) {
            $dontXssArray = GeneralUtility::trimExplode(',', (string)$conf['dontXssFieldNames'], true);
        }
        $prefix = '';
        $fieldPrefix = '';
        if (isset($conf['fieldPrefix']) || isset($conf['fieldPrefix.'])) {
            $fieldPrefix = isset($conf['fieldPrefix.'])
                ? $this->cObj->stdWrap($conf['fieldPrefix'] ?? '', $conf['fieldPrefix.'])
                : (string)($conf['fieldPrefix'] ?? '');
            $prefix = $fieldPrefix !== '' ? $this->cleanFormName($fieldPrefix) : '';
        } else {
            $prefix = $formName;
        }

        foreach ($dataArray as $dataKey => $dataValue) {
            $counter++;
            $confData = [];
            if (is_array($dataValue)) {
                $parts = $dataValue;
                $isValidRow = true;
            } else {
                $dataValue = trim((string)$dataValue);
                $parts = explode('|', $dataValue);
                $isValidRow = $dataValue !== '' && strcspn($dataValue, '#/') > 0;
            }

            if ($isValidRow) {
                $part0 = (string)($parts[0] ?? '');
                $part1 = (string)($parts[1] ?? '');
                $removeXss = true;
                if (!empty($dontXssArray)) {
                    foreach ($dontXssArray as $fieldname) {
                        $search = '[' . $fieldname . ']';
                        if (str_contains($part1, $search)) {
                            $removeXss = false;
                            break;
                        }
                    }
                }
                // label:
                if ($removeXss) {
                    $confData['label'] = strip_tags(trim($part0), '<div><p><span><strong><a><br>');
                } else {
                    $confData['label'] = trim($part0);
                }
                // field:
                // field:
                $fParts = explode(',', $part1);
                $fParts[0] = trim($fParts[0]);
                if (str_starts_with($fParts[0], '*')) {
                    $confData['required'] = 1;
                    $fParts[0] = substr($fParts[0], 1);
                }
                $typeParts = explode('=', $fParts[0]);
                $confData['type'] = trim(strtolower(end($typeParts)));

                if (count($typeParts) === 1) {
                    $confData['fieldname'] = $this->cleanFormName((string)($labelArray[$dataKey] ?? $part0));
                    if (strtolower((string)preg_replace('/[^[:alnum:]]/', '', $confData['fieldname'])) === 'email') {
                        $confData['fieldname'] = 'email';
                    }
                    if (isset($fieldname_hashArray[md5($confData['fieldname'])])) {
                        $confData['fieldname'] .= '_' . $counter;
                    }
                    $fieldname_hashArray[md5($confData['fieldname'])] = $confData['fieldname'];
                    if ($confData['type'] === 'file') {
                        $confData['fieldname'] = 'attachment' . $attachmentCounter;
                        $attachmentCounter = (string)((int)$attachmentCounter + 1);
                    }
                } else {
                    $confData['fieldname'] = str_replace(' ', '_', trim($typeParts[0]));
                }

                $confData['fieldname'] = htmlspecialchars($confData['fieldname']);
                $wrapFieldName = '';
                if (isset($conf['wrapFieldName']) || isset($conf['wrapFieldName.'])) {
                    $wrapFieldName = isset($conf['wrapFieldName.'])
                        ? $this->cObj->stdWrap($conf['wrapFieldName'] ?? '', $conf['wrapFieldName.'])
                        : (string)($conf['wrapFieldName'] ?? '');
                }
                if ($wrapFieldName !== '') {
                    $confData['fieldname'] = $this->cObj->wrap($confData['fieldname'], $wrapFieldName);
                }
                $this->cObj->setCurrentVal($confData['fieldname']);
                $addParams = '';
                if (trim($confData['type']) !== '') {
                    if (isset($conf['params.'][$confData['type']]) || isset($conf['params.'][$confData['type'] . '.'])) {
                        $addParams = isset($conf['params.'][$confData['type'] . '.'])
                            ? trim((string)$this->cObj->stdWrap($conf['params.'][$confData['type']] ?? '', $conf['params.'][$confData['type'] . '.']))
                            : trim((string)$conf['params.'][$confData['type']]);
                    } else {
                        $addParams = isset($conf['params'])
                            ? trim((string)$this->cObj->stdWrap($conf['params'], $conf['params.'] ?? []))
                            : '';
                    }
                    if ($addParams !== '') {
                        $addParams = ' ' . $addParams;
                    }
                }
                $dontMd5FieldNames = isset($conf['dontMd5FieldNames.'])
                    ? $this->cObj->stdWrap($conf['dontMd5FieldNames'] ?? '', $conf['dontMd5FieldNames.'])
                    : ($conf['dontMd5FieldNames'] ?? '');

                if ($dontMd5FieldNames) {
                    $fName = $confData['fieldname'];
                } else {
                    $fName = md5($confData['fieldname']);
                }
                $accessibility = '';
                if (isset($conf['accessibility']) || isset($conf['accessibility.'])) {
                    $accessibility = isset($conf['accessibility.'])
                        ? $this->cObj->stdWrap($conf['accessibility'] ?? '', $conf['accessibility.'])
                        : $conf['accessibility'];
                }

                if ($accessibility || $xhtmlStrict) {
                    $elementIdAttribute = ' id="' . $prefix . $this->cleanFormName($fName) . '"';
                } else {
                    $elementIdAttribute = '';
                }

                // Create form field based on configuration/type:
                switch ($confData['type']) {
                    case 'textarea':
                        $cols = isset($fParts[1]) && trim($fParts[1]) !== '' ? (int)$fParts[1] : 20;
                        $cols = MathUtility::forceIntegerInRange($cols, 1, 120);
                        $rows = isset($fParts[2]) && trim($fParts[2]) !== '' ? MathUtility::forceIntegerInRange((int)$fParts[2], 1, 30) : 5;
                        $wrap = isset($fParts[3]) ? trim($fParts[3]) : '';
                        $noWrapAttr = '';
                        if (isset($conf['noWrapAttr']) || isset($conf['noWrapAttr.'])) {
                            $noWrapAttr = isset($conf['noWrapAttr.'])
                                ? $this->cObj->stdWrap($conf['noWrapAttr'] ?? '', $conf['noWrapAttr.'])
                                : $conf['noWrapAttr'];
                        }
                        if ($noWrapAttr || $wrap === 'disabled') {
                            $wrap = '';
                        } else {
                            $wrap = $wrap !== '' ? ' wrap="' . $wrap . '"' : ' wrap="virtual"';
                        }
                        $noValueInsert = 0;
                        if (isset($conf['noValueInsert']) || isset($conf['noValueInsert.'])) {
                            $noValueInsert = isset($conf['noValueInsert.'])
                                ? $this->cObj->stdWrap($conf['noValueInsert'] ?? '', $conf['noValueInsert.'])
                                : $conf['noValueInsert'];
                        }
                        $default = $this->getFieldDefaultValue((bool)$noValueInsert, $confData['fieldname'], str_replace('\\n', LF, isset($parts[2]) ? trim((string)$parts[2]) : ''));
                        $fieldCode = sprintf('<textarea name="%s"%s cols="%s" rows="%s"%s%s>%s</textarea>', $confData['fieldname'], $elementIdAttribute, $cols, $rows, $wrap, $addParams, htmlspecialchars((string)$default));
                        break;
                    case 'input':
                    case 'password':
                        $useFix = '';
                        $size = isset($fParts[1]) && trim($fParts[1]) !== '' ? (int)$fParts[1] : 20;
                        $size = MathUtility::forceIntegerInRange($size, 1, 120);
                        $noValueInsert = 0;
                        if (isset($conf['noValueInsert']) || isset($conf['noValueInsert.'])) {
                            $noValueInsert = isset($conf['noValueInsert.'])
                                ? $this->cObj->stdWrap($conf['noValueInsert'] ?? '', $conf['noValueInsert.'])
                                : $conf['noValueInsert'];
                        }
                        $default = $this->getFieldDefaultValue((bool)$noValueInsert, $confData['fieldname'], isset($parts[2]) ? trim((string)$parts[2]) : '');
                        if ($confData['type'] === 'password') {
                            $default = '';
                        }
                        $max = !empty($fParts[2]) ? ' maxlength="' . MathUtility::forceIntegerInRange((int)$fParts[2], 1, 1000) . '"' : '';
                        $theType = $confData['type'] === 'input' ? 'text' : 'password';
                        $fieldCode = sprintf(
                            '<input type="%s" name="%s"%s size="%s"%s value="%s"%s' . $useFix . $xhtmlFix . '>',
                            $theType,
                            $confData['fieldname'],
                            $elementIdAttribute,
                            $size,
                            $max,
                            htmlspecialchars((string)$default),
                            $addParams
                        );
                        break;
                    case 'file':
                        $size = !empty($fParts[1]) ? MathUtility::forceIntegerInRange((int)$fParts[1], 1, 60) : 20;
                        $fieldCode = sprintf('<input type="file" name="%s"%s size="%s"%s' . $xhtmlFix . '>', $confData['fieldname'], $elementIdAttribute, $size, $addParams);
                        break;
                    case 'check':
                        $noValueInsert = 0;
                        if (isset($conf['noValueInsert']) || isset($conf['noValueInsert.'])) {
                            $noValueInsert = isset($conf['noValueInsert.'])
                                ? $this->cObj->stdWrap($conf['noValueInsert'] ?? '', $conf['noValueInsert.'])
                                : $conf['noValueInsert'];
                        }
                        $default = $this->getFieldDefaultValue((bool)$noValueInsert, $confData['fieldname'], isset($parts[2]) ? trim((string)$parts[2]) : '');
                        $checked = $default ? ' checked="checked"' : '';
                        $fieldCode = sprintf('<input type="checkbox" value="%s" name="%s"%s%s%s' . $xhtmlFix . '>', 1, $confData['fieldname'], $elementIdAttribute, $checked, $addParams);
                        break;
                    case 'select':
                        $option = '';
                        $valueParts = explode(',', (string)($parts[2] ?? ''));
                        if (isset($fParts[1]) && strtolower(trim($fParts[1])) === 'auto') {
                            $fParts[1] = (string)count($valueParts);
                        }
                        $size = !empty($fParts[1]) ? MathUtility::forceIntegerInRange((int)$fParts[1], 1, 20) : 1;
                        $multiple = strtolower(trim($fParts[2] ?? '')) === 'm' ? ' multiple="multiple"' : '';
                        $items = [];
                        $defaults = [];
                        $pCount = count($valueParts);
                        for ($a = 0; $a < $pCount; $a++) {
                            $valueParts[$a] = trim($valueParts[$a]);
                            if (str_starts_with($valueParts[$a], '*')) {
                                $sel = 'selected';
                                $valueParts[$a] = substr($valueParts[$a], 1);
                            } else {
                                $sel = '';
                            }
                            $subParts = explode('=', $valueParts[$a]);
                            $subParts[1] = isset($subParts[1]) ? trim($subParts[1]) : trim($subParts[0]);
                            $items[] = $subParts;
                            if ($sel) {
                                $defaults[] = $subParts[1];
                            }
                        }
                        $noValueInsert = 0;
                        if (isset($conf['noValueInsert']) || isset($conf['noValueInsert.'])) {
                            $noValueInsert = isset($conf['noValueInsert.'])
                                ? $this->cObj->stdWrap($conf['noValueInsert'] ?? '', $conf['noValueInsert.'])
                                : $conf['noValueInsert'];
                        }
                        $default = $this->getFieldDefaultValue((bool)$noValueInsert, $confData['fieldname'], $defaults);
                        $defaults = !is_array($default) ? [$default] : $default;
                        $iCount = count($items);
                        for ($a = 0; $a < $iCount; $a++) {
                            $option .= '<option value="' . htmlspecialchars($items[$a][1]) . '"' .
                                (in_array($items[$a][1], $defaults) ? ' selected="selected"' : '') . '>' .
                                htmlspecialchars(trim($items[$a][0])) .
                                '</option>';
                        }
                        if ($multiple !== '') {
                            $confData['fieldname'] .= '[]';
                        }
                        $fieldCode = sprintf('<select name="%s"%s size="%s"%s%s>%s</select>', $confData['fieldname'], $elementIdAttribute, $size, $multiple, $addParams, $option);
                        break;

                    case 'radio':
                        $option = '';
                        $valueParts = explode(',', (string)($parts[2] ?? ''));
                        $items = [];
                        $default = '';
                        $pCount = count($valueParts);
                        for ($a = 0; $a < $iCount; $a++) {
                            $optionParts = '';
                            $radioId = $prefix . $fName . $this->cleanFormName($items[$a][0]);
                            $radioLabelIdAttribute = $accessibility ? ' id="' . htmlspecialchars($radioId) . '"' : '';
                            $optionParts .= '<input type="radio" name="' . $confData['fieldname'] . '"' . $radioLabelIdAttribute . ' value="' . htmlspecialchars($items[$a][1]) . '"' . ((string)$items[$a][1] === (string)$default ? ' checked="checked"' : '') . $addParams . $xhtmlFix . '>';
                            if ($accessibility) {
                                $label = isset($conf['radioWrap.']) ? $this->cObj->stdWrap(trim($items[$a][0]), $conf['radioWrap.']) : trim($items[$a][0]);
                                $optionParts .= '<label for="' . htmlspecialchars($radioId) . '">' . $label . '</label>';
                            } else {
                                $optionParts .= isset($conf['radioWrap.']) ? $this->cObj->stdWrap(trim($items[$a][0]), $conf['radioWrap.']) : htmlspecialchars(trim($items[$a][0]));
                            }
                            $option .= isset($conf['radioInputWrap.']) ? $this->cObj->stdWrap($optionParts, $conf['radioInputWrap.']) : $optionParts;
                        }

                        $noValueInsert = 0;
                        if (isset($conf['noValueInsert']) || isset($conf['noValueInsert.'])) {
                            $noValueInsert = isset($conf['noValueInsert.'])
                                ? $this->cObj->stdWrap($conf['noValueInsert'] ?? '', $conf['noValueInsert.'])
                                : $conf['noValueInsert'];
                        }
                        $default = $this->getFieldDefaultValue((bool)$noValueInsert, $confData['fieldname'], $default);
                        $iCount = count($items);
                        for ($a = 0; $a < $iCount; $a++) {
                            $optionParts = '';
                            $radioId = $prefix . $fName . $this->cleanFormName($items[$a]);
                            $radioLabelIdAttribute = $accessibility ? ' id="' . htmlspecialchars($radioId) . '"' : '';
                            $optionParts .= '<input type="radio" name="' . $confData['fieldname'] . '"' . $radioLabelIdAttribute . ' value="' . htmlspecialchars($items[$a]) . '"' . ((string)$items[$a] === (string)$default ? ' checked="checked"' : '') . $addParams . $xhtmlFix . '>';
                            if ($accessibility) {
                                $label = isset($conf['radioWrap.']) ? $this->cObj->stdWrap(trim($items[$a]), $conf['radioWrap.']) : trim($items[$a]);
                                $optionParts .= '<label for="' . htmlspecialchars($radioId) . '">' . $label . '</label>';
                            } else {
                                $optionParts .= isset($conf['radioWrap.']) ? $this->cObj->stdWrap(trim($items[$a]), $conf['radioWrap.']) : htmlspecialchars(trim($items[$a]));
                            }
                            $option .= isset($conf['radioInputWrap.']) ? $this->cObj->stdWrap($optionParts, $conf['radioInputWrap.']) : $optionParts;
                        }
                        if ($accessibility) {
                            $accessibilityWrap = isset($conf['radioWrap.']['accessibilityWrap.'])
                                ? $this->cObj->stdWrap($conf['radioWrap.']['accessibilityWrap'] ?? '', $conf['radioWrap.']['accessibilityWrap.'])
                                : ($conf['radioWrap.']['accessibilityWrap'] ?? '');
                            if ($accessibilityWrap !== '') {
                                $search = [
                                    '###RADIO_FIELD_ID###',
                                    '###RADIO_GROUP_LABEL###',
                                ];
                                $replace = [
                                    $elementIdAttribute,
                                    $confData['label'],
                                ];
                                $accessibilityWrap = str_replace($search, $replace, $accessibilityWrap);
                                $option = $this->cObj->wrap($option, $accessibilityWrap);
                            }
                        }
                        $fieldCode = $option;
                        break;
                    case 'hidden':
                        $value = isset($parts[2]) ? trim((string)$parts[2]) : '';
                        if ($value !== '') {
                            if (GeneralUtility::inList($confData['fieldname'], 'auto_respond_msg')) {
                                $hmacChecksum = $this->hashService->hmac($value, 'content_form');
                                $hiddenfields .= sprintf('<input type="hidden" name="auto_respond_checksum" id="%sauto_respond_checksum" value="%s"' . $xhtmlFix . '>', $prefix, $hmacChecksum);
                            }
                            if (GeneralUtility::inList('recipient_copy,recipient', $confData['fieldname']) && (bool)($GLOBALS['TYPO3_CONF_VARS']['FE']['secureFormmail'] ?? true)) {
                                break;
                            }
                            if (GeneralUtility::inList('recipient_copy,recipient', $confData['fieldname'])) {
                                $value = FormUtility::codeString($value);
                            }
                        }
                        $hiddenfields .= sprintf('<input type="hidden" name="%s"%s value="%s"' . $xhtmlFix . '>', $confData['fieldname'], $elementIdAttribute, htmlspecialchars($value));
                        break;
                    case 'property':
                        if (GeneralUtility::inList('type,locationData,goodMess,badMess,emailMess', $confData['fieldname'])) {
                            $value = isset($parts[2]) ? trim((string)$parts[2]) : '';
                            $propertyOverride[$confData['fieldname']] = $value;
                            $conf[$confData['fieldname']] = $value;
                        }
                        break;
                    case 'submit':
                        $value = isset($parts[2]) ? trim((string)$parts[2]) : '';
                        if (isset($conf['image.']) && is_array($conf['image.'])) {
                            $this->cObj->data[$this->cObj->currentValKey] = $value;
                            $image = $this->cObj->cObjGetSingle('IMG_RESOURCE', $conf['image.']);
                            $params = !empty($conf['image.']['params']) ? ' ' . $conf['image.']['params'] : '';
                            $altText = isset($conf['image.']['altText.'])
                                ? $this->cObj->stdWrap($conf['image.']['altText'] ?? '', $conf['image.']['altText.'])
                                : ($conf['image.']['altText'] ?? '');
                            $params .= ' alt="' . htmlspecialchars((string)$altText) . '"';
                            $titleText = isset($conf['image.']['titleText.'])
                                ? $this->cObj->stdWrap($conf['image.']['titleText'] ?? '', $conf['image.']['titleText.'])
                                : ($conf['image.']['titleText'] ?? '');
                            if ((string)$titleText !== '') {
                                $params .= ' title="' . htmlspecialchars((string)$titleText) . '"';
                            }
                            $params .= $addParams;
                        } else {
                            $image = '';
                            $params = '';
                        }
                        if ($image) {
                            $fieldCode = sprintf('<input type="image" name="%s"%s src="%s"%s' . $xhtmlFix . '>', $confData['fieldname'], $elementIdAttribute, $image, $params);
                        } else {
                            $fieldCode = sprintf('<input type="submit" name="%s"%s value="%s"%s' . $xhtmlFix . '>', $confData['fieldname'], $elementIdAttribute, htmlspecialchars($value, ENT_COMPAT, 'UTF-8', false), $addParams);
                        }
                        break;
                    case 'reset':
                        $value = isset($parts[2]) ? trim((string)$parts[2]) : '';
                        $fieldCode = sprintf('<input type="reset" name="%s"%s value="%s"%s' . $xhtmlFix . '>', $confData['fieldname'], $elementIdAttribute, htmlspecialchars($value, ENT_COMPAT, 'UTF-8', false), $addParams);
                        break;
                    case 'label':
                        $value = isset($parts[2]) ? trim((string)$parts[2]) : '';
                        $fieldCode = nl2br(htmlspecialchars($value));
                        break;
                    default:
                        $value = isset($parts[2]) ? trim((string)$parts[2]) : '';
                        $confData['type'] = 'comment';
                        $fieldCode = $value . '&nbsp;';
                }

                if ($fieldCode) {
                    // Checking for special evaluation modes:
                    if (isset($parts[3]) && trim((string)$parts[3]) !== '' && GeneralUtility::inList('textarea,input,password', $confData['type'])) {
                        $value = trim((string)$parts[3]);
                        $modeParameters = GeneralUtility::trimExplode(':', $value, true);
                    } else {
                        $modeParameters = [];
                    }
                    if (isset($modeParameters[0])) {
                        // Adding evaluation based on settings:
                        switch ((string)$modeParameters[0]) {
                            case 'EREG':
                                $fieldlist[] = '_EREG';
                                $fieldlist[] = $modeParameters[1] ?? '';
                                $fieldlist[] = $modeParameters[2] ?? '';
                                $confData['required'] = 1;
                                break;
                            case 'EMAIL':
                                $fieldlist[] = '_EMAIL';
                                $confData['required'] = 1;
                                break;
                        }
                    }

                    if (!empty($confData['required'])) {
                        $currentLabel = (string)($labelArray[$dataKey] ?? '');
                        if ($currentLabel !== '') {
                            $fieldlist[] = $confData['fieldname'];
                            $fieldlist[] = $currentLabel;
                        }
                    }
                    // Field:
                    $fieldLabel = $confData['label'];
                    if ($accessibility && trim($fieldLabel) !== '' && !preg_match('/^(label|hidden|comment)$/', $confData['type'])) {
                        $fieldLabel = '<label for="' . $prefix . $this->cleanFormName($fName) . '">' . $fieldLabel . '</label>';
                    }

                    // Getting template code:
                    if (isset($conf['fieldWrap.'])) {
                        $fieldCode = $this->cObj->stdWrap($fieldCode, $conf['fieldWrap.']);
                    }
                    $labelCode = isset($conf['labelWrap.']) ? $this->cObj->stdWrap($fieldLabel, $conf['labelWrap.']) : $fieldLabel;
                    $commentCode = isset($conf['commentWrap.']) ? $this->cObj->stdWrap($confData['label'], $conf['commentWrap.']) : $confData['label'];
                    $result = (string)($conf['layout'] ?? '');
                    $req = '';
                    if (isset($conf['REQ']) || isset($conf['REQ.'])) {
                        $req = isset($conf['REQ.']) ? $this->cObj->stdWrap($conf['REQ'] ?? '', $conf['REQ.']) : $conf['REQ'];
                    }

                    if ($req && !empty($confData['required'])) {
                        if (isset($conf['REQ.']['fieldWrap.'])) {
                            $fieldCode = $this->cObj->stdWrap($fieldCode, $conf['REQ.']['fieldWrap.']);
                        }
                        if (isset($conf['REQ.']['labelWrap.'])) {
                            $labelCode = $this->cObj->stdWrap($fieldLabel, $conf['REQ.']['labelWrap.']);
                        }
                        $reqLayout = '';
                        if (isset($conf['REQ.']['layout']) || isset($conf['REQ.']['layout.'])) {
                            $reqLayout = isset($conf['REQ.']['layout.'])
                                ? $this->cObj->stdWrap($conf['REQ.']['layout'] ?? '', $conf['REQ.']['layout.'])
                                : $conf['REQ.']['layout'];
                        }
                        if ($reqLayout) {
                            $result = $reqLayout;
                        }
                    }

                    if ($confData['type'] === 'comment') {
                        $commentLayout = '';
                        if (isset($conf['COMMENT.']['layout']) || isset($conf['COMMENT.']['layout.'])) {
                            $commentLayout = isset($conf['COMMENT.']['layout.'])
                                ? $this->cObj->stdWrap($conf['COMMENT.']['layout'] ?? '', $conf['COMMENT.']['layout.'])
                                : $conf['COMMENT.']['layout'];
                        }
                        if ($commentLayout) {
                            $result = $commentLayout;
                        }
                    }
                    if ($confData['type'] === 'check') {
                        $checkLayout = '';
                        if (isset($conf['CHECK.']['layout']) || isset($conf['CHECK.']['layout.'])) {
                            $checkLayout = isset($conf['CHECK.']['layout.'])
                                ? $this->cObj->stdWrap($conf['CHECK.']['layout'] ?? '', $conf['CHECK.']['layout.'])
                                : $conf['CHECK.']['layout'];
                        }
                        if ($checkLayout) {
                            $result = $checkLayout;
                        }
                    }
                    if ($confData['type'] === 'radio') {
                        $radioLayout = '';
                        if (isset($conf['RADIO.']['layout']) || isset($conf['RADIO.']['layout.'])) {
                            $radioLayout = isset($conf['RADIO.']['layout.'])
                                ? $this->cObj->stdWrap($conf['RADIO.']['layout'] ?? '', $conf['RADIO.']['layout.'])
                                : $conf['RADIO.']['layout'];
                        }
                        if ($radioLayout) {
                            $result = $radioLayout;
                        }
                    }
                    if ($confData['type'] === 'label') {
                        $labelLayout = '';
                        if (isset($conf['LABEL.']['layout']) || isset($conf['LABEL.']['layout.'])) {
                            $labelLayout = isset($conf['LABEL.']['layout.'])
                                ? $this->cObj->stdWrap($conf['LABEL.']['layout'] ?? '', $conf['LABEL.']['layout.'])
                                : $conf['LABEL.']['layout'];
                        }
                        if ($labelLayout) {
                            $result = $labelLayout;
                        }
                    }

                    $content .= chr(13);
                    $content .= str_replace(
                        [
                            '###FIELD###',
                            '###LABEL###',
                            '###COMMENT###',
                        ],
                        [
                            $fieldCode,
                            $labelCode,
                            $commentCode,
                        ],
                        $result
                    ) . PHP_EOL;
                }
            }
        }

        if (isset($conf['stdWrap.'])) {
            $content = $this->cObj->stdWrap($content, $conf['stdWrap.']);
        }

        // Redirect (external: where to go afterwards. internal: where to submit to)
        $theRedirect = '';
        if (isset($conf['redirect']) || isset($conf['redirect.'])) {
            $theRedirect = isset($conf['redirect.'])
                ? $this->cObj->stdWrap($conf['redirect'] ?? '', $conf['redirect.'])
                : (string)$conf['redirect'];
        }
        $target = '';
        if (isset($conf['target']) || isset($conf['target.'])) {
            $target = isset($conf['target.'])
                ? $this->cObj->stdWrap($conf['target'] ?? '', $conf['target.'])
                : (string)($conf['target'] ?? '');
        }
        $noCache = 0;
        if (isset($conf['no_cache']) || isset($conf['no_cache.'])) {
            $noCache = isset($conf['no_cache.'])
                ? $this->cObj->stdWrap($conf['no_cache'] ?? '', $conf['no_cache.'])
                : $conf['no_cache'];
        }

        $page = $pageInformation !== null ? $pageInformation->getPageRecord() : [];
        $linkedResult = $this->buildLinks($theRedirect, $page, (string)$target);

        if ($theRedirect !== '' && !MathUtility::canBeInterpretedAsInteger($theRedirect)) {
            $hiddenfields .= '<input type="hidden" name="redirect" value="' . htmlspecialchars((string)$theRedirect) . '"' . $xhtmlFix . '>';
        }

        $formtype = '';
        if (!empty($propertyOverride['type'])) {
            $formtype = $propertyOverride['type'];
        } elseif (isset($conf['type']) || isset($conf['type.'])) {
            $formtype = isset($conf['type.'])
                ? $this->cObj->stdWrap($conf['type'] ?? '', $conf['type.'])
                : $conf['type'];
        }

        $actionTarget = '';
        $action = $this->buildActionLink($actionTarget, $page, $theRedirect, (string)$target, $formtype, $linkedResult);

        // Recipient:
        $theEmail = '';
        if (isset($conf['recipient']) || isset($conf['recipient.'])) {
            $theEmail = isset($conf['recipient.'])
                ? $this->cObj->stdWrap($conf['recipient'] ?? '', $conf['recipient.'])
                : $conf['recipient'];
        }
        if ($theEmail && !(bool)($GLOBALS['TYPO3_CONF_VARS']['FE']['secureFormmail'] ?? true)) {
            $theEmail = FormUtility::codeString((string)$theEmail);
            $hiddenfields .= '<input type="hidden" name="recipient" value="' . htmlspecialchars((string)$theEmail) . '"' . $xhtmlFix . '>';
        }

        // location data:
        $location = '';
        if (isset($conf['locationData']) || isset($conf['locationData.'])) {
            $location = isset($conf['locationData.'])
                ? $this->cObj->stdWrap($conf['locationData'] ?? '', $conf['locationData.'])
                : $conf['locationData'];
        }

        if ($location) {
            $parsedBody = $request->getParsedBody();
            if (
                $location === 'HTTP_POST_VARS' &&
                is_array($parsedBody) &&
                isset($parsedBody['locationData'])
            ) {
                $locationData = (string)$parsedBody['locationData'];
            } else {
                $pageId = $pageInformation !== null ? $pageInformation->getId() : 0;
                if (isset($this->cObj->data['_LOCALIZED_UID'], $this->cObj->data['uid'])) {
                    $locationData = $pageId . ':' . str_replace(
                        (string)$this->cObj->data['uid'],
                        (string)$this->cObj->data['_LOCALIZED_UID'],
                        $this->cObj->currentRecord
                    );
                } else {
                    $locationData = $pageId . ':' . $this->cObj->currentRecord;
                }
            }
            $hiddenfields .= '<input type="hidden" name="locationData" value="' . htmlspecialchars($locationData) . '"' . $xhtmlFix . '>' . PHP_EOL;
        }

        // Hidden fields:
        if (!empty($conf['hiddenFields.']) && is_array($conf['hiddenFields.'])) {
            foreach ($conf['hiddenFields.'] as $hF_key => $hF_conf) {
                if (!str_ends_with((string)$hF_key, '.')) {
                    $hF_value = $this->cObj->cObjGetSingle(
                        (string)$hF_conf,
                        $conf['hiddenFields.'][$hF_key . '.'] ?? [],
                        'hiddenfields'
                    );
                    if ((string)$hF_value !== '' && GeneralUtility::inList('recipient_copy,recipient', (string)$hF_key)) {
                        if ((bool)($GLOBALS['TYPO3_CONF_VARS']['FE']['secureFormmail'] ?? true)) {
                            continue;
                        }
                        $hF_value = FormUtility::codeString((string)$hF_value);
                    }
                    $hiddenfields .= '<input type="hidden" name="' . htmlspecialchars((string)$hF_key) . '" value="' . htmlspecialchars((string)$hF_value) . '"' . $xhtmlFix . '>' . PHP_EOL;
                }
            }
        }

        // Wrap all hidden fields in a div tag (see https://typo3.org)
        $hiddenfields = isset($conf['hiddenFields.']['stdWrap.'])
            ? $this->cObj->stdWrap($hiddenfields, $conf['hiddenFields.']['stdWrap.'])
            : '<div style="display:none;">' . $hiddenfields . '</div>';

        if (!empty($conf['REQ'])) {
            $goodMess = '';
            if (isset($conf['goodMess']) || isset($conf['goodMess.'])) {
                $goodMess = isset($conf['goodMess.'])
                    ? $this->cObj->stdWrap($conf['goodMess'] ?? '', $conf['goodMess.'])
                    : (string)$conf['goodMess'];
            }
            $badMess = '';
            if (isset($conf['badMess']) || isset($conf['badMess.'])) {
                $badMess = isset($conf['badMess.'])
                    ? $this->cObj->stdWrap($conf['badMess'] ?? '', $conf['badMess.'])
                    : (string)$conf['badMess'];
            }
            $emailMess = '';
            if (isset($conf['emailMess']) || isset($conf['emailMess.'])) {
                $emailMess = isset($conf['emailMess.'])
                    ? $this->cObj->stdWrap($conf['emailMess'] ?? '', $conf['emailMess.'])
                    : (string)$conf['emailMess'];
            }
            $validateForm = ' onsubmit="return validateForm('
                . GeneralUtility::quoteJSvalue($formName) . ','
                . GeneralUtility::quoteJSvalue(implode(',', $fieldlist)) . ','
                . GeneralUtility::quoteJSvalue($goodMess) . ','
                . GeneralUtility::quoteJSvalue($badMess) . ','
                . GeneralUtility::quoteJSvalue($emailMess) . ')"';

            $this->pageRenderer->addJsFile('EXT:tslib_fetce/Resources/Public/JavaScript/jsfunc.validateform.js');
        } else {
            $validateForm = '';
        }

        // Create form tag:
        $theTarget = $theRedirect ? $linkedResult->getTarget() : $actionTarget;
        $method = '';
        if (isset($conf['method']) || isset($conf['method.'])) {
            $method = isset($conf['method.'])
                ? $this->cObj->stdWrap($conf['method'] ?? '', $conf['method.'])
                : (string)$conf['method'];
        }
        $content = [
            '<form action="' . htmlspecialchars($action) . '" id="' . $formName . '"' .
                ($xhtmlStrict ? '' : ' name="' . $formName . '"') . ' enctype="multipart/form-data"' .
                ' method="' . ($method !== '' ? $method : 'post') . '"' .
                ($theTarget !== '' ? ' target="' . htmlspecialchars($theTarget) . '"' : '') .
                $validateForm . '>',
            $hiddenfields . $content,
            '</form>',
        ];

        return implode('', $content);
    }

    /**
     * Returns a default value for a form field in the FORM cObject.
     */
    protected function getFieldDefaultValue(bool $noValueInsert, string $fieldName, mixed $defaultVal): mixed
    {
        if ($noValueInsert) {
            return $defaultVal;
        }

        $lookupName = str_ends_with($fieldName, '[]') ? substr($fieldName, 0, -2) : $fieldName;
        $request = $this->cObj->getRequest();
        $parsedBody = $request->getParsedBody();
        if (is_array($parsedBody) && array_key_exists($lookupName, $parsedBody)) {
            return $parsedBody[$lookupName];
        }

        $queryParams = $request->getQueryParams();
        if (array_key_exists($lookupName, $queryParams)) {
            return $queryParams[$lookupName];
        }

        return $defaultVal;
    }

    /**
     * Removes forbidden characters and spaces from name/id attributes in the form tag and formfields
     */
    protected function cleanFormName(string $name): string
    {
        $name = (string)preg_replace('/\[|\]\[?/', ':', trim($name));
        return (string)preg_replace('#[^:a-zA-Z0-9]#', '', $name);
    }
}

