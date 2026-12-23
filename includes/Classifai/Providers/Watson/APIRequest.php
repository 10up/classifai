<?php
/**
 * APIRequest class is the low level class to make IBM Watson API.
 *
 * @package Classifai
 */

namespace Classifai\Providers\Watson;

use function Classifai\Providers\Watson\get_username;
use function Classifai\Providers\Watson\get_password;
use function Classifai\safe_wp_remote_get;
use function Classifai\safe_wp_remote_post;
use function Classifai\safe_wp_remote_request;

/**
 * APIRequest class is the low level class to make IBM Watson API
 * Requests. It uses constants declared in the config file for
 * authentication.
 *
 * The returned response is parsed into JSON and returned as an
 * associative array.
 *
 * Usage:
 *
 * $request = new APIRequest();
 * $request->post( $nlu_url, $options );
 */
class APIRequest {

	/**
	 * The Watson API username.
	 *
	 * @var string The Watson API username.
	 */
	public $username;

	/**
	 * The Watson API password.
	 *
	 * @var string The Watson API password.
	 */
	public $password;

	/**
	 * Adds authorization headers to the request options and makes an
	 * HTTP request. The result is parsed and returned if valid JSON.
	 *
	 * @param string       $url     The Watson API url.
	 * @param array<mixed> $options Additional query params.
	 * @return array<mixed>|\WP_Error
	 */
	public function request( string $url, array $options = array() ) {
		$this->add_headers( $options );

		$method = strtoupper( $options['method'] ?? 'GET' );

		if ( 'GET' === $method ) {
			return $this->get_result( safe_wp_remote_get( $url, $options ) );
		}

		if ( 'POST' === $method ) {
			return $this->get_result( safe_wp_remote_post( $url, $options ) );
		}

		// Fallback for other HTTP verbs.
		return $this->get_result( safe_wp_remote_request( $method, $url, $options ) );
	}

	/**
	 * Makes an authorized GET request and returns the parsed JSON
	 * response if valid.
	 *
	 * @param string       $url     The Watson API url.
	 * @param array<mixed> $options Additional query params.
	 * @return array<mixed>|\WP_Error
	 */
	public function get( string $url, array $options = array() ) {
		$this->add_headers( $options );
		return $this->get_result( safe_wp_remote_get( $url, $options ) );
	}

	/**
	 * Makes an authorized POST request and returns the parsed JSON
	 * response if valid.
	 *
	 * @param string       $url     The Watson API url.
	 * @param array<mixed> $options Additional query params.
	 * @return array<mixed>|\WP_Error
	 */
	public function post( string $url, array $options = array() ) {
		$this->add_headers( $options );
		return $this->get_result( safe_wp_remote_post( $url, $options ) );
	}

	/**
	 * Get results from the response.
	 *
	 * @param object $response The API response.
	 * @return array<mixed>|\WP_Error
	 */
	public function get_result( $response ) {
		if ( ! is_wp_error( $response ) ) {
			$body = wp_remote_retrieve_body( $response );
			$json = json_decode( $body, true );

			if ( json_last_error() === JSON_ERROR_NONE ) {
				if ( empty( $json['error'] ) ) {
					return $json;
				} else {
					return new \WP_Error( $json['code'], $json['error'] );
				}
			} else {
				return new \WP_Error( 'Invalid JSON: ' . json_last_error_msg(), $body );
			}
		} else {
			return $response;
		}
	}

	/**
	 * Get the Watson username.
	 *
	 * @return string $username.
	 */
	public function get_username(): string {
		if ( empty( $this->username ) ) {
			$this->username = get_username();
		}

		return $this->username;
	}

	/**
	 * Get the Watson API password.
	 *
	 * @return string
	 */
	public function get_password(): string {
		if ( empty( $this->password ) ) {
			$this->password = get_password();
		}

		return $this->password;
	}

	/**
	 * Get the auth header.
	 *
	 * @return string The header.
	 */
	public function get_auth_header(): string {
		return 'Basic ' . $this->get_auth_hash();
	}

	/**
	 * Get the auth hash.
	 *
	 * @return string The auth hash.
	 */
	public function get_auth_hash(): string {
		$username = $this->get_username();
		$password = $this->get_password();

		return base64_encode( $username . ':' . $password ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Add the headers.
	 *
	 * @param array<mixed> $options The header options, passed by reference.
	 *
	 * @return void
	 */
	public function add_headers( array &$options ) {
		if ( empty( $options['headers'] ) ) {
			$options['headers'] = array();
		}

		$options['headers']['Authorization'] = $this->get_auth_header();
		$options['headers']['Accept']        = 'application/json';
		$options['headers']['Content-Type']  = 'application/json';
	}
}
