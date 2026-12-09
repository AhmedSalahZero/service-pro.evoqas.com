import { describe, it, expect } from 'vitest'
import { readFileSync } from 'fs'
import { ROOT } from './_helpers.js'

// The scoped PlanNav style (.pn-tab[data-v-x]) can load after app.css and beat a
// same-strength light rule, leaving white labels on a light bar. The light rules
// must therefore be stronger than a scoped single-class rule.
describe('PlanNav light-theme label colours', () => {
    const css = readFileSync(`${ROOT}/resources/css/app.css`, 'utf8')

    it('base tab light rule is stronger than a scoped single-class rule', () => {
        expect(css).toContain('html[data-theme="light"] .pn-tab.pn-tab {')
    })
    it('active and accent light rules are boosted too', () => {
        expect(css).toContain('html[data-theme="light"] .pn-tab--active.pn-tab--active')
        expect(css).toContain('html[data-theme="light"] .pn-tab--accent.pn-tab--accent')
    })
    it('no weak light rule remains for the base tab', () => {
        expect(css).not.toMatch(/^\[data-theme="light"\] \.pn-tab \{/m)
    })
})
