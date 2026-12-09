<?php
/**
 * Картинки в WebP (решение заказчика): каждая JPG и PNG, загруженная на сайт, сразу пересохраняется
 * в WebP (не больше 2560 px по длинной стороне, с поворотом по EXIF, без служебных данных снимка);
 * все размеры, которые нарезает WordPress, — тоже WebP, на страницы выводятся обработанные файлы.
 *
 * Оригинал по умолчанию хранится рядом (мета _trust_original) — с ним картинку можно пересобрать;
 * удалить все оригиналы можно в «Медиафайлы → Картинки WebP» или командой `wp trust images
 * delete-originals`. Там же — перевод в WebP картинок, загруженных раньше (с заменой адресов в
 * тексте записей). GIF (может быть анимацией) и SVG не меняются, картинка через поле блока
 * «Файл для скачивания» — тоже (Trust\Files). Сервер не умеет WebP — картинки
 * остаются как есть, в админке предупреждение.
 *
 * @package Trust
 */

namespace Trust;

defined( 'ABSPATH' ) || exit;

/**
 * Перевод картинок в WebP и оригиналы.
 */
final class Images {

	/**
	 * Наибольшая сторона картинки, px (как big_image_size_threshold WordPress).
	 */
	public const MAX = 2560;

	/**
	 * Качество WebP (визуально как оригинал, файл легче).
	 */
	public const QUALITY = 82;

	/**
	 * Мета картинки: путь оригинала относительно папки загрузок.
	 */
	public const META_ORIGINAL = '_trust_original';

	/**
	 * Мета картинки: оставлена в своём формате (загружена через поле блока «Файл для скачивания»,
	 * Trust\Files) — кнопка и команда перевода её не трогают.
	 */
	public const META_KEEP = '_trust_keep_format';

	/**
	 * Настройка «Хранить оригиналы новых картинок» ('1' / '0').
	 */
	public const OPTION_KEEP = 'trust_keep_originals';

	/**
	 * Что переводится в WebP.
	 */
	private const CONVERT = array( 'image/jpeg', 'image/png' );

	/**
	 * Оригиналы загрузок этого запроса: путь WebP => путь оригинала (запоминаются, когда появится
	 * запись картинки).
	 *
	 * @var array<string, string>
	 */
	private static array $pending = array();

	/**
	 * Подбирается имя WebP-файла (см. to_webp()).
	 *
	 * @var bool
	 */
	private static bool $naming = false;

