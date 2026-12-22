import { defineConfig } from '@playwright/test';

// Takes the README picture of the store. Run it with `npm run screenshots`.
export default defineConfig( {
	testDir: './tests/screenshots',
	timeout: 60_000,
	workers: 1,
	use: {
		baseURL: process.env.E2E_BASE_URL || 'http://localhost:8090',
		locale: 'uk-UA',
		viewport: { width: 1366, height: 860 },
	},
} );
