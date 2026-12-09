<?php
/**
 * Текст материала → разметка блоков редактора (как сохраняет сам редактор: материал после
 * загрузки открывается и правится в админке как обычная запись).
 *
 * Стандартные элементы — блоки ядра (абзац, заголовок, список, цитата, таблица, изображение,
 * разделитель, кнопки), блоки темы «::: имя» — с полями из JSON: значения проверяются по
 * описанию полей блока (Trust\Blocks::fields()): обязательные, варианты выбора, длина, числа,
 * даты, ссылки; картинки и файлы — из пакета (Trust\Import\Media), записи сайта (отзывы, кейсы,
 * сотрудники, статьи, рубрики) — по названию или адресу. Ошибки — с номером строки файла.
 *
 * @package Trust
 */

namespace Trust\Import;

use Trust\Allowed_Blocks;
use Trust\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Преобразование материала.
 */
final class Converter {

	/**
	 * Метки «::: имя», которые не блоки темы: цитата «Важно», таблица с настройками, кнопки,
	 * текст вопроса (ответ на вопрос).
	 */
	public const SPECIAL = array( 'important', 'table', 'buttons', 'question' );

	/**
	 * Поля-оформление редактора SCF: значений нет.
	 */
	private const UI_FIELDS = array( 'message', 'accordion', 'tab' );

	/**
	 * Ошибки: array( строка, текст ).
	 *
	 * @var array<int, array{0: int, 1: string}>
	 */
	public array $errors = array();

	/**
	 * Блоки материала по порядку (для экрана проверки): системные названия.
	 *
	 * @var string[]
	 */
	public array $blocks = array();

	/**
	 * Тип материала: article, service, answer.
	 *
	 * @var string
	 */
	private string $type;

	/**
	 * Разбор Markdown (разметка внутри текста).
	 *
	 * @var Markdown
	 */
	private Markdown $md;

	/**
	 * Картинки и файлы.
	 *
	 * @var Media
	 */
	private Media $media;

	/**
	 * Блоки темы, уже поставленные (для «только один на странице»).
	 *
	 * @var array<string, int>
	 */
	private array $seen = array();

	/**
	 * Преобразование материала.
	 *
	 * @param string   $type  Тип материала.
	 * @param Markdown $md    Разбор.
	 * @param Media    $media Картинки и файлы.
	 */
	public function __construct( string $type, Markdown $md, Media $media ) {
		$this->type  = $type;
		$this->md    = $md;
		$this->media = $media;
	}

	/**
	 * Тип записи WordPress для типа материала.
	 *
	 * @param string $type Тип материала.
	 */
	public static function post_type( string $type ): string {
		return array(
			'article' => 'post',
			'service' => 'page',
			'answer'  => 'question',
		)[ $type ] ?? '';
	}

	/**
	 * Блоки темы, доступные типу материала (без «trust/»).
	 *
	 * @param string $type Тип материала.
	 * @return string[]
	 */
	public static function theme_blocks( string $type ): array {
		$list = array();
		foreach ( (array) Allowed_Blocks::for_post_type( self::post_type( $type ) ) as $name ) {
			if ( ! str_starts_with( $name, 'trust/' ) ) {
				continue;
			}
			$short = substr( $name, 6 );
			// Первые экраны и списки разделов — только на своих страницах; у услуги — свой первый экран.
			if ( Allowed_Blocks::pages_only( $name ) && 'hero-service' !== $short ) {
				continue;
			}
			if ( 'hero-service' === $short && 'service' !== $type ) {
				continue;
			}
			$list[] = $short;
		}
		return $list;
	}

	/**
	 * Разметка содержимого из узлов.
	 *
	 * @param array $nodes Узлы (Markdown::blocks()).
	 */
	public function content( array $nodes ): string {
		$parts = array();
		foreach ( $nodes as $index => $node ) {
			$html = $this->node( $node, $index );
			if ( '' !== $html ) {
				$parts[] = $html;
			}
		}
		return implode( "\n\n", $parts );
	}

	/**
	 * Разметка одного узла.
	 *
	 * @param array $node  Узел.
	 * @param int   $index Порядковый номер (первый блок услуги — первый экран).
	 */
	private function node( array $node, int $index = -1 ): string {
		$line = (int) ( $node['line'] ?? 0 );
		switch ( $node['type'] ) {
			case 'h':
				if ( 1 === $node['level'] ) {
					$this->error( $line, __( 'заголовок «# …» (H1) — только один, в начале материала', 'trust' ) );
					return '';
				}
				if ( 'answer' === $this->type && 2 === $node['level'] ) {
					$this->error( $line, __( 'в ответе на вопрос разделы — «### …» (H3): H2 «Ответ специалиста» выводит сайт', 'trust' ) );
				}
				$this->blocks[] = 'h' . $node['level'];
				return self::heading( $node['level'], $this->md->inline( $node['text'], $line ) );
			case 'p':
				$this->blocks[] = 'p';
				return self::paragraph( $this->md->inline( $node['text'], $line ) );
			case 'list':
				$this->blocks[] = $node['ordered'] ? 'ol' : 'ul';
				return $this->listing( $node, $line );
			case 'quote':
				$this->blocks[] = 'blockquote';
				return $this->quote( $node['paragraphs'], '', $line );
			case 'table':
				$this->blocks[] = 'table';
				return $this->table( $node, array(), $line );
			case 'img':
				$this->blocks[] = 'img';
				return $this->image( $node['file'], $node['alt'], $node['caption'], $line );
			case 'hr':
				$this->blocks[] = 'hr';
				return "<!-- wp:separator -->\n<hr class=\"wp-block-separator has-alpha-channel-opacity\"/>\n<!-- /wp:separator -->";
			case 'block':
				return $this->fence( $node, $index );
		}
		return '';
	}

