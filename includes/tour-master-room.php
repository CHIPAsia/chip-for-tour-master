<?php

add_filter( 'goodlayers_room_chip_payment_form', 'chip_create_purchase_room', 10, 3 );

// Add AJAX handlers for new room payment methods
add_action( 'goodlayers_room_chip-fpx_payment_form', 'chip_fpx_create_purchase_room', 10, 3 );

add_action( 'goodlayers_room_chip-fpx-corporate_payment_form', 'chip_fpx_corporate_create_purchase_room', 10, 3 );

add_action( 'goodlayers_room_chip-card_payment_form', 'chip_card_create_purchase_room', 10, 3 );

add_action( 'goodlayers_room_chip-ewallet_payment_form', 'chip_ewallet_create_purchase_room', 10, 3 );

add_action( 'goodlayers_room_chip-atome_payment_form', 'chip_atome_create_purchase_room', 10, 3 );

add_action( 'goodlayers_room_chip-duitnow-qr_payment_form', 'chip_duitnow_qr_create_purchase_room', 10, 3 );
/**
 *
 * Create purchase for room order
 *
 * @psalm-suppress MissingNonceVerification
 *
 * @phpcs:disable WordPress.Security.NonceVerification
 */
function chip_create_purchase_room( $ret = '', $tid = '', $pay_full_amount = true ) {
	return chip_create_purchase_room_with_method( $ret, $tid, $pay_full_amount, 'chip', array() );
}

// FPX Room Payment Creation Function
if ( ! function_exists( 'chip_fpx_create_purchase_room' ) ) {
	function chip_fpx_create_purchase_room( $ret = '', $tid = '', $pay_full_amount = true ) {
		return chip_create_purchase_room_with_method( $ret, $tid, $pay_full_amount, 'chip-fpx', array( 'fpx' ) );
	}
}

// FPX Corporate Room Payment Creation Function
if ( ! function_exists( 'chip_fpx_corporate_create_purchase_room' ) ) {
	function chip_fpx_corporate_create_purchase_room( $ret = '', $tid = '', $pay_full_amount = true ) {
		return chip_create_purchase_room_with_method( $ret, $tid, $pay_full_amount, 'chip-fpx-corporate', array( 'fpx_b2b1' ) );
	}
}

// Card Room Payment Creation Function
if ( ! function_exists( 'chip_card_create_purchase_room' ) ) {
	function chip_card_create_purchase_room( $ret = '', $tid = '', $pay_full_amount = true ) {
		return chip_create_purchase_room_with_method( $ret, $tid, $pay_full_amount, 'chip-card', array( 'visa', 'mastercard', 'maestro' ) );
	}
}

// E-Wallet Room Payment Creation Function
if ( ! function_exists( 'chip_ewallet_create_purchase_room' ) ) {
	function chip_ewallet_create_purchase_room( $ret = '', $tid = '', $pay_full_amount = true ) {
		return chip_create_purchase_room_with_method( $ret, $tid, $pay_full_amount, 'chip-ewallet', array( 'razer_grabpay', 'shopee_pay', 'razer_tng', 'razer_maybankqr' ) );
	}
}

// Atome Room Payment Creation Function
if ( ! function_exists( 'chip_atome_create_purchase_room' ) ) {
	function chip_atome_create_purchase_room( $ret = '', $tid = '', $pay_full_amount = true ) {
		return chip_create_purchase_room_with_method( $ret, $tid, $pay_full_amount, 'chip-atome', array( 'razer_atome' ) );
	}
}

// DuitNow QR Room Payment Creation Function
if ( ! function_exists( 'chip_duitnow_qr_create_purchase_room' ) ) {
	function chip_duitnow_qr_create_purchase_room( $ret = '', $tid = '', $pay_full_amount = true ) {
		return chip_create_purchase_room_with_method( $ret, $tid, $pay_full_amount, 'chip-duitnow-qr', array( 'duitnow_qr' ) );
	}
}

