<?php

namespace WPDesk\FPF\Free\Service\TemplateFinder;

use FPF_Post_Type;
use VendorFPF\WPDesk\PluginBuilder\Plugin\Hookable;
use WP_Post;

/**
 * Invalidates template query results when a field group changes.
 */
class TemplateQueryCacheInvalidation implements Hookable {

	private TemplateQuery $template_query;

	public function __construct( TemplateQuery $template_query ) {
		$this->template_query = $template_query;
	}

	public function hooks(): void {
		\add_action( 'clean_post_cache', [ $this, 'invalidate_on_post_change' ], 10, 2 );
		\add_action( 'added_post_meta', [ $this, 'invalidate_on_meta_change' ], 10, 3 );
		\add_action( 'updated_post_meta', [ $this, 'invalidate_on_meta_change' ], 10, 3 );
		\add_action( 'deleted_post_meta', [ $this, 'invalidate_on_meta_change' ], 10, 3 );
	}

	public function invalidate_on_post_change( int $post_id, WP_Post $post ): void {
		if ( $post->post_type === FPF_Post_Type::POST_TYPE ) {
			$this->template_query->invalidate_cache();
		}
	}

	/**
	 * @param int|string|array<int, int|string> $meta_id Metadata ID(s) supplied by WordPress.
	 * @param int                              $post_id Post ID.
	 * @param string                           $meta_key Metadata key.
	 */
	public function invalidate_on_meta_change( $meta_id, int $post_id, string $meta_key ): void {
		if ( $meta_key === '_edit_lock' || $meta_key === '_edit_last' ) {
			return;
		}

		// A bulk deletion by meta key has no individual post ID.
		if ( $post_id === 0 || \get_post_type( $post_id ) === FPF_Post_Type::POST_TYPE ) {
			$this->template_query->invalidate_cache();
		}
	}
}
