<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Generated images are regular attachments and are kept when the plugin is removed.
delete_option( 'litebeavergenai_gemini_key' );
delete_option( 'litebeavergenai_save_webp' );
delete_option( 'litebeavergenai_image_model' );
delete_site_transient( 'litebeavergenai_github_release_v1' );
