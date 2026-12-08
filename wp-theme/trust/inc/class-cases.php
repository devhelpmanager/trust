<?php
/**
 * Кейсы: колонка «Главный» в админке, данные кейса для карточек блоков.
 *
 * @package Trust
 */

namespace Trust;

defined( 'ABSPATH' ) || exit;

/**
 * Поля кейса — inc/fields/content/case.php. Колонки «Услуги» и «Отрасли» добавляют
 * сами таксономии (show_admin_column).
 */
final class Cases {

	/**
	 * Регистрирует хуки.
	 */
	public static function register(): void {
		add_filter( 'manage_case_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_case_posts_custom_column', array( self::class, 'column' ), 10, 2 );
		add_action( 'admin_head-edit.php', array( self::class, 'column_styles' ) );
	}

	/**
	 * Колонки «Главный» и «Клиент» после заголовка.
	 *
	 * @param array $columns Колонки.
	 */
	public static function columns( array $columns ): array {
		$result = array();
		foreach ( $columns as $key => $label ) {
			$result[ $key ] = $label;
			if ( 'title' === $key ) {
				$result['trust_featured'] = __( 'Главный', 'trust' );
				$result['trust_client']   = __( 'Клиент', 'trust' );
			}
		}
		return $result;
	}

	/**
	 * Значение колонки.
	 *
	 * @param string $column  Колонка.
	 * @param int    $post_id Кейс.
	 */
	public static function column( string $column, int $post_id ): void {
		if ( 'trust_featured' === $column && get_post_meta( $post_id, Blog::FEATURED, true ) ) {
			printf( '<span aria-hidden="true">★</span><span class="screen-reader-text">%s</span>', esc_html__( 'Главный кейс', 'trust' ) );
		}
		if ( 'trust_client' === $column ) {
			echo esc_html( (string) get_post_meta( $post_id, 'trust_client', true ) );
		}
	}

	/**
	 * Чем занимается клиент: поле «Чем занимается клиент», иначе первая отрасль кейса.
	 *
	 * @param int $post_id Кейс.
	 */
	public static function niche( int $post_id ): string {
		$niche = trim( (string) get_post_meta( $post_id, 'trust_niche', true ) );
		if ( '' !== $niche ) {
			return $niche;
		}
		$terms = get_the_terms( $post_id, 'industry' );
		return is_array( $terms ) && $terms ? $terms[0]->name : '';
	}

	/**
	 * Название проекта для карточек: клиент, иначе заголовок кейса.
	 *
	 * @param int $post_id Кейс.
	 */
	public static function name( int $post_id ): string {
		$client = trim( (string) get_post_meta( $post_id, 'trust_client', true ) );
		return '' !== $client ? $client : get_the_title( $post_id );
	}

	/**
	 * Скриншот сайта: поле «Скриншот сайта», иначе «Изображение записи» (0 — нет).
	 *
	 * @param int $post_id Кейс.
	 */
	public static function screenshot( int $post_id ): int {
		$id = (int) get_post_meta( $post_id, 'trust_screenshot', true );
		return $id ? $id : (int) get_post_thumbnail_id( $post_id );
	}

	/**
	 * Команда проекта: строки поля «Команда проекта» — сотрудник (ID) и роль в проекте.
	 *
	 * @param int $post_id Кейс.
	 * @return array<int, array{member: int, role: string}>
	 */
	public static function team( int $post_id ): array {
		$rows = array();
		foreach ( (array) get_field( 'trust_team', $post_id ) as $row ) {
			if ( is_array( $row ) && ! empty( $row['member'] ) ) {
				$rows[] = array(
					'member' => (int) $row['member'],
					'role'   => trim( (string) ( $row['role'] ?? '' ) ),
				);
			}
		}
		return $rows;
	}

	/**
	 * Состав команды для вывода: опубликованные сотрудники и их роль в проекте (пусто — должность).
	 * Строки — свой список блока «Кто работал над проектом», а если он пуст — поле кейса «Команда
	 * проекта». Общий для блока и карточки «О проекте» (одно правило — один источник).
	 *
	 * @param int        $post_id Кейс.
	 * @param array|null $rows    Строки блока (member, role) или null — только поле кейса.
	 * @return array<int, string> ID сотрудника => роль.
	 */
	public static function members( int $post_id, ?array $rows = null ): array {
		$rows = array_filter( (array) $rows, static fn( $row ) => is_array( $row ) && ! empty( $row['member'] ) );
		$rows = $rows ? $rows : self::team( $post_id );
		$team = array();
		foreach ( $rows as $row ) {
			$id = (int) ( $row['member'] ?? 0 );
			if ( $id && 'team' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ) {
				$role        = trim( (string) ( $row['role'] ?? '' ) );
				$team[ $id ] = '' !== $role ? $role : trim( (string) get_post_meta( $id, 'trust_position', true ) );
			}
		}
		return $team;
	}

