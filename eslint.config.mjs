import ranWordPress from '@rocketsarenostalgic/quality-config/eslint/wordpress';

export default [
	{ ignores: ['.agents/', '.codex/', 'dist/', 'vendor/'] },
	...ranWordPress,
];
