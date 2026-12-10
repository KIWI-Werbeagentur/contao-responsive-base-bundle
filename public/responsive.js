/**
 * @deprecated Deprecated since kiwi/contao-responsive-base 1.1, to be removed in 2.0, together with
 *             window.responsiveSize, window.KiwiBootstrap, the "responsiveUpdate" event and
 *             window.arrBreakpoints:
 *             - the --responsive-* custom properties are now provided via CSS, available on first paint
 *             - in JS, use window.KiwiResponsive (current(), config(), up(), down(), onChange())
 */
window.responsiveSize = {}

window.KiwiBootstrap = new (function () {
    let size = window.innerWidth

    // The --responsive-* properties now come from CSS (see ResponsiveAssetsListener) and follow the
    // media queries right away. Only set the ones the CSS does not provide (e.g. values it leaves out),
    // so inline values do not override the CSS ones (or project overrides of them).
    let inlineProperties = []

    const updateProperties = () => {
        const body = document.body

        inlineProperties.forEach(name => body.style.removeProperty(name))
        inlineProperties = []

        const computed = getComputedStyle(body)
        const missing = Object.entries(window.responsiveSize)
            .map(([key, value]) => [`--responsive-${key}`, value])
            .filter(([name]) => computed.getPropertyValue(name).trim() === '')

        missing.forEach(([name, value]) => {
            body.style.setProperty(name, value)
            inlineProperties.push(name)
        })
    }

    const updateSize = (size)=>{
        if(size.key != window.responsiveSize.key){
            const prevSize = window.responsiveSize
            window.responsiveSize = size

            updateProperties()
            window.dispatchEvent(new CustomEvent('responsiveUpdate', {'detail': {prevSize, size}}))
        }
    }

    const checkSize = () => {
        let strTargetBreakpoint
        size = window.innerWidth

        for (const [key, value] of Object.entries(window.arrBreakpoints)) {
            if (size >= value.breakpoint) {
                strTargetBreakpoint = {key:key,...value}
                continue
            }
            break
        }

        updateSize(strTargetBreakpoint)
    }

    let fnResize = setTimeout(() => {
    })

    window.addEventListener('resize', () => {
        clearTimeout(fnResize)
        fnResize = setTimeout(checkSize, 300)
    })

    window.addEventListener('load', () => {
        window.dispatchEvent(new Event('resize'))
    })

    return this;
})();