// Generic function to create room purchase with specific payment method
if ( ! function_exists( 'chip_create_purchase_room_with_method' ) ) {
	function chip_create_purchase_room_with_method( $ret = '', $tid = '', $pay_full_amount = true, $method_key = 'chip', $payment_method_whitelist = array() ) {
		$timestamp = time();

		if ( ! empty( $tid ) ) {
			// prepare data.

			$lock = chip_tm_acquire_lock( 'room_' . $tid );
			if ( '' === $lock ) {
				return esc_html__( 'A payment is already being created for this booking. Please try again.', 'chip-for-tour-master' );
			}

			$form            = stripslashes_deep( $_POST['form'] );
			$pay_full_amount = empty( $form['pay_full_amount'] ) ? false : true;

			$secret_key = trim( tourmaster_get_option( 'room_payment', $method_key . '-secret-key', '' ) );
			$brand_id   = trim( tourmaster_get_option( 'room_payment', $method_key . '-brand-id', '' ) );

			global $wpdb;
			$sql           = "SELECT id, contact_info, total_price, payment_info, currency, order_status FROM {$wpdb->prefix}tourmaster_room_order ";
			$sql          .= $wpdb->prepare( 'WHERE id = %d', $tid );
			$order         = $wpdb->get_row( $sql );
			$contact_info  = json_decode( $order->contact_info, true );
			$payment_infos = empty( $order->payment_info ) ? array() : json_decode( $order->payment_info, true );
			$payment_infos = tourmaster_payment_info_format( $payment_infos, $order->order_status );

			if ( chip_tm_has_pending_payment( $payment_infos ) ) {
				return esc_html__( 'A payment is already in progress for this booking. Please wait before trying again.', 'chip-for-tour-master' );
			}

			$paid_payment_infos = chip_tm_paid_payment_infos( $payment_infos );

			$price = $order->total_price;
			if ( empty( $pay_full_amount ) ) {
				$deposit_info = tourmaster_room_get_deposit_info( $price, $paid_payment_infos );
				if ( ! empty( $deposit_info['deposit_amount'] ) ) {
					$price = $deposit_info['deposit_amount'];
				}
			} else {
				$paid_amount = 0;
				foreach ( $paid_payment_infos as $payment_info ) {
					$paid_amount += empty( $payment_info['amount'] ) ? 0 : floatval( $payment_info['amount'] );
				}
				$price = $price - $paid_amount;
			}

			$currency_code = strtoupper( tourmaster_get_option( 'general', 'currency-code', 'USD' ) );

			// apply currency
			if ( ! empty( $order->currency ) ) {
				$currency = json_decode( $order->currency, true );
				if ( ! empty( $currency ) ) {
					$currency_code = strtoupper( $currency['currency-code'] );
					$price         = $price * floatval( $currency['exchange-rate'] );
				}
			}

			if ( 'MYR' !== $currency_code ) {
				return sprintf( esc_html__( '%1$s is unsupported currency.', 'chip-for-tour-master' ), $currency_code );
			}

			if ( floatval( $price ) <= 0 ) {
				return esc_html__( 'Cannot retrieve pricing data, please try again.', 'chip-for-tour-master' );
			}

			$price = round( floatval( $price ) * 100 );

			$chip = new Chip_Travel_Tour_API( $secret_key, $brand_id );

			$send_params = array(
				'success_callback' => add_query_arg(
					array(
						'chip_tour_master' => 'callback_room_flow',
						'tid'              => $tid,
						'timestamp'        => $timestamp,
					),
					site_url( '/' )
				),
				'success_redirect' => add_query_arg(
					array(
						'chip_tour_master' => 'redirect_room_flow',
						'tid'              => $tid,
						'timestamp'        => $timestamp,
					),
					site_url( '/' )
				),
				'failure_redirect' => tourmaster_get_template_url( 'room-payment' ),
				'cancel_redirect'  => tourmaster_get_template_url( 'room-payment' ),
				'creator_agent'    => 'TourMaster: ' . CTM_MODULE_VERSION,
				'reference'        => $tid,
				'platform'         => 'api', // traveltour.
				'brand_id'         => $brand_id,
				'client'           => array(
					'email'     => $contact_info['email'],
					'full_name' => substr( $contact_info['first_name'] . ' ' . $contact_info['last_name'], 0, 30 ),
				),
				'purchase'         => array(
					'currency' => $currency_code,
					'products' => array(
						array(
							'name'  => substr( 'Room booking: #' . $order->id, 0, 256 ),
							'price' => $price,
						),
					),
				),
			);

			$process_fee = trim( tourmaster_get_option( 'room_payment', $method_key . '-processing-fee', 0 ) );
			$process_fee = absint( wp_unslash( $process_fee ) );

			// Add payment method whitelist if specified
			if ( ! empty( $payment_method_whitelist ) ) {
				// Resolve the whitelist so the DuitNow QR (duitnow_qr/dnqr) and
				// Shopee Pay (shopee_pay/razer_shopeepay) groups are sent as
				// whatever the merchant actually has, prioritizing modern keys.
				// Include the processing fee in the amount so method minimums
				// match the final purchase total.
				$payment_method_whitelist = $chip->resolve_duitnow_methods(
					$payment_method_whitelist,
					$currency_code,
					$price + round( $process_fee )
				);

				if ( empty( $payment_method_whitelist ) ) {
					chip_tm_release_lock( $lock );
					return esc_html__( 'The selected payment method is currently unavailable. Please choose another payment method.', 'chip-for-tour-master' );
				}

				$send_params['payment_method_whitelist'] = $payment_method_whitelist;
			}

			if ( $process_fee > 0 ) {
				$send_params['purchase']['products'][] = array(
					'name'  => esc_html__( 'Processing Fee', 'chip-for-tour-master' ),
					'price' => round( $process_fee ),
				);
			}

			$send_params = apply_filters( 'tourmaster_chip_payment_send_params_room', $send_params, $tid );

			$purchase = $chip->create_payment( $send_params );

			if ( ! array_key_exists( 'id', $purchase ) ) {
				return sprintf( esc_html__( 'Failed to create purchase. %s', 'chip-for-tour-master' ), wp_json_encode( $purchase, JSON_PRETTY_PRINT ) );
			}

			$payment_info = array(
				'id'             => $purchase['id'],
				'amount'         => $price / 100,
				'transaction_id' => $purchase['id'] . '-pending',
				'payment_method' => 'CHIP',
				'payment_status' => $purchase['status'],
				'timestamp'      => $timestamp,
				'method_key'     => $method_key, // Store the method key for status updates
			);

			// Cancel superseded unpaid CHIP attempts so they cannot be paid
			// twice, while keeping their entries for late callbacks.
			foreach ( $payment_infos as $existing_info ) {
				if ( is_array( $existing_info )
					&& isset( $existing_info['payment_method'], $existing_info['id'] )
					&& 'CHIP' === $existing_info['payment_method']
					&& ( ! isset( $existing_info['payment_status'] ) || 'paid' !== $existing_info['payment_status'] ) ) {
					$existing_method_key = isset( $existing_info['method_key'] ) ? $existing_info['method_key'] : 'chip';
					$existing_secret_key = trim( tourmaster_get_option( 'room_payment', $existing_method_key . '-secret-key', '' ) );
					$existing_brand_id   = trim( tourmaster_get_option( 'room_payment', $existing_method_key . '-brand-id', '' ) );
					$existing_chip       = new Chip_Travel_Tour_API( $existing_secret_key, $existing_brand_id );
					$cancel_result       = $existing_chip->cancel_payment( $existing_info['id'] );
					if ( ! is_array( $cancel_result ) || ! empty( $cancel_result['errors'] ) ) {
						continue;
					}
				}
			}

			$payment_infos[] = $payment_info;

			$wpdb->update(
				"{$wpdb->prefix}tourmaster_room_order",
				array(
					'payment_info' => wp_json_encode( $payment_infos ),
				),
				array( 'id' => $tid ),
				array( '%s' ),
				array( '%d' )
			);

			ob_start();
			?>
			<div class="gdlr-core-purchase-form">
				<div class="gdlr-core-purchase-form-title">
					<?php esc_html_e( 'Redirecting to payment page...', 'chip-for-tour-master' ); ?>
				</div>
				<div class="gdlr-core-purchase-form-content">
					<?php esc_html_e( 'Please wait while we redirect you to the payment page.', 'chip-for-tour-master' ); ?>
				</div>
				<script type="text/javascript">
					window.location.href = <?php echo wp_json_encode( esc_url_raw( $purchase['checkout_url'] ) ); ?>;
				</script>
			<?php
			$ret = ob_get_contents();
			ob_end_clean();

			chip_tm_release_lock( $lock );

			return $ret;
		}
	}
}

