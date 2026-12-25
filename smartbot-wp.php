<?php
/**
 * Plugin Name:       SmartBot – AI Chatbot & Customer Support (GDPR, no API key)
 * Plugin URI:        https://studiomeyer.io/wordpress-plugins/smartbot-ai-chatbot
 * Description:       AI chatbot that answers visitor questions from your own site content, in 30 languages. Free plan with 50 messages per month, no API key and no cookies.
 * Version:           1.1.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            StudioMeyer
 * Author URI:        https://studiomeyer.io
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       smartbot-ai-chatbot
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'SMBOT_VERSION', '1.1.0' );
define( 'SMBOT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SMBOT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SMBOT_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'SMBOT_OPTION_KEY', 'smbot_settings' );
/**
 * Antwort-Sprachen des Bots.
 *
 * Muss zur Allowlist im Dienst passen (lib/smartbot/languages.ts). Der Dienst
 * prueft ohnehin selbst und verwirft, was er nicht kennt. Diese Liste steuert
 * nur, was hier zur Auswahl steht. Ein Code, der hier fehlt, ist also kein
 * Sicherheitsproblem, sondern nur nicht anwaehlbar.
 *
 * Absichtlich als Konstante und nicht per API geholt: die Einstellungsseite
 * soll auch dann bedienbar sein, wenn der Dienst gerade nicht erreichbar ist.
 */
define( 'SMBOT_LANGUAGES', [
    'de' => 'Deutsch',
    'en' => 'English',
    'es' => 'Español',
    'fr' => 'Français',
    'it' => 'Italiano',
    'nl' => 'Nederlands',
    'pt' => 'Português',
    'pl' => 'Polski',
    'sv' => 'Svenska',
    'da' => 'Dansk',
    'nb' => 'Norsk bokmål',
    'fi' => 'Suomi',
    'cs' => 'Čeština',
    'sk' => 'Slovenčina',
    'hu' => 'Magyar',
    'ro' => 'Română',
    'bg' => 'Български',
    'el' => 'Ελληνικά',
    'tr' => 'Türkçe',
    'ru' => 'Русский',
    'uk' => 'Українська',
    'ca' => 'Català',
    'hr' => 'Hrvatski',
    'sl' => 'Slovenščina',
    'et' => 'Eesti',
    'lv' => 'Latviešu',
    'lt' => 'Lietuvių',
    'ja' => '日本語',
    'zh' => '中文',
    'ko' => '한국어',
] );
/**
 * Base URL of the SmartBot service.
 *
 * Guarded so a site can override it from wp-config.php. Without the guard the
 * value was unreachable from outside the file, which made the plugin
 * untestable against anything but production (S1923).
 */
if ( ! defined( 'SMBOT_API_BASE' ) ) {
	define( 'SMBOT_API_BASE', 'https://smartbot.studiomeyer.io' );
}

/**
 * Main plugin class.
 */
final class SmartBot_WP {

