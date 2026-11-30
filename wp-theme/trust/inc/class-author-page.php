<?php
/**
 * Страница сотрудника и автора (ТЗ, раздел 6.2; макет seo-blog/avtor.html): данные профиля,
 * «Статьи автора» по 12 на странице (/komanda/<сотрудник>/page/N/), редирект архива автора
 * WordPress на страницу сотрудника.
 *
 * @package Trust
 */

namespace Trust;

defined( 'ABSPATH' ) || exit;

/**
 * Профиль сотрудника (или пользователя без сотрудника) и его статьи.
 */
final class Author_Page {

	/**
	 * Статей на странице (ТЗ).
	 */
	public const PER_PAGE = 12;

	/**
	 * Якорь списка статей (ссылки пагинации ведут к нему).
	 */
	public const ANCHOR = 'posts';

	/**
	 * Регистрирует хуки.
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'template_redirect' ), 5 );
		add_filter( 'redirect_canonical', array( self::class, 'keep_paged' ) );
		add_action( 'pre_get_posts', array( self::class, 'author_query' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Архив автора WordPress (/author/<логин>/) — 301 на страницу связанного сотрудника (с той же
	 * страницей списка); страница статей сотрудника за пределами пагинации — 404.
	 */
	public static function template_redirect(): void {
		$paged = max( 1, (int) get_query_var( 'paged' ) );

		if ( is_author() ) {
			$user   = get_queried_object();
			$member = $user instanceof \WP_User ? Team::for_user( $user->ID ) : null;
			if ( $member && is_post_publicly_viewable( $member ) ) {
				wp_safe_redirect( self::url( $member, $paged ), 301 );
				exit;
			}
			return;
		}

		if ( $paged > 1 && is_singular( 'team' ) ) {
			$user = self::user_id( get_queried_object() );
			if ( ! $user || $paged > self::posts( $user, 1 )['pages'] ) {
				global $wp_query;
				$wp_query->set_404();
				status_header( 404 );
				nocache_headers();
			}
		}
	}

	/**
	 * WordPress убирает /page/N/ с адреса одиночной записи — у сотрудника это страница списка его
	 * статей, адрес остаётся; страница за пределами списка остаётся 404 (без «угадывания» адреса).
	 *
	 * @param string|false $url Адрес редиректа.
	 * @return string|false
	 */
	public static function keep_paged( $url ) {
		if ( (int) get_query_var( 'paged' ) > 1 && ( is_singular( 'team' ) || ( is_404() && '' !== (string) get_query_var( 'team' ) ) ) ) {
			return false;
		}
		return $url;
	}

