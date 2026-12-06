<?php
/**
 * Settings, one tab per screen.
 *
 * @var \IranCheck\Plugin   $plugin
 * @var \IranCheck\Settings $settings
 * @var string              $tab
 * @package IranCheck
 */

use IranCheck\Admin\Admin;
use IranCheck\Helpers\Format;
use IranCheck\Helpers\Presenter;
use IranCheck\Helpers\Verdicts;

defined( 'ABSPATH' ) || exit;

$irancheck_notice  = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$irancheck_notices = array(
	'saved'         => __( 'Saved.', 'irancheck' ),
	'reset'         => __( 'Settings reset.', 'irancheck' ),
	'cache'         => __( 'Cache cleared.', 'irancheck' ),
	'key'           => __( 'New key generated.', 'irancheck' ),
	'imported'      => __( 'Settings imported.', 'irancheck' ),
	'import_failed' => __( 'Import failed.', 'irancheck' ),
);
$irancheck_tabs    = array(
	'general'  => __( 'General', 'irancheck' ),
	'alerts'   => __( 'Alerts', 'irancheck' ),
	'public'   => __( 'On site', 'irancheck' ),
	'advanced' => __( 'Advanced', 'irancheck' ),
);
$irancheck_enabled = $plugin->notifier()->enabled_keys();

/* Small field helpers: the name is built from the dot path, e.g. alerts.sms.sender. */
$irancheck_name  = static fn( string $path ): string => 'irancheck[' . str_replace( '.', '][', $path ) . ']';
$irancheck_val   = static fn( string $path ): string => (string) $settings->get( $path, '' );
$irancheck_text  = static function ( string $path, string $label, array $o = array() ) use ( $irancheck_name, $irancheck_val ): void {
	$value = $o['secret'] ?? false ? Format::mask( $irancheck_val( $path ) ) : $irancheck_val( $path );
	if ( ! empty( $o['num'] ) ) {
		$value = Format::digits( $value );
	}
	printf(
		'<label class="irc-field"><span>%1$s</span><input name="%2$s" type="%3$s" value="%4$s" class="%5$s" placeholder="%6$s"%7$s></label>',
		esc_html( $label ),
		esc_attr( $irancheck_name( $path ) ),
		esc_attr( $o['secret'] ?? false ? 'password' : ( $o['type'] ?? 'text' ) ),
		esc_attr( $value ),
		esc_attr( ( $o['ltr'] ?? true ? 'irc-ltr ' : '' ) . ( ! empty( $o['num'] ) ? 'small-text' : 'regular-text' ) ),
		esc_attr( $o['placeholder'] ?? '' ),
		! empty( $o['num'] ) ? ' inputmode="numeric"' : ( $o['secret'] ?? false ? ' autocomplete="new-password"' : '' )
	);
};
$irancheck_check = static function ( string $path, string $label ) use ( $irancheck_name, $settings ): void {
	printf(
		'<label class="irc-inline"><input type="hidden" name="%1$s" value="0"><input type="checkbox" name="%1$s" value="1"%2$s> %3$s</label>',
		esc_attr( $irancheck_name( $path ) ),
		checked( (bool) $settings->get( $path ), true, false ),
		esc_html( $label )
	);
};
$irancheck_select = static function ( string $path, string $label, array $options ) use ( $irancheck_name, $irancheck_val ): void {
	echo '<label class="irc-field"><span>' . esc_html( $label ) . '</span><select name="' . esc_attr( $irancheck_name( $path ) ) . '">';
	foreach ( $options as $k => $l ) {
		echo '<option value="' . esc_attr( (string) $k ) . '"' . selected( (string) $k, $irancheck_val( $path ), false ) . '>' . esc_html( $l ) . '</option>';
	}
	echo '</select></label>';
};
?>
<div class="irc-head">
	<h1><?php esc_html_e( 'Settings', 'irancheck' ); ?></h1>
</div>

<?php if ( isset( $irancheck_notices[ $irancheck_notice ] ) ) : ?>
	<div class="notice <?php echo 'import_failed' === $irancheck_notice ? 'notice-error' : 'notice-success'; ?> is-dismissible"><p><?php echo esc_html( $irancheck_notices[ $irancheck_notice ] ); ?></p></div>
