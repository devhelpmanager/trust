<?php
/**
 * Блок «Главная диаграмма» (шаг 4.19, макет bloki-uslug/1.1-diagramma-oval.html): объёмный овал
 * из долей работ и проверка процентов в редакторе.
 *
 * Овал рисуется на сервере (геометрия — как в макете): у каждой доли два вида — обычный и
 * поднятый (активная работа). Скрипт блока только переключает классы, поэтому овал виден сразу,
 * без скачка вёрстки, и без JavaScript. Цвета долей — в style.css блока (по порядку работ).
 *
 * @package Trust
 */

namespace Trust;

defined( 'ABSPATH' ) || exit;

/**
 * Геометрия овала и проверка суммы процентов.
 */
final class Diagram {

	/**
	 * Сколько работ можно добавить (ответ заказчика: от 3 до 7; цветов в палитре style.css — 7).
	 */
	public const MIN = 3;
	public const MAX = 7;

	/**
	 * Размеры овала в координатах viewBox 0 0 800 360 (из макета): центр, внешний и внутренний
	 * радиусы, высота стенки, подъём активной доли.
	 */
	private const CX   = 400;
	private const CY   = 170;
	private const RXO  = 330;
	private const RYO  = 146;
	private const RXI  = 196;
	private const RYI  = 84;
	private const D    = 28;
	private const LIFT = 14;

	/**
	 * Регистрирует проверку процентов.
	 */
	public static function register(): void {
		add_filter( 'acf/validate_value/key=field_trust_block_diagram_works', array( self::class, 'validate' ), 10, 2 );
	}

	/**
	 * Сумма процентов всех работ — ровно 100 (ответ заказчика). Иначе SCF показывает ошибку у поля и
	 * не даёт сохранить страницу (кнопка «Обновить» неактивна, пока ошибка не исправлена).
	 *
	 * @param bool|string $valid Результат прежних проверок.
	 * @param mixed       $value Строки повторителя «Работы»: подполя по ключам.
	 * @return bool|string
	 */
	public static function validate( $valid, $value ) {
		if ( true !== $valid || ! is_array( $value ) ) {
			return $valid;
		}
		$sum  = 0;
		$rows = 0;
		foreach ( $value as $index => $row ) {
			if ( 'acfcloneindex' === $index || ! is_array( $row ) ) {
				continue;
			}
			++$rows;
			foreach ( $row as $key => $cell ) {
				if ( 'percent' === $key || str_ends_with( (string) $key, '_percent' ) ) {
					$sum += (int) $cell;
				}
			}
		}
		if ( $rows && 100 !== $sum ) {
			/* translators: %d: сумма процентов. */
			return sprintf( __( 'Сумма процентов всех работ — %d %%, а должна быть ровно 100 %%. Поправьте проценты: пока сумма не равна 100 %%, страницу нельзя сохранить.', 'trust' ), $sum );
		}
		return $valid;
	}

	/**
	 * Работы блока из поля «Работы»: заполненные строки, не больше MAX.
	 *
	 * @return array<int, array{name: string, description: string, percent: int, link: array|null}>
	 */
	public static function works(): array {
		$works = array();
		foreach ( (array) get_field( 'works' ) as $row ) {
			$name    = trim( (string) ( $row['name'] ?? '' ) );
			$percent = (int) ( $row['percent'] ?? 0 );
			if ( '' === $name || $percent <= 0 ) {
				continue;
			}
			$link    = $row['link'] ?? null;
			$works[] = array(
				'name'        => $name,
				'description' => trim( (string) ( $row['description'] ?? '' ) ),
				'percent'     => $percent,
				'link'        => is_array( $link ) && ! empty( $link['url'] ) ? $link : null,
			);
		}
		return array_slice( $works, 0, self::MAX );
	}

	/**
	 * Доли овала по процентам работ (по порядку). Если сумма не 100 (старые данные), доли
	 * пропорциональны процентам.
	 *
	 * @param int[] $percents Проценты работ.
	 * @return array<int, array{pct: int, depth: float, x: string, y: string, off: array, on: array}>
	 *         pct — процент на диаграмме; depth — дальняя доля рисуется раньше; x, y — место
	 *         подписи (в процентах от овала); off, on — пути обычной и поднятой доли.
	 */
	public static function segments( array $percents ): array {
		$total = array_sum( $percents );
		$total = $total > 0 ? $total : 1;
		$acc   = 0.0;
		$out   = array();
		foreach ( array_values( $percents ) as $percent ) {
			$sweep = $percent / $total * 2 * M_PI;
			$a0    = $acc;
			$a1    = $acc + $sweep;
			$acc   = $a1;
			$gap   = min( 0.014, $sweep / 4 );
			$b0    = $a0 + $gap;
			$b1    = min( $a1 - $gap, $a0 + 2 * M_PI - 0.02 );
			$mid   = ( $a0 + $a1 ) / 2;
			$label = self::point( 263, 115, $mid, 0 );
			$out[] = array(
				'pct'   => (int) round( $percent / $total * 100 ),
				'depth' => -cos( $mid ),
				'x'     => self::num( $label[0] / 800 * 100 ),
				'y'     => self::num( $label[1] / 360 * 100 ),
				'off'   => self::shape( $b0, $b1, 0, false ),
				'on'    => self::shape( $b0, $b1, self::LIFT, true ),
			);
		}
		return $out;
	}

