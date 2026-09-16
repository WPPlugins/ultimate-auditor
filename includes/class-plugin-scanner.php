<?php
/**
 * Plugin Scanner class — detects installed plugins, builds scan payloads
 *
 * @package UltimateAuditor
 */

declare(strict_types=1);

namespace UltimateAuditor; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedNamespaceFound -- "UltimateAuditor" is the plugin's namespace prefix.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Plugin_Scanner
 */
class Plugin_Scanner {

	/**
	 * Get all installed plugins enriched with metadata.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_installed_plugins(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugins  = get_plugins();
		$enriched = array();

		foreach ( $plugins as $plugin_file => $plugin_data ) {
			$slug = dirname( $plugin_file );
			if ( '.' === $slug ) {
				$slug = basename( $plugin_file, '.php' );
			}

			$plugin_uri = $plugin_data['PluginURI'] ?? '';
			$is_wporg   = $this->is_wporg_plugin( $slug, $plugin_uri );

			$enriched[ $plugin_file ] = array(
				'name'        => $plugin_data['Name'] ?? $slug,
				'version'     => $plugin_data['Version'] ?? '',
				'slug'        => $slug,
				'is_wporg'    => $is_wporg,
				'is_active'   => is_plugin_active( $plugin_file ),
				'plugin_file' => $plugin_file,
				'plugin_uri'  => $plugin_uri,
				'author'      => $plugin_data['Author'] ?? '',
			);
		}

		return $enriched;
	}

	/**
	 * Determine if a plugin is a genuine WordPress.org plugin.
	 *
	 * Two-step check:
	 * 1. If the Plugin URI explicitly points to wordpress.org/plugins/ → true.
	 * 2. Otherwise, check the update_plugins transient — but also verify the
	 *    entry's url/package comes from wordpress.org, not a premium self-update
	 *    hook. Premium plugins (e.g. servmask extensions) register themselves in
	 *    the transient with their own update URLs, which lets us tell them apart
	 *    from genuine WP.org plugins like Akismet or Formidable Forms (free).
	 *
	 * @param string $slug       Plugin slug (folder name).
	 * @param string $plugin_uri Plugin URI header value.
	 * @return bool
	 */
	public function is_wporg_plugin( string $slug, string $plugin_uri = '' ): bool {
		// Fast path: Plugin URI explicitly says wordpress.org.
		if ( strpos( $plugin_uri, 'wordpress.org/plugins/' ) !== false ) {
			return true;
		}

		// Check the update_plugins transient, but verify the update entry
		// originates from WP.org — not from a premium self-update hook.
		$update_plugins = get_site_transient( 'update_plugins' );

		if ( ! is_object( $update_plugins ) ) {
			return false;
		}

		$lists = array(
			$update_plugins->response ?? array(),
			$update_plugins->no_update ?? array(),
		);

		foreach ( $lists as $list ) {
			foreach ( $list as $data ) {
				if ( ! isset( $data->slug ) || $data->slug !== $slug ) {
					continue;
				}

				// Confirm this entry was set by WordPress.org (not a premium hook).
				$url     = $data->url ?? '';
				$package = $data->package ?? '';

				if (
					strpos( $url, 'wordpress.org' ) !== false ||
					strpos( $package, 'downloads.wordpress.org' ) !== false
				) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Get the plugin's private upload directory, creating it if needed.
	 *
	 * @return string|false Absolute path to the directory, or false on failure.
	 */
	public function get_upload_dir() {
		$upload_dir = wp_upload_dir();
		$base       = $upload_dir['basedir'] . '/plugin-auditor';

		if ( ! file_exists( $base ) ) {
			wp_mkdir_p( $base );
		}

		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		if ( $wp_filesystem ) {
			// Protect directory with .htaccess.
			$htaccess = $base . '/.htaccess';
			if ( ! file_exists( $htaccess ) ) {
				$wp_filesystem->put_contents( $htaccess, "Order deny,allow\nDeny from all\n", FS_CHMOD_FILE );
			}

			// Add an empty index.php to prevent directory listing.
			$index = $base . '/index.php';
			if ( ! file_exists( $index ) ) {
				$wp_filesystem->put_contents( $index, "<?php\n// Silence is golden.\n", FS_CHMOD_FILE );
			}
		}

		return is_dir( $base ) ? $base : false;
	}

	/**
	 * Directories to skip entirely — not worth scanning and inflate ZIP size.
	 *
	 * @var array<string>
	 */
	private const SKIP_DIRS = array(
		'node_modules',
		'.git',
		'.svn',
		'.hg',
		'vendor/bin',   // composer binary stubs.
		'tests',
		'test',
		'Tests',
		'Test',
		'docs',
		'examples',
		'demo',
	);

	/**
	 * Extensions that are already compressed or binary — store without DEFLATE
	 * to avoid wasting CPU for zero size benefit.
	 *
	 * @var array<string>
	 */
	private const STORE_EXTENSIONS = array(
		// Images.
		'jpg',
		'jpeg',
		'png',
		'gif',
		'webp',
		'avif',
		'ico',
		'bmp',
		// Fonts.
		'woff',
		'woff2',
		'eot',
		'ttf',
		'otf',
		// Audio / video.
		'mp3',
		'mp4',
		'ogg',
		'webm',
		'mov',
		// Archives.
		'zip',
		'gz',
		'bz2',
		'xz',
		'rar',
		'7z',
		// Compiled / binary.
		'so',
		'dll',
		'exe',
		'phar',
		// PDF.
		'pdf',
	);

	/**
	 * File names to skip unconditionally.
	 *
	 * @var array<string>
	 */
	private const SKIP_FILES = array(
		'.DS_Store',
		'Thumbs.db',
		'.gitignore',
		'.gitkeep',
		'.gitattributes',
		'.editorconfig',
		'.eslintrc',
		'.eslintrc.js',
		'.eslintrc.json',
		'.prettierrc',
		'.phpcs.xml',
		'phpcs.xml',
		'phpunit.xml',
		'phpunit.xml.dist',
		'composer.lock',
		'package-lock.json',
		'yarn.lock',
	);

	/**
	 * Delete orphaned ZIP files from the plugin upload directory.
	 *
	 * Called at the start of every zip_plugin() — no cron required.
	 * Any .zip file older than 10 minutes is considered orphaned (the
	 * prepare-rescan token TTL is 5 minutes, so 10 min is a safe buffer).
	 *
	 * @param string $upload_dir Absolute path to the plugin upload directory.
	 */
	private function sweep_orphaned_zips( string $upload_dir ): void {
		$max_age = 10 * MINUTE_IN_SECONDS; // 600 seconds

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$files = @glob( $upload_dir . '/*.zip' );

		if ( empty( $files ) ) {
			return;
		}

		$cutoff = time() - $max_age;

		foreach ( $files as $file ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_file( $file ) && @filemtime( $file ) < $cutoff ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * Create a ZIP archive of a plugin folder.
	 *
	 * Uses DEFLATE (level 6) for text-based files (PHP, CSS, JS, etc.) and
	 * CM_STORE for already-compressed or binary files (images, fonts, archives)
	 * to avoid wasting CPU for zero size benefit.
	 *
	 * Skips dev/build directories (node_modules, .git, tests) and junk files
	 * (.DS_Store, lock files, config dotfiles) that should not be scanned.
	 *
	 * @param string $plugin_dir Absolute path to the plugin directory.
	 * @return string|false Path to the ZIP file on success, false on failure.
	 */
	public function zip_plugin( string $plugin_dir ) {
		if ( ! is_dir( $plugin_dir ) ) {
			return false;
		}

		if ( ! class_exists( 'ZipArchive' ) ) {
			return false;
		}

		$upload_dir = $this->get_upload_dir();
		if ( ! $upload_dir ) {
			return false;
		}

		// Sweep for orphaned ZIPs before creating a new one.
		// A ZIP is orphaned when a prepare-rescan token is never consumed
		// (e.g. our server timed out). The transient expires after 5 minutes
		// but leaves the file on disk. We clean up anything older than 10
		// minutes — safely past the token TTL with a buffer.
		$this->sweep_orphaned_zips( $upload_dir );

		$zip_path = $upload_dir . '/' . basename( $plugin_dir ) . '-' . time() . '.zip';
		$zip      = new \ZipArchive();

		if ( $zip->open( $zip_path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) !== true ) {
			return false;
		}

		$plugin_dir = rtrim( $plugin_dir, '/' );
		$base_dir   = basename( $plugin_dir );

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $plugin_dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::LEAVES_ONLY
		);

		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() ) {
				continue;
			}

			$file_path = $file->getRealPath();

			// Skip junk files by name.
			if ( in_array( $file->getFilename(), self::SKIP_FILES, true ) ) {
				continue;
			}

			// Skip dev/build directories anywhere in the path.
			$relative_path = substr( $file_path, strlen( $plugin_dir ) + 1 );
			$path_parts    = explode( DIRECTORY_SEPARATOR, $relative_path );
			$skip          = false;
			foreach ( $path_parts as $part ) {
				if ( in_array( $part, self::SKIP_DIRS, true ) ) {
					$skip = true;
					break;
				}
			}
			if ( $skip ) {
				continue;
			}

			$zip_relative = $base_dir . '/' . str_replace( DIRECTORY_SEPARATOR, '/', $relative_path );
			$extension    = strtolower( pathinfo( $file_path, PATHINFO_EXTENSION ) );

			if ( in_array( $extension, self::STORE_EXTENSIONS, true ) ) {
				// Binary / pre-compressed — store without deflating.
				$zip->addFile( $file_path, $zip_relative );
				$index = $zip->locateName( $zip_relative );
				if ( false !== $index ) {
					$zip->setCompressionIndex( $index, \ZipArchive::CM_STORE );
				}
			} else {
				// Text-based — deflate at level 6 (best speed/size balance).
				$zip->addFile( $file_path, $zip_relative );
				$index = $zip->locateName( $zip_relative );
				if ( false !== $index ) {
					$zip->setCompressionIndex( $index, \ZipArchive::CM_DEFLATE, 6 );
				}
			}
		}

		$zip->close();

		return file_exists( $zip_path ) ? $zip_path : false;
	}
}
