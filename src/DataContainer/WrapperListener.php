<?php

namespace Kiwi\Contao\ResponsiveBaseBundle\DataContainer;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Doctrine\DBAL\Connection;
use Kiwi\Contao\ResponsiveBaseBundle\Service\ResponsiveFrontendService;

class WrapperListener{
    /**
     * Column settings that a container hides in the backend (see the responsiveContainer_*
     * subpalettes) and that do not render while the container wins.
     */
    private const COLUMN_FIELDS = ['responsiveCols', 'responsiveOffsets'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ResponsiveFrontendService $responsiveFrontendService,
    ) {
    }

    #[AsCallback(table: 'tl_content', target: 'config.onload')]
    #[AsCallback(table: 'tl_form_field', target: 'config.onload')]
    public function addContainerSubpalette(DataContainer $objDca):void
    {
        $arrContainerSizes = (new $GLOBALS['responsive']['config'])->getContainerSizes();
        if(!$arrContainerSizes) return;

        foreach ($arrContainerSizes as $strContainerSize){
            $GLOBALS['TL_DCA'][$objDca->table]['subpalettes']["responsiveContainer_$strContainerSize"] = $GLOBALS['TL_DCA'][$objDca->table]['subpalettes']['responsiveContainer_responsiveContainerSizes'];
        }
    }

    /**
     * Clears the column settings when a record is saved as a container.
     *
     * New records get default column settings (onload getDefaults), and switching such a record
     * to a container only hides them in the backend; they stay stored. That is exactly the state
     * ContainerColumnConflictMigration resolves by switching the record back to
     * "Spalten-Element", so every following contao:migrate (e.g. on deployment) undid the
     * editor's choice of a container. Clearing the hidden values keeps the choice: nothing
     * changes in the frontend, as the container suppresses the columns anyway.
     */
    #[AsCallback(table: 'tl_content', target: 'config.onsubmit')]
    #[AsCallback(table: 'tl_form_field', target: 'config.onsubmit')]
    public function clearSuppressedColumns(DataContainer $objDca): void
    {
        $objRecord = $objDca->activeRecord;

        if (!$objRecord || !$this->responsiveFrontendService->suppressesColumns($objRecord, $objDca->table)) {
            return;
        }

        $arrFields = array_values(array_filter(
            self::COLUMN_FIELDS,
            static fn (string $strField): bool => isset($GLOBALS['TL_DCA'][$objDca->table]['fields'][$strField]['sql']),
        ));

        if (!$arrFields) {
            return;
        }

        $this->connection->update(
            $objDca->table,
            array_fill_keys($arrFields, null),
            ['id' => (int) $objDca->id],
        );
    }
}