	/**
	 * Архив автора без сотрудника: только статьи, 12 на странице.
	 *
	 * @param \WP_Query $query Запрос.
	 */
	public static function author_query( \WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_author() ) {
			return;
		}
		$query->set( 'post_type', 'post' );
		$query->set( 'posts_per_page', self::PER_PAGE );
		$query->set( 'ignore_sticky_posts', true );
	}

	/**
	 * Стили: общие стили блога (карточки, пагинация) и страницы автора.
	 */
	public static function enqueue(): void {
		if ( ! is_singular( 'team' ) && ! is_author() ) {
			return;
		}
		wp_enqueue_style( 'trust-blog', Assets::url( 'assets/css/blog.css' ), array( 'trust-main', 'trust-pagination' ), Assets::version( 'assets/css/blog.css' ) );
		wp_enqueue_style( 'trust-author', Assets::url( 'assets/css/author.css' ), array( 'trust-blog' ), Assets::version( 'assets/css/author.css' ) );
	}

	/**
	 * Пользователь WordPress сотрудника (0 — не связан).
	 *
	 * @param mixed $member Сотрудник.
	 */
	public static function user_id( $member ): int {
		if ( ! $member instanceof \WP_Post || 'team' !== $member->post_type ) {
			return 0;
		}
		$user = (int) get_post_meta( $member->ID, 'trust_user', true );
		return $user > 0 && get_userdata( $user ) ? $user : 0;
	}

	/**
	 * Адрес страницы N списка статей сотрудника.
	 *
	 * @param \WP_Post $member Сотрудник.
	 * @param int      $page   Страница.
	 */
	public static function url( \WP_Post $member, int $page = 1 ): string {
		$url = (string) get_permalink( $member );
		if ( $page < 2 ) {
			return $url;
		}
		return get_option( 'permalink_structure' )
			? user_trailingslashit( trailingslashit( $url ) . 'page/' . $page, 'paged' )
			: add_query_arg( 'paged', $page, $url );
	}

	/**
	 * Опубликованные статьи пользователя, новые первыми.
	 *
	 * @param int $user  Пользователь.
	 * @param int $paged Страница.
	 * @return array{posts: \WP_Post[], pages: int, total: int}
	 */
	public static function posts( int $user, int $paged ): array {
		if ( ! $user ) {
			return array(
				'posts' => array(),
				'pages' => 0,
				'total' => 0,
			);
		}
		$query = new \WP_Query(
			array(
				'post_type'           => 'post',
				'post_status'         => 'publish',
				'author'              => $user,
				'has_password'        => false,
				'ignore_sticky_posts' => true,
				'posts_per_page'      => self::PER_PAGE,
				'paged'               => max( 1, $paged ),
				'orderby'             => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
			)
		);
		return array(
			'posts' => $query->posts,
			'pages' => (int) $query->max_num_pages,
			'total' => (int) $query->found_posts,
		);
	}

	/**
	 * Профиль сотрудника для шаблона: имя, должность, фото, «Об авторе», «Пишет о», соцсети, цифры.
	 *
	 * @param \WP_Post $member Сотрудник.
	 * @return array{name: string, role: string, photo: int, alt: string, initials: string, about: string, label: string, topics: array, socials: array, posts: int, years: ?int, years_label: string, url: string}
	 */
	public static function member( \WP_Post $member ): array {
		$id    = $member->ID;
		$name  = Seo::h1( $member );
		$user  = self::user_id( $member );
		$posts = $user ? (int) count_user_posts( $user, 'post', true ) : 0;
		$years = Team::experience_years( $id );
		$area  = trim( (string) get_post_meta( $id, 'trust_experience_area', true ) );

		// Плашка: «Автор блога» у автора статей, иначе — отдел.
		$label = '';
		if ( $posts > 0 ) {
			$label = Template_Texts::get( 'author_label' );
		} else {
			$departments = get_the_terms( $id, 'department' );
			if ( is_array( $departments ) && $departments ) {
				$label = implode( ', ', wp_list_pluck( $departments, 'name' ) );
			}
		}

		return array(
			'name'        => $name,
			'role'        => trim( (string) get_post_meta( $id, 'trust_position', true ) ),
			'photo'       => (int) get_post_thumbnail_id( $member ),
			'alt'         => Team::photo_alt( $id ),
			'initials'    => Answers_List::initials( $name ),
			'about'       => self::about_html( (string) get_post_meta( $id, 'trust_about', true ) ),
			'label'       => $label,
			'topics'      => self::topics( $id ),
			'socials'     => self::socials( $id ),
			'posts'       => $posts,
			'years'       => $years,
			'years_label' => null === $years ? '' : trim( Team::years_word( $years ) . ' ' . ( '' !== $area ? $area : __( 'опыта', 'trust' ) ) ),
			'url'         => (string) get_permalink( $member ),
		);
	}

	/**
	 * Профиль пользователя без сотрудника: имя, «Биографические сведения», число статей.
	 *
	 * @param \WP_User $user Пользователь.
	 * @return array Как у member().
	 */
	public static function user( \WP_User $user ): array {
		$posts = (int) count_user_posts( $user->ID, 'post', true );
		return array(
			'name'        => $user->display_name,
			'role'        => '',
			'photo'       => 0,
			'alt'         => '',
			'initials'    => Answers_List::initials( $user->display_name ),
			'about'       => self::about_html( (string) $user->description ),
			'label'       => $posts > 0 ? Template_Texts::get( 'author_label' ) : '',
			'topics'      => array(),
			'socials'     => array(),
			'posts'       => $posts,
			'years'       => null,
			'years_label' => '',
			'url'         => get_author_posts_url( $user->ID ),
		);
	}

	/**
	 * «Об авторе»: абзацы из визуального редактора (без лишней разметки).
	 *
	 * @param string $text Текст поля.
	 */
	private static function about_html( string $text ): string {
		$text = trim( $text );
		return '' === $text ? '' : trim( wp_kses_post( wpautop( $text ) ) );
	}

	/**
	 * «Пишет о»: теги (со ссылками), затем свои темы (без ссылок), без повторов.
	 *
	 * @param int $id Сотрудник.
	 * @return array<int, array{name: string, url: string}>
	 */
	public static function topics( int $id ): array {
		$topics = array();
		$seen   = array();
		foreach ( (array) get_post_meta( $id, 'trust_topic_tags', true ) as $term_id ) {
			$term = get_term( (int) $term_id, 'post_tag' );
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}
			$link = get_term_link( $term );
			if ( isset( $seen[ mb_strtolower( $term->name ) ] ) ) {
				continue;
			}
			$seen[ mb_strtolower( $term->name ) ] = true;
			$topics[]                             = array(
				'name' => $term->name,
				// Тег без материалов — не ссылка: его страница пустая.
				'url'  => $term->count > 0 && ! is_wp_error( $link ) ? $link : '',
			);
		}
		foreach ( preg_split( '/\R/u', (string) get_post_meta( $id, 'trust_topics', true ) ) as $line ) {
			$line = trim( $line );
			if ( '' === $line || isset( $seen[ mb_strtolower( $line ) ] ) ) {
				continue;
			}
			$seen[ mb_strtolower( $line ) ] = true;
			$topics[]                       = array(
				'name' => $line,
				'url'  => '',
			);
		}
		return $topics;
	}

	/**
	 * Соцсети сотрудника: строки повторителя «Соцсети» (известные сети с адресом).
	 *
	 * @param int $id Сотрудник.
	 * @return array<int, array{network: string, label: string, url: string}>
	 */
	public static function socials( int $id ): array {
		$networks = Social::networks();
		$links    = array();
		$count    = (int) get_post_meta( $id, 'trust_socials', true );
		for ( $i = 0; $i < $count; $i++ ) {
			$network = (string) get_post_meta( $id, 'trust_socials_' . $i . '_network', true );
			$url     = trim( (string) get_post_meta( $id, 'trust_socials_' . $i . '_url', true ) );
			if ( '' !== $url && isset( $networks[ $network ] ) ) {
				$links[] = array(
					'network' => $network,
					'label'   => $networks[ $network ],
					'url'     => $url,
				);
			}
		}
		return $links;
	}
}