	/**
	 * Заголовок H2–H4.
	 *
	 * @param int    $level Уровень.
	 * @param string $html  Текст (HTML).
	 */
	public static function heading( int $level, string $html ): string {
		$attrs = 2 === $level ? '' : ' {"level":' . $level . '}';
		return "<!-- wp:heading{$attrs} -->\n<h{$level} class=\"wp-block-heading\">{$html}</h{$level}>\n<!-- /wp:heading -->";
	}

	/**
	 * Абзац.
	 *
	 * @param string $html Текст (HTML).
	 */
	public static function paragraph( string $html ): string {
		return "<!-- wp:paragraph -->\n<p>{$html}</p>\n<!-- /wp:paragraph -->";
	}

	/**
	 * Список (с вложенными).
	 *
	 * @param array $node Узел списка.
	 * @param int   $line Строка.
	 */
	private function listing( array $node, int $line ): string {
		$attrs = array();
		if ( $node['ordered'] ) {
			$attrs['ordered'] = true;
			if ( 1 !== (int) $node['start'] ) {
				$attrs['start'] = (int) $node['start'];
			}
		}
		$tag   = $node['ordered'] ? 'ol' : 'ul';
		$start = isset( $attrs['start'] ) ? ' start="' . (int) $attrs['start'] . '"' : '';
		$items = '';
		foreach ( $node['items'] as $item ) {
			$inner = $this->md->inline( $item['text'], $line );
			foreach ( $item['children'] as $child ) {
				$inner .= $this->listing( $child, $line );
			}
			$items .= "<!-- wp:list-item -->\n<li>{$inner}</li>\n<!-- /wp:list-item -->";
		}
		$json = $attrs ? ' ' . wp_json_encode( $attrs ) : '';
		return "<!-- wp:list{$json} -->\n<{$tag}{$start} class=\"wp-block-list\">{$items}</{$tag}>\n<!-- /wp:list -->";
	}

	/**
	 * Цитата: обычная или «Важно».
	 *
	 * @param string[] $paragraphs Абзацы (Markdown).
	 * @param string   $style      Стиль ('' или important).
	 * @param int      $line       Строка.
	 */
	private function quote( array $paragraphs, string $style, int $line ): string {
		$inner = '';
		foreach ( $paragraphs as $paragraph ) {
			$inner .= self::paragraph( $this->md->inline( $paragraph, $line ) );
		}
		if ( '' === $inner ) {
			$this->error( $line, __( 'пустая цитата', 'trust' ) );
		}
		if ( '' === $style ) {
			return "<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\">{$inner}</blockquote>\n<!-- /wp:quote -->";
		}
		return "<!-- wp:quote {\"className\":\"is-style-{$style}\"} -->\n<blockquote class=\"wp-block-quote is-style-{$style}\">{$inner}</blockquote>\n<!-- /wp:quote -->";
	}

	/**
	 * Таблица: первая строка — заголовки; «row_headers» — первая колонка тоже заголовки; подпись.
	 *
	 * @param array $node    Узел таблицы.
	 * @param array $options Настройки (row_headers, caption).
	 * @param int   $line    Строка.
	 */
	private function table( array $node, array $options, int $line ): string {
		$row_headers = ! empty( $options['row_headers'] );
		$attrs       = array( 'hasFixedLayout' => false );
		$class       = 'wp-block-table';
		if ( $row_headers ) {
			$attrs['className'] = 'is-style-row-headers';
			$class             .= ' is-style-row-headers';
		}
		$cell = fn( $text ) => $this->md->inline( $text, $line );
		$html = '<thead><tr>' . implode( '', array_map( static fn( $c ) => '<th>' . $cell( $c ) . '</th>', $node['head'] ) ) . '</tr></thead><tbody>';
		foreach ( $node['body'] as $row ) {
			$html .= '<tr>' . implode( '', array_map( static fn( $c ) => '<td>' . $cell( $c ) . '</td>', $row ) ) . '</tr>';
		}
		$html   .= '</tbody>';
		$caption = trim( (string) ( $options['caption'] ?? '' ) );
		$caption = '' !== $caption ? '<figcaption class="wp-element-caption">' . $this->md->inline( $caption, $line ) . '</figcaption>' : '';
		return '<!-- wp:table ' . wp_json_encode( $attrs ) . " -->\n<figure class=\"{$class}\"><table>{$html}</table>{$caption}</figure>\n<!-- /wp:table -->";
	}

