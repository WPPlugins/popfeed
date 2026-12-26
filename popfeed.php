<?php
/**
 * Plugin Name:       Popfeed
 * Plugin URI:        https://www.popfeed.com/help/wordpress/
 * Description:       Hear from your visitors. Adds your Popfeed feedback button to your site and asks "Was this page helpful?" at the end of your posts, with responses in your Popfeed inbox.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Popfeed
 * Author URI:        https://www.popfeed.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       popfeed
 *
 * How it fits together: Settings > Popfeed connects the site. Its button opens Popfeed's connect page, where the owner
 * chooses a feedback button and, if they want them, Page helpful thumbs; Popfeed sends the browser back here with
 * those widgets' ids. Each widget's install attributes (its launcher position, label, look) come from
 * /api/widget/{id}/snippet when it connects, every hour after, and whenever the settings page opens, so a change saved
 * in Popfeed reaches the site with no code to paste. The front end prints Popfeed's script tag for the button, and the
 * thumbs' container where they go: after posts, in the block, or in the shortcode.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'POPFEED_VERSION', '1.0.0' );
define( 'POPFEED_FILE', __FILE__ );

// Where Popfeed lives. A test site can point both at another Popfeed in wp-config.php
if ( ! defined( 'POPFEED_APP_URL' ) ) {
	define( 'POPFEED_APP_URL', 'https://www.popfeed.com' );
}
if ( ! defined( 'POPFEED_EMBED_URL' ) ) {
	define( 'POPFEED_EMBED_URL', 'https://cdn.popfeed.com/js/embed.min.js' );
}

/* -------------------------------------------------------------------------------------------------------------------
 * Stored state
 * popfeed_connection: the connected widgets, by slot. "button" is the one the owner chose as the feedback button,
 * "inline" the Page helpful thumbs. Each is array( id, name, kind, container, attributes, synced, error, missing ).
 * popfeed_settings: where and to whom it shows, from the settings form.
 * ---------------------------------------------------------------------------------------------------------------- */

function popfeed_connection() {
	$connection = get_option( 'popfeed_connection', array() );
	return is_array( $connection ) ? $connection : array();
}

function popfeed_settings() {
	$settings = get_option( 'popfeed_settings', array() );
	return wp_parse_args(
		is_array( $settings ) ? $settings : array(),
		array(
			'show_to'    => 'everyone',
			'hide_on'    => '',
			'helpful_on' => 'post',
			'identify'   => '',
		)
	);
}

function popfeed_clean_id( $value ) {
	$value = trim( (string) $value );
	return preg_match( '/^[a-zA-Z0-9]{16}$/', $value ) ? $value : '';
}

// A slot's widget is a launcher (drawn by the script on every page) or inline (drawn into a container on the page).
// Until Popfeed has said which, the slot's own purpose decides
function popfeed_widget_kind( $widget, $slot ) {
	if ( ! empty( $widget['kind'] ) ) {
		return 'inline' === $widget['kind'] ? 'inline' : 'launcher';
	}
	return 'inline' === $slot ? 'inline' : 'launcher';
}

// The connected widget of a kind that can show now, or null. A widget Popfeed no longer has is skipped
function popfeed_widget( $kind ) {
	$connection = popfeed_connection();
	$slots      = 'inline' === $kind ? array( 'inline', 'button' ) : array( 'button', 'inline' );
	foreach ( $slots as $slot ) {
		$widget = isset( $connection[ $slot ] ) && is_array( $connection[ $slot ] ) ? $connection[ $slot ] : array();
		if ( '' === popfeed_clean_id( isset( $widget['id'] ) ? $widget['id'] : '' ) || ! empty( $widget['missing'] ) ) {
			continue;
		}
		if ( popfeed_widget_kind( $widget, $slot ) === $kind ) {
			return $widget;
		}
	}
	return null;
}

function popfeed_is_connected() {
	return null !== popfeed_widget( 'launcher' ) || null !== popfeed_widget( 'inline' );
}

/* -------------------------------------------------------------------------------------------------------------------
 * Talking to Popfeed
 * ---------------------------------------------------------------------------------------------------------------- */

function popfeed_app_url( $path = '' ) {
	return untrailingslashit( POPFEED_APP_URL ) . '/' . ltrim( $path, '/' );
}

// Popfeed's connect page, with this settings page to come back to and a nonce for the answer to carry back
function popfeed_connect_url() {
	return add_query_arg(
		array(
			'return' => rawurlencode( admin_url( 'options-general.php?page=popfeed' ) ),
			'site'   => rawurlencode( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ),
			'state'  => wp_create_nonce( 'popfeed_connect' ),
		),
		popfeed_app_url( 'dashboard/connect/wordpress/' )
	);
}

