<?php
/**
 * Settings screen.
 *
 * @var \IranCheck\Plugin             $plugin
 * @var \IranCheck\Settings           $settings
 * @package IranCheck
 */

use IranCheck\Admin\Admin;
use IranCheck\Admin\Icons;
use IranCheck\Helpers\Format;
use IranCheck\Helpers\Verdicts;

defined( 'ABSPATH' ) || exit;

$irancheck_s      = $settings->all();
$irancheck_notice = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$irancheck_nodes  = $plugin->nodes();
$irancheck_all    = $irancheck_nodes->all();
$irancheck_countries = $irancheck_nodes->world_countries();
$irancheck_updated   = (int) get_option( 'irancheck_nodes_updated', 0 );
$irancheck_enabled   = $plugin->notifier()->enabled_keys();
$irancheck_cron_url  = site_url( 'wp-cron.php?doing_wp_cron' );
$irancheck_v = static fn( string $path ): string => (string) $settings->get( $path, '' );
$irancheck_notices = array(
	'saved' => __( 'Settings saved.', 'irancheck' ),
	'reset' => __( 'Settings were reset to their defaults.', 'irancheck' ),
	'cache' => __( 'Cache cleared.', 'irancheck' ),
	'key'   => __( 'A new REST API key was generated.', 'irancheck' ),
	'imported' => __( 'Settings imported.', 'irancheck' ),
	'import_failed' => __( 'The file could not be imported.', 'irancheck' ),
);
?>
<div class="wrap irc-wrap">

	<div class="irc-page-head">
		<div>
			<h1 class="irc-title"><?php esc_html_e( 'IranCheck settings', 'irancheck' ); ?></h1>
			<p class="irc-sub">
				<?php
				/* translators: %s: version */
				printf( esc_html__( 'Version %s', 'irancheck' ), esc_html( Format::digits( IRANCHECK_VERSION ) ) );
				?>
			</p>
		</div>
		<div class="irc-actions">
			<a class="irc-btn" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=irancheck_reset_settings' ), 'irancheck_reset_settings' ) ); ?>" data-confirm="<?php esc_attr_e( 'Reset all settings to their defaults?', 'irancheck' ); ?>"><?php esc_html_e( 'Reset to defaults', 'irancheck' ); ?></a>
			<button class="irc-btn irc-primary" type="submit" form="irc-settings-form"><?php echo wp_kses( Icons::svg( 'check' ), \IranCheck\Admin\Admin::kses() ); ?><?php esc_html_e( 'Save changes', 'irancheck' ); ?></button>
		</div>
	</div>

	<?php if ( $irancheck_notice && isset( $irancheck_notices[ $irancheck_notice ] ) ) : ?>
		<div class="notice <?php echo 'import_failed' === $irancheck_notice ? 'notice-error' : 'notice-success'; ?> is-dismissible irc-notice"><p><?php echo esc_html( $irancheck_notices[ $irancheck_notice ] ); ?></p></div>
	<?php endif; ?>

	<nav class="irc-card irc-tabs" aria-label="<?php esc_attr_e( 'Settings sections', 'irancheck' ); ?>">
		<a class="irc-tab irc-on" href="#general"><?php esc_html_e( 'General', 'irancheck' ); ?></a>
		<a class="irc-tab" href="#api"><?php esc_html_e( 'Service connection', 'irancheck' ); ?></a>
		<a class="irc-tab" href="#alerts"><?php esc_html_e( 'Alerts', 'irancheck' ); ?></a>
		<a class="irc-tab" href="#front"><?php esc_html_e( 'Show on site', 'irancheck' ); ?></a>
		<a class="irc-tab" href="#advanced"><?php esc_html_e( 'Advanced', 'irancheck' ); ?></a>
	</nav>

	<form id="irc-settings-form" class="irc-stack irc-gap" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="irancheck_save_settings">
		<?php wp_nonce_field( 'irancheck_save_settings' ); ?>

		<section class="irc-card irc-sec" id="general">
			<div class="irc-sec-h"><h2 class="irc-h3"><?php esc_html_e( 'General', 'irancheck' ); ?></h2><span class="irc-sub-t"><?php esc_html_e( 'Calendar, digits and check defaults', 'irancheck' ); ?></span></div>
			<div class="irc-sec-b">
				<div class="irc-grid-3">
					<div class="irc-field"><label class="irc-lbl" for="irc-cal"><?php esc_html_e( 'Calendar', 'irancheck' ); ?></label><select id="irc-cal" name="irancheck[general][calendar]" class="irc-input irc-select"><option value="auto" <?php selected( 'auto', $irancheck_v( 'general.calendar' ) ); ?>><?php esc_html_e( 'Follow site language', 'irancheck' ); ?></option><option value="jalali" <?php selected( 'jalali', $irancheck_v( 'general.calendar' ) ); ?>><?php esc_html_e( 'Solar Hijri (Jalali)', 'irancheck' ); ?></option><option value="gregorian" <?php selected( 'gregorian', $irancheck_v( 'general.calendar' ) ); ?>><?php esc_html_e( 'Gregorian', 'irancheck' ); ?></option></select></div>
					<div class="irc-field"><label class="irc-lbl" for="irc-digits"><?php esc_html_e( 'Digits', 'irancheck' ); ?></label><select id="irc-digits" name="irancheck[general][digits]" class="irc-input irc-select"><option value="auto" <?php selected( 'auto', $irancheck_v( 'general.digits' ) ); ?>><?php esc_html_e( 'Follow site language', 'irancheck' ); ?></option><option value="fa" <?php selected( 'fa', $irancheck_v( 'general.digits' ) ); ?>><?php esc_html_e( 'Persian (۱۲۳)', 'irancheck' ); ?></option><option value="latin" <?php selected( 'latin', $irancheck_v( 'general.digits' ) ); ?>><?php esc_html_e( 'Latin (123)', 'irancheck' ); ?></option></select></div>
					<div class="irc-field"><label class="irc-lbl" for="irc-deftype"><?php esc_html_e( 'Default check type', 'irancheck' ); ?></label><select id="irc-deftype" name="irancheck[general][default_type]" class="irc-input irc-select"><?php foreach ( Verdicts::types() as $irancheck_k => $irancheck_l ) : ?><option value="<?php echo esc_attr( $irancheck_k ); ?>" <?php selected( $irancheck_k, $irancheck_v( 'general.default_type' ) ); ?>><?php echo esc_html( $irancheck_l ); ?></option><?php endforeach; ?></select></div>
				</div>
				<div class="irc-grid-3">
					<div class="irc-field"><label class="irc-lbl" for="irc-slow"><?php esc_html_e( '“Slow” threshold (milliseconds)', 'irancheck' ); ?></label><input id="irc-slow" name="irancheck[general][slow_threshold_ms]" class="irc-input irc-ltr" type="text" inputmode="numeric" value="<?php echo esc_attr( Format::digits( $irancheck_v( 'general.slow_threshold_ms' ) ) ); ?>"></div>
					<div class="irc-field"><label class="irc-lbl" for="irc-fails"><?php esc_html_e( 'Consecutive failures before an alert', 'irancheck' ); ?></label><input id="irc-fails" name="irancheck[general][failures_before_alert]" class="irc-input irc-ltr" type="text" inputmode="numeric" value="<?php echo esc_attr( Format::digits( $irancheck_v( 'general.failures_before_alert' ) ) ); ?>"></div>
				</div>
				<div class="irc-field">
					<span class="irc-lbl"><?php esc_html_e( 'Default foreign countries for “Compare Iran and the world”', 'irancheck' ); ?></span>
					<span class="irc-sub-t"><?php esc_html_e( 'All Iranian nodes are always included. One node per selected country is added (up to four).', 'irancheck' ); ?></span>
					<div class="irc-inline irc-wrap-row irc-gap">
						<?php $irancheck_sel = (array) $settings->get( 'general.world_countries', array() ); ?>
						<?php foreach ( $irancheck_countries as $irancheck_cc => $irancheck_name ) : ?>
							<label class="irc-sw"><input type="checkbox" name="irancheck[general][world_countries][]" value="<?php echo esc_attr( $irancheck_cc ); ?>" <?php checked( in_array( $irancheck_cc, $irancheck_sel, true ) ); ?>><?php echo esc_html( $irancheck_name ); ?></label>
						<?php endforeach; ?>
						<?php if ( ! $irancheck_countries ) : ?><span class="irc-sub-t"><?php esc_html_e( 'Node list unavailable.', 'irancheck' ); ?></span><?php endif; ?>
					</div>
				</div>
			</div>
		</section>

		<section class="irc-card irc-sec" id="api">
			<div class="irc-sec-h"><h2 class="irc-h3"><?php esc_html_e( 'Connection to check-host.net', 'irancheck' ); ?></h2><span class="irc-sub-t"><?php esc_html_e( 'The plugin uses the free public API of check-host.net; no key is required.', 'irancheck' ); ?></span></div>
			<div class="irc-sec-b">
				<div class="irc-status-box <?php echo $irancheck_all ? 'irc-status-ok' : 'irc-status-bad'; ?>" id="irc-conn-status">
					<?php echo wp_kses( Admin::dot( $irancheck_all ? 'ok' : 'bad' ), \IranCheck\Admin\Admin::kses() ); ?>
					<span class="irc-sm-text" id="irc-conn-text">
						<?php if ( $irancheck_all ) : ?>
							<strong><?php esc_html_e( 'Connected', 'irancheck' ); ?></strong> ·
							<?php
							/* translators: 1: node count, 2: time ago */
							printf( esc_html__( '%1$s nodes available · node list refreshed %2$s', 'irancheck' ), esc_html( Format::digits( (string) count( $irancheck_all ) ) ), esc_html( Format::ago( $irancheck_updated ) ) );
							?>
						<?php else : ?>
							<strong><?php esc_html_e( 'Not connected', 'irancheck' ); ?></strong> · <?php esc_html_e( 'The node list could not be fetched.', 'irancheck' ); ?>
						<?php endif; ?>
					</span>
					<button type="button" class="irc-btn irc-sm irc-push" id="irc-test-conn"><?php esc_html_e( 'Test connection', 'irancheck' ); ?></button>
				</div>
				<div class="irc-grid-3">
					<div class="irc-field"><label class="irc-lbl" for="irc-ep"><?php esc_html_e( 'Service address', 'irancheck' ); ?></label><input id="irc-ep" name="irancheck[api][endpoint]" class="irc-input irc-ltr irc-code" type="url" value="<?php echo esc_attr( $irancheck_v( 'api.endpoint' ) ); ?>"></div>
					<div class="irc-field"><label class="irc-lbl" for="irc-mirror"><?php esc_html_e( 'Alternative address (optional)', 'irancheck' ); ?></label><input id="irc-mirror" name="irancheck[api][mirror]" class="irc-input irc-ltr irc-code" type="url" value="<?php echo esc_attr( $irancheck_v( 'api.mirror' ) ); ?>" placeholder="<?php esc_attr_e( 'For servers that cannot reach the main address', 'irancheck' ); ?>"></div>
					<div class="irc-field"><label class="irc-lbl" for="irc-timeout"><?php esc_html_e( 'Request timeout (seconds)', 'irancheck' ); ?></label><input id="irc-timeout" name="irancheck[api][timeout]" class="irc-input irc-ltr" type="text" inputmode="numeric" value="<?php echo esc_attr( Format::digits( $irancheck_v( 'api.timeout' ) ) ); ?>"></div>
				</div>
				<div class="irc-grid-3">
					<div class="irc-field"><label class="irc-lbl" for="irc-cache"><?php esc_html_e( 'Cache identical checks (seconds)', 'irancheck' ); ?></label><input id="irc-cache" name="irancheck[api][cache_ttl]" class="irc-input irc-ltr" type="text" inputmode="numeric" value="<?php echo esc_attr( Format::digits( $irancheck_v( 'api.cache_ttl' ) ) ); ?>"></div>
					<div class="irc-field"><label class="irc-lbl" for="irc-quota"><?php esc_html_e( 'Checks per hour (whole site)', 'irancheck' ); ?></label><input id="irc-quota" name="irancheck[api][hourly_quota]" class="irc-input irc-ltr" type="text" inputmode="numeric" value="<?php echo esc_attr( Format::digits( $irancheck_v( 'api.hourly_quota' ) ) ); ?>"></div>
					<div class="irc-field"><label class="irc-lbl" for="irc-poll"><?php esc_html_e( 'Result polling interval (seconds)', 'irancheck' ); ?></label><input id="irc-poll" name="irancheck[api][poll_interval]" class="irc-input irc-ltr" type="text" inputmode="numeric" value="<?php echo esc_attr( Format::digits( $irancheck_v( 'api.poll_interval' ) ) ); ?>"></div>
				</div>
			</div>
		</section>

		<section class="irc-card irc-sec" id="alerts">
			<div class="irc-sec-h"><h2 class="irc-h3"><?php esc_html_e( 'Alerts', 'irancheck' ); ?></h2><span class="irc-sub-t"><?php esc_html_e( 'Get notified when a monitor changes state. Test each channel separately after saving.', 'irancheck' ); ?></span></div>
			<div class="irc-sec-b">
				<div class="irc-grid-2 irc-channels">

					<div class="irc-channel">
						<div class="irc-row-between"><strong class="irc-inline"><?php echo wp_kses( Icons::svg( 'telegram' ), \IranCheck\Admin\Admin::kses() ); ?><?php esc_html_e( 'Telegram', 'irancheck' ); ?></strong><?php echo wp_kses( Admin::chip( in_array( 'telegram', $irancheck_enabled, true ) ? 'ok' : 'mute', in_array( 'telegram', $irancheck_enabled, true ) ? __( 'Active', 'irancheck' ) : __( 'Off', 'irancheck' ) ), \IranCheck\Admin\Admin::kses() ); ?></div>
						<label class="irc-sw"><input type="checkbox" name="irancheck[alerts][telegram][enabled]" value="1" <?php checked( (bool) $settings->get( 'alerts.telegram.enabled' ) ); ?>><?php esc_html_e( 'Enable', 'irancheck' ); ?></label>
						<div class="irc-field"><label class="irc-lbl" for="irc-tg-token"><?php esc_html_e( 'Bot token', 'irancheck' ); ?></label><input id="irc-tg-token" name="irancheck[alerts][telegram][token]" class="irc-input irc-ltr irc-code" type="password" value="<?php echo esc_attr( Format::mask( $irancheck_v( 'alerts.telegram.token' ) ) ); ?>" autocomplete="new-password"></div>
						<div class="irc-field"><label class="irc-lbl" for="irc-tg-chat"><?php esc_html_e( 'Chat / channel ID', 'irancheck' ); ?></label><input id="irc-tg-chat" name="irancheck[alerts][telegram][chat_id]" class="irc-input irc-ltr irc-code" type="text" value="<?php echo esc_attr( $irancheck_v( 'alerts.telegram.chat_id' ) ); ?>" placeholder="-1001234567890"></div>
						<button type="button" class="irc-btn" data-test="telegram"><?php esc_html_e( 'Send test message', 'irancheck' ); ?></button>
					</div>

					<div class="irc-channel">
						<div class="irc-row-between"><strong class="irc-inline"><?php echo wp_kses( Icons::svg( 'bale' ), \IranCheck\Admin\Admin::kses() ); ?><?php esc_html_e( 'Bale', 'irancheck' ); ?></strong><?php echo wp_kses( Admin::chip( in_array( 'bale', $irancheck_enabled, true ) ? 'ok' : 'mute', in_array( 'bale', $irancheck_enabled, true ) ? __( 'Active', 'irancheck' ) : __( 'Off', 'irancheck' ) ), \IranCheck\Admin\Admin::kses() ); ?></div>
						<label class="irc-sw"><input type="checkbox" name="irancheck[alerts][bale][enabled]" value="1" <?php checked( (bool) $settings->get( 'alerts.bale.enabled' ) ); ?>><?php esc_html_e( 'Enable', 'irancheck' ); ?></label>
						<div class="irc-field"><label class="irc-lbl" for="irc-bale-token"><?php esc_html_e( 'Bot token', 'irancheck' ); ?></label><input id="irc-bale-token" name="irancheck[alerts][bale][token]" class="irc-input irc-ltr irc-code" type="password" value="<?php echo esc_attr( Format::mask( $irancheck_v( 'alerts.bale.token' ) ) ); ?>" autocomplete="new-password"></div>
						<div class="irc-field"><label class="irc-lbl" for="irc-bale-chat"><?php esc_html_e( 'Chat / channel ID', 'irancheck' ); ?></label><input id="irc-bale-chat" name="irancheck[alerts][bale][chat_id]" class="irc-input irc-ltr irc-code" type="text" value="<?php echo esc_attr( $irancheck_v( 'alerts.bale.chat_id' ) ); ?>"></div>
						<span class="irc-sub-t"><?php esc_html_e( 'Create a bot with @BotFather inside Bale and start a chat with it, then put the chat ID here.', 'irancheck' ); ?></span>
						<button type="button" class="irc-btn" data-test="bale"><?php esc_html_e( 'Send test message', 'irancheck' ); ?></button>
					</div>

					<div class="irc-channel">
						<div class="irc-row-between"><strong class="irc-inline"><?php echo wp_kses( Icons::svg( 'email' ), \IranCheck\Admin\Admin::kses() ); ?><?php esc_html_e( 'Email', 'irancheck' ); ?></strong><?php echo wp_kses( Admin::chip( in_array( 'email', $irancheck_enabled, true ) ? 'ok' : 'mute', in_array( 'email', $irancheck_enabled, true ) ? __( 'Active', 'irancheck' ) : __( 'Off', 'irancheck' ) ), \IranCheck\Admin\Admin::kses() ); ?></div>
						<label class="irc-sw"><input type="checkbox" name="irancheck[alerts][email][enabled]" value="1" <?php checked( (bool) $settings->get( 'alerts.email.enabled' ) ); ?>><?php esc_html_e( 'Enable', 'irancheck' ); ?></label>
						<div class="irc-field"><label class="irc-lbl" for="irc-mail-to"><?php esc_html_e( 'Recipients', 'irancheck' ); ?></label><input id="irc-mail-to" name="irancheck[alerts][email][recipients]" class="irc-input irc-ltr irc-code" type="text" value="<?php echo esc_attr( $irancheck_v( 'alerts.email.recipients' ) ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>"></div>
						<span class="irc-sub-t"><?php esc_html_e( 'Sent through wp_mail; any SMTP plugin you use applies. Empty means the site admin email.', 'irancheck' ); ?></span>
						<button type="button" class="irc-btn" data-test="email"><?php esc_html_e( 'Send test email', 'irancheck' ); ?></button>
					</div>

					</div>

				<span class="irc-form-error" id="irc-test-notice" hidden></span>

				<div class="irc-inline irc-wrap-row irc-gap">
					<label class="irc-sw"><input type="radio" name="irancheck[alerts][when]" value="change" <?php checked( 'change', $irancheck_v( 'alerts.when' ) ); ?>><?php esc_html_e( 'Only on state changes (down → up and back)', 'irancheck' ); ?></label>
					<label class="irc-sw"><input type="radio" name="irancheck[alerts][when]" value="every" <?php checked( 'every', $irancheck_v( 'alerts.when' ) ); ?>><?php esc_html_e( 'Every failed check', 'irancheck' ); ?></label>
				</div>
				<div class="irc-inline irc-wrap-row irc-gap">
					<label class="irc-sw"><input type="checkbox" name="irancheck[alerts][daily_digest]" value="1" <?php checked( (bool) $settings->get( 'alerts.daily_digest' ) ); ?>><?php esc_html_e( 'Daily summary at', 'irancheck' ); ?></label>
					<input class="irc-input irc-ltr irc-time" type="time" name="irancheck[alerts][digest_time]" value="<?php echo esc_attr( $irancheck_v( 'alerts.digest_time' ) ); ?>" aria-label="<?php esc_attr_e( 'Daily summary time', 'irancheck' ); ?>">
					<label class="irc-sw"><input type="checkbox" name="irancheck[alerts][quiet_hours]" value="1" <?php checked( (bool) $settings->get( 'alerts.quiet_hours' ) ); ?>><?php esc_html_e( 'Quiet hours from', 'irancheck' ); ?></label>
					<input class="irc-input irc-ltr irc-time" type="time" name="irancheck[alerts][quiet_from]" value="<?php echo esc_attr( $irancheck_v( 'alerts.quiet_from' ) ); ?>" aria-label="<?php esc_attr_e( 'Quiet hours start', 'irancheck' ); ?>">
					<span class="irc-sub-t"><?php esc_html_e( 'to', 'irancheck' ); ?></span>
					<input class="irc-input irc-ltr irc-time" type="time" name="irancheck[alerts][quiet_to]" value="<?php echo esc_attr( $irancheck_v( 'alerts.quiet_to' ) ); ?>" aria-label="<?php esc_attr_e( 'Quiet hours end', 'irancheck' ); ?>">
					<span class="irc-sub-t"><?php esc_html_e( '(full outages are still sent)', 'irancheck' ); ?></span>
				</div>
			</div>
		</section>

		<section class="irc-card irc-sec" id="front">
			<div class="irc-sec-h"><h2 class="irc-h3"><?php esc_html_e( 'Show on site', 'irancheck' ); ?></h2><span class="irc-sub-t"><?php esc_html_e( 'Offer the checker to your visitors with a shortcode or the Gutenberg block.', 'irancheck' ); ?></span></div>
			<div class="irc-sec-b">
				<div class="irc-cols irc-top">
					<div class="irc-main irc-stack irc-gap">
						<label class="irc-sw"><input type="checkbox" name="irancheck[front][enabled]" value="1" <?php checked( (bool) $settings->get( 'front.enabled' ) ); ?>><?php esc_html_e( 'Enable the public checker for visitors', 'irancheck' ); ?></label>
						<div class="irc-field"><label class="irc-lbl" for="irc-sc"><?php esc_html_e( 'Shortcode', 'irancheck' ); ?></label><input id="irc-sc" class="irc-input irc-ltr irc-code irc-readonly" type="text" value='[irancheck types="http,ping" scope="both" title="Is your site reachable from Iran?"]' readonly data-select-all></div>
						<div class="irc-grid-2">
							<div class="irc-field"><label class="irc-lbl" for="irc-rate"><?php esc_html_e( 'Checks per visitor per hour', 'irancheck' ); ?></label><input id="irc-rate" name="irancheck[front][guest_rate]" class="irc-input irc-ltr" type="text" inputmode="numeric" value="<?php echo esc_attr( Format::digits( $irancheck_v( 'front.guest_rate' ) ) ); ?>"></div>
							<div class="irc-field"><label class="irc-lbl" for="irc-captcha"><?php esc_html_e( 'Bot protection', 'irancheck' ); ?></label><select id="irc-captcha" name="irancheck[front][captcha]" class="irc-input irc-select"><option value="math" <?php selected( 'math', $irancheck_v( 'front.captcha' ) ); ?>><?php esc_html_e( 'Built-in arithmetic captcha (no external service)', 'irancheck' ); ?></option><option value="none" <?php selected( 'none', $irancheck_v( 'front.captcha' ) ); ?>><?php esc_html_e( 'Off', 'irancheck' ); ?></option></select></div>
						</div>
						<label class="irc-sw"><input type="checkbox" name="irancheck[front][hide_node_details]" value="1" <?php checked( (bool) $settings->get( 'front.hide_node_details' ) ); ?>><?php esc_html_e( 'Hide node ASN and IP addresses from visitors', 'irancheck' ); ?></label>
						<label class="irc-sw"><input type="checkbox" name="irancheck[front][show_credit]" value="1" <?php checked( (bool) $settings->get( 'front.show_credit' ) ); ?>><?php esc_html_e( 'Show a small “Powered by check-host.net” line under the public checker (off by default)', 'irancheck' ); ?></label>
					</div>
					<div class="irc-side irc-stack irc-gap-sm">
						<span class="irc-sub-t irc-strong"><?php esc_html_e( 'Block preview on the site', 'irancheck' ); ?></span>
						<div class="irc-preview">
							<strong><?php esc_html_e( 'Is your site reachable from Iran?', 'irancheck' ); ?></strong>
							<div class="irc-inline irc-gap-sm"><input class="irc-input irc-ltr irc-grow" type="text" placeholder="example.ir" aria-label="<?php esc_attr_e( 'Domain', 'irancheck' ); ?>" disabled><button type="button" class="irc-btn irc-primary" disabled><?php esc_html_e( 'Check', 'irancheck' ); ?></button></div>
							<div class="irc-inline irc-wrap-row irc-gap-sm"><?php echo wp_kses( Admin::chip( 'ok', __( 'Iran: reachable', 'irancheck' ) ), \IranCheck\Admin\Admin::kses() ); ?><?php echo wp_kses( Admin::chip( 'ok', __( 'World: reachable', 'irancheck' ) ), \IranCheck\Admin\Admin::kses() ); ?><?php echo wp_kses( Admin::chip( 'mute', Format::ms( 61 ) ), \IranCheck\Admin\Admin::kses() ); ?></div>
						</div>
					</div>
				</div>
			</div>
		</section>

		<section class="irc-card irc-sec" id="advanced">
			<div class="irc-sec-h"><h2 class="irc-h3"><?php esc_html_e( 'Advanced', 'irancheck' ); ?></h2><span class="irc-sub-t"><?php esc_html_e( 'Scheduling, data retention and programmatic access', 'irancheck' ); ?></span></div>
			<div class="irc-sec-b">
				<div class="irc-grid-3">
					<div class="irc-field"><label class="irc-lbl" for="irc-keep"><?php esc_html_e( 'Keep history for', 'irancheck' ); ?></label><select id="irc-keep" name="irancheck[advanced][history_days]" class="irc-input irc-select"><?php foreach ( array( 30 => __( '30 days', 'irancheck' ), 90 => __( '90 days', 'irancheck' ), 365 => __( '1 year', 'irancheck' ), 0 => __( 'Forever', 'irancheck' ) ) as $irancheck_d => $irancheck_l ) : ?><option value="<?php echo esc_attr( (string) $irancheck_d ); ?>" <?php selected( $irancheck_d, (int) $irancheck_v( 'advanced.history_days' ) ); ?>><?php echo esc_html( $irancheck_l ); ?></option><?php endforeach; ?></select></div>
					<div class="irc-field">
						<label class="irc-lbl" for="irc-rest-key"><?php esc_html_e( 'REST API key', 'irancheck' ); ?></label>
						<div class="irc-inline irc-gap-sm"><input id="irc-rest-key" class="irc-input irc-ltr irc-code irc-readonly irc-grow" type="text" value="<?php echo esc_attr( $irancheck_v( 'advanced.rest_key' ) ); ?>" readonly data-select-all><a class="irc-btn" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=irancheck_regenerate_key' ), 'irancheck_regenerate_key' ) ); ?>"><?php esc_html_e( 'Regenerate', 'irancheck' ); ?></a></div>
						<span class="irc-sub-t"><?php esc_html_e( 'Send it as the X-IranCheck-Key header to use the irancheck/v1 endpoints from other tools.', 'irancheck' ); ?></span>
					</div>
				</div>
				<div class="irc-field">
					<span class="irc-lbl"><?php esc_html_e( 'Scheduling', 'irancheck' ); ?></span>
					<span class="irc-sub-t"><?php esc_html_e( 'Monitors run through WP-Cron, which only fires on page visits. For precise intervals, disable WP-Cron in wp-config.php (DISABLE_WP_CRON) and call it every minute from the system cron:', 'irancheck' ); ?></span>
					<code class="irc-code-block">* * * * * curl -s "<?php echo esc_html( $irancheck_cron_url ); ?>" &gt;/dev/null 2&gt;&amp;1</code>
				</div>
				<div class="irc-inline irc-wrap-row irc-gap">
					<label class="irc-sw"><input type="checkbox" name="irancheck[advanced][log_api]" value="1" <?php checked( (bool) $settings->get( 'advanced.log_api' ) ); ?>><?php esc_html_e( 'Keep a log of API requests for troubleshooting', 'irancheck' ); ?></label>
					<label class="irc-sw"><input type="checkbox" name="irancheck[advanced][delete_on_uninstall]" value="1" <?php checked( (bool) $settings->get( 'advanced.delete_on_uninstall' ) ); ?>><?php esc_html_e( 'Delete all data when the plugin is uninstalled', 'irancheck' ); ?></label>
				</div>
				<div class="irc-inline irc-wrap-row irc-gap-sm irc-foot-actions">
					<a class="irc-btn" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=irancheck_clear_cache' ), 'irancheck_clear_cache' ) ); ?>"><?php esc_html_e( 'Clear cache', 'irancheck' ); ?></a>
					<a class="irc-btn" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=irancheck_export_settings' ), 'irancheck_export_settings' ) ); ?>"><?php esc_html_e( 'Export settings (JSON)', 'irancheck' ); ?></a>
				</div>
			</div>
		</section>
	</form>

	<form class="irc-card irc-sec" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
		<div class="irc-sec-b irc-inline irc-wrap-row irc-gap-sm">
			<input type="hidden" name="action" value="irancheck_import_settings">
			<?php wp_nonce_field( 'irancheck_import_settings' ); ?>
			<label class="irc-lbl" for="irc-import"><?php esc_html_e( 'Import settings (JSON)', 'irancheck' ); ?></label>
			<input id="irc-import" type="file" name="irancheck_import" accept="application/json,.json">
			<button class="irc-btn" type="submit"><?php esc_html_e( 'Import', 'irancheck' ); ?></button>
			<span class="irc-sub-t"><?php esc_html_e( 'Secrets (tokens, passwords) are not included in exports.', 'irancheck' ); ?></span>
		</div>
	</form>
</div>
