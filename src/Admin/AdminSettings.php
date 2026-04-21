<?php
namespace BizGrowHub\Admin;

if ( ! defined( 'ABSPATH' ) ) exit;

use BizGrowHub\Config;
use BizGrowHub\Options;
use BizGrowHub\Contracts\Hookable;
use BizGrowHub\Core\LicenseManager;

/**
 * WordPress admin menu, settings page, REST routes, and AJAX handlers.
 */
class AdminSettings implements Hookable {

    /** @var LicenseManager */
    private $licenseManager;

    /** @var Options */
    private $options;

    public function __construct( LicenseManager $licenseManager, Options $options ) {
        $this->licenseManager = $licenseManager;
        $this->options        = $options;
    }

    public function registerHooks(): void {
        add_action( 'admin_menu', [ $this, 'addAdminMenu' ] );
        add_action( 'admin_post_BIZGROWHUB_settings', [ $this, 'handleForm' ] );
        add_action( 'rest_api_init', [ $this, 'registerRestRoutes' ] );
        add_action( 'wp_ajax_BIZGROWHUB_validate_license',   [ $this, 'ajaxValidateLicense' ] );
        add_action( 'wp_ajax_BIZGROWHUB_activate_license',   [ $this, 'ajaxActivateLicense' ] );
        add_action( 'wp_ajax_BIZGROWHUB_deactivate_license', [ $this, 'ajaxDeactivateLicense' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueueScripts' ] );
    }

    public function addAdminMenu(): void {
        add_menu_page(
            'BizGrowHub', 'BizGrowHub',
            Config::CAPABILITY, 'bizgrowhub',
            [ $this, 'settingsPage' ],
            'dashicons-store', 30
        );
    }

    public function settingsPage(): void {
        if ( ! current_user_can( Config::CAPABILITY ) ) {
            wp_die( 'You do not have sufficient permissions to access this page.' );
        }

        $licenseKey    = $this->options->getLicenseKey();
        $status        = $this->licenseManager->getStatus();
        $lastHeartbeat = $this->licenseManager->getLastHeartbeat();
        $isActive      = ( $status === 'active' );

        if ( isset( $_GET['saved'] ) )       echo '<div class="notice notice-success is-dismissible"><p>Features saved.</p></div>';
        if ( isset( $_GET['activated'] ) )   echo '<div class="notice notice-success is-dismissible"><p>License activated successfully.</p></div>';
        if ( isset( $_GET['deactivated'] ) ) echo '<div class="notice notice-success is-dismissible"><p>License deactivated successfully.</p></div>';
        if ( isset( $_GET['error'] ) )       echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['error'] ) ) ) . '</p></div>';
        ?>
        <div class="wrap mp-wrap">
            <div class="mp-banner">
                <div>
                    <div class="mp-banner-title">&#x1F4CA; BizGrowHub</div>
                    <div class="mp-banner-sub">WooCommerce Intelligence Dashboard</div>
                </div>
                <a href="https://bizgrowhub.shop/dashboard" target="_blank">Open Dashboard &rarr;</a>
            </div>

            <?php if ( $isActive ) : ?>
            <div class="mp-tabs">
                <button class="mp-tab active" data-tab="connection">🌐 Connection</button>
            </div>
            <?php else : ?>
            <div class="mp-card">
                <div class="mp-card-header">🔑 Activate Your Site</div>
                <p style="font-size:13px;color:var(--mp-text-muted);margin:0 0 16px 0;">
                    Enter your license key to connect this WordPress site to your BizGrowHub dashboard.<br>
                    Generate from <a href="https://bizgrowhub.shop/settings" target="_blank" style="color:var(--mp-accent);">bizgrowhub.shop &rarr; Settings &rarr; Integrations &rarr; License Keys</a>.
                </p>
                <div style="margin-bottom:16px;">
                    <a href="https://bizgrowhub.shop/settings" target="_blank" class="mp-btn mp-btn-secondary" style="display:inline-flex;align-items:center;gap:6px;font-size:12px;">
                        &#x1F4CA; Open Dashboard to get your key &rarr;
                    </a>
                </div>
                <div class="mp-key-group">
                    <input type="text" id="license_key" name="license_key" class="mp-key-input"
                           placeholder="mk_live_xxxx-xxxx-xxxx-xxxx"
                           value="<?php echo esc_attr( $licenseKey ); ?>" />
                    <button type="button" id="check-license-btn" class="mp-btn mp-btn-secondary">Check</button>
                </div>
                <div id="license-status-message" class="mp-alert" style="display:none;"></div>
                <div style="margin-top:16px;">
                    <button type="button" id="activate-license-btn" class="mp-btn mp-btn-primary">Activate License</button>
                </div>
            </div>
            <?php endif; ?>

