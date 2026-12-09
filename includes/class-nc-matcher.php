<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NC_Matcher {

	private static $candidate_cache   = [];
	private static $folder_section_ids = null;

	/**
	 * Возвращает карту ID ТОЛЬКО пустых разделов-папок (у которых есть подкатегории, но НЕТ собственных товаров).
	 * Категории, в которых лежат свои товары (например, "Акриловые ванны" с подкатегорией "Каркасы и ноги"),
	 * папками НЕ считаются и участвуют в подборе.
	 */
	public static function get_parent_section_ids() {
		if ( null !== self::$folder_section_ids ) {
			return self::$folder_section_ids;
		}

		global $wpdb;

		$all_terms = get_terms( [
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
		] );

		self::$folder_section_ids = [];
		if ( empty( $all_terms ) || is_wp_error( $all_terms ) ) {
			return self::$folder_section_ids;
		}

		$has_children = [];
		foreach ( $all_terms as $term ) {
			if ( (int) $term->parent > 0 ) {
				$has_children[ (int) $term->parent ] = true;
			}
		}

		if ( empty( $has_children ) ) {
			return self::$folder_section_ids;
		}

		// Считаем реальное количество опубликованных товаров, привязанных НАПРЯМУЮ к каждой категории
		$direct_rows = $wpdb->get_results(
			"SELECT tt.term_id, COUNT(DISTINCT p.ID) AS direct_cnt
			FROM {$wpdb->term_taxonomy} tt
			INNER JOIN {$wpdb->term_relationships} tr ON tt.term_taxonomy_id = tr.term_taxonomy_id
			INNER JOIN {$wpdb->posts} p ON tr.object_id = p.ID
			WHERE tt.taxonomy = 'product_cat'
			  AND p.post_type = 'product'
			  AND p.post_status = 'publish'
			GROUP BY tt.term_id",
			ARRAY_A
		);

		$direct_counts = [];
		if ( ! empty( $direct_rows ) ) {
			foreach ( $direct_rows as $dr ) {
				$direct_counts[ (int) $dr['term_id'] ] = (int) $dr['direct_cnt'];
			}
		}

		foreach ( array_keys( $has_children ) as $parent_tid ) {
			$own_products = $direct_counts[ $parent_tid ] ?? 0;
			// Если у категории есть подкатегории и в ней самой нет собственных товаров — это раздел-папка
			if ( $own_products <= 0 ) {
				self::$folder_section_ids[ $parent_tid ] = true;
			}
		}

		return self::$folder_section_ids;
	}

	public static function save_linked_ids( $product_id, $new_ids, $force_overwrite = false ) {
		$product_id = (int) $product_id;
		if ( ! $product_id ) {
			return [];
		}

		$settings       = get_option( 'neurocross_settings', [] );
		$max_items      = (int) ( $settings['max_items'] ?? 8 );
		$overwrite_mode = $settings['overwrite_mode'] ?? 'replace';
		$target_field   = $settings['target_field'] ?? 'both';

		$new_ids = array_values( array_diff( array_map( 'intval', (array) $new_ids ), [ $product_id ] ) );

		$already_modified = get_post_meta( $product_id, '_nc_modified', true );
		if ( ! $already_modified ) {
			$orig_upsells    = get_post_meta( $product_id, '_upsell_ids', true );
			$orig_crosssells = get_post_meta( $product_id, '_crosssell_ids', true );
			update_post_meta( $product_id, '_nc_backup_upsells', is_array( $orig_upsells ) ? $orig_upsells : [] );
			update_post_meta( $product_id, '_nc_backup_crosssells', is_array( $orig_crosssells ) ? $orig_crosssells : [] );
			update_post_meta( $product_id, '_nc_modified', 1 );
		}

		$fields_to_update = [];
		if ( 'upsells' === $target_field || 'both' === $target_field ) {
			$fields_to_update[] = '_upsell_ids';
		}
		if ( 'crosssells' === $target_field || 'both' === $target_field ) {
			$fields_to_update[] = '_crosssell_ids';
		}

		$final_ids = [];

		foreach ( $fields_to_update as $meta_key ) {
			$existing = get_post_meta( $product_id, $meta_key, true );
			$existing = is_array( $existing ) ? array_map( 'intval', $existing ) : [];
			$existing = array_diff( $existing, [ $product_id ] );

			if ( ! $force_overwrite && 'skip_if_exists' === $overwrite_mode && ! empty( $existing ) ) {
				continue;
			}

			if ( 'append' === $overwrite_mode && ! $force_overwrite ) {
				$merged = array_unique( array_merge( $existing, $new_ids ) );
			} else {
				$merged = $new_ids;
			}

			$final_ids = array_slice( array_values( array_diff( $merged, [ $product_id ] ) ), 0, $max_items );
			update_post_meta( $product_id, $meta_key, $final_ids );
		}

		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients( $product_id );
		}

		return $final_ids;
	}

	public static function get_matrix_scope( $override = null ) {
		if ( in_array( $override, [ 'parents', 'subcategories' ], true ) ) {
			return $override;
		}
		$saved = get_option( 'neurocross_matrix_scope', 'subcategories' );
		return in_array( $saved, [ 'parents', 'subcategories' ], true ) ? $saved : 'subcategories';
	}

	/**
	 * Возвращает категории строго по выбранному режиму без мешанины:
	 * - 'parents': только верхние родительские разделы (parent === 0) с суммарным числом товаров
	 * - 'subcategories': всё внутри разделов, включая вложенные подразделы (parent > 0)
	 */
	public static function get_leaf_categories_data( $scope = null ) {
		global $wpdb;
		$scope     = self::get_matrix_scope( $scope );
		$settings  = get_option( 'neurocross_settings', [] );
		$stop_cats = ( ! empty( $settings['stop_cats'] ) && is_array( $settings['stop_cats'] ) ) ? array_map( 'intval', $settings['stop_cats'] ) : [];

		$all_terms = get_terms( [
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
		] );

		if ( empty( $all_terms ) || is_wp_error( $all_terms ) ) {
			return [];
		}

		$by_id      = [];
		$parent_map = [];
		foreach ( $all_terms as $term ) {
			$tid                = (int) $term->term_id;
			$by_id[ $tid ]      = $term;
			$parent_map[ $tid ] = (int) $term->parent;
		}

		// Подсчёт уникальных опубликованных товаров с учётом вложенности (rollup вверх к родителям)
		$rel_rows = $wpdb->get_results(
			"SELECT tt.term_id, tr.object_id
			FROM {$wpdb->term_taxonomy} tt
			INNER JOIN {$wpdb->term_relationships} tr ON tt.term_taxonomy_id = tr.term_taxonomy_id
			INNER JOIN {$wpdb->posts} p ON tr.object_id = p.ID
			WHERE tt.taxonomy = 'product_cat'
			  AND p.post_type = 'product'
			  AND p.post_status = 'publish'",
			ARRAY_N
		);

		$term_products = [];
		if ( ! empty( $rel_rows ) ) {
			foreach ( $rel_rows as $rr ) {
				$tid   = (int) $rr[0];
				$pid   = (int) $rr[1];
				$guard = 0;
				while ( $tid > 0 && $guard < 10 ) {
					$term_products[ $tid ][ $pid ] = true;
					$tid = $parent_map[ $tid ] ?? 0;
					$guard++;
				}
			}
		}

		$result_list = [];
		foreach ( $all_terms as $term ) {
			$tid       = (int) $term->term_id;
			$parent_id = (int) $term->parent;

			if ( in_array( $tid, $stop_cats, true ) ) {
				continue;
			}
			if ( in_array( $term->slug, [ 'uncategorized', 'misc', 'bez-rubriki', 'sin-categoria', 'unbekannt' ], true ) ) {
				continue;
			}

			// Строгое разделение без мешанины:
			if ( 'parents' === $scope ) {
				if ( 0 !== $parent_id ) {
					continue;
				}
			} else {
				// Режим подкатегорий: всё внутри разделов, включая вложенные подразделы (parent > 0)
				if ( 0 === $parent_id ) {
					continue;
				}
			}

			$real_count = isset( $term_products[ $tid ] ) ? count( $term_products[ $tid ] ) : 0;
			if ( $real_count <= 0 ) {
				continue;
			}

			$parent_name      = '';
			$root_parent_id   = $tid;
			$root_parent_name = $term->name;
			$ancestor_path    = [];
			$curr_parent      = $parent_id;
			$guard            = 0;

			while ( $curr_parent > 0 && isset( $by_id[ $curr_parent ] ) && $guard < 8 ) {
				$p_term = $by_id[ $curr_parent ];
				if ( '' === $parent_name ) {
					$parent_name = $p_term->name;
				}
				array_unshift( $ancestor_path, $p_term->name );
				$root_parent_id   = (int) $p_term->term_id;
				$root_parent_name = $p_term->name;
				$curr_parent      = (int) $p_term->parent;
				$guard++;
			}

			$path_str  = implode( ' / ', $ancestor_path );
			$full_name = $path_str ? $term->name . ' (' . $path_str . ')' : $term->name;

			$result_list[] = [
				'id'               => $tid,
				'name'             => $term->name,
				'parent_id'        => $parent_id,
				'parent_name'      => $parent_name,
				'root_parent_id'   => $root_parent_id,
				'root_parent_name' => $root_parent_name,
				'ancestor_path'    => $path_str,
				'full_name'        => $full_name,
				'count'            => $real_count,
			];
		}

		usort( $result_list, function( $a, $b ) {
			return $b['count'] <=> $a['count'];
		} );

		return $result_list;
	}

	public static function classify_attribute_by_data( $tax_name ) {
		global $wpdb;

		$terms_data = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.term_id, t.name, tt.count
				FROM {$wpdb->terms} t
				INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
				WHERE tt.taxonomy = %s AND tt.count > 0
				ORDER BY tt.count DESC
				LIMIT 40",
				$tax_name
			),
			ARRAY_A
		);

		// Проверка на роль «Материал / Состав» по слагу таксономии или значениям терминов
		$tax_lower = mb_strtolower( (string) $tax_name );
		if ( preg_match( '/(material|материал|sostav|состав|pokrytie|покрыт|korpus|корпус|fabric|tkan|ткан)/iu', $tax_lower ) ) {
			return 'material';
		}

		if ( empty( $terms_data ) ) {
			return 'style';
		}

		$material_hits = 0;
		foreach ( $terms_data as $td_m ) {
			if ( preg_match( '/(латун|акрил|керамик|сталь|стекл|чугун|мдф|лдсп|пластик|фарфор|гранит|камен|дерев|нержав|алюмин|силумин|полипропилен|металл|кожа|хлопок|полиэстер|бронз|медь|силикон|резин|кварц|мрамор|фаянс|дюропласт|термопласт|brass|acrylic|ceramic|steel|glass|wood|plastic|metal|leather|cotton)/iu', trim( $td_m['name'] ) ) ) {
				$material_hits++;
			}
		}
		if ( count( $terms_data ) > 0 && ( $material_hits / count( $terms_data ) ) >= 0.35 ) {
			return 'material';
		}

		$total_terms     = count( $terms_data );
		$numeric_count   = 0;
		$proper_code_cnt = 0;
		$total_length    = 0;

		foreach ( $terms_data as $td ) {
			$val = trim( $td['name'] );
			$len = mb_strlen( $val );
			$total_length += $len;

			if ( preg_match( '/\d/u', $val ) || preg_match( '/^(xs|s|m|l|xl|xxl|xxxl|2xl|3xl|4xl)$/ui', $val ) ) {
				$numeric_count++;
			} elseif ( preg_match( '/^[A-ZА-ЯЁ][\p{L}\p{N}\s\-\.&]{1,22}$/u', $val ) ) {
				$proper_code_cnt++;
			}
		}

		$digit_ratio = $numeric_count / $total_terms;
		if ( $digit_ratio >= 0.45 ) {
			return 'strict_size';
		}

		$distinct_cats = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT tt_cat.term_id)
				FROM {$wpdb->term_relationships} tr_attr
				INNER JOIN {$wpdb->term_taxonomy} tt_attr ON tr_attr.term_taxonomy_id = tt_attr.term_taxonomy_id
				INNER JOIN {$wpdb->term_relationships} tr_cat ON tr_attr.object_id = tr_cat.object_id
				INNER JOIN {$wpdb->term_taxonomy} tt_cat ON tr_cat.term_taxonomy_id = tt_cat.term_taxonomy_id
				WHERE tt_attr.taxonomy = %s AND tt_cat.taxonomy = 'product_cat'",
				$tax_name
			)
		);

		$avg_len = $total_length / $total_terms;
		if ( $digit_ratio < 0.25 && $total_terms >= 4 && $distinct_cats >= 2 && ( $proper_code_cnt / $total_terms ) >= 0.6 && $avg_len <= 18 ) {
			return 'boost_brand';
		}

		return 'style';
	}

	public static function build_profiles_bulk( $post_rows ) {
		if ( empty( $post_rows ) ) {
			return [];
		}

		global $wpdb;
		$pids            = array_map( function( $r ) { return (int) $r['ID']; }, $post_rows );
		$folder_sections = self::get_parent_section_ids();

		$valid_cats_by_pid = [];
		$all_cats_by_pid   = [];
		$attrs_by_pid      = [];

		foreach ( array_chunk( $pids, 250 ) as $pid_chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $pid_chunk ), '%d' ) );
			$terms_sql    = $wpdb->prepare(
				"SELECT tr.object_id, tt.taxonomy, tt.term_id, t.name
				FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
				INNER JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
				WHERE tr.object_id IN ({$placeholders})
				  AND (tt.taxonomy = 'product_cat' OR tt.taxonomy LIKE 'pa_%%')",
				$pid_chunk
			);
			$term_rows = $wpdb->get_results( $terms_sql, ARRAY_A );

			if ( ! empty( $term_rows ) ) {
				foreach ( $term_rows as $tr ) {
					$pid = (int) $tr['object_id'];
					$tax = $tr['taxonomy'];
					if ( 'product_cat' === $tax ) {
						$tid = (int) $tr['term_id'];
						$all_cats_by_pid[ $pid ]['ids'][]   = $tid;
						$all_cats_by_pid[ $pid ]['names'][] = $tr['name'];

						$scope_now = self::get_matrix_scope();
						if ( 'parents' === $scope_now ) {
							$root_tid = $tid;
							$anc      = get_ancestors( $tid, 'product_cat', 'taxonomy' );
							if ( ! empty( $anc ) ) {
								$root_tid = (int) end( $anc );
							}
							$valid_cats_by_pid[ $pid ]['ids'][]   = $root_tid;
							$valid_cats_by_pid[ $pid ]['names'][] = $tr['name'];
						} else {
							// В режиме подкатегорий приоритет у вложенных категорий (parent > 0)
							$t_obj = get_term( $tid, 'product_cat' );
							if ( $t_obj && ! is_wp_error( $t_obj ) && (int) $t_obj->parent > 0 ) {
								$valid_cats_by_pid[ $pid ]['ids'][]   = $tid;
								$valid_cats_by_pid[ $pid ]['names'][] = $tr['name'];
							}
						}
					} else {
						$clean_tax                       = str_replace( 'pa_', '', $tax );
						$attrs_by_pid[ $pid ]['pairs'][] = $clean_tax . ':' . mb_strtolower( trim( $tr['name'] ) );
						$attrs_by_pid[ $pid ]['names'][] = $tr['name'];
					}
				}
			}
		}

		$profiles = [];
		foreach ( $post_rows as $row ) {
			$pid = (int) $row['ID'];

			if ( ! empty( $valid_cats_by_pid[ $pid ]['ids'] ) ) {
				$cat_ids   = array_values( array_unique( $valid_cats_by_pid[ $pid ]['ids'] ) );
				$cat_names = array_values( array_unique( $valid_cats_by_pid[ $pid ]['names'] ) );
			} else {
				$cat_ids   = array_values( array_unique( $all_cats_by_pid[ $pid ]['ids'] ?? [] ) );
				$cat_names = array_values( array_unique( $all_cats_by_pid[ $pid ]['names'] ?? [] ) );
			}

			$attr_pair = $attrs_by_pid[ $pid ]['pairs'] ?? [];
			$attr_name = $attrs_by_pid[ $pid ]['names'] ?? [];
			$raw_desc  = ( $row['post_excerpt'] ?? '' ) . ' ' . ( $row['post_content'] ?? '' );

			$profiles[] = [
				'ID'         => $pid,
				'post_title' => $row['post_title'],
				'cat_ids'    => $cat_ids,
				'cat_name'   => implode( ', ', $cat_names ),
				'attr_pairs' => array_values( array_unique( $attr_pair ) ),
				'attrs_text' => implode( ', ', array_unique( $attr_name ) ),
				'content'    => mb_substr( wp_strip_all_tags( $raw_desc ), 0, 600 ),
			];
		}

		return $profiles;
	}

	private static function detect_category_zone( $text ) {
		$text = mb_strtolower( $text );

		if ( preg_match( '/(?:для|под|к)\s+([\p{L}\s\-]+)/ui', $text, $m ) ) {
			$target = $m[1];
			if ( false !== mb_strpos( $target, 'кухн' ) || false !== mb_strpos( $target, 'мойк' ) || false !== mb_strpos( $target, 'посуд' ) ) {
				return 'kitchen';
			}
			if ( false !== mb_strpos( $target, 'душ' ) ) {
				return 'shower';
			}
			if ( false !== mb_strpos( $target, 'ванн' ) && false === mb_strpos( $target, 'комнат' ) ) {
				return 'bath';
			}
			if ( false !== mb_strpos( $target, 'раковин' ) || false !== mb_strpos( $target, 'умывальник' ) ) {
				return 'basin';
			}
			if ( false !== mb_strpos( $target, 'унитаз' ) || false !== mb_strpos( $target, 'инсталляц' ) ) {
				return 'toilet';
			}
			if ( false !== mb_strpos( $target, 'биде' ) ) {
				return 'bidet';
			}
		}

		if ( false !== mb_strpos( $text, 'кухн' ) || false !== mb_strpos( $text, 'кухон' ) || false !== mb_strpos( $text, 'мойк' ) || false !== mb_strpos( $text, 'пищев' ) || false !== mb_strpos( $text, 'измельчител' ) ) {
			return 'kitchen';
		}
		if ( false !== mb_strpos( $text, 'гигиенич' ) || false !== mb_strpos( $text, 'унитаз' ) || false !== mb_strpos( $text, 'инсталляц' ) || false !== mb_strpos( $text, 'писсуар' ) || false !== mb_strpos( $text, 'ершик' ) ) {
			return 'toilet';
		}
		if ( false !== mb_strpos( $text, 'биде' ) ) {
			return 'bidet';
		}
		if ( false !== mb_strpos( $text, 'душев' ) || false !== mb_strpos( $text, 'душ' ) || false !== mb_strpos( $text, 'трап' ) || false !== mb_strpos( $text, 'поддон' ) ) {
			return 'shower';
		}
		if ( false !== mb_strpos( $text, 'раковин' ) || false !== mb_strpos( $text, 'умывальник' ) ) {
			return 'basin';
		}
		if ( false !== mb_strpos( $text, 'ванн' ) && false === mb_strpos( $text, 'комнат' ) && false === mb_strpos( $text, 'аксессуар' ) && false === mb_strpos( $text, 'мебел' ) ) {
			return 'bath';
		}

		return 'general';
	}

	public static function generate_category_matrix( $scope = null ) {
		global $wpdb;
		$caps = neurocross_get_capabilities();
		$cats = self::get_leaf_categories_data( $scope );
		if ( empty( $cats ) ) {
			return [];
		}

		$stop_words = [
			'для', 'под', 'или', 'из', 'на', 'по', 'со', 'от', 'до', 'без',
			'комплект', 'набор', 'аксессуары', 'прочее', 'разное', 'товары',
			'искусственного', 'камня', 'нержавейки', 'нержавеющей', 'стали',
			'акриловые', 'чугунные', 'стальные',
		];

		$cat_info = [];
		foreach ( $cats as $c ) {
			$cid = (int) $c['id'];

			$clean_own = mb_strtolower( preg_replace( '/[^\p{L}\p{N}\s]/u', ' ', $c['name'] ) );
			$own_words = array_values( array_filter( explode( ' ', $clean_own ), function( $w ) use ( $stop_words ) {
				return mb_strlen( $w ) >= 3 && ! in_array( $w, $stop_words, true );
			} ) );
			$own_stems = [];
			foreach ( $own_words as $w ) {
				$own_stems[] = mb_strlen( $w ) > 5 ? mb_substr( $w, 0, -2 ) : ( mb_strlen( $w ) > 4 ? mb_substr( $w, 0, -1 ) : $w );
			}

			$context_str = $c['name'] . ' ' . ( $c['ancestor_path'] ?? $c['parent_name'] );
			$clean_full  = mb_strtolower( preg_replace( '/[^\p{L}\p{N}\s]/u', ' ', $context_str ) );
			$full_words  = array_values( array_filter( explode( ' ', $clean_full ), function( $w ) use ( $stop_words ) {
				return mb_strlen( $w ) >= 3 && ! in_array( $w, $stop_words, true );
			} ) );
			$all_stems = [];
			foreach ( $full_words as $w ) {
				$all_stems[] = mb_strlen( $w ) > 5 ? mb_substr( $w, 0, -2 ) : ( mb_strlen( $w ) > 4 ? mb_substr( $w, 0, -1 ) : $w );
			}
			$all_stems = array_values( array_unique( $all_stems ) );

			$zone = self::detect_category_zone( $c['name'] . ' ' . $c['parent_name'] );

			$cat_info[ $cid ] = [
				'raw'       => mb_strtolower( $c['name'] ),
				'full_raw'  => mb_strtolower( $context_str ),
				'parent_id' => (int) $c['parent_id'],
				'zone'      => $zone,
				'count'     => (int) $c['count'],
				'own_stems' => $own_stems,
				'stems'     => $all_stems,
				'main_stem' => $own_stems[0] ?? ( $all_stems[0] ?? '' ),
				'own_skus'  => [],
				'ref_skus'  => [],
			];
		}

		$sample_rows = $wpdb->get_results(
			"SELECT ID, post_title, SUBSTRING(post_excerpt, 1, 250) AS post_excerpt, SUBSTRING(post_content, 1, 450) AS post_content
			FROM {$wpdb->posts}
			WHERE post_type = 'product' AND post_status = 'publish'
			ORDER BY ID DESC LIMIT 350",
			ARRAY_A
		);

		if ( ! empty( $sample_rows ) ) {
			$sample_profiles = self::build_profiles_bulk( $sample_rows );
			foreach ( $sample_profiles as $prof ) {
				$title_low = mb_strtolower( $prof['post_title'] );
				$desc_low  = mb_strtolower( $prof['content'] );

				$own_codes = [];
				if ( preg_match_all( '/\b([a-z0-9]{2,6}[\.\-_][a-z0-9\.\-_]{2,12}|\d{5,10})\b/ui', $title_low, $tm ) ) {
					foreach ( $tm[1] as $code ) {
						$own_codes[ $code ] = true;
					}
				}

				$ref_codes = [];
				if ( ! empty( $desc_low ) && preg_match_all( '/(?:sku|art\.?|ref\.?|code|model|арт\.?|артикул|модель|код)[\s:\-№#]*([a-z0-9\.\-_\/]{4,16})/ui', $desc_low, $dm ) ) {
					foreach ( $dm[1] as $rc ) {
						$clean_rc = trim( $rc, '.,;-/' );
						if ( mb_strlen( $clean_rc ) >= 4 ) {
							$ref_codes[ $clean_rc ] = true;
						}
					}
				}

				foreach ( $prof['cat_ids'] as $cid ) {
					if ( ! isset( $cat_info[ $cid ] ) ) {
						continue;
					}
					foreach ( $own_codes as $oc => $v ) {
						$cat_info[ $cid ]['own_skus'][ $oc ] = true;
					}
					foreach ( $ref_codes as $rc => $v ) {
						$cat_info[ $cid ]['ref_skus'][ $rc ] = true;
					}
				}
			}
		}

		$auto_cap      = ! empty( $caps['is_pro'] ) ? min( 3, (int) $caps['matrix_cap'] ) : 2;
		$result_matrix = [];

		foreach ( $cat_info as $sid => $s_i ) {
			$scored = [];

			foreach ( $cat_info as $tid => $t_i ) {
				if ( $sid === $tid ) {
					continue;
				}

				// Не связываем однотипные товары с одинаковым главным корнем (например, "Смесители..." и "Смесители...")
				if ( ! empty( $s_i['main_stem'] ) && $s_i['main_stem'] === $t_i['main_stem'] ) {
					continue;
				}

				// Строгая изоляция зон
				if ( 'general' !== $s_i['zone'] && 'general' !== $t_i['zone'] && $s_i['zone'] !== $t_i['zone'] ) {
					continue;
				}

				$score = 0;

				// Прямая родительско-дочерняя связка (например, "Акриловые ванны" -> "Каркасы и ноги для ванн")
				if ( $t_i['parent_id'] === $sid || $s_i['parent_id'] === $tid ) {
					$score += 65;
				}

				// 1. Совпадение функциональной зоны
				if ( 'general' !== $s_i['zone'] && $s_i['zone'] === $t_i['zone'] ) {
					$score += 50;
				}

				// 2. Перекрестные артикулы в описаниях
				if ( ! empty( $s_i['ref_skus'] ) && ! empty( $t_i['own_skus'] ) && array_intersect_key( $s_i['ref_skus'], $t_i['own_skus'] ) ) {
					$score += 70;
				}
				if ( ! empty( $t_i['ref_skus'] ) && ! empty( $s_i['own_skus'] ) && array_intersect_key( $t_i['ref_skus'], $s_i['own_skus'] ) ) {
					$score += 70;
				}

				// 3. Предложная совместимость ("для ванны", "для кухни", "для душа")
				if ( preg_match( '/(?:для|под|к|на|в)\s+([\p{L}\p{N}\s\-]+)/ui', $t_i['raw'], $m ) ) {
					foreach ( $s_i['stems'] as $stem ) {
						if ( mb_strlen( $stem ) >= 4 && false !== mb_strpos( $m[1], $stem ) ) {
							$score += 55;
						}
					}
				}
				if ( preg_match( '/(?:для|под|к|на|в)\s+([\p{L}\p{N}\s\-]+)/ui', $s_i['raw'], $m2 ) ) {
					foreach ( $t_i['stems'] as $t_stem ) {
						if ( mb_strlen( $t_stem ) >= 4 && false !== mb_strpos( $m2[1], $t_stem ) ) {
							$score += 55;
						}
					}
				}

				// 4. Общие смысловые корни
				$shared_stems = array_intersect( $s_i['stems'], $t_i['stems'] );
				if ( ! empty( $shared_stems ) ) {
					$score += count( $shared_stems ) * 30;
				}

				// 5. Соседние категории внутри одного раздела
				if ( $s_i['parent_id'] > 0 && $s_i['parent_id'] === $t_i['parent_id'] ) {
					$score += 20;
				}

				if ( $score > 0 ) {
					$scored[ $tid ] = $score;
				}
			}

			if ( empty( $scored ) ) {
				foreach ( $cat_info as $tid => $t_i ) {
					if ( $sid === $tid ) {
						continue;
					}
					if ( ! empty( $s_i['main_stem'] ) && $s_i['main_stem'] === $t_i['main_stem'] ) {
						continue;
					}
					if ( 'general' !== $s_i['zone'] && 'general' !== $t_i['zone'] && $s_i['zone'] !== $t_i['zone'] ) {
						continue;
					}
					$scored[ $tid ] = ( $s_i['parent_id'] > 0 && $s_i['parent_id'] === $t_i['parent_id'] ) ? 20 : 10;
					if ( count( $scored ) >= $auto_cap ) {
						break;
					}
				}
			}

			if ( ! empty( $scored ) ) {
				arsort( $scored );
				$targets         = array_slice( array_keys( $scored ), 0, $auto_cap );
				$result_matrix[] = [
					's'    => (int) $sid,
					't'    => array_map( 'intval', $targets ),
					'mode' => 'auto_smart',
				];
			}
		}

		return $result_matrix;
	}

	public static function get_attributes_for_wizard() {
		global $wpdb;
		$caps        = neurocross_get_capabilities();
		$attr_limit  = ! empty( $caps['is_pro'] ) ? (int) $caps['attr_cap'] : 5;
		$raw_attrs   = wc_get_attribute_taxonomies();
		$total_attrs = is_array( $raw_attrs ) ? count( $raw_attrs ) : 0;

		if ( empty( $raw_attrs ) ) {
			return [
				'attributes'  => [],
				'saved_rules' => [],
				'total_found' => 0,
				'attr_limit'  => $attr_limit,
			];
		}

		$attrs_data = [];
		foreach ( $raw_attrs as $attr ) {
			$tax_name   = wc_attribute_taxonomy_name( $attr->attribute_name );
			$clean_slug = str_replace( 'pa_', '', $tax_name );

			$top_terms = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT t.name, tt.count
					FROM {$wpdb->terms} t
					INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
					WHERE tt.taxonomy = %s AND tt.count > 0
					ORDER BY tt.count DESC
					LIMIT 6",
					$tax_name
				),
				ARRAY_A
			);

			$total_usage = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT SUM(count) FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s",
					$tax_name
				)
			);

			$sample_vals = [];
			if ( is_array( $top_terms ) ) {
				foreach ( $top_terms as $tt ) {
					$sample_vals[] = $tt['name'];
				}
			}

			$attrs_data[] = [
				'tax'          => $clean_slug,
				'full_tax'     => $tax_name,
				'label'        => $attr->attribute_label,
				'total_count'  => $total_usage,
				'samples'      => implode( ', ', $sample_vals ),
				'default_role' => self::classify_attribute_by_data( $tax_name ),
			];
		}

		usort( $attrs_data, function( $a, $b ) {
			return $b['total_count'] <=> $a['total_count'];
		} );

		$saved_rules = get_option( 'neurocross_ai_attr_rules', [] );

		return [
			'attributes'  => array_slice( $attrs_data, 0, $attr_limit ),
			'saved_rules' => is_array( $saved_rules ) ? $saved_rules : [],
			'total_found' => $total_attrs,
			'attr_limit'  => $attr_limit,
		];
	}

	public static function start_background_sync_job() {
		global $wpdb;
		$caps       = neurocross_get_capabilities();
		$real_total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = %s",
				'product',
				'publish'
			)
		);

		$allowed_max = ! empty( $caps['is_pro'] ) ? (int) $caps['product_limit'] : 500;
		$total       = min( $real_total, $allowed_max );
		$token       = wp_generate_password( 24, false );

		$state = [
			'status'      => 'running',
			'token'       => $token,
			'offset'      => 0,
			'total'       => $total,
			'real_total'  => $real_total,
			'matched'     => 0,
			'started_at'  => time(),
			'updated_at'  => time(),
			'recent_logs' => [],
		];

		update_option( 'neurocross_bg_state', $state, false );
		delete_transient( 'neurocross_bg_lock' );
		delete_transient( 'neurocross_cat_vocab_cache' );

		NC_Logger::log( sprintf( 'Запущена синхронизация каталога (квота: %d из %d товаров).', $total, $real_total ), 'BG_START' );

		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( 'nc_bg_matrix_worker', [], 'neurocross-ai' );
		}

		self::trigger_bg_worker_loopback( $token );
		return $state;
	}

	public static function trigger_bg_worker_loopback( $token ) {
		wp_remote_post(
			admin_url( 'admin-ajax.php' ),
			[
				'timeout'   => 0.01,
				'blocking'  => false,
				'sslverify' => false,
				'body'      => [
					'action' => 'nc_bg_worker_tick',
					'token'  => $token,
				],
			]
		);
	}

	public static function process_bg_batch_internal() {
		if ( get_transient( 'neurocross_bg_lock' ) ) {
			return;
		}
		set_transient( 'neurocross_bg_lock', 1, 30 );

		if ( ! defined( 'NEUROCROSS_DOING_SYNC' ) ) {
			define( 'NEUROCROSS_DOING_SYNC', true );
		}

		$start_ts = microtime( true );

		try {
			$caps            = neurocross_get_capabilities();
			$folder_sections = self::get_parent_section_ids();
			$state           = get_option( 'neurocross_bg_state', [] );
			if ( empty( $state ) || 'running' !== ( $state['status'] ?? '' ) ) {
				delete_transient( 'neurocross_bg_lock' );
				return;
			}

			$matrix = get_option( 'neurocross_ai_matrix', [] );
			if ( empty( $matrix ) || ! is_array( $matrix ) ) {
				$state['status'] = 'completed';
				update_option( 'neurocross_bg_state', $state, false );
				delete_transient( 'neurocross_bg_lock' );
				return;
			}

			$attr_rules = get_option( 'neurocross_ai_attr_rules', [] );
			if ( ! is_array( $attr_rules ) ) {
				$attr_rules = [];
			}

			if ( ! $caps['is_pro'] ) {
				$attr_rules = array_slice( $attr_rules, 0, 5, true );
			}

			$rules_by_cat           = [];
			$all_matrix_target_cats = [];
			$max_targets_allowed    = ! empty( $caps['is_pro'] ) ? (int) $caps['matrix_cap'] : 2;

			foreach ( $matrix as $m ) {
				$s = (int) ( $m['s'] ?? 0 );
				if ( ! $s || isset( $folder_sections[ $s ] ) ) {
					continue;
				}
				if ( ! isset( $rules_by_cat[ $s ] ) ) {
					$rules_by_cat[ $s ] = [
						'targets' => [],
						'mode'    => $m['mode'] ?? 'auto_smart',
					];
				}
				$sliced_targets = array_slice( (array) ( $m['t'] ?? [] ), 0, $max_targets_allowed );
				foreach ( $sliced_targets as $tid ) {
					$tid_int = (int) $tid;
					if ( $tid_int > 0 && ! isset( $folder_sections[ $tid_int ] ) ) {
						$rules_by_cat[ $s ]['targets'][ $tid_int ] = true;
						$all_matrix_target_cats[ $tid_int ]        = true;
					}
				}
			}

			global $wpdb;
			$settings        = get_option( 'neurocross_settings', [] );
			$target_field    = ( 'upsells' === ( $settings['target_field'] ?? 'crosssells' ) ) ? 'upsells' : 'crosssells';
			$is_upsell_mode  = ( 'upsells' === $target_field );
			$max_items       = ! empty( $settings['max_items'] ) ? (int) $settings['max_items'] : 8;
			$min_match_score = ! empty( $settings['min_match_score'] ) ? (float) $settings['min_match_score'] : 25.0;
			$orphan_mode     = $settings['orphan_mode'] ?? 'skip';
			$only_instock    = ! empty( $settings['only_instock'] );
			$offset          = isset( $state['offset'] ) ? (int) $state['offset'] : 0;
			$allowed_max     = ! empty( $caps['is_pro'] ) ? (int) $caps['product_limit'] : 500;
			$hard_cap        = min( (int) ( $state['total'] ?? 500 ), $allowed_max );

			if ( $offset >= $hard_cap ) {
				$state['status']     = 'completed';
				$state['updated_at'] = time();
				update_option( 'neurocross_bg_state', $state, false );
				delete_transient( 'neurocross_bg_lock' );
				delete_option( 'neurocross_new_products_pending' );
				return;
			}

			$safe_batch = min( 25, (int) ( $caps['batch_limit'] ?? 25 ) );
			$batch_size = min( $safe_batch, max( 1, $hard_cap - $offset ) );

			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ID, post_title, SUBSTRING(post_excerpt, 1, 250) AS post_excerpt, SUBSTRING(post_content, 1, 500) AS post_content
					FROM {$wpdb->posts}
					WHERE post_type = %s AND post_status = %s
					ORDER BY ID ASC LIMIT %d OFFSET %d",
					'product',
					'publish',
					$batch_size,
					$offset
				),
				ARRAY_A
			);

			if ( empty( $rows ) ) {
				$state['status']     = 'completed';
				$state['updated_at'] = time();
				update_option( 'neurocross_bg_state', $state, false );
				delete_transient( 'neurocross_bg_lock' );
				delete_option( 'neurocross_new_products_pending' );
				return;
			}

			$source_profiles = self::build_profiles_bulk( $rows );
			$generic_vocab   = self::get_store_generic_vocabulary();

			$needed_target_cats = [];
			foreach ( $source_profiles as $sp ) {
				foreach ( $sp['cat_ids'] as $cid ) {
					if ( $is_upsell_mode ) {
						$needed_target_cats[ $cid ] = true;
					}
					if ( isset( $rules_by_cat[ $cid ] ) ) {
						foreach ( array_keys( $rules_by_cat[ $cid ]['targets'] ) as $tcid ) {
							$needed_target_cats[ $tcid ] = true;
						}
					}
				}
			}

			$candidates_by_cat = ! empty( $needed_target_cats )
				? self::fetch_candidates_by_categories( array_keys( $needed_target_cats ), $only_instock, $generic_vocab, $caps )
				: [];

			$price_map = [];
			if ( $is_upsell_mode ) {
				$all_price_ids = [];
				foreach ( $source_profiles as $sp ) {
					$all_price_ids[ (int) $sp['ID'] ] = true;
				}
				foreach ( $candidates_by_cat as $clist ) {
					foreach ( $clist as $cand ) {
						$all_price_ids[ (int) $cand['ID'] ] = true;
					}
				}
				if ( ! empty( $all_price_ids ) ) {
					$id_csv = implode( ',', array_map( 'intval', array_keys( $all_price_ids ) ) );
					$p_rows = $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_price' AND post_id IN ({$id_csv})", ARRAY_A );
					foreach ( (array) $p_rows as $pr ) {
						$price_map[ (int) $pr['post_id'] ] = (float) $pr['meta_value'];
					}
				}
			}

			$matched_in_batch = 0;
			$processed_count  = 0;
			$recent_logs      = isset( $state['recent_logs'] ) && is_array( $state['recent_logs'] ) ? $state['recent_logs'] : [];

			foreach ( $source_profiles as $src ) {
				$processed_count++;
				$src_id     = (int) $src['ID'];
				$target_map = [];
				$match_mode = 'auto_smart';

				foreach ( $src['cat_ids'] as $cid ) {
					if ( $is_upsell_mode ) {
						$target_map[ $cid ] = true;
					}
					if ( isset( $rules_by_cat[ $cid ] ) ) {
						$match_mode = $rules_by_cat[ $cid ]['mode'];
						foreach ( array_keys( $rules_by_cat[ $cid ]['targets'] ) as $tcid ) {
							if ( $is_upsell_mode || ! in_array( $tcid, $src['cat_ids'], true ) ) {
								$target_map[ $tcid ] = true;
							}
						}
					}
				}

				if ( ! empty( $target_map ) ) {
					$src_feat           = self::extract_universal_features( $src, $generic_vocab );
					$chosen_ids         = [];
					$chosen_titles      = [];
					$soft_fallback_pool = [];
					$per_cat_limit      = max( 1, min( 2, (int) ceil( $max_items / max( 1, count( $target_map ) ) ) ) );

					foreach ( array_keys( $target_map ) as $tcid ) {
						if ( empty( $candidates_by_cat[ $tcid ] ) ) {
							continue;
						}

						$scored_in_cat = [];
						foreach ( $candidates_by_cat[ $tcid ] as $cand ) {
							$cand_id = (int) $cand['ID'];
							if ( $cand_id === $src_id || isset( $chosen_ids[ $cand_id ] ) ) {
								continue;
							}

							if ( $is_upsell_mode ) {
								$src_price  = $price_map[ $src_id ] ?? 0.0;
								$cand_price = $price_map[ $cand_id ] ?? 0.0;
								// Апсейл: строго дороже текущего товара (+5% минимум), если цены заданы
								if ( $src_price > 0 && ( $cand_price <= $src_price * 1.05 || $cand_price > $src_price * 3.5 ) ) {
									continue;
								}
							}

							$score            = self::score_universal_pair( $src_feat, $cand['features'], $match_mode, $attr_rules, $caps );
							if ( $is_upsell_mode ) {
								$src_price  = $price_map[ $src_id ] ?? 0.0;
								$cand_price = $price_map[ $cand_id ] ?? 0.0;
								if ( $src_price > 0 && $cand_price > $src_price ) {
									$ratio = $cand_price / $src_price;
									// Оптимальный шаг апсейла: +10%..+80% дороже
									$score += ( $ratio >= 1.10 && $ratio <= 1.80 ) ? 25.0 : 10.0;
								}
							}
							$effective_thresh = ( 'any_in_cat' === $match_mode ) ? 15.0 : $min_match_score;

							$cand_entry = [
								'id'    => $cand_id,
								'title' => $cand['post_title'],
								'cat'   => $cand['cat_name'],
								'score' => $score,
							];

							if ( $score >= $effective_thresh ) {
								$scored_in_cat[] = $cand_entry;
							} elseif ( 'fill_popular' === $orphan_mode && $score > -50.0 ) {
								$soft_fallback_pool[] = $cand_entry;
							}
						}

						if ( ! empty( $scored_in_cat ) ) {
							usort( $scored_in_cat, function( $a, $b ) {
								return $b['score'] <=> $a['score'];
							} );

							$picked_for_cat = 0;
							foreach ( $scored_in_cat as $winner ) {
								if ( count( $chosen_ids ) >= $max_items || $picked_for_cat >= $per_cat_limit ) {
									break;
								}
								$chosen_ids[ $winner['id'] ] = $winner['id'];
								$chosen_titles[]             = $winner['title'] . ' [' . $winner['cat'] . ' — ' . round( $winner['score'] ) . 'p]';
								$picked_for_cat++;
							}
						}
					}

					if ( 'fill_popular' === $orphan_mode && count( $chosen_ids ) < $max_items && ! empty( $soft_fallback_pool ) ) {
						usort( $soft_fallback_pool, function( $a, $b ) {
							return $b['score'] <=> $a['score'];
						} );
						foreach ( $soft_fallback_pool as $fb ) {
							if ( count( $chosen_ids ) >= $max_items ) {
								break;
							}
							if ( ! isset( $chosen_ids[ $fb['id'] ] ) ) {
								$chosen_ids[ $fb['id'] ] = $fb['id'];
								$chosen_titles[]         = $fb['title'] . ' [' . $fb['cat'] . ']';
							}
						}
					}

					if ( ! empty( $chosen_ids ) ) {
						self::save_linked_ids( $src_id, array_values( $chosen_ids ), true );
						$matched_in_batch++;

						array_unshift( $recent_logs, [
							'id'      => $src_id,
							'title'   => $src['post_title'],
							'cat'     => $src['cat_name'],
							'matches' => implode( ' • ', $chosen_titles ),
						] );
						if ( count( $recent_logs ) > 12 ) {
							$recent_logs = array_slice( $recent_logs, 0, 12 );
						}
					}
				}

				if ( ( microtime( true ) - $start_ts ) >= 5.5 ) {
					break;
				}
			}

			$new_offset           = $offset + max( 1, $processed_count );
			$state['offset']      = min( $new_offset, $hard_cap );
			$state['matched']     = (int) $state['matched'] + $matched_in_batch;
			$state['updated_at']  = time();
			$state['recent_logs'] = $recent_logs;

			if ( $new_offset >= $hard_cap ) {
				$state['status'] = 'completed';
				delete_option( 'neurocross_new_products_pending' );
			}

			update_option( 'neurocross_bg_state', $state, false );
			delete_transient( 'neurocross_bg_lock' );

			if ( 'running' === $state['status'] ) {
				if ( function_exists( 'as_enqueue_async_action' ) ) {
					as_enqueue_async_action( 'nc_bg_matrix_worker', [], 'neurocross-ai' );
				}
				self::trigger_bg_worker_loopback( $state['token'] );
			}
		} catch ( \Throwable $e ) {
			delete_transient( 'neurocross_bg_lock' );
			if ( class_exists( 'NC_Logger' ) ) {
				NC_Logger::log( 'Ошибка батча: ' . $e->getMessage(), 'ERROR' );
			}
		}
	}

	public static function match_single_by_matrix( $product_id ) {
		$bg_state = get_option( 'neurocross_bg_state', [] );
		if ( ! empty( $bg_state['status'] ) && 'running' === $bg_state['status'] ) {
			return;
		}

		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT ID, post_title, SUBSTRING(post_excerpt, 1, 250) AS post_excerpt, SUBSTRING(post_content, 1, 500) AS post_content
				FROM {$wpdb->posts}
				WHERE ID = %d AND post_type = 'product'",
				(int) $product_id
			),
			ARRAY_A
		);
		if ( ! $row ) {
			return;
		}

		$matrix = get_option( 'neurocross_ai_matrix', [] );
		if ( empty( $matrix ) || ! is_array( $matrix ) ) {
			return;
		}

		$caps            = neurocross_get_capabilities();
		$folder_sections = self::get_parent_section_ids();
		$attr_rules      = get_option( 'neurocross_ai_attr_rules', [] );
		if ( ! is_array( $attr_rules ) ) {
			$attr_rules = [];
		}
		if ( ! $caps['is_pro'] ) {
			$attr_rules = array_slice( $attr_rules, 0, 5, true );
		}

		$profiles = self::build_profiles_bulk( [ $row ] );
		if ( empty( $profiles ) ) {
			return;
		}

		$src        = $profiles[0];
		$target_map = [];
		$match_mode = 'auto_smart';
		$max_t      = ! empty( $caps['is_pro'] ) ? (int) $caps['matrix_cap'] : 2;

		foreach ( $matrix as $m ) {
			$s_id = (int) ( $m['s'] ?? 0 );
			if ( $s_id > 0 && ! isset( $folder_sections[ $s_id ] ) && in_array( $s_id, $src['cat_ids'], true ) ) {
				$match_mode = $m['mode'] ?? 'auto_smart';
				$targets    = array_slice( (array) ( $m['t'] ?? [] ), 0, $max_t );
				foreach ( $targets as $tid ) {
					$tid_int = (int) $tid;
					if ( $tid_int > 0 && ! isset( $folder_sections[ $tid_int ] ) ) {
						$target_map[ $tid_int ] = true;
					}
				}
			}
		}

		if ( empty( $target_map ) ) {
			return;
		}

		$settings      = get_option( 'neurocross_settings', [] );
		$only_instock  = ! empty( $settings['only_instock'] );
		$max_items     = ! empty( $settings['max_items'] ) ? (int) $settings['max_items'] : 8;
		$generic_vocab = self::get_store_generic_vocabulary();
		$cands_by_cat  = self::fetch_candidates_by_categories( array_keys( $target_map ), $only_instock, $generic_vocab, $caps );
		$src_feat      = self::extract_universal_features( $src, $generic_vocab );

		$scored = [];
		foreach ( $cands_by_cat as $tcid => $cands ) {
			foreach ( $cands as $cand ) {
				if ( (int) $cand['ID'] === (int) $product_id ) {
					continue;
				}
				$s = self::score_universal_pair( $src_feat, $cand['features'], $match_mode, $attr_rules, $caps );
				if ( $s >= 15.0 ) {
					$scored[ (int) $cand['ID'] ] = $s;
				}
			}
		}

		if ( ! empty( $scored ) ) {
			arsort( $scored );
			self::save_linked_ids( $product_id, array_slice( array_keys( $scored ), 0, $max_items ), false );
		}
	}

	public static function get_store_generic_vocabulary() {
		$cached = get_transient( 'neurocross_cat_vocab_cache' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$vocab = [ 'cm', 'mm', 'in', 'set', 'kit', 'pcs', 'for', 'with', 'und', 'mit', 'für', 'para', 'con', 'для', 'под', 'мм', 'см', 'шт' ];
		$terms = get_terms( [ 'taxonomy' => 'product_cat', 'hide_empty' => false ] );
		if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
			foreach ( $terms as $t ) {
				$clean = mb_strtolower( preg_replace( '/[^\p{L}\p{N}\s]/u', ' ', $t->name ) );
				foreach ( explode( ' ', $clean ) as $w ) {
					if ( mb_strlen( $w ) >= 2 ) {
						$vocab[] = $w;
						if ( mb_strlen( $w ) >= 5 ) {
							$vocab[] = mb_substr( $w, 0, -1 );
							$vocab[] = mb_substr( $w, 0, -2 );
						}
					}
				}
			}
		}

		$vocab_map = array_fill_keys( array_unique( $vocab ), true );
		set_transient( 'neurocross_cat_vocab_cache', $vocab_map, HOUR_IN_SECONDS );
		return $vocab_map;
	}

	public static function extract_universal_features( $profile, $generic_vocab ) {
		$title_lower = mb_strtolower( $profile['post_title'] );
		$desc_lower  = mb_strtolower( $profile['content'] ?? '' );

		$own_codes     = [];
		$mentioned_sku = [];

		if ( preg_match_all( '/\b([a-z0-9]{2,6}[\.\-_][a-z0-9\.\-_]{2,14}|\d{5,10}|[a-z]{1,4}\d{3,8}[a-z]{0,3})\b/ui', $title_lower, $tm ) ) {
			foreach ( $tm[1] as $code ) {
				$own_codes[ $code ] = true;
			}
		}

		if ( ! empty( $desc_lower ) ) {
			if ( preg_match_all( '/(?:sku|art\.?|ref\.?|code|model|арт\.?|артикул|модель|код|серия|modell|artikel|código|modelo)[\s:\-№#]*([a-z0-9\.\-_\/]{4,18})/ui', $desc_lower, $dm ) ) {
				foreach ( $dm[1] as $dcode ) {
					$clean_code = trim( $dcode, '.,;-/' );
					if ( mb_strlen( $clean_code ) >= 4 ) {
						$mentioned_sku[ $clean_code ] = true;
					}
				}
			}
		}

		$tech_sizes = [];
		if ( preg_match_all( '/\b(\d{1,4}(?:[\.,]\d{1,2})?)\s*(mm|cm|m|in|inch|zoll|pulgadas|v|w|mah|ah|l|ml|kg|g|spd|ск|мм|см|дюйм|")\b/ui', $title_lower, $um ) ) {
			foreach ( $um[1] as $idx => $num_val ) {
				$norm_num                = str_replace( ',', '.', $num_val );
				$unit_key                = mb_strtolower( $um[2][ $idx ] );
				$tech_sizes[ $norm_num ] = $norm_num . '_' . $unit_key;
			}
		}

		$attrs_map = [];
		foreach ( $profile['attr_pairs'] as $pair ) {
			$parts = explode( ':', $pair, 2 );
			if ( 2 === count( $parts ) ) {
				$attrs_map[ $parts[0] ][] = $parts[1];
			}
		}

		$words_raw    = preg_replace( '/[^\p{L}\p{N}\s-]/u', ' ', $title_lower );
		$tokens       = preg_split( '/[\s-]+/u', $words_raw, -1, PREG_SPLIT_NO_EMPTY );
		$brand_tokens = [];

		foreach ( $tokens as $tok ) {
			if ( is_numeric( $tok ) || mb_strlen( $tok ) < 2 ) {
				continue;
			}
			$stem1 = mb_strlen( $tok ) > 4 ? mb_substr( $tok, 0, -1 ) : $tok;
			$stem2 = mb_strlen( $tok ) > 5 ? mb_substr( $tok, 0, -2 ) : $tok;
			if ( ! isset( $generic_vocab[ $tok ] ) && ! isset( $generic_vocab[ $stem1 ] ) && ! isset( $generic_vocab[ $stem2 ] ) ) {
				$brand_tokens[ $tok ] = preg_match( '/^[a-z0-9]+$/i', $tok ) ? 2.0 : 1.5;
			}
		}

		return [
			'cm_sizes'      => array_values( $tech_sizes ),
			'brand_tokens'  => $brand_tokens,
			'own_codes'     => $own_codes,
			'mentioned_sku' => $mentioned_sku,
			'attrs_map'     => $attrs_map,
		];
	}

	public static function score_universal_pair( $src_f, $trg_f, $mode, $attr_rules, $caps ) {
		if ( 'any_in_cat' === $mode ) {
			return 25.0 + ( mt_rand( 0, 50 ) / 10.0 );
		}

		$sku_w   = (float) ( $caps['sku_weight'] ?? 60.0 );
		$size_w  = (float) ( $caps['size_weight'] ?? 40.0 );
		$brand_w = (float) ( $caps['brand_weight'] ?? 25.0 );
		$mat_w   = (float) ( $caps['material_weight'] ?? 20.0 );
		$style_w = (float) ( $caps['style_weight'] ?? 10.0 );
		$conf_p  = (float) ( $caps['conflict_pen'] ?? -80.0 );

		$score = 0.0;

		if ( ! empty( $src_f['mentioned_sku'] ) && ! empty( $trg_f['own_codes'] ) && array_intersect_key( $src_f['mentioned_sku'], $trg_f['own_codes'] ) ) {
			$score += $sku_w;
		}
		if ( ! empty( $trg_f['mentioned_sku'] ) && ! empty( $src_f['own_codes'] ) && array_intersect_key( $trg_f['mentioned_sku'], $src_f['own_codes'] ) ) {
			$score += $sku_w;
		}

		$has_strict_conflict = false;
		foreach ( $src_f['attrs_map'] as $tax => $vals ) {
			$role = $attr_rules[ $tax ] ?? 'auto';
			if ( 'ignore' === $role ) {
				continue;
			}

			if ( isset( $trg_f['attrs_map'][ $tax ] ) ) {
				$common_attr = array_intersect( $vals, $trg_f['attrs_map'][ $tax ] );
				if ( ! empty( $common_attr ) ) {
					if ( 'strict_size' === $role ) {
						$score += $size_w;
					} elseif ( 'boost_brand' === $role ) {
						$score += $brand_w;
					} elseif ( 'material' === $role ) {
						$score += $mat_w;
					} else {
						$score += $style_w;
					}
				} elseif ( 'strict_size' === $role ) {
					$has_strict_conflict = true;
				}
			}
		}

		if ( $has_strict_conflict && $score < 70.0 ) {
			return $conf_p;
		}

		if ( ! empty( $src_f['cm_sizes'] ) && ! empty( $trg_f['cm_sizes'] ) && array_intersect( $src_f['cm_sizes'], $trg_f['cm_sizes'] ) ) {
			$score += $size_w;
		}

		foreach ( $src_f['brand_tokens'] as $tok => $weight ) {
			if ( isset( $trg_f['brand_tokens'][ $tok ] ) ) {
				$score += ( 20.0 * $weight );
			}
		}

		return $score;
	}

	public static function fetch_candidates_by_categories( $cat_ids, $only_instock, $generic_vocab, $caps ) {
		$cat_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $cat_ids ), function( $cid ) {
			return $cid > 0;
		} ) ) );

		if ( empty( $cat_ids ) ) {
			return [];
		}

		global $wpdb;
		$grouped      = [];
		$missing_cats = [];
		$per_cat_max  = ! empty( $caps['is_pro'] ) ? 80 : 50;

		foreach ( $cat_ids as $cid ) {
			if ( isset( self::$candidate_cache[ $cid ] ) ) {
				$grouped[ $cid ] = self::$candidate_cache[ $cid ];
			} else {
				$missing_cats[] = $cid;
			}
		}

		if ( empty( $missing_cats ) ) {
			return $grouped;
		}

		// Расширяем каждую целевую категорию до её дочерних подразделов (работает и для parents, и для вложенных подкатегорий)
		$expanded_terms = [];
		$child_to_target = [];
		foreach ( $missing_cats as $mcid ) {
			$expanded_terms[] = $mcid;
			$child_to_target[ $mcid ][] = $mcid;
			$children = get_term_children( $mcid, 'product_cat' );
			if ( ! is_wp_error( $children ) && ! empty( $children ) ) {
				foreach ( $children as $ch_id ) {
					$ch_id = (int) $ch_id;
					$expanded_terms[] = $ch_id;
					$child_to_target[ $ch_id ][] = $mcid;
				}
			}
		}
		$expanded_terms = array_values( array_unique( $expanded_terms ) );

		$pool_limit    = min( 1200, max( 150, count( $missing_cats ) * $per_cat_max ) );
		$placeholders  = implode( ',', array_fill( 0, count( $expanded_terms ), '%d' ) );
		$instock_join  = $only_instock ? " INNER JOIN {$wpdb->prefix}wc_product_meta_lookup pm ON p.ID = pm.product_id " : '';
		$instock_where = $only_instock ? " AND pm.stock_status = 'instock' " : '';

		$query_params = array_merge( $expanded_terms, [ $pool_limit ] );
		$sql          = $wpdb->prepare(
			"SELECT DISTINCT p.ID, p.post_title, SUBSTRING(p.post_excerpt, 1, 250) AS post_excerpt, SUBSTRING(p.post_content, 1, 500) AS post_content
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->term_relationships} tr ON p.ID = tr.object_id
			INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
			{$instock_join}
			WHERE p.post_type = 'product' AND p.post_status = 'publish'
			  AND tt.taxonomy = 'product_cat'
			  AND tt.term_id IN ({$placeholders})
			  {$instock_where}
			ORDER BY p.ID DESC
			LIMIT %d",
			$query_params
		);

		$rows = $wpdb->get_results( $sql, ARRAY_A );
		if ( empty( $rows ) ) {
			return $grouped;
		}

		$profiles = self::build_profiles_bulk( $rows );

		foreach ( $missing_cats as $mcid ) {
			self::$candidate_cache[ $mcid ] = [];
		}

		foreach ( $profiles as $prof ) {
			$prof['features'] = self::extract_universal_features( $prof, $generic_vocab );
			$assigned_targets = [];
			foreach ( $prof['cat_ids'] as $cid ) {
				$cid = (int) $cid;
				if ( isset( $child_to_target[ $cid ] ) ) {
					foreach ( $child_to_target[ $cid ] as $target_cid ) {
						$assigned_targets[ $target_cid ] = true;
					}
				}
			}
			foreach ( array_keys( $assigned_targets ) as $target_cid ) {
				if ( isset( self::$candidate_cache[ $target_cid ] ) && count( self::$candidate_cache[ $target_cid ] ) < $per_cat_max ) {
					self::$candidate_cache[ $target_cid ][] = $prof;
				}
			}
		}

		foreach ( $missing_cats as $mcid ) {
			$grouped[ $mcid ] = self::$candidate_cache[ $mcid ];
		}

		return $grouped;
	}

	public static function process_rollback_batch( $mode = 'rollback', $offset = 0, $total = 0 ) {
		global $wpdb;
		$batch_size = 100;

		if ( 'wipe_all' === $mode ) {
			if ( 0 === $total ) {
				$total = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = %s",
						'product',
						'publish'
					)
				);
			}

			$pids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = %s ORDER BY ID ASC LIMIT %d OFFSET %d",
					'product',
					'publish',
					$batch_size,
					$offset
				)
			);

			foreach ( $pids as $pid ) {
				$pid = (int) $pid;
				update_post_meta( $pid, '_upsell_ids', [] );
				update_post_meta( $pid, '_crosssell_ids', [] );
				delete_post_meta( $pid, '_nc_modified' );
				delete_post_meta( $pid, '_nc_backup_upsells' );
				delete_post_meta( $pid, '_nc_backup_crosssells' );
				if ( function_exists( 'wc_delete_product_transients' ) ) {
					wc_delete_product_transients( $pid );
				}
			}

			$processed = $offset + count( $pids );
			$done      = ( $processed >= $total || empty( $pids ) );

			return [
				'processed' => min( $processed, $total ),
				'total'     => $total,
				'done'      => $done,
			];
		}

		if ( 0 === $total ) {
			$total = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT( DISTINCT post_id ) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s",
					'_nc_modified',
					'1'
				)
			);
		}

		$pids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s LIMIT %d",
				'_nc_modified',
				'1',
				$batch_size
			)
		);

		foreach ( $pids as $pid ) {
			$pid        = (int) $pid;
			$bak_upsell = get_post_meta( $pid, '_nc_backup_upsells', true );
			$bak_cross  = get_post_meta( $pid, '_nc_backup_crosssells', true );

			update_post_meta( $pid, '_upsell_ids', is_array( $bak_upsell ) ? $bak_upsell : [] );
			update_post_meta( $pid, '_crosssell_ids', is_array( $bak_cross ) ? $bak_cross : [] );

			delete_post_meta( $pid, '_nc_modified' );
			delete_post_meta( $pid, '_nc_backup_upsells' );
			delete_post_meta( $pid, '_nc_backup_crosssells' );
			if ( function_exists( 'wc_delete_product_transients' ) ) {
				wc_delete_product_transients( $pid );
			}
		}

		$processed = $offset + count( $pids );
		$done      = ( $processed >= $total || empty( $pids ) );

		return [
			'processed' => min( $processed, $total ),
			'total'     => $total,
			'done'      => $done,
		];
	}
}