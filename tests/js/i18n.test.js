// ══════════════════════════════════════════════════════════════════
//  i18n.test.js
//
//  The English and Arabic translation files (resources/js/i18n).
//   - both files have exactly the same keys (a missing Arabic word shows
//     up as English text or a raw key on screen)
//   - no label is empty
//   - every $t('...') / t('...') a screen uses exists in English
// ══════════════════════════════════════════════════════════════════

import { describe, expect, test, vi } from 'vitest'
import en from '../../resources/js/i18n/en.js'
import ar from '../../resources/js/i18n/ar.js'
import i18n, { setLocale } from '../../resources/js/i18n/index.js'
import { JS_DIR, flatten, read, rel, walk } from './_helpers.js'

const enFlat = flatten(en)
const arFlat = flatten(ar)

describe('translation files', () => {
    test('English has a real set of labels (guard against checking nothing)', () => {
        expect(Object.keys(enFlat).length).toBeGreaterThan(100)
    })

    test('Arabic has every key English has', () => {
        const missing = Object.keys(enFlat).filter((k) => !(k in arFlat))
        expect(missing).toEqual([])
    })

    test('English has every key Arabic has', () => {
        const extra = Object.keys(arFlat).filter((k) => !(k in enFlat))
        expect(extra).toEqual([])
    })

    test('no label is empty', () => {
        const empty = [...Object.entries(enFlat), ...Object.entries(arFlat)]
            .filter(([, v]) => typeof v !== 'string' || v.trim() === '')
            .map(([k]) => k)
        expect(empty).toEqual([])
    })

    test('placeholders like {name} match between English and Arabic', () => {
        const holders = (s) => [...String(s).matchAll(/\{(\w+)\}/g)].map((m) => m[1]).sort().join(',')
        const mismatched = Object.keys(enFlat)
            .filter((k) => k in arFlat && holders(enFlat[k]) !== holders(arFlat[k]))
        expect(mismatched).toEqual([])
    })
})

describe('the translation engine', () => {
    test('translates in English and Arabic and switches page direction', () => {
        setLocale('en')
        expect(i18n.global.t('nav.dashboard')).toBe(en.nav.dashboard)
        expect(document.documentElement.getAttribute('dir')).toBe('ltr')

        setLocale('ar')
        expect(i18n.global.t('nav.dashboard')).toBe(ar.nav.dashboard)
        expect(document.documentElement.getAttribute('dir')).toBe('rtl')

        setLocale('en')
    })

    test('an unknown key shows the key itself, not a crash', () => {
        const quiet = vi.spyOn(console, 'warn').mockImplementation(() => {})   // the library warns on purpose
        expect(i18n.global.t('no.such.key')).toBe('no.such.key')
        quiet.mockRestore()
    })
})

describe('labels used by the screens exist', () => {
    test('every literal $t("key") is defined', () => {
        const missing = []
        for (const file of walk(JS_DIR, '.vue')) {
            for (const m of read(file).matchAll(/(?<![\w.])\$?t\(\s*['"]([A-Za-z0-9_.]+)['"]/g)) {
                if (!(m[1] in enFlat)) missing.push(`${rel(file)} -> ${m[1]}`)
            }
        }
        expect([...new Set(missing)]).toEqual([])
    })
})
