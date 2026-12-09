<?php
/**
 * Блоки темы: регистрация, категории, поля, общие поля секции, данные для превью и демо.
 *
 * Каждый блок — папка blocks/<имя>/:
 *   block.json   — описание блока (ключ "acf" — блок Secure Custom Fields, renderTemplate: render.php);
 *   fields.php   — поля блока (массив без ключей, ключи ставит Trust\Fields);
 *   render.php   — вёрстка (переменные SCF: $block, $is_preview, $post_id);
 *   style.css    — стили блока (подключаются только на страницах с блоком);
 *   view.js      — скрипт блока на сайте (если нужен);
 *   example.php  — значения для превью в списке блоков.
 *
 * @package Trust
 */

namespace Trust;

defined( 'ABSPATH' ) || exit;

/**
 * Регистрирует блоки темы и помогает их вёрстке.
 */
final class Blocks {

	/**
	 * Группы блоков в «плюсике» (решение заказчика, шаг 8.1, этап 5; один список — и категории
	 * редактора, и порядок блоков): «Общие блоки» сверху, дальше по типам страниц и записей.
	 * Внутри группы — в порядке, как блоки идут на странице этого типа. Каждый блок темы — ровно
	 * в одной группе (категорию блоку ставит metadata(), в block.json её нет).
	 * Слаг => array( название, блоки ).
	 */
	public const GROUPS = array(
		'trust-common'    => array( 'Общие блоки', array( 'cta', 'hero-section', 'text', 'image', 'file', 'video', 'notice', 'faq', 'reviews', 'posts' ) ),
		'trust-service'   => array( 'Услуга', array( 'hero-service', 'service-includes', 'stages', 'advantages', 'contact-swipe', 'tariffs', 'key-idea', 'problems', 'brief', 'brief-quick', 'projects-top', 'calculator', 'cases-carousel', 'diagram', 'service-tree', 'service-table' ) ),
		'trust-portfolio' => array( 'Портфолио', array( 'cases-grid' ) ),
		'trust-case'      => array( 'Кейс', array( 'case-task', 'case-obstacles', 'case-work', 'case-results', 'case-positions', 'case-quote', 'case-team' ) ),
		'trust-post'      => array( 'Запись в блоге', array( 'quote' ) ),
		'trust-questions' => array( 'Вопросы SEO', array( 'hero-questions', 'answers-list' ) ),
		'trust-answer'    => array( 'Ответ на вопрос', array( 'how-i-would', 'ask' ) ),
		'trust-about'     => array( 'О компании', array( 'directions', 'principles', 'history', 'leader-word', 'certificates', 'clients', 'office' ) ),
		'trust-team'      => array( 'Команда', array( 'team-leaders', 'team-grid', 'roles', 'join' ) ),
		'trust-reviews'   => array( 'Отзывы', array( 'hero-reviews', 'reviews-list', 'video-reviews', 'letters', 'review-form' ) ),
		'trust-career'    => array( 'Карьера', array( 'benefits', 'vacancies', 'hiring-steps', 'internship', 'employee-quotes', 'resume-form' ) ),
		'trust-contacts'  => array( 'Контакты', array( 'hero-contacts', 'office-map', 'departments', 'contact-form', 'requisites' ) ),
		'trust-document'  => array( 'Документ', array( 'hero-document', 'summary', 'definitions', 'doc-cards', 'consent-example', 'cookie-settings', 'documents-list' ) ),
	);

	/**
	 * Блоки внутри «Блока с текстом» (ТЗ, п. 8.1): абзац, заголовок H2–H4, список, цитата,
	 * картинка, таблица и «Файл для скачивания» (строка текста). Видео — отдельным блоком темы
	 * (шаг 4.9).
	 */
	public const TEXT_BLOCKS = array( 'core/paragraph', 'core/heading', 'core/list', 'core/list-item', 'core/quote', 'core/image', 'core/table', 'trust/file' );

	/**
	 * Рисунки справа от шапки секции на выбор (правка заказчика): имя блока => (имя рисунка =>
	 * подпись). Файлы — head-art-{имя}.svg в папке блока, первый — по умолчанию. Блоки без
	 * выбора — один рисунок head-art.svg и флажок (head_art_field()).
	 */
	public const HEAD_ARTS = array(
		'answers-list' => array(
			'expert-answers'    => 'Эксперт отвечает на вопросы',
			'search-algorithms' => 'Думает над алгоритмами поисковиков',
			'ai-data'           => 'Анализирует данные от ИИ',
		),
	);

	/**
	 * Поля блоков с ключами: имя блока => поля.
	 *
	 * @var array<string, array>
	 */
	private static array $fields = array();

	/**
	 * Места выводимых сейчас блоков (вложенные блоки — глубже): true — в колонке текста.
	 *
	 * @var bool[]
	 */
	private static array $places = array();

	/**
	 * Сколько раз на странице выведен блок с этим id. Id блока SCF считает из его данных, поэтому у
	 * одинаковых копий (тот же блок дважды, синхронизированный паттерн) он совпадает — вторая копия
	 * получает окончание «-2», третья «-3» (Blocks::uid()).
	 *
	 * @var array<string, int>
	 */
	private static array $seen = array();

	/**
	 * Выводимые сейчас блоки: id и окончание копии.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private static array $copies = array();

	/**
	 * Якоря разделов (id корня блока), уже выведенные на странице: у копии блока с тем же якорем
	 * id получает номер копии, чтобы id на странице не повторялся.
	 *
	 * @var array<string, int>
	 */
	private static array $anchors = array();

	/**
	 * Регистрирует хуки.
	 */
	public static function register(): void {
		add_filter( 'block_categories_all', array( self::class, 'categories' ) );
		add_filter( 'block_type_metadata', array( self::class, 'metadata' ) );
		add_action( 'acf/blocks/pre_block_template_render', array( self::class, 'place_open' ), 10, 4 );
		add_action( 'acf/blocks/post_block_template_render', array( self::class, 'place_close' ), 10, 4 );
		add_action( 'init', array( self::class, 'register_blocks' ) );
		add_action( 'acf/init', array( self::class, 'register_fields' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'editor_assets' ) );
	}

