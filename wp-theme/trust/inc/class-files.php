<?php
/**
 * Файлы для скачивания (блок «Файл для скачивания», blocks/file): что скачивается, значок типа,
 * счётчик скачиваний.
 *
 * - Скачивается файл из медиатеки как есть. Картинка, загруженная через поле блока, не переводится
 *   в WebP (решение заказчика); картинка, переведённая раньше, скачивается оригиналом, пока он
 *   хранится (Trust\Images).
 * - Счётчик: при нажатии на ссылку скрипт блока отправляет POST trust/v1/files/{id}/download
 *   (боты и повтор с того же адреса в течение суток не считаются). Число — колонка «Скачиваний» в
 *   медиатеке (сортируется) и строка в окне файла.
 * - RAR: WordPress разрешает расширение, но сверяет тип файла с application/rar, а сервер узнаёт
 *   архив как application/x-rar или application/vnd.rar — такие файлы тоже принимаются. 7z
 *   WordPress принимает сам.
 *
 * @package Trust
 */

namespace Trust;

use Trust\Forms\Protection;

defined( 'ABSPATH' ) || exit;

/**
 * Файлы для скачивания.
 */
final class Files {

	/**
	 * Метаполе картинки (файла): число скачиваний.
	 */
	public const META = 'trust_downloads';

	/**
	 * Поле «Файл» блока: загрузка через него не переводит картинку в WebP.
	 */
	public const FIELD = 'field_trust_block_file_file';

	/**
	 * Группы расширений — цвет значка (assets: blocks/file/style.css, .b-file--{группа}).
	 */
	private const GROUPS = array(
		'pdf'   => array( 'pdf' ),
		'doc'   => array( 'doc', 'docx', 'docm', 'dot', 'dotx', 'odt', 'rtf', 'pages' ),
		'xls'   => array( 'xls', 'xlsx', 'xlsm', 'xlsb', 'ods', 'csv', 'numbers' ),
		'ppt'   => array( 'ppt', 'pptx', 'pptm', 'pps', 'ppsx', 'odp', 'key' ),
		'zip'   => array( 'zip', 'rar', '7z', 'gz', 'tgz', 'tar', 'bz2' ),
		'img'   => array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg', 'heic', 'heif', 'tif', 'tiff', 'bmp', 'ico' ),
		'media' => array( 'mp3', 'wav', 'ogg', 'oga', 'm4a', 'flac', 'mp4', 'm4v', 'mov', 'webm', 'avi', 'wmv', 'ogv', '3gp' ),
	);

	/**
	 * Как сервер называет тип RAR-архива.
	 */
	private const RAR_TYPES = array( 'application/rar', 'application/x-rar', 'application/vnd.rar', 'application/x-rar-compressed' );

