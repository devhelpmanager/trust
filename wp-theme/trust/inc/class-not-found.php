<?php
/**
 * Страница 404 и поиск по сайту (ТЗ, раздел 7: 404.php по макету portfolio-blog-404/404.html,
 * search.php — из элементов блога). Общее у них: тёмная карточка с формой поиска
 * (searchform.php), «Куда можно перейти» (template-parts/not-found/links.php) и стили
 * assets/css/not-found.css. Тексты 404 — «Настройки сайта → Страница 404», поиска — «Тексты
 * шаблонов». Карточки результатов — общая карточка материала (template-parts/cards/material.php).
 *
 * @package Trust
 */

namespace Trust;

defined( 'ABSPATH' ) || exit;

/**
 * 404 и поиск.
 */
final class Not_Found {

	/**
	 * Что ищется: статьи, ответы на вопросы, кейсы и страницы (ТЗ, раздел 7).
	 */
	public const SEARCH_TYPES = array( 'post', 'question', 'case', 'page' );

	/**
	 * Результатов на странице поиска.
	 */
	public const PER_PAGE = 10;

	/**
	 * Якорь списка результатов (ссылки пагинации ведут сразу к нему).
	 */
	public const ANCHOR = 'results';

	/**
	 * Регистрирует хуки.
	 */
	public static function register(): void {
		add_action( 'pre_get_posts', array( self::class, 'search_query' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Тексты 404 по умолчанию (из макета): ключ => текст. Поле настроек — nf_{ключ}.
	 */
	public static function defaults(): array {
		return array(
			'badge'         => __( 'Ошибка 404', 'trust' ),
			'title'         => __( 'Страница не найдена', 'trust' ),
			'text'          => __( 'Возможно, страницу удалили или в адресе опечатка. Найдите нужное через поиск или перейдите в один из разделов ниже.', 'trust' ),
			'placeholder'   => __( 'Например, SEO-аудит', 'trust' ),
			'go_title'      => __( 'Куда можно перейти', 'trust' ),
			'popular_title' => __( 'Популярное в блоге', 'trust' ),
			'popular_all'   => __( 'Все статьи', 'trust' ),
			'broken'        => __( 'Нашли битую ссылку? Напишите на {email}, откуда вы пришли, — исправим.', 'trust' ),
		);
	}

	/**
	 * Текст 404 из настроек или по умолчанию.
	 *
	 * @param string $key Ключ (defaults()).
	 */
	public static function text( string $key ): string {
		$value = Settings::get( 'nf_' . $key );
		return is_string( $value ) && '' !== trim( $value ) ? trim( $value ) : ( self::defaults()[ $key ] ?? '' );
	}

	/**
	 * Текст про битую ссылку: {email} — первый адрес из «Контактов» ссылкой mailto; «-» в
	 * настройке — не показывать; нет адреса — без строки.
	 *
	 * @return string Экранированная разметка или ''.
	 */
	public static function broken_html(): string {
		$text = self::text( 'broken' );
		if ( '-' === $text ) {
			return '';
		}
		$email = Contacts::emails()[0] ?? null;
		if ( str_contains( $text, '{email}' ) && ! $email ) {
			return '';
		}
		$link = $email ? '<a href="' . esc_url( $email['href'] ) . '">' . esc_html( $email['email'] ) . '</a>' : '';
		return str_replace( esc_html( '{email}' ), $link, esc_html( $text ) );
	}

	/**
	 * «Куда можно перейти»: заполненные строки настройки (значок, заголовок, подпись, адрес).
	 *
	 * @return array<int, array{icon: string, title: string, text: string, url: string, target: string}>
	 */
	public static function links(): array {
		$rows = array();
		foreach ( (array) Settings::get( 'nf_links', array() ) as $row ) {
			$title = trim( (string) ( $row['title'] ?? '' ) );
			$link  = is_array( $row['link'] ?? null ) ? $row['link'] : array();
			$url   = trim( (string) ( $link['url'] ?? '' ) );
			if ( '' === $title || '' === $url ) {
				continue;
			}
			$icon   = (string) ( $row['icon'] ?? '' );
			$rows[] = array(
				'icon'   => Icons::exists( $icon ) ? $icon : 'arrow-right',
				'title'  => $title,
				'text'   => trim( (string) ( $row['text'] ?? '' ) ),
				'url'    => $url,
				'target' => (string) ( $link['target'] ?? '' ),
			);
		}
		return $rows;
	}

	/**
	 * Популярное в блоге: статьи с наибольшим числом просмотров (при равенстве — новые).
	 *
	 * @param int $count Сколько.
	 * @return \WP_Post[]
	 */
	public static function popular( int $count = 3 ): array {
		return get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => 'publish',
				'has_password'     => false,
				'posts_per_page'   => $count,
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- сортировка по просмотрам, статьи без счётчика — в конце.
					'relation' => 'OR',
					'views'    => array(
						'key'  => Blog::VIEWS,
						'type' => 'NUMERIC',
					),
					array(
						'key'     => Blog::VIEWS,
						'compare' => 'NOT EXISTS',
					),
				),
				'orderby'          => array(
					'views' => 'DESC',
					'date'  => 'DESC',
				),
			)
		);
	}

