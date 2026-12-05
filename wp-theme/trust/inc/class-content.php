<?php
/**
 * Текст из редактора на обычной странице и в кейсе (шаг 8.1: один источник оформления текста).
 *
 * Блоки темы на странице — разделы во всю ширину, а блоки ядра (абзац, заголовок, список, цитата,
 * картинка, таблица…), поставленные прямо на страницу, оформления не получали: стояли у края
 * экрана без стилей текста. Теперь каждая такая группа блоков ядра подряд выводится как «Блок с
 * текстом» (та же разметка и те же стили — один источник), в кейсе — колонкой текста .prose.
 * Оформление текста — assets/css/content.css.
 *
 * @package Trust
 */

namespace Trust;

defined( 'ABSPATH' ) || exit;

/**
 * Текст из редактора вне «Блока с текстом».
 */
final class Content {

	/**
	 * Регистрирует хуки.
	 */
	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_filter( 'block_editor_settings_all', array( self::class, 'editor_styles' ), 10, 2 );
	}

	/**
	 * Выводит содержимое текущей записи (вместо the_content()): группы блоков ядра подряд — в обёртке
	 * текста. Для шаблонов обычной страницы и кейса.
	 */
	public static function the_content(): void {
		$content = self::wrap_text_runs( (string) get_the_content(), is_singular( 'case' ) ? 'column' : 'section' );
		echo apply_filters( 'the_content', $content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- фильтр ядра, как в the_content().
	}

	/**
	 * Оборачивает группы блоков ядра подряд (верхнего уровня).
	 *
	 * @param string $content Разметка блоков.
	 * @param string $mode    section — как «Блок с текстом» (страница), column — колонка .prose (кейс).
	 * @return string Разметка блоков с обёртками.
	 */
	public static function wrap_text_runs( string $content, string $mode = 'section' ): string {
		if ( ! has_blocks( $content ) ) {
			return $content;
		}
		$out = '';
		$run = '';
		foreach ( parse_blocks( $content ) as $block ) {
			if ( self::is_text( $block ) ) {
				$run .= serialize_block( $block );
				continue;
			}
			if ( null === $block['blockName'] && '' === trim( (string) $block['innerHTML'] ) ) {
				// Перевод строки между блоками: внутри группы текста — к ней, иначе как есть.
				if ( '' !== $run ) {
					$run .= $block['innerHTML'];
				} else {
					$out .= $block['innerHTML'];
				}
				continue;
			}
			$out .= self::wrap( $run, $mode ) . serialize_block( $block );
			$run  = '';
		}
		return $out . self::wrap( $run, $mode );
	}

	/**
	 * Есть ли на странице блоки ядра вне «Блока с текстом».
	 *
	 * @param \WP_Post $post Запись.
	 */
	public static function has_text_runs( \WP_Post $post ): bool {
		foreach ( parse_blocks( $post->post_content ) as $block ) {
			if ( self::is_text( $block ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Стили текста — только на странице или в кейсе с таким текстом.
	 */
	public static function enqueue(): void {
		if ( ! is_singular( array( 'page', 'case' ) ) || Page_Types::template( 'document' ) === get_page_template_slug() ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post || ! self::has_text_runs( $post ) ) {
			return;
		}
		wp_enqueue_style( 'trust-content' );
		if ( 'page' === $post->post_type ) {
			wp_enqueue_style( generate_block_asset_handle( 'trust/text', 'style' ) );
		}
	}

	/**
	 * Редактор статьи, ответа и документа: всё содержимое — текст, и в редакторе он оформлен как на
	 * сайте — тем же content.css, где вместо .prose корневой контейнер редактора (у документа — с
	 * компактными размерами .prose--compact). У страниц и кейсов текст — внутри «Блока с текстом»,
	 * его контейнер в редакторе сам с классом .prose (blocks/text/render.php).
	 *
	 * @param array                    $settings Настройки редактора.
	 * @param \WP_Block_Editor_Context $context  Контекст редактора.
	 * @return array Настройки со стилями текста.
	 */
	public static function editor_styles( array $settings, \WP_Block_Editor_Context $context ): array {
		$post = $context->post ?? null;
		if ( ! $post instanceof \WP_Post ) {
			return $settings;
		}
		$document = 'page' === $post->post_type && Page_Types::template( 'document' ) === get_page_template_slug( $post );
		if ( ! $document && ! in_array( $post->post_type, array( 'post', 'question' ), true ) ) {
			return $settings;
		}
		$css = (string) file_get_contents( get_theme_file_path( 'assets/css/content.css' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- файл темы.
		if ( $document ) {
			$css = str_replace( '.prose--compact', '.is-root-container', $css );
		}
		$settings['styles'][] = array( 'css' => (string) preg_replace( '/\.prose(?![\w-])/', '.is-root-container', $css ) );
		return $settings;
	}

	/**
	 * Блок ядра с содержимым (абзац, заголовок, список…) или HTML вне блоков.
	 *
	 * @param array $block Блок parse_blocks().
	 */
	private static function is_text( array $block ): bool {
		$name = (string) $block['blockName'];
		if ( '' === $name ) {
			return '' !== trim( (string) $block['innerHTML'] );
		}
		return str_starts_with( $name, 'core/' );
	}

	/**
	 * Обёртка группы: на странице — разметка «Блока с текстом», в кейсе — колонка текста.
	 *
	 * @param string $run  Разметка блоков группы.
	 * @param string $mode section или column.
	 */
	private static function wrap( string $run, string $mode ): string {
		if ( '' === trim( $run ) ) {
			return $run;
		}
		if ( 'column' === $mode ) {
			return '<div class="prose">' . $run . '</div>';
		}
		return '<section class="b-text trust-bg-white"><div class="b-text__body prose prose--section">' . $run . '</div></section>';
	}
}
