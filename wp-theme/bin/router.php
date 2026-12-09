<?php
/**
 * Маршрутизатор встроенного сервера PHP для локального стенда (bin/local.sh start).
 *
 * Тема подключена к стенду символической ссылкой из репозитория. Сервер `wp server` новых версий
 * WP-CLI не отдаёт файлы, путь которых ведёт за пределы корня сайта, — стили, шрифты и скрипты
 * темы получали 404. Здесь проще: есть такой файл или папка — их отдаёт сам сервер PHP, иначе
 * запрос уходит в WordPress (постоянные ссылки).
 *
 * @package Trust
 */

$trust_path = (string) parse_url( $_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url, WordPress.Security.ValidatedSanitizedInput -- стенд.
$trust_file = $_SERVER['DOCUMENT_ROOT'] . rawurldecode( $trust_path ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- стенд.

if ( '/' !== $trust_path && ( is_file( $trust_file ) || is_file( rtrim( $trust_file, '/' ) . '/index.php' ) ) ) {
	return false;
}

$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $_SERVER['DOCUMENT_ROOT'] . '/index.php';
$_SERVER['PHP_SELF']        = '/index.php';
chdir( $_SERVER['DOCUMENT_ROOT'] );
require $_SERVER['DOCUMENT_ROOT'] . '/index.php';