	/**
	 * Регистрирует хуки.
	 */
	public static function register(): void {
		add_filter( 'wp_handle_upload', array( self::class, 'convert_upload' ) );
		add_action( 'add_attachment', array( self::class, 'remember_original' ) );
		add_action( 'shutdown', array( self::class, 'drop_unclaimed' ) );
		add_filter( 'image_editor_output_format', array( self::class, 'output_format' ) );
		add_filter( 'wp_image_editors', array( self::class, 'editors' ) );
		add_filter( 'wp_editor_set_quality', array( self::class, 'quality' ), 10, 2 );
		add_filter( 'big_image_size_threshold', static fn() => self::MAX );
		add_filter( 'wp_client_side_media_processing_enabled', array( self::class, 'client_side' ) );
		add_action( 'delete_attachment', array( self::class, 'delete_original' ) );
		add_action( 'admin_menu', array( self::class, 'admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'admin_assets' ) );
		add_action( 'admin_post_trust_images_keep', array( self::class, 'save_keep' ) );
		add_action( 'wp_ajax_trust_images', array( self::class, 'ajax' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	/**
	 * Умеет ли сервер сохранять WebP.
	 */
	public static function supported(): bool {
		return wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
	}

	/**
	 * Переводить ли картинки этого запроса в WebP. Нет — для загрузки через поле «Файл» блока
	 * «Файл для скачивания» (Trust\Files::keep_format()).
	 */
	public static function convert_now(): bool {
		/**
		 * Переводить ли загрузки этого запроса в WebP.
		 *
		 * @param bool $convert Переводить.
		 */
		return (bool) apply_filters( 'trust_images_convert', true );
	}

	/**
	 * Хранить ли оригиналы новых картинок.
	 */
	public static function keep(): bool {
		return '0' !== get_option( self::OPTION_KEEP, '1' );
	}

	/**
	 * Размеры, которые нарезает WordPress, — в WebP (и у картинок, загруженных до перевода).
	 *
	 * @param array $formats Формат исходника => формат размеров.
	 * @return array
	 */
	public static function output_format( $formats ): array {
		$formats = is_array( $formats ) ? $formats : array();
		// Картинка остаётся в своём формате — WordPress не должен пересохранять её сам.
		if ( ! self::$naming && self::supported() && self::convert_now() ) {
			foreach ( self::CONVERT as $mime ) {
				$formats[ $mime ] = 'image/webp';
			}
		}
		return $formats;
	}

	/**
	 * Редактор GD с поправкой для PNG с палитрой (Trust\Image_Editor_GD).
	 *
	 * @param string[] $editors Классы редакторов.
	 * @return string[]
	 */
	public static function editors( $editors ): array {
		return array_map( static fn( $editor ) => 'WP_Image_Editor_GD' === $editor ? Image_Editor_GD::class : $editor, (array) $editors );
	}

	/**
	 * Обработка картинок в браузере (WordPress 7.1, на HTTPS): редактор сам нарезает размеры и
	 * присылает готовые файлы, серверная обработка пропускается. Пока сервер умеет WebP, картинки
	 * обрабатывает он — одинаково для редактора, медиатеки и импорта.
	 *
	 * @param bool $enabled Включена ли.
	 */
	public static function client_side( $enabled ): bool {
		return $enabled && ! self::supported();
	}

	/**
	 * Качество WebP.
	 *
	 * @param int    $quality Качество.
	 * @param string $mime    Формат.
	 */
	public static function quality( $quality, $mime = '' ): int {
		return 'image/webp' === $mime ? self::QUALITY : (int) $quality;
	}

	/**
	 * Загрузка в медиатеку: JPG и PNG — сразу в WebP (wp_handle_upload; и для демо-контента).
	 *
	 * @param array $upload Загруженный файл: file, url, type.
	 * @return array
	 */
	public static function convert_upload( $upload ): array {
		$upload = (array) $upload;
		if ( ! empty( $upload['error'] ) || ! in_array( $upload['type'] ?? '', self::CONVERT, true ) || ! self::supported() ) {
			return $upload;
		}
		if ( ! self::convert_now() ) {
			return $upload;
		}
		$saved = self::to_webp( (string) $upload['file'] );
		if ( is_wp_error( $saved ) ) {
			return $upload;
		}
		self::$pending[ wp_normalize_path( $saved['path'] ) ] = (string) $upload['file'];
		return array_merge(
			$upload,
			array(
				'file' => $saved['path'],
				'url'  => trailingslashit( dirname( (string) $upload['url'] ) ) . $saved['file'],
				'type' => 'image/webp',
			)
		);
	}

	/**
	 * Новая запись картинки: запомнить оригинал (или удалить его, если оригиналы не хранятся).
	 *
	 * @param int $id Запись картинки.
	 */
	public static function remember_original( $id ): void {
		$file = wp_normalize_path( (string) get_attached_file( (int) $id, true ) );
		if ( ! isset( self::$pending[ $file ] ) ) {
			// JPG или PNG, оставленные в своём формате, — с отметкой: перевод их не трогает.
			if ( in_array( get_post_mime_type( (int) $id ), self::CONVERT, true ) && self::supported() && ! self::convert_now() ) {
				update_post_meta( (int) $id, self::META_KEEP, '1' );
			}
			return;
		}
		$original = self::$pending[ $file ];
		unset( self::$pending[ $file ] );
		if ( self::keep() ) {
			update_post_meta( (int) $id, self::META_ORIGINAL, _wp_relative_upload_path( $original ) );
		} else {
			wp_delete_file( $original );
		}
	}

	/**
	 * Загрузки, для которых запись картинки не появилась: оригинал не нужен.
	 */
	public static function drop_unclaimed(): void {
		foreach ( self::$pending as $original ) {
			wp_delete_file( $original );
		}
		self::$pending = array();
	}

	/**
	 * Картинку удалили — удалить и её оригинал.
	 *
	 * @param int $id Запись картинки.
	 */
	public static function delete_original( $id ): void {
		$path = self::original_path( (int) $id );
		if ( '' !== $path ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Полный путь хранимого оригинала или ''.
	 *
	 * @param int $id Запись картинки.
	 */
	public static function original_path( int $id ): string {
		$relative = (string) get_post_meta( $id, self::META_ORIGINAL, true );
		if ( '' === $relative ) {
			return '';
		}
		$uploads = wp_get_upload_dir();
		return trailingslashit( $uploads['basedir'] ) . ltrim( $relative, '/' );
	}

	/**
	 * Сохраняет копию картинки в WebP рядом с исходником: поворот по EXIF, не больше MAX.
	 *
	 * @param string $source Путь исходника.
	 * @return array|\WP_Error Сохранённый файл (path, file, width, height, mime-type) или ошибка.
	 */
	private static function to_webp( string $source ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$editor = wp_get_image_editor( $source );
		if ( is_wp_error( $editor ) ) {
			return $editor;
		}
		$editor->maybe_exif_rotate();
		$size = $editor->get_size();
		if ( max( (int) $size['width'], (int) $size['height'] ) > self::MAX ) {
			$resized = $editor->resize( self::MAX, self::MAX, false );
			if ( is_wp_error( $resized ) ) {
				return $resized;
			}
		}
		$editor->set_quality( self::QUALITY );
		$dir = dirname( $source );
		// Имя — как у исходника: photo.jpg → photo.webp. Без проверки «photo.jpg станет photo.webp»
		// WordPress: исходник рядом — это оригинал этой же картинки, а не чужой файл.
		self::$naming = true;
		$name         = wp_unique_filename( $dir, pathinfo( $source, PATHINFO_FILENAME ) . '.webp' );
		self::$naming = false;
		$saved        = $editor->save( trailingslashit( $dir ) . $name, 'image/webp' );
		clearstatcache( true, is_wp_error( $saved ) ? '' : $saved['path'] );
		if ( ! is_wp_error( $saved ) && ! filesize( $saved['path'] ) ) {
			wp_delete_file( $saved['path'] );
			return new \WP_Error( 'trust_images_empty', __( 'Не удалось сохранить WebP.', 'trust' ) );
		}
		return $saved;
	}

	/**
	 * Переводит в WebP картинку, загруженную раньше: основной файл и все размеры, адреса в тексте
	 * записей — на новые файлы. Прежние размеры удаляются; исходник остаётся оригиналом (или
	 * удаляется, если оригиналы не хранятся).
	 *
	 * @param int $id Запись картинки.
	 * @return true|\WP_Error
	 */
	public static function convert_attachment( int $id ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		if ( ! in_array( get_post_mime_type( $id ), self::CONVERT, true ) ) {
			return new \WP_Error( 'trust_images_type', __( 'Не JPG и не PNG.', 'trust' ) );
		}
		if ( get_post_meta( $id, self::META_KEEP, true ) ) {
			return new \WP_Error( 'trust_images_keep', __( 'Картинка оставлена в своём формате (файл для скачивания).', 'trust' ) );
		}
		if ( ! self::supported() ) {
			return new \WP_Error( 'trust_images_support', __( 'Сервер не умеет WebP.', 'trust' ) );
		}
		$file = (string) get_attached_file( $id, true );
		$meta = wp_get_attachment_metadata( $id );
		$meta = is_array( $meta ) ? $meta : array();
		if ( ! is_file( $file ) ) {
			return new \WP_Error( 'trust_images_missing', __( 'Нет файла картинки.', 'trust' ) );
		}
		$dir = trailingslashit( dirname( $file ) );
		// Исходник — самый полный файл: оригинал, который WordPress уменьшил до «-scaled»
		// (но не тот, что был до правки картинки в медиатеке, — правка бы потерялась).
		$source = $file;
		if ( ! empty( $meta['original_image'] ) ) {
			$original = $dir . $meta['original_image'];
			if ( is_file( $original ) && str_starts_with( wp_basename( $file ), pathinfo( $original, PATHINFO_FILENAME ) . '-scaled.' ) ) {
				$source = $original;
			}
		}

		// Прежние адреса: основной файл, размеры, оригинал WordPress.
		$dir_url  = trailingslashit( dirname( (string) wp_get_attachment_url( $id ) ) );
		$old      = array( 'full' => $dir_url . wp_basename( $file ) );
		$old_disk = array( $file );
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $size => $data ) {
			if ( ! empty( $data['file'] ) ) {
				$old[ $size ] = $dir_url . $data['file'];
				$old_disk[]   = $dir . $data['file'];
			}
		}
		if ( $source !== $file ) {
			$old['original'] = $dir_url . wp_basename( $source );
		}

		$saved = self::to_webp( $source );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		update_attached_file( $id, $saved['path'] );
		wp_update_post(
			array(
				'ID'             => $id,
				'post_mime_type' => 'image/webp',
			)
		);
		$new_meta = wp_create_image_subsizes( $saved['path'], $id );
		$new_meta = is_array( $new_meta ) ? $new_meta : array();
		wp_update_attachment_metadata( $id, $new_meta );

		// Адреса в тексте записей: размер — на тот же размер в WebP, остальное — на основной файл.
		$full = $dir_url . $saved['file'];
		$map  = array();
		foreach ( $old as $size => $url ) {
			$map[ $url ] = isset( $new_meta['sizes'][ $size ]['file'] ) ? $dir_url . $new_meta['sizes'][ $size ]['file'] : $full;
		}
		self::replace_urls( $map );

		// Прежние производные файлы больше не нужны; исходник — оригинал.
		foreach ( array_unique( $old_disk ) as $path ) {
			if ( $path !== $source && is_file( $path ) ) {
				wp_delete_file( $path );
			}
		}
		if ( self::keep() ) {
			update_post_meta( $id, self::META_ORIGINAL, _wp_relative_upload_path( $source ) );
		} else {
			wp_delete_file( $source );
		}
		return true;
	}

	/**
	 * Заменяет адреса картинок в тексте записей. Адреса сравниваются без домена и протокола
	 * (/wp-content/uploads/…): так находятся и http://, и https://, и относительные ссылки,
	 * а также адреса с экранированными «\/» (JSON в разметке блоков). Демо-записи, которые не
	 * меняли вручную, так и остаются не изменёнными (демо-импорт продолжит их обновлять).
	 *
	 * @param array<string, string> $map Прежний адрес => новый.
	 */
	private static function replace_urls( array $map ): void {
		global $wpdb;
		$paths = array();
		$names = array();
		foreach ( $map as $from => $to ) {
			$from = (string) wp_parse_url( $from, PHP_URL_PATH );
			$to   = (string) wp_parse_url( $to, PHP_URL_PATH );
			if ( '' === $from || $from === $to ) {
				continue;
			}
			$paths[ $from ] = $to;
			$names[]        = '%' . $wpdb->esc_like( wp_basename( $from ) ) . '%';

			$paths[ str_replace( '/', '\\/', $from ) ] = str_replace( '/', '\\/', $to );
		}
		if ( ! $names ) {
			return;
		}
		$where = implode( ' OR ', array_fill( 0, count( $names ), 'post_content LIKE %s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- поиск записей с адресами картинки; в $where только заполнители.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE {$where}", $names ) );
		foreach ( $ids as $id ) {
			$post = get_post( (int) $id );
			if ( ! $post ) {
				continue;
			}
			// strtr — без повторной замены уже заменённого, длинные адреса раньше коротких.
			$content = strtr( $post->post_content, $paths );
			if ( $content === $post->post_content ) {
				continue;
			}
			$pristine = Demo\Importer::is_pristine( $post );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- без ревизий и хуков сохранения: меняются только адреса картинок.
			$wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $post->ID ) );
			clean_post_cache( $post->ID );
			if ( $pristine ) {
				Demo\Importer::rehash( $post->ID );
			}
		}
	}

	/**
	 * Удаляет хранимый оригинал картинки.
	 *
	 * @param int $id Запись картинки.
	 */
	public static function drop_original( int $id ): void {
		self::delete_original( $id );
		delete_post_meta( $id, self::META_ORIGINAL );
	}

	/**
	 * Картинки JPG и PNG, ещё не переведённые в WebP.
	 *
	 * @param int $limit Сколько (-1 — все).
	 * @return int[]
	 */
	public static function pending_ids( int $limit = -1 ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'any',
					'post_mime_type' => self::CONVERT,
					'fields'         => 'ids',
					'posts_per_page' => $limit,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- служебная выборка в админке.
						array(
							'key'     => self::META_KEEP,
							'compare' => 'NOT EXISTS',
						),
					),
				)
			)
		);
	}

	/**
	 * Картинки с хранимыми оригиналами.
	 *
	 * @param int $limit Сколько (-1 — все).
	 * @return int[]
	 */
	public static function original_ids( int $limit = -1 ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'any',
					'fields'         => 'ids',
					'posts_per_page' => $limit,
					'meta_key'       => self::META_ORIGINAL, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- служебная выборка в админке.
				)
			)
		);
	}

	/**
	 * Сводка: картинок в WebP, ещё не в WebP, оригиналов и сколько они занимают (байт).
	 *
	 * @return array{webp: int, pending: int, originals: int, bytes: int}
	 */
	public static function stats(): array {
		$counts = wp_count_attachments();
		$bytes  = 0;
		$ids    = self::original_ids();
		foreach ( $ids as $id ) {
			$path   = self::original_path( $id );
			$bytes += '' !== $path && is_file( $path ) ? (int) filesize( $path ) : 0;
		}
		return array(
			'webp'      => (int) ( $counts->{'image/webp'} ?? 0 ),
			'pending'   => count( self::pending_ids() ),
			'originals' => count( $ids ),
			'bytes'     => $bytes,
		);
	}

	/**
	 * Размер файлов для людей: «12,3 МБ».
	 *
	 * @param int $bytes Байт.
	 */
	public static function size( int $bytes ): string {
		return $bytes ? (string) size_format( $bytes, 1 ) : '0';
	}

	// ===================== Админка: «Медиафайлы → Картинки WebP» =====================

	/**
	 * Пункт меню.
	 */
	public static function admin_menu(): void {
		add_media_page( __( 'Картинки WebP', 'trust' ), __( 'Картинки WebP', 'trust' ), 'manage_options', 'trust-images', array( self::class, 'page' ) );
	}

	/**
	 * Скрипт кнопок страницы (assets/js/admin-images.js).
	 *
	 * @param string $hook Страница админки.
	 */
	public static function admin_assets( string $hook ): void {
		if ( 'media_page_trust-images' !== $hook ) {
			return;
		}
		wp_enqueue_script( 'trust-admin-images', Assets::url( 'assets/js/admin-images.js' ), array(), Assets::version( 'assets/js/admin-images.js' ), true );
		wp_add_inline_script(
			'trust-admin-images',
			'window.trustImages = ' . wp_json_encode(
				array(
					/* translators: 1: сколько готово, 2: сколько осталось. */
					'progress' => __( 'Готово: %1$d, осталось: %2$d', 'trust' ),
					'failed'   => __( ', не удалось: ', 'trust' ),
					'network'  => __( 'Ошибка связи с сервером — обновите страницу и повторите.', 'trust' ),
					'error'    => __( 'Ошибка.', 'trust' ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Предупреждение: сервер не умеет WebP.
	 */
	public static function notice(): void {
		$screen = get_current_screen();
		if ( ! current_user_can( 'manage_options' ) || ! $screen || ! in_array( $screen->id, array( 'upload', 'media', 'media_page_trust-images' ), true ) || self::supported() ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'Сервер не умеет сохранять WebP (нужна библиотека GD или Imagick с поддержкой WebP): картинки загружаются как есть.', 'trust' ) . '</p></div>';
	}

	/**
	 * Страница: сводка, «Перевести в WebP», «Удалить оригиналы», «Хранить оригиналы».
	 */
	public static function page(): void {
		$stats = self::stats();
		$nonce = wp_create_nonce( 'trust_images' );
		?>
		<div class="wrap trust-images">
			<h1><?php esc_html_e( 'Картинки WebP', 'trust' ); ?></h1>
			<p><?php esc_html_e( 'Каждая JPG и PNG, загруженная на сайт, сразу пересохраняется в WebP: не больше 2560 px по длинной стороне, качество 82. На страницах выводятся обработанные файлы. GIF и SVG не меняются; картинка, загруженная через поле блока «Файл для скачивания», остаётся как есть.', 'trust' ); ?></p>
			<?php if ( ! self::supported() ) : ?>
				<p><strong><?php esc_html_e( 'Сервер не умеет сохранять WebP — картинки загружаются как есть.', 'trust' ); ?></strong></p>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Картинки, загруженные раньше', 'trust' ); ?></h2>
			<p>
				<?php
				/* translators: 1: число картинок в WebP, 2: число картинок JPG и PNG. */
				echo esc_html( sprintf( __( 'В WebP: %1$d. Ещё в JPG и PNG: %2$d.', 'trust' ), $stats['webp'], $stats['pending'] ) );
				?>
			</p>
			<p class="description"><?php esc_html_e( 'Перевод создаёт WebP-версии всех размеров и меняет адреса картинок в тексте записей. Исходные файлы остаются оригиналами (если оригиналы хранятся).', 'trust' ); ?></p>
			<p>
				<button type="button" class="button button-primary" data-trust-images="convert" data-nonce="<?php echo esc_attr( $nonce ); ?>"<?php disabled( ! $stats['pending'] || ! self::supported() ); ?>><?php esc_html_e( 'Перевести в WebP', 'trust' ); ?></button>
				<span class="trust-images__status" aria-live="polite"></span>
			</p>

			<h2><?php esc_html_e( 'Оригиналы', 'trust' ); ?></h2>
			<p>
				<?php
				if ( $stats['originals'] ) {
					/* translators: 1: число оригиналов, 2: размер на диске. */
					echo esc_html( sprintf( __( 'Хранится оригиналов: %1$d, занимают %2$s.', 'trust' ), $stats['originals'], self::size( $stats['bytes'] ) ) );
				} else {
					esc_html_e( 'Оригиналов нет.', 'trust' );
				}
				?>
			</p>
			<p class="description"><?php esc_html_e( 'Оригиналы на сайте не выводятся: они нужны, только если картинки придётся пересобрать (другое качество или размеры). Удаление освобождает место на диске, вернуть оригиналы будет нельзя.', 'trust' ); ?></p>
			<p>
				<button type="button" class="button" data-trust-images="delete" data-nonce="<?php echo esc_attr( $nonce ); ?>" data-confirm="<?php esc_attr_e( 'Удалить все оригиналы картинок? Вернуть их будет нельзя.', 'trust' ); ?>"<?php disabled( ! $stats['originals'] ); ?>><?php esc_html_e( 'Удалить оригиналы', 'trust' ); ?></button>
				<span class="trust-images__status" aria-live="polite"></span>
			</p>

			<h2><?php esc_html_e( 'Новые картинки', 'trust' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="trust_images_keep">
				<?php wp_nonce_field( 'trust_images_keep' ); ?>
				<p>
					<label>
						<input type="checkbox" name="keep" value="1"<?php checked( self::keep() ); ?>>
						<?php esc_html_e( 'Хранить оригиналы новых картинок', 'trust' ); ?>
					</label>
				</p>
				<p class="description"><?php esc_html_e( 'Если выключить, после перевода в WebP исходный файл сразу удаляется.', 'trust' ); ?></p>
				<?php submit_button( __( 'Сохранить', 'trust' ), 'secondary', 'submit' ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Порция работы для кнопок страницы: переводить картинки около 10 секунд (не упираясь в
	 * ограничение времени запроса) или удалить до 50 оригиналов. Картинки, которые не удалось
	 * перевести, в следующих порциях пропускаются (час).
	 */
	public static function ajax(): void {
		check_ajax_referer( 'trust_images' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Недостаточно прав.', 'trust' ), 403 );
		}
		$op     = sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );
		$done   = 0;
		$errors = 0;
		if ( 'convert' === $op ) {
			$failed = get_transient( 'trust_images_failed' );
			$failed = is_array( $failed ) ? array_map( 'intval', $failed ) : array();
			$start  = microtime( true );
			foreach ( array_diff( self::pending_ids( 20 + count( $failed ) ), $failed ) as $id ) {
				if ( true === self::convert_attachment( $id ) ) {
					++$done;
				} else {
					++$errors;
					$failed[] = $id;
				}
				if ( microtime( true ) - $start > 10 ) {
					break;
				}
			}
			set_transient( 'trust_images_failed', $failed, HOUR_IN_SECONDS );
			$left = count( array_diff( self::pending_ids(), $failed ) );
		} elseif ( 'delete' === $op ) {
			foreach ( self::original_ids( 50 ) as $id ) {
				self::drop_original( $id );
				++$done;
			}
			$left = count( self::original_ids() );
		} else {
			wp_send_json_error( __( 'Неизвестное действие.', 'trust' ), 400 );
		}
		wp_send_json_success(
			array(
				'done'   => $done,
				'errors' => $errors,
				'left'   => $left,
			)
		);
	}

	/**
	 * Настройка «Хранить оригиналы новых картинок».
	 */
	public static function save_keep(): void {
		check_admin_referer( 'trust_images_keep' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Недостаточно прав.', 'trust' ) );
		}
		update_option( self::OPTION_KEEP, empty( $_POST['keep'] ) ? '0' : '1', false );
		wp_safe_redirect( admin_url( 'upload.php?page=trust-images' ) );
		exit;
	}
}
