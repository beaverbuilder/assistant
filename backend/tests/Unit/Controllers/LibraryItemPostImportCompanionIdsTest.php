<?php
namespace FL\Assistant\Tests\Unit\Controllers;

use FL\Assistant\Tests\Unit\BaseTestCase;
use FL\Assistant\Controllers\Cloud\Libraries\LibraryItemPostController;
use FL\Assistant\Helpers\CompanionPostsHelper;

/**
 * Stands in for the post transformer, which needs the DI container.
 */
class CompanionIdsPostTransformer {

	public function transform( $post ) {
		return [ 'id' => $post->ID ];
	}
}

/**
 * Serves the library item from memory instead of the cloud.
 */
class CompanionIdsLibraryItemPostController extends LibraryItemPostController {

	public $library_item;

	public function __construct() {
		$this->posts = new CompanionIdsPostTransformer();
	}

	protected function get_library_item( $item_id ) {
		return $this->library_item;
	}
}

/**
 * The browser sends companion_ids back with each media import, so the import response has to carry them.
 */
class LibraryItemPostImportCompanionIdsTest extends BaseTestCase {

	const UUID_KEY = '_companion_uuid';

	private function post_fields( $title, $post_type ) {
		return [
			'comment_status' => 'closed',
			'menu_order'     => 0,
			'ping_status'    => 'closed',
			'post_content'   => '',
			'post_excerpt'   => '',
			'post_mime_type' => '',
			'post_name'      => sanitize_title( $title ),
			'post_title'     => $title,
			'post_type'      => $post_type,
		];
	}

	/**
	 * A controller whose library item is a page embedding one companion post.
	 */
	private function controller() {
		$companion = [
			'post'  => $this->post_fields( 'Brand system', 'post' ),
			'meta'  => [ self::UUID_KEY => [ 'abc-123' ] ],
			'terms' => [],
		];

		$controller               = new CompanionIdsLibraryItemPostController();
		$controller->library_item = json_decode(
			wp_json_encode(
				[
					'id'   => 7,
					'data' => [
						'post'  => $this->post_fields( 'Landing page', 'page' ),
						'meta'  => [ CompanionPostsHelper::META_KEY => [ CompanionPostsHelper::encode( [ $companion ] ) ] ],
						'terms' => [],
					],
				]
			)
		);

		return $controller;
	}

	private function import() {
		$request = new \WP_REST_Request( 'POST', '/fl-assistant/v1/posts/import_from_library' );
		$request->set_param( 'item', wp_json_encode( [ 'id' => 7 ] ) );

		return $this->controller()->import_from_library( $request )->get_data();
	}

	/**
	 * Lets the plain post type stand in for a library-portable companion type.
	 */
	private function allow_post_companions() {
		add_filter(
			'fl_assistant_post_types_library',
			function ( $types ) {
				return array_merge( $types, [ 'post' ] );
			}
		);
	}

	/**
	 * Reports a companion as present when a post already carries its UUID, as a plugin with a portable identity would.
	 */
	private function report_existing_by_uuid() {
		add_filter(
			'fl_assistant_library_companion_exists',
			function ( $exists, $item ) {
				$key = self::UUID_KEY;

				if ( ! isset( $item->data->meta->$key ) ) {
					return $exists;
				}

				return count( $this->find_by_uuid( $item->data->meta->$key[0] ) ) > 0;
			},
			10,
			2
		);
	}

	private function find_by_uuid( $uuid ) {
		return get_posts(
			[
				'post_type'  => 'post',
				'meta_key'   => self::UUID_KEY,
				'meta_value' => $uuid,
			]
		);
	}

	public function test_import_response_lists_the_companion_it_created() {
		$this->allow_post_companions();

		$response   = $this->import();
		$companions = $this->find_by_uuid( 'abc-123' );

		$this->assertCount( 1, $companions );
		$this->assertSame( 'page', get_post_type( $response['id'] ) );
		$this->assertSame( [ $companions[0]->ID ], $response['companion_ids'] );
	}

	public function test_import_response_has_no_companion_ids_when_the_companion_already_exists() {
		$this->allow_post_companions();
		$this->report_existing_by_uuid();
		$existing_id = self::factory()->post->create( [ 'post_title' => 'Brand system' ] );
		update_post_meta( $existing_id, self::UUID_KEY, 'abc-123' );

		$response = $this->import();

		$this->assertArrayHasKey( 'id', $response );
		$this->assertArrayNotHasKey( 'companion_ids', $response );
		$this->assertArrayNotHasKey( 'companion_errors', $response );
		$this->assertCount( 1, $this->find_by_uuid( 'abc-123' ) );
	}
}