	/**
	 * Место блока (шаг 8.1, этап 2; одно решение для всех блоков): в колонке текста записи
	 * (статья, ответ, кейс, документ — Trust\Content::in_text()) или разделом страницы. Первые
	 * экраны — всегда разделы страницы. В редакторе — по записи, которую редактируют.
	 * Вывод блока в тексте получает класс is-in-text (общий вид — assets/css/place.css, свой вид
	 * блока в тексте — в его style.css); render.php узнаёт место через Blocks::in_text().
	 *
	 * @param array      $block      Блок SCF.
	 * @param string     $content    Вложенные блоки.
	 * @param bool       $is_preview Превью в редакторе.
	 * @param int|string $post_id    Запись.
	 */
	public static function place_open( $block, $content, $is_preview, $post_id ): void {
		$name              = (string) ( $block['name'] ?? '' );
		$text              = ! str_starts_with( $name, 'trust/hero-' )
			&& ( $is_preview ? Content::is_text_post( get_post( (int) $post_id ) ) : Content::in_text() );
		self::$places[]    = $text;
		$id                = (string) ( $block['id'] ?? '' );
		self::$seen[ $id ] = ( self::$seen[ $id ] ?? 0 ) + 1;
		self::$copies[]    = array( $id, self::$seen[ $id ] > 1 ? '-' . self::$seen[ $id ] : '' );
		ob_start();
	}

	/**
	 * Конец вывода блока: в тексте — класс is-in-text у корневого элемента; якорь копии блока — с
	 * номером копии.
	 *
	 * @param array      $block      Блок SCF.
	 * @param string     $content    Вложенные блоки.
	 * @param bool       $is_preview Превью в редакторе.
	 * @param int|string $post_id    Запись.
	 */
	public static function place_close( $block, $content, $is_preview, $post_id ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- параметры хука SCF.
		$html = (string) ob_get_clean();
		array_pop( self::$copies );
		$html = self::root( $html, (bool) array_pop( self::$places ), (bool) $is_preview );
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- вывод шаблона блока.
	}

	/**
	 * Стоит ли выводимый сейчас блок в колонке текста (для render.php).
	 */
	public static function in_text(): bool {
		return (bool) end( self::$places );
	}

