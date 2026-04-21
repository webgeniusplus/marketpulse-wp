<?php
namespace BizGrowHub;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Centralized configuration constants.
 * All string keys in one place — no magic strings scattered in the codebase.
 */
final class Config {

    const VERSION = '1.1.0';
    const API_BASE = 'https://bizgrowhub.shop/api';
    const CRON_HEARTBEAT = 'BIZGROWHUB_heartbeat';
    const CAPABILITY = 'manage_options';

    /* ── WordPress Option Keys ─────────────────────────────── */
    const OPT_LICENSE_KEY      = 'BIZGROWHUB_license_key';
    const OPT_LICENSE_STATUS   = 'BIZGROWHUB_license_status';
    const OPT_LAST_HEARTBEAT   = 'BIZGROWHUB_last_heartbeat';
    const OPT_ACTIVATION_DATA  = 'BIZGROWHUB_activation_data';
    const OPT_INSTALLATION_ID  = 'BIZGROWHUB_installation_id';
    const OPT_PROJECT_ID       = 'BIZGROWHUB_project_id';
    const OPT_PROJECT_NAME     = 'BIZGROWHUB_project_name';
    const OPT_ACTIVATION_ID    = 'BIZGROWHUB_activation_id';
    const OPT_FEATURES         = 'BIZGROWHUB_features';
    const OPT_REMOTE_CONFIG    = 'BIZGROWHUB_remote_config';
    const OPT_INSTALLED_ADDONS = 'BIZGROWHUB_installed_addons';

    /* ── Feature Flags ─────────────────────────────────────── */
    const OPT_FEAT_EVENTS   = 'BIZGROWHUB_feature_event_tracking';
    const OPT_FEAT_ACTIVITY = 'BIZGROWHUB_feature_activity_logs';
    const OPT_FEAT_HEALTH   = 'BIZGROWHUB_feature_site_health';
    const OPT_FEAT_WC_GUARD = 'BIZGROWHUB_feature_wc_guard';
    const OPT_FEAT_IMAGE_OPT = 'BIZGROWHUB_feature_image_opt';
    const OPT_FEAT_REMOTE   = 'BIZGROWHUB_feature_remote_actions';

    /* ── GA4 ───────────────────────────────────────────────── */
    const OPT_GA4_MEASUREMENT_ID = 'BIZGROWHUB_ga4_measurement_id';
    const OPT_GA4_PROPERTY_ID    = 'BIZGROWHUB_ga4_property_id';

    /* ── API Endpoints ─────────────────────────────────────── */
    const EP_LICENSE_ACTIVATE       = '/license/activate';
    const EP_LICENSE_DEACTIVATE     = '/license/deactivate';
    const EP_LICENSE_VALIDATE       = '/license/validate';
    const EP_LICENSE_HEARTBEAT      = '/license/heartbeat';
    const EP_EVENTS_INGEST          = '/events/ingest';
    const EP_ACTIVITY_LOGS          = '/activity-logs/ingest';
    const EP_SITE_HEALTH            = '/site-health/sync';
    const EP_REMOTE_ACTIONS_PULL    = '/remote-actions/pull';
    const EP_REMOTE_ACTIONS_REPORT  = '/remote-actions/report';
    const EP_WOO_GUARD_REPORT       = '/woo-guard/report';
    const EP_ORDERS_WEBHOOK         = '/orders/webhook';
    const EP_SEO_SECURITY           = '/seo-security/sync';
    const EP_INCOMPLETE_CHECKOUT    = '/incomplete-checkout/webhook';
}
