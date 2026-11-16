<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NC_Frontend {

	public function __construct() {
		add_filter( 'woocommerce_product_get_cross_sell_ids', [ $this, 'exclude_self_from_ids' ], 20, 2 );
		add_filter( 'woocommerce_product_get_upsell_ids', [ $this, 'exclude_self_from_ids' ], 20, 2 );

		add_action( 'wp', [ $this, 'bind_dynamic_hook' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'register_frontend_assets' ] );

		add_shortcode( 'neurocross_products', [ $this, 'shortcode_output' ] );
	}

	public static function detect_theme_profile() {
		$theme    = wp_get_theme();
		$template = strtolower( $theme->get_template() );
		$name     = $theme->get( 'Name' );

		$profiles = [
			'woodmart' => [
				'label'         => 'WoodMart',
				'hook'          => 'woocommerce_after_single_product_summary',
				'priority'      => 18,
				'list_selector' => '.products, .wd-products',
			],
			'astra' => [
				'label'         => 'Astra',
				'hook'          => 'woocommerce_after_single_product_summary',
				'priority'      => 15,
				'list_selector' => 'ul.products',
			],
			'oceanwp' => [
				'label'         => 'OceanWP',
				'hook'          => 'woocommerce_after_single_product_summary',
				'priority'      => 18,
				'list_selector' => 'ul.products',
			],
			'blocksy' => [
				'label'         => 'Blocksy',
				'hook'          => 'woocommerce_after_single_product_summary',
				'priority'      => 20,
				'list_selector' => 'ul.products, .products',
			],
			'flatsome' => [
				'label'         => 'Flatsome',
				'hook'          => 'woocommerce_after_single_product_summary',
				'priority'      => 15,
				'list_selector' => '.products',
			],
		];

		foreach ( $profiles as $slug => $data ) {
			if ( false !== strpos( $template, $slug ) || false !== stripos( $name, $slug ) ) {
				$data['slug']          = $slug;
				$data['detected_name'] = $name;
				return $data;
			}
		}

		return [
			'slug'          => $template,
			'detected_name' => $name ?: __( 'Стандартная тема WooCommerce', 'neurocross-ai' ),
			'label'         => $name ?: __( 'Стандартная тема WooCommerce', 'neurocross-ai' ),
			'hook'          => 'woocommerce_after_single_product_summary',
			'priority'      => 18,
			'list_selector' => 'ul.products, .products',
		];
	}

	public function register_frontend_assets() {
		wp_register_style( 'neurocross-swiper', 'https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css', [], '11.1.0' );
		wp_register_script( 'neurocross-swiper', 'https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js', [], '11.1.0', true );
	}

	public function bind_dynamic_hook() {
		$settings = get_option( 'neurocross_settings', [] );
		if ( empty( $settings['show_on_single'] ) ) {
			return;
		}

		$profile  = self::detect_theme_profile();
		$hook     = ! empty( $settings['display_hook'] ) && 'auto_theme' !== $settings['display_hook'] ? $settings['display_hook'] : $profile['hook'];
		$priority = ! empty( $settings['display_priority'] ) ? (int) $settings['display_priority'] : (int) $profile['priority'];

		add_action( $hook, [ $this, 'render_single_product_block' ], $priority );
	}

	public function exclude_self_from_ids( $ids, $product ) {
		if ( ! is_array( $ids ) || empty( $ids ) ) {
			return [];
		}
		$current_id = $product->get_id();
		return array_values( array_diff( array_map( 'intval', $ids ), [ (int) $current_id ] ) );
	}

	public function render_single_product_block() {
		$settings = get_option( 'neurocross_settings', [] );
		global $product;
		if ( ! $product instanceof WC_Product ) {
			$product = wc_get_product( get_the_ID() );
		}
		if ( ! $product instanceof WC_Product ) {
			return;
		}

		echo $this->get_products_html( [
			'id'           => $product->get_id(),
			'title'        => $settings['block_title'] ?? __( 'С этим товаром покупают', 'neurocross-ai' ),
			'limit'        => (int) ( $settings['max_items'] ?? 5 ),
			'columns'      => (int) ( $settings['columns'] ?? 4 ),
			'layout'       => $settings['display_layout'] ?? 'slider',
			'source'       => $settings['display_source'] ?? 'auto',
			'arrow_color'  => $settings['arrow_color'] ?? '#ffffff',
			'arrow_bg'     => $settings['arrow_bg'] ?? '#0f172a',
			'arrow_size'   => (int) ( $settings['arrow_size'] ?? 18 ),
			'arrow_pad'    => (int) ( $settings['arrow_pad'] ?? 12 ),
			'arrow_radius' => (int) ( $settings['arrow_radius'] ?? 50 ),
		] );
	}

	public function shortcode_output( $atts ) {
		$settings = get_option( 'neurocross_settings', [] );
		$atts     = shortcode_atts( [
			'id'           => get_the_ID(),
			'title'        => $settings['block_title'] ?? __( 'С этим товаром покупают', 'neurocross-ai' ),
			'limit'        => (int) ( $settings['max_items'] ?? 5 ),
			'columns'      => (int) ( $settings['columns'] ?? 4 ),
			'layout'       => $settings['display_layout'] ?? 'slider',
			'source'       => $settings['display_source'] ?? 'auto',
			'arrow_color'  => $settings['arrow_color'] ?? '#ffffff',
			'arrow_bg'     => $settings['arrow_bg'] ?? '#0f172a',
			'arrow_size'   => (int) ( $settings['arrow_size'] ?? 18 ),
			'arrow_pad'    => (int) ( $settings['arrow_pad'] ?? 12 ),
			'arrow_radius' => (int) ( $settings['arrow_radius'] ?? 50 ),
		], $atts, 'neurocross_products' );

		return $this->get_products_html( $atts );
	}

	private function get_products_html( $args_in ) {
		$product_id = (int) ( $args_in['id'] ?? get_the_ID() );
		$product    = wc_get_product( $product_id );
		if ( ! $product ) {
			return '';
		}

		$source     = $args_in['source'] ?? 'auto';
		$linked_ids = [];

		if ( 'crosssells' === $source ) {
			$linked_ids = $product->get_cross_sell_ids();
		} elseif ( 'upsells' === $source ) {
			$linked_ids = $product->get_upsell_ids();
		} else {
			$linked_ids = array_unique( array_merge( $product->get_cross_sell_ids(), $product->get_upsell_ids() ) );
		}

		$linked_ids = array_values( array_diff( array_map( 'intval', (array) $linked_ids ), [ $product_id ] ) );
		if ( empty( $linked_ids ) ) {
			return '';
		}

		$limit      = max( 1, (int) ( $args_in['limit'] ?? 5 ) );
		$columns    = max( 1, min( 6, (int) ( $args_in['columns'] ?? 4 ) ) );
		$layout     = ( 'grid' === ( $args_in['layout'] ?? 'slider' ) ) ? 'grid' : 'slider';
		$title      = $args_in['title'] ?? '';
		$linked_ids = array_slice( $linked_ids, 0, $limit );

		$query_args = [
			'post_type'           => 'product',
			'ignore_sticky_posts' => 1,
			'no_found_rows'       => 1,
			'posts_per_page'      => $limit,
			'post__in'            => $linked_ids,
			'post__not_in'        => [ $product_id ],
			'orderby'             => 'post__in',
		];

		$products = new WP_Query( $query_args );
		if ( ! $products->have_posts() ) {
			return '';
		}

		$uid          = 'nc-block-' . wp_rand( 1000, 99999 );
		$arrow_color  = sanitize_hex_color( $args_in['arrow_color'] ?? '#ffffff' ) ?: '#ffffff';
		$arrow_bg     = sanitize_hex_color( $args_in['arrow_bg'] ?? '#0f172a' ) ?: '#0f172a';
		$arrow_size   = max( 10, min( 48, (int) ( $args_in['arrow_size'] ?? 18 ) ) );
		$arrow_pad    = max( 4, min( 40, (int) ( $args_in['arrow_pad'] ?? 12 ) ) );
		$arrow_radius = max( 0, min( 100, (int) ( $args_in['arrow_radius'] ?? 50 ) ) );
		$btn_dim      = $arrow_size + ( $arrow_pad * 2 );

		$settings      = get_option( 'neurocross_settings', [] );
		$profile       = self::detect_theme_profile();
		$list_selector = ! empty( $settings['theme_list_selector'] ) ? $settings['theme_list_selector'] : $profile['list_selector'];

		if ( 'slider' === $layout ) {
			wp_enqueue_style( 'neurocross-swiper' );
			wp_enqueue_script( 'neurocross-swiper' );
		}

		ob_start();
		?>
		<section id="<?php echo esc_attr( $uid ); ?>" class="neurocross-section related products nc-layout-<?php echo esc_attr( $layout ); ?>"
			data-columns="<?php echo esc_attr( $columns ); ?>"
			data-list-selector="<?php echo esc_attr( $list_selector ); ?>"
			style="--nc-arrow-color:<?php echo esc_attr( $arrow_color ); ?>; --nc-arrow-bg:<?php echo esc_attr( $arrow_bg ); ?>; --nc-arrow-size:<?php echo esc_attr( $arrow_size ); ?>px; --nc-arrow-pad:<?php echo esc_attr( $arrow_pad ); ?>px; --nc-arrow-radius:<?php echo esc_attr( $arrow_radius ); ?>px; --nc-btn-dim:<?php echo esc_attr( $btn_dim ); ?>px; position:relative; margin: 30px 0; clear:both;">
			
			<div class="nc-front-head" style="display:flex; justify-content:space-between; align-items:center; gap:15px; margin-bottom:18px;">
				<?php if ( ! empty( $title ) ) : ?>
					<h2 class="neurocross-title" style="margin:0;"><?php echo esc_html( $title ); ?></h2>
				<?php endif; ?>

				<?php if ( 'slider' === $layout ) : ?>
					<div class="nc-swiper-nav" style="display:flex; gap:10px; align-items:center;">
						<button type="button" class="nc-swiper-btn nc-prev" aria-label="<?php echo esc_attr__( 'Предыдущий', 'neurocross-ai' ); ?>">
							<svg width="<?php echo esc_attr( $arrow_size ); ?>" height="<?php echo esc_attr( $arrow_size ); ?>" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"></polyline></svg>
						</button>
						<button type="button" class="nc-swiper-btn nc-next" aria-label="<?php echo esc_attr__( 'Следующий', 'neurocross-ai' ); ?>">
							<svg width="<?php echo esc_attr( $arrow_size ); ?>" height="<?php echo esc_attr( $arrow_size ); ?>" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>
						</button>
					</div>
				<?php endif; ?>
			</div>

			<div class="nc-theme-loop-container">
				<?php
				woocommerce_product_loop_start();
				wc_set_loop_prop( 'columns', $columns );

				while ( $products->have_posts() ) {
					$products->the_post();
					wc_get_template_part( 'content', 'product' );
				}

				woocommerce_product_loop_end();
				?>
			</div>
		</section>

		<?php if ( 'slider' === $layout ) : ?>
		<style>
			#<?php echo esc_attr( $uid ); ?> .nc-swiper-btn {
				width: var(--nc-btn-dim);
				height: var(--nc-btn-dim);
				padding: var(--nc-arrow-pad);
				background: var(--nc-arrow-bg);
				color: var(--nc-arrow-color);
				border-radius: var(--nc-arrow-radius);
				border: none;
				display: inline-flex;
				align-items: center;
				justify-content: center;
				cursor: pointer;
				transition: opacity 0.2s ease, transform 0.2s ease;
				box-shadow: 0 4px 12px rgba(0,0,0,0.12);
				line-height: 1;
			}
			#<?php echo esc_attr( $uid ); ?> .nc-swiper-btn:hover {
				transform: translateY(-1px);
				opacity: 0.92;
			}
			#<?php echo esc_attr( $uid ); ?> .nc-swiper-btn.swiper-button-disabled {
				opacity: 0.35;
				cursor: default;
				transform: none;
			}
			#<?php echo esc_attr( $uid ); ?> .nc-swiper-initialized .swiper-wrapper {
				display: flex !important;
				flex-wrap: nowrap !important;
				grid-template-columns: none !important;
				margin: 0 !important;
				padding: 0 !important;
				list-style: none !important;
			}
			#<?php echo esc_attr( $uid ); ?> .nc-swiper-initialized .swiper-slide {
				height: auto !important;
				margin: 0 !important;
				max-width: none !important;
				float: none !important;
			}
		</style>
		<script>
		(function(){
			function initNcSlider() {
				var root = document.getElementById('<?php echo esc_js( $uid ); ?>');
				if (!root || root.classList.contains('nc-ready')) return;
				if (typeof Swiper === 'undefined') {
					setTimeout(initNcSlider, 120);
					return;
				}
				var wrap = root.querySelector('.nc-theme-loop-container');
				if (!wrap) return;
				var sel = root.getAttribute('data-list-selector') || 'ul.products, .products';
				var listEl = wrap.querySelector(sel) || wrap.firstElementChild;
				if (!listEl || !listEl.children.length) return;

				root.classList.add('nc-ready');
				wrap.classList.add('swiper', 'nc-swiper-initialized');
				listEl.classList.add('swiper-wrapper');

				Array.prototype.forEach.call(listEl.children, function(item) {
					item.classList.add('swiper-slide');
					item.style.width = '';
				});

				var cols = parseInt(root.getAttribute('data-columns'), 10) || 4;
				new Swiper(wrap, {
					slidesPerView: Math.min(2, cols),
					spaceBetween: 16,
					watchOverflow: true,
					navigation: {
						nextEl: root.querySelector('.nc-next'),
						prevEl: root.querySelector('.nc-prev')
					},
					breakpoints: {
						320:  { slidesPerView: 1.2, spaceBetween: 12 },
						576:  { slidesPerView: Math.min(2, cols), spaceBetween: 16 },
						768:  { slidesPerView: Math.min(3, cols), spaceBetween: 20 },
						1024: { slidesPerView: cols, spaceBetween: 24 }
					}
				});
			}
			if (document.readyState === 'loading') {
				document.addEventListener('DOMContentLoaded', initNcSlider);
			} else {
				initNcSlider();
			}
		})();
		</script>
		<?php endif; ?>
		<?php
		wp_reset_postdata();

		return ob_get_clean();
	}
}