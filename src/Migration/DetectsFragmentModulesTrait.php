<?php

declare(strict_types=1);

namespace Kiwi\Contao\ResponsiveBaseBundle\Migration;

use Contao\ModuleProxy;

/**
 * Lists the module types rendered by a fragment controller.
 *
 * Contao registers those under $GLOBALS['FE_MOD'] with ModuleProxy as their class. 1.0 applied no
 * column or children settings to them: its getFrontendModule hook only worked on a module's legacy
 * Template, which a ModuleProxy does not have, and it shipped no frontend_module/_base.html.twig
 * handing the classes to Twig templates.
 *
 * Expects an initialized framework, which fills $GLOBALS['FE_MOD'].
 */
trait DetectsFragmentModulesTrait
{
    /**
     * @return list<string>
     */
    private static function getFragmentModuleTypes(): array
    {
        $arrTypes = [];

        foreach ($GLOBALS['FE_MOD'] ?? [] as $arrCategory) {
            foreach ((array) $arrCategory as $strType => $strClass) {
                if (\is_string($strClass) && is_a($strClass, ModuleProxy::class, true)) {
                    $arrTypes[] = (string) $strType;
                }
            }
        }

        return $arrTypes;
    }
}