	/**
	 * Изображение в тексте (блок ядра) с подписью.
	 *
	 * @param string $file    Имя файла.
	 * @param string $alt     Описание.
	 * @param string $caption Подпись (Markdown).
	 * @param int    $line    Строка.
	 */
	private function image( string $file, string $alt, string $caption, int $line ): string {
		$alt = '' !== trim( $alt ) ? $alt : Media::alt_from_name( $file );
		$id  = $this->media->image( $file, $alt, $line );
		if ( ! $id ) {
			return '';
		}
		$size  = $this->media->size_slug( $id );
		$url   = $this->media->url( $id, $size );
		$attrs = wp_json_encode(
			array(
				'id'              => $id,
				'sizeSlug'        => $size,
				'linkDestination' => 'none',
			)
		);
		$cap   = '' !== trim( $caption ) ? '<figcaption class="wp-element-caption">' . $this->md->inline( $caption, $line ) . '</figcaption>' : '';
		return "<!-- wp:image {$attrs} -->\n<figure class=\"wp-block-image size-{$size}\"><img src=\"" . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . "\" class=\"wp-image-{$id}\"/>{$cap}</figure>\n<!-- /wp:image -->";
	}

	/**
	 * Блок «::: имя»: особые метки или блок темы.
	 *
	 * @param array $node  Узел.
	 * @param int   $index Порядковый номер в материале.
	 */
	private function fence( array $node, int $index ): string {
		$name = $node['name'];
		$line = $node['line'];
		$data = $node['data'];
		if ( 'important' === $name ) {
			$this->blocks[] = 'important';
			$paragraphs     = array_values( array_filter( array_map( 'trim', (array) preg_split( '/\n\s*\n/', trim( implode( "\n", $node['inner'] ) ) ) ), 'strlen' ) );
			return $this->quote( $paragraphs, 'important', $line );
		}
		if ( 'table' === $name ) {
			$this->blocks[] = 'table';
			$this->only_keys( $data, array( 'caption', 'row_headers' ), $name, $line );
			$tables = array_values( array_filter( $this->md->blocks( $node['inner'], $node['from'] ), static fn( $n ) => 'table' === $n['type'] ) );
			if ( 1 !== count( $tables ) ) {
				$this->error( $line, __( 'внутри «::: table» должна быть одна таблица', 'trust' ) );
				return '';
			}
			return $this->table( $tables[0], $data, $line );
		}
		if ( 'buttons' === $name ) {
			return $this->buttons( $data, $line );
		}
		if ( 'question' === $name ) {
			if ( 'answer' !== $this->type ) {
				$this->error( $line, __( '«::: question» — только в ответе на вопрос', 'trust' ) );
			}
			return '';
		}
		return $this->theme_block( $node, $index );
	}

	/**
	 * Кнопки (только на странице): JSON {"buttons": [{"text": …, "url": …}]}.
	 *
	 * @param array $data Поля.
	 * @param int   $line Строка.
	 */
	private function buttons( array $data, int $line ): string {
		if ( 'service' !== $this->type ) {
			$this->error( $line, __( 'кнопки «::: buttons» — только на странице услуги', 'trust' ) );
			return '';
		}
		$this->blocks[] = 'buttons';
		$this->only_keys( $data, array( 'buttons' ), 'buttons', $line );
		$inner = '';
		foreach ( (array) ( $data['buttons'] ?? array() ) as $k => $button ) {
			$text = trim( (string) ( $button['text'] ?? '' ) );
			$url  = $this->link_url( (string) ( $button['url'] ?? '' ), 'buttons[' . $k . '].url', $line );
			if ( '' === $text ) {
				/* translators: %d: номер кнопки. */
				$this->error( $line, sprintf( __( 'у кнопки %d нет текста («text»)', 'trust' ), $k + 1 ) );
			}
			$inner .= "<!-- wp:button -->\n<div class=\"wp-block-button\"><a class=\"wp-block-button__link wp-element-button\" href=\"" . esc_url( $url ) . '">' . Markdown::esc( $text ) . "</a></div>\n<!-- /wp:button -->";
		}
		if ( '' === $inner ) {
			$this->error( $line, __( 'в «::: buttons» нет кнопок', 'trust' ) );
		}
		return "<!-- wp:buttons -->\n<div class=\"wp-block-buttons\">{$inner}</div>\n<!-- /wp:buttons -->";
	}

