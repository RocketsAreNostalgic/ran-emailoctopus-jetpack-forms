export default {
	extends: ['@rocketsarenostalgic/quality-config/stylelint/wordpress'],
	// Generated from the immutable Admin Shell dependency; checked by Composer parity.
	ignoreFiles: ['assets/ran-admin-shell.css', 'dist/**', 'vendor/**'],
	rules: {
		// The shared rule allows only kebab-case. The shipped class names use BEM
		// elements (block__element), and renaming them would change the admin markup.
		'selector-class-pattern':
			'^[a-z][a-z0-9]*(?:-[a-z0-9]+)*(?:__[a-z0-9]+(?:-[a-z0-9]+)*)?$',
	},
};
