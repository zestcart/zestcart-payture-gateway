<?php
/**
 * The Payture gateway.
 *
 * @package ZestCart\Payture
 */

declare( strict_types = 1 );

use ZestCart\Payments\Gateway;

defined( 'ABSPATH' ) || exit;

/**
 * Payture (InPay): card payments on Payture's payment page.
 *
 * Init opens a payment session and the shopper is redirected to /apim/Pay. Payment is
 * confirmed with PayStatus (State "Charged" for the order's amount), on return and whenever
 * Payture sends a notification; notifications aren't signed, so they only trigger that check.
 * Payture answers in XML attributes.
 */
final class ZestCart_Payture_Gateway extends Gateway {

	private const ORDER = '_payture_order_id';

	/**
	 * No extra hooks.
	 */
	public static function register(): void {}

	/**
	 * Stored on every order paid this way.
	 */
	public function id(): string {
		return 'payture';
	}

	/**
	 * Name at checkout.
	 */
	protected function default_title(): string {
		return __( 'Bank card (Payture)', 'payture-gateway' );
	}

	/**
	 * Line under the option.
	 */
	public function description(): string {
		return __( 'Pay by bank card on Payture’s secure page.', 'payture-gateway' );
	}

	/**
	 * Settings.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function fields(): array {
		return array(
			'host'     => array(
				'type'     => 'text',
				'label'    => __( 'Payture address', 'payture-gateway' ),
				'default'  => 'https://sandbox3.payture.com',
				'required' => true,
				'help'     => __( 'The host Payture gave you, for example https://sandbox3.payture.com for tests or https://secure.payture.com for real payments.', 'payture-gateway' ),
			),
			'key'      => array(
				'type'     => 'text',
				'label'    => __( 'Terminal key (Key)', 'payture-gateway' ),
				'required' => true,
				'help'     => __( 'The InPay terminal name Payture issued, for example Merchant.', 'payture-gateway' ),
			),
			'password' => array(
				'type'  => 'password',
				'label' => __( 'Terminal password', 'payture-gateway' ),
				'help'  => __( 'Needed for refunds from the order screen.', 'payture-gateway' ),
			),
		);
	}

	/**
	 * Extras.
	 *
	 * @return array<int, string>
	 */
	public function supports(): array {
		return array( 'refunds', 'webhooks' );
	}

	/**
	 * Roubles.
	 *
	 * @return array<int, string>
	 */
	public function currencies(): array {
		return array( 'RUB' );
	}

	/**
	 * Test badge.
	 */
	public function test_mode(): bool {
		return str_contains( (string) $this->option( 'host' ), 'sandbox' );
	}

	/**
	 * Only an https address.
	 *
	 * @param array<string, mixed> $values Values.
	 * @return array<string, string>
	 */
	public function validate_settings( array $values ): array {
		$host = (string) ( $values['host'] ?? '' );

		return '' !== $host && ! preg_match( '#^https://[a-z0-9.-]+$#i', untrailingslashit( $host ) )
			? array( 'host' => __( 'Enter the address as https://host, with nothing after the host name.', 'payture-gateway' ) )
			: array();
	}

	/**
	 * Opens a payment session and sends the shopper to it.
	 *
	 * @param array<string, mixed> $order Order.
	 * @return array<string, string>
	 */
	public function process( array $order ): array {
		$payture_order = 'zc-' . (int) $order['id'] . '-' . strtolower( wp_generate_password( 8, false ) );
		$amount        = (string) (int) $order['total'];
		/* translators: %s: order number. */
		$product = str_replace( array( ';', '=' ), ' ', sprintf( __( 'Order %s', 'payture-gateway' ), (string) $order['number'] ) );
		$data    = array(
			'SessionType' => 'Pay',
			'OrderId'     => $payture_order,
			'Amount'      => $amount,
			'Total'       => $this->decimal_amount( (int) $order['total'], 'RUB' ),
			'Product'     => $product,
			'Url'         => $this->return_url( $order ),
		);
		$pairs   = array();

		foreach ( $data as $k => $v ) {
			$pairs[] = $k . '=' . $v;
		}

		$xml = $this->call(
			'apim/Init',
			array(
				'Key'  => (string) $this->option( 'key' ),
				'Data' => implode( ';', $pairs ),
			)
		);

		if ( is_wp_error( $xml ) ) {
			return $this->failure( $xml->get_error_message() );
		}

		$session = (string) ( $xml['SessionId'] ?? '' );

		if ( 'True' !== ( $xml['Success'] ?? '' ) || '' === $session ) {
			return $this->failure( (string) ( $xml['ErrCode'] ?? __( 'no session', 'payture-gateway' ) ) );
		}

		zestcart()->orders->update_meta( (int) $order['id'], self::ORDER, $payture_order );

		return array(
			'status'    => 'pending',
			'redirect'  => $this->host() . 'apim/Pay?SessionId=' . rawurlencode( $session ),
			'reference' => $payture_order,
			/* translators: %s: Payture order id. */
			'note'      => sprintf( __( 'Payture session opened for %s.', 'payture-gateway' ), $payture_order ),
		);
	}

