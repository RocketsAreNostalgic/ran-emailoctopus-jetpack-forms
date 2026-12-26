import ranWordPress from '@rocketsarenostalgic/quality-config/eslint/wordpress';

export default [
	{ ignores: ['.agents/', '.codex/', 'dist/', 'vendor/'] },
	...ranWordPress,
	{
		// Named functions need JSDoc. Callbacks passed straight to another function don't.
		rules: {
			'jsdoc/require-jsdoc': [
				'error',
				{
					enableFixer: false,
					contexts: [
						'VariableDeclarator > ArrowFunctionExpression',
						'VariableDeclarator > FunctionExpression',
						'ExportDefaultDeclaration > ArrowFunctionExpression',
					],
					require: { FunctionDeclaration: true },
				},
			],
		},
	},
];
