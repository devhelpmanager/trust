<?php
/**
 * Только для автотеста min.js: копируется в mu-plugins стенда на время теста.
 *
 * На стенде включён SCRIPT_DEBUG — тема подключает исходные стили. С cookie trust_min=1 —
 * сжатые копии (*.min.css), с trust_min=0 — исходники: тест сравнивает страницы в обоих видах.
 *
 * @package Trust
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'trust_minified_css',
	static function ( bool $minified ): bool {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- только '0' или '1'.
		return isset( $_COOKIE['trust_min'] ) ? '1' === $_COOKIE['trust_min'] : $minified;
	}
);