    private static ?self $instance = null;

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->init_hooks();
    }

    private function init_hooks(): void {
        add_action( 'init', [ $this, 'load_translations' ], 0 );
        add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
        add_action( 'admin_init', [ $this, 'register_settings' ] );
        add_action( 'admin_init', [ $this, 'add_privacy_policy' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
        add_action( 'wp_footer', [ $this, 'inject_widget' ] );

        // Shortcode for selective embedding
        add_shortcode( 'smartbot', [ $this, 'shortcode_handler' ] );

        // Settings link on plugins page
        add_filter( 'plugin_action_links_' . SMBOT_PLUGIN_BASENAME, [ $this, 'settings_link' ] );

        // One-time activation notice
        add_action( 'admin_notices', [ $this, 'activation_notice' ] );

        // Account creation from the admin area
        add_action( 'wp_ajax_smbot_register', [ $this, 'ajax_register' ] );
        add_action( 'wp_ajax_smbot_poll', [ $this, 'ajax_poll' ] );
        add_action( 'wp_ajax_smbot_cancel', [ $this, 'ajax_cancel' ] );
    }

    /**
     * Load the bundled translations on WordPress 6.0 to 6.7. Since 6.8 WordPress
     * finds them on its own through the "Domain Path" header.
     */
    public function load_translations(): void {
        if ( version_compare( get_bloginfo( 'version' ), '6.8', '<' ) ) {
            // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- needed before WordPress 6.8, see above.
            load_plugin_textdomain( 'smartbot-ai-chatbot', false, dirname( SMBOT_PLUGIN_BASENAME ) . '/languages' );
        }
    }

    /**
     * Add privacy policy content suggestion.
     */
    public function add_privacy_policy(): void {
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
            return;
        }
        wp_add_privacy_policy_content(
            __( 'SmartBot AI Chatbot', 'smartbot-ai-chatbot' ),
            wp_kses_post( __( 'This site uses the SmartBot AI chatbot, a service provided by StudioMeyer (https://studiomeyer.io). The chat widget is loaded from SmartBot servers, which receive your IP address as part of that request. The chatbot asks for your consent before you can send the first message. When you write to the chatbot, your messages are sent to SmartBot servers and processed by an AI model through the OpenAI API to create the answer. Email addresses and phone numbers that SmartBot recognizes are shortened first and stored separately, so that the operator of this website can reply to you. We ask OpenAI not to store these requests; by default OpenAI may keep them for up to 30 days to detect abuse. The conversation is stored on servers in Germany until the operator of this website deletes it, so that the operator can read it and the chatbot can continue it on your next visit. For this, a randomly generated visitor ID and your consent are stored in your browser (localStorage). The chatbot sets no cookies. Please do not enter sensitive data into the chat. You can ask the operator of this website to delete your conversations. SmartBot privacy policy: https://studiomeyer.io/privacy', 'smartbot-ai-chatbot' ) )
        );
    }

    /**
     * Get plugin settings with defaults.
     */
    public static function get_settings(): array {
        $defaults = [
            'tenant_id'     => '',
            'display_mode'  => 'all',   // all, shortcode_only
            'exclude_pages'  => '',      // comma-separated page IDs
            'enabled'       => true,
            // Leer = die im SmartBot-Konto eingestellte Sprache gilt.
            // Sonst ein Sprachcode aus SMBOT_LANGUAGES oder 'auto'.
            'language'      => '',
        ];

        $settings = wp_parse_args( get_option( SMBOT_OPTION_KEY, [] ), $defaults );
        // Up to 1.0.12 there was a third mode that did exactly the same as "all".
        if ( 'pages_only' === $settings['display_mode'] ) {
            $settings['display_mode'] = 'all';
        }
        $settings['tenant_id'] = is_string( $settings['tenant_id'] ) ? SMBOT_Service::clean_tenant_id( $settings['tenant_id'] ) : '';
        return $settings;
    }

    /**
     * What is true about this site right now. Every status text in the admin
     * area comes from here, so the wizard and the settings page cannot disagree.
     *
     * @return string none, invalid, unreachable, disabled or live.
     */
    public static function connection_state(): string {
        $settings = self::get_settings();
        if ( '' === $settings['tenant_id'] ) {
            return 'none';
        }
        $check = SMBOT_Service::check_tenant( $settings['tenant_id'] );
        if ( SMBOT_Service::VALID !== $check ) {
            return SMBOT_Service::INVALID === $check ? 'invalid' : 'unreachable';
        }
        return $settings['enabled'] ? 'live' : 'disabled';
    }

    /**
     * Language of our own pages for the current admin user.
     */
    private static function link_locale(): string {
        $code = substr( get_user_locale(), 0, 2 );
        return in_array( $code, [ 'de', 'es' ], true ) ? $code : 'en';
    }

    public static function portal_url(): string {
        return 'https://smartbot.studiomeyer.io/' . self::link_locale() . '/dashboard';
    }

    public static function contact_url(): string {
        $paths = [ 'de' => 'kontakt', 'en' => 'contact', 'es' => 'contacto' ];
        return 'https://studiomeyer.io/' . self::link_locale() . '/' . $paths[ self::link_locale() ];
    }

    public static function product_url(): string {
        return 'https://studiomeyer.io/' . self::link_locale() . '/wordpress-plugins/smartbot-ai-chatbot';
    }

    // ─── Admin Menu ─────────────────────────────────────────

    public function add_admin_menu(): void {
        add_options_page(
            __( 'SmartBot Settings', 'smartbot-ai-chatbot' ),
            __( 'SmartBot', 'smartbot-ai-chatbot' ),
            'manage_options',
            'smartbot-settings',
            [ $this, 'render_settings_page' ]
        );
    }

    public function settings_link( array $links ): array {
        $url = admin_url( 'options-general.php?page=smartbot-settings' );
        array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'smartbot-ai-chatbot' ) . '</a>' );

        return $links;
    }

    /**
     * Show a one-time dismissible notice after plugin activation.
     */
    public function activation_notice(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        if ( ! get_transient( 'smbot_activation_notice' ) ) {
            return;
        }
        delete_transient( 'smbot_activation_notice' );

        // Reactivated and still connected: there is nothing left to set up.
        if ( '' !== self::get_settings()['tenant_id'] ) {
            return;
        }

        $settings_url = esc_url( admin_url( 'options-general.php?page=smartbot-settings' ) );

        $allowed_html = [
            'a'      => [ 'href' => [] ],
            'strong' => [],
        ];

        $message = sprintf(
            /* translators: 1: opening settings link tag, 2: closing link tag */
            __( 'SmartBot is ready! Go to %1$sSettings%2$s to connect your account.', 'smartbot-ai-chatbot' ),
            '<a href="' . $settings_url . '">',
            '</a>'
        );

        echo '<div class="notice notice-success is-dismissible"><p>' . wp_kses( $message, $allowed_html ) . '</p></div>';
    }

    public function enqueue_admin_assets( string $hook ): void {
        if ( 'settings_page_smartbot-settings' !== $hook && 'admin_page_' . SMBOT_Setup::PAGE !== $hook ) {
            return;
        }
        wp_enqueue_style( 'smbot-admin', SMBOT_PLUGIN_URL . 'admin/css/admin.css', [], SMBOT_VERSION );
        wp_enqueue_script(
            'smbot-register',
            SMBOT_PLUGIN_URL . 'admin/js/register.js',
            [ 'jquery' ],
            SMBOT_VERSION,
            true
        );
        wp_localize_script( 'smbot-register', 'smbotRegister', [
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'smbot_register' ),
            'i18n'    => [
                'invalidEmail' => SMBOT_Service::error_text( 'email' ),
                'registering'  => __( 'Sending...', 'smartbot-ai-chatbot' ),
                'connected'    => __( 'Confirmed. Connecting your site...', 'smartbot-ai-chatbot' ),
                'expired'      => SMBOT_Service::error_text( 'expired' ),
                'unconfirmed'  => SMBOT_Service::error_text( 'unconfirmed' ),
                'unreachable'  => SMBOT_Service::error_text( 'network' ),
                'connError'    => __( 'Your WordPress site did not answer. Please check your connection and try again.', 'smartbot-ai-chatbot' ),
                'buttonLabel'  => __( 'Create Free Account', 'smartbot-ai-chatbot' ),
            ],
        ] );
    }

    // ─── Account creation (AJAX) ────────────────────────────

    private function check_ajax_permission(): void {
        check_ajax_referer( 'smbot_register' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'You are not allowed to do this.', 'smartbot-ai-chatbot' ) ], 403 );
        }
    }

    /**
     * Request an account. The service sends a confirmation email; the page then
     * asks through ajax_poll() until the address is confirmed.
     */
    public function ajax_register(): void {
        $this->check_ajax_permission();

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in check_ajax_permission().
        $email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
        if ( ! is_email( $email ) ) {
            wp_send_json_error( [ 'message' => SMBOT_Service::error_text( 'email' ) ], 400 );
        }

        $result = SMBOT_Service::register( $email );
        if ( 'error' === $result['status'] ) {
            wp_send_json_error( [ 'message' => $result['message'] ], $result['http'] );
        }
        wp_send_json_success( [ 'status' => $result['status'] ] );
    }

    public function ajax_poll(): void {
        $this->check_ajax_permission();
        wp_send_json_success( [ 'status' => SMBOT_Service::poll_pending() ] );
    }

    public function ajax_cancel(): void {
        $this->check_ajax_permission();
        SMBOT_Service::cancel_pending();
        wp_send_json_success();
    }

    // ─── Settings Registration ──────────────────────────────

    public function register_settings(): void {
        register_setting( 'smbot_settings_group', SMBOT_OPTION_KEY, [
            'sanitize_callback' => [ $this, 'sanitize_settings' ],
        ] );

        // Connection Section
        add_settings_section(
            'smbot_connection',
            __( 'Connection', 'smartbot-ai-chatbot' ),
            function () {
                echo '<p>' . esc_html__( 'Connect your SmartBot account. You can find your Tenant ID in your SmartBot portal.', 'smartbot-ai-chatbot' ) . '</p>';
            },
            'smartbot-settings'
        );

        add_settings_field(
            'tenant_id',
            __( 'Tenant ID', 'smartbot-ai-chatbot' ),
            [ $this, 'render_tenant_id_field' ],
            'smartbot-settings',
            'smbot_connection'
        );

        // Display Section
        add_settings_section(
            'smbot_display',
            __( 'Display Settings', 'smartbot-ai-chatbot' ),
            function () {
                echo '<p>' . esc_html__( 'Control where and how the chatbot appears on your site.', 'smartbot-ai-chatbot' ) . '</p>';
            },
            'smartbot-settings'
        );

        add_settings_field(
            'enabled',
            __( 'Chatbot Active', 'smartbot-ai-chatbot' ),
            [ $this, 'render_enabled_field' ],
            'smartbot-settings',
            'smbot_display'
        );

        add_settings_field(
            'display_mode',
            __( 'Show on', 'smartbot-ai-chatbot' ),
            [ $this, 'render_display_mode_field' ],
            'smartbot-settings',
            'smbot_display'
        );

        add_settings_field(
            'exclude_pages',
            __( 'Exclude Pages', 'smartbot-ai-chatbot' ),
            [ $this, 'render_exclude_pages_field' ],
            'smartbot-settings',
            'smbot_display'
        );

        add_settings_field(
            'language',
            __( 'Answer Language', 'smartbot-ai-chatbot' ),
            [ $this, 'render_language_field' ],
            'smartbot-settings',
            'smbot_display'
        );
    }

    public function sanitize_settings( $input ): array {
        $input        = is_array( $input ) ? $input : [];
        $old_settings = self::get_settings();
        $clean        = [];

        $clean['tenant_id']    = $this->sanitize_tenant_id(
            isset( $input['tenant_id'] ) && is_string( $input['tenant_id'] ) ? sanitize_text_field( $input['tenant_id'] ) : '',
            $old_settings['tenant_id']
        );
        $clean['display_mode'] = isset( $input['display_mode'] ) && 'shortcode_only' === $input['display_mode'] ? 'shortcode_only' : 'all';
        $clean['exclude_pages'] = isset( $input['exclude_pages'] ) && is_string( $input['exclude_pages'] )
            ? implode( ', ', self::parse_page_ids( $input['exclude_pages'] ) ) : '';
        $clean['enabled']      = ! empty( $input['enabled'] );

        // Sprache: nur ein bekannter Code oder 'auto', alles andere wird zu ''
        // und heisst damit "die Einstellung im Konto gilt". Bewusst kein
        // Durchreichen: der Wert landet in einer Skript-URL.
        $language = isset( $input['language'] ) && is_string( $input['language'] ) ? sanitize_key( $input['language'] ) : '';
        // array_key_exists statt isset: isset() auf einem Konstanten-Ausdruck
        // ist in PHP ein Fatal Error ("Cannot use isset() on the result of an
        // expression"), kein stiller false-Wert.
        $clean['language'] = ( 'auto' === $language || array_key_exists( $language, SMBOT_LANGUAGES ) ) ? $language : '';

        return $clean;
    }

    /**
     * Accept a Tenant ID only if the service knows it. A typo is reported and
     * leaves the working connection alone. If the service cannot be reached,
     * the ID is kept, because nothing speaks against it.
     */
    private function sanitize_tenant_id( string $new, string $old ): string {
        $new = SMBOT_Service::clean_tenant_id( $new );
        if ( '' === $new ) {
            return '';
        }

        SMBOT_Service::forget_tenant( $new );
        $state = SMBOT_Service::check_tenant( $new );
        if ( SMBOT_Service::INVALID === $state ) {
            $this->settings_error( 'smbot_tenant_invalid', SMBOT_Service::error_text( 'tenant' ), 'error' );
            return $old;
        }
        if ( SMBOT_Service::UNREACHABLE === $state ) {
            $this->settings_error(
                'smbot_tenant_unreachable',
                __( 'Saved, but the SmartBot service cannot be reached right now, so the Tenant ID was not checked.', 'smartbot-ai-chatbot' ),
                'warning'
            );
        }
        return $new;
    }

    private function settings_error( string $code, string $message, string $type ): void {
        // WordPress runs this callback twice when the option is saved for the first time.
        if ( function_exists( 'add_settings_error' ) && ! in_array( $code, wp_list_pluck( get_settings_errors( SMBOT_OPTION_KEY ), 'code' ), true ) ) {
            add_settings_error( SMBOT_OPTION_KEY, $code, $message, $type );
        }
    }

    /**
     * Read page IDs from free text. Any separator works, everything that is not
     * a number is ignored.
     *
     * @return int[]
     */
    public static function parse_page_ids( string $text ): array {
        $ids = array_map( 'absint', preg_split( '/[^0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY ) ?: [] );
        return array_values( array_unique( array_filter( $ids ) ) );
    }

    // ─── Field Renderers ────────────────────────────────────

    public function render_tenant_id_field(): void {
        $tenant_id = self::get_settings()['tenant_id'];
        $state     = self::connection_state();

        printf(
            '<input type="text" id="smbot-tenant-id" name="%s[tenant_id]" value="%s" class="regular-text" autocomplete="off" spellcheck="false" placeholder="cm9z5x2a000001abc123defg" />',
            esc_attr( SMBOT_OPTION_KEY ),
            esc_attr( $tenant_id )
        );

        if ( 'none' === $state ) {
            SMBOT_Setup::render_account_box();
            return;
        }

        $badges = [
            'live'        => [ 'ok', __( 'Connected', 'smartbot-ai-chatbot' ) ],
            'disabled'    => [ 'ok', __( 'Connected', 'smartbot-ai-chatbot' ) ],
            'invalid'     => [ 'error', __( 'Unknown Tenant ID', 'smartbot-ai-chatbot' ) ],
            'unreachable' => [ 'unknown', __( 'Not checked', 'smartbot-ai-chatbot' ) ],
        ];
        printf(
            ' <span class="smbot-status smbot-status-%s">%s</span>',
            esc_attr( $badges[ $state ][0] ),
            esc_html( $badges[ $state ][1] )
        );

        echo '<p class="description">';
        printf(
            '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
            esc_url( self::portal_url() ),
            'invalid' === $state
                ? esc_html__( 'Look up your Tenant ID in the SmartBot portal', 'smartbot-ai-chatbot' )
                : esc_html__( 'Open the SmartBot portal to read conversations and edit your bot', 'smartbot-ai-chatbot' )
        );
        echo '</p>';
    }

    public function render_enabled_field(): void {
        $settings = self::get_settings();
        printf(
            '<label><input type="checkbox" name="%s[enabled]" value="1" %s /> %s</label>',
            esc_attr( SMBOT_OPTION_KEY ),
            checked( $settings['enabled'], true, false ),
            esc_html__( 'Enable chatbot on frontend', 'smartbot-ai-chatbot' )
        );
    }

    public function render_display_mode_field(): void {
        $settings = self::get_settings();
        $modes = [
            'all'            => __( 'All pages, except the ones excluded below', 'smartbot-ai-chatbot' ),
            'shortcode_only' => __( 'Only via [smartbot] shortcode', 'smartbot-ai-chatbot' ),
        ];

        foreach ( $modes as $val => $label ) {
            printf(
                '<label style="display:block;margin-bottom:6px;"><input type="radio" name="%s[display_mode]" value="%s" %s /> %s</label>',
                esc_attr( SMBOT_OPTION_KEY ),
                esc_attr( $val ),
                checked( $settings['display_mode'], $val, false ),
                esc_html( $label )
            );
        }
    }

    public function render_exclude_pages_field(): void {
        $settings = self::get_settings();
        printf(
            '<input type="text" name="%s[exclude_pages]" value="%s" class="regular-text" placeholder="42, 57, 123" />',
            esc_attr( SMBOT_OPTION_KEY ),
            esc_attr( $settings['exclude_pages'] )
        );
        echo '<p class="description">' . esc_html__( 'IDs of pages or posts where the chatbot should not appear, separated by commas.', 'smartbot-ai-chatbot' ) . '</p>';
    }

    /**
     * Answer language for this site.
     *
     * This overrides the language set in the SmartBot account, for this site
     * only. It is deliberately a per-site setting and not a remote control of
     * the account: the same account can be embedded on several sites, and each
     * of them may need a different language. The value travels as a query
     * parameter on the widget script and is validated again by the service.
     */
    public function render_language_field(): void {
        $settings = self::get_settings();
        $current  = $settings['language'];

        printf( '<select name="%s[language]">', esc_attr( SMBOT_OPTION_KEY ) );

        printf(
            '<option value="" %s>%s</option>',
            selected( $current, '', false ),
            esc_html__( 'Use the language from my SmartBot account', 'smartbot-ai-chatbot' )
        );

        printf(
            '<option value="auto" %s>%s</option>',
            selected( $current, 'auto', false ),
            esc_html__( 'Automatic (the visitor\'s language)', 'smartbot-ai-chatbot' )
        );

        foreach ( SMBOT_LANGUAGES as $code => $label ) {
            printf(
                '<option value="%s" %s>%s</option>',
                esc_attr( $code ),
                selected( $current, $code, false ),
                esc_html( $label )
            );
        }

        echo '</select>';
        echo '<p class="description">' . esc_html__( 'Which language the chatbot answers in on this site. "Automatic" follows the language the visitor writes in. Changes take effect within 5 minutes, because the widget script is cached.', 'smartbot-ai-chatbot' ) . '</p>';
    }

    // ─── Settings Page ──────────────────────────────────────

    public function render_settings_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $settings  = self::get_settings();
        $state     = self::connection_state();
        $connected = in_array( $state, [ 'live', 'disabled' ], true );
        $banners   = [
            'live'        => [ 'smbot-connected', 'dashicons-yes-alt', 'shortcode_only' === $settings['display_mode']
                ? __( 'SmartBot is connected. It appears on pages where you place the [smartbot] shortcode.', 'smartbot-ai-chatbot' )
                : __( 'SmartBot is connected and visible on your site.', 'smartbot-ai-chatbot' ) ],
            'disabled'    => [ 'smbot-paused', 'dashicons-controls-pause', __( 'SmartBot is connected but switched off. Tick "Chatbot Active" below to show it on your site.', 'smartbot-ai-chatbot' ) ],
            'invalid'     => [ 'smbot-disconnected', 'dashicons-warning', __( 'The SmartBot service does not know this Tenant ID, so the chatbot does not appear.', 'smartbot-ai-chatbot' ) ],
            'unreachable' => [ 'smbot-paused', 'dashicons-warning', __( 'The SmartBot service cannot be reached right now. Your settings are safe, please reload this page in a few minutes.', 'smartbot-ai-chatbot' ) ],
            'none'        => [ 'smbot-disconnected', 'dashicons-info-outline', __( 'Not connected yet. Create a free account below or paste your Tenant ID.', 'smartbot-ai-chatbot' ) ],
        ];
        [ $class, $icon, $text ] = $banners[ $state ];

        ?>
        <div class="wrap">
            <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

            <div class="smbot-status-banner <?php echo esc_attr( $class ); ?>">
                <span class="dashicons <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
                <?php echo esc_html( $text ); ?>
            </div>

            <?php
            if ( $connected ) {
                $this->render_plan_box( $settings['tenant_id'] );
            }
            ?>

            <form method="post" action="options.php">
                <?php
                settings_fields( 'smbot_settings_group' );
                do_settings_sections( 'smartbot-settings' );
                submit_button();
                ?>
            </form>

            <div class="smbot-info-box">
                <h2><?php esc_html_e( 'What SmartBot does', 'smartbot-ai-chatbot' ); ?></h2>
                <ul>
                    <li><?php esc_html_e( 'Reads your public pages and answers visitor questions from them', 'smartbot-ai-chatbot' ); ?></li>
                    <li><?php esc_html_e( 'Answers in 30 languages, fixed or in the language of the visitor', 'smartbot-ai-chatbot' ); ?></li>
                    <li><?php esc_html_e( 'Recognizes returning visitors', 'smartbot-ai-chatbot' ); ?></li>
                    <li><?php esc_html_e( 'Opens a support ticket and sends you an email when a visitor needs a person', 'smartbot-ai-chatbot' ); ?></li>
                    <li><?php esc_html_e( 'Sets no cookies', 'smartbot-ai-chatbot' ); ?></li>
                    <li><?php esc_html_e( 'Uses your name, color and position for the chat window', 'smartbot-ai-chatbot' ); ?></li>
                </ul>
                <p>
                    <a href="<?php echo esc_url( self::product_url() ); ?>" target="_blank" rel="noopener noreferrer" class="button">
                        <?php esc_html_e( 'Learn More', 'smartbot-ai-chatbot' ); ?>
                    </a>
                </p>
                <p class="description">
                    <?php esc_html_e( 'Would you rather have the bot set up for you, or connected to your own tools? StudioMeyer does that as a service.', 'smartbot-ai-chatbot' ); ?>
                    <a href="<?php echo esc_url( self::contact_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Contact us', 'smartbot-ai-chatbot' ); ?></a>
                </p>
            </div>

            <?php if ( $connected ) : ?>
            <div class="smbot-info-box">
                <h2><?php esc_html_e( 'Shortcode', 'smartbot-ai-chatbot' ); ?></h2>
                <p><?php esc_html_e( 'To show the chatbot on selected pages only, set "Show on" to the shortcode option and place this on those pages:', 'smartbot-ai-chatbot' ); ?></p>
                <code>[smartbot]</code>
            </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Free plan and monthly limit. The exact count is only visible in the
     * portal, because the Tenant ID alone is public and must not reveal it.
     */
    private function render_plan_box( string $tenant_id ): void {
        $plan = SMBOT_Service::plan_status( $tenant_id );
        if ( null === $plan || 'free' !== $plan['plan'] || $plan['limit'] < 1 ) {
            return;
        }
        $timestamp = '' !== $plan['resets_on'] ? strtotime( $plan['resets_on'] . ' 12:00:00 UTC' ) : false;
        $date      = $timestamp ? wp_date( get_option( 'date_format' ), $timestamp, new DateTimeZone( 'UTC' ) ) : '';

        echo '<div class="smbot-plan-box' . ( $plan['limit_reached'] ? ' smbot-plan-reached' : '' ) . '">';
        echo '<strong>' . esc_html( sprintf(
            /* translators: %s: number of messages per month */
            _n( 'Free plan: %s message per month.', 'Free plan: %s messages per month.', $plan['limit'], 'smartbot-ai-chatbot' ),
            number_format_i18n( $plan['limit'] )
        ) ) . '</strong> ';
        if ( $plan['limit_reached'] ) {
            echo esc_html( '' !== $date
                /* translators: %s: date */
                ? sprintf( __( 'The limit for this month is used up. The chat points visitors to your support email until %s.', 'smartbot-ai-chatbot' ), $date )
                : __( 'The limit for this month is used up. The chat points visitors to your support email until next month.', 'smartbot-ai-chatbot' )
            );
            printf(
                ' <a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
                esc_url( self::contact_url() ),
                esc_html__( 'Need more? Contact us', 'smartbot-ai-chatbot' )
            );
        } else {
            esc_html_e( 'The limit is not reached this month.', 'smartbot-ai-chatbot' );
            printf(
                ' <a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
                esc_url( self::portal_url() ),
                esc_html__( 'See the exact count in the portal', 'smartbot-ai-chatbot' )
            );
        }
        echo '</div>';
    }

    // ─── Frontend Widget Injection ──────────────────────────

    /**
     * Inject the SmartBot widget script into wp_footer.
     */
    public function inject_widget(): void {
        // Don't inject in admin or if disabled
        if ( is_admin() || wp_doing_cron() ) {
            return;
        }

        $settings = self::get_settings();

        // Must have tenant ID and be enabled
        if ( empty( $settings['tenant_id'] ) || ! $settings['enabled'] ) {
            return;
        }

        // Display mode check
        if ( 'shortcode_only' === $settings['display_mode'] ) {
            return; // Widget only loads via shortcode
        }

        if ( in_array( $this->current_page_id(), self::parse_page_ids( (string) $settings['exclude_pages'] ), true ) ) {
            return;
        }

        $this->output_script_tag( $settings['tenant_id'] );
    }

    /**
     * ID of the page the visitor is on, 0 for archives, search and 404.
     *
     * Not get_the_ID(): in the footer that is the last post of whatever loop ran
     * before, so excluding one post also hid the chatbot on the blog page.
     */
    private function current_page_id(): int {
        return is_singular() || is_home() ? (int) get_queried_object_id() : 0;
    }

    /**
     * Shortcode handler, for embedding on selected pages.
     */
    public function shortcode_handler( $atts ): string {
        $settings = self::get_settings();
        if ( empty( $settings['tenant_id'] ) || ! $settings['enabled'] ) {
            return '';
        }

        $this->output_script_tag( $settings['tenant_id'] );
        return '';
    }

    /**
     * Enqueue the SmartBot widget script.
     */
    private function output_script_tag( string $tenant_id ): void {
        // The ID becomes part of a script address, so nothing else may get there.
        if ( ! SMBOT_Service::is_tenant_format( $tenant_id ) ) {
            return;
        }

        $script_url = SMBOT_API_BASE . '/api/smartbot/widget/' . $tenant_id . '.js';

        // Sprache dieser Seite anhaengen, falls gesetzt. Leer heisst: nichts
        // anhaengen, dann gilt die Einstellung aus dem SmartBot-Konto.
        // Der Wert ist durch sanitize_settings() bereits auf einen bekannten
        // Code oder 'auto' eingeschraenkt; add_query_arg kodiert zusaetzlich.
        $settings = self::get_settings();
        if ( ! empty( $settings['language'] ) ) {
            $script_url = add_query_arg( 'lang', $settings['language'], $script_url );
        }

        wp_enqueue_script( 'smbot-widget', $script_url, [], SMBOT_VERSION, [ 'strategy' => 'defer', 'in_footer' => true ] );
    }

}

// Service requests, setup wizard and review notice.
require_once SMBOT_PLUGIN_DIR . 'includes/class-smbot-service.php';
require_once SMBOT_PLUGIN_DIR . 'includes/class-smbot-setup.php';
SMBOT_Setup::init();

// Activation
register_activation_hook( __FILE__, function (): void {
    set_transient( 'smbot_activation_notice', '1', 60 * 60 );
    SMBOT_Setup::flag_activation();
});

// Deactivation
register_deactivation_hook( __FILE__, function (): void {
    // Clean up transients
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            '_transient_smbot_%',
            '_transient_timeout_smbot_%'
        )
    );
});

// Boot
SmartBot_WP::instance();
