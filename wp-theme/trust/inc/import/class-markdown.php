<?php
/**
 * Разбор файла материала (Markdown с метками блоков — формат описан в import/instrukciya.md).
 *
 * Шапка «--- ключ: значение ---», «# H1», «## / ### / ####» — заголовки, абзацы (перенос строки
 * внутри абзаца сохраняется), списки «- » и «1. » (вложенные — отступом), «> » — цитата,
 * таблицы «| … |», «![описание](файл "подпись")» — картинка, «---» — разделитель, «::: имя» … «:::» —
 * блок (сначала JSON с полями, дальше — вложенный текст, если блок его принимает),
 * «<!-- … -->» — комментарий. Внутри текста — **жирный**, *курсив*, [ссылка](адрес), `код`;
 * «\» перед знаком разметки — сам знак. Текст не меняется: разметка только превращается в HTML.
 *
 * @package Trust
 */

namespace Trust\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Разбор Markdown.
 */
final class Markdown {

	/**
	 * Знаки, которые можно экранировать «\».
	 */
	private const ESCAPABLE = '\\`*_[](){}#+-.!|>~:"';

	/**
	 * Ошибки разбора: array( строка, текст ).
	 *
	 * @var array<int, array{0: int, 1: string}>
	 */
	public array $errors = array();

	/**
	 * Разбирает материал: шапка и узлы текста.
	 *
	 * @param string $text Текст файла.
	 * @return array{meta: array<string, array{0: string, 1: int}>, nodes: array}
	 */
	public function parse( string $text ): array {
		$text  = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$text  = self::strip_comments( $text );
		$lines = explode( "\n", $text );
		$meta  = array();
		$start = 0;
		$total = count( $lines );
		// Шапка: первая непустая строка «---», до следующей «---».
		while ( $start < $total && '' === trim( $lines[ $start ] ) ) {
			++$start;
		}
		if ( isset( $lines[ $start ] ) && '---' === trim( $lines[ $start ] ) ) {
			$end = $start + 1;
			while ( $end < $total && '---' !== trim( $lines[ $end ] ) ) {
				$line = $lines[ $end ];
				if ( '' !== trim( $line ) ) {
					if ( ! preg_match( '/^\s*([a-z_]+)\s*:\s?(.*)$/u', $line, $m ) ) {
						$this->error( $end + 1, __( 'строка шапки должна быть вида «ключ: значение»', 'trust' ) );
					} elseif ( isset( $meta[ $m[1] ] ) ) {
						/* translators: %s: ключ шапки. */
						$this->error( $end + 1, sprintf( __( 'ключ «%s» в шапке дважды', 'trust' ), $m[1] ) );
					} else {
						$meta[ $m[1] ] = array( trim( $m[2] ), $end + 1 );
					}
				}
				++$end;
			}
			if ( $end >= $total ) {
				$this->error( $start + 1, __( 'шапка не закрыта строкой «---»', 'trust' ) );
			}
			$start = $end + 1;
		}
		return array(
			'meta'  => $meta,
			'nodes' => $this->blocks( array_slice( $lines, $start ), $start, true ),
		);
	}

