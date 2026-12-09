// ══════════════════════════════════════════════════════════════════
//  lightSkinPaths.test.js
//  The light theme is switched on page by page, by the page address, in the
//  layout. Company management and User management must get it too, and an
//  address that is not one of them must not.
// ══════════════════════════════════════════════════════════════════

import { describe, expect, test } from 'vitest'
import fs from 'node:fs'
import path from 'node:path'
import { ROOT } from './_helpers.js'

const src = fs.readFileSync(path.join(ROOT, 'resources/js/Layouts/AuthenticatedLayout.vue'), 'utf8')
const literal = /const LIGHT_SKIN_PATHS = (\/.*\/)\n/.exec(src)[1]
const re = new Function(`return ${literal}`)()

describe('light theme page addresses', () => {
    test.each([
        '/companies', '/companies?page=2', '/companies/create', '/companies/5', '/companies/5/edit',
        '/users', '/users/create', '/users/7/edit', '/users?search=a',
        '/companies/5/tools/price-calculator', '/companies/5/plans', '/loan-engine',
    ])('%s is on the light skin', (url) => expect(re.test(url)).toBe(true))

    test.each(['/dashboard', '/profile', '/alerts', '/tasks', '/login', '/usersx', '/companiesx'])(
        '%s is not changed', (url) => expect(re.test(url)).toBe(false))
})