// A widget's install snippet as data: array( kind, container, attributes ), or a WP_Error. "popfeed_not_found" means
// Popfeed no longer has the widget; anything else is a failure to reach it, worth trying again later
function popfeed_fetch_widget( $id ) {
	$response = wp_remote_get(
		popfeed_app_url( 'api/widget/' . rawurlencode( $id ) . '/snippet' ),
		array(
			'timeout'    => 6,
			'headers'    => array( 'Accept' => 'application/json' ),
			'user-agent' => 'Popfeed-WordPress/' . POPFEED_VERSION . '; ' . home_url( '/' ),
		)
	);
	if ( is_wp_error( $response ) ) {
		return new WP_Error( 'popfeed_unreachable', __( 'Popfeed could not be reached.', 'popfeed' ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	if ( 404 === $code ) {
		return new WP_Error( 'popfeed_not_found', __( 'Popfeed no longer has this widget.', 'popfeed' ) );
	}
	if ( 200 !== $code || ! is_array( $data ) || empty( $data['ok'] ) || ! isset( $data['attributes'] ) || ! is_array( $data['attributes'] ) ) {
		return new WP_Error( 'popfeed_unreachable', __( 'Popfeed sent an answer this plugin could not read.', 'popfeed' ) );
	}

	// Only data-* attributes with plain values, the same shape the install snippet has
	$attributes = array();
	foreach ( $data['attributes'] as $name => $value ) {
		if ( is_string( $name ) && preg_match( '/^data-[a-z0-9-]{1,40}$/', $name ) && is_scalar( $value ) ) {
			$attributes[ $name ] = substr( (string) $value, 0, 300 );
		}
	}
	$attributes['data-widget'] = $id;
	$container                 = isset( $data['container'] ) ? (string) $data['container'] : '';

	return array(
		'kind'       => isset( $data['kind'] ) && 'inline' === $data['kind'] ? 'inline' : 'launcher',
		'container'  => preg_match( '/^[a-z0-9-]{1,40}$/', $container ) ? $container : '',
		'attributes' => $attributes,
	);
}

// Brings each connected widget up to date with Popfeed. A widget Popfeed no longer has stops showing; one that could
// not be reached keeps showing as it was
function popfeed_sync() {
	$connection = popfeed_connection();
	foreach ( array( 'button', 'inline' ) as $slot ) {
		if ( empty( $connection[ $slot ]['id'] ) ) {
			continue;
		}
		$result = popfeed_fetch_widget( $connection[ $slot ]['id'] );
		if ( is_wp_error( $result ) ) {
			$connection[ $slot ]['error']   = $result->get_error_message();
			$connection[ $slot ]['missing'] = 'popfeed_not_found' === $result->get_error_code();
			continue;
		}
		$connection[ $slot ] = array_merge(
			$connection[ $slot ],
			$result,
			array(
				'synced'  => time(),
				'error'   => '',
				'missing' => false,
			)
		);
	}
	update_option( 'popfeed_connection', $connection );
	return $connection;
}

// The hourly refresh, so a change saved in Popfeed reaches the site on its own
add_action( 'popfeed_sync_event', 'popfeed_sync' );

function popfeed_schedule_sync() {
	if ( ! wp_next_scheduled( 'popfeed_sync_event' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'popfeed_sync_event' );
	}
}

register_activation_hook( __FILE__, 'popfeed_schedule_sync' );

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'popfeed_sync_event' );
	}
);

/* -------------------------------------------------------------------------------------------------------------------
 * On the site
 * ---------------------------------------------------------------------------------------------------------------- */

// Whether this page shows Popfeed: not in feeds or embeds, only to the visitors the settings choose, and not on the
// pages they hide it from. The popfeed_show filter has the last word
function popfeed_should_show() {
	static $show = null;
	if ( null !== $show ) {
		return $show;
	}
	$settings = popfeed_settings();
	$show     = ! is_admin() && ! is_feed() && ! ( function_exists( 'is_embed' ) && is_embed() );
	if ( $show && 'visitors' === $settings['show_to'] ) {
		$show = ! is_user_logged_in();
	}
	if ( $show && 'members' === $settings['show_to'] ) {
		$show = is_user_logged_in();
	}
	if ( $show && popfeed_path_hidden( $settings['hide_on'] ) ) {
		$show = false;
	}
	$show = (bool) apply_filters( 'popfeed_show', $show );
	return $show;
}

