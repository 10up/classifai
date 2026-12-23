<?php
/**
 * Service definition for Usage Tracking
 *
 * @package Classifai
 */

namespace Classifai\Services;

/**
 * Usage Tracking Service.
 */
class UsageTracking extends Service {

	/**
	 * UsageTracking constructor.
	 */
	public function __construct() {
		parent::__construct(
			__( 'Usage Tracking', 'classifai' ),
			'usage_tracking',
			self::get_service_providers()
		);
	}

	/**
	 * Get service providers for Usage Tracking service.
	 *
	 * @return array<mixed>
	 */
	public static function get_service_providers(): array {

		/**
		 * Filter the service providers for Usage Tracking service.
		 *
		 * @since 3.8.0
		 * @hook classifai_usage_tracking_service_providers
		 *
		 * @param array $providers Array of available providers for the service.
		 *
		 * @return array The filtered available providers.
		 */
		return apply_filters(
			'classifai_usage_tracking_service_providers',
			array(
				'Classifai\Providers\OpenAI\UsageTracking',
			)
		);
	}
}
