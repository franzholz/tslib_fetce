<?php

declare(strict_types=1);

namespace JambageCom\TslibFetce\Controller;

/***************************************************************
*  Copyright notice
*
*  (c) 1999-2026 Kasper Skårhøj (kasperYYYY@typo3.com)
*  All rights reserved
*
*  This script is part of the TYPO3 project. The TYPO3 project is
*  free software; you can redistribute it and/or modify
*  it under the terms of the GNU General Public License as published by
*  the Free Software Foundation; either version 2 of the License, or
*  (at your option) any later version.
*
*  The GNU General Public License can be found at
*  http://gnu.org.
*
*  This script is distributed in the hope that it will be useful,
*  but WITHOUT ANY WARRANTY; without even the implied warranty of
*  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
*  GNU General Public License for more details.
*
*  This copyright notice MUST APPEAR in all copies of the script!
***************************************************************/
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LogLevel;

use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\Utility\GeneralUtility;

use JambageCom\TslibFetce\Controller\TypoScriptFrontendDataController;

/**
 * Frontend controller used by the tslib_fetce extension.
 *
 * @author Franz Holzinger <franz@ttproducts.de>
 */
class TypoScriptFrontendTceController
{
    /**
     * Always set via setRequest() after instantiation
     */
    protected ?ServerRequestInterface $request = null;

    /**
     * Executed by FrontendTce middleware to process submitted form data.
     *
     * @return string "fe_tce" if TCE FE data have been processed, "" if none.
     */
    public function checkDataSubmission(): string
    {
        if ($this->request === null) {
            return '';
        }

        $result = '';
        $parsedBody = $this->request->getParsedBody();
        if (!is_array($parsedBody)) {
            return '';
        }

        // Checks if any FORM submissions
        $formtype_db = isset($parsedBody['formtype_db']) || isset($parsedBody['formtype_db_x']);

        if ($formtype_db) {
            $referer = $this->request->getServerParams()['HTTP_REFERER'] ?? '';
            $refInfo = $referer !== '' ? parse_url($referer) : [];
            $refererHost = is_array($refInfo) ? ($refInfo['host'] ?? '') : '';
            $currentHost = $this->request->getUri()->getHost();
            $doNotCheckReferer = (bool)($GLOBALS['TYPO3_CONF_VARS']['SYS']['doNotCheckReferer'] ?? false);

            if ($currentHost === $refererHost || $doNotCheckReferer) {
                $locationData = (string)($parsedBody['locationData'] ?? '');
                if ($locationData === '' || $this->locDataCheck($locationData)) {
                    if (isset($parsedBody['data']) && is_array($parsedBody['data'])) {
                        $this->fe_tce();
                        GeneralUtility::makeInstance(LogManager::class)
                            ->getLogger(__CLASS__)
                            ->log(LogLevel::INFO, '"Check Data Submission": Return value: fe_tce');
                        $result = 'fe_tce';
                    }
                }
            } else {
                GeneralUtility::makeInstance(LogManager::class)
                    ->getLogger(__CLASS__)
                    ->log(LogLevel::WARNING, '"Check Data Submission": HTTP_HOST and REFERER HOST do not match when processing submitted formdata!');
            }
        }

        return $result;
    }

    /**
     * Checks if a formmail submission can be sent as email or if the FE TCE can be processed.
     *
     * @param string $locationData The input from parsedBody['locationData']
     * @return bool
     * @see checkDataSubmission()
     */
    public function locDataCheck(string $locationData): bool
    {
        $pageRepository = GeneralUtility::makeInstance(PageRepository::class);
        $locData = explode(':', $locationData);
        $pageUid = (int)($locData[0] ?? 0);
        $table = (string)($locData[1] ?? '');
        $recordUid = (int)($locData[2] ?? 0);

        if (
            $table === '' ||
            $pageRepository->checkRecord($table, $recordUid, true)
        ) {
            // $table check means that a record is checked only if the locationData has a value for a record else than the page.
            if ($pageUid > 0 && count($pageRepository->getPage($pageUid)) > 0) {
                return true;
            }

            GeneralUtility::makeInstance(LogManager::class)
                ->getLogger(__CLASS__)
                ->log(LogLevel::INFO, 'LocationData Error: The page pointed to by location data (' . $locationData . ') is not accessible.');
        } else {
            GeneralUtility::makeInstance(LogManager::class)
                ->getLogger(__CLASS__)
                ->log(LogLevel::INFO, 'LocationData Error: Location data (' . $locationData . ') record pointed to is not accessible.');
        }

        return false;
    }

    public function setRequest(ServerRequestInterface $request): void
    {
        $this->request = $request;
    }

    public function getRequest(): ServerRequestInterface
    {
        return $this->request;
    }

    /**
     * Processes submitted user data (revival of since TYPO3 6.2 obsolete "Frontend TCE")
     *
     * @return void
     * @see tslib_feTCE
     */
    protected function fe_tce(): void
    {
        $request = $this->getRequest();
        $frontendTypoScript = $request->getAttribute('frontend.typoscript');
        $typoScriptSetupArray = $frontendTypoScript instanceof FrontendTypoScript
            ? $frontendTypoScript->getSetupArray()
            : [];

        $parsedBody = $request->getParsedBody();
        $data = is_array($parsedBody) && is_array($parsedBody['data'] ?? null) ? $parsedBody['data'] : [];

        $fe_tce = GeneralUtility::makeInstance(TypoScriptFrontendDataController::class);
        $fe_tce->setRequest($request);
        $fe_tce->start(
            $data,
            $typoScriptSetupArray['FEData.'] ?? []
        );
        $fe_tce->includeScripts();
        $fe_tce->executeFunctions();
        $updatedRequest = $fe_tce->getRequest();
        if ($updatedRequest instanceof ServerRequestInterface) {
            $this->setRequest($updatedRequest);
        }
    }
}
