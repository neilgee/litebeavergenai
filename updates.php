<?php
defined( 'ABSPATH' ) || exit;

final class LiteBeaverGenAI_Updates {
	const SLUG = 'litebeavergenai';
	const REPO = 'https://github.com/neilgee/litebeavergenai';
	const CACHE = 'litebeavergenai_github_release_v1';
	private static $plugin_file;

	public static function init( $plugin_file ) {
		self::$plugin_file = $plugin_file;
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 3 );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 10, 3 );
	}

	public static function check( $update, $plugin_data, $plugin_file ) {
		if ( self::$plugin_file !== $plugin_file ) {
			return $update;
		}

		$installed = $plugin_data['Version'] ?? LiteBeaverGenAI::VERSION;
		$release = self::release();
		if ( ! $release || ! version_compare( $release['version'], $installed, '>' ) ) {
			return false;
		}

		return array(
			'id' => self::REPO,
			'slug' => self::SLUG,
			'version' => $release['version'],
			'url' => self::release_url( $release['version'] ),
			'package' => $release['package'],
			'requires' => '6.6',
			'requires_php' => '7.4',
		);
	}

	public static function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || self::SLUG !== ( $args->slug ?? '' ) ) {
			return $result;
		}

		$release = self::release();
		$version = $release['version'] ?? LiteBeaverGenAI::VERSION;
		$notes = $release['notes'] ?? '';
		$changelog = '' !== $notes ? '<p>' . nl2br( esc_html( $notes ) ) . '</p>' : '';
		$changelog .= '<p><a href="' . esc_url( self::release_url( $version ) ) . '" target="_blank" rel="noopener noreferrer">View release on GitHub</a></p>';

		return (object) array(
			'name' => 'LiteBeaverGenAI',
			'slug' => self::SLUG,
			'version' => $version,
			'homepage' => self::REPO,
			'requires' => '6.6',
			'requires_php' => '7.4',
			'download_link' => $release['package'] ?? '',
			'sections' => array(
				'description' => 'Generate Gemini images in Beaver Builder and save them to the WordPress Media Library.',
				'changelog' => $changelog,
			),
		);
	}

	private static function release_url( $version ) {
		return self::REPO . '/releases/tag/v' . $version;
	}

	private static function release() {
		$cached = get_site_transient( self::CACHE );
		if ( is_array( $cached ) ) {
			return $cached ?: false;
		}

		$response = wp_safe_remote_get( 'https://api.github.com/repos/neilgee/litebeavergenai/releases/latest', array(
			'timeout' => 5,
			'redirection' => 0,
			'sslverify' => true,
			'limit_response_size' => 262144,
			'user-agent' => self::SLUG . '/' . LiteBeaverGenAI::VERSION,
			'headers' => array( 'Accept' => 'application/vnd.github+json' ),
		) );
		$data = ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response )
			? json_decode( wp_remote_retrieve_body( $response ), true )
			: null;
		$release = self::validate_release( $data );
		set_site_transient( self::CACHE, $release ?: array(), $release ? 12 * HOUR_IN_SECONDS : 30 * MINUTE_IN_SECONDS );
		return $release;
	}

	private static function validate_release( $data ) {
		if ( ! is_array( $data ) || false !== ( $data['draft'] ?? null ) || false !== ( $data['prerelease'] ?? null ) ||
			! is_string( $data['tag_name'] ?? null ) || ! preg_match( '/^v([0-9]+\.[0-9]+\.[0-9]+)$/D', $data['tag_name'], $matches ) ||
			! is_array( $data['assets'] ?? null ) ) {
			return false;
		}

		$version = $matches[1];
		$filename = self::SLUG . '-' . $version . '.zip';
		$package = self::REPO . '/releases/download/v' . $version . '/' . $filename;
		foreach ( $data['assets'] as $asset ) {
			if ( is_array( $asset ) && $filename === ( $asset['name'] ?? '' ) && 'uploaded' === ( $asset['state'] ?? '' ) &&
				$package === ( $asset['browser_download_url'] ?? '' ) ) {
				return array(
					'version' => $version,
					'package' => $package,
					'notes' => is_string( $data['body'] ?? null ) ? substr( $data['body'], 0, 16000 ) : '',
				);
			}
		}
		return false;
	}
}
