<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

use WPDesk\FPF\Free\Field\TemplateArgs;
use WPDesk\FPF\Free\Field\Type\FileType;
use WPDesk\FPF\Free\Service\TemplateFinder\TemplateFinder;
use WPDesk\FPF\Free\Service\TemplateFinder\Collections\TemplateCollection;
use WPDesk\FPF\Free\Block\Settings\BlockTemplateSettings;
use WPDesk\FPF\Free\Service\FieldsDisplayerInterface;
use VendorFPF\WPDesk\View\Renderer\Renderer;


class FPF_Product {

	/**
	 * Priority before default
	 */
	const HOOK_BEFORE_DEFAULT = 9;

	/**
	 * Priority after default
	 */
	const HOOK_AFTER_DEFAULT = 20;

	/**
	 * Is hook woocommerce_before_add_to_cart_button already fired?
	 *
	 * @var bool
	 */
	private $is_woocommerce_before_add_to_cart_button_fired = false;

	/**
	 * @var null|Flexible_Product_Fields_Plugin
	 */
	private $_plugin = null;

	/**
	 * @var FPF_Product_Fields|null
	 */
	private $_product_fields = null;

	/**
	 * Product price.
	 *
	 * @var FPF_Product_Price|null
	 */
	private $product_price = null;

	private TemplateFinder $template_finder;

	private $has_fpf_block = false;

	private FieldsDisplayerInterface $displayer;

	private Renderer $renderer;

	public function __construct(
		Flexible_Product_Fields_Plugin $plugin,
		FPF_Product_Fields $product_fields,
		FPF_Product_Price $product_price,
		Renderer $renderer
	) {
		$this->_plugin         = $plugin;
		$this->_product_fields = $product_fields;
		$this->product_price   = $product_price;
		$this->renderer        = $renderer;
		$this->template_finder = $this->_plugin->get_template_finder();
		$this->hooks();
	}

	/**
	 * Hooks.
	 */
	public function hooks() {

		add_action( 'woocommerce_before_add_to_cart_button', [ $this, 'woocommerce_before_add_to_cart_button' ] );
		add_action( 'woocommerce_after_add_to_cart_button', [ $this, 'woocommerce_after_add_to_cart_button' ] );

		add_filter( 'woocommerce_product_supports', [ $this, 'woocommerce_product_supports' ], 10, 3 );
	}

	public function get_template_finder(): TemplateFinder {
		return $this->template_finder;
	}

	public function set_displayer( FieldsDisplayerInterface $displayer ): void {
		$this->displayer = $displayer;
	}

	/**
	 * @param bool $supports
	 * @param string $feature
	 * @param WC_Product $product
	 *
	 * @return bool
	 */
	public function woocommerce_product_supports( $supports, $feature, $product ) {
		if ( 'ajax_add_to_cart' === $feature && $this->product_has_required_field( $product ) ) {
			$supports = false;
		}
		return $supports;
	}

	/**
	 * @param string $type
	 *
	 * @return array
	 * @internal
	 */
	public function get_field_type( $type ) {
		$ret         = [];
		$field_types = $this->_product_fields->get_field_types();
		foreach ( $field_types as $field_type ) {
			if ( $field_type['value'] == $type ) {
				return $field_type;
			}
		}
		return $ret;
	}

	/**
	 * @param WC_Product $product
	 *
	 * @return bool
	 */
	public function product_has_required_field( $product ): bool {
		if ( ! $product instanceof \WC_Product ) {
			return false;
		}

		$templates = $this->template_finder->find( $product );
		return $templates->has_required_fields();
	}

