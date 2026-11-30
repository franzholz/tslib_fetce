<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') || die();

(static function (): void {
    // Register CType "mailform"
    ExtensionManagementUtility::addPlugin(
        [
            'label' => 'LLL:EXT:tslib_fetce/Resources/Private/Language/locallang.xlf:tt_content.CType.mailform',
            'value' => 'mailform',
            'icon' => 'content-elements-mailform',
            'group' => 'forms',
        ],
        'CType',
        'tslib_fetce'
    );

    $GLOBALS['TCA']['tt_content']['types']['mailform'] = [
        'showitem' => '
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:general,
                --palette--;;general,
                --palette--;;headers,
                bodytext;LLL:EXT:tslib_fetce/Resources/Private/Language/locallang.xlf:tt_content.bodytext.mailform,
                pages;LLL:EXT:tslib_fetce/Resources/Private/Language/locallang.xlf:tt_content.pages.mailform,
                subheader;LLL:EXT:tslib_fetce/Resources/Private/Language/locallang.xlf:tt_content.subheader.mailform,
            --div--;LLL:EXT:frontend/Resources/Private/Language/locallang_ttc.xlf:tabs.appearance,
                --palette--;;frames,
                --palette--;;appearanceLinks,
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:language,
                --palette--;;language,
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access,
                --palette--;;hidden,
                --palette--;;access,
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:categories,
                categories,
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:notes,
                rowDescription,
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:extended,
        ',
    ];

    // Register CType "search"
    ExtensionManagementUtility::addPlugin(
        [
            'label' => 'LLL:EXT:tslib_fetce/Resources/Private/Language/locallang.xlf:tt_content.CType.search',
            'value' => 'search',
            'icon' => 'content-elements-searchform',
            'group' => 'forms',
        ],
        'CType',
        'tslib_fetce'
    );

    $GLOBALS['TCA']['tt_content']['types']['search'] = [
        'showitem' => '
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:general,
                --palette--;;general,
                --palette--;;headers,
                pages;LLL:EXT:tslib_fetce/Resources/Private/Language/locallang.xlf:tt_content.pages.search,
            --div--;LLL:EXT:frontend/Resources/Private/Language/locallang_ttc.xlf:tabs.appearance,
                --palette--;;frames,
                --palette--;;appearanceLinks,
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:language,
                --palette--;;language,
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access,
                --palette--;;hidden,
                --palette--;;access,
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:categories,
                categories,
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:notes,
                rowDescription,
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:extended,
        ',
    ];
})();
