<?php
/**
 * Импорт и удаление демо-контента.
 *
 * Данные лежат в папке demo/. Демо-контент пополняется на каждом шаге разработки:
 * сейчас — «Настройки сайта», страницы, меню, политика конфиденциальности, термины, записи,
 * демо-авторы (пользователи WordPress).
 *
 * @package Trust
 */

namespace Trust\Demo;

use Trust\Blog;
use Trust\Fields;
use Trust\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Записывает и удаляет демо-контент, не трогая то, что изменено вручную.
 */
final class Importer {

	/**
	 * Опция с отпечатками записанных демо-настроек: имя поля => хеш значения.
	 */
	public const SETTINGS_RECORD = 'trust_demo_settings';

	/**
	 * Метаполе демо-записи: её адрес в демо-данных (например, page:seo/audit).
	 */
	public const META_ID = '_trust_demo_id';

	/**
	 * Метаполе демо-записи: отпечаток заголовка и текста на момент импорта.
	 */
	public const META_HASH = '_trust_demo_hash';

	/**
	 * Опция с демо-меню: область меню => ID меню.
	 */
	public const MENUS_RECORD = 'trust_demo_menus';

	/**
	 * От этой даты отсчитываются даты демо-записей («N дней назад» — days_ago()). Не от дня
	 * импорта: тогда порядок записей (статьи и ответы на вопросы в списке тега, новые сверху)
	 * зависел бы от того, в какой день и час импортировано демо. Время — 10:00 (у демо-вопросов
	 * своё — 12:00 их дня). Местное время сайта.
	 */
	public const DATE_ANCHOR = '2026-12-01 10:00:00';