	/**
	 * Блок темы: поля из JSON, вложенный текст (у блоков, которые его принимают).
	 *
	 * @param array $node  Узел.
	 * @param int   $index Порядковый номер в материале.
	 */
	private function theme_block( array $node, int $index ): string {
		$name = $node['name'];
		$line = $node['line'];
		if ( ! in_array( $name, self::theme_blocks( $this->type ), true ) ) {
			$known = in_array( $name, Blocks::names(), true );
			$this->error(
				$line,
				$known
					/* translators: %s: имя блока. */
					? sprintf( __( 'блок «%s» нельзя поставить в этот тип материала', 'trust' ), $name )
					/* translators: %s: имя блока. */
					: sprintf( __( 'неизвестный блок «%s» (список блоков — в инструкции)', 'trust' ), $name )
			);
			return '';
		}
		if ( 'hero-service' === $name && 0 !== $index ) {
			$this->error( $line, __( 'первый экран услуги «hero-service» — первым блоком, сразу после «# H1»', 'trust' ) );
		}
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( 'trust/' . $name );
		if ( $type && false === ( $type->supports['multiple'] ?? true ) && ! empty( $this->seen[ $name ] ) ) {
			/* translators: %s: имя блока. */
			$this->error( $line, sprintf( __( 'блок «%s» — только один на странице', 'trust' ), $name ) );
		}
		$this->seen[ $name ] = ( $this->seen[ $name ] ?? 0 ) + 1;
		$this->blocks[]      = $name;
		$values              = $this->fields( Blocks::fields( $name ), $node['data'], $name . ': ', $line );
		$inner               = '';
		$text                = trim( implode( "\n", $node['inner'] ) );
		$allowed             = self::inner_blocks( $name );
		if ( '' !== $text ) {
			if ( ! $allowed ) {
				/* translators: %s: имя блока. */
				$this->error( $line, sprintf( __( 'в блоке «%s» после JSON не должно быть текста (все данные — в полях JSON)', 'trust' ), $name ) );
			} else {
				$parts = array();
				foreach ( $this->md->blocks( $node['inner'], $node['from'] ) as $child ) {
					$kind = array(
						'p'     => 'core/paragraph',
						'list'  => 'core/list',
						'h'     => 'core/heading',
						'quote' => 'core/quote',
						'table' => 'core/table',
						'img'   => 'core/image',
						'hr'    => 'core/separator',
					)[ $child['type'] ] ?? '';
					if ( ! in_array( $kind, $allowed, true ) ) {
						/* translators: %s: имя блока. */
						$this->error( (int) ( $child['line'] ?? $line ), sprintf( __( 'внутри блока «%s» такого элемента быть не может', 'trust' ), $name ) );
						continue;
					}
					$count        = count( $this->blocks );
					$parts[]      = $this->node( $child );
					$this->blocks = array_slice( $this->blocks, 0, $count );
				}
				$inner = implode( "\n\n", $parts );
			}
		}
		return Blocks::serialize( $name, $values, $inner );
	}