// Whether the address asked for matches a "Hide on" line: a path from the site's home, with * matching anything and
// the trailing slash optional
function popfeed_path_hidden( $patterns ) {
	// Only compared, never printed or stored, and decoded so a line typed as /über/ matches its encoded address
	$request = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$path    = rawurldecode( (string) wp_parse_url( (string) $request, PHP_URL_PATH ) );
	$home    = trailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
	if ( '/' !== $home && 0 === strpos( trailingslashit( $path ), $home ) ) {
		$path = '/' . substr( $path, strlen( $home ) );
	}
	$path = '/' . trim( $path, '/' );

	foreach ( preg_split( '/[\r\n,]+/', (string) $patterns ) as $pattern ) {
		$pattern = trim( $pattern );
		if ( '' === $pattern ) {
			continue;
		}
		if ( preg_match( '#^https?://#i', $pattern ) ) {
			$pattern = (string) wp_parse_url( $pattern, PHP_URL_PATH );
		}
		$pattern = '/' . trim( $pattern, '/' );
		$regex   = '#^' . str_replace( '\*', '.*', preg_quote( $pattern, '#' ) ) . '$#i';
		if ( preg_match( $regex, $path ) ) {
			return true;
		}
	}
	return false;
}

// The script tag's attributes for a widget: Popfeed's, plus who is signed in when the owner has turned that on
function popfeed_script_attributes( $widget ) {
	$attributes = array(
		'src'          => POPFEED_EMBED_URL,
		'async'        => true,
		// Cloudflare's Rocket Loader would load the script itself, and Popfeed finds its own tag as it starts
		'data-cfasync' => 'false',
	);
	$synced = isset( $widget['attributes'] ) && is_array( $widget['attributes'] ) ? $widget['attributes'] : array();
	foreach ( $synced as $name => $value ) {
		$attributes[ $name ] = (string) $value;
	}
	$attributes['data-widget'] = $widget['id'];

	$settings = popfeed_settings();
	if ( 'Y' === $settings['identify'] && is_user_logged_in() ) {
		$user = wp_get_current_user();
		if ( $user && $user->exists() ) {
			if ( is_email( $user->user_email ) ) {
				$attributes['data-email'] = $user->user_email;
			}
			$attributes['data-name']    = $user->display_name;
			$attributes['data-user-id'] = (string) $user->ID;
		}
	}
	return apply_filters( 'popfeed_script_attributes', $attributes, $widget );
}

// The thumbs' container. They rate the page they are on, so they render only on a single post or page (not in a blog
// index or archive that shows a post's blocks), once, wherever the first one asks for them
function popfeed_inline_markup( $wrapper_attributes = '' ) {
	global $popfeed_inline_shown;
	$widget = popfeed_widget( 'inline' );
	if ( ! $widget || ! empty( $popfeed_inline_shown ) || ! is_singular() || ! popfeed_should_show() ) {
		return '';
	}
	$popfeed_inline_shown = true;
	$container            = ! empty( $widget['container'] ) ? $widget['container'] : 'popfeed-helpful';
	if ( '' === $wrapper_attributes ) {
		$wrapper_attributes = 'class="popfeed-helpful"';
	}
	return '<div ' . $wrapper_attributes . ' style="margin:2em 0"><div id="' . esc_attr( $container ) . '"></div></div>';
}

// After the post on the post types the owner chose, unless a block or shortcode already placed the thumbs
function popfeed_append_inline( $content ) {
	$settings = popfeed_settings();
	$types    = 'both' === $settings['helpful_on'] ? array( 'post', 'page' ) : ( in_array( $settings['helpful_on'], array( 'post', 'page' ), true ) ? array( $settings['helpful_on'] ) : array() );
	if ( ! $types || ! is_singular( $types ) || ! in_the_loop() || ! is_main_query() || get_the_ID() !== get_queried_object_id() ) {
		return $content;
	}
	return $content . popfeed_inline_markup();
}
add_filter( 'the_content', 'popfeed_append_inline', 20 );

// The script tags, at the end of the page: the button's on every page that shows Popfeed, the thumbs' when the page has
// their container
function popfeed_print_scripts() {
	global $popfeed_inline_shown;
	if ( ! popfeed_should_show() ) {
		return;
	}
	$launcher = popfeed_widget( 'launcher' );
	if ( $launcher ) {
		wp_print_script_tag( popfeed_script_attributes( $launcher ) );
	}
	$inline = popfeed_widget( 'inline' );
	if ( $inline && ! empty( $popfeed_inline_shown ) ) {
		wp_print_script_tag( popfeed_script_attributes( $inline ) );
	}
}
add_action( 'wp_footer', 'popfeed_print_scripts', 20 );

