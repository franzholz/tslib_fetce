<?php

declare(strict_types=1);

namespace JambageCom\TslibFetce\Controller;

/*
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\Exception\FileDoesNotExistException;
use TYPO3\CMS\Core\Resource\Exception\InvalidFileException;
use TYPO3\CMS\Core\Resource\Exception\InvalidFileNameException;
use TYPO3\CMS\Core\Resource\Exception\InvalidPathException;
use TYPO3\CMS\Core\TimeTracker\TimeTracker;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Service\CacheService;
use TYPO3\CMS\Frontend\Resource\FilePathSanitizer;

use JambageCom\TslibFetce\Utility\FormUtility;

/**
 * Form-data processing class.
 * Used by the FE_DATA object found in TSref. Quite old fashioned and used only by a few extensions, like good old 'tt_guest' and 'tt_board'
 *
 * @author Kasper Skårhøj <kasperYYYY@typo3.com>
 * @package TYPO3
 * @subpackage tslib_fetce
 */
class TypoScriptFrontendDataController
{
    public array $extScripts = [];
    public array $extScriptsConf = [];
    public array $extUserFuncs = [];
    public array $extUserFuncsConf = [];
    public array $newData = [];
    public string $extraList = 'pid';

    /**
     * If set, the global tt-timeobject is used to log the performance.
     */
    public bool $tt_track = true;

    /**
     * Always set via setRequest() after instantiation
     */
    protected ?ServerRequestInterface $request = null;

    public function __construct(
        private readonly Context $context,
        private readonly LoggerInterface $logger,
        private readonly CacheService $cacheService,
        private readonly ConnectionPool $connectionPool,
    ) {}

    /**
     * Starting the processing of user input.
     * Traverses the input data and fills in the array, $this->extScripts with references to files which are then included by includeScripts() (called AFTER start() in tslib_fe) or
     * the $this->extUserFuncs with the user functions
     * These scripts will then put the content into the database.
     *
     * @param array $data Input data coming from typ. $_POST['data'] vars
     * @param array $FEData TypoScript configuration for the FEDATA object, $this->config['FEData.']
     */
    public function start(array $data, array $FEData): void
    {
        $request = $this->getRequest();
        $pageInformation = $request->getAttribute('frontend.page.information');
        $formUtility = GeneralUtility::makeInstance(FormUtility::class);
        foreach ($data as $table => $id_arr) {
            if (
                is_array($id_arr) &&
                isset($FEData[$table . '.']) &&
                is_array($FEData[$table . '.'])
            ) {
                $tableConf = $FEData[$table . '.'];
                $sep = !empty($tableConf['separator']) ? (string)$tableConf['separator'] : LF;
                foreach ($id_arr as $id => $field_arr) {
                    $this->newData[$table][$id] = [];
                    if (str_contains((string)$id, 'NEW')) {   // NEW
                        // Defaults:
                        if (!empty($tableConf['default.']) && is_array($tableConf['default.'])) {
                            $this->newData[$table][$id] = $tableConf['default.'];
                        }
                        if (!empty($tableConf['autoInsertPID']) && $pageInformation !== null) {
                            $this->newData[$table][$id]['pid'] = $pageInformation->getId();
                        }
                        // Insert external data:
                        if (is_array($field_arr)) {
                            foreach ($field_arr as $field => $value) {
                                if (!empty($tableConf['allowNew.'][$field])) {
                                    if (is_array($value)) {
                                        $this->newData[$table][$id][$field] = implode($sep, $value);
                                    } else {
                                        $this->newData[$table][$id][$field] = $value;
                                    }
                                }
                            }
                        }

                        // Double post check
                        $dPC_field = (string)($tableConf['doublePostCheck'] ?? '');
                        $doublePostCheckFields = (string)($tableConf['doublePostCheck.']['fields'] ?? '');

                        if (
                            is_array($this->newData[$table][$id]) &&
                            $dPC_field !== ''
                        ) {
                            $doublePostCheckKey = $formUtility->calcDoublePostKey(
                                $this->newData[$table][$id],
                                $doublePostCheckFields
                            );
                            if (
                                $formUtility->checkDoublePostExist(
                                    (string)$table,
                                    $dPC_field,
                                    $doublePostCheckKey
                                )
                            ) {
                                unset($this->newData[$table][$id]); // Unsetting the whole thing, because it shall not be saved.
                                $this->logger->log(
                                    LogLevel::INFO,
                                    '"FEData": Submitted record to table ' . $table . ' was doublePosted (key: ' . $doublePostCheckKey . '). Nothing saved.'
                                );
                            } else {
                                $this->newData[$table][$id][$dPC_field] = $doublePostCheckKey; // Setting key value
                                $this->extraList .= ',' . $dPC_field;
                            }
                        }
                    } else {    // EDIT
                        // Insert external data:
                        if (is_array($field_arr)) {
                            foreach ($field_arr as $field => $value) {
                                if (!empty($tableConf['allowEdit.'][$field])) {
                                    if (is_array($value)) {
                                        $this->newData[$table][$id][$field] = implode($sep, $value);
                                    } else {
                                        $this->newData[$table][$id][$field] = $value;
                                    }
                                }
                            }
                        }

                        // Internal Override
                        if (!empty($tableConf['overrideEdit.']) && is_array($tableConf['overrideEdit.'])) {
                            foreach ($tableConf['overrideEdit.'] as $field => $value) {
                                $this->newData[$table][$id][$field] = $value;
                            }
                        }
                    }

                    if (!empty($tableConf['userIdColumn'])) {
                        $this->newData[$table][$id][(string)$tableConf['userIdColumn']] =
                            $this->context->getPropertyFromAspect(
                                'frontend.user',
                                'id',
                                0
                            );
                    }
                }

                $processScript = (string)($tableConf['processScript'] ?? '');
                $processScriptConf = is_array($tableConf['processScript.'] ?? null) ? $tableConf['processScript.'] : [];

                if ($processScript !== '') {
                    if (str_ends_with($processScript, '.php')) {
                        try {
                            $incFile = GeneralUtility::makeInstance(FilePathSanitizer::class)->sanitize($processScript);
                        } catch (InvalidFileNameException $e) {
                            $incFile = null;
                        } catch (InvalidPathException|FileDoesNotExistException|InvalidFileException $e) {
                            $incFile = null;
                            if ($this->tt_track) {
                                GeneralUtility::makeInstance(TimeTracker::class)->setTSlogMessage($e->getMessage(), 3);
                            }
                        }

                        if ($incFile) {
                            $this->extScripts[$table] = $incFile;
                            $this->extScriptsConf[$table] = $processScriptConf;
                        }
                    } elseif (str_contains($processScript, '->')) {
                        $this->extUserFuncs[$table] = $processScript;
                        $this->extUserFuncsConf[$table] = $processScriptConf;
                    }
                }
            }
        }
    }
    /**
     * Includes the submit scripts found in ->extScripts (filled in by the start() function)
     */
    public function includeScripts(): void
    {
        foreach ($this->extScripts as $incFile_table => $incFile) {
            if (@is_file($incFile)) {
                include($incFile); // Always start the incFiles with a check of the object fe_tce. is_object($this);
            } else {
                $this->logger->error('"' . $incFile . '" file not found!');
            }
        }
    }

