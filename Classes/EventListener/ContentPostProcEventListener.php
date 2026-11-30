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
use TYPO3\CMS\Frontend\Event\AfterCachedPageIsRenderedEvent;

use JambageCom\Div2007\Utility\HtmlUtility;

class ContentPostProcEventListener
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly Context $context,
        private readonly ContentObjectRenderer $contentObjectRenderer,
    ) {}

    public function onAfterCacheableContentIsGenerated(AfterCacheableContentIsGeneratedEvent $event): void
    {
        $request = $event->getRequest();
        $config = $this->getTypoScriptConfig($request);

        if ($this->doLocalAnchorFix($config) === 'cached') {
            $content = $this->prefixLocalAnchorsWithScript($event->getContent(), $request, $event);
            $event->setContent($content);
        }

        if ($this->doXHTML_cleaning($config) === 'cached') {
            $xhtmlClean = GeneralUtility::makeInstance(HtmlUtility::class);
            $event->setContent($xhtmlClean->XHTML_clean($event->getContent()));
        }
    }

    public function onAfterCachedPageIsRendered(AfterCachedPageIsRenderedEvent $event): void
    {
        $request = $event->getRequest();
        $config = $this->getTypoScriptConfig($request);

        $localAnchorMode = $this->doLocalAnchorFix($config);
        if ($localAnchorMode === 'all' || $localAnchorMode === 'output') {
            $content = $this->prefixLocalAnchorsWithScript($event->getContent(), $request);
            $event->setContent($content);
        }

        $xhtmlMode = $this->doXHTML_cleaning($config);
        if ($xhtmlMode === 'all' || $xhtmlMode === 'output') {
            $xhtmlClean = GeneralUtility::makeInstance(HtmlUtility::class);
            $event->setContent($xhtmlClean->XHTML_clean($event->getContent()));
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function getTypoScriptConfig(ServerRequestInterface $request): array
    {
        $frontendTypoScript = $request->getAttribute('frontend.typoscript');
        $typoScriptSetupArray = $frontendTypoScript instanceof FrontendTypoScript
            ? $frontendTypoScript->getSetupArray()
            : [];

        return is_array($typoScriptSetupArray['config.'] ?? null)
            ? $typoScriptSetupArray['config.']
            : [];
    }

    /**
     * Returns the mode of Local Anchor prefixing ("all", "cached", "output" or null)
     *
     * @param array<string, mixed> $config
     */
    public function doLocalAnchorFix(array $config): ?string
    {
        return isset($config['prefixLocalAnchors']) ? (string)$config['prefixLocalAnchors'] : null;
    }

    /**
     * Substitutes all occurrences of <a href="#"... in content with <a href="[path-to-url]#"...
     */
    protected function prefixLocalAnchorsWithScript(
        string $originalContent,
        ServerRequestInterface $request,
        ?AfterCacheableContentIsGeneratedEvent $cacheableEvent = null
    ): string {
        if (!$this->context->getPropertyFromAspect('backend.user', 'isLoggedIn', false)) {
            $this->contentObjectRenderer->setRequest($request);
            $scriptPath = $this->contentObjectRenderer->getUrlToCurrentLocation();
        } else {
            // To break less existing sites, we allow the REQUEST_URI to be used for the prefix
            $scriptPath = $request->getRequestTarget();
            // Disable the cache so that these URI will not be the ones to be cached
            $cacheableEvent?->disableCaching();
        }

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
            return $originalContent;
        }

        return $replacedContent;
    }

    /**
     * Returns the mode of XHTML cleaning ("all", "cached", "none" or "output")
     *
     * @param array<string, mixed> $config
     */
    protected function doXHTML_cleaning(array $config): string
    {
        if (
            isset($config['xmlprologue']) &&
            $config['xmlprologue'] === 'none'
        ) {
            return 'none';
        }

        return (string)($config['xhtml_cleaning'] ?? 'none');
    }
}