	/**
	 * Пути одной доли: верх, внешняя стенка (видна спереди), внутренняя стенка (видна сзади) и
	 * торцы (только у поднятой доли).
	 *
	 * @param float $b0   Начало доли (радианы, от верха по часовой).
	 * @param float $b1   Конец доли.
	 * @param int   $lift Подъём.
	 * @param bool  $ends Рисовать ли торцы.
	 * @return array{top: string, outer: string, inner: string, ends: string}
	 */
	private static function shape( float $b0, float $b1, int $lift, bool $ends ): array {
		$top   = self::poly( array_merge( self::arc( self::RXO, self::RYO, $b0, $b1, -$lift ), self::arc( self::RXI, self::RYI, $b1, $b0, -$lift ) ) );
		$outer = self::wall( self::RXO, self::RYO, self::clip( $b0, $b1, M_PI / 2, M_PI * 1.5 ), $lift );
		$inner = self::wall( self::RXI, self::RYI, self::clip( $b0, $b1, 0, M_PI / 2 ), $lift )
			. self::wall( self::RXI, self::RYI, self::clip( $b0, $b1, M_PI * 1.5, M_PI * 2 ), $lift );
		$end   = '';
		if ( $ends ) {
			foreach ( array( $b0, $b1 ) as $t ) {
				$end .= self::poly(
					array(
						self::point( self::RXO, self::RYO, $t, -$lift ),
						self::point( self::RXI, self::RYI, $t, -$lift ),
						self::point( self::RXI, self::RYI, $t, 0 ),
						self::point( self::RXO, self::RYO, $t, 0 ),
					)
				);
			}
		}
		return array(
			'top'   => $top,
			'outer' => $outer,
			'inner' => $inner,
			'ends'  => $end,
		);
	}

	/**
	 * Стенка доли на участке дуги: от верха (с подъёмом) до низа стенки.
	 *
	 * @param float      $rx    Радиус по горизонтали.
	 * @param float      $ry    Радиус по вертикали.
	 * @param array|null $range Участок дуги или null.
	 * @param int        $lift  Подъём.
	 */
	private static function wall( float $rx, float $ry, ?array $range, int $lift ): string {
		if ( null === $range ) {
			return '';
		}
		return self::poly( array_merge( self::arc( $rx, $ry, $range[0], $range[1], -$lift ), self::arc( $rx, $ry, $range[1], $range[0], self::D ) ) );
	}

	/**
	 * Пересечение участков дуги или null.
	 *
	 * @param float $a  Начало доли.
	 * @param float $b  Конец доли.
	 * @param float $lo Начало видимого участка.
	 * @param float $hi Конец видимого участка.
	 */
	private static function clip( float $a, float $b, float $lo, float $hi ): ?array {
		$u = max( $a, $lo );
		$v = min( $b, $hi );
		return $v > $u + 0.001 ? array( $u, $v ) : null;
	}

	/**
	 * Точки дуги эллипса с шагом ~0,04 рад.
	 *
	 * @param float $rx Радиус по горизонтали.
	 * @param float $ry Радиус по вертикали.
	 * @param float $a  Начало.
	 * @param float $b  Конец.
	 * @param float $dy Сдвиг по вертикали.
	 * @return array<int, array{0: float, 1: float}>
	 */
	private static function arc( float $rx, float $ry, float $a, float $b, float $dy ): array {
		$k   = max( 2, (int) ceil( abs( $b - $a ) / 0.04 ) );
		$out = array();
		for ( $j = 0; $j <= $k; $j++ ) {
			$out[] = self::point( $rx, $ry, $a + ( $b - $a ) * $j / $k, $dy );
		}
		return $out;
	}

	/**
	 * Точка эллипса: угол от верха по часовой.
	 *
	 * @param float $rx Радиус по горизонтали.
	 * @param float $ry Радиус по вертикали.
	 * @param float $t  Угол.
	 * @param float $dy Сдвиг по вертикали.
	 * @return array{0: float, 1: float}
	 */
	private static function point( float $rx, float $ry, float $t, float $dy ): array {
		return array( self::CX + $rx * sin( $t ), self::CY - $ry * cos( $t ) + $dy );
	}

	/**
	 * Путь SVG по точкам (замкнутый).
	 *
	 * @param array<int, array{0: float, 1: float}> $points Точки.
	 */
	private static function poly( array $points ): string {
		return 'M' . implode( 'L', array_map( static fn( $p ) => self::num( $p[0] ) . ' ' . self::num( $p[1] ), $points ) ) . 'Z';
	}

	/**
	 * Число с одним знаком после запятой, без лишних нулей.
	 *
	 * @param float $value Число.
	 */
	private static function num( float $value ): string {
		$text = rtrim( rtrim( sprintf( '%.1f', round( $value, 1 ) ), '0' ), '.' );
		return '-0' === $text ? '0' : $text;
	}
}
