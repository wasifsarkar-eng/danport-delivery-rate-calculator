<?php
/**
 * Delivery request modal template.
 *
 * Overridable from a theme at:
 *   {theme}/danport-delivery-rate-calculator/request-modal.php
 *
 * @var array<string,mixed> $atts    Shortcode attributes.
 * @var string              $uid     Unique instance id.
 * @var array<string,mixed> $general General settings.
 * @var string              $today   Today's date (Y-m-d).
 *
 * @package Danport\DeliveryCalculator
 */

defined( 'ABSPATH' ) || exit;

$ddrc_privacy_url  = get_privacy_policy_url();
$ddrc_privacy_text = __( 'privacy policy', 'danport-delivery-rate-calculator' );
?>
<div class="ddrc-modal" id="<?php echo esc_attr( $uid ); ?>-modal" data-ddrc-modal hidden>
	<div class="ddrc-modal__backdrop" data-ddrc-modal-close tabindex="-1"></div>

	<div
		class="ddrc-modal__dialog"
		role="dialog"
		aria-modal="true"
		aria-labelledby="<?php echo esc_attr( $uid ); ?>-modal-title"
		data-ddrc-modal-dialog
	>
		<header class="ddrc-modal__header">
			<h2 class="ddrc-modal__title" id="<?php echo esc_attr( $uid ); ?>-modal-title">
				<?php esc_html_e( 'Schedule Delivery', 'danport-delivery-rate-calculator' ); ?>
			</h2>
			<button type="button" class="ddrc-modal__close" data-ddrc-modal-close aria-label="<?php esc_attr_e( 'Close', 'danport-delivery-rate-calculator' ); ?>">
				<span aria-hidden="true">&times;</span>
			</button>
		</header>

		<div class="ddrc-modal__body">
			<div class="ddrc-modal__quote" data-ddrc-modal-quote></div>

			<form class="ddrc-modal__form" data-ddrc-request-form novalidate>

				<div class="ddrc-modal__alert" data-ddrc-request-alert role="alert" hidden></div>

				<h3 class="ddrc-modal__section"><?php esc_html_e( 'Your details', 'danport-delivery-rate-calculator' ); ?></h3>
				<div class="ddrc__grid">
					<div class="ddrc__field">
						<label class="ddrc__label" for="<?php echo esc_attr( $uid ); ?>-r-name">
							<?php esc_html_e( 'Full name', 'danport-delivery-rate-calculator' ); ?> <span class="ddrc__req" aria-hidden="true">*</span>
						</label>
						<input type="text" class="ddrc__input" id="<?php echo esc_attr( $uid ); ?>-r-name" name="customer_name" autocomplete="name" required
							aria-describedby="<?php echo esc_attr( $uid ); ?>-e-customer_name" />
						<p class="ddrc__error" id="<?php echo esc_attr( $uid ); ?>-e-customer_name" data-ddrc-request-error="customer_name" hidden></p>
					</div>

					<div class="ddrc__field">
						<label class="ddrc__label" for="<?php echo esc_attr( $uid ); ?>-r-company">
							<?php esc_html_e( 'Company name', 'danport-delivery-rate-calculator' ); ?>
						</label>
						<input type="text" class="ddrc__input" id="<?php echo esc_attr( $uid ); ?>-r-company" name="company_name" autocomplete="organization" />
					</div>

					<div class="ddrc__field">
						<label class="ddrc__label" for="<?php echo esc_attr( $uid ); ?>-r-email">
							<?php esc_html_e( 'Email', 'danport-delivery-rate-calculator' ); ?> <span class="ddrc__req" aria-hidden="true">*</span>
						</label>
						<input type="email" class="ddrc__input" id="<?php echo esc_attr( $uid ); ?>-r-email" name="email" autocomplete="email" required
							aria-describedby="<?php echo esc_attr( $uid ); ?>-e-email" />
						<p class="ddrc__error" id="<?php echo esc_attr( $uid ); ?>-e-email" data-ddrc-request-error="email" hidden></p>
					</div>

					<div class="ddrc__field">
						<label class="ddrc__label" for="<?php echo esc_attr( $uid ); ?>-r-phone">
							<?php esc_html_e( 'Phone', 'danport-delivery-rate-calculator' ); ?> <span class="ddrc__req" aria-hidden="true">*</span>
						</label>
						<input type="tel" class="ddrc__input" id="<?php echo esc_attr( $uid ); ?>-r-phone" name="phone" autocomplete="tel" required
							aria-describedby="<?php echo esc_attr( $uid ); ?>-e-phone" />
						<p class="ddrc__error" id="<?php echo esc_attr( $uid ); ?>-e-phone" data-ddrc-request-error="phone" hidden></p>
					</div>
				</div>

				<h3 class="ddrc-modal__section"><?php esc_html_e( 'Pickup', 'danport-delivery-rate-calculator' ); ?></h3>
				<div class="ddrc__grid">
					<div class="ddrc__field">
						<label class="ddrc__label" for="<?php echo esc_attr( $uid ); ?>-r-pcontact">
							<?php esc_html_e( 'Pickup contact name', 'danport-delivery-rate-calculator' ); ?> <span class="ddrc__req" aria-hidden="true">*</span>
						</label>
						<input type="text" class="ddrc__input" id="<?php echo esc_attr( $uid ); ?>-r-pcontact" name="pickup_contact_name" required
							aria-describedby="<?php echo esc_attr( $uid ); ?>-e-pickup_contact_name" />
						<p class="ddrc__error" id="<?php echo esc_attr( $uid ); ?>-e-pickup_contact_name" data-ddrc-request-error="pickup_contact_name" hidden></p>
					</div>

					<div class="ddrc__field ddrc__field--wide">
						<label class="ddrc__label" for="<?php echo esc_attr( $uid ); ?>-r-paddress">
							<?php esc_html_e( 'Pickup full address', 'danport-delivery-rate-calculator' ); ?> <span class="ddrc__req" aria-hidden="true">*</span>
						</label>
						<input type="text" class="ddrc__input" id="<?php echo esc_attr( $uid ); ?>-r-paddress" name="pickup_address" required
							aria-describedby="<?php echo esc_attr( $uid ); ?>-e-pickup_address" />
						<p class="ddrc__error" id="<?php echo esc_attr( $uid ); ?>-e-pickup_address" data-ddrc-request-error="pickup_address" hidden></p>
					</div>

					<div class="ddrc__field">
						<label class="ddrc__label" for="<?php echo esc_attr( $uid ); ?>-r-pdate">
							<?php esc_html_e( 'Pickup date', 'danport-delivery-rate-calculator' ); ?> <span class="ddrc__req" aria-hidden="true">*</span>
						</label>
						<input type="date" class="ddrc__input" id="<?php echo esc_attr( $uid ); ?>-r-pdate" name="pickup_date" min="<?php echo esc_attr( $today ); ?>" required
							aria-describedby="<?php echo esc_attr( $uid ); ?>-e-pickup_date" />
						<p class="ddrc__error" id="<?php echo esc_attr( $uid ); ?>-e-pickup_date" data-ddrc-request-error="pickup_date" hidden></p>
					</div>

					<div class="ddrc__field">
						<label class="ddrc__label" for="<?php echo esc_attr( $uid ); ?>-r-ptime">
							<?php esc_html_e( 'Preferred pickup time', 'danport-delivery-rate-calculator' ); ?> <span class="ddrc__req" aria-hidden="true">*</span>
						</label>
						<input type="time" class="ddrc__input" id="<?php echo esc_attr( $uid ); ?>-r-ptime" name="pickup_time" required
							aria-describedby="<?php echo esc_attr( $uid ); ?>-e-pickup_time" />
						<p class="ddrc__error" id="<?php echo esc_attr( $uid ); ?>-e-pickup_time" data-ddrc-request-error="pickup_time" hidden></p>
					</div>
				</div>

				<h3 class="ddrc-modal__section"><?php esc_html_e( 'Delivery', 'danport-delivery-rate-calculator' ); ?></h3>
				<div class="ddrc__grid">
					<div class="ddrc__field">
						<label class="ddrc__label" for="<?php echo esc_attr( $uid ); ?>-r-dcontact">
							<?php esc_html_e( 'Delivery contact name', 'danport-delivery-rate-calculator' ); ?> <span class="ddrc__req" aria-hidden="true">*</span>
						</label>
						<input type="text" class="ddrc__input" id="<?php echo esc_attr( $uid ); ?>-r-dcontact" name="delivery_contact_name" required
							aria-describedby="<?php echo esc_attr( $uid ); ?>-e-delivery_contact_name" />
						<p class="ddrc__error" id="<?php echo esc_attr( $uid ); ?>-e-delivery_contact_name" data-ddrc-request-error="delivery_contact_name" hidden></p>
					</div>

					<div class="ddrc__field ddrc__field--wide">
						<label class="ddrc__label" for="<?php echo esc_attr( $uid ); ?>-r-daddress">
							<?php esc_html_e( 'Delivery full address', 'danport-delivery-rate-calculator' ); ?> <span class="ddrc__req" aria-hidden="true">*</span>
						</label>
						<input type="text" class="ddrc__input" id="<?php echo esc_attr( $uid ); ?>-r-daddress" name="delivery_address" required
							aria-describedby="<?php echo esc_attr( $uid ); ?>-e-delivery_address" />
						<p class="ddrc__error" id="<?php echo esc_attr( $uid ); ?>-e-delivery_address" data-ddrc-request-error="delivery_address" hidden></p>
					</div>

					<div class="ddrc__field">
						<label class="ddrc__label" for="<?php echo esc_attr( $uid ); ?>-r-wait">
							<?php esc_html_e( 'Anticipated wait time (minutes)', 'danport-delivery-rate-calculator' ); ?>
						</label>
						<input type="number" class="ddrc__input" id="<?php echo esc_attr( $uid ); ?>-r-wait" name="wait_minutes" min="0" step="1" inputmode="numeric" data-ddrc-request-wait />
						<p class="ddrc__help"><?php esc_html_e( 'Changing this updates the estimate above.', 'danport-delivery-rate-calculator' ); ?></p>
					</div>
				</div>

				<h3 class="ddrc-modal__section"><?php esc_html_e( 'Cargo', 'danport-delivery-rate-calculator' ); ?></h3>
				<div class="ddrc__field">
					<label class="ddrc__label" for="<?php echo esc_attr( $uid ); ?>-r-cargo">
						<?php esc_html_e( 'Cargo description', 'danport-delivery-rate-calculator' ); ?>
					</label>
					<textarea class="ddrc__input ddrc__textarea" id="<?php echo esc_attr( $uid ); ?>-r-cargo" name="cargo_description" rows="2" maxlength="2000"></textarea>
				</div>

				<div class="ddrc__field">
					<label class="ddrc__label" for="<?php echo esc_attr( $uid ); ?>-r-notes">
						<?php esc_html_e( 'Special instructions', 'danport-delivery-rate-calculator' ); ?>
					</label>
					<textarea class="ddrc__input ddrc__textarea" id="<?php echo esc_attr( $uid ); ?>-r-notes" name="special_instructions" rows="3" maxlength="2000"></textarea>
				</div>

				<div class="ddrc__field ddrc__field--check">
					<label class="ddrc__check" for="<?php echo esc_attr( $uid ); ?>-r-ack">
						<input type="checkbox" id="<?php echo esc_attr( $uid ); ?>-r-ack" name="acknowledge_estimate" value="1" required
							aria-describedby="<?php echo esc_attr( $uid ); ?>-e-acknowledge_estimate" />
						<span><?php esc_html_e( 'I understand this quote is an estimate and is not a confirmed booking or final price.', 'danport-delivery-rate-calculator' ); ?> <span class="ddrc__req" aria-hidden="true">*</span></span>
					</label>
					<p class="ddrc__error" id="<?php echo esc_attr( $uid ); ?>-e-acknowledge_estimate" data-ddrc-request-error="acknowledge_estimate" hidden></p>
				</div>

				<div class="ddrc__field ddrc__field--check">
					<label class="ddrc__check" for="<?php echo esc_attr( $uid ); ?>-r-privacy">
						<input type="checkbox" id="<?php echo esc_attr( $uid ); ?>-r-privacy" name="agree_privacy" value="1" required
							aria-describedby="<?php echo esc_attr( $uid ); ?>-e-agree_privacy" />
						<span>
							<?php
							if ( '' !== $ddrc_privacy_url ) {
								printf(
									/* translators: %s: link to the privacy policy */
									esc_html__( 'I agree to the %s and consent to being contacted about this request.', 'danport-delivery-rate-calculator' ),
									'<a href="' . esc_url( $ddrc_privacy_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $ddrc_privacy_text ) . '</a>'
								);
							} else {
								esc_html_e( 'I agree to the privacy policy and consent to being contacted about this request.', 'danport-delivery-rate-calculator' );
							}
							?>
							<span class="ddrc__req" aria-hidden="true">*</span>
						</span>
					</label>
					<p class="ddrc__error" id="<?php echo esc_attr( $uid ); ?>-e-agree_privacy" data-ddrc-request-error="agree_privacy" hidden></p>
				</div>

				<?php // Honeypot. Hidden from users and screen readers; bots fill it in. ?>
				<div class="ddrc__hp" aria-hidden="true">
					<label for="<?php echo esc_attr( $uid ); ?>-hp"><?php esc_html_e( 'Leave this field empty', 'danport-delivery-rate-calculator' ); ?></label>
					<input type="text" id="<?php echo esc_attr( $uid ); ?>-hp" name="ddrc_website" tabindex="-1" autocomplete="off" />
				</div>

				<footer class="ddrc-modal__footer">
					<button type="button" class="ddrc__button ddrc__button--ghost" data-ddrc-modal-close>
						<?php esc_html_e( 'Cancel', 'danport-delivery-rate-calculator' ); ?>
					</button>
					<button type="submit" class="ddrc__button ddrc__button--primary" data-ddrc-request-submit>
						<span data-ddrc-submit-text><?php esc_html_e( 'Send Delivery Request', 'danport-delivery-rate-calculator' ); ?></span>
					</button>
				</footer>
			</form>

			<div class="ddrc-modal__success" data-ddrc-request-success hidden>
				<h3><?php esc_html_e( 'Request received', 'danport-delivery-rate-calculator' ); ?></h3>
				<p data-ddrc-request-success-message></p>
				<p class="ddrc__help"><?php esc_html_e( 'This is a request for dispatch. Our team will contact you to confirm availability and final pricing.', 'danport-delivery-rate-calculator' ); ?></p>
				<button type="button" class="ddrc__button ddrc__button--primary" data-ddrc-modal-close>
					<?php esc_html_e( 'Close', 'danport-delivery-rate-calculator' ); ?>
				</button>
			</div>
		</div>
	</div>
</div>