// A button that opens the feedback form, for pages and menus that want their own way in
function popfeed_button_markup( $label, $wrapper_attributes = '' ) {
	$widget = popfeed_widget( 'launcher' );
	if ( ! $widget || ! popfeed_should_show() ) {
		return '';
	}
	$label  = trim( wp_strip_all_tags( (string) $label ) );
	$button = '<button type="button" class="wp-element-button popfeed-button" data-popfeed-open="' . esc_attr( $widget['id'] ) . '">' . esc_html( '' !== $label ? $label : __( 'Send feedback', 'popfeed' ) ) . '</button>';
	return '' !== $wrapper_attributes ? '<div ' . $wrapper_attributes . '>' . $button . '</div>' : $button;
}

function popfeed_register_content() {
	add_shortcode(
		'popfeed',
		function () {
			return popfeed_inline_markup();
		}
	);
	add_shortcode(
		'popfeed_button',
		function ( $atts ) {
			$atts = shortcode_atts( array( 'label' => '' ), $atts, 'popfeed_button' );
			return popfeed_button_markup( $atts['label'] );
		}
	);

	wp_register_script( 'popfeed-blocks', plugins_url( 'assets/blocks.js', POPFEED_FILE ), array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ), POPFEED_VERSION, true );
	wp_set_script_translations( 'popfeed-blocks', 'popfeed' );
	register_block_type(
		'popfeed/helpful',
		array(
			'api_version'     => 3,
			'editor_script'   => 'popfeed-blocks',
			'render_callback' => function () {
				return popfeed_inline_markup( get_block_wrapper_attributes( array( 'class' => 'popfeed-helpful' ) ) );
			},
			'supports'        => array(
				'html'     => false,
				'multiple' => false,
			),
		)
	);
	register_block_type(
		'popfeed/button',
		array(
			'api_version'     => 3,
			'editor_script'   => 'popfeed-blocks',
			'attributes'      => array(
				'label' => array(
					'type'    => 'string',
					'default' => '',
				),
			),
			'render_callback' => function ( $attributes ) {
				return popfeed_button_markup( isset( $attributes['label'] ) ? $attributes['label'] : '', get_block_wrapper_attributes() );
			},
			'supports'        => array( 'html' => false ),
		)
	);
}
add_action( 'init', 'popfeed_register_content' );

// What the blocks show while editing: whether each widget is connected, and the thumbs' question
function popfeed_block_editor_data() {
	$inline   = popfeed_widget( 'inline' );
	$question = __( 'Was this page helpful?', 'popfeed' );
	if ( $inline && ! empty( $inline['attributes']['data-question'] ) && 'false' !== $inline['attributes']['data-question'] ) {
		$question = $inline['attributes']['data-question'];
	}
	wp_add_inline_script(
		'popfeed-blocks',
		'window.popfeedBlocks = ' . wp_json_encode(
			array(
				'helpful'     => null !== $inline,
				'button'      => null !== popfeed_widget( 'launcher' ),
				'question'    => $question,
				'settingsUrl' => current_user_can( 'manage_options' ) ? admin_url( 'options-general.php?page=popfeed' ) : '',
			)
		) . ';',
		'before'
	);
}
add_action( 'enqueue_block_editor_assets', 'popfeed_block_editor_data' );

/* -------------------------------------------------------------------------------------------------------------------
 * Settings > Popfeed
 * ---------------------------------------------------------------------------------------------------------------- */

function popfeed_settings_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'options-general.php?page=popfeed' ) );
}

add_action(
	'admin_menu',
	function () {
		add_options_page( __( 'Popfeed', 'popfeed' ), __( 'Popfeed', 'popfeed' ), 'manage_options', 'popfeed', 'popfeed_settings_page' );
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( popfeed_settings_url() ) . '">' . esc_html__( 'Settings', 'popfeed' ) . '</a>' );
		return $links;
	}
);

add_action(
	'admin_init',
	function () {
		register_setting(
			'popfeed',
			'popfeed_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => 'popfeed_sanitize_settings',
				'default'           => array(),
			)
		);
		popfeed_schedule_sync();
		popfeed_connect_return();
	}
);

function popfeed_sanitize_settings( $input ) {
	$input = is_array( $input ) ? $input : array();
	$lines = array();
	foreach ( preg_split( '/[\r\n]+/', isset( $input['hide_on'] ) ? (string) $input['hide_on'] : '' ) as $line ) {
		$line = trim( sanitize_text_field( $line ) );
		if ( '' !== $line ) {
			$lines[] = substr( $line, 0, 200 );
		}
	}
	return array(
		'show_to'    => isset( $input['show_to'] ) && in_array( $input['show_to'], array( 'everyone', 'visitors', 'members' ), true ) ? $input['show_to'] : 'everyone',
		'hide_on'    => implode( "\n", array_slice( array_unique( $lines ), 0, 50 ) ),
		'helpful_on' => isset( $input['helpful_on'] ) && in_array( $input['helpful_on'], array( 'post', 'page', 'both', 'none' ), true ) ? $input['helpful_on'] : 'post',
		'identify'   => ! empty( $input['identify'] ) ? 'Y' : '',
	);
}