	/**
	 * Узлы текста из строк.
	 *
	 * @param string[] $lines  Строки.
	 * @param int      $offset Номер первой строки в файле минус 1.
	 * @param bool     $fences Разрешены ли блоки «::: имя».
	 * @return array
	 */
	public function blocks( array $lines, int $offset = 0, bool $fences = false ): array {
		$nodes = array();
		$count = count( $lines );
		$i     = 0;
		while ( $i < $count ) {
			$line = $lines[ $i ];
			$no   = $offset + $i + 1;
			$trim = trim( $line );
			if ( '' === $trim ) {
				++$i;
				continue;
			}
			// Блок «::: имя … :::».
			if ( preg_match( '/^:::\s*([a-z0-9-]+)\s*(.*)$/', $trim, $m ) ) {
				if ( ! $fences ) {
					$this->error( $no, __( 'блок внутри блока не поддерживается', 'trust' ) );
				}
				$body  = array();
				$j     = $i + 1;
				$found = false;
				while ( $j < $count ) {
					if ( preg_match( '/^:::\s*$/', trim( $lines[ $j ] ) ) ) {
						$found = true;
						break;
					}
					$body[] = $lines[ $j ];
					++$j;
				}
				if ( ! $found ) {
					/* translators: %s: имя блока. */
					$this->error( $no, sprintf( __( 'блок «%s» не закрыт строкой «:::»', 'trust' ), $m[1] ) );
				}
				$nodes[] = $this->fence( $m[1], trim( $m[2] ), $body, $no );
				$i       = $j + 1;
				continue;
			}
			if ( preg_match( '/^:::/', $trim ) ) {
				$this->error( $no, __( 'лишняя строка «:::» (блок не открыт)', 'trust' ) );
				++$i;
				continue;
			}
			// Заголовок.
			if ( preg_match( '/^(#{1,6})\s+(.+?)\s*$/u', $trim, $m ) ) {
				if ( strlen( $m[1] ) > 4 ) {
					$this->error( $no, __( 'заголовки уровня 5 и 6 не поддерживаются (только #, ##, ###, ####)', 'trust' ) );
				}
				$nodes[] = array(
					'type'  => 'h',
					'level' => min( 4, strlen( $m[1] ) ),
					'text'  => $m[2],
					'line'  => $no,
				);
				++$i;
				continue;
			}
			// Разделитель.
			if ( preg_match( '/^(-{3,}|\*{3,})$/', $trim ) ) {
				$nodes[] = array(
					'type' => 'hr',
					'line' => $no,
				);
				++$i;
				continue;
			}
			// Картинка отдельной строкой.
			if ( preg_match( '/^!\[([^\]]*)\]\((.+?)(?:\s+"([^"]*)")?\)$/u', $trim, $m ) ) {
				$nodes[] = array(
					'type'    => 'img',
					'alt'     => $m[1],
					'file'    => trim( $m[2], " <>\t" ),
					'caption' => $m[3] ?? '',
					'line'    => $no,
				);
				++$i;
				continue;
			}
			// Цитата.
			if ( str_starts_with( $trim, '>' ) ) {
				$paragraphs = array( array() );
				while ( $i < $count && str_starts_with( trim( $lines[ $i ] ), '>' ) ) {
					$part = (string) preg_replace( '/^>\s?/', '', trim( $lines[ $i ] ) );
					if ( '' === trim( $part ) ) {
						$paragraphs[] = array();
					} else {
						$paragraphs[ count( $paragraphs ) - 1 ][] = $part;
					}
					++$i;
				}
				$nodes[] = array(
					'type'       => 'quote',
					'paragraphs' => array_values( array_map( static fn( $p ) => implode( "\n", $p ), array_filter( $paragraphs ) ) ),
					'line'       => $no,
				);
				continue;
			}
			// Таблица.
			if ( str_starts_with( $trim, '|' ) ) {
				$rows = array();
				while ( $i < $count && str_starts_with( trim( $lines[ $i ] ), '|' ) ) {
					$rows[] = trim( $lines[ $i ] );
					++$i;
				}
				$nodes[] = $this->table( $rows, $no );
				continue;
			}
			// Список.
			if ( self::item( $line ) ) {
				$block = array();
				while ( $i < $count && '' !== trim( $lines[ $i ] ) && ( self::item( $lines[ $i ] ) || preg_match( '/^\s{2,}\S/', $lines[ $i ] ) ) ) {
					$block[] = $lines[ $i ];
					++$i;
				}
				$nodes[] = $this->listing( $block, $no );
				continue;
			}
			// Абзац: строки до пустой или до другого элемента.
			$text = array();
			while ( $i < $count && '' !== trim( $lines[ $i ] ) && ! $this->starts_element( $lines[ $i ] ) ) {
				$text[] = trim( $lines[ $i ] );
				++$i;
			}
			if ( ! $text ) {
				// Строка, похожая на начало элемента, но не разобранная выше.
				$text[] = $trim;
				++$i;
			}
			$nodes[] = array(
				'type' => 'p',
				'text' => implode( "\n", $text ),
				'line' => $no,
			);
		}
		return $nodes;
	}

	/**
	 * Начинает ли строка другой элемент (абзац на ней заканчивается).
	 *
	 * @param string $line Строка.
	 */
	private function starts_element( string $line ): bool {
		$trim = trim( $line );
		return (bool) preg_match( '/^(:::|#{1,6}\s|>|\||!\[|-{3,}$|\*{3,}$)/u', $trim ) || self::item( $line );
	}