	/**
	 * Дата демо-записи: за $days дней и $hours часов до DATE_ANCHOR (местное время сайта).
	 *
	 * @param int $days  Дней назад.
	 * @param int $hours Часов назад.
	 * @return string Y-m-d H:i:s.
	 */
	public static function days_ago( int $days, int $hours = 0 ): string {
		$anchor = new \DateTimeImmutable( self::DATE_ANCHOR, wp_timezone() );
		return $anchor->modify( sprintf( '-%d days -%d hours', $days, $hours ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Адрес демо-страницы политики конфиденциальности.
	 */
	private const PRIVACY_PAGE_PATH = 'politika-konfidencialnosti';

	/**
	 * Опция с прежней страницей политики конфиденциальности (до демо-импорта).
	 */
	public const PRIVACY_RECORD = 'trust_demo_privacy_page';

	/**
	 * Создаёт демо-страницы из demo/pages.php.
	 *
	 * Существующая демо-страница обновляется, если её не меняли вручную.
	 * Если по адресу уже есть своя (не демо) страница, она не трогается.
	 *
	 * Два прохода: сначала создаются недостающие страницы (пустыми), потом заполняется
	 * содержимое. В блоках есть ссылки {page:…} на страницы, которые идут в списке ниже
	 * (из «Аудита» — на «Вопросы SEO»): к моменту заполнения все они уже существуют.
	 *
	 * @param bool|string[] $force Обновить, даже если меняли вручную: true — все, иначе — адреса.
	 * @return array{created: string[], updated: string[], skipped: string[], forced: string[]}
	 */
	public static function import_pages( $force = array() ): array {
		$pages  = array_merge( require TRUST_DIR . '/demo/pages.php', self::checks( 'page' ) );
		$result = array(
			'created' => array(),
			'updated' => array(),
			'skipped' => array(),
			'forced'  => array(),
		);
		$fill   = array();

		foreach ( $pages as $page ) {
			$path = $page['path'];
			$demo = self::find_demo_post( 'page', $path );
			if ( ! $demo && ! empty( $page['was'] ) ) {
				$demo = self::rename_page( $page );
			}

			if ( $demo ) {
				if ( self::post_hash( $demo ) !== get_post_meta( $demo->ID, self::META_HASH, true ) ) {
					if ( ! self::is_forced( $force, $path ) ) {
						$result['skipped'][] = $path;
						continue;
					}
					$result['forced'][] = $path;
				}
				$fill[ $path ] = array( $demo->ID, $page, 'updated' );
				continue;
			}

			if ( get_page_by_path( $path ) ) {
				$result['skipped'][] = $path;
				continue;
			}

			$parent = str_contains( $path, '/' ) ? get_page_by_path( dirname( $path ) ) : null;
			$id     = wp_insert_post(
				wp_slash(
					array(
						'post_type'   => 'page',
						'post_status' => $page['status'] ?? 'publish',
						'post_title'  => $page['title'],
						'post_name'   => basename( $path ),
						'post_parent' => $parent ? $parent->ID : 0,
					)
				),
				true
			);
			if ( is_wp_error( $id ) ) {
				$result['skipped'][] = $path;
				continue;
			}

			update_post_meta( $id, self::META_ID, 'page:' . $path );
			$fill[ $path ] = array( $id, $page, 'created' );
		}

		foreach ( $fill as $path => list( $id, $page, $status ) ) {
			// SEO-поля страницы (группа «SEO»): из макетов, где H1 или title отличаются от заголовка.
			foreach ( self::resolve_links( $page['seo'] ?? array() ) as $name => $value ) {
				update_field( Fields::key( 'seo', $name ), $value, $id );
			}
			// Поля других групп страницы: 'fields' => array( группа => array( поле => значение ) ).
			foreach ( $page['fields'] ?? array() as $group => $values ) {
				foreach ( self::resolve_links( $values ) as $name => $value ) {
					update_field( Fields::key( $group, $name ), $value, $id );
				}
			}

			$content = isset( $page['blocks'] ) ? self::blocks_content( $page['blocks'] ) : ( $page['content'] ?? '' );
			// wp_slash: WordPress снимает слэши при сохранении, а в данных блоков есть \u003c и т. п.
			wp_update_post(
				wp_slash(
					array(
						'ID'           => $id,
						'post_title'   => $page['title'],
						'post_content' => $content,
						'menu_order'   => (int) ( $page['menu_order'] ?? 0 ),
					)
				)
			);
			update_post_meta( $id, self::META_HASH, self::post_hash( get_post( $id ) ) );

			// Тип страницы: при создании или если тип ещё не выбран — выбранный вручную не трогаем.
			$template = \Trust\Page_Types::template( $page['type'] ?? '' );
			if ( '' !== $template && ( 'created' === $status || '' === get_page_template_slug( $id ) ) ) {
				update_post_meta( $id, '_wp_page_template', $template );
			}

			$result[ $status ][] = $path;
		}

		return $result;
	}

	/**
	 * Скрытые записи «Проверка оформления» и «Все блоки» (demo/checks.php, шаг 8.1) этого типа —
	 * импортируются и удаляются вместе с остальными демо-записями типа. Файл читается при каждом
	 * вызове: данные превью блоков ссылаются на записи сайта (сотрудники), которых при первом
	 * импорте ещё нет — статьи импортируются уже после сотрудников.
	 *
	 * @param string $type Тип записи.
	 * @return array[]
	 */
	private static function checks( string $type ): array {
		$checks = require TRUST_DIR . '/demo/checks.php';
		return $checks[ $type ] ?? array();
	}

	/**
	 * Создаёт демо-записи типа из demo/<файл>.php: заголовок, анонс, текст, поля темы, термины;
	 * необязательно — slug (адрес), date (дата публикации), menu_order (порядок), status.
	 *
	 * Демо-запись обновляется, если её не меняли вручную (отпечаток учитывает и поля).
	 * Записи без даты получают даты по порядку файла: первая — самая новая, поэтому в списках
	 * они идут как в макете.
	 *
	 * @param string        $type  Тип записи.
	 * @param string        $file  Файл данных в папке demo/ без .php.
	 * @param bool|string[] $force Обновить, даже если меняли вручную: true — все, иначе — ключи.
	 * @return array{created: string[], updated: string[], skipped: string[], forced: string[]}
	 */
	public static function import_posts( string $type, string $file, $force = array() ): array {
		$items  = array_merge( require TRUST_DIR . '/demo/' . $file . '.php', self::checks( $type ) );
		$result = array(
			'created' => array(),
			'updated' => array(),
			'skipped' => array(),
			'forced'  => array(),
		);

		foreach ( $items as $index => $item ) {
			$key  = $item['key'];
			$demo = self::find_demo_post( $type, $key );

			if ( $demo && self::post_hash( $demo ) !== get_post_meta( $demo->ID, self::META_HASH, true ) ) {
				if ( ! self::is_forced( $force, $key ) ) {
					$result['skipped'][] = $key;
					continue;
				}
				$result['forced'][] = $key;
			}

			$data = array(
				'post_type'    => $type,
				'post_title'   => $item['title'],
				'post_excerpt' => $item['excerpt'] ?? '',
				// Блоки темы после текста (blocks — как у страниц: картинки и ссылки-заглушки).
				'post_content' => ( $item['content'] ?? '' ) . ( empty( $item['blocks'] ) ? '' : "\n\n" . self::blocks_content( $item['blocks'] ) ),
				'menu_order'   => $item['menu_order'] ?? 0,
			);
			if ( isset( $item['date'] ) ) {
				$data['post_date']     = $item['date'];
				$data['post_date_gmt'] = get_gmt_from_date( $item['date'] );
			}
			// Автор — демо-автор ({user:ключ}, demo/users.php).
			if ( isset( $item['author'] ) ) {
				$author = (int) self::resolve_links( $item['author'] );
				if ( $author ) {
					$data['post_author'] = $author;
				}
			}

			if ( $demo ) {
				$data['ID'] = $demo->ID;
				wp_update_post( wp_slash( $data ) );
				$id = $demo->ID;
			} else {
				$data['post_status'] = $item['status'] ?? 'publish';
				if ( isset( $item['slug'] ) ) {
					$data['post_name'] = $item['slug'];
				}
				// Без своей даты — по часу назад от DATE_ANCHOR в порядке демо-данных (первая — новее).
				if ( ! isset( $item['date'] ) ) {
					$data['post_date']     = self::days_ago( 0, $index + 1 );
					$data['post_date_gmt'] = get_gmt_from_date( $data['post_date'] );
				}
				$id = wp_insert_post( wp_slash( $data ), true );
				if ( is_wp_error( $id ) ) {
					$result['skipped'][] = $key;
					continue;
				}
				update_post_meta( $id, self::META_ID, $type . ':' . $key );
			}

			foreach ( $item['terms'] ?? array() as $taxonomy => $keys ) {
				$term_ids = array();
				foreach ( $keys as $term_key ) {
					$term = self::find_demo_term( $taxonomy, $taxonomy . ':' . $term_key );
					if ( $term ) {
						$term_ids[] = $term->term_id;
					}
				}
				wp_set_object_terms( $id, $term_ids, $taxonomy );
			}

			foreach ( self::resolve_links( $item['fields'] ?? array() ) as $name => $value ) {
				update_field( Fields::key( $type, $name ), $value, $id );
			}
			// Служебные метаполя (лайки статей и т. п.): 'meta' => array( ключ => значение ).
			foreach ( $item['meta'] ?? array() as $name => $value ) {
				update_post_meta( $id, $name, $value );
			}
			// Обложка — картинка из demo/images/ (в медиатеку добавляется один раз).
			if ( ! empty( $item['thumbnail'] ) ) {
				$image = self::demo_image( $item['thumbnail'], $item['title'] );
				if ( $image ) {
					set_post_thumbnail( $id, $image );
				}
			}
			// Поля группы «SEO» (общей для нескольких типов).
			foreach ( self::resolve_links( $item['seo'] ?? array() ) as $name => $value ) {
				update_field( Fields::key( 'seo', $name ), $value, $id );
			}

			update_post_meta( $id, self::META_HASH, self::post_hash( get_post( $id ) ) );
			// Демо-комментарии (у статьи о robots.txt — из макета статьи).
			if ( ! empty( $item['comments'] ) ) {
				self::import_comments( $id, $type . ':' . $key, $item['comments'], ! $demo || self::is_forced( $force, $key ) );
			}
			$result[ $demo ? 'updated' : 'created' ][] = $key;
		}

		return $result;
	}

	/**
	 * Демо-комментарии записи: одобренные, с датой «через N минут после публикации записи»,
	 * ответы — по ключу родителя, автор — демо-автор ({user:ключ}: имя сотрудника и email
	 * пользователя) или читатель (name, email), лайки — метаполе. Уже созданные не меняются, с
	 * --force — обновляются. Удаляются вместе с записью.
	 *
	 * @param int    $post_id  Запись.
	 * @param string $prefix   Ключ записи (тип:ключ).
	 * @param array  $comments Комментарии: key, parent, user или name и email, text, minutes, likes.
	 * @param bool   $update   Обновить уже созданные.
	 */
	private static function import_comments( int $post_id, string $prefix, array $comments, bool $update ): void {
		$base = (int) strtotime( get_post_field( 'post_date_gmt', $post_id ) . ' UTC' );
		$ids  = array();
		foreach ( $comments as $comment ) {
			$demo_id  = 'comment:' . $prefix . ':' . $comment['key'];
			$found    = get_comments(
				array(
					'post_id'    => $post_id,
					'status'     => 'all',
					'number'     => 1,
					'meta_key'   => self::META_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- разовая команда WP-CLI.
					'meta_value' => $demo_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- см. выше.
				)
			);
			$existing = $found[0] ?? null;
			if ( $existing && ! $update ) {
				$ids[ $comment['key'] ] = (int) $existing->comment_ID;
				continue;
			}
			$user  = isset( $comment['user'] ) ? (int) self::resolve_links( $comment['user'] ) : 0;
			$name  = (string) ( $comment['name'] ?? '' );
			$email = (string) ( $comment['email'] ?? '' );
			if ( $user ) {
				$member = \Trust\Team::for_user( $user );
				$name   = $member ? get_the_title( $member ) : (string) get_the_author_meta( 'display_name', $user );
				$email  = (string) get_the_author_meta( 'user_email', $user );
			}
			$time = min( time() - MINUTE_IN_SECONDS, $base + (int) $comment['minutes'] * MINUTE_IN_SECONDS );
			$data = array(
				'comment_post_ID'      => $post_id,
				'comment_author'       => $name,
				'comment_author_email' => $email,
				'comment_author_url'   => '',
				'comment_content'      => $comment['text'],
				'comment_parent'       => isset( $comment['parent'] ) ? (int) ( $ids[ $comment['parent'] ] ?? 0 ) : 0,
				'comment_type'         => 'comment',
				'comment_approved'     => 1,
				'user_id'              => $user,
				'comment_date_gmt'     => gmdate( 'Y-m-d H:i:s', $time ),
				'comment_date'         => get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $time ) ),
			);
			if ( $existing ) {
				$data['comment_ID'] = (int) $existing->comment_ID;
				wp_update_comment( wp_slash( $data ) );
				$id = (int) $existing->comment_ID;
			} else {
				$id = (int) wp_insert_comment( wp_slash( $data ) );
				if ( ! $id ) {
					continue;
				}
				add_comment_meta( $id, self::META_ID, $demo_id );
			}
			update_comment_meta( $id, Blog::LIKES, (int) ( $comment['likes'] ?? 0 ) );
			$ids[ $comment['key'] ] = $id;
		}
	}

	/**
	 * Картинка демо-контента из demo/images/ в медиатеке: при первом импорте копируется
	 * в «Загрузки» (с уменьшенными копиями), дальше берётся уже загруженная; если файл в теме
	 * изменился — загружается заново, недостающие размеры нарезаются.
	 *
	 * @param string $file    Имя файла в demo/images/.
	 * @param string $alt     Описание картинки.
	 * @param string $caption Подпись картинки в медиатеке ('' — не менять).
	 * @return int ID картинки или 0.
	 */
	public static function demo_image( string $file, string $alt, string $caption = '' ): int {
		$id = self::demo_image_file( $file, $alt );
		if ( $id && '' !== $caption && get_post_field( 'post_excerpt', $id ) !== $caption ) {
			wp_update_post(
				array(
					'ID'           => $id,
					'post_excerpt' => $caption,
				)
			);
		}
		return $id;
	}

	/**
	 * Файл картинки демо-контента в медиатеке (см. demo_image()).
	 *
	 * @param string $file Имя файла в demo/images/.
	 * @param string $alt  Описание картинки.
	 * @return int ID картинки или 0.
	 */
	private static function demo_image_file( string $file, string $alt ): int {
		$path = TRUST_DIR . '/demo/images/' . basename( $file );
		if ( ! is_readable( $path ) ) {
			return 0;
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$hash  = (string) md5_file( $path );
		$found = self::find_demo_post( 'attachment', $file );
		if ( $found && get_post_meta( $found->ID, self::META_HASH, true ) === $hash ) {
			// Картинка загружена до того, как тема завела новые размеры, — нарезать недостающие.
			if ( wp_get_missing_image_subsizes( $found->ID ) ) {
				wp_update_image_subsizes( $found->ID );
			}
			return $found->ID;
		}
		if ( $found ) {
			// Файл в теме обновился — старая картинка заменяется новой.
			wp_delete_attachment( $found->ID, true );
		}
		$upload = wp_upload_bits( basename( $file ), null, (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- файл темы.
		if ( ! empty( $upload['error'] ) ) {
			return 0;
		}
		// Как при загрузке в медиатеку: JPG и PNG — в WebP (Trust\Images).
		$type   = wp_check_filetype( $upload['file'] );
		$upload = \Trust\Images::convert_upload( array_merge( $upload, array( 'type' => $type['type'] ) ) );
		$id     = wp_insert_attachment(
			array(
				'post_mime_type' => $upload['type'],
				'post_title'     => $alt,
				'post_status'    => 'inherit',
			),
			$upload['file']
		);
		if ( ! $id || is_wp_error( $id ) ) {
			return 0;
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		update_post_meta( $id, self::META_ID, 'attachment:' . $file );
		update_post_meta( $id, self::META_HASH, $hash );
		return $id;
	}

	/**
	 * Переносит в корзину пример WordPress «Hello world!» / «Привет, мир!», если его не меняли:
	 * демо-статьи блога заменяют его (а на сайте он не нужен). Из корзины его можно вернуть.
	 *
	 * @return bool Перенесён ли.
	 */
	public static function trash_sample_post(): bool {
		$post = get_post( 1 );
		if ( ! $post || 'post' !== $post->post_type || 'publish' !== $post->post_status
			|| ! in_array( $post->post_title, array( 'Hello world!', 'Привет, мир!' ), true )
			|| $post->post_modified_gmt !== $post->post_date_gmt ) {
			return false;
		}
		return (bool) wp_trash_post( $post->ID );
	}

	/**
	 * Префикс логина демо-автора.
	 */
	private const USER_PREFIX = 'trust-demo-';

	/**
	 * Демо-автор по ключу (метаполе _trust_demo_id = user:ключ).
	 *
	 * @param string $key Ключ.
	 */
	private static function find_demo_user( string $key ): ?\WP_User {
		$users = get_users(
			array(
				'meta_key'   => self::META_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- разовая команда WP-CLI.
				'meta_value' => 'user:' . $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- см. выше.
				'number'     => 1,
			)
		);
		return $users[0] ?? null;
	}

	/**
	 * Создаёт демо-авторов (demo/users.php): роль «Автор», случайный пароль, email в зоне .invalid.
	 * Уже созданные не меняются; занятый чужим пользователем логин пропускается.
	 *
	 * @return array{created: string[], skipped: string[]}
	 */
	public static function import_users(): array {
		$result = array(
			'created' => array(),
			'skipped' => array(),
		);
		foreach ( (array) require TRUST_DIR . '/demo/users.php' as $key ) {
			if ( self::find_demo_user( $key ) ) {
				continue;
			}
			$login = self::USER_PREFIX . $key;
			if ( username_exists( $login ) || email_exists( $login . '@example.invalid' ) ) {
				$result['skipped'][] = $key;
				continue;
			}
			$id = wp_insert_user(
				array(
					'user_login'           => $login,
					'user_pass'            => wp_generate_password( 40, true, true ),
					'user_email'           => $login . '@example.invalid',
					'display_name'         => '[Имя Фамилия]',
					'nickname'             => '[Имя Фамилия]',
					'role'                 => 'author',
					'show_admin_bar_front' => 'false',
				)
			);
			if ( is_wp_error( $id ) ) {
				$result['skipped'][] = $key;
				continue;
			}
			update_user_meta( $id, self::META_ID, 'user:' . $key );
			$result['created'][] = $key;
		}
		return $result;
	}

	/**
	 * Удаляет демо-авторов, у которых не осталось записей (демо-записи удаляются раньше;
	 * оставленные изменённые вручную записи сохраняют автора).
	 *
	 * @return array{removed: string[], kept: string[]}
	 */
	public static function remove_users(): array {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$result = array(
			'removed' => array(),
			'kept'    => array(),
		);
		$users  = get_users(
			array(
				'meta_key' => self::META_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- разовая команда WP-CLI.
			)
		);
		foreach ( $users as $user ) {
			$id    = (string) get_user_meta( $user->ID, self::META_ID, true );
			$posts = get_posts(
				array(
					'author'      => $user->ID,
					'post_type'   => 'any',
					'post_status' => 'any',
					'numberposts' => 1,
					'fields'      => 'ids',
				)
			);
			if ( $posts ) {
				$result['kept'][] = $id;
				continue;
			}
			wp_delete_user( $user->ID );
			$result['removed'][] = $id;
		}
		return $result;
	}

	/**
	 * Удаляет картинки демо-контента (вместе с файлами).
	 *
	 * @return int Сколько удалено.
	 */
	public static function remove_images(): int {
		$images = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'any',
				'numberposts' => -1,
				'meta_key'    => self::META_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- разовая команда WP-CLI.
			)
		);
		foreach ( $images as $image ) {
			wp_delete_attachment( $image->ID, true );
		}
		return count( $images );
	}

	/**
	 * Удаляет демо-записи типа, которые не меняли вручную.
	 *
	 * @param string $type Тип записи.
	 * @return array{removed: string[], kept: string[]}
	 */
	public static function remove_posts( string $type ): array {
		$result = array(
			'removed' => array(),
			'kept'    => array(),
		);
		$posts  = get_posts(
			array(
				'post_type'   => $type,
				'post_status' => 'any',
				'numberposts' => -1,
				'meta_key'    => self::META_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- разовая команда WP-CLI.
			)
		);

		foreach ( $posts as $post ) {
			$id = (string) get_post_meta( $post->ID, self::META_ID, true );
			if ( self::post_hash( $post ) === get_post_meta( $post->ID, self::META_HASH, true ) ) {
				wp_delete_post( $post->ID, true );
				$result['removed'][] = $id;
			} else {
				$result['kept'][] = $id;
			}
		}

		return $result;
	}

	/**
	 * Удаляет демо-страницы, которые не меняли вручную (вложенные — первыми).
	 *
	 * @return array{removed: string[], kept: string[]}
	 */
	public static function remove_pages(): array {
		$result = array(
			'removed' => array(),
			'kept'    => array(),
		);
		$posts  = get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => 'any',
				'numberposts' => -1,
				'meta_key'    => self::META_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- разовая команда WP-CLI.
			)
		);

		usort(
			$posts,
			static fn( $a, $b ) => substr_count( (string) get_post_meta( $b->ID, self::META_ID, true ), '/' )
				<=> substr_count( (string) get_post_meta( $a->ID, self::META_ID, true ), '/' )
		);

		foreach ( $posts as $post ) {
			$id = (string) get_post_meta( $post->ID, self::META_ID, true );
			if ( self::post_hash( $post ) === get_post_meta( $post->ID, self::META_HASH, true ) ) {
				wp_delete_post( $post->ID, true );
				$result['removed'][] = $id;
			} else {
				$result['kept'][] = $id;
			}
		}

		return $result;
	}

	/**
	 * Создаёт демо-термины из demo/terms.php.
	 *
	 * Демо-термин обновляется, если его не меняли вручную. Если термин с таким названием
	 * уже есть и он не демо, он не трогается.
	 *
	 * @param bool|string[] $force Обновить, даже если меняли вручную: true — все, иначе — «таксономия:ключ».
	 * @return array{created: string[], updated: string[], skipped: string[], forced: string[]}
	 */
	public static function import_terms( $force = array() ): array {
		$taxonomies = require TRUST_DIR . '/demo/terms.php';
		$result     = array(
			'created' => array(),
			'updated' => array(),
			'skipped' => array(),
			'forced'  => array(),
		);

		foreach ( $taxonomies as $taxonomy => $terms ) {
			foreach ( $terms as $key => $data ) {
				$data = ( is_array( $data ) ? $data : array( 'name' => $data ) ) + array(
					'description' => '',
					'fields'      => array(),
				);
				$id   = $taxonomy . ':' . $key;
				$demo = self::find_demo_term( $taxonomy, $id );

				if ( $demo ) {
					$modified = self::term_hash( $demo ) !== get_term_meta( $demo->term_id, self::META_HASH, true );
					if ( $modified && ! self::is_forced( $force, $id, (string) $key ) ) {
						$result['skipped'][] = $id;
					} elseif ( self::write_term( $demo->term_id, $taxonomy, $data ) || $modified ) {
						$result[ $modified ? 'forced' : 'updated' ][] = $id;
					}
					continue;
				}

				if ( term_exists( $data['name'], $taxonomy ) ) {
					$result['skipped'][] = $id;
					continue;
				}

				$term = wp_insert_term( $data['name'], $taxonomy, array( 'description' => $data['description'] ) );
				if ( is_wp_error( $term ) ) {
					$result['skipped'][] = $id;
					continue;
				}

				update_term_meta( $term['term_id'], self::META_ID, $id );
				self::write_term( $term['term_id'], $taxonomy, $data );
				$result['created'][] = $id;
			}
		}

		return $result;
	}

	/**
	 * Записывает название, описание и поля демо-термина и его отпечаток.
	 *
	 * @param int    $term_id  Термин.
	 * @param string $taxonomy Таксономия.
	 * @param array  $data     Название, описание, поля из demo/terms.php.
	 * @return bool Изменилось ли что-нибудь.
	 */
	private static function write_term( int $term_id, string $taxonomy, array $data ): bool {
		$term    = get_term( $term_id, $taxonomy );
		$changed = false;

		if ( $term->name !== $data['name'] || $term->description !== $data['description'] ) {
			wp_update_term(
				$term_id,
				$taxonomy,
				array(
					'name'        => $data['name'],
					'description' => $data['description'],
				)
			);
			$changed = true;
		}

		foreach ( self::resolve_links( $data['fields'] ) as $name => $value ) {
			$current = get_term_meta( $term_id, $name, true );
			if ( is_scalar( $value ) ? (string) $current !== (string) $value : $current !== $value ) {
				update_field( Fields::key( $taxonomy, $name ), $value, 'term_' . $term_id );
				$changed = true;
			}
		}

		update_term_meta( $term_id, self::META_HASH, self::term_hash( get_term( $term_id, $taxonomy ) ) );
		return $changed;
	}

	/**
	 * Удаляет демо-термины, которые не меняли вручную.
	 *
	 * @return array{removed: string[], kept: string[]}
	 */
	public static function remove_terms(): array {
		$result = array(
			'removed' => array(),
			'kept'    => array(),
		);
		$terms  = get_terms(
			array(
				'taxonomy'   => array_keys( require TRUST_DIR . '/demo/terms.php' ),
				'hide_empty' => false,
				'meta_key'   => self::META_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- разовая команда WP-CLI.
			)
		);

		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$id = (string) get_term_meta( $term->term_id, self::META_ID, true );
			if ( self::term_hash( $term ) === get_term_meta( $term->term_id, self::META_HASH, true ) ) {
				wp_delete_term( $term->term_id, $term->taxonomy );
				$result['removed'][] = $id;
			} else {
				$result['kept'][] = $id;
			}
		}

		return $result;
	}

