# Upgrade

## 1.1 → 1.2

- The flex settings (direction, wrap, align-items, align-self, justify-content, align-content) have a `default` option
  that outputs no class of its own: at the smallest breakpoint nothing, above a breakpoint with a setting the class
  restoring the framework's default. The previous defaults `normal` (justify-content, align-content) and `auto`
  (align-items) rendered classes no CSS defines; a migration replaces stored values with `default`, or with inherit
  above a breakpoint with a setting.
- Configuration subclasses (framework bundles, project overrides) that set the flex option lists must rewrite them:
  - Each list maps option keys to classes and needs a `default` key mapped to the class restoring the default
    (e.g. `'default' => 'flex{{modifier}}-wrap'`).
  - `$arrFlexDirections` is renamed to `$arrFlexDirection`. An override under the old name has no effect.
  - justify-content reads `$arrJustifyContent`, no longer `$arrAlignmentContent`. align-self reads
    `$arrAlignmentSelf`, no longer `$arrAlignmentItems`.

## 1.0 → 1.1

- Column settings of legacy content elements (Contao 5.3: `form`, `accordionSingle`, `accordionStart`, `sliderStart`)
  are rendered again, as they were with `kiwi/contao-bootstrap-bundle`. Under 1.0 they had no effect. Remedy: check
  these elements for column settings that were never removed, and remove them where the layout relies on 1.0's output.