<?php endif; ?>

<nav class="nav-tab-wrapper irc-nav">
	<?php foreach ( $irancheck_tabs as $irancheck_k => $irancheck_l ) : ?>
		<a class="nav-tab <?php echo $irancheck_k === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=irancheck-settings&tab=' . $irancheck_k ) ); ?>"><?php echo esc_html( $irancheck_l ); ?></a>
	<?php endforeach; ?>
</nav>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="irc-settings">
	<input type="hidden" name="action" value="irancheck_save_settings">
	<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
	<?php wp_nonce_field( 'irancheck_save_settings' ); ?>

	<?php if ( 'general' === $tab ) : ?>
		<section class="irc-card">
			<div class="irc-grid">
				<?php
				$irancheck_select(
					'general.calendar',
					__( 'Calendar', 'irancheck' ),
					array(
						'auto'      => __( 'Auto', 'irancheck' ),
						'jalali'    => __( 'Jalali', 'irancheck' ),
						'gregorian' => __( 'Gregorian', 'irancheck' ),
					)
				);
				$irancheck_select(
					'general.digits',
					__( 'Digits', 'irancheck' ),
					array(
						'auto'  => __( 'Auto', 'irancheck' ),
						'fa'    => '۱۲۳',
						'latin' => '123',
					)
				);
				$irancheck_select( 'general.default_type', __( 'Default check', 'irancheck' ), Verdicts::types() );
				$irancheck_text( 'general.slow_threshold_ms', __( 'Slow above (ms)', 'irancheck' ), array( 'num' => true ) );
				$irancheck_text( 'general.failures_before_alert', __( 'Failures before alert', 'irancheck' ), array( 'num' => true ) );
				$irancheck_text( 'general.successes_before_recovery', __( 'Successes before recovery', 'irancheck' ), array( 'num' => true ) );
				?>
			</div>
			<fieldset class="irc-field">
				<span><?php esc_html_e( 'Countries to compare with', 'irancheck' ); ?></span>
				<input type="hidden" name="irancheck[general][world_countries]" value="">
				<div class="irc-checks">
					<?php $irancheck_sel = (array) $settings->get( 'general.world_countries', array() ); ?>
					<?php foreach ( $plugin->nodes()->world_countries() as $irancheck_cc => $irancheck_cname ) : ?>
						<label><input type="checkbox" name="irancheck[general][world_countries][]" value="<?php echo esc_attr( $irancheck_cc ); ?>" <?php checked( in_array( $irancheck_cc, $irancheck_sel, true ) ); ?>> <?php echo esc_html( $irancheck_cname ); ?></label>
					<?php endforeach; ?>
				</div>
			</fieldset>
		</section>

	<?php elseif ( 'alerts' === $tab ) : ?>
		<section class="irc-card irc-channels">
			<?php foreach ( array( 'telegram', 'bale' ) as $irancheck_ch ) : ?>
				<details class="irc-channel">
					<summary><?php echo wp_kses( Admin::dot( in_array( $irancheck_ch, $irancheck_enabled, true ) ? 'ok' : 'mute' ), Admin::kses() ); ?> <?php echo esc_html( Presenter::channel_label( $irancheck_ch ) ); ?></summary>
					<div class="irc-grid">
						<?php
						$irancheck_check( "alerts.$irancheck_ch.enabled", __( 'Enabled', 'irancheck' ) );
						$irancheck_text( "alerts.$irancheck_ch.token", __( 'Bot token', 'irancheck' ), array( 'secret' => true ) );
						$irancheck_text( "alerts.$irancheck_ch.chat_id", __( 'Chat ID', 'irancheck' ) );
						$irancheck_text( "alerts.$irancheck_ch.api_base", __( 'API address', 'irancheck' ), array( 'type' => 'url' ) );
						?>
					</div>
					<div class="irc-grid">
						<?php
						$irancheck_check( "alerts.$irancheck_ch.commands", __( 'Answer bot commands', 'irancheck' ) );
						$irancheck_text( "alerts.$irancheck_ch.allowed", __( 'Other allowed chat IDs', 'irancheck' ) );
						?>
					</div>
					<p class="irc-row-actions">
						<button type="button" class="button" data-test="<?php echo esc_attr( $irancheck_ch ); ?>"><?php esc_html_e( 'Send test', 'irancheck' ); ?></button>
						<button type="button" class="button" data-bot="<?php echo esc_attr( $irancheck_ch ); ?>" data-on="1"><?php esc_html_e( 'Connect bot', 'irancheck' ); ?></button>
						<button type="button" class="button-link" data-bot="<?php echo esc_attr( $irancheck_ch ); ?>" data-on="0"><?php esc_html_e( 'Disconnect', 'irancheck' ); ?></button>
					</p>
				</details>
			<?php endforeach; ?>

			<details class="irc-channel">
				<summary><?php echo wp_kses( Admin::dot( in_array( 'sms', $irancheck_enabled, true ) ? 'ok' : 'mute' ), Admin::kses() ); ?> <?php esc_html_e( 'SMS', 'irancheck' ); ?></summary>
				<div class="irc-grid">
					<?php
					$irancheck_check( 'alerts.sms.enabled', __( 'Enabled', 'irancheck' ) );
					$irancheck_select(
						'alerts.sms.provider',
						__( 'Provider', 'irancheck' ),
						array(
							'kavenegar'   => __( 'Kavenegar', 'irancheck' ),
							'melipayamak' => __( 'Melipayamak', 'irancheck' ),
						)
					);
					$irancheck_text( 'alerts.sms.api_key', __( 'API key (Kavenegar)', 'irancheck' ), array( 'secret' => true ) );
					$irancheck_text( 'alerts.sms.username', __( 'Username (Melipayamak)', 'irancheck' ) );
					$irancheck_text( 'alerts.sms.password', __( 'Password (Melipayamak)', 'irancheck' ), array( 'secret' => true ) );
					$irancheck_text( 'alerts.sms.sender', __( 'Sender number', 'irancheck' ) );
					$irancheck_text( 'alerts.sms.recipients', __( 'Recipients', 'irancheck' ), array( 'placeholder' => '09121234567' ) );
					?>
				</div>
				<p class="irc-row-actions"><button type="button" class="button" data-test="sms"><?php esc_html_e( 'Send test', 'irancheck' ); ?></button></p>
			</details>

			<details class="irc-channel">
				<summary><?php echo wp_kses( Admin::dot( in_array( 'email', $irancheck_enabled, true ) ? 'ok' : 'mute' ), Admin::kses() ); ?> <?php esc_html_e( 'Email', 'irancheck' ); ?></summary>
				<div class="irc-grid">
					<?php
					$irancheck_check( 'alerts.email.enabled', __( 'Enabled', 'irancheck' ) );
					$irancheck_text( 'alerts.email.recipients', __( 'Recipients', 'irancheck' ), array( 'placeholder' => (string) get_option( 'admin_email' ) ) );
					?>
				</div>
				<p class="irc-row-actions"><button type="button" class="button" data-test="email"><?php esc_html_e( 'Send test', 'irancheck' ); ?></button></p>
			</details>

			<details class="irc-channel">
				<summary><?php echo wp_kses( Admin::dot( in_array( 'webhook', $irancheck_enabled, true ) ? 'ok' : 'mute' ), Admin::kses() ); ?> <?php esc_html_e( 'Webhook', 'irancheck' ); ?></summary>
				<div class="irc-grid">
					<?php
					$irancheck_check( 'alerts.webhook.enabled', __( 'Enabled', 'irancheck' ) );
					$irancheck_text( 'alerts.webhook.url', __( 'URL', 'irancheck' ), array( 'type' => 'url' ) );
					$irancheck_text( 'alerts.webhook.secret', __( 'Signing secret', 'irancheck' ), array( 'secret' => true ) );
					?>
				</div>
				<p class="irc-row-actions"><button type="button" class="button" data-test="webhook"><?php esc_html_e( 'Send test', 'irancheck' ); ?></button></p>
			</details>
			<p class="irc-msg" id="irc-msg" hidden></p>
		</section>

		<section class="irc-card">
			<div class="irc-grid">
				<?php
				$irancheck_select(
					'alerts.when',
					__( 'Send', 'irancheck' ),
					array(
						'change' => __( 'On status change', 'irancheck' ),
						'every'  => __( 'On every failure', 'irancheck' ),
					)
				);
				$irancheck_text( 'alerts.expiry_days', __( 'Warn days before expiry', 'irancheck' ), array( 'num' => true ) );
				?>
			</div>
			<div class="irc-stack">
				<?php $irancheck_check( 'alerts.on_degraded', __( 'Also alert on partial outages', 'irancheck' ) ); ?>
				<div class="irc-inline-row">
					<?php $irancheck_check( 'alerts.daily_digest', __( 'Daily summary at', 'irancheck' ) ); ?>
					<input type="time" class="irc-ltr" name="irancheck[alerts][digest_time]" value="<?php echo esc_attr( $irancheck_val( 'alerts.digest_time' ) ); ?>" aria-label="<?php esc_attr_e( 'Daily summary at', 'irancheck' ); ?>">
				</div>
				<div class="irc-inline-row">
					<?php $irancheck_check( 'alerts.quiet_hours', __( 'Quiet hours', 'irancheck' ) ); ?>
					<input type="time" class="irc-ltr" name="irancheck[alerts][quiet_from]" value="<?php echo esc_attr( $irancheck_val( 'alerts.quiet_from' ) ); ?>" aria-label="<?php esc_attr_e( 'From', 'irancheck' ); ?>">
					–
					<input type="time" class="irc-ltr" name="irancheck[alerts][quiet_to]" value="<?php echo esc_attr( $irancheck_val( 'alerts.quiet_to' ) ); ?>" aria-label="<?php esc_attr_e( 'To', 'irancheck' ); ?>">
				</div>
			</div>
		</section>

	<?php elseif ( 'public' === $tab ) : ?>
		<section class="irc-card">
			<div class="irc-stack">
				<?php $irancheck_check( 'front.enabled', __( 'Public checker enabled', 'irancheck' ) ); ?>
				<label class="irc-field"><span><?php esc_html_e( 'Checker shortcode', 'irancheck' ); ?></span><input class="irc-ltr regular-text" type="text" value='[irancheck types="http,ping" scope="both"]' readonly data-copy></label>
				<label class="irc-field"><span><?php esc_html_e( 'Status page shortcode', 'irancheck' ); ?></span><input class="irc-ltr regular-text" type="text" value='[irancheck_status days="30"]' readonly data-copy></label>
			</div>
			<div class="irc-grid">
				<?php
				$irancheck_text( 'front.guest_rate', __( 'Checks per visitor per hour', 'irancheck' ), array( 'num' => true ) );
				$irancheck_text( 'api.public_quota', __( 'Visitor checks per hour (total)', 'irancheck' ), array( 'num' => true ) );
				$irancheck_text( 'front.reuse_minutes', __( 'Reuse recent results (minutes)', 'irancheck' ), array( 'num' => true ) );
				$irancheck_select(
					'front.captcha',
					__( 'Captcha', 'irancheck' ),
					array(
						'math' => __( 'Simple sum', 'irancheck' ),
						'none' => __( 'Off', 'irancheck' ),
					)
				);
				$irancheck_select(
					'front.ip_header',
					__( 'Visitor IP from', 'irancheck' ),
					array(
						'remote'    => 'REMOTE_ADDR',
						'cf'        => 'Cloudflare',
						'arvan'     => __( 'Arvan Cloud', 'irancheck' ),
						'real'      => 'X-Real-IP',
						'forwarded' => 'X-Forwarded-For',
					)
				);
				?>
			</div>
			<div class="irc-stack">
				<?php
				$irancheck_check( 'front.hide_node_details', __( 'Hide node IPs and ASNs', 'irancheck' ) );
				$irancheck_check( 'front.show_credit', __( 'Show "check-host.net" credit', 'irancheck' ) );
				?>
			</div>
		</section>

	<?php else : ?>
		<section class="irc-card">
			<div class="irc-card-head">
				<h2><?php esc_html_e( 'Connection', 'irancheck' ); ?></h2>
				<span><button type="button" class="button" id="irc-test-conn"><?php esc_html_e( 'Test', 'irancheck' ); ?></button> <span class="irc-msg" id="irc-conn-msg" hidden></span></span>
			</div>
			<div class="irc-grid">
				<?php
				$irancheck_text( 'api.endpoint', __( 'Service address', 'irancheck' ), array( 'type' => 'url' ) );
				$irancheck_text( 'api.mirror', __( 'Mirror address', 'irancheck' ), array( 'type' => 'url' ) );
				$irancheck_text( 'api.timeout', __( 'Timeout (s)', 'irancheck' ), array( 'num' => true ) );
				$irancheck_text( 'api.cache_ttl', __( 'Cache (s)', 'irancheck' ), array( 'num' => true ) );
				$irancheck_text( 'api.hourly_quota', __( 'Manual checks per hour', 'irancheck' ), array( 'num' => true ) );
				$irancheck_text( 'api.poll_interval', __( 'Poll every (s)', 'irancheck' ), array( 'num' => true ) );
				?>
			</div>
		</section>

		<section class="irc-card">
			<div class="irc-grid">
				<?php
				$irancheck_select(
					'advanced.history_days',
					__( 'Keep history', 'irancheck' ),
					array(
						30  => Format::digits( __( '30 days', 'irancheck' ) ),
						90  => Format::digits( __( '90 days', 'irancheck' ) ),
						365 => __( '1 year', 'irancheck' ),
						0   => __( 'Forever', 'irancheck' ),
					)
				);
				?>
				<label class="irc-field"><span><?php esc_html_e( 'REST key', 'irancheck' ); ?></span><input class="irc-ltr regular-text" type="text" value="<?php echo esc_attr( $irancheck_val( 'advanced.rest_key' ) ); ?>" readonly data-copy></label>
			</div>
			<div class="irc-stack">
				<?php
				$irancheck_check( 'advanced.log_api', __( 'Log API requests', 'irancheck' ) );
				$irancheck_check( 'advanced.delete_on_uninstall', __( 'Delete data on uninstall', 'irancheck' ) );
				?>
				<label class="irc-field"><span><?php esc_html_e( 'System cron (optional)', 'irancheck' ); ?></span><input class="irc-ltr large-text" type="text" value="<?php echo esc_attr( '* * * * * curl -s "' . site_url( 'wp-cron.php?doing_wp_cron' ) . '" >/dev/null 2>&1' ); ?>" readonly data-copy></label>
			</div>
		</section>
	<?php endif; ?>

	<?php submit_button( __( 'Save', 'irancheck' ) ); ?>
