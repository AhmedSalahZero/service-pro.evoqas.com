// Test settings for `npm test` (kept apart from vite.config.js so the
// normal build is never touched). Runs only the files in tests/js.
import { defineConfig } from 'vitest/config'
import vue from '@vitejs/plugin-vue'
import path from 'node:path'

export default defineConfig({
    // Pictures given as /images/... are plain web addresses served by Laravel's public folder.
    // Leave them alone so a screen like Sign In can be opened in a test without that folder.
    plugins: [vue({ template: { transformAssetUrls: { includeAbsolute: false } } })],
    resolve: {
        alias: { '@': path.resolve(__dirname, 'resources/js') },
    },
    test: {
        environment: 'jsdom',
        include: ['tests/js/**/*.test.js'],
        globals: false,
        // The big "every Vue file compiles" check reads ~80 files; on a slower PC it
        // needs more than the default 5 seconds.
        testTimeout: 60000,
        hookTimeout: 60000,
    },
})
