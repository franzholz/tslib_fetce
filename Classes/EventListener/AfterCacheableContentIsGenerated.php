<?php

declare(strict_types=1);

namespace JambageCom\TslibFetce\EventListener;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Frontend\Event\AfterCacheableContentIsGeneratedEvent;

use JambageCom\Div2007\Utility\HtmlUtility;

class AfterCacheableContentIsGenerated
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly Context $context,
        private readonly ContentObjectRenderer $contentObjectRenderer,
    ) {}

    public function __invoke(AfterCacheableContentIsGeneratedEvent $event): void
    {
        $request = $event->getRequest();
        $frontendTypoScript = $request->getAttribute('frontend.typoscript');
        $typoScriptSetupArray = $frontendTypoScript instanceof FrontendTypoScript
            ? $frontendTypoScript->getSetupArray()
            : [];
        $config = is_array($typoScriptSetupArray['config.'] ?? null)
            ? $typoScriptSetupArray['config.']
            : [];

        // Fix local anchors in links, if flag set
        if (!empty($this->doLocalAnchorFix($config))) {
            $this->prefixLocalAnchorsWithScript($event, $request);
        }

        // XHTML-clean the code, if flag set
        if ($this->doXHTML_cleaning($config) !== 'none') {
            $xhtmlClean = GeneralUtility::makeInstance(HtmlUtility::class);
            $content = $event->getContent();
            $content = $xhtmlClean->XHTML_clean($content);
            $event->setContent($content);
        }
    }

    /**
     * Returns the mode of Local Anchor prefixing
     *
     * @param array $config
     * @return string|null Keyword: "all", "cached" or "output"
     */
    public function doLocalAnchorFix(array $config): ?string
    {
        return isset($config['prefixLocalAnchors']) ? (string)$config['prefixLocalAnchors'] : null;
    }

    /**
     * Substitutes all occurrences of <a href="#"... in content with <a href="[path-to-url]#"...
     */
    protected function prefixLocalAnchorsWithScript(
        AfterCacheableContentIsGeneratedEvent $event,
        ServerRequestInterface $request
    ): void {
        if (!$this->context->getPropertyFromAspect('backend.user', 'isLoggedIn', false)) {
            $this->contentObjectRenderer->setRequest($request);
            $scriptPath = $this->contentObjectRenderer->getUrlToCurrentLocation();
        } else {
            // To break less existing sites, we allow the REQUEST_URI to be used for the prefix
            $scriptPath = $request->getRequestTarget();
            // Disable the cache so that these URI will not be the ones to be cached
            $event->disableCaching();
        }

        $originalContent = $event->getContent();
        $replacedContent = preg_replace(
            '/(<(?:a|area).*?href=")(#[^"]*")/i',
            '${1}' . htmlspecialchars($scriptPath) . '${2}',
            $originalContent
        );

        // There was an error in the call to preg_replace, so keep the original content
        if ($replacedContent === null || preg_last_error() > 0) {
            $this->logger->error(
                'preg_replace returned error-code: ' . preg_last_error() . ' in function prefixLocalAnchorsWithScript. Replacement not done!'
            );
            return;
        }

        $event->setContent($replacedContent);
    }

    /**
     * Returns the mode of XHTML cleaning
     *
     * @param array $config
     * @return string Keyword: "all", "cached", "none" or "output"
     */
    protected function doXHTML_cleaning(array $config): string
    {
        $result = 'none';
        if (
            !isset($config['xmlprologue']) ||
            $config['xmlprologue'] !== 'none'
        ) {
            $result = (string)($config['xhtml_cleaning'] ?? 'none');
        }
        return $result;
    }
}
