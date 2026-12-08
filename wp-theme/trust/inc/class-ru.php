<?php
/**
 * Русский язык без языковых файлов WordPress: даты, числа и склонение — один источник для всех
 * шаблонов и блоков (шаг 8.1, п. 11). В скриптах то же склонение и разряды — assets/js/ru.js
 * (скрипт trust-ru, window.trustRu).
 *
 * @package Trust
 */

namespace Trust;

defined( 'ABSPATH' ) || exit;

/**
 * Даты, числа и склонение по-русски.
 */
final class Ru {

	/**
	 * Месяцы в родительном падеже: «5 ноября 2026».
	 */
	public const MONTHS = array( 'января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря' );

	/**
	 * Месяцы в именительном падеже: «ноябрь 2026».
	 */
	public const MONTHS_NOMINATIVE = array( 'январь', 'февраль', 'март', 'апрель', 'май', 'июнь', 'июль', 'август', 'сентябрь', 'октябрь', 'ноябрь', 'декабрь' );

	/**
	 * Дата: «5 ноября 2026». Принимает метку времени (день — по часовому поясу сайта) или дату
	 * «2026-11-05» / «20261105» (как хранят поля SCF); нет даты — ''.
	 *
	 * @param int|string|false|null $when Метка времени или дата.
	 */
	public static function date( $when ): string {
		$parts = self::parts( $when );
		return $parts ? $parts[2] . ' ' . self::MONTHS[ $parts[1] - 1 ] . ' ' . $parts[0] : '';
	}

	/**
	 * Месяц и год: «ноябрь 2026» (то же, что принимает date()); нет даты — ''.
	 *
	 * @param int|string|false|null $when Метка времени или дата.
	 */
	public static function month_year( $when ): string {
		$parts = self::parts( $when );
		return $parts ? self::MONTHS_NOMINATIVE[ $parts[1] - 1 ] . ' ' . $parts[0] : '';
	}

	/**
	 * Склонение по числу: 1 просмотр, 2 просмотра, 5 просмотров.
	 *
	 * @param int      $n     Число.
	 * @param string[] $forms Формы: для 1, для 2–4, для 5–20.
	 */
	public static function plural( int $n, array $forms ): string {
		$n10  = abs( $n ) % 10;
		$n100 = abs( $n ) % 100;
		if ( 1 === $n10 && 11 !== $n100 ) {
			return $forms[0];
		}
		if ( $n10 >= 2 && $n10 <= 4 && ( $n100 < 12 || $n100 > 14 ) ) {
			return $forms[1];
		}
		return $forms[2];
	}

	/**
	 * Число с неразрывным пробелом между разрядами: «1 248».
	 *
	 * @param int $n Число.
	 */
	public static function number( int $n ): string {
		return number_format( $n, 0, ',', "\u{00A0}" );
	}

	/**
	 * Число со словом: «1 248 просмотров», «1 кейс».
	 *
	 * @param int      $n     Число.
	 * @param string[] $forms Формы слова, как у plural().
	 */
	public static function count( int $n, array $forms ): string {
		return self::number( $n ) . "\u{00A0}" . self::plural( $n, $forms );
	}

	/**
	 * Год, месяц и день даты; null — даты нет или она неверна.
	 *
	 * @param int|string|false|null $when Метка времени или дата.
	 * @return int[]|null
	 */
	private static function parts( $when ): ?array {
		if ( is_int( $when ) ) {
			if ( $when <= 0 ) {
				return null;
			}
			$parts = array_map( 'intval', explode( ' ', wp_date( 'Y n j', $when ) ) );
		} elseif ( is_string( $when ) && preg_match( '/^(\d{4})-?(\d{2})-?(\d{2})/', trim( $when ), $m ) ) {
			$parts = array( (int) $m[1], (int) $m[2], (int) $m[3] );
		} else {
			return null;
		}
		return $parts[1] >= 1 && $parts[1] <= 12 && $parts[2] >= 1 ? $parts : null;
	}
}