	/**
	 * Демо-термин по его идентификатору в демо-данных.
	 *
	 * @param string $taxonomy Таксономия.
	 * @param string $id       Идентификатор: <таксономия>:<ключ>.
	 */
	private static function find_demo_term( string $taxonomy, string $id ): ?\WP_Term {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'number'     => 1,
				'meta_key'   => self::META_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- разовая команда WP-CLI.
				'meta_value' => $id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- разовая команда WP-CLI.
			)
		);
		return is_array( $terms ) && $terms ? $terms[0] : null;
	}

	/**
	 * Отпечаток термина: название, ярлык, описание и поля темы (метаполя trust_…).
	 *
	 * @param \WP_Term $term Термин.
	 */
	private static function term_hash( \WP_Term $term ): string {
		$source = $term->name . "\n" . $term->slug . "\n" . $term->description;
		$fields = self::theme_meta( (array) get_term_meta( $term->term_id ) );

		if ( $fields ) {
			$source .= "\n" . wp_json_encode( $fields );
		}
		return md5( $source );
	}

	/**
	 * Создаёт демо-меню из demo/menus.php и назначает их областям.
	 *
	 * Меню не создаётся, если оно уже импортировано или в области стоит своё меню.
	 *
	 * @return array{created: string[], skipped: string[]}
	 */
	public static function import_menus(): array {
		$menus     = require TRUST_DIR . '/demo/menus.php';
		$record    = (array) get_option( self::MENUS_RECORD, array() );
		$locations = (array) get_theme_mod( 'nav_menu_locations', array() );
		$result    = array(
			'created'      => array(),
			'skipped'      => array(),
			'descriptions' => 0,
		);

		foreach ( $menus as $location => $menu ) {
			$is_imported = ! empty( $record[ $location ] ) && is_nav_menu( $record[ $location ] );
			$is_occupied = ! empty( $locations[ $location ] ) && is_nav_menu( $locations[ $location ] );
			if ( $is_imported ) {
				$result['descriptions'] += self::fill_menu_descriptions( (int) $record[ $location ], $menu['items'] );
			}
			if ( $is_imported || $is_occupied ) {
				$result['skipped'][] = $location;
				continue;
			}

			$name    = wp_get_nav_menu_object( $menu['name'] ) ? $menu['name'] . ' (демо)' : $menu['name'];
			$menu_id = wp_create_nav_menu( $name );
			if ( is_wp_error( $menu_id ) ) {
				$result['skipped'][] = $location;
				continue;
			}

			self::add_menu_items( (int) $menu_id, $menu['items'], 0 );

			$locations[ $location ] = (int) $menu_id;
			$record[ $location ]    = (int) $menu_id;
			$result['created'][]    = $location;
		}

		set_theme_mod( 'nav_menu_locations', $locations );
		update_option( self::MENUS_RECORD, $record, false );
		return $result;
	}

	/**
	 * Уже созданное демо-меню получает новые описания пунктов верхнего уровня из demo/menus.php
	 * (подпись ссылки на страницу раздела в мобильном меню): только у пунктов, ведущих на ту же
	 * демо-страницу, и только если описание пустое — своё описание владельца не меняется.
	 *
	 * @param int   $menu_id Демо-меню.
	 * @param array $items   Пункты из demo/menus.php.
	 * @return int Сколько описаний добавлено.
	 */
	private static function fill_menu_descriptions( int $menu_id, array $items ): int {
		$filled = 0;
		$menu   = (array) wp_get_nav_menu_items( $menu_id, array( 'update_post_term_cache' => false ) );
		foreach ( $items as $item ) {
			$page = empty( $item['page'] ) || empty( $item['description'] ) ? null : get_page_by_path( $item['page'] );
			if ( ! $page ) {
				continue;
			}
			foreach ( $menu as $menu_item ) {
				if ( 0 === (int) $menu_item->menu_item_parent && 'page' === $menu_item->object && (int) $menu_item->object_id === $page->ID && '' === trim( (string) $menu_item->description ) ) {
					wp_update_post(
						array(
							'ID'           => $menu_item->ID,
							'post_content' => $item['description'],
						)
					);
					++$filled;
				}
			}
		}
		return $filled;
	}

	/**
	 * Удаляет демо-меню.
	 *
	 * @return array{removed: string[]}
	 */
	public static function remove_menus(): array {
		$record    = (array) get_option( self::MENUS_RECORD, array() );
		$locations = (array) get_theme_mod( 'nav_menu_locations', array() );
		$result    = array( 'removed' => array() );

		foreach ( $record as $location => $menu_id ) {
			if ( is_nav_menu( $menu_id ) ) {
				wp_delete_nav_menu( $menu_id );
				$result['removed'][] = $location;
			}
			if ( isset( $locations[ $location ] ) && (int) $locations[ $location ] === (int) $menu_id ) {
				unset( $locations[ $location ] );
			}
		}

		set_theme_mod( 'nav_menu_locations', $locations );
		delete_option( self::MENUS_RECORD );
		return $result;
	}

	/**
	 * Добавляет пункты меню (рекурсивно — вложенные).
	 *
	 * Позиция сквозная по всему меню (родитель, его вложенные, следующий пункт…) —
	 * так пункты стоят по порядку и в редакторе меню WordPress.
	 *
	 * @param int   $menu_id  ID меню.
	 * @param array $items    Пункты из demo/menus.php.
	 * @param int   $parent_id ID родительского пункта.
	 * @param int   $position Сквозной счётчик позиций.
	 */
	private static function add_menu_items( int $menu_id, array $items, int $parent_id, int &$position = 0 ): void {
		foreach ( $items as $item ) {
			$args = array(
				'menu-item-title'       => $item['title'],
				'menu-item-status'      => 'publish',
				'menu-item-parent-id'   => $parent_id,
				'menu-item-position'    => ++$position,
				'menu-item-description' => $item['description'] ?? '',
				'menu-item-classes'     => $item['classes'] ?? '',
			);

			if ( ! empty( $item['page'] ) ) {
				$page = get_page_by_path( $item['page'] );
				if ( ! $page ) {
					continue;
				}
				$args['menu-item-type']      = 'post_type';
				$args['menu-item-object']    = 'page';
				$args['menu-item-object-id'] = $page->ID;
			} else {
				$args['menu-item-type'] = 'custom';
				$args['menu-item-url']  = $item['url'];
			}

			$item_id = wp_update_nav_menu_item( $menu_id, 0, $args );
			if ( ! is_wp_error( $item_id ) && ! empty( $item['children'] ) ) {
				self::add_menu_items( $menu_id, $item['children'], (int) $item_id, $position );
			}
		}
	}

	/**
	 * Обновлять ли демо-элемент, даже если его меняли вручную: true — все, иначе — по списку
	 * (адрес страницы, ключ записи, «таксономия:ключ» или ключ термина, имя настройки).
	 *
	 * @param bool|string[] $force Всё или список.
	 * @param string        ...$keys Ключи элемента.
	 */
	private static function is_forced( $force, string ...$keys ): bool {
		return true === $force || ( is_array( $force ) && array_intersect( $keys, $force ) );
	}

	/**
	 * Переименование демо-страницы (поле was в demo/pages.php): уже созданная страница
	 * получает новый ярлык и метку демо-данных. Заголовок меняется, если он прежний (не правился
	 * вручную), — у неизменённой страницы его и текст затем обновит обычный импорт. Пункты меню,
	 * ведущие на страницу, с прежним заголовком получают новый. Редирект со старого адреса не
	 * создаётся.
	 *
	 * @param array $page Страница из demo/pages.php.
	 */
	private static function rename_page( array $page ): ?\WP_Post {
		$old = self::find_demo_post( 'page', $page['was']['path'] );
		if ( ! $old || get_page_by_path( $page['path'] ) ) {
			return null;
		}

		$was_title = (string) ( $page['was']['title'] ?? '' );
		$unchanged = self::post_hash( $old ) === get_post_meta( $old->ID, self::META_HASH, true );
		$update    = array(
			'ID'        => $old->ID,
			'post_name' => basename( $page['path'] ),
		);
		if ( $was_title === $old->post_title ) {
			$update['post_title'] = $page['title'];
		}
		wp_update_post( wp_slash( $update ) );
		update_post_meta( $old->ID, self::META_ID, 'page:' . $page['path'] );
		if ( $unchanged ) {
			update_post_meta( $old->ID, self::META_HASH, self::post_hash( get_post( $old->ID ) ) );
		}

		$items = get_posts(
			array(
				'post_type'   => 'nav_menu_item',
				'post_status' => 'any',
				'numberposts' => -1,
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- разовая команда WP-CLI.
					array(
						'key'   => '_menu_item_object_id',
						'value' => (string) $old->ID,
					),
					array(
						'key'   => '_menu_item_object',
						'value' => 'page',
					),
				),
			)
		);
		foreach ( $items as $item ) {
			if ( $was_title === $item->post_title ) {
				wp_update_post(
					wp_slash(
						array(
							'ID'         => $item->ID,
							'post_title' => $page['title'],
						)
					)
				);
			}
		}

		return get_post( $old->ID );
	}

	/**
	 * Демо-запись по её адресу в демо-данных.
	 *
	 * @param string $type Тип записи.
	 * @param string $path Адрес в демо-данных.
	 */
	private static function find_demo_post( string $type, string $path ): ?\WP_Post {
		$posts = get_posts(
			array(
				'post_type'   => $type,
				'post_status' => 'any',
				'numberposts' => 1,
				'meta_key'    => self::META_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- разовая команда WP-CLI.
				'meta_value'  => $type . ':' . $path, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- разовая команда WP-CLI.
			)
		);
		return $posts[0] ?? null;
	}

	/**
	 * «Настройки → Чтение»: главная — демо-страница «Главная», страница записей — «Блог» (шаг 5.1).
	 * Меняется, только если главная ещё не назначена (показывает последние записи) или назначена
	 * демо-страница: свой выбор владельца сайта не трогаем.
	 *
	 * @return string Что сделано (для журнала команды).
	 */
	public static function import_reading(): string {
		$front = self::find_demo_post( 'page', 'glavnaya' );
		$blog  = self::find_demo_post( 'page', 'blog' );
		if ( ! $front || ! $blog ) {
			return 'страниц «Главная» и «Блог» нет — не изменено';
		}
		$current = (int) get_option( 'page_on_front' );
		$own     = 'page' === get_option( 'show_on_front' ) && $current && ! get_post_meta( $current, self::META_ID, true );
		if ( $own ) {
			return 'главная страница назначена владельцем сайта — не изменено';
		}
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front->ID );
		update_option( 'page_for_posts', $blog->ID );
		return 'главная — «Главная», страница записей — «Блог»';
	}

	/**
	 * Возвращает «Чтение» к последним записям, если там назначены демо-страницы.
	 */
	public static function remove_reading(): bool {
		$changed = false;
		foreach ( array( 'page_on_front', 'page_for_posts' ) as $option ) {
			$id = (int) get_option( $option );
			if ( $id && get_post_meta( $id, self::META_ID, true ) ) {
				update_option( $option, 0 );
				$changed = true;
			}
		}
		if ( $changed && ! (int) get_option( 'page_on_front' ) ) {
			update_option( 'show_on_front', 'posts' );
		}
		return $changed;
	}

	/**
	 * Демо-запись, которую не меняли вручную (отпечаток совпадает). Не демо-запись — false.
	 *
	 * @param \WP_Post $post Запись.
	 */
	public static function is_pristine( \WP_Post $post ): bool {
		$hash = (string) get_post_meta( $post->ID, self::META_HASH, true );
		return '' !== $hash && self::post_hash( $post ) === $hash;
	}

	/**
	 * Новый отпечаток демо-записи после правки темой, а не человеком (адреса картинок после
	 * перевода в WebP, Trust\Images): демо-импорт продолжит обновлять запись.
	 *
	 * @param int $id Запись.
	 */
	public static function rehash( int $id ): void {
		$post = get_post( $id );
		if ( $post ) {
			update_post_meta( $id, self::META_HASH, self::post_hash( $post ) );
		}
	}

	/**
	 * Отпечаток записи: заголовок и текст.
	 *
	 * @param \WP_Post $post Запись.
	 */
	private static function post_hash( \WP_Post $post ): string {
		$source = $post->post_title . "\n" . $post->post_content;
		$fields = self::theme_meta( (array) get_post_meta( $post->ID ) );

		// У страниц нет анонса и полей темы — их отпечаток не меняется.
		if ( '' !== $post->post_excerpt ) {
			$source .= "\n" . $post->post_excerpt;
		}
		if ( $fields ) {
			$source .= "\n" . wp_json_encode( $fields );
		}
		return md5( $source );
	}

	/**
	 * Метаполя полей темы (trust_…) — для отпечатков записей и терминов. Пустые значения
	 * («», «0» у флажков, пустой список) не учитываются: Secure Custom Fields записывает их
	 * во все поля группы, когда запись просто сохраняют в редакторе, — это не ручная правка,
	 * и демо-импорт должен продолжать обновлять такую запись.
	 *
	 * @param array $meta Все метаполя.
	 */
	private static function theme_meta( array $meta ): array {
		$fields = array_filter(
			$meta,
			static function ( $values, $key ): bool {
				// Счётчики просмотров и лайков меняют посетители — это не ручная правка.
				if ( ! str_starts_with( (string) $key, 'trust_' ) || in_array( $key, array( Blog::VIEWS, Blog::LIKES ), true ) ) {
					return false;
				}
				foreach ( (array) $values as $value ) {
					if ( ! in_array( $value, array( '', '0', 'a:0:{}' ), true ) ) {
						return true;
					}
				}
				return false;
			},
			ARRAY_FILTER_USE_BOTH
		);
		ksort( $fields );
		return $fields;
	}

	/**
	 * Содержимое страницы из блоков темы.
	 *
	 * @param array $blocks Список array( 'имя блока', array( значения полей ), 'вложенные блоки' ):
	 *                      третий элемент — разметка блоков ядра внутри блока (например, «Блок с текстом»);
	 *                      строка вместо массива — готовая разметка блоков ядра (текст документов).
	 */
	private static function blocks_content( array $blocks ): string {
		$parts = array();
		foreach ( $blocks as $block ) {
			if ( is_string( $block ) ) {
				$parts[] = self::resolve_links( $block );
				continue;
			}
			$parts[] = \Trust\Blocks::serialize( $block[0], self::resolve_links( $block[1] ), self::resolve_links( $block[2] ?? '' ) );
		}
		return implode( "\n\n", $parts );
	}

	/**
	 * Заменяет {page:адрес} ссылкой на страницу, {page_id:адрес} — её ID, {post:тип:ключ} — ID
	 * демо-записи, {term_id:таксономия:ключ} — ID демо-термина, {image:файл|alt} — ID картинки
	 * из demo/images/ (загружается в медиатеку) (рекурсивно в массивах;
	 * {page:…} — и внутри текста; внутри текста {image_id:файл|alt} и {image_url:файл|alt} —
	 * ID и адрес картинки для разметки блока «Изображение»).
	 * Поэтому страницы импортируются раньше настроек.
	 *
	 * @param mixed $value Значение из демо-данных.
	 * @return mixed
	 */
	private static function resolve_links( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( self::class, 'resolve_links' ), $value );
		}
		if ( ! is_string( $value ) ) {
			return $value;
		}
		if ( preg_match( '~^\{post:([a-z_]+):([a-z0-9-]+)\}$~', $value, $m ) ) {
			$post = self::find_demo_post( $m[1], $m[2] );
			return $post ? $post->ID : 0;
		}
		if ( preg_match( '~^\{user:([a-z0-9-]+)\}$~', $value, $m ) ) {
			$user = self::find_demo_user( $m[1] );
			return $user ? $user->ID : 0;
		}
		if ( preg_match( '~^\{term_id:([a-z_]+):([a-z0-9-]+)\}$~', $value, $m ) ) {
			$term = self::find_demo_term( $m[1], $m[1] . ':' . $m[2] );
			return $term ? $term->term_id : 0;
		}
		// {image:…} — картинка, {file:…} — другой файл (PDF, TXT, ZIP…): загружаются одинаково;
		// {image:файл|alt|подпись} — с подписью в медиатеке (у файла alt — название в медиатеке).
		if ( preg_match( '~^\{(?:image|file):([a-z0-9-]+\.(?:jpg|png|webp|pdf|txt|zip|docx|xlsx))(?:\|([^}|]*))?(?:\|([^}]*))?\}$~', $value, $m ) ) {
			return self::demo_image( $m[1], $m[2] ?? '', $m[3] ?? '' );
		}
		if ( preg_match( '~^\{page(_id)?:([a-z0-9/-]+)\}$~', $value, $m ) ) {
			$page = get_page_by_path( $m[2] );
			if ( '_id' === $m[1] ) {
				return $page ? $page->ID : 0;
			}
			return $page ? (string) get_permalink( $page ) : '';
		}
		// Картинка внутри разметки блока «Изображение»: {image_id:файл|alt} — ID, {image_url:файл|alt} — адрес (размер large).
		$value = (string) preg_replace_callback(
			'~\{image_(id|url):([a-z0-9-]+\.(?:jpg|png|webp))(?:\|([^}]*))?\}~',
			static function ( array $m ): string {
				$id = self::demo_image( $m[2], $m[3] ?? '' );
				if ( 'id' === $m[1] ) {
					return (string) $id;
				}
				return $id ? (string) wp_get_attachment_image_url( $id, 'large' ) : '';
			},
			$value
		);
		// Ссылки на демо-записи внутри текста: <a href="{post_url:post:robots}">.
		$value = (string) preg_replace_callback(
			'~\{post_url:([a-z_]+):([a-z0-9-]+)\}~',
			static function ( array $m ): string {
				$post = self::find_demo_post( $m[1], $m[2] );
				return $post ? (string) get_permalink( $post ) : '#';
			},
			$value
		);
		// Ссылки внутри текста: <a href="{page:seo/audit}">.
		return (string) preg_replace_callback(
			'~\{page:([a-z0-9/-]+)\}~',
			static function ( array $m ): string {
				$page = get_page_by_path( $m[1] );
				return $page ? (string) get_permalink( $page ) : '#';
			},
			$value
		);
	}

	/**
	 * Назначает демо-страницу «Политика конфиденциальности» в «Настройки → Конфиденциальность»,
	 * если там не выбрана своя опубликованная страница. Прежнее значение запоминается.
	 *
	 * @return string Что сделано.
	 */
	public static function import_privacy_page(): string {
		$page    = get_page_by_path( self::PRIVACY_PAGE_PATH );
		$current = (int) get_option( 'wp_page_for_privacy_policy' );

		if ( ! $page ) {
			return 'нет демо-страницы';
		}
		if ( $current === $page->ID ) {
			return 'уже назначена';
		}
		if ( $current && 'publish' === get_post_status( $current ) ) {
			return 'оставлена ваша страница';
		}

		update_option( self::PRIVACY_RECORD, $current, false );
		update_option( 'wp_page_for_privacy_policy', $page->ID );
		return 'назначена демо-страница';
	}

	/**
	 * Возвращает прежнюю страницу политики конфиденциальности.
	 */
	public static function remove_privacy_page(): void {
		$previous = get_option( self::PRIVACY_RECORD, null );
		if ( null === $previous ) {
			return;
		}
		update_option( 'wp_page_for_privacy_policy', (int) $previous );
		delete_option( self::PRIVACY_RECORD );
	}

	/**
	 * Записывает демо-настройки.
	 *
	 * Поле заполняется, если оно пустое или в нём всё ещё значение прошлого демо-импорта.
	 * Изменённое вручную поле пропускается.
	 *
	 * @param bool|string[] $force Записать, даже если меняли вручную: true — все, иначе — имена полей.
	 * @return array{written: string[], skipped: string[]}
	 */
	public static function import_settings( $force = array() ): array {
		$data   = require TRUST_DIR . '/demo/settings.php';
		$record = (array) get_option( self::SETTINGS_RECORD, array() );
		$result = array(
			'written' => array(),
			'skipped' => array(),
		);

		foreach ( $data as $name => $value ) {
			$current  = self::current( $name );
			$is_empty = self::is_empty( $current );
			$is_demo  = isset( $record[ $name ] ) && self::hash( $current ) === $record[ $name ];

			if ( ! $is_empty && ! $is_demo && ! self::is_forced( $force, $name ) ) {
				$result['skipped'][] = $name;
				continue;
			}

			update_field( Fields::key( Settings::PREFIX, $name ), self::resolve_links( $value ), 'option' );
			$record[ $name ]     = self::hash( self::current( $name ) );
			$result['written'][] = $name;
		}

		update_option( self::SETTINGS_RECORD, $record, false );
		return $result;
	}

	/**
	 * Удаляет демо-настройки, которые не меняли вручную.
	 *
	 * @return array{removed: string[], kept: string[]}
	 */
	public static function remove_settings(): array {
		$record = (array) get_option( self::SETTINGS_RECORD, array() );
		$result = array(
			'removed' => array(),
			'kept'    => array(),
		);

		foreach ( $record as $name => $hash ) {
			if ( self::hash( self::current( $name ) ) === $hash ) {
				delete_field( Fields::key( Settings::PREFIX, $name ), 'option' );
				$result['removed'][] = $name;
			} else {
				$result['kept'][] = $name;
			}
		}

		delete_option( self::SETTINGS_RECORD );
		return $result;
	}

	/**
	 * Текущее значение поля настроек (в том виде, как его отдаёт SCF).
	 *
	 * @param string $name Имя поля.
	 * @return mixed
	 */
	private static function current( string $name ) {
		return get_field( Fields::key( Settings::PREFIX, $name ), 'option' );
	}

	/**
	 * Пустое ли значение (в том числе группа или повторитель только из пустых значений).
	 *
	 * @param mixed $value Значение.
	 */
	private static function is_empty( $value ): bool {
		if ( is_array( $value ) ) {
			foreach ( $value as $item ) {
				if ( ! self::is_empty( $item ) ) {
					return false;
				}
			}
			return true;
		}
		return null === $value || false === $value || '' === $value;
	}

	/**
	 * Отпечаток значения для сравнения «не меняли ли вручную».
	 *
	 * @param mixed $value Значение.
	 */
	private static function hash( $value ): string {
		return md5( (string) wp_json_encode( $value ) );
	}
}
