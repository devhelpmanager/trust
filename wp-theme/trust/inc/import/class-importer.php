<?php
/**
 * Импорт готового материала (статья, страница услуги, ответ на вопрос) из пакета.
 *
 * Проверка (check()) — разбор без изменений на сайте (экран проверки): тип, H1, адрес, данные,
 * блоки, файлы, ошибки и предупреждения. Создание (run()) — то же, затем: файлы — в медиатеку,
 * текст — блоками редактора, запись — с выбранными в админке рубрикой, тегами, родительской
 * услугой, автором (у ответа — кто отвечает, тема, статьи по теме) и публикацией (сейчас,
 * отложенная, черновик). Всё или ничего: при любой ошибке ничего не создаётся (загруженные файлы
 * удаляются). Текст материала не меняется — разметка только превращается в блоки.
 *
 * @package Trust
 */

namespace Trust\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Импорт материала.
 */
final class Importer {

	/**
	 * Типы материалов: ключ в файле => название.
	 */
	public const TYPES = array(
		'article' => 'Статья блога',
		'service' => 'Страница услуги',
		'answer'  => 'Ответ на вопрос',
	);

	/**
	 * Ключи шапки по типам (общие — у всех).
	 */
	public const META = array(
		'common'  => array( 'type', 'title', 'description', 'og_image' ),
		'article' => array( 'excerpt', 'cover', 'cover_alt' ),
		'service' => array(),
		'answer'  => array( 'asker', 'asked_at' ),
	);

	/**
	 * Шаблон страницы услуги.
	 */
	public const SERVICE_TEMPLATE = 'templates/service.php';

	/**
	 * Проверка без изменений на сайте.
	 *
	 * @param Package $package Пакет.
	 * @return array{type: string, h1: string, slug: string, meta: array<string, string>, question: string, blocks: string[], files: array<string, string>, errors: array, warnings: array}
	 */
	public static function check( Package $package ): array {
		return self::build( $package, new Media( $package, true ) )['report'];
	}

	/**
	 * Разбор и сборка материала.
	 *
	 * @param Package $package Пакет.
	 * @param Media   $media   Картинки и файлы (проверка или загрузка).
	 * @return array{report: array, content: string, meta: array, nodes: array}
	 */
	private static function build( Package $package, Media $media ): array {
		$md     = new Markdown();
		$parsed = $md->parse( $package->text() );
		$meta   = array();
		$errors = array();
		$lines  = array();
		foreach ( $parsed['meta'] as $key => $item ) {
			$meta[ $key ]  = $item[0];
			$lines[ $key ] = $item[1];
		}
		$type = $meta['type'] ?? '';
		if ( ! isset( self::TYPES[ $type ] ) ) {
			/* translators: %s: значение. */
			$errors[] = array( $lines['type'] ?? 1, '' === $type ? __( 'в шапке нет «type:» — article, service или answer', 'trust' ) : sprintf( __( 'type: «%s» — нужно article, service или answer', 'trust' ), $type ) );
			$type     = 'article';
		}
		$allowed = array_merge( self::META['common'], self::META[ $type ] );
		foreach ( $meta as $key => $value ) {
			if ( ! in_array( $key, $allowed, true ) ) {
				/* translators: 1: ключ, 2: список. */
				$errors[] = array( $lines[ $key ], sprintf( __( 'в шапке не может быть «%1$s» (для этого типа: %2$s)', 'trust' ), $key, implode( ', ', $allowed ) ) );
			}
		}
		// H1 — первым элементом.
		$nodes = $parsed['nodes'];
		$h1    = '';
		if ( isset( $nodes[0] ) && 'h' === $nodes[0]['type'] && 1 === $nodes[0]['level'] ) {
			$h1 = self::plain( $nodes[0]['text'] );
			array_shift( $nodes );
		} else {
			$errors[] = array( (int) ( $nodes[0]['line'] ?? 1 ), __( 'после шапки первой строкой — заголовок «# …» (H1, название материала)', 'trust' ) );
		}
		// Текст вопроса (ответ на вопрос): «::: question … :::».
		$question = '';
		foreach ( $nodes as $node ) {
			if ( 'block' === $node['type'] && 'question' === $node['name'] ) {
				$question = trim( implode( "\n", $node['inner'] ) );
			}
		}
		$converter = new Converter( $type, $md, $media );
		$content   = $converter->content( $nodes );
		if ( 'service' === $type && ( ! $converter->blocks || 'hero-service' !== $converter->blocks[0] ) ) {
			$errors[] = array( (int) ( $nodes[0]['line'] ?? 1 ), __( 'страница услуги начинается с блока «::: hero-service» (первый экран)', 'trust' ) );
		}
		if ( 'answer' === $type ) {
			if ( '' === $question ) {
				$errors[] = array( 1, __( 'в ответе нет текста вопроса «::: question … :::»', 'trust' ) );
			}
			if ( '' === trim( $meta['asker'] ?? '' ) ) {
				$errors[] = array( $lines['asker'] ?? 1, __( 'в шапке нет «asker:» — имя спросившего', 'trust' ) );
			}
			if ( '' !== trim( $meta['asked_at'] ?? '' ) && ! self::date( $meta['asked_at'] ) ) {
				$errors[] = array( $lines['asked_at'], __( 'asked_at — дата в виде ГГГГ-ММ-ДД', 'trust' ) );
			}
		}
		// Картинки шапки.
		if ( '' !== trim( $meta['cover'] ?? '' ) ) {
			$media->image( $meta['cover'], $meta['cover_alt'] ?? '', $lines['cover'] );
		}
		if ( '' !== trim( $meta['og_image'] ?? '' ) ) {
			$media->image( $meta['og_image'], '', $lines['og_image'] );
		}
		if ( '' === trim( $content ) && ! $errors ) {
			$errors[] = array( 1, __( 'в материале нет текста', 'trust' ) );
		}
		$errors = array_merge( $errors, $md->errors, $converter->errors, $media->errors );
		usort( $errors, static fn( $a, $b ) => $a[0] <=> $b[0] );
		$warnings = $media->warnings;
		usort( $warnings, static fn( $a, $b ) => $a[0] <=> $b[0] );
		return array(
			'report'  => array(
				'type'     => $type,
				'h1'       => $h1,
				'slug'     => '' !== $h1 ? sanitize_title( $h1 ) : '',
				'meta'     => $meta,
				'question' => $question,
				'blocks'   => $converter->blocks,
				'files'    => $media->used,
				'errors'   => array_values( array_unique( $errors, SORT_REGULAR ) ),
				'warnings' => array_values( array_unique( $warnings, SORT_REGULAR ) ),
			),
			'content' => $content,
			'meta'    => $meta,
		);
	}