	/**
	 * Основной запрос поиска: только статьи, ответы, кейсы и страницы, без записей под паролем,
	 * по PER_PAGE на странице. Пустой запрос ничего не находит.
	 *
	 * @param \WP_Query $query Запрос.
	 */
	public static function search_query( \WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_search() ) {
			return;
		}
		$query->set( 'post_type', self::SEARCH_TYPES );
		$query->set( 'post_status', 'publish' );
		$query->set( 'has_password', false );
		$query->set( 'posts_per_page', self::PER_PAGE );
		if ( '' === self::query() ) {
			$query->set( 'post__in', array( 0 ) );
		}
	}

	/**
	 * Поисковый запрос без лишних пробелов.
	 */
	public static function query(): string {
		return trim( (string) get_search_query( false ) );
	}

	/**
	 * H1 страницы поиска: «Поиск: «запрос»»; пустой запрос — «Поиск по сайту» («Тексты шаблонов»).
	 */
	public static function search_title(): string {
		$query = self::query();
		return '' === $query
			? Template_Texts::get( 'search_empty_title' )
			: str_replace( '{query}', $query, Template_Texts::get( 'search_title' ) );
	}

	/**
	 * Строка под H1: «Найдено: 12 материалов», «ничего не нашлось…» или подсказка при пустом запросе.
	 *
	 * @param int $total Сколько найдено.
	 */
	public static function search_lead( int $total ): string {
		if ( '' === self::query() ) {
			return Template_Texts::get( 'search_empty' );
		}
		if ( ! $total ) {
			return Template_Texts::get( 'search_none' );
		}
		$count = $total . ' ' . Article::plural( $total, array( __( 'материал', 'trust' ), __( 'материала', 'trust' ), __( 'материалов', 'trust' ) ) );
		return str_replace( '{n}', $count, Template_Texts::get( 'search_found' ) );
	}

	/**
	 * Стили: общая тёмная карточка (hero.css), 404 и поиск (not-found.css), карточки статей
	 * (blog.css); в поиске — ещё карточки материалов (materials.css) и пагинация.
	 */
	public static function enqueue(): void {
		if ( ! is_404() && ! is_search() ) {
			return;
		}
		wp_enqueue_style( 'trust-hero' );
		wp_enqueue_style( 'trust-not-found' );
		// Карточки статей и заглушка обложки — blog.css (и на 404, и в карточках материалов).
		wp_enqueue_style( 'trust-blog' );
		if ( is_search() ) {
			wp_enqueue_style( 'trust-pagination' );
			wp_enqueue_style( 'trust-materials' );
		}
	}
}
