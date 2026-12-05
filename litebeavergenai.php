<?php
/**
 * Plugin Name: LiteBeaverGenAI
 * Description: Generate Gemini images from Beaver Builder photo and background settings, and save them as standard WordPress attachments.
 * Version: 0.1.18
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Update URI: https://github.com/neilgee/litebeavergenai
 * License: GPL-2.0-or-later
 * Text Domain: litebeavergenai
 */

defined( 'ABSPATH' ) || exit;

final class LiteBeaverGenAI {
	const VERSION = '0.1.18';
	const KEY_OPTION = 'litebeavergenai_gemini_key';
	const WEBP_OPTION = 'litebeavergenai_save_webp';
	const MODEL_OPTION = 'litebeavergenai_image_model';
	const AJAX_ACTION = 'litebeavergenai_generate';
	const SAVE_ACTION = 'litebeavergenai_save_image';
	const KEY_MASK = '********';
	const SETTINGS_PAGE = 'litebeavergenai';
	const DEFAULT_MODEL = 'gemini-3.1-flash-image';
	const IMAGE_MODELS = array(
		'gemini-3.1-flash-image' => 'Nano Banana 2 (default) · US$0.067',
		'gemini-nano-banana-2.1' => 'Nano Banana 2.1 · US$0.0336',
		'gemini-3-pro-image'     => 'Nano Banana Pro · US$0.134',
	);
	const MAX_IMAGE_BYTES = 8388608;
	const MAX_IMAGE_DIMENSION = 4096;
	const IMAGE_EXTENSIONS = array( 'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp' );

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_settings_page' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( __CLASS__, 'plugin_links' ) );
		add_action( 'admin_post_litebeavergenai_save', array( __CLASS__, 'save_settings' ) );
		add_action( 'fl_builder_ui_enqueue_scripts', array( __CLASS__, 'enqueue_editor' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_legacy_editor' ), 30 );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( __CLASS__, 'generate' ) );
		add_action( 'wp_ajax_' . self::SAVE_ACTION, array( __CLASS__, 'save_selected' ) );
	}

	public static function plugin_links( $links ) {
		if ( current_user_can( 'manage_options' ) ) {
			array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::SETTINGS_PAGE ) ) . '">Settings</a>' );
		}
		return $links;
	}

	private static function key() {
		if ( self::has_config_key() ) {
			return (string) LITEBEAVERGENAI_GEMINI_API_KEY;
		}
		return (string) get_option( self::KEY_OPTION, '' );
	}

	private static function has_config_key() {
		return defined( 'LITEBEAVERGENAI_GEMINI_API_KEY' ) && LITEBEAVERGENAI_GEMINI_API_KEY;
	}

	private static function model() {
		$model = get_option( self::MODEL_OPTION, self::DEFAULT_MODEL );
		return is_string( $model ) && isset( self::IMAGE_MODELS[ $model ] ) ? $model : self::DEFAULT_MODEL;
	}

	public static function add_settings_page() {
		add_options_page( 'LiteBeaverGenAI', 'LiteBeaverGenAI', 'manage_options', self::SETTINGS_PAGE, array( __CLASS__, 'settings_page' ) );
	}

	public static function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$notice = sanitize_key( self::input( $_GET, 'key_status' ) );
		?>
		<div class="wrap">
			<h1>LiteBeaverGenAI</h1>
			<?php if ( 'saved' === $notice ) : ?>
				<div class="notice notice-success"><p>Gemini API key saved.</p></div>
			<?php elseif ( 'removed' === $notice ) : ?>
				<div class="notice notice-success"><p>Saved Gemini API key removed.</p></div>
			<?php elseif ( 'invalid' === $notice ) : ?>
				<div class="notice notice-error"><p>Enter a valid Google AI Studio API key.</p></div>
			<?php elseif ( 'settings' === $notice ) : ?>
				<div class="notice notice-success"><p>Settings saved.</p></div>
			<?php endif; ?>
			<p>Image generation is billed through the Google project associated with your API key.</p>
			<?php if ( ! class_exists( 'FLBuilderModel' ) ) : ?>
				<p>Activate Beaver Builder to use image generation in its editor.</p>
			<?php endif; ?>
			<?php if ( self::has_config_key() ) : ?>
				<p>The Gemini API key is configured in <code>wp-config.php</code>.</p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="litebeavergenai_save">
				<?php wp_nonce_field( 'litebeavergenai_save' ); ?>
				<table class="form-table" role="presentation">
					<?php if ( ! self::has_config_key() ) : ?>
						<tr>
							<th scope="row"><label for="litebeavergenai-key">Google AI Studio API key</label></th>
							<td>
								<input class="regular-text" id="litebeavergenai-key" name="gemini_key" type="password" value="<?php echo esc_attr( self::key() ? self::KEY_MASK : '' ); ?>" autocomplete="new-password" maxlength="256" aria-describedby="litebeavergenai-key-help">
								<p class="description" id="litebeavergenai-key-help">
									<?php echo self::key() ? 'A key is saved. Select the masked value and paste a replacement to change it.' : 'Use a key from the Google AI Studio project you want to bill.'; ?>
								</p>
								<?php if ( self::key() ) : ?>
									<label><input type="checkbox" name="remove_key" value="1"> Remove saved key</label>
								<?php endif; ?>
							</td>
						</tr>
					<?php endif; ?>
					<tr>
						<th scope="row"><label for="litebeavergenai-model">Image model</label></th>
						<td>
							<select id="litebeavergenai-model" name="image_model" aria-describedby="litebeavergenai-model-help">
								<?php $active_model = self::model(); ?>
								<?php foreach ( self::IMAGE_MODELS as $model => $label ) : ?>
									<option value="<?php echo esc_attr( $model ); ?>" <?php selected( $active_model, $model ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description" id="litebeavergenai-model-help">Estimated standard output cost per 1K image in USD. Prompt and reference image input costs are additional. <a href="https://ai.google.dev/gemini-api/docs/pricing">Google Gemini API pricing</a></p>
						</td>
					</tr>
					<tr>
						<th scope="row">Image format</th>
						<td>
							<label><input type="checkbox" name="save_webp" value="1" <?php checked( get_option( self::WEBP_OPTION, '0' ), '1' ); ?>> Save generated images as WebP</label>
							<p class="description">Applies to new LiteBeaverGenAI images saved to the Media Library. If conversion fails, WordPress saves the original format.</p>
							<p class="description">For WebP conversion of regular WordPress uploads, use <a href="https://github.com/neilgee/litewebp/releases/latest">LiteWebP</a>.</p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	public static function save_settings() {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( 'Use the settings form to change these settings.', '', array( 'response' => 405 ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You cannot change these settings.', '', array( 'response' => 403 ) );
		}
		if ( ! wp_verify_nonce( self::input( $_POST, '_wpnonce' ), 'litebeavergenai_save' ) ) {
			wp_die( 'Reload the settings page and try again.', '', array( 'response' => 403 ) );
		}

		update_option( self::WEBP_OPTION, '1' === self::input( $_POST, 'save_webp' ) ? '1' : '0', false );
		$model = self::input( $_POST, 'image_model' );
		if ( isset( self::IMAGE_MODELS[ $model ] ) ) {
			update_option( self::MODEL_OPTION, $model, false );
		}
		$key = self::has_config_key() ? '' : trim( self::input( $_POST, 'gemini_key' ) );
		$status = 'settings';
		if ( ! self::has_config_key() && '1' === self::input( $_POST, 'remove_key' ) ) {
			delete_option( self::KEY_OPTION );
			$status = 'removed';
		} elseif ( '' !== $key && self::KEY_MASK !== $key ) {
			if ( preg_match( '/^[A-Za-z0-9_.-]{20,256}$/D', $key ) ) {
				update_option( self::KEY_OPTION, $key, false );
				$status = 'saved';
			} else {
				$status = 'invalid';
			}
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::SETTINGS_PAGE, 'key_status' => $status ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	public static function enqueue_legacy_editor() {
		if ( class_exists( 'FLBuilderModel' ) && FLBuilderModel::is_builder_active() && ( ! class_exists( 'FLBuilderUIIFrame' ) || ! FLBuilderUIIFrame::is_enabled() ) ) {
			self::enqueue_editor();
		}
	}

	public static function enqueue_editor() {
		$post_id = get_queried_object_id();
		if ( ! $post_id && class_exists( 'FLBuilderModel' ) ) {
			$post_id = FLBuilderModel::get_post_id();
		}
		if ( ! self::can_generate( $post_id ) ) {
			return;
		}
		wp_enqueue_style( 'litebeavergenai-editor', plugins_url( 'assets/editor.css', __FILE__ ), array(), self::VERSION );
		wp_enqueue_script( 'litebeavergenai-editor', plugins_url( 'assets/editor.js', __FILE__ ), array( 'jquery' ), self::VERSION, true );
		wp_localize_script( 'litebeavergenai-editor', 'LiteBeaverGenAI', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'action' => self::AJAX_ACTION,
			'saveAction' => self::SAVE_ACTION,
			'postId' => (int) $post_id,
			'nonce' => wp_create_nonce( self::AJAX_ACTION . '_' . $post_id ),
			'hasKey' => '' !== self::key(),
			'settingsUrl' => current_user_can( 'manage_options' ) ? admin_url( 'options-general.php?page=' . self::SETTINGS_PAGE ) : '',
		) );
	}

	private static function can_generate( $post_id ) {
		return $post_id && get_post( $post_id ) && current_user_can( 'upload_files' ) && current_user_can( 'edit_post', $post_id );
	}

	private static function input( $values, $key ) {
		return isset( $values[ $key ] ) && is_string( $values[ $key ] ) ? wp_unslash( $values[ $key ] ) : '';
	}

	private static function authorized_post() {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_send_json_error( array( 'message' => 'This action requires a POST request.' ), 405 );
		}
		$post_id = self::positive_integer( self::input( $_POST, 'post_id' ) );
		if ( ! self::can_generate( $post_id ) || ! wp_verify_nonce( self::input( $_POST, 'nonce' ), self::AJAX_ACTION . '_' . $post_id ) ) {
			wp_send_json_error( array( 'message' => 'Your editor session expired or you lack permission. Reload Beaver Builder and try again.' ), 403 );
		}
		return $post_id;
	}

	private static function positive_integer( $value ) {
		return filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) ?: 0;
	}

	private static function with_lock( $operation, callable $callback ) {
		global $wpdb;

		// Scope the connection-level lock to this site and user. It is released if the connection closes.
		$name = 'lbga_' . substr( hash( 'sha256', DB_NAME . '|' . $wpdb->options . '|' . get_current_user_id() . '|' . $operation ), 0, 59 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $name ) ) ) {
			return new WP_Error( 'lbga_busy', 'This operation is busy or temporarily unavailable. Try again in a moment.' );
		}
		try {
			return $callback();
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		}
	}

	public static function generate() {
		$post_id = self::authorized_post();
		$key = self::key();
		if ( '' === $key ) {
			wp_send_json_error( array( 'message' => 'Set a Google AI Studio API key in Settings → LiteBeaverGenAI.' ), 400 );
		}
		$prompt = trim( sanitize_textarea_field( self::input( $_POST, 'prompt' ) ) );
		$ratio = self::input( $_POST, 'ratio' );
		$reference_input = self::input( $_POST, 'reference_id' );
		$reference_id = self::positive_integer( $reference_input );
		if ( strlen( $prompt ) > 12000 || ! preg_match( '/\A.{1,3000}\z/su', $prompt ) ||
			! in_array( $ratio, array( 'source', '1:1', '16:9', '3:2', '4:3', '3:4', '9:16' ), true ) ||
			( ! $reference_id && ( 'source' === $ratio || '' !== $reference_input ) ) ) {
			wp_send_json_error( array( 'message' => 'Enter an image description of up to 3,000 characters and choose an aspect ratio.' ), 400 );
		}

		$parts = array();
		if ( $reference_id ) {
			$reference = self::reference_image( $reference_id );
			if ( is_wp_error( $reference ) ) {
				wp_send_json_error( array( 'message' => $reference->get_error_message() ), 400 );
			}
			$parts[] = array( 'inlineData' => $reference );
			$prompt = 'Edit the supplied image. Preserve its composition, subjects, camera angle, and background except for the requested changes. ' . $prompt;
		}
		$parts[] = array( 'text' => $prompt );
		$image = self::with_lock( 'generate', static function () use ( $key, $parts, $ratio ) {
			return self::request_image( $key, $parts, $ratio );
		} );
		if ( is_wp_error( $image ) ) {
			wp_send_json_error( array( 'message' => $image->get_error_message() ), 'lbga_busy' === $image->get_error_code() ? 409 : 502 );
		}
		$mime = $image['mimeType'] ?? '';
		$bytes = base64_decode( $image['data'], true );
		$dimensions = is_string( $bytes ) && strlen( $bytes ) <= self::MAX_IMAGE_BYTES ? @getimagesizefromstring( $bytes ) : false;
		if ( ! is_string( $mime ) || ! isset( self::IMAGE_EXTENSIONS[ $mime ] ) || ! $dimensions || $dimensions['mime'] !== $mime ||
			$dimensions[0] < 1 || $dimensions[1] < 1 || $dimensions[0] > self::MAX_IMAGE_DIMENSION || $dimensions[1] > self::MAX_IMAGE_DIMENSION ) {
			wp_send_json_error( array( 'message' => 'Google returned an unsupported or oversized image.' ), 502 );
		}

		$id = wp_generate_uuid4();
		$expires = time() + 2 * HOUR_IN_SECONDS;
		wp_send_json_success( array(
			'data' => $image['data'],
			'mime' => $mime,
			'previewId' => $id,
			'expires' => $expires,
			'signature' => self::sign_preview( $post_id, $id, $expires, $mime, hash( 'sha256', $bytes ) ),
		) );
	}

	private static function reference_image( $id ) {
		$attachment = get_post( $id );
		$parent = $attachment && $attachment->post_parent ? get_post( $attachment->post_parent ) : null;
		if ( ! $attachment || 'attachment' !== $attachment->post_type || 'trash' === $attachment->post_status ||
			! wp_attachment_is_image( $id ) || ! current_user_can( 'read_post', $id ) ||
			( $parent && ( ! current_user_can( 'read_post', $parent->ID ) ||
				( '' !== $parent->post_password && ! current_user_can( 'edit_post', $parent->ID ) ) ) ) ) {
			return new WP_Error( 'reference_permission', 'Select an accessible image from the Media Library to use as the reference.' );
		}

		$uploads = wp_get_upload_dir();
		$base = empty( $uploads['error'] ) && ! empty( $uploads['basedir'] ) ? realpath( $uploads['basedir'] ) : false;
		$attached_file = get_attached_file( $id, true );
		$file = is_string( $attached_file ) && ! wp_is_stream( $attached_file ) ? realpath( $attached_file ) : false;
		if ( ! $base || ! $file || 0 !== strpos( wp_normalize_path( $file ), trailingslashit( wp_normalize_path( $base ) ) ) ||
			! is_file( $file ) || ! is_readable( $file ) ) {
			return new WP_Error( 'reference_path', 'Select a reference image stored in this site’s WordPress uploads directory.' );
		}
		$bytes = @file_get_contents( $file, false, null, 0, self::MAX_IMAGE_BYTES + 1 );
		if ( ! $bytes || strlen( $bytes ) > self::MAX_IMAGE_BYTES ) {
			return new WP_Error( 'reference_size', 'The reference image must be readable and no larger than 8 MB.' );
		}
		$dimensions = @getimagesizefromstring( $bytes );
		$mime = $dimensions['mime'] ?? '';
		if ( ! isset( self::IMAGE_EXTENSIONS[ $mime ] ) ) {
			return new WP_Error( 'reference_type', 'The reference must be a locally stored PNG, JPEG or WebP image.' );
		}
		return array( 'mimeType' => $mime, 'data' => base64_encode( $bytes ) );
	}

	private static function request_image( $key, $parts, $ratio ) {
		$image_config = array( 'imageSize' => '1K' );
		if ( 'source' !== $ratio ) {
			$image_config['aspectRatio'] = $ratio;
		}
		$response = wp_safe_remote_post(
			'https://generativelanguage.googleapis.com/v1beta/models/' . self::model() . ':generateContent',
			array(
				'timeout' => 90,
				'redirection' => 0,
				'limit_response_size' => 12 * 1024 * 1024,
				'headers' => array( 'x-goog-api-key' => $key, 'Content-Type' => 'application/json' ),
				'body' => wp_json_encode( array(
					'contents' => array( array( 'parts' => $parts ) ),
					'generationConfig' => array(
						'responseModalities' => array( 'IMAGE' ),
						'imageConfig' => $image_config,
					),
				) ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'gemini_connection', 'WordPress could not reach Google or the image request timed out.' );
		}
		$status = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status ) {
			$messages = array(
				400 => 'Google rejected the image request. Check the API key and project in Google AI Studio.',
				401 => 'Google did not accept the API key.',
				403 => 'This key or project lacks access to the selected image model. Check Google AI Studio or select another model in LiteBeaverGenAI settings.',
				404 => 'Google could not find the selected image model for this project. Check the model in LiteBeaverGenAI settings.',
				429 => 'Google returned a quota or rate-limit error. Check this key’s project tier and credits in Google AI Studio.',
			);
			return new WP_Error( 'gemini_request', $messages[ $status ] ?? sprintf( 'Google returned HTTP %d while generating the image.', $status ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true, 32 );
		$candidates = $data['candidates'] ?? null;
		foreach ( is_array( $candidates ) ? $candidates : array() as $candidate ) {
			$parts = $candidate['content']['parts'] ?? null;
			foreach ( is_array( $parts ) ? $parts : array() as $part ) {
				if ( empty( $part['thought'] ) && isset( $part['inlineData']['data'] ) && is_string( $part['inlineData']['data'] ) ) {
					return $part['inlineData'];
				}
			}
		}
		return new WP_Error( 'gemini_image_missing', 'Google returned no usable image. Try a different description.' );
	}

	private static function sign_preview( $post_id, $id, $expires, $mime, $digest ) {
		$receipt = implode( '|', array( get_current_blog_id(), get_current_user_id(), $post_id, $id, $expires, $mime, $digest ) );
		return hash_hmac( 'sha256', $receipt, wp_salt( 'auth' ) );
	}

	public static function save_selected() {
		$post_id = self::authorized_post();
		$id = self::input( $_POST, 'preview_id' );
		$mime = self::input( $_POST, 'mime' );
		$expires = self::positive_integer( self::input( $_POST, 'expires' ) );
		if ( ! wp_is_uuid( $id, 4 ) || ! isset( self::IMAGE_EXTENSIONS[ $mime ] ) || $expires < time() ) {
			wp_send_json_error( array( 'message' => 'This preview expired. Generate another image before saving.' ), 400 );
		}

		$file = $_FILES['image'] ?? array();
		$temp = $file['tmp_name'] ?? '';
		$size = is_string( $temp ) && is_uploaded_file( $temp ) ? filesize( $temp ) : false;
		if ( UPLOAD_ERR_OK !== ( $file['error'] ?? null ) || ! $size || $size > self::MAX_IMAGE_BYTES ) {
			wp_send_json_error( array( 'message' => 'WordPress could not receive this preview. Check the site’s upload limit.' ), 400 );
		}
		$digest = hash_file( 'sha256', $temp );
		if ( ! $digest || ! hash_equals( self::sign_preview( $post_id, $id, $expires, $mime, $digest ), self::input( $_POST, 'signature' ) ) ) {
			wp_send_json_error( array( 'message' => 'This image does not match the generated preview.' ), 403 );
		}

		// Serialise saves of the same image, including requests from separate previews.
		$attachment = self::with_lock( 'save:' . $digest, static function () use ( $temp, $mime, $id, $digest ) {
			return self::save_image( $temp, $mime, $id, $digest );
		} );
		if ( is_wp_error( $attachment ) ) {
			wp_send_json_error( array( 'message' => $attachment->get_error_message() ), 'lbga_busy' === $attachment->get_error_code() ? 409 : 500 );
		}
		wp_send_json_success( $attachment );
	}

	private static function save_image( $temp, $mime, $preview_id, $digest ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$existing = get_posts( array(
			'fields' => 'ids',
			'posts_per_page' => 1,
			'post_type' => 'attachment',
			'post_status' => 'inherit',
			'author' => get_current_user_id(),
			'meta_query' => array(
				'relation' => 'OR',
				array( 'key' => '_litebeavergenai_preview_id', 'value' => $preview_id ),
				array( 'key' => '_litebeavergenai_image_digest', 'value' => $digest ),
			),
		) );
		$id = $existing ? $existing[0] : self::insert_image( $temp, $mime, $preview_id, $digest );
		if ( is_wp_error( $id ) ) {
			return new WP_Error( 'image_upload', 'WordPress could not save the generated image. Check the media upload settings and try again.' );
		}
		$attachment = wp_prepare_attachment_for_js( $id );
		if ( ! $attachment || empty( $attachment['url'] ) ) {
			return new WP_Error( 'image_saved', 'The image is saved in the Media Library. Select it from there to use it.' );
		}
		return $attachment;
	}

	private static function insert_image( $temp, $mime, $preview_id, $digest ) {
		$filename = 'litebeaver-' . $preview_id;
		$webp = 'image/webp';
		$temporary = false;
		$encoded_path = '';
		try {
			if ( $webp !== $mime && '1' === get_option( self::WEBP_OPTION, '0' ) &&
				$webp === wp_check_filetype( $filename . '.webp' )['type'] &&
				wp_image_editor_supports( array( 'mime_type' => $webp ) ) ) {
				$editor = wp_get_image_editor( $temp, array( 'mime_type' => $mime, 'output_mime_type' => $webp ) );
				if ( ! is_wp_error( $editor ) ) {
					$temporary = wp_tempnam( $filename );
				}
				if ( $temporary ) {
					$encoded_path = $temporary . '.webp';
					$saved = $editor->save( $encoded_path, $webp );
					if ( ! is_wp_error( $saved ) && ( $saved['path'] ?? '' ) === $encoded_path &&
						! empty( $saved['filesize'] ) && $saved['filesize'] <= self::MAX_IMAGE_BYTES &&
						$webp === wp_get_image_mime( $encoded_path ) ) {
						$temp = $encoded_path;
						$mime = $webp;
					} elseif ( ! is_wp_error( $saved ) && isset( $saved['path'] ) &&
						dirname( $saved['path'] ) === dirname( $temporary ) && 0 === strpos( $saved['path'], $temporary . '.' ) ) {
						wp_delete_file( $saved['path'] );
					}
				}
			}
			return media_handle_sideload(
				array( 'name' => $filename . '.' . self::IMAGE_EXTENSIONS[ $mime ], 'tmp_name' => $temp ),
				0,
				'Generated image',
				array( 'meta_input' => array(
					'_litebeavergenai_preview_id' => $preview_id,
					'_litebeavergenai_image_digest' => $digest,
				) )
			);
		} finally {
			if ( $temporary ) {
				wp_delete_file( $encoded_path );
				wp_delete_file( $temporary );
			}
		}
	}
}

LiteBeaverGenAI::init();

require_once __DIR__ . '/updates.php';
LiteBeaverGenAI_Updates::init( plugin_basename( __FILE__ ) );