// Popfeed's answer from the connect page: the nonce this site sent, and the chosen widgets. A slot left out was set
// to none there
function popfeed_connect_return() {
	if ( ! isset( $_GET['page'], $_GET['popfeed_state'] ) || 'popfeed' !== $_GET['page'] || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['popfeed_state'] ) ), 'popfeed_connect' ) ) {
		wp_safe_redirect( popfeed_settings_url( array( 'popfeed_notice' => 'expired' ) ) );
		exit;
	}
	$connection = popfeed_connection();
	foreach ( array( 'button', 'inline' ) as $slot ) {
		$id = isset( $_GET[ 'popfeed_' . $slot ] ) ? popfeed_clean_id( sanitize_text_field( wp_unslash( $_GET[ 'popfeed_' . $slot ] ) ) ) : '';
		if ( '' === $id ) {
			unset( $connection[ $slot ] );
			continue;
		}
		$name                = isset( $_GET[ 'popfeed_' . $slot . '_name' ] ) ? sanitize_text_field( wp_unslash( $_GET[ 'popfeed_' . $slot . '_name' ] ) ) : '';
		$connection[ $slot ] = array(
			'id'   => $id,
			'name' => substr( $name, 0, 80 ),
		);
	}
	update_option( 'popfeed_connection', $connection );
	popfeed_sync();
	wp_safe_redirect( popfeed_settings_url( array( 'popfeed_notice' => popfeed_is_connected() ? 'connected' : 'disconnected' ) ) );
	exit;
}

// The settings page's own buttons: Update now, Disconnect, and a widget id typed in by hand
add_action(
	'admin_post_popfeed_sync',
	function () {
		check_admin_referer( 'popfeed_sync' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage Popfeed.', 'popfeed' ) );
		}
		$connection = popfeed_sync();
		$failed     = false;
		foreach ( $connection as $widget ) {
			$failed = $failed || ( is_array( $widget ) && ! empty( $widget['error'] ) );
		}
		wp_safe_redirect( popfeed_settings_url( array( 'popfeed_notice' => $failed ? 'unreachable' : 'updated' ) ) );
		exit;
	}
);

add_action(
	'admin_post_popfeed_disconnect',
	function () {
		check_admin_referer( 'popfeed_disconnect' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage Popfeed.', 'popfeed' ) );
		}
		delete_option( 'popfeed_connection' );
		wp_safe_redirect( popfeed_settings_url( array( 'popfeed_notice' => 'disconnected' ) ) );
		exit;
	}
);

// A widget id, or a whole install snippet with one in it. Popfeed says which kind it is, which decides its slot
add_action(
	'admin_post_popfeed_manual',
	function () {
		check_admin_referer( 'popfeed_manual' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage Popfeed.', 'popfeed' ) );
		}
		$raw = isset( $_POST['popfeed_widget'] ) ? trim( wp_unslash( (string) $_POST['popfeed_widget'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only a 16-character id is kept from it
		$id  = popfeed_clean_id( $raw );
		if ( '' === $id && preg_match( '/data-widget\s*=\s*["\']?([a-zA-Z0-9]{16})/', $raw, $match ) ) {
			$id = $match[1];
		}
		if ( '' === $id ) {
			wp_safe_redirect( popfeed_settings_url( array( 'popfeed_notice' => 'invalid' ) ) );
			exit;
		}
		$result = popfeed_fetch_widget( $id );
		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( popfeed_settings_url( array( 'popfeed_notice' => 'popfeed_not_found' === $result->get_error_code() ? 'not_found' : 'unreachable' ) ) );
			exit;
		}
		$connection                                                      = popfeed_connection();
		$connection[ 'inline' === $result['kind'] ? 'inline' : 'button' ] = array_merge(
			array(
				'id'      => $id,
				'name'    => '',
				'synced'  => time(),
				'error'   => '',
				'missing' => false,
			),
			$result
		);
		update_option( 'popfeed_connection', $connection );
		wp_safe_redirect( popfeed_settings_url( array( 'popfeed_notice' => 'connected' ) ) );
		exit;
	}
);

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( 'settings_page_popfeed' === $hook ) {
			wp_enqueue_style( 'popfeed-admin', plugins_url( 'assets/admin.css', POPFEED_FILE ), array(), POPFEED_VERSION );
		}
	}
);