	/**
	 * Get translated fields for product.
	 * Titles and labels will be translated to current language.
	 *
	 * @param WC_Product $product
	 * @param bool|string $hook
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_translated_fields_for_product( $product, $hook = false, ?BlockTemplateSettings $block_settings = null ): array {
		if ( ! $product instanceof \WC_Product ) {
			return [];
		}

		$template_collection = $this->get_template_collection_for_product( $product, $hook, $block_settings );
		if ( $template_collection === null ) {
			return [];
		}

		return $template_collection->legacy_results();
	}

	/**
	 * Get translated fields for product.
	 * Titles and labels will be translated to current language.
	 *
	 * @param WC_Product $product
	 * @param bool|string $hook
	 */
	public function get_template_collection_for_product( $product, $hook = false, ?BlockTemplateSettings $block_settings = null ): ?TemplateCollection {
		if ( ! $product instanceof \WC_Product ) {
			return null;
		}

		if ( $block_settings === null ) {
			return $this->template_finder->find( $product, $hook );
		}

		$template_query      = $this->template_finder->get_template_query();
		$template_post       = $template_query->get_template_by_id( $block_settings->get_template_id() );
		$template_posts      = $template_post !== null ? [ $template_post ] : [];
		$template_collection = new TemplateCollection( $template_posts );

		if ( $block_settings->should_show_other_templates() ) {
			$templates = $this->template_finder->find( $product );
			$template_collection->merge( $templates );
		}

		$template_collection->init_fields( $this->_product_fields->get_field_types() );

		return $template_collection;
	}

	/**
	 * @param WC_Product $product
	 * @param BlockTemplateSettings|null $block_settings
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_logic_rules_for_product( $product, ?BlockTemplateSettings $block_settings = null ): array {
		$fields = $this->get_translated_fields_for_product( $product, false, $block_settings );
		$rules  = [];
		foreach ( $fields['fields'] as $field ) {
			if ( isset( $field['logic'] ) && $field['logic'] === '1' && isset( $field['logic_operator'] ) && isset( $field['logic_rules'] ) ) {
				$rules[ $field['id'] ]             = [];
				$rules[ $field['id'] ]['rules']    = $field['logic_rules'];
				$rules[ $field['id'] ]['operator'] = $field['logic_operator'];
			}
		}
		return $rules;
	}

	/**
	 * @param WC_Product $product
	 * @param bool|string $hook
	 *
	 * @return array<string, array<int, mixed>>
	 * @internal
	 */
	public function create_fields_for_product( $product, $hook, ?BlockTemplateSettings $block_settings = null ): array {
		$fields = $this->get_translated_fields_for_product( $product, $hook, $block_settings );
		foreach ( $fields['fields'] as $field ) {
			$fields['display_fields'][] = $this->create_field( $field, $product, is_string( $hook ) && $block_settings === null );
		}
		return $fields;
	}

	/**
	 * @param array $field
	 * @param WC_Product $product
	 * @param bool $allow_prefill Whether the caller allows request values for a classic product form.
	 *
	 * @return string
	 * @internal
	 */
	public function create_field( array $field, WC_Product $product, bool $allow_prefill = false ) {
		$field_type = $this->get_field_type( $field['type'] );

		// Use alternative template for date fields with range selection enabled
		if ( $field['type'] === 'fpfdate' && isset( $field['date_range_selection'] ) && $field['date_range_selection'] === '1' ) {
			$field_type['template_file'] = 'date-range';
		}

		$allow_prefill                   = $allow_prefill && $this->is_classic_product_form( $product );
		$field['_allow_request_prefill'] = $allow_prefill;
		$type                            = $field_type['type_object'];
		$template_vars                   = $type->get_field_template_vars( $field );
		if ( ! $allow_prefill && $type instanceof FileType ) {
			// Older PRO versions still read upload display values directly from POST.
			$template_vars['value_filenames']   = [];
			$template_vars['value_request_ids'] = [];
		}

		$template_vars['value'] = $allow_prefill && ! ( $type instanceof FileType ) ? $type->get_field_value( $field['id'], true ) : null;
		$template_vars['args']  = ( new TemplateArgs() )->parse_field_args(
			$field_type,
			$type,
			$field,
			$this->product_price,
			$product
		);

		return $this->renderer->render(
			'fields/' . $field_type['template_file'],
			$template_vars
		);
	}

