/**
 * Admin tests against a local test site (CONTRIBUTING.md), logged in as an
 * administrator. Not part of CI: they need the lab with this plugin symlinked.
 *
 * Environment: GRAPHEK_CC_LAB_URL (default http://consent-lab.test), WP_USERNAME and
 * WP_PASSWORD of an administrator (required, not stored in the repository).
 */
import { defineConfig, devices } from '@playwright/test';

export default defineConfig( {
	testDir: '.',
	testMatch: '*.spec.mjs',
	outputDir: '../../test-results/lab',
	globalSetup: './login.mjs',
	forbidOnly: !! process.env.CI,
	reporter: 'list',
	use: {
		...devices[ 'Desktop Chrome' ],
		baseURL: process.env.GRAPHEK_CC_LAB_URL || 'http://consent-lab.test',
		storageState: 'test-results/lab/.auth.json',
	},
} );
