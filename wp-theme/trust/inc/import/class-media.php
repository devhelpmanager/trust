<?php
/**
 * Картинки и файлы материала: из пакета — в медиатеку.
 *
 * При проверке файл только ищется в пакете (и проверяется тип); при создании — загружается
 * (один раз, даже если упомянут несколько раз): JPG и PNG — в WebP, как все загрузки
 * (Trust\Images); SVG — после очистки (Trust\Import\Svg), в своём формате; файл для блока
 * «Файл для скачивания» — как есть. Описание картинки (alt) — из материала, иначе — по имени
 * файла (решение заказчика). Если создать материал не удалось, загруженное удаляется (rollback()).
 *
 * @package Trust
 */

namespace Trust\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Картинки и файлы материала.
 */
final class Media {

	/**
	 * Расширения картинок.
	 */
	public const IMAGES = array( 'jpg', 'jpeg', 'png', 'webp', 'gif', 'svg', 'avif' );

	/**
	 * Пакет.
	 *
	 * @var Package
	 */
	private Package $package;

	/**
	 * Только проверка (ничего не загружается).
	 *
	 * @var bool
	 */
	private bool $dry;

	/**
	 * Загруженные: ключ (имя + вид) => ID.
	 *
	 * @var array<string, int>
	 */
	private array $done = array();

	/**
	 * Созданные записи медиатеки (для отката).
	 *
	 * @var int[]
	 */
	public array $created = array();

	/**
	 * Упомянутые файлы: имя => описание (для экрана проверки).
	 *
	 * @var array<string, string>
	 */
	public array $used = array();

	/**
	 * Ошибки: array( строка, текст ).
	 *
	 * @var array<int, array{0: int, 1: string}>
	 */
	public array $errors = array();

	/**
	 * Предупреждения: array( строка, текст ).
	 *
	 * @var array<int, array{0: int, 1: string}>
	 */
	public array $warnings = array();

	/**
	 * Картинки и файлы пакета.
	 *
	 * @param Package $package Пакет.
	 * @param bool    $dry     Только проверка.
	 */
	public function __construct( Package $package, bool $dry ) {
		$this->package = $package;
		$this->dry     = $dry;
	}

	/**
	 * Описание картинки по имени файла: «skhema-proezda.png» → «skhema proezda».
	 *
	 * @param string $name Имя файла.
	 */
	public static function alt_from_name( string $name ): string {
		return trim( (string) preg_replace( '/[\s_-]+/u', ' ', pathinfo( $name, PATHINFO_FILENAME ) ) );
	}