	private function is_classic_product_form( WC_Product $product ): bool {
		// The add-to-cart button hooks are also fired by WooCommerce blocks.
		return is_singular( 'product' )
			&& get_queried_object_id() === $product->get_id()
			&& doing_action( 'woocommerce_single_product_summary' )
			&& ! doing_filter( 'the_content' )
			&& ! ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() )
			&& ! $this->is_rendering_block();
	}

	private function is_rendering_block(): bool {
		// The render_block filter runs after the block's render callback.
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Detect the active block render, without collecting arguments.
			if ( ( $frame['class'] ?? null ) === \WP_Block::class && $frame['function'] === 'render' ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @deprecated
	 */
	public function render_fields_before_add_to_cart( WC_Product $product ): string {
		ob_start();
		$this->displayer->display_fields_for_hook( $product, 'woocommerce_before_add_to_cart_button' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		return ob_get_clean();
	}

	/**
	 * @deprecated
	 */
	public function render_fields_after_add_to_cart( WC_Product $product ): string {
		ob_start();
		$this->displayer->display_fields_for_hook( $product, 'woocommerce_after_add_to_cart_button' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		return ob_get_clean();
	}

	/**
	 * @deprecated
	 */
	public function render_fields( WC_Product $product, BlockTemplateSettings $block_settings ): string {
		return $this->displayer->get_fields_for_block( $product, $block_settings );
	}

	/**
	 * Fired by woocommerce_after_add_to_cart_button hook.
	 */
	public function woocommerce_after_add_to_cart_button(): void {
		global $product;

		if ( ! $product instanceof \WC_Product ) {
			return;
		}

		if ( $this->has_fpf_block ) {
			return;
		}

		$this->displayer->display_fields_for_hook( $product, 'woocommerce_after_add_to_cart_button' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Fired by woocommerce_before_add_to_cart_button hook.
	 */
	public function woocommerce_before_add_to_cart_button(): void {
		/** Prevent display fields more than once. Action may be fired by other third party plugins, ie. Woocommerce Subscriptions */
		if ( $this->is_woocommerce_before_add_to_cart_button_fired ) {
			return;
		}

		$this->is_woocommerce_before_add_to_cart_button_fired = true;

		$this->has_fpf_block = $this->_plugin->has_block( 'fpf/template-selector' );
		if ( $this->has_fpf_block ) {
			return;
		}

		global $product;

		if ( ! $product instanceof \WC_Product ) {
			return;
		}

		$this->displayer->display_fields_for_hook( $product, 'woocommerce_before_add_to_cart_button' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	* @return array<string, mixed> The fields data with calculated price values and display values.
	*/
	public function get_fields_data( WC_Product $product, ?BlockTemplateSettings $block_settings = null ): array {
		$fields = $this->get_translated_fields_for_product( $product, false, $block_settings );

		foreach ( $fields['fields'] as $key => $field ) {
			$fields['fields'][ $key ] = $this->process_field_prices( $field, $product );

			if ( filter_var( $field['has_options'], FILTER_VALIDATE_BOOLEAN ) ) {
				$fields['fields'][ $key ]['options'] = $this->process_field_options_prices(
					$field,
					$product
				);
			}
		}

		return $fields['fields'];
	}

	/**
	 * Process prices for a single field.
	 *
	 * @param array<string, mixed> $field
	 * @param WC_Product $product
	 *
	 * @return array<string, mixed>
	 */
	private function process_field_prices( array $field, WC_Product $product ): array {
		$field['price_value'] = 0;

		if ( ! isset( $field['price_type'] ) ) {
			$field['price_type'] = 'fixed';
		}

		if ( ! filter_var( $field['has_price'], FILTER_VALIDATE_BOOLEAN ) ) {
			return $field;
		}

		$price            = $field['price'] ?? '';
		$calculation_type = $field['calculation_type'] ?? '';

		$processed_price = $this->get_processed_price_data( $price, $field['price_type'], $calculation_type, $product );

		if ( $processed_price !== null ) {
			$field['price_value']        = $processed_price['price_value'];
			$field['price_display']      = $processed_price['price_display'];
			$field['price_label_format'] = $this->get_price_label_format( $processed_price['price_value'], $field );
		}

		return $field;
	}

	/**
	* Process prices for field options.
	*
	* @param array<string, mixed> $field
	* @param WC_Product $product
	*
	* @return array<string, mixed>
	*/
	private function process_field_options_prices( array $field, WC_Product $product ): array {
		$options = $field['options'] ?? [];

		if ( ! filter_var( $field['has_price_in_options'], FILTER_VALIDATE_BOOLEAN ) ) {
			return $options;
		}

		$price_values = $field['price_values'] ?? [];

		foreach ( $options as $option_key => $option ) {
			// for backward compatibility (with our price label filter) lets also add the field id to the option data
			// this way the label can be filtered by the field id and not just the option value
			$option['id']           = $field['id'] ?? '';
			$options[ $option_key ] = $this->process_single_option_price(
				$option,
				$price_values,
				$product
			);
		}

		return $options;
	}

	/**
	 * Process price for a single option.
	 *
	 * @param array<string, mixed> $option
	 * @param array<string, mixed> $price_values
	 * @param WC_Product $product
	 *
	 * @return array<string, mixed>
	 */
	private function process_single_option_price(
		array $option,
		array $price_values,
		WC_Product $product
	): array {
		$option['price_value'] = 0;

		$option_value            = $option['value'] ?? null;
		$option_price_type       = $price_values[ $option_value ]['price_type'] ?? ( $option['price_type'] ?? '' );
		$option_price_value      = $price_values[ $option_value ]['price'] ?? ( $option['price'] ?? '' );
		$option_calculation_type = $price_values[ $option_value ]['calculation_type'] ?? ( $option['calculation_type'] ?? '' );

		$processed_price = $this->get_processed_price_data( $option_price_value, $option_price_type, $option_calculation_type, $product );

		if ( $processed_price !== null ) {
			$option['price_type']         = $option_price_type;
			$option['price']              = $option_price_value;
			$option['calculation_type']   = $option_calculation_type;
			$option['price_value']        = $processed_price['price_value'];
			$option['price_display']      = $processed_price['price_display'];
			$option['price_label_format'] = $this->get_price_label_format( $processed_price['price_value'], $option );
		}

		return $option;
	}

	/**
	 * Process price data based on provided settings.
	 *
	 * @param string      $price            Price value string.
	 * @param string      $price_type       Price type.
	 * @param string      $calculation_type Calculation type.
	 * @param WC_Product  $product          Product object.
	 * @return array{price_value: float, price_display: string}|null Processed price data or null if invalid.
	 */
	private function get_processed_price_data( string $price, string $price_type, string $calculation_type, WC_Product $product ): ?array {
		if ( ! $this->product_price->is_valid_pricing_settings( $price_type, $price, $calculation_type ) ) {
			return null;
		}

		$price_value = $this->product_price->calculate_price(
			(float) $price,
			$price_type,
			$product,
			$calculation_type
		);

		return [
			'price_value'   => $price_value,
			'price_display' => $this->product_price->prepare_price_to_display( $product, $price_value ),
		];
	}

	/**
	 * @param float $price_value
	 * @param array<string, mixed> $field
	 */
	private function get_price_label_format( float $price_value, array $field ): string {
		/**
		 * Filters the price label format.
		 *
		 * @param string $format The price label format.
		 * @param float  $price_value The price value.
		 * @param array<string, mixed> $field The field data.
		 */
		return apply_filters( 'flexible_product_fields/field_args/label_price', '(%s)', $price_value, $field );
	}

	public function get_product_price_data( WC_Product $product ): string {
		$tax_display_mode = get_option( 'woocommerce_tax_display_shop' );
		if ( $tax_display_mode === 'excl' ) {
			$product_price = wpdesk_get_price_excluding_tax( $product );
		} else {
			$product_price = wpdesk_get_price_including_tax( $product );
		}
		return (string) $product_price;
	}
}