// Until the site is connected, the Plugins and Dashboard screens say what is left to do
add_action(
	'admin_notices',
	function () {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'dashboard' ), true ) || ! current_user_can( 'manage_options' ) || popfeed_is_connected() ) {
			return;
		}
		echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'Popfeed is almost ready.', 'popfeed' ) . '</strong> ' . esc_html__( 'Connect it to your Popfeed account to start collecting feedback.', 'popfeed' ) . ' <a href="' . esc_url( popfeed_settings_url() ) . '">' . esc_html__( 'Connect Popfeed', 'popfeed' ) . '</a></p></div>';
	}
);

function popfeed_mark() {
	return '<span class="popfeed-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20l-3-3H7a3 3 0 0 1-3-3V8a3 3 0 0 1 3-3h10a3 3 0 0 1 3 3v6a3 3 0 0 1-3 3h-2l-3 3"/><path d="M8 9.8h8"/><path d="M8 13h5"/></svg></span>';
}

function popfeed_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// Opening the page checks Popfeed for changes, at most every five minutes
	$connection = popfeed_connection();
	$last       = 0;
	foreach ( $connection as $widget ) {
		$last = max( $last, is_array( $widget ) && isset( $widget['synced'] ) ? (int) $widget['synced'] : 0 );
	}
	if ( $connection && time() - $last > 5 * MINUTE_IN_SECONDS ) {
		$connection = popfeed_sync();
	}

	$settings  = popfeed_settings();
	$connected = popfeed_is_connected();
	$notice    = isset( $_GET['popfeed_notice'] ) ? sanitize_key( wp_unslash( $_GET['popfeed_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a message to show, nothing more
	$notices   = array(
		'connected'    => array( 'success', __( 'Popfeed is connected. Visit your site to see it.', 'popfeed' ) ),
		'updated'      => array( 'success', __( 'Up to date with Popfeed.', 'popfeed' ) ),
		'disconnected' => array( 'success', __( 'Popfeed is disconnected and no longer shows on your site.', 'popfeed' ) ),
		'expired'      => array( 'error', __( 'That connection request expired. Choose Connect with Popfeed to try again.', 'popfeed' ) ),
		'invalid'      => array( 'error', __( 'That is not a Popfeed widget ID. It has 16 letters and numbers, and is in your install snippet as data-widget.', 'popfeed' ) ),
		'not_found'    => array( 'error', __( 'Popfeed has no widget with that ID.', 'popfeed' ) ),
		'unreachable'  => array( 'warning', __( 'Popfeed could not be reached just now. Your site keeps showing Popfeed as it was. Try again in a few minutes.', 'popfeed' ) ),
	);
	$rows      = array(
		'button' => array( __( 'Feedback button', 'popfeed' ), __( 'On every page.', 'popfeed' ) ),
		'inline' => array( __( 'Was this page helpful?', 'popfeed' ), __( 'Thumbs at the end of posts.', 'popfeed' ) ),
	);
	$site_url  = home_url( '/' );
	?>
	<div class="wrap popfeed-admin">
		<h1 class="popfeed-title"><?php echo popfeed_mark(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup ?><?php esc_html_e( 'Popfeed', 'popfeed' ); ?></h1>
		<?php if ( isset( $notices[ $notice ] ) ) : ?>
			<div class="notice notice-<?php echo esc_attr( $notices[ $notice ][0] ); ?> is-dismissible"><p><?php echo esc_html( $notices[ $notice ][1] ); ?></p></div>
		<?php endif; ?>

		<?php if ( ! $connected ) : ?>
			<div class="popfeed-card popfeed-hero">
				<h2><?php esc_html_e( 'Hear from your visitors', 'popfeed' ); ?></h2>
				<p><?php esc_html_e( 'Add a feedback button to your site, and ask "Was this page helpful?" at the end of your posts. Every response arrives in your Popfeed inbox with the page it came from, and Popfeed can email or Slack you as it happens.', 'popfeed' ); ?></p>
				<p><a class="button button-primary button-hero" href="<?php echo esc_url( popfeed_connect_url() ); ?>"><?php esc_html_e( 'Connect with Popfeed', 'popfeed' ); ?></a></p>
				<p class="description"><?php esc_html_e( 'You sign in to Popfeed, or create an account, and choose what this site shows. There is no code to paste.', 'popfeed' ); ?></p>
				<?php foreach ( $connection as $slot => $widget ) : ?>
					<?php if ( is_array( $widget ) && ! empty( $widget['missing'] ) ) : ?>
						<p class="popfeed-warning"><?php esc_html_e( 'The widget this site used is no longer in Popfeed, so nothing shows. Connect again to choose another.', 'popfeed' ); ?></p>
						<?php break; ?>
					<?php endif; ?>
				<?php endforeach; ?>
				<details class="popfeed-manual">
					<summary><?php esc_html_e( 'Have a widget ID instead?', 'popfeed' ); ?></summary>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="popfeed_manual">
						<?php wp_nonce_field( 'popfeed_manual' ); ?>
						<label for="popfeed-widget-id"><?php esc_html_e( 'Widget ID or install snippet', 'popfeed' ); ?></label>
						<div class="popfeed-inline-form">
							<input type="text" id="popfeed-widget-id" name="popfeed_widget" class="regular-text code" autocomplete="off" spellcheck="false" placeholder="a1b2c3d4e5f6g7h8">
							<?php submit_button( __( 'Use this widget', 'popfeed' ), 'secondary', 'submit', false ); ?>
						</div>
						<p class="description"><?php esc_html_e( 'Find it in Popfeed under Widgets, in the install snippet. Add this site to the widget\'s allowed sites there, too.', 'popfeed' ); ?></p>
					</form>
				</details>
			</div>
		<?php else : ?>
			<div class="popfeed-card">
				<div class="popfeed-card-head">
					<h2><?php esc_html_e( 'Connected', 'popfeed' ); ?></h2>
					<span class="popfeed-status"><?php esc_html_e( 'Live on your site', 'popfeed' ); ?></span>
				</div>
				<ul class="popfeed-widgets">
					<?php foreach ( $rows as $slot => $row ) : ?>
						<?php $widget = isset( $connection[ $slot ] ) && is_array( $connection[ $slot ] ) ? $connection[ $slot ] : array(); ?>
						<li>
							<div>
								<strong><?php echo esc_html( $row[0] ); ?></strong>
								<span><?php echo esc_html( $row[1] ); ?></span>
							</div>
							<div class="popfeed-widget">
								<?php if ( empty( $widget['id'] ) ) : ?>
									<span class="popfeed-muted"><?php esc_html_e( 'Not added', 'popfeed' ); ?></span>
								<?php else : ?>
									<?php /* translators: %s: a widget's 16-character ID, for a widget added by its ID, whose name this site does not know */ ?>
									<span><?php echo esc_html( '' !== (string) ( isset( $widget['name'] ) ? $widget['name'] : '' ) ? $widget['name'] : sprintf( __( 'Widget %s', 'popfeed' ), $widget['id'] ) ); ?></span>
									<?php if ( ! empty( $widget['missing'] ) ) : ?>
										<span class="popfeed-warning"><?php esc_html_e( 'No longer in Popfeed, so it does not show. Choose Change widgets to pick another.', 'popfeed' ); ?></span>
									<?php elseif ( ! empty( $widget['error'] ) ) : ?>
										<span class="popfeed-muted"><?php esc_html_e( 'Could not check for changes. Showing as it was.', 'popfeed' ); ?></span>
									<?php endif; ?>
									<a href="<?php echo esc_url( popfeed_app_url( 'dashboard/widgets/edit/' . rawurlencode( $widget['id'] ) ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Edit in Popfeed', 'popfeed' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'popfeed' ); ?></span></a>
								<?php endif; ?>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
				<p class="popfeed-actions">
					<a class="button button-primary" href="<?php echo esc_url( $site_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View your site', 'popfeed' ); ?></a>
					<a class="button" href="<?php echo esc_url( popfeed_app_url( 'dashboard/feedback/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open your inbox', 'popfeed' ); ?></a>
					<a class="button" href="<?php echo esc_url( popfeed_connect_url() ); ?>"><?php esc_html_e( 'Change widgets', 'popfeed' ); ?></a>
				</p>
				<p class="description popfeed-synced">
					<?php
					if ( $last > 0 ) {
						/* translators: %s: how long ago, like "5 mins" */
						echo esc_html( sprintf( __( 'Checked Popfeed for changes %s ago. Changes you save there reach this site within an hour.', 'popfeed' ), human_time_diff( $last ) ) );
					} else {
						esc_html_e( 'Changes you save in Popfeed reach this site within an hour.', 'popfeed' );
					}
					?>
				</p>
				<div class="popfeed-quiet-actions">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="popfeed_sync">
						<?php wp_nonce_field( 'popfeed_sync' ); ?>
						<button type="submit" class="button-link"><?php esc_html_e( 'Check for changes now', 'popfeed' ); ?></button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm( <?php echo esc_attr( wp_json_encode( __( 'Disconnect Popfeed? It stops showing on your site right away. Your responses stay in Popfeed.', 'popfeed' ) ) ); ?> );">
						<input type="hidden" name="action" value="popfeed_disconnect">
						<?php wp_nonce_field( 'popfeed_disconnect' ); ?>
						<button type="submit" class="button-link popfeed-danger"><?php esc_html_e( 'Disconnect', 'popfeed' ); ?></button>
					</form>
				</div>
			</div>
		<?php endif; ?>

		<form method="post" action="options.php" class="popfeed-settings">
			<?php settings_fields( 'popfeed' ); ?>
			<div class="popfeed-card">
				<h2><?php esc_html_e( 'Who sees it', 'popfeed' ); ?></h2>
				<fieldset class="popfeed-field">
					<legend><?php esc_html_e( 'Show Popfeed to', 'popfeed' ); ?></legend>
					<?php
					$show_choices = array(
						'everyone' => __( 'Everyone', 'popfeed' ),
						'visitors' => __( 'Visitors who are not signed in', 'popfeed' ),
						'members'  => __( 'Signed-in users only', 'popfeed' ),
					);
					foreach ( $show_choices as $value => $label ) :
						?>
						<label><input type="radio" name="popfeed_settings[show_to]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $settings['show_to'], $value ); ?>> <?php echo esc_html( $label ); ?></label>
					<?php endforeach; ?>
				</fieldset>
				<div class="popfeed-field">
					<label for="popfeed-hide-on"><?php esc_html_e( 'Hide it on these pages', 'popfeed' ); ?></label>
					<textarea id="popfeed-hide-on" name="popfeed_settings[hide_on]" rows="3" class="large-text code" placeholder="/checkout/&#10;/account/*" spellcheck="false"><?php echo esc_textarea( $settings['hide_on'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One address per line, from your site\'s home, like /checkout/. A * matches anything, so /account/* covers every page under /account/.', 'popfeed' ); ?></p>
				</div>
				<label class="popfeed-check">
					<input type="checkbox" name="popfeed_settings[identify]" value="Y" <?php checked( $settings['identify'], 'Y' ); ?>>
					<span>
						<strong><?php esc_html_e( 'Tell Popfeed who sent feedback', 'popfeed' ); ?></strong>
						<?php esc_html_e( 'When someone is signed in to this site, their response shows their name and email, and the form stops asking for their email.', 'popfeed' ); ?>
					</span>
				</label>
			</div>
			<div class="popfeed-card">
				<h2><?php esc_html_e( 'Was this page helpful?', 'popfeed' ); ?></h2>
				<fieldset class="popfeed-field">
					<legend><?php esc_html_e( 'Add the thumbs to the end of', 'popfeed' ); ?></legend>
					<?php
					$helpful_choices = array(
						'post' => __( 'Posts', 'popfeed' ),
						'page' => __( 'Pages', 'popfeed' ),
						'both' => __( 'Posts and pages', 'popfeed' ),
						'none' => __( 'Nowhere. I will place them myself', 'popfeed' ),
					);
					foreach ( $helpful_choices as $value => $label ) :
						?>
						<label><input type="radio" name="popfeed_settings[helpful_on]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $settings['helpful_on'], $value ); ?>> <?php echo esc_html( $label ); ?></label>
					<?php endforeach; ?>
				</fieldset>
				<p class="description">
					<?php
					/* translators: %s: the [popfeed] shortcode */
					printf( esc_html__( 'Or place them anywhere with the "Was this page helpful?" block, or the %s shortcode. They show once per page.', 'popfeed' ), '<code>[popfeed]</code>' );
					?>
				</p>
				<?php if ( $connected && ! popfeed_widget( 'inline' ) ) : ?>
					<p class="description"><?php esc_html_e( 'This site has no Page helpful widget yet. Choose Change widgets above to add one.', 'popfeed' ); ?></p>
				<?php endif; ?>
			</div>
			<?php submit_button( __( 'Save changes', 'popfeed' ) ); ?>
		</form>

		<div class="popfeed-card popfeed-more">
			<h2><?php esc_html_e( 'More ways in', 'popfeed' ); ?></h2>
			<ul>
				<li>
					<?php
					/* translators: %s: the [popfeed_button] shortcode */
					printf( esc_html__( 'Add a Send feedback button to any page with the Feedback button block, or the %s shortcode.', 'popfeed' ), '<code>[popfeed_button]</code>' );
					?>
				</li>
				<li>
					<?php
					/* translators: %s: #popfeed */
					printf( esc_html__( 'In a menu, add a custom link to %s and it opens the feedback form.', 'popfeed' ), '<code>#popfeed</code>' );
					?>
				</li>
				<li><?php esc_html_e( 'The button\'s position, label and colors, and the form\'s questions, are set in Popfeed.', 'popfeed' ); ?></li>
			</ul>
		</div>
	</div>
	<?php
}
