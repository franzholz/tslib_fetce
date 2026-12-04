<?php

declare(strict_types=1);

namespace JambageCom\TslibFetce\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\Utility\GeneralUtility;

use JambageCom\TslibFetce\Controller\TypoScriptFrontendTceController;

/**
 * Processes submitted frontend form data via TypoScriptFrontendTceController.
 */
class FrontendTce implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $frontendTypoScript = $request->getAttribute('frontend.typoscript');
        if ($frontendTypoScript instanceof FrontendTypoScript && $frontendTypoScript->hasSetup()) {
            $tsfetce = GeneralUtility::makeInstance(TypoScriptFrontendTceController::class);
            $tsfetce->setRequest($request);
            $tsfetce->checkDataSubmission();
            $request = $tsfetce->getRequest();
        }

        return $handler->handle($request);
    }
}
