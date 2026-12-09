// Light-theme look for Chart.js charts (FinVero style).
// Charts on pages that use the light skin get thin soft grid lines, readable axis
// numbers and blue legend names. Dark theme: nothing is changed (original values
// are remembered and restored if the user switches back).
const GRID = 'rgba(16,40,100,0.07)'
const AXIS_LINE = 'rgba(16,40,100,0.18)'
const TICK = '#44546F'
const TICK_RIGHT = '#168A4A'
const LEGEND = '#2158D6'

export const isLightTheme = () =>
    typeof document !== 'undefined' && document.documentElement.getAttribute('data-theme') === 'light'

// pick a colour for text drawn straight on a chart canvas
export const zlLight = (dark, light) => (isLightTheme() ? light : dark)

const inSkin = (chart) => !!chart?.canvas?.closest?.('.zl-skin')
const originals = new WeakMap()

function remember(chart) {
    if (originals.has(chart)) return
    const o = chart.config?.options ?? {}
    const snap = { legend: null, scales: {} }
    const lab = o.plugins?.legend?.labels
    if (lab) snap.legend = { color: lab.color, font: lab.font, generateLabels: lab.generateLabels }
    for (const [id, sc] of Object.entries(o.scales ?? {})) {
        snap.scales[id] = {
            tickColor: sc.ticks?.color,
            gridColor: sc.grid?.color, gridWidth: sc.grid?.lineWidth,
            borderColor: sc.border?.color,
            titleColor: sc.title?.color,
        }
    }
    originals.set(chart, snap)
}

export function restyleChart(chart) {
    if (!chart?.config) return
    remember(chart)
    const o = (chart.config.options ??= {})
    const snap = originals.get(chart)
    const light = isLightTheme() && inSkin(chart)

    o.plugins ??= {}
    o.plugins.legend ??= {}
    const lab = (o.plugins.legend.labels ??= {})
    if (light) {
        lab.color = LEGEND
        lab.font = { ...(snap.legend?.font ?? {}), weight: '600' }
        // Some charts build their own legend items with a fixed text colour: override it too
        const orig = snap.legend?.generateLabels
        if (typeof orig === 'function') {
            lab.generateLabels = (c) => orig(c).map((it) => ({ ...it, fontColor: LEGEND }))
        }
    } else if (snap.legend) {
        lab.color = snap.legend.color
        if (snap.legend.font === undefined) delete lab.font; else lab.font = snap.legend.font
        if (snap.legend.generateLabels !== undefined) lab.generateLabels = snap.legend.generateLabels
    }

    for (const [id, sc] of Object.entries(o.scales ?? {})) {
        const was = snap.scales[id] ?? {}
        sc.ticks ??= {}
        sc.grid ??= {}
        sc.border ??= {}
        const overlay = sc.grid.drawOnChartArea === false
        if (light) {
            sc.ticks.color = sc.position === 'right' ? TICK_RIGHT : TICK
            if (!overlay) { sc.grid.color = GRID; sc.grid.lineWidth = 1 }
            sc.border.color = AXIS_LINE
            if (sc.title) sc.title.color = TICK
        } else {
            sc.ticks.color = was.tickColor
            if (!overlay) { sc.grid.color = was.gridColor; sc.grid.lineWidth = was.gridWidth }
            sc.border.color = was.borderColor
            if (sc.title) sc.title.color = was.titleColor
        }
    }
}

const plugin = {
    id: 'zvLightTheme',
    beforeInit: (chart) => restyleChart(chart),
}

let installed = false
export function installChartTheme() {
    if (installed || typeof window === 'undefined') return
    installed = true
    let current = window.Chart
    const register = (C) => { try { C?.register?.(plugin) } catch (e) { /* ignore */ } }
    if (current) register(current)
    // Pages load Chart.js on demand; register our plugin the moment it appears.
    try {
        Object.defineProperty(window, 'Chart', {
            configurable: true,
            get: () => current,
            set: (v) => { current = v; register(v) },
        })
    } catch (e) { /* ignore */ }
    // Theme switched while charts are on screen: restyle and redraw them.
    window.addEventListener('fv-theme-changed', () => {
        const C = window.Chart
        if (!C?.instances) return
        Object.values(C.instances).forEach((ch) => { restyleChart(ch); ch.update('none') })
    })
}