	/**
	 * Создаёт материал. Настройки (из админки или командной строки):
	 * status — publish | future | draft; date — «ГГГГ-ММ-ДД ЧЧ:ММ» (для future, время сайта);
	 * author — ID пользователя (0 — текущий); category — ID рубрики; tags — ID тегов;
	 * new_tags — новые теги (строки); parent — ID родительской страницы услуги;
	 * expert — ID сотрудника (ответ); topic — ID темы вопроса; related — ID статей по теме.
	 *
	 * @param Package $package Пакет.
	 * @param array   $options Настройки.
	 * @return int|\WP_Error ID записи или ошибка (ничего не создано).
	 */
	public static function run( Package $package, array $options ) {
		$report = self::check( $package );
		if ( $report['errors'] ) {
			return self::errors( $report['errors'] );
		}
		$type      = $report['type'];
		$post_type = Converter::post_type( $type );
		$options   = self::options( $type, $options );
		if ( is_wp_error( $options ) ) {
			return $options;
		}
		// Адрес свободен?
		$busy = self::busy( $report['slug'], $post_type, (int) $options['parent'] );
		if ( $busy ) {
			return new \WP_Error( 'trust_import_slug', $busy );
		}

		$media = new Media( $package, false );
		$built = self::build( $package, $media );
		if ( $built['report']['errors'] ) {
			$media->rollback();
			return self::errors( $built['report']['errors'] );
		}
		$meta = $built['meta'];

		$postarr = array(
			'post_type'    => $post_type,
			'post_title'   => $report['h1'],
			'post_name'    => $report['slug'],
			'post_content' => $built['content'],
			'post_status'  => $options['status'],
			'post_author'  => $options['author'],
			'post_excerpt' => 'article' === $type ? (string) ( $meta['excerpt'] ?? '' ) : '',
			'post_parent'  => $options['parent'],
		);
		if ( 'future' === $options['status'] ) {
			$postarr['post_date']     = $options['date'] . ':00';
			$postarr['post_date_gmt'] = get_gmt_from_date( $postarr['post_date'] );
		}
		if ( 'service' === $type ) {
			$postarr['page_template'] = self::SERVICE_TEMPLATE;
		}
		// Разметку собрала тема (текст экранирован) — без фильтра HTML (иначе при запуске из
		// командной строки он вырезал бы атрибуты блоков).
		$kses = has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		kses_remove_filters();
		$id = wp_insert_post( wp_slash( $postarr ), true );
		if ( $kses ) {
			kses_init_filters();
		}
		if ( is_wp_error( $id ) || ! $id ) {
			$media->rollback();
			return is_wp_error( $id ) ? $id : new \WP_Error( 'trust_import_insert', __( 'Не удалось создать запись.', 'trust' ) );
		}

		self::field( 'trust_seo_title', (string) ( $meta['title'] ?? '' ), $id );
		self::field( 'trust_seo_description', (string) ( $meta['description'] ?? '' ), $id );
		$og = $media->id_of( (string) ( $meta['og_image'] ?? '' ) );
		if ( $og ) {
			self::field( 'trust_og_image', $og, $id );
		}
		if ( 'article' === $type ) {
			$cover = $media->id_of( (string) ( $meta['cover'] ?? '' ) );
			if ( $cover ) {
				set_post_thumbnail( $id, $cover );
			}
			wp_set_post_categories( $id, $options['category'] ? array( $options['category'] ) : array() );
			wp_set_post_terms( $id, array_merge( $options['tags'], $options['new_tags'] ), 'post_tag' );
		}
		if ( 'answer' === $type ) {
			self::field( 'trust_question', $report['question'], $id );
			self::field( 'trust_asker', trim( (string) $meta['asker'] ), $id );
			if ( '' !== trim( $meta['asked_at'] ?? '' ) ) {
				self::field( 'trust_asked_at', self::date( $meta['asked_at'] ), $id );
			}
			if ( $options['expert'] ) {
				self::field( 'trust_expert', $options['expert'], $id );
			}
			if ( $options['related'] ) {
				self::field( 'trust_related_posts', $options['related'], $id );
			}
			if ( $options['topic'] ) {
				wp_set_object_terms( $id, array( $options['topic'] ), 'question_topic' );
			}
			wp_set_post_terms( $id, array_merge( $options['tags'], $options['new_tags'] ), 'post_tag' );
		}
		// Загруженные файлы — прикреплены к материалу.
		foreach ( $media->created as $attachment ) {
			wp_update_post(
				array(
					'ID'          => $attachment,
					'post_parent' => $id,
				)
			);
		}
		update_post_meta( $id, '_trust_imported', $package->name() );
		return (int) $id;
	}

