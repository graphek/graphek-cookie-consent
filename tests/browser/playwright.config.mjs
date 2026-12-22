/**
 * Browser tests of the frontend bundle against static fixtures (no WordPress needed).
 *
 * Run `npm run build` first; the tests load build/frontend.js.
 */
import { defineConfig, devices } from '@playwright/test';

export default defineConfig( {
	testDir: '.',
	testMatch: '*.spec.mjs',
	outputDir: '../../test-results',
	forbidOnly: !! process.env.CI,
	reporter: process.env.CI ? 'github' : 'list',
	use: { ...devices[ 'Desktop Chrome' ] },
} );
