<?php
namespace FL\Assistant\Tests\Unit\Services;

use FL\Assistant\Tests\Unit\BaseTestCase;
use FL\Assistant\Controllers\Cloud\Libraries\LibraryItemPostController;
use FL\Assistant\Helpers\CompanionPostsHelper;
use FL\Assistant\Helpers\MediaPathHelper;
use FL\Assistant\Services\LibraryPostImporter;
use FL\Assistant\Services\LibraryPostMedia;

/**
 * Builds the controller without the DI container; get_save_data() never
 * touches the injected transformer.
 */
class MediaLibraryItemPostController extends LibraryItemPostController {

	public function __construct() {} // phpcs:ignore
}

/**
 * Records that PHP unserialized it.
 */
class WakeupProbe {

	public static $woke = false;

	public function __wakeup() {
		self::$woke = true;
	}
}

class LibraryPostMediaTest extends BaseTestCase {

	private function upload_url( $file ) {
		return wp_get_upload_dir()['baseurl'] . '/' . $file;
	}

	private function upload_path( $file ) {
		return wp_get_upload_dir()['basedir'] . '/' . $file;
	}

	/**
	 * A companion whose content is JSON, the way a design system stores its CSS.
	 */
	private function create_json_companion( $file ) {
		$content = wp_json_encode( [ 'base' => '.hero{background:url(' . $this->upload_url( $file ) . ");}\n.a{color:red;}" ] );

		return self::factory()->post->create(
			[
				'post_title'   => 'Brand system',
				'post_content' => wp_slash( $content ),
			]
		);
	}

	private function imported( $file, $new_url ) {
		return [
			$file => [
				'url'   => $new_url,
				'sizes' => [],
			],
		];
	}

	public function test_save_data_attaches_images_only_a_companion_references() {
		$page_id      = self::factory()->post->create( [ 'post_type' => 'page' ] );
		$companion_id = $this->create_json_companion( 'pattern.png' );
		update_post_meta( $companion_id, '_logo', $this->upload_url( 'logo.png' ) );
		add_filter(
			'fl_assistant_library_companion_posts',
			function () use ( $companion_id ) {
				return [ get_post( $companion_id ) ];
			}
		);

		$request = new \WP_REST_Request( 'POST', '/fl-assistant/v1/posts/' . $page_id . '/library/1' );
		$data    = ( new MediaLibraryItemPostController() )->get_save_data( $request, get_post( $page_id ) );

		$this->assertSame(
			[ $this->upload_path( 'pattern.png' ), $this->upload_path( 'logo.png' ) ],
			$data['media']['attachments']
		);
	}

	public function test_image_paths_are_listed_once_across_posts() {
		$url   = $this->upload_url( 'shared.png' );
		$first = self::factory()->post->create( [ 'post_content' => '<img src="' . $url . '">' ] );
		$other = self::factory()->post->create( [ 'post_content' => '<img src="' . $url . '">' ] );

		$paths = ( new LibraryPostMedia() )->get_image_paths( [ get_post( $first ), get_post( $other ) ] );

		$this->assertSame( [ $this->upload_path( 'shared.png' ) ], $paths );
	}

	public function test_replace_rewrites_json_content_and_keeps_it_valid() {
		$post_id = $this->create_json_companion( 'pattern.png' );
		$new_url = 'http://destination.test/wp-content/uploads/pattern-1.png';

		( new LibraryPostMedia() )->replace_attachment_urls( $post_id, $this->imported( 'pattern.png', $new_url ) );

		$decoded = json_decode( get_post_field( 'post_content', $post_id ) );
		$this->assertSame( ".hero{background:url($new_url);}\n.a{color:red;}", $decoded->base );
	}

	public function test_replace_rewrites_meta() {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, '_logo', $this->upload_url( 'logo.png' ) );
		$new_url = 'http://destination.test/wp-content/uploads/logo-1.png';

		( new LibraryPostMedia() )->replace_attachment_urls( $post_id, $this->imported( 'logo.png', $new_url ) );