	/**
	 * Проверенные настройки создания.
	 *
	 * @param string $type    Тип материала.
	 * @param array  $options Настройки.
	 * @return array|\WP_Error
	 */
	private static function options( string $type, array $options ) {
		$errors = array();
		$status = (string) ( $options['status'] ?? 'publish' );
		if ( ! in_array( $status, array( 'publish', 'future', 'draft' ), true ) ) {
			$errors[] = __( 'Публикация: сейчас, отложенная или черновик.', 'trust' );
		}
		$date = trim( (string) ( $options['date'] ?? '' ) );
		if ( 'future' === $status ) {
			$time = $date ? date_create_immutable( str_replace( 'T', ' ', $date ), wp_timezone() ) : false;
			if ( ! $time || $time->getTimestamp() <= time() ) {
				$errors[] = __( 'Отложенная публикация: укажите дату и время в будущем.', 'trust' );
			} else {
				$date = $time->format( 'Y-m-d H:i' );
			}
		}
		$author = (int) ( $options['author'] ?? 0 );
		if ( $author && ! get_userdata( $author ) ) {
			$errors[] = __( 'Автор не найден.', 'trust' );
		}
		if ( ! $author ) {
			$author = get_current_user_id();
			if ( ! $author ) {
				$admins = get_users(
					array(
						'role'   => 'administrator',
						'number' => 1,
						'fields' => 'ID',
					)
				);
				$author = (int) ( $admins[0] ?? 0 );
			}
		}
		$category = (int) ( $options['category'] ?? 0 );
		if ( $category && ( 'article' !== $type || ! term_exists( $category, 'category' ) ) ) {
			$errors[] = __( 'Рубрика не найдена (рубрика — только у статьи).', 'trust' );
		}
		$tags = array_values( array_filter( array_map( 'intval', (array) ( $options['tags'] ?? array() ) ) ) );
		foreach ( $tags as $tag ) {
			if ( ! term_exists( $tag, 'post_tag' ) ) {
				$errors[] = __( 'Тег не найден.', 'trust' );
			}
		}
		$new_tags = array_values( array_filter( array_map( 'trim', (array) ( $options['new_tags'] ?? array() ) ), 'strlen' ) );
		if ( ( $tags || $new_tags ) && 'service' === $type ) {
			$errors[] = __( 'У страницы услуги нет тегов.', 'trust' );
		}
		$parent = (int) ( $options['parent'] ?? 0 );
		if ( $parent ) {
			$page = get_post( $parent );
			if ( 'service' !== $type || ! $page || 'page' !== $page->post_type ) {
				$errors[] = __( 'Родительская услуга не найдена (родитель — только у страницы услуги).', 'trust' );
			}
		}
		$expert = (int) ( $options['expert'] ?? 0 );
		if ( $expert && ( 'answer' !== $type || 'team' !== get_post_type( $expert ) ) ) {
			$errors[] = __( 'Отвечающий сотрудник не найден (только у ответа на вопрос).', 'trust' );
		}
		$topic = (int) ( $options['topic'] ?? 0 );
		if ( $topic && ( 'answer' !== $type || ! term_exists( $topic, 'question_topic' ) ) ) {
			$errors[] = __( 'Тема вопроса не найдена (только у ответа на вопрос).', 'trust' );
		}
		$related = array_values( array_filter( array_map( 'intval', (array) ( $options['related'] ?? array() ) ) ) );
		foreach ( $related as $post ) {
			if ( 'post' !== get_post_type( $post ) ) {
				$errors[] = __( 'Статья по теме не найдена.', 'trust' );
			}
		}
		if ( $errors ) {
			return new \WP_Error( 'trust_import_options', implode( ' ', array_unique( $errors ) ) );
		}
		return array(
			'status'   => $status,
			'date'     => $date,
			'author'   => $author,
			'category' => $category,
			'tags'     => $tags,
			'new_tags' => $new_tags,
			'parent'   => $parent,
			'expert'   => $expert,
			'topic'    => $topic,
			'related'  => $related,
		);
	}

