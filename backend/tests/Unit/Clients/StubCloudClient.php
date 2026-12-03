<?php
namespace FL\Assistant\Tests\Unit\Clients;

use FL\Assistant\Clients\Cloud\CloudClient;

/**
 * Answers every request with a canned decoded response and records the
 * routes it was asked for, so no request leaves the test.
 */
class StubCloudClient extends CloudClient {

	public $response;

	public $routes = [];

	public function request( $route, $args = [] ) {
		$this->routes[] = $route;
		return $this->response;
	}
}
