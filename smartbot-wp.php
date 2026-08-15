<?php
/**
 * Plugin Name:       SmartBot — AI Chatbot
 * Plugin URI:        https://studiomeyer.io/store/smartbot-ai
 * Description:       Add an AI-powered chatbot to your WordPress site. Powered by SmartBot SaaS — no API keys needed, just connect your account and go.
 * Version:           1.0.11
 * Requires at least: 6.0
 * Tested up to:      7.1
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

define( 'SMBOT_VERSION', '1.0.11' );
define( 'SMBOT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SMBOT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SMBOT_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'SMBOT_OPTION_KEY', 'smbot_settings' );
/**
 * Antwort-Sprachen des Bots.
 *
 * Muss zur Allowlist im Dienst passen (lib/smartbot/languages.ts). Der Dienst
 * prueft ohnehin selbst und verwirft, was er nicht kennt — diese Liste steuert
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

        // AJAX handler for inline registration
        add_action( 'wp_ajax_smbot_register', [ $this, 'ajax_register' ] );
    }

    /**
     * Add privacy policy content suggestion.
     */
    public function add_privacy_policy(): void {
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
            return;
        }
        wp_add_privacy_policy_content(
            __( 'SmartBot — AI Chatbot', 'smartbot-ai-chatbot' ),
            wp_kses_post( __( 'This site uses the SmartBot AI chatbot service provided by StudioMeyer (https://studiomeyer.io). When you interact with the chatbot: Your messages are processed by AI (OpenAI API with Zero Data Retention — messages are not stored by OpenAI or used for training). A randomly generated session ID is stored in your browser\'s localStorage (no cookies). Your conversation history is stored on EU servers (Germany) for the duration of your session. No personally identifiable information is collected unless you voluntarily provide it. You can request deletion of your data by contacting the website operator. The chatbot widget is loaded from SmartBot servers. For more information, see the SmartBot Privacy Policy: https://studiomeyer.io/privacy', 'smartbot-ai-chatbot' ) )
        );
    }

    /**
     * Get plugin settings with defaults.
     */
    public static function get_settings(): array {
        $defaults = [
            'tenant_id'     => '',
            'display_mode'  => 'all',   // all, pages_only, shortcode_only
            'exclude_pages'  => '',      // comma-separated page IDs
            'enabled'       => true,
            // Leer = die im SmartBot-Konto eingestellte Sprache gilt.
            // Sonst ein Sprachcode aus self::LANGUAGES oder 'auto'.
            'language'      => '',
        ];

        $saved = get_option( SMBOT_OPTION_KEY, [] );
        return wp_parse_args( $saved, $defaults );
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

        if ( ! defined( 'SMBOTPRO_VERSION' ) ) {
            $links[] = '<a href="' . esc_url( 'https://studiomeyer.io/store/smartbot-wp-pro' ) . '" target="_blank" rel="noopener noreferrer" style="color: #c8a97e; font-weight: bold;">' . esc_html__( 'Go Pro', 'smartbot-ai-chatbot' ) . '</a>';
        }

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

        $settings_url = esc_url( admin_url( 'options-general.php?page=smartbot-settings' ) );
        $pro_url      = esc_url( 'https://studiomeyer.io/store/smartbot-wp-pro' );

        $allowed_html = [
            'a'      => [ 'href' => [], 'target' => [], 'rel' => [] ],
            'strong' => [],
        ];

        $message = sprintf(
            /* translators: 1: opening settings link tag, 2: closing link tag, 3: opening Pro link tag, 4: closing link tag */
            __( 'SmartBot is ready! Go to %1$sSettings%2$s to connect your account. Want analytics, custom branding & more? Check out %3$sSmartBot Pro%4$s.', 'smartbot-ai-chatbot' ),
            '<a href="' . $settings_url . '">',
            '</a>',
            '<a href="' . $pro_url . '" target="_blank" rel="noopener noreferrer">',
            '</a>'
        );

        echo '<div class="notice notice-success is-dismissible"><p>' . wp_kses( $message, $allowed_html ) . '</p></div>';

        delete_transient( 'smbot_activation_notice' );
    }

    public function enqueue_admin_assets( string $hook ): void {
        if ( 'settings_page_smartbot-settings' !== $hook ) {
            return;
        }
        wp_enqueue_style( 'smbot-admin', SMBOT_PLUGIN_URL . 'admin/css/admin.css', [], SMBOT_VERSION );

        // One-click registration script — external file + wp_localize_script.
        // No inline heredoc (WordPress.org Plugin Check compliant).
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
                'invalidEmail' => __( 'Please enter a valid email address.', 'smartbot-ai-chatbot' ),
                'registering'  => __( 'Registering...', 'smartbot-ai-chatbot' ),
                'created'      => __( 'Account created! Tenant ID filled in — click Save Changes.', 'smartbot-ai-chatbot' ),
                'existing'     => __( 'Existing account found! Tenant ID filled in — click Save Changes.', 'smartbot-ai-chatbot' ),
                'failed'       => __( 'Registration failed.', 'smartbot-ai-chatbot' ),
                'connError'    => __( 'Connection error. Try again.', 'smartbot-ai-chatbot' ),
                'buttonLabel'  => __( 'Create Free Account', 'smartbot-ai-chatbot' ),
            ],
        ] );
    }

    /**
     * AJAX handler: register SmartBot account from WP Admin.
     * Calls /api/smartbot/register on the SaaS backend.
     */
    public function ajax_register(): void {
        check_ajax_referer( 'smbot_register' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => 'Unauthorized' ], 403 );
        }

        $email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
        if ( empty( $email ) || ! is_email( $email ) ) {
            wp_send_json_error( [ 'message' => 'Valid email required.' ], 400 );
        }

        $domain = wp_parse_url( home_url(), PHP_URL_HOST ) ?? '';

        $response = wp_remote_post( SMBOT_API_BASE . '/api/smartbot/register', [
            'timeout' => 15,
            'headers' => [ 'Content-Type' => 'application/json' ],
            'body'    => wp_json_encode( [
                'email'        => $email,
                'domain'       => $domain,
                'company_name' => get_bloginfo( 'name' ),
                'locale'       => substr( get_locale(), 0, 2 ),
            ] ),
        ] );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( [ 'message' => 'Could not reach SmartBot server.' ], 502 );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $code === 200 && ! empty( $body['tenant_id'] ) ) {
            wp_send_json_success( [
                'tenant_id'     => sanitize_text_field( $body['tenant_id'] ),
                'trial_ends_at' => isset( $body['trial_ends_at'] ) ? sanitize_text_field( (string) $body['trial_ends_at'] ) : null,
                'created'       => ! empty( $body['created'] ),
            ] );
        } else {
            $msg = $body['message'] ?? 'Registration failed. Try again.';
            wp_send_json_error( [ 'message' => sanitize_text_field( $msg ) ], $code ?: 500 );
        }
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
                echo '<p>' . esc_html__( 'Connect your SmartBot account. You can find your Tenant ID in your SmartBot dashboard.', 'smartbot-ai-chatbot' ) . '</p>';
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
        $old_settings = self::get_settings();
        $clean = [];
        $clean['tenant_id']    = isset( $input['tenant_id'] ) ? sanitize_text_field( trim( $input['tenant_id'] ) ) : '';
        $clean['display_mode'] = isset( $input['display_mode'] ) && in_array( $input['display_mode'], [ 'all', 'pages_only', 'shortcode_only' ], true )
            ? $input['display_mode'] : 'all';
        $clean['exclude_pages'] = isset( $input['exclude_pages'] ) ? sanitize_text_field( $input['exclude_pages'] ) : '';
        $clean['enabled']      = ! empty( $input['enabled'] );

        // Sprache: nur ein bekannter Code oder 'auto' — alles andere wird zu ''
        // und heisst damit "die Einstellung im Konto gilt". Bewusst kein
        // Durchreichen: der Wert landet in einer Skript-URL.
        $language = isset( $input['language'] ) ? sanitize_key( $input['language'] ) : '';
        // array_key_exists statt isset: isset() auf einem Konstanten-Ausdruck
        // ist in PHP ein Fatal Error ("Cannot use isset() on the result of an
        // expression"), kein stiller false-Wert.
        $clean['language'] = ( 'auto' === $language || array_key_exists( $language, SMBOT_LANGUAGES ) ) ? $language : '';

        // Clear validation cache when tenant ID changes
        if ( $clean['tenant_id'] !== $old_settings['tenant_id'] ) {
            delete_transient( 'smbot_tenant_valid_' . $old_settings['tenant_id'] );
        }

        return $clean;
    }

    // ─── Field Renderers ────────────────────────────────────

    public function render_tenant_id_field(): void {
        $settings  = self::get_settings();
        $raw_value = $settings['tenant_id'];
        $value     = esc_attr( $raw_value );
        $status    = '';
        $valid     = false;

        if ( ! empty( $raw_value ) ) {
            $valid  = $this->validate_tenant( $raw_value );
            $status = $valid
                ? '<span class="smbot-status smbot-status-ok">' . esc_html__( 'Connected', 'smartbot-ai-chatbot' ) . '</span>'
                : '<span class="smbot-status smbot-status-error">' . esc_html__( 'Invalid Tenant ID', 'smartbot-ai-chatbot' ) . '</span>';
        }

        $allowed_html = [
            'span' => [ 'class' => [] ],
        ];
        printf(
            '<input type="text" name="%s[tenant_id]" value="%s" class="regular-text" placeholder="cm9z5x2a000001abc123defg" /> %s',
            esc_attr( SMBOT_OPTION_KEY ),
            esc_attr( $value ),
            wp_kses( $status, $allowed_html )
        );

        // Show inline registration form if no tenant ID is set
        if ( empty( $raw_value ) ) {
            $admin_email = get_option( 'admin_email', '' );
            echo '<div id="smbot-register-form" style="margin-top: 12px; padding: 12px 16px; background: #f0f0f1; border-left: 4px solid #c8a97e; border-radius: 2px;">';
            echo '<p style="margin: 0 0 8px;"><strong>' . esc_html__( 'No account yet? Create one now:', 'smartbot-ai-chatbot' ) . '</strong></p>';
            printf(
                '<input type="email" id="smbot-register-email" value="%s" class="regular-text" placeholder="your@email.com" style="margin-right: 8px;" />',
                esc_attr( $admin_email )
            );
            echo '<button type="button" id="smbot-register-btn" class="button button-primary" style="background: #c8a97e; border-color: #b8996e;">';
            esc_html_e( 'Create Free Account', 'smartbot-ai-chatbot' );
            echo '</button>';
            echo '<p class="description" style="margin-top: 6px;">' . esc_html__( 'Free plan, no credit card needed. Your Tenant ID is filled in automatically.', 'smartbot-ai-chatbot' ) . '</p>';
            echo '<div id="smbot-register-msg" style="margin-top: 6px;"></div>';
            echo '</div>';
        } elseif ( $valid ) {
            echo '<p class="description">';
            echo esc_html__( 'Your SmartBot account is linked. Manage it at ', 'smartbot-ai-chatbot' );
            printf(
                '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
                esc_url( 'https://smartbot.studiomeyer.io/dashboard' ),
                esc_html__( 'smartbot.studiomeyer.io', 'smartbot-ai-chatbot' )
            );
            echo '</p>';
        } else {
            echo '<p class="description">';
            echo esc_html__( 'This Tenant ID could not be verified. Double-check it in your ', 'smartbot-ai-chatbot' );
            printf(
                '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
                esc_url( 'https://smartbot.studiomeyer.io/dashboard' ),
                esc_html__( 'SmartBot dashboard', 'smartbot-ai-chatbot' )
            );
            echo '</p>';
        }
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
            'all'            => __( 'All pages (global)', 'smartbot-ai-chatbot' ),
            'pages_only'     => __( 'All pages except excluded (use list below)', 'smartbot-ai-chatbot' ),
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
        echo '<p class="description">' . esc_html__( 'Comma-separated page/post IDs where the chatbot should NOT appear. Applies to "All pages" and "All pages except excluded" modes.', 'smartbot-ai-chatbot' ) . '</p>';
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

        $settings = self::get_settings();
        $connected = ! empty( $settings['tenant_id'] ) && $this->validate_tenant( $settings['tenant_id'] );

        ?>
        <div class="wrap">
            <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

            <div class="smbot-status-banner <?php echo esc_attr( $connected ? 'smbot-connected' : 'smbot-disconnected' ); ?>">
                <?php if ( $connected ) : ?>
                    <span class="dashicons dashicons-yes-alt"></span>
                    <?php esc_html_e( 'SmartBot is connected and active.', 'smartbot-ai-chatbot' ); ?>
                <?php elseif ( ! empty( $settings['tenant_id'] ) ) : ?>
                    <span class="dashicons dashicons-warning"></span>
                    <?php esc_html_e( 'Tenant ID is set but could not be verified. Check your connection.', 'smartbot-ai-chatbot' ); ?>
                <?php else : ?>
                    <span class="dashicons dashicons-info-outline"></span>
                    <?php esc_html_e( 'Enter your Tenant ID to connect SmartBot.', 'smartbot-ai-chatbot' ); ?>
                <?php endif; ?>
            </div>

            <?php if ( $connected ) : ?>
            <div class="smbot-embed-preview">
                <h3><?php esc_html_e( 'Embed Code (for reference)', 'smartbot-ai-chatbot' ); ?></h3>
                <?php
                // Die Sprache gehoert mit in die angezeigte URL — sonst zeigt
                // die Referenz einen Einbettungscode, der sich anders verhaelt
                // als das, was das Plugin tatsaechlich ausliefert.
                $preview_url = SMBOT_API_BASE . '/api/smartbot/widget/' . $settings['tenant_id'] . '.js';
                if ( ! empty( $settings['language'] ) ) {
                    $preview_url = add_query_arg( 'lang', $settings['language'], $preview_url );
                }
                ?>
                <code>&lt;script src="<?php echo esc_url( $preview_url ); ?>"&gt;&lt;/script&gt;</code>
                <p class="description"><?php esc_html_e( 'This plugin handles embedding automatically — no manual code needed.', 'smartbot-ai-chatbot' ); ?></p>
            </div>
            <?php endif; ?>

            <form method="post" action="options.php">
                <?php
                settings_fields( 'smbot_settings_group' );
                do_settings_sections( 'smartbot-settings' );
                submit_button();
                ?>
            </form>

            <div class="smbot-info-box">
                <h3><?php esc_html_e( 'What is SmartBot?', 'smartbot-ai-chatbot' ); ?></h3>
                <p><?php esc_html_e( 'SmartBot is an AI-powered chatbot that learns from your website content and answers visitor questions 24/7. Features include:', 'smartbot-ai-chatbot' ); ?></p>
                <ul>
                    <li><?php esc_html_e( 'AI-powered responses based on your site content', 'smartbot-ai-chatbot' ); ?></li>
                    <li><?php esc_html_e( 'Visitor memory across sessions', 'smartbot-ai-chatbot' ); ?></li>
                    <li><?php esc_html_e( 'Support ticket escalation', 'smartbot-ai-chatbot' ); ?></li>
                    <li><?php esc_html_e( 'GDPR-compliant, no cookies required', 'smartbot-ai-chatbot' ); ?></li>
                    <li><?php esc_html_e( 'Custom branding and colors', 'smartbot-ai-chatbot' ); ?></li>
                    <li><?php esc_html_e( 'Multi-language support (DE, EN, ES)', 'smartbot-ai-chatbot' ); ?></li>
                </ul>
                <p>
                    <a href="<?php echo esc_url( 'https://studiomeyer.io/store/smartbot-ai' ); ?>" target="_blank" rel="noopener noreferrer" class="button">
                        <?php esc_html_e( 'Learn More', 'smartbot-ai-chatbot' ); ?>
                    </a>
                </p>
            </div>

            <?php if ( ! defined( 'SMBOTPRO_VERSION' ) ) : ?>
            <div class="smbot-info-box" style="border-left: 4px solid #c8a97e;">
                <h3><?php echo esc_html( '⚡ ' . __( 'SmartBot Pro', 'smartbot-ai-chatbot' ) ); ?></h3>
                <p><?php esc_html_e( 'Unlock powerful features to get more from your chatbot:', 'smartbot-ai-chatbot' ); ?></p>
                <ul>
                    <li><strong><?php esc_html_e( 'Analytics Dashboard', 'smartbot-ai-chatbot' ); ?></strong> — <?php esc_html_e( 'Track conversations, messages, and visitor engagement', 'smartbot-ai-chatbot' ); ?></li>
                    <li><strong><?php esc_html_e( 'Custom Branding', 'smartbot-ai-chatbot' ); ?></strong> — <?php esc_html_e( 'Match your brand colors, position, and bot name', 'smartbot-ai-chatbot' ); ?></li>
                    <li><strong><?php esc_html_e( 'CSV Export', 'smartbot-ai-chatbot' ); ?></strong> — <?php esc_html_e( 'Download conversation data for analysis', 'smartbot-ai-chatbot' ); ?></li>
                    <li><strong><?php esc_html_e( 'Priority Support', 'smartbot-ai-chatbot' ); ?></strong> — <?php esc_html_e( 'Direct support from our team', 'smartbot-ai-chatbot' ); ?></li>
                </ul>
                <p>
                    <a href="<?php echo esc_url( 'https://studiomeyer.io/store/smartbot-wp-pro' ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary" style="background: #c8a97e; border-color: #b8996e;">
                        <?php
                        /* translators: price for Pro upgrade */
                        esc_html_e( 'Upgrade to Pro — €39/year', 'smartbot-ai-chatbot' );
                        ?>
                    </a>
                </p>
            </div>
            <?php endif; ?>

            <?php if ( ! empty( $settings['tenant_id'] ) ) : ?>
            <div class="smbot-info-box">
                <h3><?php esc_html_e( 'Shortcode Usage', 'smartbot-ai-chatbot' ); ?></h3>
                <p><?php esc_html_e( 'You can also embed the chatbot on specific pages using:', 'smartbot-ai-chatbot' ); ?></p>
                <code>[smartbot]</code>
                <p class="description"><?php esc_html_e( 'Set "Show on" to "Only via shortcode" to disable automatic embedding and control placement manually.', 'smartbot-ai-chatbot' ); ?></p>
            </div>
            <?php endif; ?>
        </div>
        <?php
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

        // Check excluded pages
        if ( in_array( $settings['display_mode'], [ 'all', 'pages_only' ], true ) && ! empty( $settings['exclude_pages'] ) ) {
            $excluded = array_map( 'intval', array_filter( explode( ',', $settings['exclude_pages'] ) ) );
            if ( in_array( get_the_ID(), $excluded, true ) ) {
                return;
            }
        }

        $this->output_script_tag( $settings['tenant_id'] );
    }

    /**
     * Shortcode handler — allows embedding on specific pages.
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
        // Sanitize tenant ID (CUID format)
        $tenant_id = preg_replace( '/[^a-z0-9]/', '', strtolower( $tenant_id ) );
        if ( empty( $tenant_id ) ) {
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

    // ─── Tenant Validation ──────────────────────────────────

    /**
     * Validate that a tenant ID exists and is active.
     */
    private function validate_tenant( string $tenant_id ): bool {
        // Basic format check (CUID)
        if ( ! preg_match( '/^[a-z0-9]{20,30}$/', $tenant_id ) ) {
            return false;
        }

        // Check transient cache
        $cache_key = 'smbot_tenant_valid_' . $tenant_id;
        $cached    = get_transient( $cache_key );
        if ( false !== $cached ) {
            return (bool) $cached;
        }

        // Verify against SmartBot API
        $response = wp_remote_get( SMBOT_API_BASE . '/api/smartbot/widget/' . $tenant_id . '.js', [
            'timeout' => 5,
            'headers' => [ 'Accept' => 'application/javascript' ],
        ] );

        $valid = ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response );

        // Cache for 1 hour
        set_transient( $cache_key, $valid ? 1 : 0, HOUR_IN_SECONDS );

        return $valid;
    }
}

// Setup wizard + review notice.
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