	/**
	 * The shopper is back: ask Payture.
	 *
	 * @param array<string, mixed> $order Order.
	 * @param array<string, mixed> $query Not trusted.
	 */
	public function handle_return( array $order, array $query ): void {
		unset( $query );
		$this->sync( $order );
	}

	/**
	 * Payture notification (address set up with Payture): checks the order's status.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_webhook( WP_REST_Request $request ) {
		$id = sanitize_text_field( (string) $request->get_param( 'OrderId' ) );

		if ( preg_match( '/^zc-(\d+)-[a-z0-9]+$/', $id, $m ) ) {
			$order = zestcart()->orders->find( (int) $m[1] );

			if ( $order && $order['payment_method'] === $this->id() && (string) zestcart()->orders->meta( (int) $order['id'], self::ORDER ) === $id ) {
				$this->sync( $order );
			}
		}

		return new WP_REST_Response( array( 'received' => true ) );
	}

	/**
	 * Refunds through Payture.
	 *
	 * @param array<string, mixed> $order  Order.
	 * @param int                  $amount Kopecks.
	 * @param string               $reason Reason.
	 * @return true|WP_Error
	 */
	public function process_refund( array $order, int $amount, string $reason ) {
		unset( $reason );
		$id = (string) zestcart()->orders->meta( (int) $order['id'], self::ORDER );

		if ( '' === $id || '' === (string) $this->option( 'password' ) ) {
			return new WP_Error( 'payture_cant_refund', __( 'Refunds need the terminal password in the Payture settings and a Payture payment on the order.', 'payture-gateway' ) );
		}

		$xml = $this->call(
			'apim/Refund',
			array(
				'Key'      => (string) $this->option( 'key' ),
				'Password' => (string) $this->option( 'password' ),
				'OrderId'  => $id,
				'Amount'   => (string) $amount,
			)
		);

		if ( is_wp_error( $xml ) ) {
			return $xml;
		}

		if ( 'True' !== ( $xml['Success'] ?? '' ) ) {
			/* translators: %s: Payture error code. */
			return new WP_Error( 'payture_refund_failed', sprintf( __( 'Payture refused the refund: %s', 'payture-gateway' ), (string) ( $xml['ErrCode'] ?? '' ) ) );
		}

		return true;
	}

	/**
	 * Marks the order paid when Payture reports it Charged for the full amount.
	 *
	 * @param array<string, mixed> $order Order.
	 */
	private function sync( array $order ): void {
		$id = (string) zestcart()->orders->meta( (int) $order['id'], self::ORDER );

		if ( '' === $id ) {
			return;
		}

		$xml = $this->call(
			'apim/PayStatus',
			array(
				'Key'     => (string) $this->option( 'key' ),
				'OrderId' => $id,
			)
		);

		if ( is_wp_error( $xml ) || 'True' !== ( $xml['Success'] ?? '' ) || 'Charged' !== ( $xml['State'] ?? '' ) ) {
			return;
		}

		if ( (int) ( $xml['Amount'] ?? -1 ) !== (int) $order['total'] ) {
			/* translators: %s: Payture order id. */
			zestcart()->orders->add_note( (int) $order['id'], sprintf( __( 'Payture order %s is charged, but the amount doesn’t match this order. It was not applied; check it in Payture.', 'payture-gateway' ), $id ) );
			return;
		}

		zestcart()->orders->payment_complete( (int) $order['id'], $id );
	}

	/**
	 * Calls Payture and returns the root element's attributes.
	 *
	 * @param string                $path Path.
	 * @param array<string, string> $form Form fields.
	 * @return array<string, string>|WP_Error
	 */
	private function call( string $path, array $form ) {
		$response = wp_remote_post(
			$this->host() . $path,
			array(
				'timeout' => 25,
				'body'    => $form,
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'payture_http', __( 'Couldn’t reach Payture. Please try again.', 'payture-gateway' ) );
		}

		$previous = libxml_use_internal_errors( true );
		$xml      = simplexml_load_string( (string) wp_remote_retrieve_body( $response ), 'SimpleXMLElement', LIBXML_NONET );
		libxml_use_internal_errors( $previous );

		if ( false === $xml ) {
			/* translators: %d: HTTP status. */
			return new WP_Error( 'payture_bad_answer', sprintf( __( 'Payture sent an unexpected answer (HTTP %d).', 'payture-gateway' ), (int) wp_remote_retrieve_response_code( $response ) ) );
		}

		$attributes = array();

		foreach ( $xml->attributes() ?? array() as $name => $value ) {
			$attributes[ (string) $name ] = (string) $value;
		}

		return $attributes;
	}

	/**
	 * Host with a trailing slash.
	 */
	private function host(): string {
		return trailingslashit( (string) $this->option( 'host' ) );
	}

	/**
	 * Failed process() result.
	 *
	 * @param string $note Technical reason.
	 * @return array<string, string>
	 */
	private function failure( string $note ): array {
		return array(
			'status'  => 'failed',
			/* translators: %s: technical reason. */
			'note'    => sprintf( __( 'Payture couldn’t start the payment: %s', 'payture-gateway' ), $note ),
			'message' => __( 'We couldn’t open the card payment page. You have not been charged. Please try again or choose another payment method.', 'payture-gateway' ),
		);
	}
}
