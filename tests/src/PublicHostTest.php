<?php
/**
 * RZP-07: is_public_host() accepts public IPv4 and IPv6 addresses and rejects
 * private/reserved ones.
 *
 * Tests that need a hostname (IPv6 via AAAA record, unresolvable hostname) perform a
 * real DNS lookup, so they only run when RZPWC_DNS_TESTS=1 is set. Everything else
 * uses IP literals and needs no network.
 *
 * @package rzp-woocommerce
 */

class PublicHostTest extends RzpwcTestCase {

	/**
	 * A public IPv4 literal is a public host.
	 *
	 * @return void
	 */
	public function test_public_ipv4_host_is_public() {
		$this->assertTrue( RZP_WC_Payment_Gateway::is_public_host( 'http://8.8.8.8/wc-api/rzp-webhook/' ) );
	}

	/**
	 * Private IPv4 ranges are not public.
	 *
	 * @dataProvider provide_non_public_urls
	 *
	 * @param string $url URL.
	 * @return void
	 */
	public function test_non_public_ipv4_hosts_are_rejected( $url ) {
		$this->assertFalse( RZP_WC_Payment_Gateway::is_public_host( $url ) );
	}

	/**
	 * Private, loopback and link-local IPv4 literals.
	 *
	 * @return array
	 */
	public function provide_non_public_urls() {
		return [
			'loopback'           => [ 'http://127.0.0.1/wc-api/rzp-webhook/' ],
			'private 10/8'       => [ 'http://10.0.0.7/wc-api/rzp-webhook/' ],
			'private 172.16/12'  => [ 'http://172.16.5.4/wc-api/rzp-webhook/' ],
			'private 192.168/16' => [ 'http://192.168.1.50/wc-api/rzp-webhook/' ],
			'link-local'         => [ 'http://169.254.1.1/wc-api/rzp-webhook/' ],
		];
	}

	/**
	 * A public IPv6 literal (bracketed in the URL) is a public host.
	 *
	 * @return void
	 */
	public function test_public_ipv6_literal_is_public() {
		$this->assertTrue( RZP_WC_Payment_Gateway::is_public_host( 'http://[2606:4700:4700::1111]/wc-api/rzp-webhook/' ) );
	}

	/**
	 * Loopback and private IPv6 literals are not public.
	 *
	 * @return void
	 */
	public function test_non_public_ipv6_literals_are_rejected() {
		$this->assertFalse( RZP_WC_Payment_Gateway::is_public_host( 'http://[::1]/wc-api/rzp-webhook/' ) );
		$this->assertFalse( RZP_WC_Payment_Gateway::is_public_host( 'http://[fe80::1]/wc-api/rzp-webhook/' ) );
		$this->assertFalse( RZP_WC_Payment_Gateway::is_public_host( 'http://[fd00::1]/wc-api/rzp-webhook/' ) );
	}

	/**
	 * A URL without a host is not a public host.
	 *
	 * @return void
	 */
	public function test_url_without_host_is_rejected() {
		$this->assertFalse( RZP_WC_Payment_Gateway::is_public_host( '' ) );
		$this->assertFalse( RZP_WC_Payment_Gateway::is_public_host( 'not a url' ) );
		$this->assertFalse( RZP_WC_Payment_Gateway::is_public_host( 'http:///path' ) );
	}

	/**
	 * A hostname that resolves to a public IPv6 (AAAA) address is public.
	 *
	 * @return void
	 */
	public function test_hostname_with_ipv6_address_is_public() {
		$this->require_dns();

		$this->assertTrue( RZP_WC_Payment_Gateway::is_public_host( 'http://ipv6.google.com/wc-api/rzp-webhook/' ) );
	}

	/**
	 * A hostname that does not resolve is not public.
	 *
	 * @return void
	 */
	public function test_unresolvable_hostname_is_rejected() {
		$this->require_dns();

		$this->assertFalse( RZP_WC_Payment_Gateway::is_public_host( 'http://rzpwc-no-such-host.invalid/wc-api/rzp-webhook/' ) );
	}

	/**
	 * Skip unless DNS lookups are allowed for this run.
	 *
	 * @return void
	 */
	private function require_dns() {
		if ( ! getenv( 'RZPWC_DNS_TESTS' ) ) {
			$this->markTestSkipped( 'Needs a real DNS lookup; run with RZPWC_DNS_TESTS=1 to include it.' );
		}
	}
}
