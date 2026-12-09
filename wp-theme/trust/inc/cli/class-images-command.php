<?php
/**
 * Команда WP-CLI `wp trust images`.
 *
 * @package Trust
 */

namespace Trust\CLI;

use Trust\Images;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Картинки в WebP: перевод загруженных раньше, оригиналы.
 *
 * ## EXAMPLES
 *
 *     wp trust images status
 *     wp trust images convert
 *     wp trust images delete-originals --yes
 */
final class Images_Command {

	/**
	 * Сводка: сколько картинок в WebP, сколько ещё в JPG и PNG, сколько хранится оригиналов.
	 *
	 * ## EXAMPLES
	 *
	 *     wp trust images status
	 *
	 * @param array $args       Позиционные аргументы (не используются).
	 * @param array $assoc_args Именованные аргументы (не используются).
	 */
	public function status( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- сигнатура команды WP-CLI.
		$stats = Images::stats();
		WP_CLI::log( 'Сервер умеет WebP: ' . ( Images::supported() ? 'да' : 'нет' ) );
		WP_CLI::log( 'Картинок в WebP: ' . $stats['webp'] );
		WP_CLI::log( 'Ещё в JPG и PNG: ' . $stats['pending'] );
		WP_CLI::log( 'Хранится оригиналов: ' . $stats['originals'] . ' (' . Images::size( $stats['bytes'] ) . ')' );
		WP_CLI::log( 'Хранить оригиналы новых картинок: ' . ( Images::keep() ? 'да' : 'нет' ) );
	}

	/**
	 * Переводит в WebP картинки, загруженные до темы: все размеры, адреса в тексте записей меняются
	 * на новые файлы. Исходные файлы остаются оригиналами (если оригиналы хранятся).
	 *
	 * ## EXAMPLES
	 *
	 *     wp trust images convert
	 *
	 * @param array $args       Позиционные аргументы (не используются).
	 * @param array $assoc_args Именованные аргументы (не используются).
	 *
	 * @subcommand convert
	 */
	public function convert( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- сигнатура команды WP-CLI.
		if ( ! Images::supported() ) {
			WP_CLI::error( 'Сервер не умеет сохранять WebP (нужна библиотека GD или Imagick с поддержкой WebP).' );
		}
		$ids = Images::pending_ids();
		if ( ! $ids ) {
			WP_CLI::success( 'Все картинки уже в WebP.' );
			return;
		}
		$done   = 0;
		$failed = 0;
		foreach ( $ids as $id ) {
			$result = Images::convert_attachment( $id );
			if ( true === $result ) {
				++$done;
				WP_CLI::log( sprintf( '%d: %s', $id, wp_basename( (string) get_attached_file( $id ) ) ) );
			} else {
				++$failed;
				WP_CLI::warning( sprintf( '%d: %s', $id, $result->get_error_message() ) );
			}
		}
		if ( $failed ) {
			WP_CLI::warning( sprintf( 'Переведено: %d, не удалось: %d.', $done, $failed ) );
			return;
		}
		WP_CLI::success( sprintf( 'Переведено в WebP: %d.', $done ) );
	}

	/**
	 * Удаляет хранимые оригиналы картинок (на сайте они не выводятся). Вернуть их будет нельзя.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Не спрашивать подтверждение.
	 *
	 * ## EXAMPLES
	 *
	 *     wp trust images delete-originals --yes
	 *
	 * @param array $args       Позиционные аргументы (не используются).
	 * @param array $assoc_args Именованные аргументы.
	 *
	 * @subcommand delete-originals
	 */
	public function delete_originals( array $args, array $assoc_args ): void {
		$stats = Images::stats();
		if ( ! $stats['originals'] ) {
			WP_CLI::success( 'Оригиналов нет.' );
			return;
		}
		WP_CLI::confirm( sprintf( 'Удалить оригиналы картинок (%d, %s)? Вернуть их будет нельзя.', $stats['originals'], Images::size( $stats['bytes'] ) ), $assoc_args );
		foreach ( Images::original_ids() as $id ) {
			Images::drop_original( $id );
		}
		WP_CLI::success( sprintf( 'Удалено оригиналов: %d, освобождено %s.', $stats['originals'], Images::size( $stats['bytes'] ) ) );
	}

	/**
	 * Хранить ли оригиналы новых картинок.
	 *
	 * ## OPTIONS
	 *
	 * <value>
	 * : on — хранить, off — нет.
	 * ---
	 * options:
	 *   - on
	 *   - off
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp trust images keep-originals off
	 *
	 * @param array $args       Позиционные аргументы.
	 * @param array $assoc_args Именованные аргументы (не используются).
	 *
	 * @subcommand keep-originals
	 */
	public function keep_originals( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- сигнатура команды WP-CLI.
		update_option( Images::OPTION_KEEP, 'on' === $args[0] ? '1' : '0', false );
		WP_CLI::success( 'on' === $args[0] ? 'Оригиналы новых картинок хранятся.' : 'Оригиналы новых картинок не хранятся.' );
	}
}
