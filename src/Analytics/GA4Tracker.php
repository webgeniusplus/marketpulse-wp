<?php
namespace BizGrowHub\Analytics;

if ( ! defined( 'ABSPATH' ) ) exit;

use BizGrowHub\Config;
use BizGrowHub\Contracts\Hookable;

/**
 * GA4 Tracker — Injects Google Analytics 4 gtag.js on the frontend.
 */
class GA4Tracker implements Hookable {

    private string $measurementId;

    public function registerHooks(): void {
        if ( is_admin() ) return;

        $this->measurementId = get_option( Config::OPT_GA4_MEASUREMENT_ID, '' );
        if ( empty( $this->measurementId ) ) return;

        if ( ! preg_match( '/^G-[A-Z0-9]+$/i', $this->measurementId ) ) {
            return;
        }

        add_action( 'wp_head', [ $this, 'injectGtag' ], 1 );
    }

    public function injectGtag(): void {
        $id = esc_attr( $this->measurementId );
        ?>
<!-- BizGrowHub GA4 -->
<script async src="https://www.googletagmanager.com/gtag/js?id=<?php echo $id; ?>"></script>
<script>
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('js', new Date());
gtag('config', '<?php echo $id; ?>');
</script>
<!-- /BizGrowHub GA4 -->
        <?php
    }
}
