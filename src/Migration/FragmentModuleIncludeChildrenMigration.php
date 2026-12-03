<?php

declare(strict_types=1);

namespace Kiwi\Contao\ResponsiveBaseBundle\Migration;

use Contao\Controller;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Migration\AbstractMigration;
use Contao\CoreBundle\Migration\MigrationResult;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Kiwi\Contao\ResponsiveBaseBundle\Service\ResponsiveModuleClassResolver;

/**
 * Switches off the children override of "module" content elements placing a fragment module.
 *
 * 1.0 never applied children settings to fragment modules ({@see DetectsFragmentModulesTrait}).
 * Since 1.1 frontend_module/_base.html.twig hands them to the template as "items_attributes",
 * resolved from the outermost includer: a "module" element whose addResponsiveChildren is on wins
 * over the module. That field defaults to '1', so most of these elements carry a '1' and children
 * values nobody chose - left on, they would now replace the module's own settings, or add classes
 * to a list that never had any.
 *
 * Disabling the toggle makes the element transparent; whatever the module itself renders decides,
 * as before. Fragment modules computing their children classes themselves (e.g. from the element's
 * row, whatever its toggle) are unaffected.
 *
 * Kept are elements whose override was evidently set by an editor: 1.0 showed the toggle and its
 * children fields only for container modules (includePalettes.container), so an element placing
 * one and holding values other than the field defaults was edited. Applying those now fixes
 * settings 1.0 displayed but ignored. Everywhere else the toggle was hidden, so neither the '1' nor
 * the values were a decision.
 *
 * Elements placing a wrapper module are left alone: their toggle is never honoured
 * ({@see ResponsiveModuleClassResolver::offersChildrenOverride()}).
 *
 * Runs only on the upgrade from 1.0 ({@see DetectsUpgradeFrom10Trait}), so overrides enabled
 * deliberately afterwards are kept. Installs that ran a 1.1 development version are not detected
 * and have to be checked by hand.
 */
class FragmentModuleIncludeChildrenMigration extends AbstractMigration
{
    use DetectsFragmentModulesTrait;
    use DetectsUpgradeFrom10Trait;

    /** @var list<int>|null */
    private ?array $arrTargets = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly ContaoFramework $framework,
    ) {
    }

    public function getName(): string
    {
        return 'Kiwi Responsive Base: disable children overrides of module elements placing a fragment module';
    }

    public function shouldRun(): bool
    {
        if (!$this->hasRequiredColumns() || !$this->isUpgradeFrom10($this->connection)) {
            return false;
        }

        return $this->collectTargets() !== [];
    }

    public function run(): MigrationResult
    {
        $arrTargets = $this->collectTargets();

        $intElements = (int) $this->connection->executeStatement(
            "UPDATE tl_content SET addResponsiveChildren = '' WHERE id IN (:ids)",
            ['ids' => $arrTargets],
            ['ids' => ArrayParameterType::INTEGER],
        );

        $this->arrTargets = null;

        return $this->createResult(true, sprintf(
            'Disabled the children settings override of %d module element(s) placing a fragment module. '
            . '1.0 never applied it to those modules; 1.1 would replace the module\'s own settings with it.',
            $intElements,
        ));
    }

    /**
     * @return list<int>
     */
    private function collectTargets(): array
    {
        if ($this->arrTargets !== null) {
            return $this->arrTargets;
        }

        $this->arrTargets = [];

        // contao:migrate does not boot the framework; $GLOBALS['FE_MOD'], the DCA and
        // $GLOBALS['responsive'] need it
        $this->framework->initialize();
        Controller::loadDataContainer('tl_content');

        $arrTypes = array_values(array_diff(
            self::getFragmentModuleTypes(),
            array_keys(ResponsiveModuleClassResolver::WRAPPER_MODULES),
        ));

        if ($arrTypes === []) {
            return $this->arrTargets;
        }

        $arrContainerTypes = array_keys($GLOBALS['responsive']['tl_module']['includePalettes']['container'] ?? []);
        $arrFields = $this->getChildrenFields();

        $rows = $this->connection->fetchAllAssociative(
            sprintf(
                "SELECT c.id, m.type AS moduleType%s FROM tl_content c JOIN tl_module m ON m.id = c.module
                    WHERE c.type = 'module' AND COALESCE(c.addResponsiveChildren, '') NOT IN ('', '0') AND m.type IN (:types)",
                implode('', array_map(fn ($f) => ', c.' . $this->connection->quoteIdentifier($f), $arrFields)),
            ),
            ['types' => $arrTypes],
            ['types' => ArrayParameterType::STRING],
        );

        foreach ($rows as $row) {
            if (\in_array($row['moduleType'], $arrContainerTypes, true) && $this->differsFromDefaults($row, $arrFields)) {
                continue;
            }

            $this->arrTargets[] = (int) $row['id'];
        }

        return $this->arrTargets;
    }

    /**
     * The fields behind the element's toggle that exist in the database: fields added after 1.0
     * (e.g. contao-bootstrap's gutter) are not there yet on the upgrade run.
     *
     * @return list<string>
     */
    private function getChildrenFields(): array
    {
        $arrColumns = array_map(
            static fn ($col) => strtolower($col->getName()),
            $this->connection->createSchemaManager()->listTableColumns('tl_content'),
        );

        $arrFields = array_filter(explode(',', (string) ($GLOBALS['TL_DCA']['tl_content']['subpalettes']['addResponsiveChildren'] ?? '')));

        return array_values(array_filter($arrFields, static fn ($f) => \in_array(strtolower($f), $arrColumns, true)));
    }

    /**
     * @param list<string> $arrFields
     */
    private function differsFromDefaults(array $row, array $arrFields): bool
    {
        foreach ($arrFields as $strField) {
            $arrDefault = self::normalize($GLOBALS['TL_DCA']['tl_content']['fields'][$strField]['default'] ?? null);

            if (self::normalize(@unserialize((string) ($row[$strField] ?? ''), ['allowed_classes' => false])) !== $arrDefault) {
                return true;
            }
        }

        return false;
    }

    /**
     * Breakpoint => value with empty breakpoints dropped and values as strings, so ['xs' => 1]
     * from the DCA equals a stored ['xs' => '1'].
     *
     * @return array<string, string>
     */
    private static function normalize(mixed $varValue): array
    {
        if (!\is_array($varValue)) {
            return [];
        }

        $arrValue = array_map('strval', array_filter($varValue, static fn ($v) => (string) $v !== ''));
        ksort($arrValue);

        return $arrValue;
    }

    private function hasRequiredColumns(): bool
    {
        $schemaManager = $this->connection->createSchemaManager();

        if (!$schemaManager->tablesExist(['tl_content', 'tl_module'])) {
            return false;
        }

        $arrContent = array_map(static fn ($col) => strtolower($col->getName()), $schemaManager->listTableColumns('tl_content'));

        return \in_array('addresponsivechildren', $arrContent, true)
            && \in_array('module', $arrContent, true);
    }
}