		$this->assertSame( $new_url, get_post_meta( $post_id, '_logo', true ) );
	}

	public function test_replace_keeps_each_value_of_a_repeated_meta_key() {
		$post_id = self::factory()->post->create();
		$new_url = 'http://destination.test/wp-content/uploads/one-1.png';
		add_post_meta( $post_id, '_gallery', $this->upload_url( 'one.png' ) );
		add_post_meta( $post_id, '_gallery', $this->upload_url( 'two.png' ) );
		add_post_meta( $post_id, '_gallery', 'plain text' );

		( new LibraryPostMedia() )->replace_attachment_urls_in_meta( $post_id, $this->imported( 'one.png', $new_url ) );

		$expected = [ $new_url, $this->upload_url( 'two.png' ), 'plain text' ];
		$this->assertSame( $expected, get_post_meta( $post_id, '_gallery' ) );
	}

	public function test_replace_rewrites_a_later_value_of_a_repeated_meta_key() {
		$post_id = self::factory()->post->create();
		$new_url = 'http://destination.test/wp-content/uploads/two-1.png';
		add_post_meta( $post_id, '_gallery', 'plain text' );
		add_post_meta( $post_id, '_gallery', $this->upload_url( 'two.png' ) );

		( new LibraryPostMedia() )->replace_attachment_urls_in_meta( $post_id, $this->imported( 'two.png', $new_url ) );

		$this->assertSame( [ 'plain text', $new_url ], get_post_meta( $post_id, '_gallery' ) );
	}

	public function test_replace_keeps_backslashes_in_plain_content() {
		$content = '<p>C:\\temp</p><img src="' . $this->upload_url( 'photo.png' ) . '">';
		$post_id = self::factory()->post->create( [ 'post_content' => wp_slash( $content ) ] );
		$new_url = 'http://destination.test/wp-content/uploads/photo-1.png';

		( new LibraryPostMedia() )->replace_attachment_urls_in_content( $post_id, $this->imported( 'photo.png', $new_url ) );

		$this->assertSame( '<p>C:\\temp</p><img src="' . $new_url . '">', get_post_field( 'post_content', $post_id ) );
	}

	public function test_json_content_is_never_unserialized() {
		WakeupProbe::$woke = false;
		$content           = wp_json_encode(
			[
				'payload' => serialize( new WakeupProbe() ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
				'base'    => 'url(' . $this->upload_url( 'pattern.png' ) . ')',
			]
		);
		$post_id           = self::factory()->post->create( [ 'post_content' => wp_slash( $content ) ] );

		$paths = ( new LibraryPostMedia() )->get_post_image_paths( get_post( $post_id ) );

		$this->assertFalse( WakeupProbe::$woke );
		$this->assertSame( [ $this->upload_path( 'pattern.png' ) ], $paths );
	}

	public function test_replace_leaves_json_alone_when_no_url_matches() {
		$content = "{\n  \"ratio\": 1.0,\n  \"src\": \"" . $this->upload_url( 'kept.png' ) . "\"\n}";
		$post_id = self::factory()->post->create( [ 'post_content' => wp_slash( $content ) ] );
		update_post_meta( $post_id, '_json', wp_slash( $content ) );

		( new LibraryPostMedia() )->replace_attachment_urls( $post_id, $this->imported( 'other.png', 'http://destination.test/other.png' ) );

		$this->assertSame( $content, get_post_field( 'post_content', $post_id ) );
		$this->assertSame( $content, get_post_meta( $post_id, '_json', true ) );
	}

	public function test_replace_keeps_serialized_scalar_meta_as_stored() {
		global $wpdb;
		$post_id = self::factory()->post->create();
		$wpdb->insert(
			$wpdb->postmeta,
			[
				'post_id'    => $post_id,
				'meta_key'   => '_flag',
				'meta_value' => 'b:0;',
			]
		);

		( new LibraryPostMedia() )->replace_attachment_urls_in_meta( $post_id, $this->imported( 'other.png', 'http://destination.test/other.png' ) );

		$stored = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM $wpdb->postmeta WHERE post_id = %d AND meta_key = '_flag'", $post_id ) );
		$this->assertSame( 'b:0;', $stored );
	}

	public function test_replace_keeps_double_serialized_meta_as_stored() {
		$post_id = self::factory()->post->create();
		$inner   = serialize( [ 'a' => 'b' ] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
		update_post_meta( $post_id, '_packed', $inner );

		( new LibraryPostMedia() )->replace_attachment_urls_in_meta( $post_id, $this->imported( 'other.png', 'http://destination.test/other.png' ) );

		$this->assertSame( $inner, get_post_meta( $post_id, '_packed', true ) );
	}

	public function test_meta_images_under_integer_keys_are_collected() {
		$urls = MediaPathHelper::get_image_urls_from_data( [ '_logo' => [ $this->upload_url( 'logo.png' ) ] ] );

		$this->assertSame( [ $this->upload_url( 'logo.png' ) ], $urls );
	}

	public function test_media_import_rewrites_the_companions_it_is_given() {
		register_post_type( 'fl-design-system' );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$file = wp_get_upload_dir()['basedir'] . '/pattern.png';
		file_put_contents( $file, 'not really a png' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$attachment_id = self::factory()->attachment->create_object( $file, 0, [ 'post_name' => 'pattern' ] );
		wp_update_attachment_metadata( $attachment_id, [ 'sizes' => [] ] );
		$source_url    = 'http://source.test/wp-content/uploads/pattern.png';
		$page_id       = self::factory()->post->create( [ 'post_type' => 'page' ] );
		$companion_id  = self::factory()->post->create(
			[
				'post_type'    => 'fl-design-system',
				'post_content' => wp_slash( wp_json_encode( [ 'base' => "url($source_url)" ] ) ),
			]
		);
		$request       = new \WP_REST_Request( 'POST', '/fl-assistant/v1/posts/import_post_media_from_library/' . $page_id );
		$request->set_param( 'post_id', $page_id );
		$request->set_param( 'companions', [ $companion_id ] );
		// A file with this name and hash is already in the media library, so nothing is downloaded.
		$request->set_param(
			'media',
			[
				'file_name'   => 'pattern.png',
				'upload_hash' => sha1_file( $file ),
			]
		);

		( new MediaLibraryItemPostController() )->import_post_media_from_library( $request );
		unlink( $file );

		$decoded = json_decode( get_post_field( 'post_content', $companion_id ) );
		$this->assertSame( 'url(' . wp_get_attachment_url( $attachment_id ) . ')', $decoded->base );
	}

	public function test_companion_ids_keep_only_library_post_types() {
		register_post_type( 'fl-design-system' );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$companion_id = self::factory()->post->create( [ 'post_type' => 'fl-design-system' ] );
		$page_id      = self::factory()->post->create( [ 'post_type' => 'page' ] );

		$ids = ( new LibraryPostMedia() )->get_companion_ids( [ (string) $companion_id, $page_id, 'nope', 0 ] );

		$this->assertSame( [ $companion_id ], $ids );
		$this->assertSame( [], ( new LibraryPostMedia() )->get_companion_ids( null ) );
	}

	public function test_companion_ids_drop_posts_the_user_cannot_edit() {
		register_post_type( 'fl-design-system' );
		$companion_id = self::factory()->post->create( [ 'post_type' => 'fl-design-system' ] );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );

		$this->assertSame( [], ( new LibraryPostMedia() )->get_companion_ids( [ $companion_id ] ) );
	}

	public function test_import_reports_the_companions_it_created() {
		register_post_type( 'fl-design-system' );
		$entry = [
			'post'  => [
				'comment_status' => 'closed',
				'menu_order'     => 0,
				'ping_status'    => 'closed',
				'post_content'   => '',
				'post_excerpt'   => '',
				'post_mime_type' => '',
				'post_name'      => 'brand-system',
				'post_title'     => 'Brand system',
				'post_type'      => 'fl-design-system',
			],
			'meta'  => [],
			'terms' => [],
		];
		$item  = json_decode(
			wp_json_encode(
				[
					'data' => [
						'meta' => [ CompanionPostsHelper::META_KEY => [ CompanionPostsHelper::encode( [ $entry, $entry ] ) ] ],
					],
				]
			)
		);
		// Report the second companion as already on the site.
		$calls = 0;
		add_filter(
			'fl_assistant_library_companion_exists',
			function () use ( &$calls ) {
				return ++$calls > 1;
			}
		);

		$result = ( new LibraryPostImporter() )->import_companion_posts( $item );

		$this->assertCount( 1, $result['ids'] );
		$this->assertSame( 'fl-design-system', get_post_type( $result['ids'][0] ) );
		$this->assertSame( [], $result['errors'] );
	}
}
