// ══════════════════════════════════════════════════════════════════
//  lastYearColours.test.js
//  Last 12 Months vs Plan: last-year figures green, plan figures blue.
//  The light theme is switched on with data-theme="light" and the light skin,
//  so the deep shades must live in the light-skin block (not in a ".light"
//  class that is never set). Both shades must be readable on white.
// ══════════════════════════════════════════════════════════════════

import { describe, expect, test } from 'vitest'
import fs from 'node:fs'
import path from 'node:path'
import { ROOT } from './_helpers.js'

const css = fs.readFileSync(path.join(ROOT, 'resources/css/app.css'), 'utf8')

const lum = (hex) => {
    const [r, g, b] = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255)
        .map((c) => (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4))
    return 0.2126 * r + 0.7152 * g + 0.0722 * b
}
const contrastOnWhite = (hex) => 1.05 / (lum(hex) + 0.05)

function block(startsWith) {
    const i = css.indexOf(startsWith)
    return css.slice(i, css.indexOf('}', i))
}
const lightSkin = block('[data-theme="light"] .zl-skin {')
const dark = block(':root')

describe('Last 12 Months vs Plan colours', () => {
    test('the light skin defines a green for last year and a blue for the plan', () => {
        expect(lightSkin).toMatch(/--fv-prior-fig:\s*#[0-9A-Fa-f]{6}/)
        expect(lightSkin).toMatch(/--fv-plan-fig:\s*#[0-9A-Fa-f]{6}/)
    })

    test('the dark theme keeps its bright green and blue', () => {
        expect(dark).toMatch(/--fv-prior-fig:\s*#4ade80/)
        expect(dark).toMatch(/--fv-plan-fig:\s*#60a5fa/)
    })

    test('on white, both light shades are deep (contrast of 7 or more)', () => {
        const get = (n) => lightSkin.match(new RegExp(`--${n}:\\s*(#[0-9A-Fa-f]{6})`))[1]
        expect(contrastOnWhite(get('fv-prior-fig'))).toBeGreaterThanOrEqual(7)
        expect(contrastOnWhite(get('fv-plan-fig'))).toBeGreaterThanOrEqual(7)
    })

    test('the light shades are darker than the dark-theme ones', () => {
        const get = (b, n) => b.match(new RegExp(`--${n}:\\s*(#[0-9A-Fa-f]{6})`))[1]
        expect(lum(get(lightSkin, 'fv-prior-fig'))).toBeLessThan(lum(get(dark, 'fv-prior-fig')))
        expect(lum(get(lightSkin, 'fv-plan-fig'))).toBeLessThan(lum(get(dark, 'fv-plan-fig')))
    })

    test('no ".light" class block carries them (that class is never set)', () => {
        expect(block('html.light {')).not.toContain('--fv-prior-fig')
    })
})

describe('Revenue figures are cyan, never red', () => {
    test('dark theme: Cyan-400', () => {
        expect(dark).toMatch(/--fv-revenue-fig:\s*#22d3ee/)
    })

    test('light skin: a deep cyan that reads on white', () => {
        const hex = lightSkin.match(/--fv-revenue-fig:\s*(#[0-9A-Fa-f]{6})/)[1]
        expect(contrastOnWhite(hex)).toBeGreaterThanOrEqual(4.5)
    })
})
