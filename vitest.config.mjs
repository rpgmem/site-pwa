import { defineConfig } from 'vitest/config';

export default defineConfig( {
	test: {
		environment: 'jsdom',
		include: [ 'tests/js/**/*.test.js' ],
		coverage: {
			provider: 'v8',
			// Every script, so one no test loads counts as uncovered rather
			// than vanishing from the figure.
			include: [ 'assets/js/**/*.js' ],
			// The `.min.js` build outputs are the same code, minified.
			exclude: [ 'assets/js/**/*.min.js' ],
			reporter: [ 'text-summary' ],
			// The floor rule of CLAUDE.md ("Quality gates"): the highest of 90%,
			// the measured figure minus 5 points, and this value. Raised to 91
			// in #321, which measured 96.7% lines.
			thresholds: { lines: 91 },
		},
	},
} );
