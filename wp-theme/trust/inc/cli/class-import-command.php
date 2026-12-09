<?php
/**
 * Команда WP-CLI `wp trust import`.
 *
 * @package Trust
 */

namespace Trust\CLI;

use Trust\Import\Docs;
use Trust\Import\Importer;
use Trust\Import\Package;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Импорт готового материала (то же, что «Загрузить готовый материал» в админке).
 *
 * ## EXAMPLES
 *
 *     wp trust import check material.zip
 *     wp trust import run material.zip --category=seo --tags="robots.txt,Индексация" --status=draft
 *     wp trust import docs
 */
final class Import_Command {

	/**
	 * Проверяет материал: данные, блоки, файлы, ошибки (ничего не создаёт).
	 *
	 * ## OPTIONS
	 *
	 * <file>...
	 * : ZIP-архив или .md и его картинки и файлы.
	 *
	 * @param array $args       Файлы.
	 * @param array $assoc_args Не используются.
	 */
	public function check( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- сигнатура команды WP-CLI.
		$package = $this->package( $args );
		$report  = Importer::check( $package );
		$package->delete();
		WP_CLI::log( 'Тип: ' . Importer::TYPES[ $report['type'] ] );
		WP_CLI::log( 'H1: ' . $report['h1'] );
		WP_CLI::log( 'Адрес: ' . $report['slug'] );
		WP_CLI::log( 'Блоки: ' . implode( ', ', $report['blocks'] ) );
		WP_CLI::log( 'Файлы: ' . implode( ', ', array_keys( $report['files'] ) ) );
		foreach ( $report['warnings'] as $warning ) {
			WP_CLI::warning( Importer::line( $warning ) );
		}
		if ( $report['errors'] ) {
			foreach ( $report['errors'] as $error ) {
				WP_CLI::log( 'Ошибка: ' . Importer::line( $error ) );
			}
			WP_CLI::error( 'Ошибок: ' . count( $report['errors'] ) . '.' );
		}
		WP_CLI::success( 'Ошибок нет — материал можно загружать.' );
	}

	/**
	 * Создаёт материал.
	 *
	 * ## OPTIONS
	 *
	 * <file>...
	 * : ZIP-архив или .md и его картинки и файлы.
	 *
	 * [--status=<status>]
	 * : publish (сейчас), future (отложенная), draft (черновик).
	 * ---
	 * default: publish
	 * ---
	 *
	 * [--date=<date>]
	 * : Для future: «ГГГГ-ММ-ДД ЧЧ:ММ» (время сайта).
	 *
	 * [--author=<user>]
	 * : Логин или ID автора.
	 *
	 * [--category=<category>]
	 * : Рубрика статьи: название или ярлык.
	 *
	 * [--tags=<tags>]
	 * : Теги через запятую (новые создаются).
	 *
	 * [--parent=<page>]
	 * : Родительская услуга: адрес страницы («seo») или ID.
	 *
	 * [--expert=<member>]
	 * : Кто отвечает (ответ на вопрос): имя сотрудника или ID.
	 *
	 * [--topic=<topic>]
	 * : Тема вопроса: название или ярлык.
	 *
	 * [--related=<posts>]
	 * : Статьи по теме (ответ на вопрос): ID через запятую.
	 *
	 * [--porcelain]
	 * : Вывести только ID.
	 *
	 * @param array $args       Файлы.
	 * @param array $assoc_args Настройки.
	 */
	public function run( array $args, array $assoc_args ): void {
		$package = $this->package( $args );
		$tags    = array_filter( array_map( 'trim', explode( ',', (string) ( $assoc_args['tags'] ?? '' ) ) ), 'strlen' );
		$ids     = array();
		$new     = array();
		foreach ( $tags as $tag ) {
			$term = get_term_by( 'name', $tag, 'post_tag' );
			if ( $term ) {
				$ids[] = $term->term_id;
			} else {
				$new[] = $tag;
			}
		}
		$options = array(
			'status'   => $assoc_args['status'] ?? 'publish',
			'date'     => $assoc_args['date'] ?? '',
			'author'   => $this->user( (string) ( $assoc_args['author'] ?? '' ) ),
			'category' => $this->term( (string) ( $assoc_args['category'] ?? '' ), 'category' ),
			'tags'     => $ids,
			'new_tags' => $new,
			'parent'   => $this->page( (string) ( $assoc_args['parent'] ?? '' ) ),
			'expert'   => $this->member( (string) ( $assoc_args['expert'] ?? '' ) ),
			'topic'    => $this->term( (string) ( $assoc_args['topic'] ?? '' ), 'question_topic' ),
			'related'  => array_filter( array_map( 'intval', explode( ',', (string) ( $assoc_args['related'] ?? '' ) ) ) ),
		);
		$id      = Importer::run( $package, $options );
		$package->delete();
		if ( is_wp_error( $id ) ) {
			WP_CLI::error( $id->get_error_message() );
		}
		if ( ! empty( $assoc_args['porcelain'] ) ) {
			WP_CLI::line( (string) $id );
			return;
		}
		WP_CLI::success( sprintf( 'Создано: %s (ID %d), %s', get_the_title( $id ), $id, get_permalink( $id ) ) );
	}