	/**
	 * Пункт списка: array( отступ, нумерованный, номер, текст ) или null.
	 *
	 * @param string $line Строка.
	 * @return array{0: int, 1: bool, 2: int, 3: string}|null
	 */
	private static function item( string $line ): ?array {
		if ( preg_match( '/^(\s*)([-*+]|(\d{1,4})[.)])\s+(.*)$/u', $line, $m ) && ! preg_match( '/^(-{3,}|\*{3,})$/', trim( $line ) ) ) {
			return array( strlen( str_replace( "\t", '    ', $m[1] ) ), '' !== $m[3], '' !== $m[3] ? (int) $m[3] : 1, $m[4] );
		}
		return null;
	}

	/**
	 * Список с вложенными списками (вложенность — отступом от 2 пробелов; строка с отступом без
	 * маркера — продолжение пункта, перенос строки).
	 *
	 * @param string[] $lines Строки списка.
	 * @param int      $no    Номер первой строки.
	 */
	private function listing( array $lines, int $no ): array {
		$entries = array();
		foreach ( $lines as $line ) {
			$item = self::item( $line );
			if ( $item ) {
				$entries[] = $item;
			} elseif ( $entries ) {
				$entries[ count( $entries ) - 1 ][3] .= "\n" . trim( $line );
			}
		}
		$pos          = 0;
		$list         = $this->build_list( $entries, $pos, $entries[0][0] );
		$list['line'] = $no;
		return $list;
	}

	/**
	 * Список уровня $indent с вложенными.
	 *
	 * @param array $entries Пункты: array( отступ, нумерованный, номер, текст ).
	 * @param int   $pos     Текущий пункт (сдвигается).
	 * @param int   $indent  Отступ уровня.
	 */
	private function build_list( array $entries, int &$pos, int $indent ): array {
		$first = $entries[ $pos ];
		$list  = array(
			'type'    => 'list',
			'ordered' => $first[1],
			'start'   => $first[2],
			'items'   => array(),
		);
		$total = count( $entries );
		while ( $pos < $total ) {
			$entry = $entries[ $pos ];
			if ( $entry[0] < $indent ) {
				break;
			}
			if ( $entry[0] >= $indent + 2 && $list['items'] ) {
				$list['items'][ count( $list['items'] ) - 1 ]['children'][] = $this->build_list( $entries, $pos, $entry[0] );
				continue;
			}
			$list['items'][] = array(
				'text'     => $entry[3],
				'children' => array(),
			);
			++$pos;
		}
		return $list;
	}

	/**
	 * Таблица: первая строка — заголовки, вторая — «|---|---|».
	 *
	 * @param string[] $rows Строки.
	 * @param int      $no   Номер первой строки.
	 */
	private function table( array $rows, int $no ): array {
		$cells = array_map( array( self::class, 'cells' ), $rows );
		if ( count( $cells ) < 2 || ! preg_match( '/^\|?\s*:?-{3,}:?\s*(\|\s*:?-{3,}:?\s*)*\|?$/', $rows[1] ) ) {
			$this->error( $no, __( 'у таблицы нет строки заголовков и строки «|---|---|» под ней', 'trust' ) );
			return array(
				'type' => 'table',
				'head' => array(),
				'body' => array(),
				'line' => $no,
			);
		}
		$head  = $cells[0];
		$body  = array_slice( $cells, 2 );
		$width = count( $head );
		foreach ( $body as $k => $row ) {
			if ( count( $row ) !== $width ) {
				/* translators: 1: ячеек в строке, 2: ячеек в заголовке. */
				$this->error( $no + 2 + $k, sprintf( __( 'в строке таблицы %1$d ячеек, а в заголовке %2$d', 'trust' ), count( $row ), $width ) );
			}
		}
		return array(
			'type' => 'table',
			'head' => $head,
			'body' => $body,
			'line' => $no,
		);
	}

	/**
	 * Ячейки строки таблицы («\|» — знак внутри ячейки).
	 *
	 * @param string $row Строка.
	 * @return string[]
	 */
	private static function cells( string $row ): array {
		$row   = trim( $row );
		$row   = (string) preg_replace( '/^\||(?<!\\\\)\|$/', '', $row );
		$parts = preg_split( '/(?<!\\\\)\|/', $row );
		return array_map( 'trim', (array) $parts );
	}