    /**
     * Executes the submit user functions found in ->extUserFuncs (filled in by the start() function)
     */
    public function executeFunctions(): void
    {
        foreach ($this->extUserFuncs as $table => $userFunc) {
            $setup = $this->extUserFuncsConf[$table] ?? [];
            $parts = explode('->', $userFunc);
            $error = true;
            if (count($parts) === 2) {
                $className = ltrim($parts[0], '\\');
                $functionName = $parts[1];

                if (class_exists($className) && method_exists($className, $functionName)) {
                    $userObject = GeneralUtility::makeInstance($className);
                    $userObject->$functionName($this, $setup);
                    $error = false;
                }
            }

            if ($error) {
                $this->logger->error('"' . $userFunc . '" user function cannot be found.');
            }
        }
    }

    /**
     * Method available to the submit scripts for creating insert queries.
     * Automatically adds tstamp, crdate field/value pairs.
     * Will allow only field names which are either found in $GLOBALS['TCA'][...][columns] OR in the $this->extraList
     * Executes an insert query!
     *
     * @param string $table The table name for which to create the insert statement
     * @param array $dataArray record array with key/value pairs being field/values (already escaped)
     * @return int|false uid of successfully inserted row or false on failure
     */
    public function execNEWinsert(string $table, array $dataArray): int|false
    {
        $result = false;

        $extraList = $this->extraList;
        if (!empty($GLOBALS['TCA'][$table]['ctrl']['tstamp'])) {
            $field = $GLOBALS['TCA'][$table]['ctrl']['tstamp'];
            $dataArray[$field] = $this->context->getPropertyFromAspect('date', 'timestamp');
            $extraList .= ',' . $field;
        }
        if (!empty($GLOBALS['TCA'][$table]['ctrl']['crdate'])) {
            $field = $GLOBALS['TCA'][$table]['ctrl']['crdate'];
            $dataArray[$field] = $this->context->getPropertyFromAspect('date', 'timestamp');
            $extraList .= ',' . $field;
        }

        unset($dataArray['uid']); // uid can never be set
        $insertFields = [];

        foreach ($dataArray as $f => $v) {
            if (
                GeneralUtility::inList($extraList, (string)$f) ||
                isset($GLOBALS['TCA'][$table]['columns'][$f])
            ) {
                $insertFields[$f] = $v;
            }
        }

        $databaseConnectionForTable = $this->connectionPool->getConnectionForTable($table);
        $count = $databaseConnectionForTable->insert(
            $table,
            $insertFields
        );

        if ($count > 0) {
            $result = (int)$databaseConnectionForTable->lastInsertId();
        }

        return $result;
    }

    /**
     * Clear cache for page id.
     *
     * @param int|string $cacheCmd The page id for which to clear the cache
     */
    public function clear_cacheCmd(int|string $cacheCmd): void
    {
        $pageId = (int)$cacheCmd;

        if ($pageId > 0) {
            $this->cacheService->clearPageCache([$pageId]);
        }
    }

    /**
     * Return TypoScript configuration for a table name
     *
     * @param string $table The table name for which to return TypoScript configuration (From TS: FEData.[table])
     * @return array TypoScript properties from FEData.[table] - if exists, empty if nothing has been defined
     */
    public function getConf(string $table): array
    {
        return $this->extScriptsConf[$table] ?? [];
    }

    public function setRequest(ServerRequestInterface $request): void
    {
        $this->request = $request;
    }

    public function getRequest(): ServerRequestInterface
    {
        return $this->request;
    }
}
