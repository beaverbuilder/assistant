<?php

namespace FL\Assistant\Controllers\Cloud\Libraries;

use FL\Assistant\System\Contracts\ControllerAbstract;
use FL\Assistant\Data\Transformers\PostTransformer;
use FL\Assistant\Helpers\CompanionPostsHelper;
use FL\Assistant\Helpers\PreviewHelper;
use FL\Assistant\Helpers\JsonHelper;
use FL\Assistant\Helpers\MediaPathHelper;
use FL\Assistant\Helpers\ScreenshotHelper;
use FL\Assistant\Services\LibraryPostImporter;
use FL\Assistant\Services\MediaLibraryService;
use FL\Assistant\Clients\Cloud\CloudClient;

class LibraryItemPostController extends ControllerAbstract {

	protected $posts;

	/**
	 * Controller constructor.
	 *
	 * @return void
	 */
	public function __construct( PostTransformer $posts ) {
		$this->posts = $posts;
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {

		$this->route(
			'/posts/preview_library_post/',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'preview_library_post' ],
					'permission_callback' => function () {
						return current_user_can( 'edit_others_posts' );
					},
				],
			]
		);

		$this->route(
			'/posts/(?P<id>\d+)/library/(?P<library_id>\d+)',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'save_to_library' ],
					'args'                => [
						'id'         => [
							'required' => true,
							'type'     => 'number',
						],
						'library_id' => [
							'required' => true,
							'type'     => 'number',
						],
					],
					'permission_callback' => function () {
						return current_user_can( 'edit_others_posts' );
					},
				],
			]
		);

		$this->route(
			'/posts/(?P<id>\d+)/sync_to_library/(?P<item_id>\d+)',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'sync_to_library' ],
					'args'                => [
						'id'      => [
							'required' => true,
							'type'     => 'number',
						],
						'item_id' => [
							'required' => true,
							'type'     => 'number',
						],
					],
					'permission_callback' => function () {
						return current_user_can( 'edit_others_posts' );
					},
				],
			]
		);

		$this->route(
			'/posts/import_from_library/',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'import_from_library' ],
					'permission_callback' => function () {
						return current_user_can( 'edit_others_posts' );
					},
				],
			]
		);

		$this->route(
			'/posts/import_post_thumb_from_library/(?P<post_id>\d+)',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'import_post_thumb_from_library' ],
					'args'                => [
						'post_id' => [
							'required' => true,
							'type'     => 'number',
						],
					],
					'permission_callback' => function () {
						return current_user_can( 'edit_others_posts' );
					},
				],
			]
		);

		$this->route(
			'/posts/import_post_media_from_library/(?P<post_id>\d+)',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'import_post_media_from_library' ],
					'args'                => [
						'post_id' => [
							'required' => true,
							'type'     => 'number',
						],
					],
					'permission_callback' => function () {
						return current_user_can( 'edit_others_posts' );
					},
				],
			]
		);

		$this->route(
			'/posts/(?P<id>\d+)/sync_from_library/',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'sync_from_library' ],
					'args'                => [
						'id' => [
							'required' => true,
							'type'     => 'number',
						],
					],
					'permission_callback' => function () {
						return current_user_can( 'edit_others_posts' );
					},
				],
			]
		);
	}

	/**
	 * Handles previewing a post from a cloud library.
	 *
	 * @param object $request
	 * @return array
	 */
	public function preview_library_post( $request ) {
		$data = $request->get_param( 'item' );
		$item = $data ? json_decode( $data ) : null;

		if ( ! $item ) {
			return rest_ensure_response(
				[
					'error' => true,
				]
			);
		}

		$response = $this->fill_preview_copy( $request, $item );

		if ( isset( $response->data['error'] ) ) {
			return $response;
		}

		$post_id = $response->data['id'];

		wp_update_post(
			[
				'ID'          => $post_id,
				'post_status' => 'auto-draft',
			]
		);

		update_post_meta( $post_id, '_fl_asst_preview_library_item_id', $item->id );

		$this->replace_attachment_urls_with_cloud_urls( $item, $post_id );

		return rest_ensure_response(
			[
				'url' => PreviewHelper::get_post_preview_url( $post_id ),
			]
		);
	}

	/**
	 * Fills the preview copy of a library item, reusing the copy from an earlier preview when it still fits.
	 *
	 * @param object $request
	 * @param object $item
	 * @return \WP_REST_Response
	 */
	protected function fill_preview_copy( $request, $item ) {
		global $wpdb;

		$meta = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM $wpdb->postmeta
				WHERE meta_key = '_fl_asst_preview_library_item_id'
				AND meta_value = %s",
				$item->id
			)
		);

		if ( ! $meta ) {
			return $this->import_library_post( $request, true );
		}

		$request->set_param( 'id', $meta->post_id );
		$response      = $this->sync_from_library( $request );
		$is_stale_copy = isset( $response->data['error_code'] ) && 'post_type_mismatch' === $response->data['error_code'];

		if ( ! $is_stale_copy ) {
			return $response;
		}

		// A copy made before the item changed post type cannot be reused.
		$response = $this->import_library_post( $request, true );
		wp_delete_post( $meta->post_id, true );

		return $response;
	}

	/**
	 * Gets the data for saving to a library or updating a library item.
	 *
	 * @param object $request
	 * @param object $post
	 * @return array
	 */
	public function get_save_data( $request, $post ) {
		$companions = CompanionPostsHelper::collect( $post );
		$data       = [
			'name'      => $post->post_title,
			'type'      => 'post',
			'post_data' => $this->get_post_data( $post ),
			'media'     => [
				'attachments' => $this->get_post_image_paths( $post ),
			],
		];

		// Companions travel inside this item, so a copied or moved item keeps them.
		if ( $companions ) {
			$entries = array_map( [ $this, 'get_post_data' ], $companions );
			$data['post_data']['meta'][ CompanionPostsHelper::META_KEY ] = [ CompanionPostsHelper::encode( $entries ) ];
		}

		// Omit rather than fall back to HTML: the cloud's HTML screenshot path fails and clears the existing thumb (#530).
		if ( $request->get_param( 'screenshot' ) ) {
			$data['screenshot'] = $this->get_post_screenshot( $request, $post );
		}

		$thumbnail = get_attached_file( get_post_thumbnail_id( $post ) );

		if ($thumbnail) {
			$data['media']['thumb'] = $thumbnail;
		}

		return $data;
	}

	/**
	 * Gets the post, meta and terms a library item stores for a post.
	 *
	 * @param object $post
	 * @return array
	 */
	protected function get_post_data( $post ) {
		$meta = get_post_meta( $post->ID );

		unset( $meta[ CompanionPostsHelper::META_KEY ] );

		return [
			'post'  => [
				'comment_status' => $post->comment_status,
				'menu_order'     => $post->menu_order,
				'ping_status'    => $post->ping_status,
				'post_content'   => $post->post_content,
				'post_excerpt'   => $post->post_excerpt,
				'post_mime_type' => $post->post_mime_type,
				'post_name'      => $post->post_name,
				'post_title'     => $post->post_title,
				'post_type'      => $post->post_type,
			],
			'meta'  => $meta,
			'terms' => $this->get_post_terms( $post ),
		];
	}

	/**
	 * Saves a post to a cloud library.
	 *
	 * @param object $request
	 * @return array
	 */
	public function save_to_library( $request ) {
		$id = $request->get_param( 'id' );
		$library_id = $request->get_param( 'library_id' );
		$post = get_post( $id );
		$client = new CloudClient;

		$response = $client->libraries->create_item(
			$library_id,
			$this->get_save_data( $request, $post )
		);

		if (isset($response->success) && $response->success === false) {
			return new \WP_Error( 'API Error', $response->message, [ 'status' => 400 ] );
		}

		return $response;
	}

	/**
	 * Replaces a library post with a post on this site.
	 *
	 * @param object $request
	 * @return array
	 */
	public function sync_to_library( $request ) {
		$id = $request->get_param( 'id' );
		$item_id = $request->get_param( 'item_id' );
		$post = get_post( $id );
		$client = new CloudClient;
		$data = $this->get_save_data( $request, $post );

		$response = $client->libraries->update_item(
			$item_id,
			$data
		);

		if (isset($response->success) && $response->success === false) {
			return new \WP_Error( 'API Error', $response->message, [ 'status' => 400 ] );
		}

		return $response;
	}

	/**
	 * Imports a post from a library to the site.
	 *
	 * @param object $request
	 * @return array
	 */
	public function import_from_library( $request ) {
		return $this->import_library_post( $request, false );
	}

	/**
	 * Imports a library post. A preview always creates its own throwaway copy, without companions.
	 *
	 * @param object $request
	 * @param bool   $is_preview
	 * @return \WP_REST_Response
	 */
	protected function import_library_post( $request, $is_preview ) {
		$data = $request->get_param( 'item' );
		$item = $data ? json_decode( $data ) : null;

		if ( ! $item ) {
			return rest_ensure_response( [ 'error' => true ] );
		}

		$item = $this->get_library_item( $item->id );

		if ( ! $is_preview && $this->importer()->item_exists( $item ) ) {
			return rest_ensure_response( $this->get_already_exists_data( $item ) );
		}

		$result = $this->importer()->import_item( $item );

		if ( is_wp_error( $result ) ) {
			return rest_ensure_response( $this->get_import_error_data( $result ) );
		}

		$response = $this->posts->transform( get_post( $result ) );
		$errors   = $is_preview ? [] : $this->importer()->import_companions( $item );

		if ( $errors ) {
			$response['companion_errors'] = CompanionPostsHelper::report_errors( $errors );
		}

		return rest_ensure_response( $response );
	}

	/**
	 * Fetches a library item, with its post data, from the cloud.
	 *
	 * @param int $item_id
	 * @return object
	 */
	protected function get_library_item( $item_id ) {
		$client = new CloudClient;

		return $client->libraries->get_item( $item_id );
	}

	/**
	 * The response for an import that created nothing because the post is already on this site.
	 *
	 * @param object $item
	 * @return array
	 */
	protected function get_already_exists_data( $item ) {
		return [
			'already_exists' => true,
			'title'          => $item->data->post->post_title,
			'type'           => $item->data->post->post_type,
		];
	}

	/**
	 * Returns the importer that creates local posts from library items.
	 *
	 * @return LibraryPostImporter
	 */
	protected function importer() {
		return new LibraryPostImporter();
	}

	/**
	 * Maps a failed import to the error shape the client reads.
	 *
	 * @param \WP_Error $error
	 * @return array
	 */
	protected function get_import_error_data( $error ) {
		if ( 'post_type_not_registered' !== $error->get_error_code() ) {
			return [ 'error' => true ];
		}

		return [
			'error'      => true,
			'error_code' => 'post_type_not_registered',
			'post_type'  => $error->get_error_data()['post_type'],
		];
	}

	/**
	 * The response for a replace that wrote nothing because the item is another post type than the post.
	 *
	 * @param string $post_type
	 * @return array
	 */
	protected function get_post_type_mismatch_data( $post_type ) {
		return [
			'error'      => true,
			'error_code' => 'post_type_mismatch',
			'post_type'  => $post_type,
		];
	}

	/**
	 * Replaces a post on this site with a post from a library, unless their post types differ.
	 *
	 * @param object $request
	 * @return array
	 */
	public function sync_from_library( $request ) {
		$post_id = $request->get_param( 'id' );
		$data = $request->get_param( 'item' );
		$item = $data ? json_decode( $data ) : null;

		if ( ! $item ) {
			return rest_ensure_response(
				[
					'error' => true,
				]
			);
		}

		$item = $this->get_library_item( $item->id );
		$post_data = $item->data->post;
		$meta_data = $item->data->meta;
		$term_data = $item->data->terms;

		// The item's content and meta only make sense on a post of its own type.
		if ( get_post_type( $post_id ) !== $post_data->post_type ) {
			return rest_ensure_response( $this->get_post_type_mismatch_data( $post_data->post_type ) );
		}

		$updated = wp_update_post(
			[
				'ID'           => $post_id,
				'post_content' => $post_data->post_content,
			]
		);

		if ( is_wp_error( $updated ) ) {
			return rest_ensure_response(
				[
					'error' => true,
				]
			);
		}

		$this->import_post_meta_from_library( $post_id, $meta_data );
		$this->import_post_terms_from_library( $post_id, $term_data );
		$this->regenerate_builder_cache( $post_id, $item );

		return rest_ensure_response(
			$this->posts->transform(
				get_post( $post_id )
			)
		);
	}

	/**
	 * Imports meta for a library post to the site.
	 *
	 * @param int $post_id
	 * @param object $meta
	 * @return void
	 */
	public function import_post_meta_from_library( $post_id, $meta ) {
		$this->importer()->import_meta( $post_id, $meta );
	}

	/**
	 * Imports terms for a library post to the site.
	 *
	 * @param int $post_id
	 * @param array $terms
	 * @return void
	 */
	public function import_post_terms_from_library( $post_id, $terms ) {
		$this->importer()->import_terms( $post_id, $terms );
	}

	/**
	 * Returns an array of all terms for a post.
	 *
	 * @param object $post
	 * @return array
	 */
	public function get_post_terms( $post ) {
		$taxonomies = get_taxonomies( '', 'names' );
		$object_terms = wp_get_object_terms( $post->ID, $taxonomies );
		$terms = [];

		foreach ( $object_terms as $term ) {
			$terms[] = [
				'description' => $term->description,
				'name'        => $term->name,
				'slug'        => $term->slug,
				'taxonomy'    => $term->taxonomy,
			];
		}

		return $terms;
	}

	/**
	 * Returns the screenshot data for a post.
	 *
	 * @param object $request
	 * @param object $post
	 * @return array
	 */
	public function get_post_screenshot( $request, $post ) {
		$url = PreviewHelper::get_post_preview_url( $post );
		$url = add_query_arg( 'fl_asst_screenshot', '1', $url );
		return ScreenshotHelper::get_for_rest_request( $request, $url );
	}

	/**
	 * Imports the featured image for a post.
	 *
	 * @param object $request
	 * @return array
	 */
	public function import_post_thumb_from_library( $request ) {
		$post_id = $request->get_param( 'post_id' );
		$thumb = $request->get_param( 'thumb' );
		$service = new MediaLibraryService();

		if ( ! preg_match( '/screenshot\.(png|jpg|gif)/', $thumb['file_name'] ) ) {
			$response = $service->import_cloud_media( $thumb, $post_id );
			set_post_thumbnail( $post_id, $response['id'] );
		}

		return [ 'success' => true ];
	}

	/**
	 * Imports a media item for a post.
	 *
	 * @param object $request
	 * @return array
	 */
	public function import_post_media_from_library( $request ) {
		$post_id = $request->get_param( 'post_id' );
		$media = $request->get_param( 'media' );
		$service = new MediaLibraryService();

		$imported = [];
		$response = $service->import_cloud_media( $media, $post_id );
		$imported[ $media['file_name'] ] = wp_get_attachment_metadata( $response['id'] );
		$imported[ $media['file_name'] ]['id'] = $response['id'];

		$this->replace_imported_attachment_urls_in_content( $post_id, $imported );
		$this->replace_imported_attachment_urls_in_meta( $post_id, $imported );

		return [ 'success' => true ];
	}

	/**
	 * Replace attachment urls with urls from the cloud.
	 *
	 * @param object $item
	 * @param int $post_id
	 * @return void
	 */
	public function replace_attachment_urls_with_cloud_urls( $item, $post_id ) {
		if ( isset( $item->media->attachments ) ) {
			$imported = [];

			foreach ( $item->media->attachments as $attachment ) {
				$imported[ $attachment->file_name ] = $attachment;
			}

			$this->replace_imported_attachment_urls_in_content( $post_id, $imported );
			$this->replace_imported_attachment_urls_in_meta( $post_id, $imported );
		}
	}

	/**
	 * Replaces the imported attachment urls in post content.
	 *
	 * @param int $post_id
	 * @param array $imported
	 * @return void
	 */
	public function replace_imported_attachment_urls_in_content( $post_id, $imported ) {
		$content = get_post_field( 'post_content', $post_id );
		$content = MediaPathHelper::replace_imported_attachment_urls_in_string( $content, $imported );

		wp_update_post(
			[
				'ID'           => $post_id,
				'post_content' => $content,
			]
		);
	}

	/**
	 * Replaces the imported attachment urls in post meta.
	 *
	 * @param int $post_id
	 * @param array $imported
	 * @return void
	 */
	public function replace_imported_attachment_urls_in_meta( $post_id, $imported ) {
		global $wpdb;
		$meta = get_post_meta( $post_id );

		foreach ( $meta as $key => $val ) {
			$val = maybe_unserialize( $val[0] );

			if ( is_object( $val ) || is_array( $val ) ) {
				$val = MediaPathHelper::replace_imported_attachment_urls_in_data( $val, $imported );
			} elseif ( JsonHelper::is_string_json( $val ) ) {
				$val = json_decode( $val );
				$val = MediaPathHelper::replace_imported_attachment_urls_in_data( $val, $imported );
				$val = json_encode( $val );
			} else {
				$val = MediaPathHelper::replace_imported_attachment_urls_in_string( $val, $imported );
			}

			// update_post_meta() unslashes, which strips the escapes inside nested JSON such as ds_block_data.
			$wpdb->update(
				$wpdb->postmeta,
				[ 'meta_value' => maybe_serialize( $val ) ],
				[
					'post_id'  => $post_id,
					'meta_key' => $key,
				]
			);
		}

		clean_post_cache( $post_id );
	}

	/**
	 * Get the server paths to all images associated with a post.
	 *
	 * @param object $post
	 * @return array
	 */
	public function get_post_image_paths( $post ) {
		$content_paths = MediaPathHelper::get_image_paths_from_string( $post->post_content );
		$meta = get_post_meta( $post->ID );
		$meta_paths = [];

		if ( $meta && count( $meta ) > 0 ) {
			$meta_paths = MediaPathHelper::get_image_paths_from_data( $meta );
		}

		return array_unique( array_merge( $content_paths, $meta_paths ) );
	}

	/**
	 * Regenerate the asset cache for posts created with a builder.
	 *
	 * @param object $item
	 * @return void
	 */
	public function regenerate_builder_cache( $post_id, $item ) {
		$this->importer()->regenerate_builder_cache( $post_id, $item );
	}
}
