<?php
/**
 * Текст из редактора — один источник для всех мест с текстом (шаг 8.1): статья, ответ, кейс,
 * документ, «Блок с текстом», текст на странице.
 *
 * - Место блока: текст записи (блоки темы — колонкой текста) или страница (разделы во всю ширину).
 * - На обычной странице и в кейсе блоки ядра (абзац, заголовок, список, цитата, картинка,
 *   таблица…), поставленные прямо на страницу, выводятся как «Блок с текстом», в кейсе — колонкой
 *   текста .prose (без этого стояли у края экрана без стилей текста).
 * - Обработка текста: стили блоков ядра («С автором», «Важно», «Пункты документа», «Вступление»,
 *   «Примечание», заголовки строк таблицы), таблица-карточки (подписи колонок), цитаты.
 * - Просмотр картинок на весь экран подключает сама картинка (zoom()).
 *
 * Оформление текста — assets/css/content.css.
 *
 * @package Trust
 */

namespace Trust;

defined( 'ABSPATH' ) || exit;

/**
 * Текст из редактора: место, обёртки, обработка, просмотр картинок.
 */
final class Content {

	/**
	 * Стек вывода the_content (шаг 8.1, этап 2): true — выводится текст записи, где блоки темы
	 * стоят в колонке текста (статья, ответ, кейс, документ), false — страница (блоки — разделы во
	 * всю ширину). Вложенные the_content (например, отрывок записи внутри блока) кладут своё.
	 *
	 * @var bool[]
	 */
	private static array $text = array();