            <?php if ( $isActive ) : ?>
            <div id="tab-connection" class="mp-tab-content active">
                <div class="mp-card">
                    <div class="mp-card-header">&#x1f310; Site Information</div>
                    <div class="mp-info-grid">
                        <span class="mp-info-label">Site URL</span>
                        <span class="mp-info-value"><code><?php echo esc_html( get_site_url() ); ?></code></span>
                        <span class="mp-info-label">Plugin Version</span>
                        <span class="mp-info-value"><code><?php echo esc_html( Config::VERSION ); ?></code></span>
                        <span class="mp-info-label">WordPress</span>
                        <span class="mp-info-value"><code><?php echo esc_html( get_bloginfo( 'version' ) ); ?></code></span>
                        <span class="mp-info-label">PHP</span>
                        <span class="mp-info-value"><code><?php echo esc_html( phpversion() ); ?></code></span>
                        <span class="mp-info-label">Connection</span>
                        <span class="mp-info-value"><span class="mp-dot mp-dot-green"></span> Connected</span>
                    </div>
                </div>

                <div class="mp-card">
                    <div class="mp-card-header">&#x1f517; Activation Details</div>
                    <div class="mp-info-grid">
                        <?php
                        $projectName  = $this->options->get( Config::OPT_PROJECT_NAME, '' );
                        $projectId    = $this->options->get( Config::OPT_PROJECT_ID, '' );
                        $activationId = $this->options->get( Config::OPT_ACTIVATION_ID, '' );
                        ?>
                        <?php if ( $projectName ) : ?><span class="mp-info-label">Site Name</span><span class="mp-info-value"><code><?php echo esc_html( $projectName ); ?></code></span><?php endif; ?>
                        <?php if ( $projectId ) : ?><span class="mp-info-label">Project ID</span><span class="mp-info-value"><code><?php echo esc_html( $projectId ); ?></code></span><?php endif; ?>
                        <?php if ( $activationId ) : ?><span class="mp-info-label">Activation ID</span><span class="mp-info-value"><code><?php echo esc_html( $activationId ); ?></code></span><?php endif; ?>
                    </div>
                </div>

