<?php

namespace iundd\A11yMeVideo\EventListener;

use TYPO3\CMS\Backend\Form\Exception;
use TYPO3\CMS\Backend\Form\FormDataCompiler;
use TYPO3\CMS\Backend\Form\FormDataGroup\TcaDatabaseRecord;
use TYPO3\CMS\Backend\View\Event\PageContentPreviewRenderingEvent;
use TYPO3\CMS\Core\Domain\RawRecord;
use TYPO3\CMS\Core\Domain\Record;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Fluid\View\FluidViewAdapter;

class VideoPlayerPreview
{
    /**
     * @var array
     */
    protected $supportedContentTypes = [
        'a11ymevideo_videoplayer' => 'Videoplayer',
        'a11ymevideo_videoplayer2' => 'Videoplayer2',
    ];

    protected FluidViewAdapter $view;

    /**
     * Preprocesses the preview rendering of a content element.
     *
     * @param PageContentPreviewRenderingEvent $event
     */
    public function __invoke(PageContentPreviewRenderingEvent $event)
    {
        if ($event->getTable() !== 'tt_content') {
            return;
        }

        $row = $this->getRow($event);
        if (!isset($this->supportedContentTypes[$row['CType'] ?? ''])) {
            return;
        }

        $formDataGroup = GeneralUtility::makeInstance(TcaDatabaseRecord::class);
        $formDataCompiler = GeneralUtility::makeInstance(FormDataCompiler::class);
        $formDataCompilerInput = [
            'command' => 'edit',
            'tableName' => 'tt_content',
            'vanillaUid' => (int)$row['uid'],
            'request' => $GLOBALS['TYPO3_REQUEST'],
        ];
        try {
            $result = $formDataCompiler->compile($formDataCompilerInput, $formDataGroup);
            $processedRow = $this->getProcessedData($result['databaseRow'], $result['processedTca']['columns']);

            $this->configureView($result['pageTsConfig'], $row['CType']);
            $this->view->assignMultiple(
                [
                    'row' => $row,
                    'processedRow' => $processedRow,
                ]
            );

            $event->setPreviewContent($this->view->render());
        } catch (Exception $exception) {
            $message = $GLOBALS['BE_USER']->errorMsg;
            if (empty($message)) {
                $message = $exception->getMessage() . ' ' . $exception->getCode();
            }

            $event->setPreviewContent($message);
        }
    }

    /**
     * TYPO3 13 passes the raw row array, TYPO3 14 a RecordInterface object.
     */
    protected function getRow(PageContentPreviewRenderingEvent $event): array
    {
        $record = $event->getRecord();
        if (is_array($record)) {
            return $record;
        }
        if ($record instanceof Record || $record instanceof RawRecord) {
            return $record->getRawRecord()->toArray();
        }

        return $record->toArray();
    }

    /**
     * @param array $pageTsConfig
     * @param string $contentType
     */
    protected function configureView(array $pageTsConfig, $contentType)
    {
        $this->view = GeneralUtility::makeInstance(ViewFactoryInterface::class)->create(new ViewFactoryData(request: $GLOBALS['TYPO3_REQUEST'] ?? null));

        if (empty($pageTsConfig['mod.']['web_layout.']['tt_content.']['preview.'])) {
            return;
        }

        $previewConfiguration = $pageTsConfig['mod.']['web_layout.']['tt_content.']['preview.'];
        [$extensionKey] = explode('_', $contentType, 2);
        $extensionKey .= '.';
        if (!empty($previewConfiguration[$extensionKey]['templateRootPath'])) {
            $this->view->getRenderingContext()->getTemplatePaths()->setTemplateRootPaths([
                'EXT:a11y_me_video/Resources/Private/Backend/Templates/Content/',
                $previewConfiguration[$extensionKey]['templateRootPath'],
            ]);
        }
        if (!empty($previewConfiguration[$extensionKey]['layoutRootPath'])) {
            $this->view->getRenderingContext()->getTemplatePaths()->setLayoutRootPaths([
                $previewConfiguration[$extensionKey]['layoutRootPath'],
            ]);
        }
        if (!empty($previewConfiguration[$extensionKey]['partialRootPath'])) {
            $this->view->getRenderingContext()->getTemplatePaths()->setPartialRootPaths([
                $previewConfiguration[$extensionKey]['partialRootPath'],
            ]);
        }
        $this->view->getRenderingContext()->setControllerAction($this->supportedContentTypes[$contentType]);
    }

    /**
     * @param array $databaseRow
     * @param array $processedTcaColumns
     * @return array
     */
    protected function getProcessedData(array $databaseRow, array $processedTcaColumns)
    {
        $processedRow = $databaseRow;
        foreach ($processedTcaColumns as $field => $config) {
            if (!isset($config['children'])) {
                continue;
            }
            $processedRow[$field] = [];
            foreach ($config['children'] as $child) {
                if (!$child['isInlineChildExpanded']) {
                    $formDataGroup = GeneralUtility::makeInstance(TcaDatabaseRecord::class);
                    $formDataCompiler = GeneralUtility::makeInstance(FormDataCompiler::class);
                    $formDataCompilerInput = [
                        'command' => 'edit',
                        'tableName' => $child['tableName'],
                        'vanillaUid' => $child['vanillaUid'],
                        'request' => $GLOBALS['TYPO3_REQUEST'],
                    ];
                    $child = $formDataCompiler->compile($formDataCompilerInput, $formDataGroup);
                }
                $processedRow[$field][] = $this->getProcessedData($child['databaseRow'], $child['processedTca']['columns']);
            }
        }

        return $processedRow;
    }
}