add_action( 'init', 'chip_redirect_room_status_update', 10, 0 );
function chip_redirect_room_status_update() {
	if ( ! isset( $_GET['chip_tour_master'] ) ) {
		return;
	}

	if ( $_GET['chip_tour_master'] !== 'redirect_room_flow' ) {
		return;
	}

	if ( ! isset( $_GET['timestamp'] ) ) {
		exit( 'No timestamp' );
	}

	$tid = preg_replace( '/[^0-9]/', '', $_GET['tid'] );
	$tid = absint( $tid );

	$lock = chip_tm_acquire_lock( 'room_' . $tid );
	if ( '' === $lock ) {
		status_header( 503 );
		exit( 'Retry' );
	}

	$success_redirect = add_query_arg(
		array(
			'tid'            => $tid,
			'step'           => 4,
			'payment_method' => 'paypal',
		),
		tourmaster_get_template_url( 'room-payment' )
	);

	global $wpdb;
	$sql   = "SELECT id, contact_info, total_price, payment_info, currency, order_status FROM {$wpdb->prefix}tourmaster_room_order ";
	$sql  .= $wpdb->prepare( 'WHERE id = %d', $tid );
	$order = $wpdb->get_row( $sql );

	if ( 'online-paid' === $order->order_status ) {
		wp_safe_redirect( $success_redirect );
		exit;
	}

	$payment_infos = json_decode( $order->payment_info, true );
	if ( empty( $payment_infos ) || ! is_array( $payment_infos ) ) {
		wp_safe_redirect( tourmaster_get_template_url( 'room-payment' ) );
		exit;
	}

	$payment_info = array();

	foreach ( $payment_infos as $key => $pinfo ) {
		if ( empty( $pinfo['transaction_id'] ) || empty( $pinfo['payment_method'] ) ) {
			continue;
		}

		if ( $pinfo['timestamp'] == $_GET['timestamp'] ) {
			$payment_info = $pinfo;
			break;
		}
	}

	if ( empty( $payment_info ) ) {
		wp_safe_redirect( tourmaster_get_template_url( 'room-payment' ) );
		exit;
	}

	if ( $payment_info['payment_method'] !== 'CHIP' ) {
		wp_safe_redirect( tourmaster_get_template_url( 'room-payment' ) );
		exit;
	}

	// Use the generic handler for all CHIP payment methods
	// The method_key is already stored in payment_info from when the purchase was created
	chip_handle_room_status_update( $payment_info, $tid, $order, true );
}