	/**
	 * Занят ли адрес: текст причины или ''.
	 *
	 * @param string $slug      Ярлык.
	 * @param string $post_type Тип записи.
	 * @param int    $parent_id Родитель (страницы).
	 */
	public static function busy( string $slug, string $post_type, int $parent_id ): string {
		if ( '' === $slug ) {
			return __( 'Не удалось составить адрес из заголовка H1.', 'trust' );
		}
		$taken = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private', 'trash' ),
				'name'           => $slug,
				'post_parent'    => 'page' === $post_type ? $parent_id : '',
				'posts_per_page' => 1,
			)
		);
		if ( $taken ) {
			$post = $taken[0];
			/* translators: 1: адрес, 2: название, 3: статус. */
			return sprintf( __( 'Адрес «%1$s» уже занят: «%2$s» (%3$s). Измените заголовок H1 или переименуйте существующую запись.', 'trust' ), $slug, $post->post_title, 'trash' === $post->post_status ? __( 'в корзине', 'trust' ) : get_post_status_object( $post->post_status )->label );
		}
		if ( wp_unique_post_slug( $slug, 0, 'publish', $post_type, $parent_id ) !== $slug ) {
			/* translators: %s: адрес. */
			return sprintf( __( 'Адрес «%s» занят (зарезервирован WordPress). Измените заголовок H1.', 'trust' ), $slug );
		}
		return '';
	}

	/**
	 * Ошибки одним WP_Error (текст — «строка N: …»).
	 *
	 * @param array $errors Ошибки.
	 */
	private static function errors( array $errors ): \WP_Error {
		return new \WP_Error( 'trust_import_invalid', implode( "\n", array_map( static fn( $e ) => self::line( $e ), $errors ) ) );
	}

	/**
	 * Ошибка строкой: «строка 12: …».
	 *
	 * @param array $error Ошибка.
	 */
	public static function line( array $error ): string {
		/* translators: 1: номер строки, 2: текст. */
		return $error[0] ? sprintf( __( 'строка %1$d: %2$s', 'trust' ), $error[0], $error[1] ) : $error[1];
	}

	/**
	 * Поле записи (SCF, иначе метаполе).
	 *
	 * @param string $name  Поле.
	 * @param mixed  $value Значение.
	 * @param int    $id    Запись.
	 */
	private static function field( string $name, $value, int $id ): void {
		if ( '' === $value || array() === $value ) {
			return;
		}
		if ( function_exists( 'update_field' ) ) {
			update_field( $name, $value, $id );
		} else {
			update_post_meta( $id, $name, $value );
		}
	}

	/**
	 * Дата «ГГГГ-ММ-ДД» или «ДД.ММ.ГГГГ» → «ГГГГММДД» (или '').
	 *
	 * @param string $text Дата.
	 */
	private static function date( string $text ): string {
		$text = trim( $text );
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $text, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return $m[1] . $m[2] . $m[3];
		}
		if ( preg_match( '/^(\d{2})\.(\d{2})\.(\d{4})$/', $text, $m ) && checkdate( (int) $m[2], (int) $m[1], (int) $m[3] ) ) {
			return $m[3] . $m[2] . $m[1];
		}
		return '';
	}

	/**
	 * Текст без разметки Markdown (H1 — название записи): «\» перед знаком убирается.
	 *
	 * @param string $text Текст.
	 */
	private static function plain( string $text ): string {
		return (string) preg_replace( '/\\\\([\\\\`*_\[\](){}#+\-.!|>~:"])/', '$1', trim( $text ) );
	}
}
