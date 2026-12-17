<?php
/**
 * Calculator template.
 *
 * Overridable from a theme at:
 *   {theme}/danport-delivery-rate-calculator/calculator.php
 *
 * Available variables:
 *
 * @var array<string,mixed>                  $atts         Shortcode attributes.
 * @var string                               $uid          Unique instance id.
 * @var array<string,array<string,mixed>>    $types        Enabled delivery types.
 * @var array<string,mixed>                  $general      General settings.
 * @var string                               $browser_key  Google browser key.
 * @var bool                                 $server_ready Whether a server key is configured.
 * @var string                               $today        Today's date (Y-m-d).
 * @var string                               $default_time Default delivery time.
 * @var bool                                 $request_form Whether the request form is enabled.
 *
 * @package Danport\DeliveryCalculator
 */

defined( 'ABSPATH' ) || exit;

$ddrc_configured = ( '' !== $browser_key && $server_ready );
?>
<div class="ddrc" id="<?php echo esc_attr( $uid ); ?>" data-ddrc-root data-configured="<?php echo $ddrc_configured ? '1' : '0'; ?>">
	<div class="ddrc__glow" aria-hidden="true"></div>

	<?php if ( ! $ddrc_configured ) : ?>
		<div class="ddrc__panel ddrc__notice ddrc__notice--error" role="alert">
			<p><strong><?php esc_html_e( 'Delivery calculator unavailable', 'danport-delivery-rate-calculator' ); ?></strong></p>
			<p><?php esc_html_e( 'Our instant quote tool is temporarily offline. Please call or email us and we will price your delivery right away.', 'danport-delivery-rate-calculator' ); ?></p>
		</div>
		<?php
		if ( current_user_can( 'manage_options' ) ) {
			printf(
				'<div class="ddrc__panel ddrc__notice ddrc__notice--admin"><p>%s <a href="%s">%s</a></p></div>',
				esc_html__( 'Administrator notice: the Google browser and/or server API key is missing.', 'danport-delivery-rate-calculator' ),
				esc_url( admin_url( 'admin.php?page=danport-delivery&tab=google' ) ),
				esc_html__( 'Configure Google Maps keys', 'danport-delivery-rate-calculator' )
			);
		}
		?>
	<?php else : ?>

	<div class="ddrc__header">
		<?php if ( '' !== (string) $atts['title'] ) : ?>
			<h2 class="ddrc__title"><?php echo esc_html( (string) $atts['title'] ); ?></h2>
		<?php endif; ?>
		<?php if ( '' !== (string) $atts['subtitle'] ) : ?>
			<p class="ddrc__subtitle"><?php echo esc_html( (string) $atts['subtitle'] ); ?></p>
		<?php endif; ?>
	</div>

	<div class="ddrc__layout">

		<!-- ============ FORM ============ -->
		<form class="ddrc__panel ddrc__form" data-ddrc-form novalidate>

			<fieldset class="ddrc__fieldset">
				<legend class="ddrc__legend"><?php esc_html_e( 'Route', 'danport-delivery-rate-calculator' ); ?></legend>

				<div class="ddrc__field">
					<span class="ddrc__label" id="<?php echo esc_attr( $uid ); ?>-pickup-label">
						<?php esc_html_e( 'Pickup address', 'danport-delivery-rate-calculator' ); ?>
						<span class="ddrc__req" aria-hidden="true">*</span>
					</span>
					<div class="ddrc__autocomplete" data-ddrc-autocomplete="origin">
						<label class="screen-reader-text ddrc__sr" for="<?php echo esc_attr( $uid ); ?>-pickup">
							<?php esc_html_e( 'Pickup address', 'danport-delivery-rate-calculator' ); ?>
						</label>
						<input
							type="text"
							class="ddrc__input"
							id="<?php echo esc_attr( $uid ); ?>-pickup"
							name="pickup_address"
							autocomplete="off"
							spellcheck="false"
							placeholder="<?php esc_attr_e( 'Start typing a Texas pickup address…', 'danport-delivery-rate-calculator' ); ?>"
							aria-describedby="<?php echo esc_attr( $uid ); ?>-pickup-help"
							data-ddrc-address-input="origin"
						/>
						<input type="hidden" data-ddrc-place-id="origin" value="" />
					</div>
					<p class="ddrc__help" id="<?php echo esc_attr( $uid ); ?>-pickup-help" data-ddrc-field-status="origin">
						<?php esc_html_e( 'Choose an address from the suggestions list.', 'danport-delivery-rate-calculator' ); ?>
					</p>
				</div>

				<div class="ddrc__field">
					<span class="ddrc__label" id="<?php echo esc_attr( $uid ); ?>-dropoff-label">
						<?php esc_html_e( 'Delivery address', 'danport-delivery-rate-calculator' ); ?>
						<span class="ddrc__req" aria-hidden="true">*</span>
					</span>
					<div class="ddrc__autocomplete" data-ddrc-autocomplete="destination">
						<label class="screen-reader-text ddrc__sr" for="<?php echo esc_attr( $uid ); ?>-dropoff">
							<?php esc_html_e( 'Delivery address', 'danport-delivery-rate-calculator' ); ?>
						</label>
						<input
							type="text"
							class="ddrc__input"
							id="<?php echo esc_attr( $uid ); ?>-dropoff"
							name="delivery_address"
							autocomplete="off"
							spellcheck="false"
							placeholder="<?php esc_attr_e( 'Start typing a Texas delivery address…', 'danport-delivery-rate-calculator' ); ?>"
							aria-describedby="<?php echo esc_attr( $uid ); ?>-dropoff-help"
							data-ddrc-address-input="destination"
						/>
						<input type="hidden" data-ddrc-place-id="destination" value="" />
					</div>
					<p class="ddrc__help" id="<?php echo esc_attr( $uid ); ?>-dropoff-help" data-ddrc-field-status="destination">
						<?php esc_html_e( 'Choose an address from the suggestions list.', 'danport-delivery-rate-calculator' ); ?>
					</p>
				</div>

				<p class="ddrc__route-status" data-ddrc-route-status role="status">
					<?php esc_html_e( 'Enter a pickup and delivery address to begin.', 'danport-delivery-rate-calculator' ); ?>
				</p>
			</fieldset>

			<fieldset class="ddrc__fieldset">
				<legend class="ddrc__legend"><?php esc_html_e( 'Shipment', 'danport-delivery-rate-calculator' ); ?></legend>

				<div class="ddrc__grid">
					<div class="ddrc__field">
						<label class="ddrc__label" for="<?php echo esc_attr( $uid ); ?>-type">
							<?php esc_html_e( 'Delivery type', 'danport-delivery-rate-calculator' ); ?>
							<span class="ddrc__req" aria-hidden="true">*</span>
						</label>
						<select class="ddrc__input" id="<?php echo esc_attr( $uid ); ?>-type" name="delivery_type" data-ddrc-input="delivery_type" required>
							<?php foreach ( $types as $ddrc_key => $ddrc_type ) : ?>
								<option value="<?php echo esc_attr( $ddrc_key ); ?>"><?php echo esc_html( (string) $ddrc_type['label'] ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>

					<div class="ddrc__field">
						<label class="ddrc__label" for="<?php echo esc_attr( $uid ); ?>-weight">
							<?php esc_html_e( 'Weight (lbs)', 'danport-delivery-rate-calculator' ); ?>
							<span class="ddrc__req" aria-hidden="true">*</span>
						</label>
						<input
							type="number"
							class="ddrc__input"
							id="<?php echo esc_attr( $uid ); ?>-weight"
							name="weight_lbs"
							min="0.1"
							step="0.1"
							inputmode="decimal"
							placeholder="0"
							aria-describedby="<?php echo esc_attr( $uid ); ?>-weight-error"
							data-ddrc-input="weight_lbs"
							required
						/>
						<p class="ddrc__error" id="<?php echo esc_attr( $uid ); ?>-weight-error" data-ddrc-error="weight_lbs" hidden></p>
					</div>

					<div class="ddrc__field">
						<label class="ddrc__label" for="<?php echo esc_attr( $uid ); ?>-date">
							<?php esc_html_e( 'Delivery date', 'danport-delivery-rate-calculator' ); ?>
							<span class="ddrc__req" aria-hidden="true">*</span>
						</label>
						<input
							type="date"
							class="ddrc__input"
							id="<?php echo esc_attr( $uid ); ?>-date"
							name="date"
							min="<?php echo esc_attr( $today ); ?>"
							value="<?php echo esc_attr( $today ); ?>"
							aria-describedby="<?php echo esc_attr( $uid ); ?>-date-error"
							data-ddrc-input="date"
							required
						/>
						<p class="ddrc__error" id="<?php echo esc_attr( $uid ); ?>-date-error" data-ddrc-error="date" hidden></p>
					</div>

					<div class="ddrc__field">
						<label class="ddrc__label" for="<?php echo esc_attr( $uid ); ?>-time">
							<?php esc_html_e( 'Delivery time', 'danport-delivery-rate-calculator' ); ?>
							<span class="ddrc__req" aria-hidden="true">*</span>
						</label>
						<input
							type="time"
							class="ddrc__input"
							id="<?php echo esc_attr( $uid ); ?>-time"
							name="time"
							value="<?php echo esc_attr( $default_time ); ?>"
							aria-describedby="<?php echo esc_attr( $uid ); ?>-time-error"
							data-ddrc-input="time"
							required
						/>
						<p class="ddrc__error" id="<?php echo esc_attr( $uid ); ?>-time-error" data-ddrc-error="time" hidden></p>
					</div>

					<div class="ddrc__field">
						<label class="ddrc__label" for="<?php echo esc_attr( $uid ); ?>-wait">
							<?php esc_html_e( 'Anticipated wait time (minutes)', 'danport-delivery-rate-calculator' ); ?>
						</label>
						<input
							type="number"
							class="ddrc__input"
							id="<?php echo esc_attr( $uid ); ?>-wait"
							name="wait_minutes"
							min="0"
							step="1"
							value="0"
							inputmode="numeric"
							data-ddrc-input="wait_minutes"
						/>
					</div>

					<div class="ddrc__field ddrc__field--toggle">
						<label class="ddrc__toggle" for="<?php echo esc_attr( $uid ); ?>-urgent">
							<input
								type="checkbox"
								id="<?php echo esc_attr( $uid ); ?>-urgent"
								name="urgent"
								value="1"
								data-ddrc-input="urgent"
							/>
							<span class="ddrc__toggle-track" aria-hidden="true"><span class="ddrc__toggle-thumb"></span></span>
							<span class="ddrc__toggle-text"><?php esc_html_e( 'Urgent / Immediate Delivery', 'danport-delivery-rate-calculator' ); ?></span>
						</label>
					</div>
				</div>
			</fieldset>
		</form>

		<!-- ============ SUMMARY ============ -->
		<aside class="ddrc__panel ddrc__summary" data-ddrc-summary aria-labelledby="<?php echo esc_attr( $uid ); ?>-summary-title">
			<div class="ddrc__summary-inner">
				<h3 class="ddrc__summary-title" id="<?php echo esc_attr( $uid ); ?>-summary-title">
					<?php esc_html_e( 'Your estimate', 'danport-delivery-rate-calculator' ); ?>
				</h3>

				<div class="ddrc__state" data-ddrc-state="waiting">
					<span class="ddrc__state-dot" aria-hidden="true"></span>
					<span data-ddrc-state-text><?php esc_html_e( 'Enter a pickup and delivery address to begin.', 'danport-delivery-rate-calculator' ); ?></span>
				</div>

				<div class="ddrc__alert" data-ddrc-alert role="alert" hidden></div>

				<dl class="ddrc__meta" data-ddrc-meta hidden>
					<div class="ddrc__meta-row">
						<dt><?php esc_html_e( 'Delivery type', 'danport-delivery-rate-calculator' ); ?></dt>
						<dd data-ddrc-meta-type>&mdash;</dd>
					</div>
					<div class="ddrc__meta-row">
						<dt><?php esc_html_e( 'Pickup', 'danport-delivery-rate-calculator' ); ?></dt>
						<dd data-ddrc-meta-origin>&mdash;</dd>
					</div>
					<div class="ddrc__meta-row">
						<dt><?php esc_html_e( 'Destination', 'danport-delivery-rate-calculator' ); ?></dt>
						<dd data-ddrc-meta-destination>&mdash;</dd>
					</div>
					<div class="ddrc__meta-row">
						<dt><?php esc_html_e( 'Driving distance', 'danport-delivery-rate-calculator' ); ?></dt>
						<dd data-ddrc-meta-distance>&mdash;</dd>
					</div>
					<div class="ddrc__meta-row" data-ddrc-meta-premium-row hidden>
						<dt><?php esc_html_e( 'Rate schedule', 'danport-delivery-rate-calculator' ); ?></dt>
						<dd data-ddrc-meta-premium>&mdash;</dd>
					</div>
				</dl>

				<div class="ddrc__lines" data-ddrc-lines aria-live="polite" aria-atomic="true"></div>

				<div class="ddrc__total" data-ddrc-total-wrap hidden>
					<span class="ddrc__total-label"><?php esc_html_e( 'Estimated Total', 'danport-delivery-rate-calculator' ); ?></span>
					<span class="ddrc__total-value" data-ddrc-total>&mdash;</span>
				</div>

				<p class="ddrc__disclaimer">
					<?php echo esc_html( (string) $general['estimate_disclaimer'] ); ?>
				</p>

				<?php if ( $request_form ) : ?>
					<button
						type="button"
						class="ddrc__cta"
						data-ddrc-open-modal
						disabled
						aria-disabled="true"
					>
						<?php esc_html_e( 'Schedule Delivery Now', 'danport-delivery-rate-calculator' ); ?>
					</button>
					<p class="ddrc__cta-note"><?php esc_html_e( 'Submitting a request does not confirm the delivery. Our dispatch team will contact you to confirm.', 'danport-delivery-rate-calculator' ); ?></p>
				<?php endif; ?>
			</div>
		</aside>
	</div>

	<?php endif; ?>
</div>