	/**
	 * Пересобирает инструкцию для Claude и шаблоны (папка темы import/).
	 *
	 * @param array $args       Не используются.
	 * @param array $assoc_args Не используются.
	 */
	public function docs( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- сигнатура команды WP-CLI.
		foreach ( Docs::write() as $file ) {
			WP_CLI::log( $file );
		}
		WP_CLI::success( 'Инструкция и шаблоны обновлены.' );
	}

	/**
	 * Пакет из файлов командной строки.
	 *
	 * @param string[] $args Пути.
	 */
	private function package( array $args ): Package {
		$files = array();
		foreach ( $args as $path ) {
			if ( ! is_file( $path ) ) {
				WP_CLI::error( 'Нет файла: ' . $path );
			}
			$files[] = array(
				'name' => wp_basename( $path ),
				'path' => $path,
			);
		}
		$package = Package::create( $files );
		if ( is_wp_error( $package ) ) {
			WP_CLI::error( $package->get_error_message() );
		}
		return $package;
	}

	/**
	 * Пользователь по логину или ID.
	 *
	 * @param string $value Значение.
	 */
	private function user( string $value ): int {
		if ( '' === $value ) {
			return 0;
		}
		$user = is_numeric( $value ) ? get_userdata( (int) $value ) : get_user_by( 'login', $value );
		if ( ! $user ) {
			WP_CLI::error( 'Нет пользователя: ' . $value );
		}
		return (int) $user->ID;
	}

	/**
	 * Термин по названию, ярлыку или ID.
	 *
	 * @param string $value    Значение.
	 * @param string $taxonomy Таксономия.
	 */
	private function term( string $value, string $taxonomy ): int {
		if ( '' === $value ) {
			return 0;
		}
		$term = is_numeric( $value ) ? get_term( (int) $value, $taxonomy ) : ( get_term_by( 'name', $value, $taxonomy ) ? get_term_by( 'name', $value, $taxonomy ) : get_term_by( 'slug', $value, $taxonomy ) );
		if ( ! $term || is_wp_error( $term ) ) {
			WP_CLI::error( 'Нет термина: ' . $value );
		}
		return (int) $term->term_id;
	}

	/**
	 * Страница по адресу или ID.
	 *
	 * @param string $value Значение.
	 */
	private function page( string $value ): int {
		if ( '' === $value ) {
			return 0;
		}
		$page = is_numeric( $value ) ? get_post( (int) $value ) : get_page_by_path( trim( $value, '/' ) );
		if ( ! $page ) {
			WP_CLI::error( 'Нет страницы: ' . $value );
		}
		return (int) $page->ID;
	}

	/**
	 * Сотрудник по имени или ID.
	 *
	 * @param string $value Значение.
	 */
	private function member( string $value ): int {
		if ( '' === $value ) {
			return 0;
		}
		if ( is_numeric( $value ) ) {
			return (int) $value;
		}
		$found = get_posts(
			array(
				'post_type'      => 'team',
				'title'          => $value,
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( ! $found ) {
			WP_CLI::error( 'Нет сотрудника: ' . $value );
		}
		return (int) $found[0];
	}
}