	/**
	 * Корневой элемент разметки блока (первый тег, кроме служебных и предупреждения редактора): в
	 * тексте — класс is-in-text; якорь (id), который на странице уже есть, — с номером копии.
	 *
	 * @param string $html    Разметка.
	 * @param bool   $in_text Блок в колонке текста.
	 * @param bool   $preview Превью в редакторе (каждый блок — отдельно, якоря не считаются).
	 */
	private static function root( string $html, bool $in_text, bool $preview ): string {
		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			if ( in_array( $tags->get_tag(), array( 'SCRIPT', 'STYLE', 'LINK', 'TEMPLATE', 'NOSCRIPT' ), true ) || $tags->has_class( 'trust-block-warning' ) ) {
				continue;
			}
			if ( $in_text ) {
				$tags->add_class( 'is-in-text' );
			}
			$id = $tags->get_attribute( 'id' );
			if ( ! $preview && is_string( $id ) && '' !== $id ) {
				self::$anchors[ $id ] = ( self::$anchors[ $id ] ?? 0 ) + 1;
				if ( self::$anchors[ $id ] > 1 ) {
					$tags->set_attribute( 'id', $id . '-' . self::$anchors[ $id ] );
				}
			}
			return $tags->get_updated_html();
		}
		return $html;
	}

	/**
	 * Скрипт редактора: уровни заголовков H2–H4 (H1 — первый экран страницы, ТЗ п. 8.1).
	 */
	public static function editor_assets(): void {
		wp_enqueue_script( 'trust-editor-blocks', Assets::url( 'assets/js/editor-blocks.js' ), array( 'wp-hooks', 'wp-blocks' ), Assets::version( 'assets/js/editor-blocks.js' ), false );
	}

	/**
	 * Имена блоков темы — папки blocks/<имя>/ с block.json — в порядке групп «плюсика» (GROUPS):
	 * в этом порядке блоки регистрируются и стоят в своей группе.
	 *
	 * @return string[]
	 */
	public static function names(): array {
		$found = array();
		foreach ( glob( TRUST_DIR . '/blocks/*/block.json' ) ? glob( TRUST_DIR . '/blocks/*/block.json' ) : array() as $file ) {
			$found[] = basename( dirname( $file ) );
		}
		$ordered = array_merge( ...array_column( self::GROUPS, 1 ) );
		return array_values( array_merge( array_intersect( $ordered, $found ), array_diff( $found, $ordered ) ) );
	}

	/**
	 * Группа блока в «плюсике» (слаг категории; '' — блока нет в GROUPS).
	 *
	 * @param string $name Имя блока (папка).
	 */
	public static function group( string $name ): string {
		foreach ( self::GROUPS as $slug => $group ) {
			if ( in_array( $name, $group[1], true ) ) {
				return $slug;
			}
		}
		return '';
	}

	/**
	 * Регистрирует блоки. Без Secure Custom Fields блоки не регистрируются (ТЗ, п. 4.1).
	 */
	public static function register_blocks(): void {
		if ( ! Dependencies::has_scf() ) {
			return;
		}
		// Место блока (trust-place, assets/css/place.css) регистрирует Assets::register_shared() — оно
		// нужно и шаблонам; у всех блоков темы оно в стилях (metadata()), в редакторе тоже.
		// Общие стили тёмной карточки первых экранов: блоки указывают "trust-hero" в block.json.
		wp_register_style( 'trust-hero', Assets::url( 'assets/css/hero.css' ), array(), Assets::version( 'assets/css/hero.css' ) );
		// Разделы кейса (номер «01 · Задача», H2, отступы): блоки кейса указывают "trust-case".
		wp_register_style( 'trust-case', Assets::url( 'assets/css/case.css' ), array(), Assets::version( 'assets/css/case.css' ) );
		// Тёмная карточка блоков «Обсудим ваш проект» и «Задать вопрос»: "trust-dark-card" в block.json.
		wp_register_style( 'trust-dark-card', Assets::url( 'assets/css/dark-card.css' ), array(), Assets::version( 'assets/css/dark-card.css' ) );
		// Просмотр картинок на весь экран: блоки «Картинка» и «Блок с текстом» указывают "trust-lightbox".
		wp_register_script(
			'trust-lightbox',
			Assets::url( 'assets/js/lightbox.js' ),
			array(),
			Assets::version( 'assets/js/lightbox.js' ),
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		// Таблицы разделов кейса («Результат», «Динамика ключевых слов»): не помещается — листается с клавиатуры.
		wp_register_script(
			'trust-case-table',
			Assets::url( 'assets/js/case-table.js' ),
			array(),
			Assets::version( 'assets/js/case-table.js' ),
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		// Плеер видео по нажатию: блоки «Видео» и «Видеоотзывы» указывают "trust-video-player".
		wp_register_script(
			'trust-video-player',
			Assets::url( 'assets/js/video-player.js' ),
			array(),
			Assets::version( 'assets/js/video-player.js' ),
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		// Фильтр списка без перезагрузки («Команда по направлениям»): стиль и скрипт "trust-filter".
		wp_register_style( 'trust-filter', Assets::url( 'assets/css/filter.css' ), array(), Assets::version( 'assets/css/filter.css' ) );
		wp_register_script(
			'trust-filter',
			Assets::url( 'assets/js/filter.js' ),
			array(),
			Assets::version( 'assets/js/filter.js' ),
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		// Выпадающий список в стиле сайта вместо системного (<select data-dropdown>): "trust-dropdown".
		wp_register_style( 'trust-dropdown', Assets::url( 'assets/css/dropdown.css' ), array(), Assets::version( 'assets/css/dropdown.css' ) );
		wp_register_script(
			'trust-dropdown',
			Assets::url( 'assets/js/dropdown.js' ),
			array(),
			Assets::version( 'assets/js/dropdown.js' ),
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		foreach ( self::names() as $name ) {
			register_block_type( TRUST_DIR . '/blocks/' . $name );
		}
	}

	/**
	 * Группы темы (GROUPS) — первыми в «плюсике».
	 *
	 * @param array $categories Категории редактора.
	 * @return array
	 */
	public static function categories( array $categories ): array {
		$ours = array();
		foreach ( self::GROUPS as $slug => $group ) {
			$ours[] = array(
				'slug'  => $slug,
				'title' => $group[0],
				'icon'  => null,
			);
		}
		return array_merge( $ours, $categories );
	}

	/**
	 * Описание блока темы: версия файлов (сброс кеша браузера и CDN после обновления), общий
	 * стиль места блока и пример для превью из example.php.
	 *
	 * @param array $metadata Данные block.json.
	 * @return array
	 */
	public static function metadata( array $metadata ): array {
		if ( empty( $metadata['name'] ) || ! str_starts_with( $metadata['name'], 'trust/' ) || empty( $metadata['file'] ) ) {
			return $metadata;
		}

		$dir   = dirname( $metadata['file'] );
		$times = array();
		foreach ( glob( $dir . '/*.{css,js,json}', GLOB_BRACE ) ? glob( $dir . '/*.{css,js,json}', GLOB_BRACE ) : array() as $file ) {
			$times[] = (int) filemtime( $file );
		}
		$metadata['version'] = $times ? (string) max( $times ) : TRUST_VERSION;

		// Группа в «плюсике» — из одного списка GROUPS.
		$group = self::group( basename( $dir ) );
		if ( '' !== $group ) {
			$metadata['category'] = $group;
		}

		// Общий вид места блока (assets/css/place.css) — у каждого блока темы. В конце списка: имена
		// файлов стилей блока (trust-…-style) не меняются. Порядок файлов на странице не важен —
		// общие правила места слабее своих правил блока (:where).
		$metadata['style'] = array_merge( (array) ( $metadata['style'] ?? array() ), array( 'trust-place' ) );

		// Свой файл стилей блока — сжатая копия style.min.css, как у общих стилей (Assets::file()).
		if ( Assets::minified() && is_readable( $dir . '/style.min.css' ) ) {
			$metadata['style'] = array_map( static fn( $style ) => 'file:./style.css' === $style ? 'file:./style.min.css' : $style, $metadata['style'] );
		}

		if ( is_readable( $dir . '/example.php' ) ) {
			$values = require $dir . '/example.php';
			// Вложенные блоки превью (блоки с InnerBlocks): 'inner_blocks' => array( array( имя, атрибуты, вложенные ) ).
			$inner = $values['inner_blocks'] ?? array();
			unset( $values['inner_blocks'] );
			$metadata['example'] = array(
				'attributes' => array(
					'mode' => 'preview',
					'data' => self::flatten( self::fields( basename( $dir ) ), $values ),
				),
			);
			if ( $inner ) {
				// Третий элемент — вложенные блоки этого блока (пункты списка): array( имя, атрибуты, вложенные ).
				$map                                = static function ( array $item ) use ( &$map ): array {
					$example = array(
						'name'       => $item[0],
						'attributes' => $item[1] ?? array(),
					);
					if ( ! empty( $item[2] ) ) {
						$example['innerBlocks'] = array_map( $map, $item[2] );
					}
					return $example;
				};
				$metadata['example']['innerBlocks'] = array_map( $map, $inner );
			}
		}

		return $metadata;
	}

	/**
	 * Поля блока с ключами (field_trust_block_<блок>_<поле>).
	 *
	 * @param string $name Имя блока (папка).
	 */
	public static function fields( string $name ): array {
		if ( ! isset( self::$fields[ $name ] ) ) {
			$file                  = TRUST_DIR . '/blocks/' . $name . '/fields.php';
			self::$fields[ $name ] = is_readable( $file )
				? Fields::with_keys( require $file, 'block_' . str_replace( '-', '_', $name ) )
				: array();
		}
		return self::$fields[ $name ];
	}

	/**
	 * Группы полей блоков: по одной на блок, показываются только в этом блоке.
	 */
	public static function register_fields(): void {
		foreach ( self::names() as $name ) {
			$fields = self::fields( $name );
			if ( ! $fields ) {
				continue;
			}
			$json = wp_json_file_decode( TRUST_DIR . '/blocks/' . $name . '/block.json', array( 'associative' => true ) );
			acf_add_local_field_group(
				array(
					'key'                   => 'group_trust_block_' . str_replace( '-', '_', $name ),
					'title'                 => $json['title'] ?? $name,
					'fields'                => $fields,
					'location'              => array(
						array(
							array(
								'param'    => 'block',
								'operator' => '==',
								'value'    => 'trust/' . $name,
							),
						),
					),
					'instruction_placement' => 'field',
				)
			);
		}
	}

	/**
	 * Фоны секции на выбор (поле background_field()): значение => подпись. «Лавандовый в точку» —
	 * лавандовый с узором из точек (макет bloki-uslug/2.1-drevo-uslug.html, шаг 4.19); он есть у
	 * каждого блока, где можно выбрать лавандовый фон.
	 */
	public const BACKGROUNDS = array(
		'lavender'      => 'Лавандовый',
		'lavender-dots' => 'Лавандовый в точку',
		'white'         => 'Белый',
		'violet'        => 'Фиолетовый',
	);

	/**
	 * Цвета акцента на выбор (ветки «Древа услуг», колонки «Таблицы услуг», шаг 4.19): значение =>
	 * подпись. Сами цвета — классы .tone-{значение} в main.css (--tone, --tone-bg, --tone-ink).
	 */
	public const TONES = array(
		'violet' => 'Фиолетовый',
		'blue'   => 'Синий',
		'teal'   => 'Бирюзовый',
		'amber'  => 'Оранжевый',
		'red'    => 'Красный',
	);

	/**
	 * Поле «Цвет» с цветами TONES.
	 *
	 * @param string $preset Цвет по умолчанию.
	 * @param array  $extra   Другие настройки поля (name, label, instructions, wrapper).
	 */
	public static function tone_field( string $preset, array $extra = array() ): array {
		return array_merge(
			array(
				'name'          => 'color',
				'label'         => __( 'Цвет', 'trust' ),
				'type'          => 'select',
				'choices'       => self::TONES,
				'default_value' => $preset,
				'return_format' => 'value',
			),
			$extra
		);
	}

	/**
	 * Класс цвета акцента: tone-{цвет}; неизвестный — цвет по умолчанию.
	 *
	 * @param mixed  $value   Значение поля.
	 * @param string $preset Цвет по умолчанию.
	 */
	public static function tone( $value, string $preset ): string {
		return 'tone-' . ( isset( self::TONES[ (string) $value ] ) ? (string) $value : $preset );
	}

	/**
	 * Поле «Фон секции» (переключатель) с фонами из BACKGROUNDS.
	 *
	 * @param string[] $keys    Фоны блока по порядку ('lavender-dots' добавляется сам после 'lavender').
	 * @param string   $preset Фон по умолчанию.
	 * @param array    $extra   Другие настройки поля (label, instructions, wrapper).
	 */
	public static function background_field( array $keys, string $preset, array $extra = array() ): array {
		$choices = array();
		foreach ( self::background_keys( $keys ) as $key ) {
			$choices[ $key ] = self::BACKGROUNDS[ $key ];
		}
		return array_merge(
			array(
				'name'          => 'background',
				'label'         => __( 'Фон секции', 'trust' ),
				'type'          => 'button_group',
				'choices'       => $choices,
				'default_value' => $preset,
				'return_format' => 'value',
				'wrapper'       => array( 'width' => 50 ),
			),
			$extra
		);
	}

	/**
	 * Выбранный фон блока: array( основной фон для классов блока — lavender, white, violet;
	 * классы корневой секции — trust-bg-{фон} и bg-dots у «Лавандового в точку» ).
	 *
	 * @param string[] $keys    Фоны блока (как в background_field()).
	 * @param string   $preset Фон по умолчанию.
	 * @return array{0: string, 1: string}
	 */
	public static function background( array $keys, string $preset ): array {
		$value = (string) get_field( 'background' );
		$value = in_array( $value, self::background_keys( $keys ), true ) ? $value : $preset;
		$base  = 'lavender-dots' === $value ? 'lavender' : $value;
		return array( $base, 'trust-bg-' . $base . ( 'lavender-dots' === $value ? ' bg-dots' : '' ) );
	}

	/**
	 * Фоны блока с «Лавандовым в точку» после лавандового.
	 *
	 * @param string[] $keys Фоны блока.
	 * @return string[]
	 */
	private static function background_keys( array $keys ): array {
		$out = array();
		foreach ( $keys as $key ) {
			$out[] = $key;
			if ( 'lavender' === $key && ! in_array( 'lavender-dots', $keys, true ) ) {
				$out[] = 'lavender-dots';
			}
		}
		return $out;
	}

	/**
	 * Общие поля секции (ТЗ, п. 8.1): якорь, надзаголовок, заголовок H2, вводный текст.
	 * Значения по умолчанию — из макета блока.
	 *
	 * @param array $defaults Значения по умолчанию: anchor, eyebrow, title, lead (ключ false — поля нет).
	 * @return array
	 */
	public static function section_fields( array $defaults ): array {
		$fields = array(
			array(
				'name'         => 'anchor',
				'label'        => __( 'Якорь', 'trust' ),
				'type'         => 'text',
				'placeholder'  => $defaults['anchor'] ?? '',
				'instructions' => __( 'Необязательно. Латиница, цифры и дефис, без #. Ссылка на блок: адрес страницы#якорь.', 'trust' ),
				'wrapper'      => array( 'width' => 50 ),
			),
			array(
				'name'          => 'eyebrow',
				'label'         => __( 'Надзаголовок', 'trust' ),
				'type'          => 'text',
				'default_value' => $defaults['eyebrow'] ?? '',
				'maxlength'     => 60,
				'instructions'  => __( 'Короткая строка над заголовком, до 30 символов.', 'trust' ),
				'wrapper'       => array( 'width' => 50 ),
			),
			array(
				'name'          => 'title',
				'label'         => __( 'Заголовок (H2)', 'trust' ),
				'type'          => 'text',
				'required'      => 1,
				'default_value' => $defaults['title'] ?? '',
				'maxlength'     => 120,
				'instructions'  => __( 'Заголовок секции, до 60 символов.', 'trust' ),
			),
			array(
				'name'          => 'lead',
				'label'         => __( 'Вводный текст', 'trust' ),
				'type'          => 'textarea',
				'rows'          => 2,
				'new_lines'     => '',
				'default_value' => $defaults['lead'] ?? '',
				'maxlength'     => 400,
				'instructions'  => __( 'Необязательно. 1–2 предложения под заголовком.', 'trust' ),
			),
		);

		return array_values(
			array_filter(
				$fields,
				static fn( $field ) => ! array_key_exists( $field['name'], $defaults ) || false !== $defaults[ $field['name'] ]
			)
		);
	}

	/**
	 * Шапка секции: надзаголовок, H2 и вводный текст (пустые не выводятся; всё пусто — ничего).
	 *
	 * @param string $css_class Класс обёртки (кроме section-head).
	 * @param string $title_id  id заголовка (для aria-labelledby секции).
	 */
	public static function section_head( string $css_class, string $title_id ): void {
		$eyebrow = trim( (string) get_field( 'eyebrow' ) );
		$title   = trim( (string) get_field( 'title' ) );
		$lead    = trim( (string) get_field( 'lead' ) );
		if ( '' === $eyebrow && '' === $title && '' === $lead ) {
			return;
		}
		echo '<div class="section-head ' . esc_attr( $css_class ) . '">';
		if ( '' !== $eyebrow ) {
			echo '<span class="eyebrow">' . esc_html( $eyebrow ) . '</span>';
		}
		if ( '' !== $title ) {
			echo '<h2 class="section-title" id="' . esc_attr( $title_id ) . '">' . esc_html( $title ) . '</h2>';
		}
		if ( '' !== $lead ) {
			echo '<p class="section-lead">' . esc_html( $lead ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Атрибуты корневой секции блока: id из поля «Якорь» и aria-labelledby, если есть заголовок.
	 *
	 * @param string $title_id id заголовка.
	 */
	public static function section_attrs( string $title_id ): string {
		$anchor = self::anchor( get_field( 'anchor' ) );
		$title  = trim( (string) get_field( 'title' ) );
		return ( $anchor ? ' id="' . esc_attr( $anchor ) . '"' : '' ) . ( '' !== $title ? ' aria-labelledby="' . esc_attr( $title_id ) . '"' : '' );
	}

	/**
	 * Поле «Картинка справа от заголовка» (правка заказчика): рисунок по теме блока справа от
	 * надзаголовка, заголовка и вводного текста — файл head-art.svg в папке блока.
	 */
	public static function head_art_field(): array {
		return array(
			'name'          => 'head_art',
			'label'         => __( 'Картинка справа от заголовка', 'trust' ),
			'type'          => 'true_false',
			'ui'            => 1,
			'default_value' => 1,
			'instructions'  => __( 'Рисунок по теме блока. Показывается на экранах шире 900 px, на телефоне скрыт.', 'trust' ),
		);
	}

	/**
	 * Поле «Картинка справа от заголовка» с выбором рисунка (блоки из HEAD_ARTS): список с превью
	 * рисунков (assets/js/icon-select.js), по умолчанию — первый, можно без картинки.
	 *
	 * @param string $name Имя блока.
	 */
	public static function head_art_select_field( string $name ): array {
		$choices = self::HEAD_ARTS[ $name ] ?? array();
		return array(
			'name'          => 'head_art',
			'label'         => __( 'Картинка справа от заголовка', 'trust' ),
			'type'          => 'select',
			'ui'            => 1,
			'allow_null'    => 0,
			'choices'       => $choices + array( 'none' => __( 'Без картинки', 'trust' ) ),
			'default_value' => (string) array_key_first( $choices ),
			'instructions'  => __( 'Рисунок справа от надзаголовка, заголовка и вводного текста. Показывается на экранах шире 900 px, на телефонах и планшетах скрыт — текст во всю ширину.', 'trust' ),
			'wrapper'       => array( 'class' => 'trust-icon-select trust-art-select' ),
		);
	}

	/**
	 * SVG рисунка справа от шапки: выбранный (блоки из HEAD_ARTS) или единственный head-art.svg;
	 * '' — нет файла.
	 *
	 * @param string $name Имя блока.
	 * @param string $art  Имя рисунка из HEAD_ARTS; '' — head-art.svg.
	 */
	public static function head_art_svg( string $name, string $art = '' ): string {
		$file = TRUST_DIR . '/blocks/' . $name . '/head-art' . ( '' !== $art ? '-' . sanitize_key( $art ) : '' ) . '.svg';
		return is_readable( $file ) ? trim( (string) file_get_contents( $file ) ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- файл темы.
	}

	/**
	 * Рисунок справа от шапки секции (см. head_art_field(), head_art_select_field()) — украшение,
	 * скрыт от скринридеров.
	 *
	 * @param string $name Имя блока (папка с head-art.svg или head-art-{имя}.svg).
	 */
	public static function head_art( string $name ): string {
		$on  = get_field( 'head_art' );
		$art = '';
		if ( isset( self::HEAD_ARTS[ $name ] ) ) {
			// Выбор рисунка; блок без сохранённых полей — рисунок по умолчанию.
			$art = is_string( $on ) && '' !== $on ? $on : (string) array_key_first( self::HEAD_ARTS[ $name ] );
			$svg = isset( self::HEAD_ARTS[ $name ][ $art ] ) ? self::head_art_svg( $name, $art ) : '';
		} else {
			$svg = null !== $on && ! $on ? '' : self::head_art_svg( $name );
		}
		return '' !== $svg ? '<div class="section-art"' . ( '' !== $art ? ' data-art="' . esc_attr( $art ) . '"' : '' ) . ' aria-hidden="true">' . $svg . '</div>' : '';
	}

	/**
	 * Текстовое поле блока с текстом по умолчанию (подписи форм, кнопок, сообщений).
	 *
	 * @param string $name  Имя поля.
	 * @param string $label Подпись в редакторе.
	 * @param string $value Текст по умолчанию.
	 * @param int    $max   Длина.
	 * @param string $help  Подсказка.
	 */
	public static function text_field( string $name, string $label, string $value, int $max = 80, string $help = '' ): array {
		return array(
			'name'          => $name,
			'label'         => $label,
			'type'          => 'text',
			'default_value' => $value,
			'maxlength'     => $max,
			'instructions'  => $help,
		);
	}

	/**
	 * Короткие слова (1–2 буквы: «за», «в», «на») привязаны к следующему неразрывным пробелом —
	 * заголовок переносится «Спасибо / за отзыв!», а не «Спасибо за / отзыв!».
	 *
	 * @param string $text Текст.
	 */
	public static function nbsp( string $text ): string {
		return (string) preg_replace( '/(?<=^|\s)(\p{L}{1,2})\s+(?=\S)/u', "$1\u{00A0}", $text );
	}

	/**
	 * Текст из поля блока или текст по умолчанию, если поле пустое.
	 *
	 * @param string $name     Имя поля.
	 * @param string $fallback Текст по умолчанию.
	 */
	public static function text( string $name, string $fallback ): string {
		$value = get_field( $name );
		return null === $value || '' === trim( (string) $value ) ? $fallback : trim( (string) $value );
	}

	/**
	 * Поле «Кнопки» (до $max штук): текст и адрес — поле «Ссылка» WordPress; адрес может быть
	 * якорем (#раздел), #callback-modal открывает окно «Заказать обратный звонок».
	 * Первая кнопка — основная, остальные — второстепенные.
	 *
	 * @param int  $max   Сколько кнопок можно добавить.
	 * @param bool $icon  Есть ли выбор иконки (стрелка вправо или вниз).
	 * @param bool $short Есть ли «Короткий текст» для узкого экрана.
	 */
	public static function buttons_field( int $max = 2, bool $icon = false, bool $short = false ): array {
		$sub = array(
			array(
				'name'          => 'link',
				'label'         => __( 'Текст и адрес', 'trust' ),
				'type'          => 'link',
				'return_format' => 'array',
				'required'      => 1,
			),
		);
		if ( $icon ) {
			$sub[] = array(
				'name'          => 'icon',
				'label'         => __( 'Иконка', 'trust' ),
				'type'          => 'select',
				'choices'       => array(
					''      => __( 'Без иконки', 'trust' ),
					'down'  => __( 'Стрелка вниз — к разделу этой страницы', 'trust' ),
					'right' => __( 'Стрелка вправо', 'trust' ),
				),
				'default_value' => '',
				'wrapper'       => array( 'width' => 40 ),
			);
		}
		if ( $short ) {
			$sub[] = array(
				'name'         => 'short',
				'label'        => __( 'Короткий текст', 'trust' ),
				'type'         => 'text',
				'maxlength'    => 30,
				'instructions' => __( 'Необязательно. Показывается на узком экране, если кнопки не помещаются в строку: «Вакансии» вместо «Смотреть вакансии».', 'trust' ),
				'wrapper'      => array( 'width' => 30 ),
			);
		}
		return array(
			'name'         => 'buttons',
			'label'        => __( 'Кнопки', 'trust' ),
			'type'         => 'repeater',
			'layout'       => 'table',
			'max'          => $max,
			'button_label' => __( 'Добавить кнопку', 'trust' ),
			'instructions' => __( 'Необязательно. Первая — основная, вторая — контурная. Адрес — страница, якорь раздела (#vacancies) или #callback-modal — окно «Заказать обратный звонок».', 'trust' ),
			'sub_fields'   => $sub,
		);
	}

	/**
	 * Кнопки из поля buttons_field(): <a class="btn …">.
	 *
	 * @param mixed    $rows    Значение поля.
	 * @param string[] $classes Классы кнопок по порядку (последний — для всех следующих).
	 */
	public static function buttons( $rows, array $classes ): string {
		$html = '';
		foreach ( array_values( is_array( $rows ) ? $rows : array() ) as $i => $row ) {
			$link = $row['link'] ?? null;
			if ( ! is_array( $link ) || empty( $link['url'] ) || '' === trim( (string) ( $link['title'] ?? '' ) ) ) {
				continue;
			}
			$class = $classes[ min( $i, count( $classes ) - 1 ) ];
			$text  = esc_html( $link['title'] );
			$short = trim( (string) ( $row['short'] ?? '' ) );
			if ( '' !== $short && $short !== $link['title'] ) {
				// Полный и короткий текст: какой виден — решают стили блока (узкий экран — короткий).
				$text = '<span class="btn__full">' . $text . '</span><span class="btn__short">' . esc_html( $short ) . '</span>';
			}
			$icon  = array(
				'down'  => 'arrow-down',
				'right' => 'arrow-right',
			)[ $row['icon'] ?? '' ] ?? '';
			$html .= sprintf(
				'<a class="%s" href="%s"%s>%s%s</a>',
				esc_attr( $class ),
				esc_url( $link['url'] ),
				! empty( $link['target'] ) ? ' target="_blank" rel="noopener"' : '',
				$text,
				$icon ? Icons::svg(
					$icon,
					array(
						'size'         => 18,
						'stroke_width' => 2.2,
					)
				) : ''
			);
		}
		return $html;
	}

	/**
	 * Поля «Alt» и «Декоративная картинка» к полю картинки блока (ТЗ, п. 8.1).
	 *
	 * @param array $conditional Условие показа (conditional_logic) — как у поля картинки.
	 */
	public static function image_alt_fields( array $conditional = array() ): array {
		$fields = array(
			array(
				'name'         => 'alt',
				'label'        => __( 'Alt', 'trust' ),
				'type'         => 'text',
				'maxlength'    => 200,
				'instructions' => __( 'Что изображено, 5–15 слов. Пусто — описание из медиатеки.', 'trust' ),
			),
			array(
				'name'         => 'decorative',
				'label'        => __( 'Декоративная картинка', 'trust' ),
				'type'         => 'true_false',
				'ui'           => 1,
				'instructions' => __( 'Только украшение — скринридеры её пропустят (alt="").', 'trust' ),
			),
		);
		if ( $conditional ) {
			foreach ( $fields as $i => $field ) {
				$fields[ $i ]['conditional_logic'] = $conditional;
			}
		}
		return $fields;
	}

	/**
	 * Картинка блока через wp_get_attachment_image() (srcset, sizes): alt — из поля блока,
	 * иначе из медиатеки; у декоративной — alt="".
	 *
	 * @param int    $id         ID картинки.
	 * @param string $size       Размер.
	 * @param array  $attrs      Атрибуты <img>.
	 * @param string $alt        Поле «Alt» блока.
	 * @param bool   $decorative Флажок «Декоративная картинка».
	 */
	public static function image( int $id, string $size, array $attrs = array(), string $alt = '', bool $decorative = false ): string {
		if ( ! $id ) {
			return '';
		}
		if ( $decorative ) {
			$attrs['alt'] = '';
		} elseif ( '' !== trim( $alt ) ) {
			$attrs['alt'] = trim( $alt );
		}
		return (string) wp_get_attachment_image( $id, $size, false, $attrs );
	}

	/**
	 * Описание картинки: своё (поле блока), иначе из медиатеки, иначе запасное (название, подпись).
	 *
	 * @param int    $id       ID картинки.
	 * @param string $own      Поле «Alt» блока.
	 * @param string $fallback Запасной текст.
	 */
	public static function alt_text( int $id, string $own, string $fallback ): string {
		$library = $id ? trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) : '';
		return '' !== trim( $own ) ? trim( $own ) : ( '' !== $library ? $library : trim( $fallback ) );
	}

	/**
	 * Нет описания у содержательной картинки: ни в поле «Alt» блока, ни в медиатеке.
	 *
	 * @param int    $id         ID картинки.
	 * @param string $alt        Поле «Alt» блока.
	 * @param bool   $decorative Флажок «Декоративная картинка».
	 */
	public static function image_alt_missing( int $id, string $alt = '', bool $decorative = false ): bool {
		return $id && ! $decorative && '' === trim( $alt ) && '' === trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
	}

	/**
	 * Номер рисунка блока «Картинка» — порядковый среди картинок страницы с подписью «Рис.»
	 * (без тех, у кого в поле «Номер рисунка» стоит 0). Блок находится в содержимом записи
	 * по данным полей; одинаковые блоки различаются по порядку вывода (в редакторе у них номер
	 * первого). В редакторе после правки полей блока (данные ещё не сохранены) — по картинке,
	 * иначе номер за последним; после сохранения номер уточняется.
	 *
	 * @param array      $block   Блок SCF.
	 * @param int|string $post_id ID записи.
	 */
	public static function figure_number( array $block, $post_id ): int {
		static $figures = array();
		static $used    = array();

		$post_id = (int) $post_id;
		if ( ! isset( $figures[ $post_id ] ) ) {
			$figures[ $post_id ] = array();
			$used[ $post_id ]    = array();
			if ( $post_id ) {
				self::collect_figures( parse_blocks( (string) get_post_field( 'post_content', $post_id ) ), $figures[ $post_id ] );
			}
		}
		$list = $figures[ $post_id ];
		$data = self::figure_data( (array) ( $block['data'] ?? array() ) );

		// Тот же блок, ещё не выведенный на этой странице; все выведены — содержимое выводится заново.
		if ( count( $used[ $post_id ] ) >= count( $list ) ) {
			$used[ $post_id ] = array();
		}
		$by_image = 0;
		foreach ( $list as $i => $figure ) {
			if ( isset( $used[ $post_id ][ $i ] ) ) {
				continue;
			}
			if ( $figure['data'] == $data ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- данные из редактора и из записи: числа могут прийти строками.
				$used[ $post_id ][ $i ] = true;
				return $figure['number'];
			}
			if ( ! $by_image && ! empty( $data['image'] ) && (int) ( $figure['data']['image'] ?? 0 ) === (int) $data['image'] ) {
				$by_image = $figure['number'];
			}
		}
		if ( $by_image ) {
			return $by_image;
		}
		$numbered = array_filter( wp_list_pluck( $list, 'number' ) );
		return count( $numbered ) + 1;
	}

	/**
	 * Данные полей блока «Картинка» в виде имя => значение: SCF хранит их либо так (с парами
	 * _имя => ключ поля), либо по ключам полей (field_trust_block_image_имя).
	 *
	 * @param array $data Данные блока.
	 */
	private static function figure_data( array $data ): array {
		$prefix = Fields::key( 'block_image', '' );
		$values = array();
		foreach ( $data as $key => $value ) {
			$key = (string) $key;
			if ( str_starts_with( $key, '_' ) ) {
				continue;
			}
			$values[ str_starts_with( $key, $prefix ) ? substr( $key, strlen( $prefix ) ) : $key ] = $value;
		}
		ksort( $values );
		return $values;
	}

	/**
	 * Блоки «Картинка» в порядке документа (с вложенными): данные полей и номер рисунка (0 — без «Рис.»).
	 *
	 * @param array $blocks  Разобранные блоки (parse_blocks()).
	 * @param array $figures Список, в который добавляются картинки.
	 */
	private static function collect_figures( array $blocks, array &$figures ): void {
		foreach ( $blocks as $parsed ) {
			if ( 'trust/image' === ( $parsed['blockName'] ?? '' ) ) {
				$data      = self::figure_data( (array) ( $parsed['attrs']['data'] ?? array() ) );
				$numbered  = '0' !== trim( (string) ( $data['number'] ?? '' ) );
				$count     = count( array_filter( wp_list_pluck( $figures, 'number' ) ) );
				$figures[] = array(
					'data'   => $data,
					'number' => $numbered ? $count + 1 : 0,
				);
			}
			if ( ! empty( $parsed['innerBlocks'] ) ) {
				self::collect_figures( $parsed['innerBlocks'], $figures );
			}
		}
	}

	/**
	 * Предупреждение в превью блока в редакторе (на сайте не выводится).
	 *
	 * @param string $text Текст.
	 */
	public static function editor_warning( string $text ): string {
		return '<p class="trust-block-warning" role="alert">' . esc_html( $text ) . '</p>';
	}

	/**
	 * Текст поля «Визуальный редактор» в одну строку: ссылки и выделение без абзацев
	 * (абзацы — через перенос строки). Для пунктов списков: «Коротко о главном» и т. п.
	 *
	 * @param mixed $html Значение поля.
	 */
	public static function inline( $html ): string {
		$html = trim( (string) preg_replace( '~</p>\s*<p[^>]*>~i', '<br>', (string) $html ) );
		return trim(
			wp_kses(
				$html,
				array(
					'a'      => array(
						'href'   => true,
						'target' => true,
						'rel'    => true,
					),
					'strong' => array(),
					'b'      => array(),
					'em'     => array(),
					'i'      => array(),
					'br'     => array(),
					'code'   => array(),
				)
			)
		);
	}

	/**
	 * Значение поля «Якорь», пригодное для id (или пустая строка).
	 *
	 * @param mixed $value Значение поля.
	 */
	public static function anchor( $value ): string {
		return sanitize_title( (string) $value );
	}

	/**
	 * Уникальный id элемента внутри блока (для aria-labelledby, aria-controls, полей форм): id блока
	 * и окончание; у второй и следующих одинаковых копий блока на странице — свой номер копии.
	 *
	 * @param array  $block  Блок SCF.
	 * @param string $suffix Окончание.
	 */
	public static function uid( array $block, string $suffix ): string {
		$id = (string) ( $block['id'] ?? ( $block['anchor'] ?? '' ) );
		if ( '' === $id ) {
			$id = 'b' . wp_unique_id();
		}
		foreach ( array_reverse( self::$copies ) as $copy ) {
			if ( $copy[0] === $id ) {
				$id .= $copy[1];
				break;
			}
		}
		return sanitize_html_class( $id ) . '-' . $suffix;
	}

	/**
	 * Значения полей в виде данных блока SCF: имя => значение и _имя => ключ поля,
	 * повторители — имя_0_подполе. Для превью (example.php) и демо-контента.
	 *
	 * @param array  $fields Поля с ключами.
	 * @param array  $values Значения: имя => значение, повторитель — список строк.
	 * @param string $prefix Префикс имён (для вложенных полей).
	 * @return array
	 */
	public static function flatten( array $fields, array $values, string $prefix = '' ): array {
		$data = array();

		foreach ( $fields as $field ) {
			$name = $field['name'] ?? '';
			if ( '' === $name || ! array_key_exists( $name, $values ) ) {
				continue;
			}
			$full  = $prefix . $name;
			$value = $values[ $name ];

			if ( 'repeater' === $field['type'] ) {
				$rows                = array_values( (array) $value );
				$data[ $full ]       = count( $rows );
				$data[ '_' . $full ] = $field['key'];
				foreach ( $rows as $i => $row ) {
					$data += self::flatten( $field['sub_fields'], (array) $row, $full . '_' . $i . '_' );
				}
			} elseif ( 'group' === $field['type'] ) {
				$data[ $full ]       = '';
				$data[ '_' . $full ] = $field['key'];
				$data               += self::flatten( $field['sub_fields'], (array) $value, $full . '_' );
			} else {
				$data[ $full ]       = $value;
				$data[ '_' . $full ] = $field['key'];
			}
		}

		return $data;
	}

	/**
	 * Разметка блока для содержимого записи: <!-- wp:trust/имя {…} /-->, с вложенными блоками
	 * (блоки с InnerBlocks, например «Блок с текстом») — <!-- wp:trust/имя {…} -->…<!-- /wp:trust/имя -->.
	 *
	 * @param string $name   Имя блока (папка).
	 * @param array  $values Значения полей.
	 * @param string $inner  Разметка вложенных блоков ядра или ''.
	 */
	public static function serialize( string $name, array $values, string $inner = '' ): string {
		$inner_blocks = array_values(
			array_filter(
				'' === $inner ? array() : parse_blocks( $inner ),
				static fn( array $parsed ): bool => null !== $parsed['blockName']
			)
		);
		$content      = array();
		foreach ( $inner_blocks as $i => $parsed ) {
			if ( $i ) {
				$content[] = "\n\n";
			}
			$content[] = null;
		}
		return serialize_block(
			array(
				'blockName'    => 'trust/' . $name,
				'attrs'        => array(
					'name' => 'trust/' . $name,
					'data' => self::flatten( self::fields( $name ), $values ),
					'mode' => 'preview',
				),
				'innerBlocks'  => $inner_blocks,
				'innerHTML'    => '',
				'innerContent' => $content,
			)
		);
	}
}