add_action( 'init', 'chip_callback_room_status_update', 10, 0 );
function chip_callback_room_status_update() {
	if ( ! isset( $_GET['chip_tour_master'] ) ) {
		return;
	}

	if ( 'callback_room_flow' !== $_GET['chip_tour_master'] ) {
		return;
	}

	if ( ! isset( $_GET['timestamp'] ) ) {
		exit( 'No timestamp' );
	}

	$tid = preg_replace( '/[^0-9]/', '', $_GET['tid'] );
	$tid = absint( $tid );

	global $wpdb;
	$sql   = "SELECT id, contact_info, total_price, payment_info, currency, order_status FROM {$wpdb->prefix}tourmaster_room_order ";
	$sql  .= $wpdb->prepare( 'WHERE id = %d', $tid );
	$order = $wpdb->get_row( $sql );

	if ( 'online-paid' === $order->order_status ) {
		exit;
	}

	$payment_infos = json_decode( $order->payment_info, true );
	if ( empty( $payment_infos ) || ! is_array( $payment_infos ) ) {
		exit;
	}

	$payment_info = array();

	foreach ( $payment_infos as $key => $pinfo ) {
		if ( empty( $pinfo['transaction_id'] ) || empty( $pinfo['payment_method'] ) ) {
			continue;
		}

		if ( absint( $_GET['timestamp'] ) == $pinfo['timestamp'] ) {
			$payment_info = $pinfo;
			break;
		}
	}

	if ( empty( $payment_info ) ) {
		exit;
	}

	if ( $payment_info['payment_method'] !== 'CHIP' ) {
		exit;
	}

	// The method_key is already stored in payment_info from when the purchase was created
	$method_key = isset( $payment_info['method_key'] ) ? $payment_info['method_key'] : 'chip';
	$secret_key = trim( tourmaster_get_option( 'room_payment', $method_key . '-secret-key', '' ) );
	$ten_secret_key = substr( $secret_key, 0, 10 );

	if ( empty( $public_key = get_option( 'chip_tm_' . $ten_secret_key ) ) ) {
		$chip       = new Chip_Travel_Tour_API( $secret_key, '' );
		$public_key = str_replace( '\n', "\n", $chip->public_key() );
		update_option( 'chip_tm_' . $ten_secret_key, $public_key );
	}

	$content = file_get_contents( 'php://input' );

	if ( openssl_verify( $content, base64_decode( $_SERVER['HTTP_X_SIGNATURE'] ), $public_key, 'sha256WithRSAEncryption' ) != 1 ) {
		exit( 'Invalid signature' );
	}

	$lock = chip_tm_acquire_lock( 'room_' . $tid );
	if ( '' === $lock ) {
		status_header( 503 );
		exit( 'Retry' );
	}

	// Re-read under the lock so a concurrent purchase creation cannot be
	// overwritten by this callback's snapshot.
	global $wpdb;
	$sql   = "SELECT id, contact_info, total_price, payment_info, currency, order_status FROM {$wpdb->prefix}tourmaster_room_order ";
	$sql  .= $wpdb->prepare( 'WHERE id = %d', $tid );
	$order = $wpdb->get_row( $sql );

	if ( 'online-paid' === $order->order_status ) {
		chip_tm_release_lock( $lock );
		exit;
	}

	$payment_infos = json_decode( $order->payment_info, true );
	if ( empty( $payment_infos ) || ! is_array( $payment_infos ) ) {
		chip_tm_release_lock( $lock );
		exit;
	}

	$payment_info = array();
	foreach ( $payment_infos as $pinfo ) {
		if ( ! is_array( $pinfo ) || empty( $pinfo['transaction_id'] ) || empty( $pinfo['payment_method'] ) ) {
			continue;
		}
		if ( absint( $_GET['timestamp'] ) == $pinfo['timestamp'] ) {
			$payment_info = $pinfo;
			break;
		}
	}

	if ( empty( $payment_info ) ) {
		chip_tm_release_lock( $lock );
		exit;
	}

	$purchase = json_decode( $content, true );

	if ( ! is_array( $purchase ) || empty( $purchase['status'] ) || 'paid' !== $purchase['status'] ) {
		exit;
	}

	if ( empty( $payment_info['id'] ) || empty( $purchase['id'] ) || (string) $payment_info['id'] !== (string) $purchase['id'] ) {
		exit( 'Purchase mismatch' );
	}

	// Handle callback specifically for webhook data
	$process_fee = trim( tourmaster_get_option( 'room_payment', $method_key . '-processing-fee', 0 ) );
	$process_fee = absint( wp_unslash( $process_fee ) ) / 100;
	
	$price = $purchase['payment']['amount'] / 100;
	$price = $price - $process_fee;

	if ( ! empty( $order->currency ) ) {
		$currency = json_decode( $order->currency, true );
		$price    = $price / floatval( $currency['exchange-rate'] );
	}

	$new_payment_info = array(
		'transaction_id'  => $purchase['id'],
		'amount'          => $price,
		'payment_method'  => $method_key,
		'payment_status'  => $purchase['status'],
		'submission_date' => current_time( 'mysql' ),
		'timestamp'       => time(),
	);

	foreach ( $payment_infos as $key => $value ) {
		if ( absint( $_GET['timestamp'] ) === $value['timestamp'] ) {
			unset( $payment_infos[ $key ] );
			break;
		}
	}

	$payment_infos = array_values( $payment_infos );

	$payment_infos[] = $new_payment_info;
	$paid_payment_infos = chip_tm_paid_payment_infos( $payment_infos );
	$order_status    = tourmaster_room_payment_order_status( $order->total_price, $paid_payment_infos, true );

	global $wpdb;
	$wpdb->update(
		"{$wpdb->prefix}tourmaster_room_order",
		array(
			'payment_info' => wp_json_encode( $payment_infos ),
			'order_status' => $order_status,
		),
		array( 'id' => $tid ),
		array( '%s', '%s' ),
		array( '%d' )
	);

	// send an email.
	if ( $order_status == 'deposit-paid' ) {
		tourmaster_room_mail_notification( 'deposit-payment-made-mail', $tid, '', array( 'custom' => $new_payment_info ) );
		tourmaster_room_mail_notification( 'admin-deposit-payment-made-mail', $tid, '', array( 'custom' => $new_payment_info ) );
	} elseif ( $order_status == 'approved' || $order_status == 'online-paid' ) {
		tourmaster_room_mail_notification( 'payment-made-mail', $tid, '', array( 'custom' => $new_payment_info ) );
		tourmaster_room_mail_notification( 'admin-online-payment-made-mail', $tid, '', array( 'custom' => $new_payment_info ) );
	}
	tourmaster_room_send_email_invoice( $tid );

	chip_tm_release_lock( $lock );

	exit( 'Callback success' );
}

