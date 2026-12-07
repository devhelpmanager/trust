<?php
/**
 * Страница кейса (ТЗ, раздел 7; макет portfolio-blog-404/keys.html; шаблон single-case.php).
 *
 * Данные первого экрана, карточки «О проекте» и «Похожих кейсов». Разделы кейса — блоки
 * (Trust\Case_Blocks, шаг 4.17). Общие элементы берутся из общих источников: тёмная карточка и
 * цифры первого экрана — assets/css/hero.css, карточки похожих кейсов — Trust\Cases_Grid::card()
 * (как в портфолио), команда — Trust\Cases::members(), склонение — Trust\Article::plural().
 *
 * @package Trust
 */

namespace Trust;

defined( 'ABSPATH' ) || exit;

/**
 * Шаблон кейса.
 */
final class Case_Page {

	/**
	 * Сколько похожих кейсов.
	 */
	public const SIMILAR = 3;

	/**
	 * Якорь блока «Обсудим ваш проект» внизу страницы (на него ведёт «Хочу так же»).
	 */
	public const CTA_ANCHOR = 'contacts';

	/**
	 * Регистрирует хуки.
	 */
	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Стили: тёмная карточка первого экрана (trust-hero), страница и разделы кейса (trust-case),
	 * карточки похожих кейсов и «Обсудим ваш проект» — стили их блоков (просмотр на весь экран
	 * подключают сами картинки, Content::zoom()).
	 */
	public static function enqueue(): void {
		if ( ! is_singular( 'case' ) ) {
			return;
		}
		wp_enqueue_style( 'trust-hero' );
		wp_enqueue_style( 'trust-case' );
		foreach ( array( 'trust/cases-grid', 'trust/cta' ) as $name ) {
			$type = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
			foreach ( $type ? $type->style_handles : array() as $handle ) {
				wp_enqueue_style( $handle );
			}
		}
	}

	/**
	 * Сроки работ: «январь 2026 — июнь 2026»; без окончания — «январь 2026 — сейчас»;
	 * без начала — ''.
	 *
	 * @param int $id Кейс.
	 */
	public static function period( int $id ): string {
		$start = Blog::month_year( (string) get_post_meta( $id, 'trust_start', true ) );
		if ( '' === $start ) {
			return '';
		}
		$end = Blog::month_year( (string) get_post_meta( $id, 'trust_end', true ) );
		return $start . ' — ' . ( '' !== $end ? $end : Template_Texts::get( 'case_now' ) );
	}

	/**
	 * Строки карточки «О проекте»: подпись => значение (пустые не выводятся).
	 *
	 * @param int $id Кейс.
	 * @return array<string, string>
	 */
	public static function facts( int $id ): array {
		$rows = array(
			Template_Texts::get( 'case_client' )   => trim( (string) get_post_meta( $id, 'trust_client', true ) ),
			Template_Texts::get( 'case_industry' ) => Cases::niche( $id ),
			Template_Texts::get( 'case_region' )   => trim( (string) get_post_meta( $id, 'trust_region', true ) ),
			Template_Texts::get( 'case_period' )   => self::period( $id ),
			Template_Texts::get( 'case_services' ) => implode( ', ', Cases_Grid::terms( $id, 'service_type' ) ),
		);
		return array_filter( $rows, static fn( string $value ): bool => '' !== $value );
	}

	/**
	 * Команда в карточке «О проекте» — тот же состав, что в блоке «Кто работал над проектом»
	 * (его свой список или поле кейса), и якорь этого блока. Нет блока — ссылки нет.
	 *
	 * @param \WP_Post $post Кейс.
	 * @return array{members: array<int, string>, anchor: string}
	 */
	public static function team( \WP_Post $post ): array {
		$rows   = null;
		$anchor = '';
		foreach ( parse_blocks( $post->post_content ) as $block ) {
			if ( 'trust/case-team' !== $block['blockName'] ) {
				continue;
			}
			$data = (array) ( $block['attrs']['data'] ?? array() );
			if ( function_exists( 'acf_setup_meta' ) ) {
				acf_setup_meta( $data, 'trust-case-page-team', true );
				$rows   = (array) get_field( 'members' );
				$anchor = Blocks::anchor( get_field( 'anchor' ) );
				acf_reset_meta( 'trust-case-page-team' );
			}
			$anchor = '' !== $anchor ? $anchor : 'case-team';
			break;
		}
		return array(
			'members' => Cases::members( $post->ID, $rows ),
			'anchor'  => $anchor,
		);
	}

	/**
	 * «3 человека», «5 человек».
	 *
	 * @param int $n Число.
	 */
	public static function people( int $n ): string {
		return $n . ' ' . Article::plural( $n, array( __( 'человек', 'trust' ), __( 'человека', 'trust' ), __( 'человек', 'trust' ) ) );
	}

	/**
	 * Похожие кейсы: сначала с наибольшим числом общих услуг (при равенстве — новые), не хватает —
	 * последние кейсы. Кейсы под паролем не показываются (как в портфолио).
	 *
	 * @param int $id Кейс.
	 * @return int[]
	 */
	public static function similar( int $id ): array {
		$services = wp_get_post_terms( $id, 'service_type', array( 'fields' => 'ids' ) );
		$services = is_array( $services ) ? array_map( 'intval', $services ) : array();
		$base     = array(
			'post_type'      => 'case',
			'post_status'    => 'publish',
			'has_password'   => false,
			'post__not_in'   => array( $id ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- текущий кейс.
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'posts_per_page' => 50,
			'orderby'        => array(
				'date' => 'DESC',
				'ID'   => 'DESC',
			),
		);
		$ids      = array();
		if ( $services ) {
			$found = get_posts(
				$base + array(
					'tax_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- общие услуги.
						array(
							'taxonomy' => 'service_type',
							'terms'    => $services,
						),
					),
				)
			);
			$score = array();
			foreach ( $found as $i => $case ) {
				$own                  = wp_get_post_terms( (int) $case, 'service_type', array( 'fields' => 'ids' ) );
				$score[ (int) $case ] = array( count( array_intersect( $services, is_array( $own ) ? array_map( 'intval', $own ) : array() ) ), -$i );
			}
			arsort( $score );
			$ids = array_slice( array_keys( $score ), 0, self::SIMILAR );
		}
		if ( count( $ids ) < self::SIMILAR ) {
			$base['post__not_in']   = array_merge( array( $id ), $ids ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- уже выбранные.
			$base['posts_per_page'] = self::SIMILAR - count( $ids );
			$ids                    = array_merge( $ids, array_map( 'intval', get_posts( $base ) ) );
		}
		return $ids;
	}
}
