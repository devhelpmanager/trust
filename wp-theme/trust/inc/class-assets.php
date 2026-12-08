<?php
/**
 * Подключение общих стилей и предзагрузка шрифтов.
 *
 * @package Trust
 */

namespace Trust;

defined( 'ABSPATH' ) || exit;

/**
 * Общие CSS и шрифты темы.
 */
final class Assets {

	/**
	 * Шрифты, которые нужны на первом экране любой страницы:
	 * основной текст и заголовки, кириллица.
	 */
	private const PRELOAD_FONTS = array(
		'onest-cyrillic-400-normal.woff2',
		'unbounded-cyrillic-600-normal.woff2',
	);

	/**
	 * Регистрирует хуки.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_shared' ), 5 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'wp_head', array( self::class, 'js_class' ), 0 );
		add_action( 'wp_head', array( self::class, 'preload_fonts' ), 1 );
	}

	/**
	 * Класс js у <html> до отрисовки страницы: стили знают, что JavaScript работает,
	 * и мобильное меню не мелькает раскрытым (запасной вид без JavaScript).
	 * Одна строка встроенного кода, без загрузки файлов.
	 */
	public static function js_class(): void {
		wp_print_inline_script_tag( "document.documentElement.classList.add('js');" );
	}

	/**
	 * Общие стили элементов, которые выводят несколько шаблонов (регистрируются здесь один раз,
	 * шаблоны подключают их по имени только там, где нужны): карточки статей и элементы блога
	 * (блог, статья, рубрика, тег, автор, 404, поиск), карточка материала (тег, поиск), страницы
	 * «404» и «Поиск», оформление текста из редактора (.prose — статья, ответ, документ, «Блок с
	 * текстом», текст на обычной странице и в кейсе; шаг 8.1).
	 */
	public static function register_shared(): void {
		// Место (раздел страницы или колонка текста, шаг 8.1): контейнер для @container place — на
		// всех страницах (правила «по ширине места» есть и у шаблонов: полоса рубрик, пагинация).
		wp_register_style( 'trust-place', self::url( 'assets/css/place.css' ), array(), self::version( 'assets/css/place.css' ) );
		wp_register_style( 'trust-content', self::url( 'assets/css/content.css' ), array(), self::version( 'assets/css/content.css' ) );
		wp_register_style( 'trust-blog', self::url( 'assets/css/blog.css' ), array( 'trust-main' ), self::version( 'assets/css/blog.css' ) );
		wp_register_style( 'trust-materials', self::url( 'assets/css/materials.css' ), array( 'trust-main' ), self::version( 'assets/css/materials.css' ) );
		wp_register_style( 'trust-not-found', self::url( 'assets/css/not-found.css' ), array( 'trust-main' ), self::version( 'assets/css/not-found.css' ) );
		// Склонение и разряды в скриптах — те же правила, что Trust\Ru (статья, «Кейсы»).
		wp_register_script(
			'trust-ru',
			self::url( 'assets/js/ru.js' ),
			array(),
			self::version( 'assets/js/ru.js' ),
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
	}

	/**
	 * Подключает общий файл стилей.
	 */
	public static function enqueue(): void {
		wp_enqueue_style( 'trust-main', self::url( 'assets/css/main.css' ), array(), self::version( 'assets/css/main.css' ) );
		wp_enqueue_style( 'trust-place' );

		// Шапка, модуль форм и окно звонка (оно есть на каждой странице и использует модуль форм).
		$scripts = array(
			'header'   => array(),
			'forms'    => array(),
			'callback' => array( 'trust-forms' ),
		);
		foreach ( $scripts as $script => $deps ) {
			wp_enqueue_script(
				'trust-' . $script,
				self::url( 'assets/js/' . $script . '.js' ),
				$deps,
				self::version( 'assets/js/' . $script . '.js' ),
				array(
					'strategy'  => 'defer',
					'in_footer' => true,
				)
			);
		}
		wp_add_inline_script( 'trust-forms', 'window.trustFormsConfig = ' . wp_json_encode( Forms::script_config(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/**
	 * Выводит <link rel="preload"> для основных начертаний.
	 */
	public static function preload_fonts(): void {
		foreach ( self::PRELOAD_FONTS as $font ) {
			printf(
				'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
				esc_url( self::url( 'assets/fonts/' . $font ) )
			);
		}
	}

	/**
	 * Адрес файла темы.
	 *
	 * @param string $path Путь от корня темы.
	 */
	public static function url( string $path ): string {
		return TRUST_URI . '/' . self::file( $path );
	}

	/**
	 * Сжатые стили на сайте (шаг 7.2): рядом с исходником лежит *.min.css (wp-theme/bin/build-css.js).
	 * При SCRIPT_DEBUG — исходники, как у ядра WordPress. Фильтр trust_minified_css меняет выбор.
	 */
	public static function minified(): bool {
		return (bool) apply_filters( 'trust_minified_css', ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) );
	}

	/**
	 * Файл, который подключается: для стилей — сжатая копия, если она есть и нужна (minified()).
	 *
	 * @param string $path Путь от корня темы.
	 */
	public static function file( string $path ): string {
		$path = ltrim( $path, '/' );
		if ( str_ends_with( $path, '.css' ) && ! str_ends_with( $path, '.min.css' ) && self::minified() ) {
			$min = substr( $path, 0, -4 ) . '.min.css';
			if ( is_readable( TRUST_DIR . '/' . $min ) ) {
				return $min;
			}
		}
		return $path;
	}

	/**
	 * Версия файла для сброса кеша браузера: время изменения файла.
	 *
	 * @param string $path Путь от корня темы.
	 */
	public static function version( string $path ): string {
		$file = TRUST_DIR . '/' . self::file( $path );
		return is_readable( $file ) ? (string) filemtime( $file ) : TRUST_VERSION;
	}
}
