<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\PostRector\Rector\NameImportingPostRector;
use Rector\ValueObject\PhpVersion;
use Ssch\TYPO3Rector\CodeQuality\General\GeneralUtilityMakeInstanceToConstructorPropertyRector;
use Ssch\TYPO3Rector\Configuration\Typo3Option;
use Ssch\TYPO3Rector\Set\Typo3LevelSetList;
use Ssch\TYPO3Rector\Set\Typo3SetList;

$rootDir = dirname(__DIR__, 2);

return RectorConfig::configure()
    ->withPaths([
        $rootDir . '/Classes',
        $rootDir . '/Configuration',
    ])
    // Minimum PHP version of TYPO3 13 and 14
    ->withPhpVersion(PhpVersion::PHP_82)
    ->withPhpSets(php82: true)
    ->withSets([
        Typo3SetList::CODE_QUALITY,
        Typo3SetList::GENERAL,
        // Lowest supported TYPO3 version; higher sets would add code that only runs on TYPO3 14
        Typo3LevelSetList::UP_TO_TYPO3_13,
    ])
    ->withPHPStanConfigs([Typo3Option::PHPSTAN_FOR_RECTOR_PATH])
    ->withImportNames(true, true, false, true)
    ->withSkip([
        NameImportingPostRector::class => [
            $rootDir . '/Configuration/*.php',
            $rootDir . '/Configuration/**/*.php',
        ],
        // The preview listener is instantiated by the event dispatcher; keep makeInstance()
        GeneralUtilityMakeInstanceToConstructorPropertyRector::class,
    ]);