	/**
	 * Блок «::: имя»: JSON полей (если тело начинается с «{») и вложенный текст.
	 *
	 * @param string   $name Имя блока.
	 * @param string   $arg  Слова после имени (например, «row-headers» у таблицы).
	 * @param string[] $body Строки тела.
	 * @param int      $no   Номер строки.
	 */
	private function fence( string $name, string $arg, array $body, int $no ): array {
		$text   = implode( "\n", $body );
		$data   = array();
		$inner  = $body;
		$offset = $no;
		$trim   = ltrim( $text );
		if ( str_starts_with( $trim, '{' ) ) {
			$start = strlen( $text ) - strlen( $trim );
			$end   = self::json_end( $text, $start );
			if ( null === $end ) {
				/* translators: %s: имя блока. */
				$this->error( $no, sprintf( __( 'в блоке «%s» не закрыт JSON (нет парной «}»)', 'trust' ), $name ) );
			} else {
				$json    = substr( $text, $start, $end - $start + 1 );
				$decoded = json_decode( $json, true );
				if ( ! is_array( $decoded ) ) {
					/* translators: 1: имя блока, 2: ошибка JSON. */
					$this->error( $no, sprintf( __( 'в блоке «%1$s» ошибка JSON: %2$s', 'trust' ), $name, json_last_error_msg() ) );
				} else {
					$data = $decoded;
				}
				$before = substr_count( substr( $text, 0, $end + 1 ), "\n" );
				$inner  = array_slice( $body, $before + 1 );
				$offset = $no + $before + 1;
				$rest   = substr( $text, $end + 1 );
				$first  = strstr( $rest, "\n", true );
				if ( '' !== trim( false === $first ? $rest : $first ) ) {
					/* translators: %s: имя блока. */
					$this->error( $no, sprintf( __( 'в блоке «%s» после JSON на той же строке есть текст', 'trust' ), $name ) );
				}
			}
		}
		return array(
			'type'  => 'block',
			'name'  => $name,
			'arg'   => $arg,
			'data'  => $data,
			'inner' => $inner,
			'from'  => $offset,
			'line'  => $no,
		);
	}

	/**
	 * Позиция закрывающей «}» JSON-объекта, который начинается в $start, или null.
	 *
	 * @param string $text  Текст.
	 * @param int    $start Позиция «{».
	 */
	private static function json_end( string $text, int $start ): ?int {
		$depth  = 0;
		$string = false;
		$length = strlen( $text );
		for ( $i = $start; $i < $length; $i++ ) {
			$c = $text[ $i ];
			if ( $string ) {
				if ( '\\' === $c ) {
					++$i;
				} elseif ( '"' === $c ) {
					$string = false;
				}
				continue;
			}
			if ( '"' === $c ) {
				$string = true;
			} elseif ( '{' === $c || '[' === $c ) {
				++$depth;
			} elseif ( '}' === $c || ']' === $c ) {
				--$depth;
				if ( 0 === $depth ) {
					return $i;
				}
			}
		}
		return null;
	}

	/**
	 * Убирает комментарии «<!-- … -->», сохраняя номера строк.
	 *
	 * @param string $text Текст.
	 */
	private static function strip_comments( string $text ): string {
		return (string) preg_replace_callback( '/<!--.*?-->/s', static fn( $m ) => str_repeat( "\n", substr_count( $m[0], "\n" ) ), $text );
	}

