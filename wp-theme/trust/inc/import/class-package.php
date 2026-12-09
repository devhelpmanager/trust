<?php
/**
 * Пакет импорта: файл материала (.md) и его картинки и файлы.
 *
 * Загружается ZIP-архив (material.md и файлы рядом или в папках) или один .md — тогда картинки
 * и файлы прикладываются в ту же форму. Всё копируется во временную папку
 * uploads/trust-import/<метка>/ (закрыта от просмотра из браузера): между проверкой и созданием
 * материала пакет лежит там, после создания или через сутки удаляется. Файлы ищутся по имени без
 * учёта регистра и папок архива.
 *
 * @package Trust
 */

namespace Trust\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Пакет импорта.
 */
final class Package {

	/**
	 * Папка временных пакетов в загрузках.
	 */
	private const DIR = 'trust-import';

	/**
	 * Наибольший размер пакета (все файлы), байт.
	 */
	public const MAX_BYTES = 200 * MB_IN_BYTES;

	/**
	 * Наибольшее число файлов в пакете.
	 */
	private const MAX_FILES = 300;

	/**
	 * Метка пакета (имя папки).
	 *
	 * @var string
	 */
	private string $token;

	/**
	 * Текст материала.
	 *
	 * @var string
	 */
	private string $text = '';

	/**
	 * Имя файла материала.
	 *
	 * @var string
	 */
	private string $name = '';

	/**
	 * Файлы пакета: имя в нижнем регистре => путь.
	 *
	 * @var array<string, string>
	 */
	private array $files = array();

	/**
	 * Пакет по метке.
	 *
	 * @param string $token Метка.
	 */
	private function __construct( string $token ) {
		$this->token = $token;
	}

	/**
	 * Папка всех временных пакетов.
	 */
	private static function root(): string {
		return trailingslashit( wp_get_upload_dir()['basedir'] ) . self::DIR;
	}

	/**
	 * Папка этого пакета.
	 */
	public function dir(): string {
		return self::root() . '/' . $this->token;
	}

	/**
	 * Метка пакета.
	 */
	public function token(): string {
		return $this->token;
	}

	/**
	 * Текст материала (.md).
	 */
	public function text(): string {
		return $this->text;
	}

	/**
	 * Имя файла материала.
	 */
	public function name(): string {
		return $this->name;
	}

	/**
	 * Путь файла пакета по имени (без учёта регистра и папок) или ''.
	 *
	 * @param string $name Имя файла, как в материале.
	 */
	public function file( string $name ): string {
		return $this->files[ self::key( $name ) ] ?? '';
	}

	/**
	 * Имена файлов пакета (кроме материала).
	 *
	 * @return string[]
	 */
	public function names(): array {
		return array_map( 'wp_basename', array_values( $this->files ) );
	}

	/**
	 * Ключ имени файла: последняя часть пути, нижний регистр, нормализованный Юникод.
	 *
	 * @param string $name Имя.
	 */
	private static function key( string $name ): string {
		$name = wp_basename( str_replace( '\\', '/', trim( $name ) ) );
		if ( class_exists( 'Normalizer' ) ) {
			$name = (string) \Normalizer::normalize( $name, \Normalizer::FORM_C );
		}
		return mb_strtolower( $name );
	}

	/**
	 * Новый пакет из загруженных файлов: ZIP или .md и приложенные файлы.
	 *
	 * @param array $files Файлы: array( array( 'name' => имя, 'path' => путь ) ).
	 * @return Package|\WP_Error
	 */
	public static function create( array $files ) {
		self::cleanup();
		$package = new self( strtolower( wp_generate_password( 24, false ) ) );
		if ( ! wp_mkdir_p( $package->dir() ) ) {
			return new \WP_Error( 'trust_import_dir', __( 'Не удалось создать временную папку в загрузках.', 'trust' ) );
		}
		self::protect();
		$result = $package->fill( $files );
		if ( is_wp_error( $result ) ) {
			$package->delete();
			return $result;
		}
		return $package;
	}

	/**
	 * Пакет по метке (между проверкой и созданием) или ошибка.
	 *
	 * @param string $token Метка.
	 * @return Package|\WP_Error
	 */
	public static function open( string $token ) {
		$token   = (string) preg_replace( '/[^a-z0-9]/', '', strtolower( $token ) );
		$package = new self( (string) $token );
		if ( '' === $token || ! is_dir( $package->dir() ) ) {
			return new \WP_Error( 'trust_import_expired', __( 'Загруженный файл не найден — загрузите его ещё раз.', 'trust' ) );
		}
		return $package->scan();
	}

