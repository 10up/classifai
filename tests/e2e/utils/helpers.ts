/**
 * Helpers shared by the E2E specs.
 */

/**
 * External dependencies
 */
import { execFileSync } from 'child_process';

/**
 * Plugins mapped into the test environment that the specs activate only when
 * they need them. wp-env activates every plugin it maps.
 */
export const OPTIONAL_PLUGINS = [
	'classic-editor',
	'elasticpress',
	'woocommerce',
];

/**
 * Runs a WP-CLI command in the test environment's cli container.
 *
 * @param args WP-CLI arguments, without the leading `wp`.
 * @return The command's standard output.
 */
export function wpCli( args: string[] ): string {
	return execFileSync(
		'npm',
		[ 'run', '--silent', 'wp-env:test', '--', 'run', 'cli', 'wp', ...args ],
		{ encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'pipe' ] }
	);
}