	/**
	 * ID картинки (или 0 с ошибкой).
	 *
	 * @param string   $name  Имя файла в пакете.
	 * @param string   $alt   Описание ('' — по имени файла).
	 * @param int      $line  Строка материала.
	 * @param string[] $types Разрешённые расширения (пусто — все картинки).
	 */
	public function image( string $name, string $alt, int $line, array $types = array() ): int {
		$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, $types ? $types : self::IMAGES, true ) ) {
			/* translators: 1: имя файла, 2: разрешённые расширения. */
			$this->errors[] = array( $line, sprintf( __( '«%1$s» — не картинка нужного типа (можно: %2$s)', 'trust' ), $name, implode( ', ', $types ? $types : self::IMAGES ) ) );
			return 0;
		}
		if ( '' === trim( $alt ) ) {
			$alt = self::alt_from_name( $name );
			/* translators: 1: имя файла, 2: описание. */
			$this->warnings[] = array( $line, sprintf( __( 'у картинки «%1$s» нет описания — взято из имени файла: «%2$s»', 'trust' ), $name, $alt ) );
		}
		return $this->get( $name, $alt, false, $line );
	}

	/**
	 * ID файла для скачивания (картинка остаётся в своём формате).
	 *
	 * @param string   $name  Имя файла в пакете.
	 * @param int      $line  Строка материала.
	 * @param string[] $types Разрешённые расширения (пусто — любые, которые разрешает WordPress).
	 * @param bool     $keep  Не переводить картинку в WebP.
	 */
	public function file( string $name, int $line, array $types = array(), bool $keep = true ): int {
		$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( $types && ! in_array( $ext, $types, true ) ) {
			/* translators: 1: имя файла, 2: разрешённые расширения. */
			$this->errors[] = array( $line, sprintf( __( '«%1$s» — файл не того типа (можно: %2$s)', 'trust' ), $name, implode( ', ', $types ) ) );
			return 0;
		}
		return $this->get( $name, in_array( $ext, self::IMAGES, true ) ? self::alt_from_name( $name ) : '', $keep, $line );
	}

	/**
	 * ID уже найденного (загруженного) файла по имени или 0.
	 *
	 * @param string $name Имя файла.
	 * @param bool   $keep Файл для скачивания (в своём формате).
	 */
	public function id_of( string $name, bool $keep = false ): int {
		return '' === trim( $name ) ? 0 : (int) ( $this->done[ mb_strtolower( wp_basename( $name ) ) . ( $keep ? '|keep' : '' ) ] ?? 0 );
	}

	/**
	 * Адрес загруженного файла (при проверке — «#»).
	 *
	 * @param int    $id   ID.
	 * @param string $size Размер картинки.
	 */
	public function url( int $id, string $size = 'full' ): string {
		if ( $this->dry || $id <= 0 ) {
			return '#';
		}
		$url = 'full' === $size ? wp_get_attachment_url( $id ) : wp_get_attachment_image_url( $id, $size );
		return (string) ( $url ? $url : wp_get_attachment_url( $id ) );
	}

	/**
	 * Есть ли у картинки размер (для разметки «Изображения»): large, иначе full.
	 *
	 * @param int $id ID.
	 */
	public function size_slug( int $id ): string {
		if ( $this->dry || $id <= 0 ) {
			return 'large';
		}
		$meta = wp_get_attachment_metadata( $id );
		return isset( $meta['sizes']['large'] ) ? 'large' : 'full';
	}

	/**
	 * Находит файл в пакете; при создании — загружает.
	 *
	 * @param string $name Имя файла.
	 * @param string $alt  Описание картинки.
	 * @param bool   $keep Не переводить в WebP.
	 * @param int    $line Строка материала.
	 */
	private function get( string $name, string $alt, bool $keep, int $line ): int {
		$path = $this->package->file( $name );
		if ( '' === $path ) {
			/* translators: %s: имя файла. */
			$this->errors[] = array( $line, sprintf( __( 'файла «%s» нет в загрузке (проверьте имя и что файл в архиве)', 'trust' ), $name ) );
			return 0;
		}
		$this->used[ wp_basename( $name ) ] = $alt;
		$key                                = mb_strtolower( wp_basename( $name ) ) . ( $keep ? '|keep' : '' );
		if ( isset( $this->done[ $key ] ) ) {
			if ( $this->done[ $key ] > 0 && '' !== $alt && ! $this->dry ) {
				update_post_meta( $this->done[ $key ], '_wp_attachment_image_alt', $alt );
			}
			return $this->done[ $key ];
		}
		if ( $this->dry ) {
			$this->done[ $key ] = count( $this->done ) + 1;
			$ext                = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
			if ( 'svg' === $ext ) {
				$clean = Svg::clean( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- файл пакета.
				if ( is_wp_error( $clean ) ) {
					/* translators: 1: имя файла, 2: ошибка. */
					$this->errors[] = array( $line, sprintf( __( 'SVG «%1$s»: %2$s', 'trust' ), $name, $clean->get_error_message() ) );
				}
			} elseif ( ! wp_check_filetype( wp_basename( $name ) )['ext'] ) {
				/* translators: %s: имя файла. */
				$this->errors[] = array( $line, sprintf( __( 'файлы такого типа WordPress не принимает: «%s»', 'trust' ), $name ) );
			}
			return $this->done[ $key ];
		}
		$id = $this->upload( wp_basename( $name ), $path, $alt, $keep );
		if ( is_wp_error( $id ) ) {
			/* translators: 1: имя файла, 2: ошибка. */
			$this->errors[]     = array( $line, sprintf( __( 'не удалось загрузить «%1$s»: %2$s', 'trust' ), $name, $id->get_error_message() ) );
			$this->done[ $key ] = 0;
			return 0;
		}
		$this->done[ $key ] = $id;
		$this->created[]    = $id;
		return $id;
	}

	/**
	 * Загружает файл пакета в медиатеку.
	 *
	 * @param string $name Имя файла.
	 * @param string $path Путь в пакете.
	 * @param string $alt  Описание картинки.
	 * @param bool   $keep Не переводить в WebP.
	 * @return int|\WP_Error
	 */
	private function upload( string $name, string $path, string $alt, bool $keep ) {
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$ext      = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		$tmp      = wp_tempnam( $name );
		$svg      = 'svg' === $ext;
		$contents = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- файл пакета.
		if ( $svg ) {
			$contents = Svg::clean( $contents );
			if ( is_wp_error( $contents ) ) {
				return $contents;
			}
		}
		file_put_contents( $tmp, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- временный файл.
		$mimes = static fn( $types ) => array_merge( (array) $types, array( 'svg' => 'image/svg+xml' ) );
		$check = static function ( $data, $file, $filename ) {
			// SVG после очистки: сервер может узнать его как text/xml или text/plain.
			if ( 'svg' === strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) ) ) {
				return array(
					'ext'             => 'svg',
					'type'            => 'image/svg+xml',
					'proper_filename' => false,
				);
			}
			return $data;
		};
		if ( $svg ) {
			add_filter( 'upload_mimes', $mimes );
			add_filter( 'wp_check_filetype_and_ext', $check, 20, 3 );
		}
		if ( $keep ) {
			add_filter( 'trust_images_convert', '__return_false' );
		}
		$id = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $tmp,
			),
			0,
			'' !== $alt ? $alt : null
		);
		if ( $svg ) {
			remove_filter( 'upload_mimes', $mimes );
			remove_filter( 'wp_check_filetype_and_ext', $check, 20 );
		}
		if ( $keep ) {
			remove_filter( 'trust_images_convert', '__return_false' );
		}
		if ( is_file( $tmp ) ) {
			wp_delete_file( $tmp );
		}
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( '' !== $alt && in_array( $ext, self::IMAGES, true ) ) {
			update_post_meta( (int) $id, '_wp_attachment_image_alt', $alt );
		}
		if ( $svg ) {
			list( $width, $height ) = Svg::size( $contents );
			wp_update_attachment_metadata(
				(int) $id,
				array(
					'width'  => $width,
					'height' => $height,
					'file'   => _wp_relative_upload_path( (string) get_attached_file( (int) $id ) ),
					'sizes'  => array(),
				)
			);
		}
		return (int) $id;
	}

	/**
	 * Удаляет загруженное (создать материал не удалось).
	 */
	public function rollback(): void {
		foreach ( $this->created as $id ) {
			wp_delete_attachment( $id, true );
		}
		$this->created = array();
	}
}
