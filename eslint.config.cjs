/**
 * ESLint: finds mistakes, deliberately no formatting rules (see plan.md,
 * "Linter für JavaScript und CSS").
 */
const js = require( '@eslint/js' );
const globals = require( 'globals' );

module.exports = [
	// The second line exists only locally.
	{ ignores: [
		'**/build/**', 'vendor/**', 'node_modules/**',
		'.claude/**', 'docs/.demo/**', 'test-results/**', 'playwright-report/**',
	] },
	js.configs.recommended,
	{
		linterOptions: { reportUnusedDisableDirectives: 'error' },
		rules: {
			eqeqeq: [ 'error', 'always', { null: 'ignore' } ],
			'no-shadow': 'error',
			'no-unused-vars': [ 'error', { caughtErrors: 'none' } ],
			'no-implicit-globals': 'error',
			'no-use-before-define': [ 'error', { functions: false } ],
			'no-eval': 'error',
			'no-implied-eval': 'error',
			'no-unused-expressions': 'error',
			'no-self-compare': 'error',
			'array-callback-return': 'error',
			'block-scoped-var': 'error',
		},
	},
	// Shipped as they are, without a build step.
	{
		files: [ 'assets/js/**' ],
		languageOptions: {
			sourceType: 'script',
			ecmaVersion: 2020,
			globals: { ...globals.browser, wp: 'readonly', jQuery: 'readonly', ajaxurl: 'readonly' },
		},
	},
	{
		files: [ 'blocks/**' ],
		languageOptions: {
			sourceType: 'module',
			parserOptions: { ecmaFeatures: { jsx: true } },
			globals: globals.browser,
		},
	},
	// Node; the browser globals are for the functions run inside the page.
	{
		files: [ 'bin/**', 'tests-browser/**' ],
		languageOptions: { globals: { ...globals.node, ...globals.browser } },
	},
	{
		files: [ 'bin/**/*.js', 'tests-browser/**/*.js', '*.js' ],
		languageOptions: { sourceType: 'commonjs' },
	},
];