	/**
	 * Позиции в поиске: строки «запрос, Яндекс, Google» (позиция 0 — не указана).
	 *
	 * @param int $post_id Кейс.
	 * @return array<int, array{query: string, yandex: int, google: int}>
	 */
	public static function positions( int $post_id ): array {
		$rows       = array();
		$rows_count = (int) get_post_meta( $post_id, 'trust_positions', true );
		for ( $i = 0; $i < $rows_count; $i++ ) {
			$query = trim( (string) get_post_meta( $post_id, "trust_positions_{$i}_query", true ) );
			if ( '' === $query ) {
				continue;
			}
			$rows[] = array(
				'query'  => $query,
				'yandex' => (int) get_post_meta( $post_id, "trust_positions_{$i}_yandex", true ),
				'google' => (int) get_post_meta( $post_id, "trust_positions_{$i}_google", true ),
			);
		}
		return $rows;
	}

	/**
	 * Позиция в поиске для таблиц позиций: значок с числом (1–3 — фиолетовый, дальше — светлый;
	 * стили .pos-badge в main.css), 0 — «—» и «нет данных» для скринридеров. Общий для «Наших
	 * проектов в топе» и «Динамики ключевых слов».
	 *
	 * @param int $position Позиция (0 — не указана).
	 */
	public static function position_html( int $position ): string {
		if ( $position <= 0 ) {
			return '<span class="pos-none" aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'нет данных', 'trust' ) . '</span>';
		}
		return '<span class="pos-badge' . ( $position <= 3 ? ' is-top' : '' ) . '">' . esc_html( (string) $position ) . '</span>';
	}

	/**
	 * Строки позиций, заполненные в самом блоке «Динамика ключевых слов» (вне кейса или вместо
	 * данных кейса): тот же вид, что у positions().
	 *
	 * @param mixed $rows Повторитель блока: query, yandex, google.
	 * @return array<int, array{query: string, yandex: int, google: int}>
	 */
	public static function positions_rows( $rows ): array {
		$found = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$query = trim( (string) ( $row['query'] ?? '' ) );
			if ( '' !== $query ) {
				$found[] = array(
					'query'  => $query,
					'yandex' => (int) ( $row['yandex'] ?? 0 ),
					'google' => (int) ( $row['google'] ?? 0 ),
				);
			}
		}
		return $found;
	}

	/**
	 * Где и когда проверены позиции кейса: «Регион проверки» (пусто — регион кейса) и «данные на
	 * 01.11.2026». Общее для блоков «Наши проекты в топе» и «Динамика ключевых слов».
	 *
	 * @param int    $post_id    Кейс.
	 * @param string $date_label Слова перед датой («данные на»).
	 * @return string[] Непустые части: регион, дата.
	 */
	public static function positions_meta( int $post_id, string $date_label ): array {
		$region = trim( (string) get_post_meta( $post_id, 'trust_positions_region', true ) );
		$region = '' !== $region ? $region : trim( (string) get_post_meta( $post_id, 'trust_region', true ) );
		return self::positions_note( $region, (string) get_post_meta( $post_id, 'trust_positions_date', true ), $date_label );
	}

	/**
	 * Строка под таблицей позиций: регион и «данные на 01.11.2026» (одна для данных кейса и для
	 * строк, заполненных в блоке).
	 *
	 * @param string $region     Регион проверки.
	 * @param string $date       Дата проверки (Y-m-d или Ymd).
	 * @param string $date_label Слова перед датой («данные на»).
	 * @return string[] Непустые части: регион, дата.
	 */
	public static function positions_note( string $region, string $date, string $date_label ): array {
		$region = trim( $region );
		$time   = $date ? strtotime( $date ) : false;
		return array_values(
			array_filter(
				array(
					$region,
					$time ? trim( $date_label . ' ' . wp_date( 'd.m.Y', $time, new \DateTimeZone( 'UTC' ) ) ) : '',
				)
			)
		);
	}

	/**
	 * Ширина колонки «Главный».
	 */
	public static function column_styles(): void {
		if ( 'case' === ( get_current_screen()->post_type ?? '' ) ) {
			echo '<style>.fixed .column-trust_featured{width:5.5em;text-align:center}</style>';
		}
	}
}
