<?php

declare(strict_types=1);

namespace Kiwi\Contao\ResponsiveBaseBundle\Migration;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Migration\AbstractMigration;
use Contao\CoreBundle\Migration\MigrationResult;
use Doctrine\DBAL\Connection;
use Kiwi\Contao\ResponsiveBaseBundle\Service\ResponsiveFrontendService;

/**
 * Replaces the flex values the 1.2 option lists dropped: `normal` (justify-content, align-content)
 * and `auto` (align-items). They were the preset defaults up to 1.1 and rendered classes no CSS
 * defines (bootstrap: justify-content-normal, align-items-auto), so they never had an effect.
 * The select keeps a value it no longer offers as "unknown option" (contao/core#920), so saving
 * does not clear them.
 *
 * Without a value at a smaller breakpoint a value becomes `default`, which renders nothing there.
 * Below a value it becomes "inherit" (the key is removed), as `default` would render a reset class
 * cancelling the smaller value, which the dead class never did.
 */
final class ObsoleteFlexValuesMigration extends AbstractMigration
{
    /**
     * field => obsolete value
     */
    private const FIELDS = [
        'responsiveJustifyContent' => 'normal',
        'responsiveAlignContent' => 'normal',
        'responsiveAlignItems' => 'auto',
    ];

    private const DEFAULT = 'default';

    public function __construct(
        private readonly Connection $connection,
        private readonly ContaoFramework $framework,
        private readonly ResponsiveFrontendService $responsiveFrontendService,
    ) {
    }

    public function getName(): string
    {
        return 'Replace the obsolete flex values normal and auto';
    }

    public function shouldRun(): bool
    {
        foreach ($this->findTargets() as $table => $fields) {
            foreach ($fields as $field) {
                if ($this->findRows($table, $field)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function run(): MigrationResult
    {
        // contao:migrate does not boot the framework, $GLOBALS['responsive'] needs it
        $this->framework->initialize();
        $breakpoints = $this->responsiveFrontendService->getConfig()->getBreakpoints();
        $total = 0;

        foreach ($this->findTargets() as $table => $fields) {
            foreach ($fields as $field) {
                foreach ($this->findRows($table, $field) as $row) {
                    $values = $this->replace(
                        unserialize($row['value'], ['allowed_classes' => false]),
                        self::FIELDS[$field],
                        $breakpoints,
                    );

                    $this->connection->update(
                        $table,
                        [$this->connection->quoteIdentifier($field) => $values ? serialize($values) : null],
                        ['id' => $row['id']],
                    );

                    ++$total;
                }
            }
        }

        return $this->createResult(true, \sprintf('Replaced the obsolete flex values in %d field(s).', $total));
    }

    /**
     * @param array<string, mixed> $values
     * @param list<string>         $breakpoints in configuration order, smallest first
     *
     * @return array<string, mixed>
     */
    private function replace(array $values, string $obsolete, array $breakpoints): array
    {
        $positions = array_flip($breakpoints);
        uksort($values, static fn ($a, $b) => ($positions[$a] ?? PHP_INT_MAX) <=> ($positions[$b] ?? PHP_INT_MAX));

        $set = false;

        foreach ($values as $breakpoint => $value) {
            if ($obsolete === $value) {
                if ($set) {
                    unset($values[$breakpoint]);
                } else {
                    $values[$breakpoint] = self::DEFAULT;
                }

                continue;
            }

            if ('' !== (string) $value && self::DEFAULT !== $value) {
                $set = true;
            }
        }

        return $values;
    }

    /**
     * @return list<array{id: int|string, value: string}>
     */
    private function findRows(string $table, string $field): array
    {
        $rows = $this->connection->fetchAllAssociative(
            \sprintf(
                'SELECT id, %s AS value FROM %s WHERE %1$s LIKE :needle',
                $this->connection->quoteIdentifier($field),
                $this->connection->quoteIdentifier($table),
            ),
            ['needle' => '%'.serialize(self::FIELDS[$field]).'%'],
        );

        // The LIKE only narrows, the stored value must be the obsolete one
        return array_values(array_filter(
            $rows,
            static fn (array $row): bool => \in_array(
                self::FIELDS[$field],
                (array) @unserialize((string) $row['value'], ['allowed_classes' => false]),
                true,
            ),
        ));
    }

    /**
     * Every table holding one of the fields: they are added to core and extension tables alike.
     *
     * @return array<string, list<string>>
     */
    private function findTargets(): array
    {
        $schemaManager = $this->connection->createSchemaManager();
        $targets = [];

        foreach ($schemaManager->listTableNames() as $table) {
            $columns = array_map(static fn ($c) => $c->getName(), $schemaManager->listTableColumns($table));
            $fields = array_values(array_intersect(array_keys(self::FIELDS), $columns));

            if ($fields) {
                $targets[$table] = $fields;
            }
        }

        return $targets;
    }
}