	/**
	 * Блоки ядра, которые принимает блок темы внутрь (у блока без InnerBlocks — пусто).
	 *
	 * @param string $name Блок.
	 * @return string[]
	 */
	public static function inner_blocks( string $name ): array {
		$render = TRUST_DIR . '/blocks/' . $name . '/render.php';
		$code   = is_readable( $render ) ? (string) file_get_contents( $render ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- файл темы.
		if ( ! str_contains( $code, '<InnerBlocks' ) ) {
			return array();
		}
		if ( 'text' === $name ) {
			return array_values( array_filter( Blocks::TEXT_BLOCKS, static fn( $b ) => str_starts_with( $b, 'core/' ) ) );
		}
		if ( preg_match( '/allowedBlocks="<\?php echo esc_attr\( wp_json_encode\( array\(([^)]*)\)/', $code, $m ) ) {
			preg_match_all( "/'([a-z\/-]+)'/", $m[1], $list );
			return $list[1];
		}
		return array( 'core/paragraph', 'core/list' );
	}

	/**
	 * Значения полей блока (или группы, строки повторителя) по описанию полей.
	 *
	 * @param array  $fields Описание полей.
	 * @param mixed  $data   Значения из JSON.
	 * @param string $path   Путь для ошибок («faq: questions[2].»).
	 * @param int    $line   Строка.
	 * @return array
	 */
	public function fields( array $fields, $data, string $path, int $line ): array {
		if ( ! is_array( $data ) || ( $data && array_is_list( $data ) ) ) {
			/* translators: %s: путь поля. */
			$this->error( $line, sprintf( __( '%s ожидается объект JSON { … }', 'trust' ), rtrim( $path, ': .' ) ) );
			return array();
		}
		$names = array();
		foreach ( $fields as $field ) {
			if ( ! in_array( $field['type'], self::UI_FIELDS, true ) ) {
				$names[] = $field['name'];
			}
		}
		foreach ( array_keys( $data ) as $key ) {
			if ( ! in_array( (string) $key, $names, true ) ) {
				/* translators: 1: путь, 2: поле, 3: список полей. */
				$this->error( $line, sprintf( __( '%1$sнет поля «%2$s» (есть: %3$s)', 'trust' ), $path, $key, implode( ', ', $names ) ) );
			}
		}
		$out = array();
		foreach ( $fields as $field ) {
			if ( in_array( $field['type'], self::UI_FIELDS, true ) ) {
				continue;
			}
			$name = $field['name'];
			$here = $path . $name;
			$has  = array_key_exists( $name, $data ) && ! self::blank( $data[ $name ] );
			if ( ! $has ) {
				// Обязательное поле со значением по умолчанию заполнит сам блок (как в редакторе).
				if ( ! empty( $field['required'] ) && self::blank( $field['default_value'] ?? '' ) && self::visible( $field, $data, $fields ) ) {
					/* translators: %s: путь поля. */
					$this->error( $line, sprintf( __( '%s — обязательное поле', 'trust' ), $here ) );
				}
				continue;
			}
			$value        = $this->value( $field, $data[ $name ], $here, $line );
			$out[ $name ] = $value;
			// Свои проверки темы (например, сумма процентов «Главной диаграммы»).
			$valid = apply_filters( 'acf/validate_value/key=' . ( $field['key'] ?? '' ), true, $value, $field, $here ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- фильтр SCF.
			if ( is_string( $valid ) && '' !== $valid ) {
				$this->error( $line, $here . ': ' . $valid );
			}
		}
		return $out;
	}

	/**
	 * Значение поля по его типу.
	 *
	 * @param array  $field Поле.
	 * @param mixed  $value Значение из JSON.
	 * @param string $path  Путь для ошибок.
	 * @param int    $line  Строка.
	 * @return mixed
	 */
	private function value( array $field, $value, string $path, int $line ) {
		$type = $field['type'];
		switch ( $type ) {
			case 'text':
			case 'textarea':
			case 'email':
				$text = $this->scalar( $value, $path, $line );
				if ( ! empty( $field['maxlength'] ) && mb_strlen( $text ) > (int) $field['maxlength'] ) {
					/* translators: 1: путь, 2: знаков. */
					$this->error( $line, sprintf( __( '%1$s — длиннее %2$d знаков', 'trust' ), $path, (int) $field['maxlength'] ) );
				}
				if ( 'email' === $type && ! is_email( $text ) ) {
					/* translators: %s: путь. */
					$this->error( $line, sprintf( __( '%s — неверный email', 'trust' ), $path ) );
				}
				return $text;
			case 'wysiwyg':
				return $this->md->rich( $this->scalar( $value, $path, $line ), $line );
			case 'url':
				$url = $this->scalar( $value, $path, $line );
				if ( ! preg_match( '~^(https?://|#)~i', $url ) ) {
					/* translators: %s: путь. */
					$this->error( $line, sprintf( __( '%s — адрес должен начинаться с https:// или http:// (или «#» — пока без ссылки)', 'trust' ), $path ) );
				}
				return $url;
			case 'number':
				if ( ! is_numeric( $value ) ) {
					/* translators: %s: путь. */
					$this->error( $line, sprintf( __( '%s — нужно число', 'trust' ), $path ) );
					return 0;
				}
				$number = $value + 0;
				if ( ( isset( $field['min'] ) && '' !== $field['min'] && $number < $field['min'] ) || ( isset( $field['max'] ) && '' !== $field['max'] && $number > $field['max'] ) ) {
					/* translators: 1: путь, 2: от, 3: до. */
					$this->error( $line, sprintf( __( '%1$s — число от %2$s до %3$s', 'trust' ), $path, $field['min'] ?? '…', $field['max'] ?? '…' ) );
				}
				return $number;
			case 'true_false':
				if ( is_bool( $value ) || in_array( $value, array( 0, 1, '0', '1' ), true ) ) {
					return $value ? 1 : 0;
				}
				/* translators: %s: путь. */
				$this->error( $line, sprintf( __( '%s — true или false', 'trust' ), $path ) );
				return 0;
			case 'select':
			case 'radio':
			case 'button_group':
			case 'checkbox':
				return $this->choice( $field, $value, $path, $line );
			case 'date_picker':
				$text = $this->scalar( $value, $path, $line );
				if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $text, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
					return $m[1] . $m[2] . $m[3];
				}
				if ( preg_match( '/^(\d{2})\.(\d{2})\.(\d{4})$/', $text, $m ) && checkdate( (int) $m[2], (int) $m[1], (int) $m[3] ) ) {
					return $m[3] . $m[2] . $m[1];
				}
				/* translators: %s: путь. */
				$this->error( $line, sprintf( __( '%s — дата в виде ГГГГ-ММ-ДД', 'trust' ), $path ) );
				return '';
			case 'link':
				return $this->link( $value, $path, $line );
			case 'page_link':
				$url = $this->scalar( $value, $path, $line );
				// Якорь («#» — пока без ссылки) и внешний адрес — как есть, адрес сайта — страницей.
				if ( str_starts_with( $url, '#' ) || ( preg_match( '~^https?://~i', $url ) && ! str_starts_with( $url, home_url() ) ) ) {
					return $url;
				}
				return $this->page( $url, $path, $line );
			case 'image':
				return $this->image_field( $field, $value, $path, $line );
			case 'file':
				$name = $this->scalar( $value, $path, $line );
				// Файл блока «Файл для скачивания» скачивается как есть (картинка — без WebP).
				return $this->media->file( $name, $line, self::mime_list( $field ), \Trust\Files::FIELD === ( $field['key'] ?? '' ) );
			case 'repeater':
				if ( ! is_array( $value ) || ! array_is_list( $value ) ) {
					/* translators: %s: путь. */
					$this->error( $line, sprintf( __( '%s — ожидается список [ { … }, { … } ]', 'trust' ), $path ) );
					return array();
				}
				$min = (int) ( $field['min'] ?? 0 );
				$max = (int) ( $field['max'] ?? 0 );
				if ( count( $value ) < $min || ( $max && count( $value ) > $max ) ) {
					/* translators: 1: путь, 2: от, 3: до. */
					$this->error( $line, sprintf( __( '%1$s — строк от %2$d до %3$s', 'trust' ), $path, $min, $max ? (string) $max : '…' ) );
				}
				$rows = array();
				foreach ( $value as $i => $row ) {
					$rows[] = $this->fields( $field['sub_fields'], $row, $path . '[' . ( $i + 1 ) . '].', $line );
				}
				return $rows;
			case 'group':
				return $this->fields( $field['sub_fields'], $value, $path . '.', $line );
			case 'taxonomy':
				return $this->terms( $field, $value, $path, $line );
			case 'relationship':
			case 'post_object':
				return $this->posts( $field, $value, $path, $line );
		}
		/* translators: 1: путь, 2: тип поля. */
		$this->error( $line, sprintf( __( '%1$s — поле типа «%2$s» при импорте не заполняется', 'trust' ), $path, $type ) );
		return null;
	}

	/**
	 * Строка из значения JSON (числа — строкой).
	 *
	 * @param mixed  $value Значение.
	 * @param string $path  Путь.
	 * @param int    $line  Строка.
	 */
	private function scalar( $value, string $path, int $line ): string {
		if ( is_string( $value ) || is_int( $value ) || is_float( $value ) ) {
			return (string) $value;
		}
		/* translators: %s: путь. */
		$this->error( $line, sprintf( __( '%s — ожидается текст', 'trust' ), $path ) );
		return '';
	}

	/**
	 * Выбор из вариантов: значение или подпись варианта (несколько — списком).
	 *
	 * @param array  $field Поле.
	 * @param mixed  $value Значение.
	 * @param string $path  Путь.
	 * @param int    $line  Строка.
	 * @return mixed
	 */
	private function choice( array $field, $value, string $path, int $line ) {
		$choices  = self::flat_choices( (array) ( $field['choices'] ?? array() ) );
		$multiple = 'checkbox' === $field['type'] || ! empty( $field['multiple'] );
		$list     = $multiple ? (array) $value : array( $value );
		$out      = array();
		foreach ( $list as $item ) {
			$item  = is_bool( $item ) ? ( $item ? '1' : '0' ) : (string) $item;
			$found = null;
			foreach ( $choices as $key => $label ) {
				if ( (string) $key === $item || mb_strtolower( trim( wp_strip_all_tags( (string) $label ) ) ) === mb_strtolower( trim( $item ) ) ) {
					$found = (string) $key;
					break;
				}
			}
			if ( null === $found ) {
				/* translators: 1: путь, 2: значение, 3: варианты. */
				$this->error( $line, sprintf( __( '%1$s — нет варианта «%2$s» (можно: %3$s)', 'trust' ), $path, $item, implode( ', ', array_slice( array_keys( $choices ), 0, 40 ) ) . ( count( $choices ) > 40 ? '…' : '' ) ) );
				continue;
			}
			$out[] = $found;
		}
		return $multiple ? $out : ( $out[0] ?? '' );
	}

	/**
	 * Варианты без групп (у выбора иконки варианты сгруппированы).
	 *
	 * @param array $choices Варианты.
	 * @return array<string, string>
	 */
	public static function flat_choices( array $choices ): array {
		$flat = array();
		foreach ( $choices as $key => $label ) {
			if ( is_array( $label ) ) {
				$flat += self::flat_choices( $label );
			} else {
				$flat[ (string) $key ] = (string) $label;
			}
		}
		return $flat;
	}

	/**
	 * Ссылка (поле «Ссылка»): адрес строкой или {"text", "url", "new_tab"}.
	 *
	 * @param mixed  $value Значение.
	 * @param string $path  Путь.
	 * @param int    $line  Строка.
	 * @return array{title: string, url: string, target: string}
	 */
	private function link( $value, string $path, int $line ): array {
		if ( is_string( $value ) ) {
			$value = array( 'url' => $value );
		}
		if ( ! is_array( $value ) ) {
			/* translators: %s: путь. */
			$this->error( $line, sprintf( __( '%s — ссылка: адрес или { "text": …, "url": … }', 'trust' ), $path ) );
			return array(
				'title'  => '',
				'url'    => '',
				'target' => '',
			);
		}
		$this->only_keys( $value, array( 'text', 'url', 'new_tab' ), $path, $line );
		return array(
			'title'  => (string) ( $value['text'] ?? '' ),
			'url'    => $this->link_url( (string) ( $value['url'] ?? '' ), $path . '.url', $line ),
			'target' => ! empty( $value['new_tab'] ) ? '_blank' : '',
		);
	}

	/**
	 * Адрес ссылки: https://, http://, mailto:, tel:, адрес сайта от «/» или якорь «#…»
	 * (#callback-modal — окно «Заказать обратный звонок»).
	 *
	 * @param string $url  Адрес.
	 * @param string $path Путь.
	 * @param int    $line Строка.
	 */
	private function link_url( string $url, string $path, int $line ): string {
		$url = trim( $url );
		if ( '' === $url || ! preg_match( '~^(https?://|mailto:|tel:|/|#)~i', $url ) ) {
			/* translators: 1: путь, 2: адрес. */
			$this->error( $line, sprintf( __( '%1$s — адрес «%2$s» должен начинаться с https://, http://, mailto:, tel:, «/» или «#»', 'trust' ), $path, $url ) );
		}
		return $url;
	}

	/**
	 * Страница сайта по адресу («/seo/audit/» или полный адрес сайта) — ID.
	 *
	 * @param string $url  Адрес.
	 * @param string $path Путь.
	 * @param int    $line Строка.
	 */
	private function page( string $url, string $path, int $line ): int {
		$id = url_to_postid( str_starts_with( $url, '/' ) ? home_url( $url ) : $url );
		if ( ! $id ) {
			$page = get_page_by_path( trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' ) );
			$id   = $page ? $page->ID : 0;
		}
		if ( ! $id ) {
			/* translators: 1: путь, 2: адрес. */
			$this->error( $line, sprintf( __( '%1$s — страница «%2$s» на сайте не найдена', 'trust' ), $path, $url ) );
		}
		return (int) $id;
	}

	/**
	 * Картинка в поле: имя файла или {"file": …, "alt": …}.
	 *
	 * @param array  $field Поле.
	 * @param mixed  $value Значение.
	 * @param string $path  Путь.
	 * @param int    $line  Строка.
	 */
	private function image_field( array $field, $value, string $path, int $line ): int {
		$alt = '';
		if ( is_array( $value ) ) {
			$this->only_keys( $value, array( 'file', 'alt' ), $path, $line );
			$alt   = (string) ( $value['alt'] ?? '' );
			$value = $value['file'] ?? '';
		}
		$name = $this->scalar( $value, $path, $line );
		if ( '' === $name ) {
			return 0;
		}
		$types = self::mime_list( $field );
		return $this->media->image( $name, $alt, $line, $types ? array_values( array_unique( array_merge( $types, array( 'svg' ) ) ) ) : array() );
	}

	/**
	 * Разрешённые расширения поля (настройка «mime_types»).
	 *
	 * @param array $field Поле.
	 * @return string[]
	 */
	private static function mime_list( array $field ): array {
		$list = array_filter( array_map( static fn( $e ) => strtolower( trim( $e, " .\t" ) ), explode( ',', (string) ( $field['mime_types'] ?? '' ) ) ) );
		return array_values( $list );
	}

	/**
	 * Термины (рубрики, услуги…) по названию или ярлыку — ID.
	 *
	 * @param array  $field Поле.
	 * @param mixed  $value Значение.
	 * @param string $path  Путь.
	 * @param int    $line  Строка.
	 * @return int|int[]
	 */
	private function terms( array $field, $value, string $path, int $line ) {
		$multiple = in_array( $field['field_type'] ?? 'select', array( 'checkbox', 'multi_select' ), true );
		$out      = array();
		foreach ( (array) $value as $item ) {
			$item = trim( (string) $item );
			$term = get_term_by( 'name', $item, $field['taxonomy'] );
			$term = $term ? $term : get_term_by( 'slug', sanitize_title( $item ), $field['taxonomy'] );
			if ( ! $term ) {
				/* translators: 1: путь, 2: название. */
				$this->error( $line, sprintf( __( '%1$s — «%2$s» на сайте нет', 'trust' ), $path, $item ) );
				continue;
			}
			$out[] = (int) $term->term_id;
		}
		return $multiple ? $out : (int) ( $out[0] ?? 0 );
	}

	/**
	 * Записи сайта (отзывы, кейсы, сотрудники, статьи) по названию или адресу — ID.
	 *
	 * @param array  $field Поле.
	 * @param mixed  $value Значение.
	 * @param string $path  Путь.
	 * @param int    $line  Строка.
	 * @return int|int[]
	 */
	private function posts( array $field, $value, string $path, int $line ) {
		$types    = (array) ( $field['post_type'] ?? array() );
		$multiple = 'relationship' === $field['type'] || ! empty( $field['multiple'] );
		$out      = array();
		foreach ( (array) $value as $item ) {
			$item = trim( (string) $item );
			$id   = 0;
			if ( preg_match( '~^(https?://|/)~', $item ) ) {
				$id = url_to_postid( str_starts_with( $item, '/' ) ? home_url( $item ) : $item );
			}
			if ( ! $id ) {
				$found = get_posts(
					array(
						'post_type'      => $types ? $types : 'any',
						'post_status'    => 'publish',
						'title'          => $item,
						'posts_per_page' => 2,
						'fields'         => 'ids',
					)
				);
				$id    = (int) ( $found[0] ?? 0 );
			}
			if ( ! $id ) {
				$found = get_posts(
					array(
						'post_type'      => $types ? $types : 'any',
						'post_status'    => 'publish',
						'name'           => sanitize_title( $item ),
						'posts_per_page' => 1,
						'fields'         => 'ids',
					)
				);
				$id    = (int) ( $found[0] ?? 0 );
			}
			if ( ! $id || ( $types && ! in_array( get_post_type( $id ), $types, true ) ) ) {
				/* translators: 1: путь, 2: название. */
				$this->error( $line, sprintf( __( '%1$s — «%2$s» на сайте не найдено (название или адрес записи)', 'trust' ), $path, $item ) );
				continue;
			}
			$out[] = $id;
		}
		if ( $multiple ) {
			$max = (int) ( $field['max'] ?? 0 );
			if ( $max && count( $out ) > $max ) {
				/* translators: 1: путь, 2: число. */
				$this->error( $line, sprintf( __( '%1$s — не больше %2$d', 'trust' ), $path, $max ) );
			}
			return $out;
		}
		return (int) ( $out[0] ?? 0 );
	}

	/**
	 * Показано ли поле (условия SCF «показать, если…» по соседним полям).
	 *
	 * @param array $field  Поле.
	 * @param array $data   Значения соседей (из JSON).
	 * @param array $fields Соседние поля.
	 */
	private static function visible( array $field, array $data, array $fields ): bool {
		$logic = $field['conditional_logic'] ?? array();
		if ( ! is_array( $logic ) || ! $logic ) {
			return true;
		}
		$by_key = array();
		foreach ( $fields as $sibling ) {
			$by_key[ $sibling['key'] ?? '' ] = $sibling;
		}
		foreach ( $logic as $group ) {
			$all = true;
			foreach ( (array) $group as $rule ) {
				$sibling = $by_key[ $rule['field'] ?? '' ] ?? null;
				$current = $sibling ? ( $data[ $sibling['name'] ] ?? ( $sibling['default_value'] ?? '' ) ) : '';
				$current = is_bool( $current ) ? ( $current ? '1' : '0' ) : ( is_array( $current ) ? $current : (string) $current );
				$want    = (string) ( $rule['value'] ?? '' );
				switch ( $rule['operator'] ?? '==' ) {
					case '!=':
						$ok = is_array( $current ) ? ! in_array( $want, $current, true ) : $current !== $want;
						break;
					case '==empty':
						$ok = self::blank( $current );
						break;
					case '!=empty':
						$ok = ! self::blank( $current );
						break;
					case '==contains':
						$ok = is_array( $current ) ? in_array( $want, $current, true ) : str_contains( $current, $want );
						break;
					default:
						$ok = is_array( $current ) ? in_array( $want, $current, true ) : $current === $want;
				}
				$all = $all && $ok;
			}
			if ( $all ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Пустое ли значение.
	 *
	 * @param mixed $value Значение.
	 */
	private static function blank( $value ): bool {
		return null === $value || '' === $value || array() === $value;
	}

	/**
	 * Лишние ключи объекта — ошибка.
	 *
	 * @param array    $data Объект.
	 * @param string[] $keys Разрешённые ключи.
	 * @param string   $path Путь.
	 * @param int      $line Строка.
	 */
	private function only_keys( array $data, array $keys, string $path, int $line ): void {
		foreach ( array_keys( $data ) as $key ) {
			if ( ! in_array( (string) $key, $keys, true ) ) {
				/* translators: 1: путь, 2: ключ, 3: список. */
				$this->error( $line, sprintf( __( '%1$s — нет ключа «%2$s» (есть: %3$s)', 'trust' ), $path, $key, implode( ', ', $keys ) ) );
			}
		}
	}

	/**
	 * Запоминает ошибку.
	 *
	 * @param int    $line Строка.
	 * @param string $text Текст.
	 */
	private function error( int $line, string $text ): void {
		$this->errors[] = array( $line, $text );
	}
}