	/**
	 * Регистрирует хуки.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_filter( 'wp_check_filetype_and_ext', array( self::class, 'check_rar' ), 10, 3 );
		add_filter( 'trust_images_convert', array( self::class, 'keep_format' ) );
		add_filter( 'manage_media_columns', array( self::class, 'columns' ) );
		add_action( 'manage_media_custom_column', array( self::class, 'column' ), 10, 2 );
		add_filter( 'manage_upload_sortable_columns', array( self::class, 'sortable' ) );
		add_filter( 'posts_clauses', array( self::class, 'sort' ), 10, 2 );
		add_filter( 'attachment_fields_to_edit', array( self::class, 'field' ), 10, 2 );
	}

	/**
	 * Файл для ссылки: адрес, имя при сохранении, расширение, группа, размер, название.
	 *
	 * @param int $id Запись файла в медиатеке.
	 * @return array{id: int, url: string, name: string, ext: string, group: string, bytes: int, title: string}|null
	 */
	public static function data( int $id ): ?array {
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return null;
		}
		$path = (string) get_attached_file( $id );
		$url  = (string) wp_get_attachment_url( $id );
		// Картинка, переведённая в WebP, — оригиналом, пока он хранится.
		$original = Images::original_path( $id );
		if ( '' !== $original && is_file( $original ) ) {
			$path = $original;
			$url  = trailingslashit( wp_get_upload_dir()['baseurl'] ) . ltrim( (string) get_post_meta( $id, Images::META_ORIGINAL, true ), '/' );
		}
		if ( '' === $url || ! is_file( $path ) ) {
			return null;
		}
		$name = wp_basename( $path );
		$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		return array(
			'id'    => $id,
			'url'   => $url,
			'name'  => $name,
			'ext'   => $ext,
			'group' => self::group( $ext ),
			'bytes' => (int) filesize( $path ),
			'title' => trim( (string) get_the_title( $post ) ),
		);
	}

	/**
	 * Группа расширения (цвет значка): pdf, doc, xls, ppt, zip, img, media или other.
	 *
	 * @param string $ext Расширение.
	 */
	public static function group( string $ext ): string {
		foreach ( self::GROUPS as $group => $list ) {
			if ( in_array( strtolower( $ext ), $list, true ) ) {
				return $group;
			}
		}
		return 'other';
	}

	/**
	 * Значок файла: лист с загнутым углом и плашкой с расширением (цвет — currentColor).
	 *
	 * @param string $ext Расширение.
	 */
	public static function icon( string $ext ): string {
		$label = mb_strtoupper( mb_substr( $ext, 0, 5 ) );
		$size  = array( 8.2, 8.2, 8.2, 8.2, 7.4, 6.2 )[ min( 5, mb_strlen( $label ) ) ];
		return '<svg class="b-file__icon" width="28" height="34" viewBox="0 0 28 34" aria-hidden="true" focusable="false">'
			. '<path d="M5.5 1.25h12.25l7 7V30.5a2.25 2.25 0 0 1-2.25 2.25h-17a2.25 2.25 0 0 1-2.25-2.25V3.5a2.25 2.25 0 0 1 2.25-2.25z" fill="#fff" stroke="currentColor" stroke-width="1.5"/>'
			. '<path d="M17.75 1.25v5a2 2 0 0 0 2 2h5" fill="none" stroke="currentColor" stroke-width="1.5"/>'
			. '<rect y="14.5" width="28" height="11" rx="2.5" fill="currentColor"/>'
			. '<text x="14" y="22.6" text-anchor="middle" font-size="' . esc_attr( (string) $size ) . '">' . esc_html( $label ) . '</text>'
			. '</svg>';
	}

	/**
	 * Адрес счётчика скачиваний файла.
	 *
	 * @param int $id Файл.
	 */
	public static function count_url( int $id ): string {
		return rest_url( 'trust/v1/files/' . $id . '/download' );
	}

	/**
	 * Число скачиваний.
	 *
	 * @param int $id Файл.
	 */
	public static function downloads( int $id ): int {
		return (int) get_post_meta( $id, self::META, true );
	}

	// ===================== Счётчик =====================

	/**
	 * Адрес счётчика: POST trust/v1/files/{id}/download.
	 */
	public static function routes(): void {
		register_rest_route(
			'trust/v1',
			'/files/(?P<id>\d+)/download',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'rest_download' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id' => array(
						'type'     => 'integer',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * +1 скачивание: файл из медиатеки, не бот, не повтор с того же адреса за сутки.
	 *
	 * @param \WP_REST_Request $request Запрос.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function rest_download( \WP_REST_Request $request ) {
		$id   = (int) $request['id'];
		$post = get_post( $id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return new \WP_Error( 'trust_not_found', __( 'Файл не найден.', 'trust' ), array( 'status' => 404 ) );
		}
		$counted = false;
		if ( ! Post_Stats::is_bot( (string) $request->get_header( 'user_agent' ) ) ) {
			$key = 'trust_download_' . md5( Protection::client_ip() . '|' . $id );
			if ( ! get_transient( $key ) ) {
				set_transient( $key, 1, DAY_IN_SECONDS );
				update_post_meta( $id, self::META, self::downloads( $id ) + 1 );
				$counted = true;
			}
		}
		$response = new \WP_REST_Response( array( 'counted' => $counted ) );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	// ===================== Загрузка =====================

	/**
	 * RAR: тип, которым сервер называет архив, тоже подходит.
	 *
	 * @param array  $data     Расширение, тип и правильное имя.
	 * @param string $file     Путь к файлу.
	 * @param string $filename Имя файла.
	 * @return array
	 */
	public static function check_rar( $data, $file, $filename ): array {
		$data = (array) $data;
		if ( ! empty( $data['ext'] ) || 'rar' !== strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) ) || ! is_file( (string) $file ) ) {
			return $data;
		}
		$real = function_exists( 'finfo_open' ) ? (string) ( new \finfo( FILEINFO_MIME_TYPE ) )->file( (string) $file ) : '';
		if ( in_array( $real, self::RAR_TYPES, true ) && isset( get_allowed_mime_types()['rar'] ) ) {
			$data['ext']  = 'rar';
			$data['type'] = get_allowed_mime_types()['rar'];
		}
		return $data;
	}

	/**
	 * Картинка, загруженная через поле «Файл» блока, остаётся в своём формате (не WebP).
	 *
	 * @param bool $convert Переводить ли в WebP.
	 */
	public static function keep_format( $convert ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- только сравнение: загрузку проверяет WordPress, поле передаёт SCF.
		$field = isset( $_POST['_acfuploader'] ) ? sanitize_text_field( wp_unslash( $_POST['_acfuploader'] ) ) : '';
		return $convert && self::FIELD !== $field;
	}

	// ===================== Медиатека =====================

	/**
	 * Колонка «Скачиваний» в списке медиатеки.
	 *
	 * @param array $columns Колонки.
	 * @return array
	 */
	public static function columns( $columns ): array {
		$columns                = (array) $columns;
		$columns['trust_files'] = __( 'Скачиваний', 'trust' );
		return $columns;
	}

	/**
	 * Значение колонки.
	 *
	 * @param string $column Колонка.
	 * @param int    $id     Файл.
	 */
	public static function column( $column, $id ): void {
		if ( 'trust_files' === $column ) {
			$count = self::downloads( (int) $id );
			echo $count ? esc_html( number_format_i18n( $count ) ) : '<span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'нет', 'trust' ) . '</span>';
		}
	}

	/**
	 * Колонка сортируется.
	 *
	 * @param array $columns Сортируемые колонки.
	 * @return array
	 */
	public static function sortable( $columns ): array {
		$columns                = (array) $columns;
		$columns['trust_files'] = array( 'trust_files', true );
		return $columns;
	}

	/**
	 * Сортировка медиатеки по числу скачиваний: файлы без скачиваний — с нулём. Своё соединение с
	 * метаполем: сортировка WordPress по метаполю с условием «нет поля» берёт значение любого
	 * другого метаполя файла (путь «2026/12/…» читается как 2026).
	 *
	 * @param array     $clauses Части запроса.
	 * @param \WP_Query $query   Запрос.
	 * @return array
	 */
	public static function sort( $clauses, $query ): array {
		global $wpdb;
		$clauses = (array) $clauses;
		if ( ! is_admin() || ! $query instanceof \WP_Query || ! $query->is_main_query() || 'trust_files' !== $query->get( 'orderby' ) ) {
			return $clauses;
		}
		$order              = 'ASC' === strtoupper( (string) $query->get( 'order' ) ) ? 'ASC' : 'DESC';
		$clauses['join']   .= $wpdb->prepare( " LEFT JOIN {$wpdb->postmeta} AS trust_files ON ( {$wpdb->posts}.ID = trust_files.post_id AND trust_files.meta_key = %s )", self::META );
		$clauses['orderby'] = "CAST( COALESCE( trust_files.meta_value, '0' ) AS SIGNED ) {$order}, {$wpdb->posts}.post_date DESC";
		return $clauses;
	}

	/**
	 * Строка «Скачиваний» в окне файла (медиатека плиткой, редактор).
	 *
	 * @param array    $fields Поля.
	 * @param \WP_Post $post   Файл.
	 * @return array
	 */
	public static function field( $fields, $post ): array {
		$fields                = (array) $fields;
		$fields['trust_files'] = array(
			'label' => __( 'Скачиваний', 'trust' ),
			'input' => 'html',
			'html'  => '<span class="trust-files-count">' . esc_html( number_format_i18n( self::downloads( (int) $post->ID ) ) ) . '</span>',
			'helps' => __( 'Нажатия на ссылку блока «Файл для скачивания» (с одного адреса — раз в сутки).', 'trust' ),
		);
		return $fields;
	}
}
