<?php

namespace FL\Assistant\Services;

use FL\Assistant\Data\Repository\PostsRepository;
use FL\Assistant\Helpers\JsonHelper;
use FL\Assistant\Helpers\MediaPathHelper;

class LibraryPostMedia {

	/**
	 * Returns the server paths to the images a set of posts reference, each once.
	 *
	 * @param \WP_Post[] $posts
	 * @return string[]
	 */
	public function get_image_paths( array $posts ): array {
		$paths = [];

		foreach ( $posts as $post ) {
			$paths = array_merge( $paths, $this->get_post_image_paths( $post ) );
		}

		return array_values( array_unique( $paths ) );
	}

	/**
	 * Returns the server paths to the images in a post's content and meta.
	 *
	 * @param \WP_Post $post
	 * @return string[]
	 */
	public function get_post_image_paths( $post ): array {
		$content = $post->post_content;
		$meta    = get_post_meta( $post->ID );

		// JSON content escapes its slashes, which hides the URLs from the string matcher.
		$content_paths = JsonHelper::is_string_json( $content )
			? MediaPathHelper::get_image_paths_from_data( json_decode( $content ) )
			: MediaPathHelper::get_image_paths_from_string( $content );
		$meta_paths    = $meta ? MediaPathHelper::get_image_paths_from_data( $meta ) : [];

		return array_unique( array_merge( $content_paths, $meta_paths ) );
	}

	/**
	 * Narrows client-sent post ids to the posts an import may have created as companions.
	 *
	 * @param mixed $ids
	 * @return int[]
	 */
	public function get_companion_ids( $ids ): array {
		$ids   = array_filter( array_map( 'absint', (array) $ids ) );
		$types = PostsRepository::get_library_post_types();

		return array_values(
			array_filter(
				$ids,
				function ( $id ) use ( $types ) {
					return in_array( get_post_type( $id ), $types, true );
				}
			)
		);
	}

	/**
	 * Points a post's content and meta at the imported copies of its attachments.
	 *
	 * @param int   $post_id
	 * @param array $imported Attachment data keyed by file name.
	 * @return void
	 */
	public function replace_attachment_urls( $post_id, $imported ) {
		$this->replace_attachment_urls_in_content( $post_id, $imported );
		$this->replace_attachment_urls_in_meta( $post_id, $imported );
	}

	/**
	 * Replaces the imported attachment urls in post content.
	 *
	 * @param int   $post_id
	 * @param array $imported
	 * @return void
	 */
	public function replace_attachment_urls_in_content( $post_id, $imported ) {
		$content = get_post_field( 'post_content', $post_id );

		if ( JsonHelper::is_string_json( $content ) ) {
			$data    = MediaPathHelper::replace_imported_attachment_urls_in_data( json_decode( $content ), $imported );
			$updated = wp_json_encode( $data );
		} else {
			$updated = MediaPathHelper::replace_imported_attachment_urls_in_string( $content, $imported );
		}

		if ( $updated === $content ) {
			return;
		}

		// wp_update_post() unslashes its input, which would strip the backslashes from JSON content.
		wp_update_post(
			wp_slash(
				[
					'ID'           => $post_id,
					'post_content' => $updated,
				]
			)
		);
	}

	/**
	 * Replaces the imported attachment urls in post meta.
	 *
	 * @param int   $post_id
	 * @param array $imported
	 * @return void
	 */
	public function replace_attachment_urls_in_meta( $post_id, $imported ) {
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
}