// Generic status update function for room payments that determines which payment method was used
if ( ! function_exists( 'chip_handle_room_status_update' ) ) {
	function chip_handle_room_status_update( $payment_info, $tid, $order, $is_redirect = false ) {
		$method_key = isset( $payment_info['method_key'] ) ? $payment_info['method_key'] : 'chip';
		
		// Get the appropriate secret key and brand ID for the method
		$secret_key = trim( tourmaster_get_option( 'room_payment', $method_key . '-secret-key', '' ) );
		$brand_id   = trim( tourmaster_get_option( 'room_payment', $method_key . '-brand-id', '' ) );
		
		// Get processing fee for the specific method
		$process_fee = trim( tourmaster_get_option( 'room_payment', $method_key . '-processing-fee', 0 ) );
		$process_fee = absint( wp_unslash( $process_fee ) ) / 100;
		
		$chip     = new Chip_Travel_Tour_API( $secret_key, $brand_id );
		$purchase = $chip->get_payment( $payment_info['id'] );

		if ( $purchase['status'] !== 'paid' ) {
			if ( $is_redirect ) {
				wp_safe_redirect( tourmaster_get_template_url( 'room-payment' ) );
				exit;
			} else {
				exit;
			}
		}

		$price = $purchase['payment']['amount'] / 100;
		$price = $price - $process_fee;

		if ( ! empty( $order->currency ) ) {
			$currency = json_decode( $order->currency, true );
			$price    = $price / floatval( $currency['exchange-rate'] );
		}

		$new_payment_info = array(
			'transaction_id'  => $purchase['id'],
			'amount'          => $price,
			'payment_method'  => $method_key,
			'payment_status'  => $purchase['status'],
			'submission_date' => current_time( 'mysql' ),
			'timestamp'       => time(),
		);

		$payment_infos = json_decode( $order->payment_info, true );
		
		foreach ( $payment_infos as $key => $value ) {
			if ( $value['timestamp'] == $_GET['timestamp'] ) {
				unset( $payment_infos[ $key ] );
				break;
			}
		}

		$payment_infos = array_values( $payment_infos );

		$payment_infos[] = $new_payment_info;
		$paid_payment_infos = chip_tm_paid_payment_infos( $payment_infos );
		$order_status    = tourmaster_room_payment_order_status( $order->total_price, $paid_payment_infos, true );

		global $wpdb;
		$wpdb->update(
			"{$wpdb->prefix}tourmaster_room_order",
			array(
				'payment_info' => wp_json_encode( $payment_infos ),
				'order_status' => $order_status,
			),
			array( 'id' => $tid ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		// send an email.
		if ( $order_status == 'deposit-paid' ) {
			tourmaster_room_mail_notification( 'deposit-payment-made-mail', $tid, '', array( 'custom' => $new_payment_info ) );
			tourmaster_room_mail_notification( 'admin-deposit-payment-made-mail', $tid, '', array( 'custom' => $new_payment_info ) );
		} elseif ( $order_status == 'approved' || $order_status == 'online-paid' ) {
			tourmaster_room_mail_notification( 'payment-made-mail', $tid, '', array( 'custom' => $new_payment_info ) );
			tourmaster_room_mail_notification( 'admin-online-payment-made-mail', $tid, '', array( 'custom' => $new_payment_info ) );
		}
		tourmaster_room_send_email_invoice( $tid );

		if ( $is_redirect ) {
			$success_redirect = add_query_arg(
				array(
					'tid'            => $tid,
					'step'           => 4,
					'payment_method' => 'paypal',
				),
				tourmaster_get_template_url( 'room-payment' )
			);
			wp_safe_redirect( $success_redirect );
			exit;
		}
	}
}

add_filter( 'tourmaster_room_payment_methods', 'add_chip_to_room_payment_methods', 10, 1 );

/**
 * Add CHIP to room payment methods
 *
 * @param array $payments_title Payment method title.
 *
 * @return array
 */
function add_chip_to_room_payment_methods( $payments_title ) {

	$payment_method = tourmaster_get_option( 'payment', 'payment-method', array() );
	
	// Add all CHIP payment methods with configurable titles
	$chip_methods = array(
		'chip' => chip_get_payment_title( 'chip' ),
		'chip-fpx' => chip_get_payment_title( 'chip-fpx' ),
		'chip-fpx-corporate' => chip_get_payment_title( 'chip-fpx-corporate' ),
		'chip-card' => chip_get_payment_title( 'chip-card' ),
		'chip-ewallet' => chip_get_payment_title( 'chip-ewallet' ),
		'chip-atome' => chip_get_payment_title( 'chip-atome' ),
		'chip-duitnow-qr' => chip_get_payment_title( 'chip-duitnow-qr' ),
	);
	
	foreach ( $chip_methods as $method_key => $method_name ) {
		if ( in_array( $method_key, $payment_method, true ) ) {
			$payments_title[ $method_key ] = $method_name;
		}
	}

	return $payments_title;
}

add_filter( 'tourmaster_room_custom_payment_enable', 'chip_tm_room_custom_payment_enable', 10, 2 );

/**
 * Enable CHIP payment method
 *
 * @param bool   $status         Payment status.
 * @param string $payment_method Payment method.
 *
 * @return bool
 */
function chip_tm_room_custom_payment_enable( $status, $payment_method ) {
	if ( $status ) {
		return true;
	}
	
	// Check for all CHIP payment methods
	$chip_methods = array( 'chip', 'chip-fpx', 'chip-fpx-corporate', 'chip-card', 'chip-ewallet', 'chip-atome', 'chip-duitnow-qr' );
	foreach ( $chip_methods as $method ) {
		if ( in_array( $method, $payment_method, true ) ) {
			return true;
		}
	}
	
	return false;
}