	/**
	 * Копирует загруженные файлы в папку пакета (архив — распаковывает).
	 *
	 * @param array $files Файлы.
	 * @return true|\WP_Error
	 */
	private function fill( array $files ) {
		$total = 0;
		$count = 0;
		foreach ( $files as $file ) {
			$name = (string) $file['name'];
			$path = (string) $file['path'];
			if ( '' === $name || ! is_file( $path ) ) {
				continue;
			}
			if ( 'zip' === strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ) {
				$result = $this->unzip( $path, $total, $count );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
				continue;
			}
			$total += (int) filesize( $path );
			++$count;
			$result = $this->put( $name, (string) file_get_contents( $path ), $total, $count ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- загруженный файл.
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		$scanned = $this->scan();
		return is_wp_error( $scanned ) ? $scanned : true;
	}

	/**
	 * Распаковывает архив в папку пакета: только файлы, без папок (имена — последней частью пути).
	 *
	 * @param string $zip   Путь архива.
	 * @param int    $total Байт в пакете (растёт).
	 * @param int    $count Файлов в пакете (растёт).
	 * @return true|\WP_Error
	 */
	private function unzip( string $zip, int &$total, int &$count ) {
		$entries = array();
		if ( class_exists( 'ZipArchive' ) ) {
			$archive = new \ZipArchive();
			if ( true !== $archive->open( $zip ) ) {
				return new \WP_Error( 'trust_import_zip', __( 'Не удалось открыть ZIP-архив.', 'trust' ) );
			}
			for ( $i = 0; $i < $archive->numFiles; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- свойство ZipArchive.
				$stat = $archive->statIndex( $i );
				if ( ! $stat || str_ends_with( (string) $stat['name'], '/' ) ) {
					continue;
				}
				if ( $total + (int) $stat['size'] > self::MAX_BYTES ) {
					$archive->close();
					return self::too_big();
				}
				$entries[] = array( (string) $stat['name'], (string) $archive->getFromIndex( $i ) );
				$total    += (int) $stat['size'];
			}
			$archive->close();
		} else {
			require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
			$archive = new \PclZip( $zip );
			$list    = $archive->extract( PCLZIP_OPT_EXTRACT_AS_STRING );
			if ( ! is_array( $list ) ) {
				return new \WP_Error( 'trust_import_zip', __( 'Не удалось открыть ZIP-архив.', 'trust' ) );
			}
			foreach ( $list as $item ) {
				if ( ! empty( $item['folder'] ) ) {
					continue;
				}
				$total += strlen( (string) $item['content'] );
				if ( $total > self::MAX_BYTES ) {
					return self::too_big();
				}
				$entries[] = array( (string) $item['filename'], (string) $item['content'] );
			}
		}
		foreach ( $entries as $entry ) {
			// Служебные файлы архиваторов macOS и Windows.
			if ( preg_match( '~(^|/)(__MACOSX/|\._|\.DS_Store$|Thumbs\.db$)~i', $entry[0] ) ) {
				continue;
			}
			++$count;
			$result = $this->put( $entry[0], $entry[1], $total, $count, false );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		return true;
	}

	/**
	 * Записывает файл в папку пакета (имя — последней частью пути, без опасных символов).
	 *
	 * @param string $name     Имя файла.
	 * @param string $content  Содержимое.
	 * @param int    $total    Байт в пакете.
	 * @param int    $count    Файлов в пакете.
	 * @param bool   $check    Проверять размер (у архива уже проверен).
	 * @return true|\WP_Error
	 */
	private function put( string $name, string $content, int $total, int $count, bool $check = true ) {
		if ( $check && $total > self::MAX_BYTES ) {
			return self::too_big();
		}
		if ( $count > self::MAX_FILES ) {
			/* translators: %d: наибольшее число файлов. */
			return new \WP_Error( 'trust_import_count', sprintf( __( 'В пакете больше %d файлов.', 'trust' ), self::MAX_FILES ) );
		}
		$base = wp_basename( str_replace( '\\', '/', $name ) );
		$base = trim( (string) preg_replace( '/[\x00-\x1F\/:*?"<>|]/u', '', $base ) );
		if ( '' === $base || '.' === $base[0] ) {
			return true;
		}
		if ( isset( $this->files[ self::key( $base ) ] ) ) {
			/* translators: %s: имя файла. */
			return new \WP_Error( 'trust_import_twice', sprintf( __( 'В пакете два файла с именем «%s» — переименуйте один.', 'trust' ), $base ) );
		}
		// Файлы пакета хранятся под номером: исходное имя — в индексе (index.json).
		$stored = sprintf( '%03d.bin', count( $this->files ) + 1 );
		file_put_contents( $this->dir() . '/' . $stored, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- временная папка пакета.
		$this->files[ self::key( $base ) ] = $this->dir() . '/' . $stored;
		$this->index( $base, $stored );
		return true;
	}

	/**
	 * Дописывает файл в индекс пакета (исходное имя => файл в папке).
	 *
	 * @param string $name   Исходное имя.
	 * @param string $stored Файл в папке.
	 */
	private function index( string $name, string $stored ): void {
		$index          = $this->read_index();
		$index[ $name ] = $stored;
		file_put_contents( $this->dir() . '/index.json', (string) wp_json_encode( $index, JSON_UNESCAPED_UNICODE ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- временная папка пакета.
	}

	/**
	 * Индекс пакета.
	 *
	 * @return array<string, string>
	 */
	private function read_index(): array {
		$file = $this->dir() . '/index.json';
		$data = is_file( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- временная папка пакета.
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Читает папку пакета: файл материала (.md, один) и остальные файлы.
	 *
	 * @return Package|\WP_Error
	 */
	private function scan() {
		$this->files = array();
		$materials   = array();
		foreach ( $this->read_index() as $name => $stored ) {
			$path = $this->dir() . '/' . wp_basename( (string) $stored );
			if ( ! is_file( $path ) ) {
				continue;
			}
			if ( in_array( strtolower( pathinfo( (string) $name, PATHINFO_EXTENSION ) ), array( 'md', 'markdown' ), true ) ) {
				$materials[ (string) $name ] = $path;
				continue;
			}
			$this->files[ self::key( (string) $name ) ] = $path;
		}
		if ( ! $materials ) {
			return new \WP_Error( 'trust_import_no_md', __( 'В загрузке нет файла материала (.md).', 'trust' ) );
		}
		if ( count( $materials ) > 1 ) {
			/* translators: %s: имена файлов. */
			return new \WP_Error( 'trust_import_many_md', sprintf( __( 'В загрузке несколько файлов .md (%s) — нужен один материал.', 'trust' ), implode( ', ', array_keys( $materials ) ) ) );
		}
		$this->name = (string) array_key_first( $materials );
		$text       = (string) file_get_contents( (string) reset( $materials ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- временная папка пакета.
		if ( ! mb_check_encoding( $text, 'UTF-8' ) ) {
			return new \WP_Error( 'trust_import_encoding', __( 'Файл материала не в кодировке UTF-8.', 'trust' ) );
		}
		$this->text = (string) preg_replace( '/^\xEF\xBB\xBF/', '', $text );
		return $this;
	}

	/**
	 * Удаляет пакет.
	 */
	public function delete(): void {
		self::remove_dir( $this->dir() );
	}

	/**
	 * Удаляет пакеты старше суток.
	 */
	public static function cleanup(): void {
		foreach ( (array) glob( self::root() . '/*', GLOB_ONLYDIR ) as $dir ) {
			if ( is_string( $dir ) && filemtime( $dir ) < time() - DAY_IN_SECONDS ) {
				self::remove_dir( $dir );
			}
		}
	}

	/**
	 * Папка временных пакетов закрыта от просмотра из браузера.
	 */
	private static function protect(): void {
		$root = self::root();
		if ( ! is_file( $root . '/.htaccess' ) ) {
			file_put_contents( $root . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- служебный файл.
		}
		if ( ! is_file( $root . '/index.php' ) ) {
			file_put_contents( $root . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- служебный файл.
		}
	}

	/**
	 * Удаляет папку с файлами (без вложенных папок — пакет плоский).
	 *
	 * @param string $dir Папка.
	 */
	private static function remove_dir( string $dir ): void {
		if ( ! is_dir( $dir ) || ! str_starts_with( wp_normalize_path( $dir ), wp_normalize_path( self::root() ) . '/' ) ) {
			return;
		}
		foreach ( (array) scandir( $dir ) as $file ) {
			if ( is_string( $file ) && is_file( $dir . '/' . $file ) ) {
				wp_delete_file( $dir . '/' . $file );
			}
		}
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- временная папка пакета.
	}

	/**
	 * Ошибка: пакет слишком большой.
	 */
	private static function too_big(): \WP_Error {
		/* translators: %s: размер. */
		return new \WP_Error( 'trust_import_size', sprintf( __( 'Пакет больше %s.', 'trust' ), size_format( self::MAX_BYTES ) ) );
	}
}