	/**
	 * Текст с разметкой внутри строки → HTML: **жирный**, *курсив*, [ссылка](адрес), `код`,
	 * перенос строки — <br>. Остальное — как есть (знаки < > & — сущностями).
	 *
	 * @param string $text Текст.
	 * @param int    $line Номер строки (для ошибок).
	 */
	public function inline( string $text, int $line = 0 ): string {
		$store = array();
		$keep  = static function ( string $html ) use ( &$store ): string {
			$store[] = $html;
			return "\u{E000}" . ( count( $store ) - 1 ) . "\u{E001}";
		};
		// Код — как есть.
		$text = (string) preg_replace_callback( '/`([^`\n]+)`/u', static fn( $m ) => $keep( '<code>' . self::esc( $m[1] ) . '</code>' ), $text );
		// «\*» и т. п. — сам знак.
		$text = (string) preg_replace_callback(
			'/\\\\([' . preg_quote( self::ESCAPABLE, '/' ) . '])/u',
			static fn( $m ) => $keep( self::esc( $m[1] ) ),
			$text
		);
		// Ссылки в квадратных скобках с адресом в круглых.
		$text = (string) preg_replace_callback(
			'/\[([^\]\n]+)\]\(\s*([^()\s]+(?:\([^()\s]*\)[^()\s]*)*)\s*\)/u',
			function ( $m ) use ( $keep, $line ) {
				$url = $this->url( $m[2], $line );
				return $keep( '<a href="' . esc_attr( $url ) . '">' . $this->emphasis( self::esc( $m[1] ) ) . '</a>' );
			},
			$text
		);
		$html = $this->emphasis( self::esc( $text ) );
		$html = str_replace( "\n", '<br>', $html );
		// Вернуть сохранённое (вложенные метки — по кругу, не больше трёх раз).
		$rounds = 0;
		while ( $rounds < 3 && str_contains( $html, "\u{E000}" ) ) {
			$html = (string) preg_replace_callback( '/\x{E000}(\d+)\x{E001}/u', static fn( $m ) => $store[ (int) $m[1] ] ?? '', $html );
			++$rounds;
		}
		return $html;
	}

	/**
	 * **Жирный** и *курсив* в уже экранированном тексте.
	 *
	 * @param string $html Текст.
	 */
	private function emphasis( string $html ): string {
		$html = (string) preg_replace( '/\*\*(?=\S)(.+?)(?<=\S)\*\*/u', '<strong>$1</strong>', $html );
		return (string) preg_replace( '/(?<![*\p{L}\p{N}])\*(?=[^\s*])(.+?)(?<=[^\s*])\*(?![*\p{L}\p{N}])/u', '<em>$1</em>', $html );
	}

	/**
	 * Адрес ссылки: http(s), mailto, tel, адрес сайта от «/» или якорь «#».
	 *
	 * @param string $url  Адрес.
	 * @param int    $line Номер строки.
	 */
	private function url( string $url, int $line ): string {
		if ( preg_match( '~^(https?://|mailto:|tel:|/|#)~i', $url ) ) {
			return $url;
		}
		/* translators: %s: адрес. */
		$this->error( $line, sprintf( __( 'адрес ссылки «%s» должен начинаться с https://, http://, mailto:, tel:, «/» или «#»', 'trust' ), $url ) );
		return '#';
	}

	/**
	 * Экранирование текста (кавычки остаются как есть).
	 *
	 * @param string $text Текст.
	 */
	public static function esc( string $text ): string {
		return htmlspecialchars( $text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8', true );
	}

	/**
	 * Текст для поля «Визуальный редактор»: абзацы (пустая строка), списки, разметка внутри строки.
	 *
	 * @param string $text Текст.
	 * @param int    $line Номер строки.
	 */
	public function rich( string $text, int $line = 0 ): string {
		$html = '';
		foreach ( $this->blocks( explode( "\n", str_replace( array( "\r\n", "\r" ), "\n", $text ) ), $line ) as $node ) {
			if ( 'list' === $node['type'] ) {
				$html .= $this->list_html( $node, $line );
			} elseif ( 'p' === $node['type'] ) {
				$html .= '<p>' . $this->inline( $node['text'], $line ) . '</p>';
			} else {
				$this->error( $line, __( 'в этом поле — только абзацы и списки', 'trust' ) );
			}
		}
		return $html;
	}

	/**
	 * Список как HTML (без разметки блоков) — для полей.
	 *
	 * @param array $node Узел списка.
	 * @param int   $line Номер строки.
	 */
	private function list_html( array $node, int $line ): string {
		$tag  = $node['ordered'] ? 'ol' : 'ul';
		$html = '<' . $tag . '>';
		foreach ( $node['items'] as $item ) {
			$html .= '<li>' . $this->inline( $item['text'], $line );
			foreach ( $item['children'] as $child ) {
				$html .= $this->list_html( $child, $line );
			}
			$html .= '</li>';
		}
		return $html . '</' . $tag . '>';
	}

	/**
	 * Запоминает ошибку.
	 *
	 * @param int    $line Номер строки.
	 * @param string $text Текст.
	 */
	public function error( int $line, string $text ): void {
		$this->errors[] = array( $line, $text );
	}
}