	/**
	 * Регистрирует хуки.
	 */
	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_filter( 'block_editor_settings_all', array( self::class, 'editor_styles' ), 10, 2 );
		// Блоки собирает do_blocks (the_content, приоритет 9): до него — место открывается, после — закрывается.
		add_filter( 'the_content', array( self::class, 'open_place' ), 8 );
		add_filter( 'the_content', array( self::class, 'close_place' ), 9 );
		// Просмотр на весь экран подключает сама картинка, а не список страниц (шаг 8.1, этап 3).
		add_filter( 'render_block', array( self::class, 'zoom_images' ), 10, 2 );
		// Обработка текста — одна для всех мест с текстом (шаг 8.1, этап 3).
		add_action( 'init', array( self::class, 'register_styles' ) );
		add_filter( 'render_block_core/table', array( self::class, 'table' ), 10, 2 );
		add_filter( 'render_block_core/quote', array( self::class, 'quote' ), 10, 2 );
		// Текст — как написал автор (правило заказчика): без автозамен WordPress при выводе. Сразу,
		// а не на init: WordPress решает, менять ли текст, при первом выводе и запоминает решение.
		self::exact_text();
	}

	/**
	 * Текст выводится ровно так, как его написал автор (правило заказчика для импорта и всего
	 * текста сайта): WordPress не меняет прямые кавычки на «типографские», «--» и «...» на тире и
	 * многоточие, «(c)» на ©, «WordPress» на «WordPress» и не превращает «:)» в картинку.
	 * Типографику автор ставит сам.
	 */
	public static function exact_text(): void {
		add_filter( 'run_wptexturize', '__return_false' );
		foreach ( array( 'the_content', 'the_title', 'wp_title', 'document_title', 'widget_text_content' ) as $hook ) {
			remove_filter( $hook, 'capital_P_dangit', 11 );
		}
		remove_filter( 'comment_text', 'capital_P_dangit', 31 );
		foreach ( array(
			'the_content'                => 20,
			'the_excerpt'                => 10,
			'the_post_thumbnail_caption' => 10,
			'comment_text'               => 20,
			'widget_text_content'        => 20,
		) as $hook => $priority ) {
			remove_filter( $hook, 'convert_smilies', $priority );
		}
	}

	/**
	 * Стили блоков ядра для текста (панель «Стили» в редакторе), доступны во всех местах с текстом:
	 * цитата «С автором» — лавандовая плашка со знаком цитаты, текстом и подписью (имя первой
	 * строкой, ниже должность), «Важно» — выделенная мысль (ТЗ, п. 8.3, № 3); «Пункты документа»,
	 * «Вступление», «Примечание», таблица «Первая колонка — заголовки строк» (макеты документов).
	 * Вид — assets/css/content.css.
	 */
	public static function register_styles(): void {
		$styles = array(
			'core/quote'     => array(
				'author'    => __( 'С автором', 'trust' ),
				'important' => __( 'Важно', 'trust' ),
			),
			'core/list'      => array( 'clauses' => __( 'Пункты документа', 'trust' ) ),
			'core/paragraph' => array(
				'doc-intro' => __( 'Вступление', 'trust' ),
				'doc-note'  => __( 'Примечание', 'trust' ),
			),
			'core/table'     => array( 'row-headers' => __( 'Первая колонка — заголовки строк', 'trust' ) ),
		);
		foreach ( $styles as $block => $list ) {
			foreach ( $list as $name => $label ) {
				register_block_style(
					$block,
					array(
						'name'  => $name,
						'label' => $label,
					)
				);
			}
		}
	}

	/**
	 * Просмотр картинок на весь экран нужен на этой странице (assets/js/lightbox.js): есть картинка
	 * текста или ссылка data-trust-lightbox. Блоки ядра с картинкой подключают его сами
	 * (zoom_images()), блоки темы — в block.json ("trust-lightbox"), шаблоны — вызовом рядом с
	 * картинкой (обложка статьи, скриншот кейса). Какие картинки открываются, решает скрипт.
	 */
	public static function zoom(): void {
		wp_enqueue_script( 'trust-lightbox' );
	}

	/**
	 * Блок ядра с картинкой (картинка, абзац или таблица с картинкой) — на любой странице.
	 *
	 * @param string $html  Разметка блока.
	 * @param array  $block Блок.
	 * @return string Разметка без изменений.
	 */
	public static function zoom_images( $html, $block ) {
		if ( str_starts_with( (string) ( $block['blockName'] ?? '' ), 'core/' ) && str_contains( (string) $html, '<img' ) ) {
			self::zoom();
		}
		return $html;
	}

	/**
	 * Запись, чьё содержимое — колонка текста: статья, ответ на вопрос, кейс, документ. У обычной
	 * страницы содержимое — разделы во всю ширину.
	 *
	 * @param \WP_Post|null $post Запись.
	 */
	public static function is_text_post( ?\WP_Post $post ): bool {
		if ( ! $post ) {
			return false;
		}
		if ( 'page' === $post->post_type ) {
			return Page_Types::template( 'document' ) === get_page_template_slug( $post );
		}
		return in_array( $post->post_type, array( 'post', 'question', 'case' ), true );
	}

	/**
	 * Таблица (блок «Таблица»): у ячеек data-label — название колонки (на узком экране таблица
	 * становится карточками, ТЗ п. 8.9); строка, где заполнена только первая ячейка, — подзаголовок
	 * группы на всю ширину; стиль «Первая колонка — заголовки строк» — первые ячейки строк
	 * становятся <th scope="row">, заголовок из одного слова — термин (класс is-term). Работает для
	 * таблиц везде (статья, ответ, кейс, документ, «Блок с текстом», текст на странице), вид —
	 * assets/css/content.css.
	 *
	 * @param string $html  Разметка блока.
	 * @param array  $block Блок.
	 */
	public static function table( string $html, array $block ): string {
		if ( ! str_contains( $html, '<table' ) ) {
			return $html;
		}
		$row_headers = (bool) preg_match( '/(^|\s)is-style-row-headers(\s|$)/', (string) ( $block['attrs']['className'] ?? '' ) );

		$labels = array();
		if ( preg_match( '~<thead\b[^>]*>(.*?)</thead>~s', $html, $head ) && preg_match_all( '~<th\b[^>]*>(.*?)</th>~s', $head[1], $cells ) ) {
			$labels = array_map( static fn( string $cell ): string => trim( html_entity_decode( wp_strip_all_tags( $cell ), ENT_QUOTES, 'UTF-8' ) ), $cells[1] );
		}
		return (string) preg_replace_callback(
			'~<tbody\b[^>]*>(.*?)</tbody>~s',
			static function ( array $body ) use ( $labels, $row_headers ): string {
				$rows = preg_replace_callback(
					'~<tr\b([^>]*)>(.*?)</tr>~s',
					static function ( array $row ) use ( $labels, $row_headers ): string {
						preg_match_all( '~<(td|th)\b([^>]*)>(.*?)</\1>~s', $row[2], $cells, PREG_SET_ORDER );
						if ( ! $cells ) {
							return $row[0];
						}
						$texts = array_map( static fn( array $cell ): string => trim( wp_strip_all_tags( $cell[3] ) ), $cells );
						// Подзаголовок группы: текст только в первой ячейке.
						if ( count( $cells ) > 1 && '' !== $texts[0] && '' === implode( '', array_slice( $texts, 1 ) ) ) {
							return '<tr class="doc-table__group"><th colspan="' . count( $cells ) . '" scope="colgroup">' . $cells[0][3] . '</th></tr>';
						}
						$out = '';
						foreach ( $cells as $i => $cell ) {
							$attrs = preg_replace( '~\sdata-label="[^"]*"~', '', $cell[2] );
							$label = $labels[ $i ] ?? '';
							if ( 0 === $i && $row_headers ) {
								// Одно слово — термин (моноширинный, без переноса), фраза — жирным текстом.
								if ( '' !== $texts[0] && ! preg_match( '~\s~u', html_entity_decode( $texts[0], ENT_QUOTES, 'UTF-8' ) ) ) {
									$attrs = self::add_class( (string) $attrs, 'is-term' );
								}
								$out .= '<th scope="row"' . $attrs . '>' . $cell[3] . '</th>';
								continue;
							}
							$out .= '<' . $cell[1] . $attrs . ( '' !== $label ? ' data-label="' . esc_attr( $label ) . '"' : '' ) . '>' . $cell[3] . '</' . $cell[1] . '>';
						}
						return '<tr' . $row[1] . '>' . $out . '</tr>';
					},
					$body[1]
				);
				return str_replace( $body[1], (string) $rows, $body[0] );
			},
			$html
		);
	}

	/**
	 * Цитата со стилем: «Важно» — не цитата, а выделенная мысль: выводится боковой плашкой <aside>
	 * с подписью «Важно» (как в макете), а не <blockquote>; «С автором» — инициалы автора (первая
	 * строка подписи) в data-initials у подписи, стили текста показывают их в круге вместо значка.
	 *
	 * @param string $html  Разметка блока.
	 * @param array  $block Блок.
	 */
	public static function quote( string $html, array $block ): string {
		$class = (string) ( $block['attrs']['className'] ?? '' );
		if ( preg_match( '/(^|\s)is-style-important(\s|$)/', $class ) ) {
			$html = (string) preg_replace( '~<blockquote\b([^>]*)>~', '<aside$1><span class="prose__label">' . esc_html__( 'Важно', 'trust' ) . '</span>', $html, 1 );
			$html = (string) preg_replace( '~<cite>.*?</cite>~s', '', $html );
			return (string) preg_replace( '~</blockquote>\s*$~', '</aside>', $html );
		}
		if ( ! preg_match( '/(^|\s)is-style-author(\s|$)/', $class ) || ! preg_match( '~<cite\b[^>]*>(.*?)</cite>~is', $html, $m ) ) {
			return $html;
		}
		$name     = trim( (string) preg_split( '~<br\s*/?>~i', $m[1] )[0] );
		$initials = Answers_List::initials( wp_strip_all_tags( $name ) );
		if ( '' === $initials ) {
			return $html;
		}
		$tags = new \WP_HTML_Tag_Processor( $html );
		if ( $tags->next_tag( 'cite' ) ) {
			$tags->set_attribute( 'data-initials', $initials );
		}
		return $tags->get_updated_html();
	}

	/**
	 * Начало вывода the_content: место — текст записи или страница.
	 *
	 * @param string $content Содержимое.
	 */
	public static function open_place( $content ) {
		self::$text[] = self::is_text_post( get_post() );
		return $content;
	}

	/**
	 * Конец вывода the_content.
	 *
	 * @param string $content Содержимое.
	 */
	public static function close_place( $content ) {
		array_pop( self::$text );
		return $content;
	}

	/**
	 * Выводятся ли сейчас блоки в колонке текста записи.
	 */
	public static function in_text(): bool {
		return (bool) end( self::$text );
	}

	/**
	 * Собирает блоки, которые шаблон ставит в колонку текста сам (не из содержимого записи):
	 * например, «Оповещение» под ответом на вопрос.
	 *
	 * @param string $markup Разметка блоков.
	 */
	public static function blocks( string $markup ): string {
		self::$text[] = true;
		$html         = do_blocks( $markup );
		array_pop( self::$text );
		return $html;
	}

	/**
	 * Выводит содержимое текущей записи (вместо the_content()): группы блоков ядра подряд — в обёртке
	 * текста. Для шаблонов обычной страницы и кейса.
	 */
	public static function the_content(): void {
		$content = self::wrap_text_runs( (string) get_the_content(), is_singular( 'case' ) ? 'column' : 'section' );
		echo apply_filters( 'the_content', $content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- фильтр ядра, как в the_content().
		self::page_links();
	}

	/**
	 * Ссылки на страницы записи, разбитой разрывом «<!--nextpage-->» (блок «Разрыв страницы»):
	 * «Страницы: 1 2 3». Нет разрыва — ничего не выводится. Стили — content.css (.page-links).
	 */
	public static function page_links(): void {
		wp_link_pages(
			array(
				'before' => '<nav class="page-links" aria-label="' . esc_attr__( 'Страницы записи', 'trust' ) . '">',
				'after'  => '</nav>',
			)
		);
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
	 * Блок ядра с содержимым (абзац, заголовок, список…), «Файл для скачивания» или HTML вне блоков.
	 *
	 * @param array $block Блок parse_blocks().
	 */
	private static function is_text( array $block ): bool {
		$name = (string) $block['blockName'];
		if ( '' === $name ) {
			return '' !== trim( (string) $block['innerHTML'] );
		}
		// «Файл для скачивания» с файлом — строка текста: в колонке текста вместе с абзацами (без
		// файла блок ничего не выводит — и пустой колонки нет).
		return str_starts_with( $name, 'core/' ) || ( 'trust/file' === $name && ! empty( $block['attrs']['data']['file'] ) );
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

	/**
	 * Добавляет класс к атрибутам тега.
	 *
	 * @param string $attrs Атрибуты (с ведущим пробелом).
	 * @param string $name  Класс.
	 */
	private static function add_class( string $attrs, string $name ): string {
		if ( preg_match( '~\sclass="([^"]*)"~', $attrs ) ) {
			return (string) preg_replace( '~\sclass="([^"]*)"~', ' class="$1 ' . $name . '"', $attrs, 1 );
		}
		return $attrs . ' class="' . $name . '"';
	}
}