                <div class="mp-card">
                    <div class="mp-card-header">🔑 License</div>
                    <div class="mp-info-grid">
                        <span class="mp-info-label">License Key</span>
                        <span class="mp-info-value"><code><?php echo esc_html( substr( $licenseKey, 0, 12 ) . '••••••••' ); ?></code></span>
                        <span class="mp-info-label">Last Heartbeat</span>
                        <span class="mp-info-value">
                            <?php if ( $lastHeartbeat ) : ?>
                                <?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $lastHeartbeat ) ); ?>
                            <?php else : ?>Never<?php endif; ?>
                        </span>
                        <span class="mp-info-label"></span>
                        <span class="mp-info-value">
                            <button type="button" id="deactivate-license-btn" class="mp-btn mp-btn-danger">Deactivate License</button>
                        </span>
                    </div>
                </div>

            </div>
            <?php endif; ?>

            <div class="mp-support-card">
                <div class="mp-support-icon"><svg viewBox="0 0 24 24" fill="#25D366" width="22" height="22"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg></div>
                <div class="mp-support-text"><span class="mp-support-title">সাপোর্ট দরকার?</span><span class="mp-support-sub">কোনো সমস্যা হলে WhatsApp-এ নক করুন</span></div>
                <a href="https://wa.me/8801743632972" target="_blank" class="mp-btn mp-btn-wa">+880 1743-632972</a>
            </div>
        </div>
        <?php
    }

    /* ── REST routes ──────────────────────────────────────── */

    public function registerRestRoutes(): void {
        $ns = 'bizgrowhub/v1';

        register_rest_route( $ns, '/settings/features', [
            [ 'methods' => 'GET',  'callback' => [ $this, 'restGetFeatures' ], 'permission_callback' => [ $this, 'checkAuth' ] ],
            [ 'methods' => 'POST', 'callback' => [ $this, 'restSaveFeatures' ], 'permission_callback' => [ $this, 'checkAuth' ] ],
        ] );
        register_rest_route( $ns, '/settings/ga4', [
            [ 'methods' => 'GET',  'callback' => [ $this, 'restGetGa4' ], 'permission_callback' => [ $this, 'checkAuth' ] ],
            [ 'methods' => 'POST', 'callback' => [ $this, 'restSaveGa4' ], 'permission_callback' => [ $this, 'checkAuth' ] ],
        ] );
    }

    public function checkAuth( $request ) {
        if ( current_user_can( 'manage_options' ) ) return true;

        $storedKey = $this->options->getLicenseKey();

        $licenseKey = $request->get_header( 'X-License-Key' );
        if ( ! $licenseKey ) {
            $params     = $request->get_json_params();
            $licenseKey = $params['license_key'] ?? null;
        }
        if ( $licenseKey && ! empty( $storedKey ) && $licenseKey === $storedKey && $this->options->getLicenseStatus() === 'active' ) {
            return true;
        }

        $keyHash = $request->get_header( 'X-Dashboard-Key-Hash' );
        if ( ! $keyHash ) {
            $params  = $request->get_json_params();
            $keyHash = $params['key_hash'] ?? null;
        }
        if ( $keyHash && ! empty( $storedKey ) && hash_equals( hash( 'sha256', $storedKey ), $keyHash ) ) {
            return true;
        }

        return new \WP_Error( 'unauthorized', 'Invalid license key or insufficient permissions', [ 'status' => 403 ] );
    }

    public function restGetFeatures(): \WP_REST_Response {
        return new \WP_REST_Response( [ 'success' => true, 'data' => [
            'event_tracking' => $this->options->isFeatureEnabled( Config::OPT_FEAT_EVENTS ),
            'activity_logs'  => $this->options->isFeatureEnabled( Config::OPT_FEAT_ACTIVITY ),
            'site_health'    => $this->options->isFeatureEnabled( Config::OPT_FEAT_HEALTH ),
            'wc_guard'       => $this->options->isFeatureEnabled( Config::OPT_FEAT_WC_GUARD ),
            'image_opt'      => $this->options->isFeatureEnabled( Config::OPT_FEAT_IMAGE_OPT ),
            'remote_actions' => $this->options->isFeatureEnabled( Config::OPT_FEAT_REMOTE ),
        ] ] );
    }

    public function restSaveFeatures( $request ): \WP_REST_Response {
        $params   = $request->get_json_params();
        $features = $params['features'] ?? $params;

        $map = [
            'event_tracking' => Config::OPT_FEAT_EVENTS,
            'activity_logs'  => Config::OPT_FEAT_ACTIVITY,
            'site_health'    => Config::OPT_FEAT_HEALTH,
            'wc_guard'       => Config::OPT_FEAT_WC_GUARD,
            'image_opt'      => Config::OPT_FEAT_IMAGE_OPT,
            'remote_actions' => Config::OPT_FEAT_REMOTE,
        ];

        foreach ( $map as $key => $option ) {
            if ( isset( $features[ $key ] ) ) {
                $this->options->set( $option, $features[ $key ] ? '1' : '0' );
            }
        }

        error_log( 'bizgrowhub: Feature toggles updated via REST API: ' . print_r( $features, true ) );
        return $this->restGetFeatures();
    }

    public function restGetGa4(): \WP_REST_Response {
        return new \WP_REST_Response( [ 'success' => true, 'data' => [
            'measurement_id' => $this->options->get( Config::OPT_GA4_MEASUREMENT_ID, '' ),
            'property_id'    => $this->options->get( Config::OPT_GA4_PROPERTY_ID, '' ),
        ] ] );
    }

    public function restSaveGa4( $request ): \WP_REST_Response {
        $params = $request->get_json_params();
        if ( isset( $params['measurement_id'] ) ) $this->options->set( Config::OPT_GA4_MEASUREMENT_ID, sanitize_text_field( $params['measurement_id'] ) );
        if ( isset( $params['property_id'] ) )    $this->options->set( Config::OPT_GA4_PROPERTY_ID, sanitize_text_field( $params['property_id'] ) );
        error_log( 'bizgrowhub: GA4 settings updated via REST API' );
        return $this->restGetGa4();
    }

    /* ── Form handler ─────────────────────────────────────── */

    public function handleForm(): void {
        if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['_wpnonce'] ), 'BIZGROWHUB_settings' ) ) {
            wp_die( __( 'Security check failed.', 'bizgrowhub' ) );
        }
        if ( ! current_user_can( Config::CAPABILITY ) ) wp_die( __( 'Permission denied.', 'bizgrowhub' ) );

        if ( isset( $_POST['activate'] ) )   $this->doActivate();
        elseif ( isset( $_POST['deactivate'] ) ) $this->doDeactivate();
    }

    private function doActivate(): void {
        $key = isset( $_POST['license_key'] ) ? sanitize_text_field( wp_unslash( $_POST['license_key'] ) ) : '';
        if ( empty( $key ) ) {
            wp_redirect( add_query_arg( 'error', 'empty_key', admin_url( 'admin.php?page=bizgrowhub' ) ) );
            exit;
        }
        $result = $this->licenseManager->activate( $key );
        if ( is_wp_error( $result ) ) {
            wp_redirect( add_query_arg( 'error', urlencode( $result->get_error_message() ), admin_url( 'admin.php?page=bizgrowhub' ) ) );
        } else {
            wp_redirect( admin_url( 'admin.php?page=bizgrowhub&activated=1' ) );
        }
        exit;
    }

    private function doDeactivate(): void {
        $result = $this->licenseManager->deactivate();
        if ( is_wp_error( $result ) ) {
            wp_redirect( add_query_arg( 'error', urlencode( $result->get_error_message() ), admin_url( 'admin.php?page=bizgrowhub' ) ) );
        } else {
            wp_redirect( admin_url( 'admin.php?page=bizgrowhub&deactivated=1' ) );
        }
        exit;
    }

    /* ── AJAX handlers ────────────────────────────────────── */

    public function ajaxValidateLicense(): void {
        check_ajax_referer( 'BIZGROWHUB_ajax', 'nonce' );
        if ( ! current_user_can( Config::CAPABILITY ) ) wp_send_json_error( [ 'message' => 'Permission denied.' ] );

        $key = isset( $_POST['license_key'] ) ? sanitize_text_field( wp_unslash( $_POST['license_key'] ) ) : '';
        if ( empty( $key ) ) wp_send_json_error( [ 'message' => 'License key is required.' ] );

        $result = $this->licenseManager->validate( $key );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( [ 'message' => $result->get_error_message() ] );
        }

        // Block if the server explicitly rejected (e.g., 'Domain not authorized').
        if ( ! empty( $result['error'] ) ) {
            wp_send_json_error( [ 'message' => $result['error'] ] );
        }

        // If the server provides the registered domain, verify it matches this site.
        $currentDomain    = $this->licenseManager->getDomain();
        $registeredDomain = $result['registered_domain'] ?? null;
        if ( $registeredDomain && strtolower( $registeredDomain ) !== $currentDomain ) {
            wp_send_json_error( [
                'message' => sprintf(
                    'This license key is registered for "%s", not "%s".',
                    esc_html( $registeredDomain ),
                    esc_html( $currentDomain )
                ),
            ] );
        }

        wp_send_json_success( [ 'message' => 'License is valid for this domain.', 'data' => $result ] );
    }

    public function ajaxActivateLicense(): void {
        check_ajax_referer( 'BIZGROWHUB_ajax', 'nonce' );
        if ( ! current_user_can( Config::CAPABILITY ) ) wp_send_json_error( [ 'message' => 'Permission denied.' ] );

        $key = isset( $_POST['license_key'] ) ? sanitize_text_field( wp_unslash( $_POST['license_key'] ) ) : '';
        if ( empty( $key ) ) wp_send_json_error( [ 'message' => 'License key is required.' ] );

        // Step 1: Validate key + domain with the server before activating.
        $validated = $this->licenseManager->validate( $key );
        if ( is_wp_error( $validated ) ) {
            wp_send_json_error( [ 'message' => $validated->get_error_message() ] );
            return;
        }

        // Step 2a: Block if the server explicitly rejected (e.g., 'Domain not authorized').
        if ( ! empty( $validated['error'] ) ) {
            wp_send_json_error( [ 'message' => $validated['error'] ] );
            return;
        }

        // Step 2b: If the server provides the registered domain, verify it matches this site.
        $currentDomain    = $this->licenseManager->getDomain();
        $registeredDomain = $validated['registered_domain'] ?? null;
        if ( $registeredDomain && strtolower( $registeredDomain ) !== $currentDomain ) {
            wp_send_json_error( [
                'message' => sprintf(
                    'This license key is registered for "%s". It cannot be activated on "%s".',
                    esc_html( $registeredDomain ),
                    esc_html( $currentDomain )
                ),
            ] );
            return;
        }

        // Step 3: Proceed with activation.
        $result = $this->licenseManager->activate( $key );
        if ( is_wp_error( $result ) ) {
            $msg  = $result->get_error_message();
            $body = $result->get_error_data( 'body' );
            if ( $body ) $msg .= ' | response body: ' . $body;
            wp_send_json_error( [ 'message' => $msg ] );
        }
        wp_send_json_success( [ 'message' => 'License activated successfully.', 'data' => $result ] );
    }

    public function ajaxDeactivateLicense(): void {
        check_ajax_referer( 'BIZGROWHUB_ajax', 'nonce' );
        if ( ! current_user_can( Config::CAPABILITY ) ) wp_send_json_error( [ 'message' => 'Permission denied.' ] );

        $key    = $this->options->getLicenseKey();
        $domain = wp_parse_url( get_site_url(), PHP_URL_HOST );
        error_log( '[BizGrowHub] Deactivate called. Key: ' . substr( $key, 0, 12 ) . '... Domain: ' . $domain );

        $result = $this->licenseManager->deactivate();
        error_log( '[BizGrowHub] Deactivate result: ' . ( is_wp_error( $result ) ? 'WP_Error: ' . $result->get_error_message() : wp_json_encode( $result ) ) );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( [ 'message' => $result->get_error_message() ] );
        }
        wp_send_json_success( [ 'message' => 'License deactivated successfully.', 'data' => $result ] );
    }

    /* ── Asset enqueue ────────────────────────────────────── */

    public function enqueueScripts( string $hook ): void {
        if ( 'toplevel_page_bizgrowhub' !== $hook ) return;

        wp_enqueue_style( 'BizGrowHub-admin', BIZGROWHUB_PLUGIN_URL . 'assets/css/admin.css', [], Config::VERSION );
        wp_enqueue_script( 'bizgrowhub-admin', BIZGROWHUB_PLUGIN_URL . 'assets/js/admin.js', [ 'jquery' ], Config::VERSION, true );
        wp_localize_script( 'bizgrowhub-admin', 'BizGrowHubAjax', [
            'ajax_url'       => admin_url( 'admin-ajax.php' ),
            'nonce'          => wp_create_nonce( 'BIZGROWHUB_ajax' ),
            'site_url'       => get_site_url(),
            'domain'         => wp_parse_url( get_site_url(), PHP_URL_HOST ),
            'plugin_version' => Config::VERSION,
            'wp_version'     => get_bloginfo( 'version' ),
            'php_version'    => phpversion(),
            'strings'        => [
                'checking'     => __( 'Checking...', 'bizgrowhub' ),
                'activating'   => __( 'Activating...', 'bizgrowhub' ),
                'deactivating' => __( 'Deactivating...', 'bizgrowhub' ),
                'activate'     => __( 'Activate License', 'bizgrowhub' ),
                'deactivate'   => __( 'Deactivate License', 'bizgrowhub' ),
                'check'        => __( 'Check License', 'bizgrowhub' ),
            ],
        ] );
    }
}