</form>

<?php if ( 'advanced' === $tab ) : ?>
	<section class="irc-card irc-tools">
		<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=irancheck_clear_cache' ), 'irancheck_clear_cache' ) ); ?>"><?php esc_html_e( 'Clear cache', 'irancheck' ); ?></a>
		<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=irancheck_regenerate_key' ), 'irancheck_regenerate_key' ) ); ?>"><?php esc_html_e( 'New REST key', 'irancheck' ); ?></a>
		<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=irancheck_export_settings' ), 'irancheck_export_settings' ) ); ?>"><?php esc_html_e( 'Export', 'irancheck' ); ?></a>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="irc-inline-row">
			<input type="hidden" name="action" value="irancheck_import_settings">
			<?php wp_nonce_field( 'irancheck_import_settings' ); ?>
			<input type="file" name="irancheck_import" accept="application/json,.json" aria-label="<?php esc_attr_e( 'Settings file', 'irancheck' ); ?>">
			<button class="button" type="submit"><?php esc_html_e( 'Import', 'irancheck' ); ?></button>
		</form>
		<a class="button-link irc-danger" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=irancheck_reset_settings' ), 'irancheck_reset_settings' ) ); ?>" data-confirm="<?php esc_attr_e( 'Reset all settings?', 'irancheck' ); ?>"><?php esc_html_e( 'Reset settings', 'irancheck' ); ?></a>
	</section>
<?php endif; ?>
