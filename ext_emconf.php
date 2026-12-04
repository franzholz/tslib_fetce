<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'Frontend TCE',
    'description' => 'It brings the removed TYPO3 4.x class tslib_feTCE, the legacy FORM and SEARCHRESULT content objects, and the processScript FEData setup back into TYPO3 14 and later. This is needed by extensions based on the former TYPO3 FORM like tt_board and tt_guest.
',
    'category' => 'plugin',
    'version' => '0.12.0',
    'state' => 'stable',
    'author' => 'Franz Holzinger',
    'author_email' => 'franz@ttproducts.de',
    'author_company' => 'jambage.com',
    'constraints' => [
        'depends' => [
            'php' => '8.2.0-8.5.99',
            'typo3' => '14.0.0-14.3.99',
            'div2007' => '2.4.10-0.0.0',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
];
