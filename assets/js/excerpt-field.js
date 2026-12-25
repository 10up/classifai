/**
 * Script module providing the edit control of the excerpt field on
 * WordPress 7.2+, where the excerpt is a field of the post summary.
 *
 * The control itself is part of the excerpt generation script, which exposes
 * it on `window.classifai.excerptGeneration.ExcerptField`. The editor imports
 * this module once its scripts have run. When the excerpt generation script
 * is not loaded on the current screen, nothing is provided and the core
 * control of the field is used.
 */
const ExcerptField = window.classifai?.excerptGeneration?.ExcerptField;

export default ExcerptField
	? {
			excerpt: {
				Edit: ExcerptField,
			},
	  }
	: {};
