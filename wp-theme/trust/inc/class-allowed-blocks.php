<?php
/**
 * Разрешённые блоки по типам записей (ТЗ, раздел 16; шаг 8.1, этап 5).
 *
 * @package Trust
 */

namespace Trust;

defined( 'ABSPATH' ) || exit;

/**
 * Какие блоки доступны в редакторе (решение заказчика, шаг 8.1): любой блок темы — на любой
 * странице и в любой записи (статья, ответ на вопрос, кейс), кроме исключений:
 * - первые экраны (trust/hero-…) — только на страницах: у записей первый экран выводит шаблон,
 *   второй H1 — ошибка SEO;
 * - «Ответы SEO-специалистов» и «Кейсы» с фильтрами — только на страницах, по одному (своя
 *   пагинация /page/N/; один на странице — supports.multiple в block.json).
 * Блоки ядра: текстовые (абзац, заголовок, список, цитата, картинка, таблица, разделитель),
 * на страницах — ещё кнопки. Везде — паттерны (синхронизированный паттерн — блок, одинаковый на
 * многих страницах, правится в одном месте). Группы блоков в «плюсике» — Trust\Blocks::GROUPS.
 */
final class Allowed_Blocks {

	/**
	 * Стандартные текстовые блоки.
	 */
	private const TEXT = array( 'core/paragraph', 'core/heading', 'core/list', 'core/list-item', 'core/quote', 'core/image', 'core/table', 'core/separator' );

	/**
	 * Паттерны: синхронизированные (core/block) и обычные.
	 */
	private const PATTERNS = array( 'core/block', 'core/pattern' );

	/**
	 * Блоки темы только для страниц, кроме первых экранов (их узнаёт pages_only()).
	 */
	public const PAGES_ONLY = array( 'trust/answers-list', 'trust/cases-grid' );

	/**
	 * Типы записей, в которых редактор показывает блоки темы.
	 */
	private const POST_TYPES = array( 'page', 'post', 'question', 'case' );

	/**
	 * Регистрирует хуки.
	 */
	public static function register(): void {
		add_filter( 'allowed_block_types_all', array( self::class, 'filter' ), 10, 2 );
	}

	/**
	 * Блок темы ставится только на страницы: первые экраны, «Ответы SEO-специалистов», «Кейсы».
	 *
	 * @param string $name Имя блока (trust/…).
	 */
	public static function pages_only( string $name ): bool {
		return str_starts_with( $name, 'trust/hero-' ) || in_array( $name, self::PAGES_ONLY, true );
	}

	/**
	 * Блоки для типа записи; null — без ограничений темы.
	 *
	 * @param string $post_type Тип записи.
	 * @return string[]|null
	 */
	public static function for_post_type( string $post_type ): ?array {
		if ( ! in_array( $post_type, self::POST_TYPES, true ) ) {
			return null;
		}
		$page  = 'page' === $post_type;
		$theme = array_values(
			array_filter(
				array_keys( \WP_Block_Type_Registry::get_instance()->get_all_registered() ),
				static fn( string $name ): bool => str_starts_with( $name, 'trust/' ) && ( $page || ! self::pages_only( $name ) )
			)
		);
		return array_merge( $theme, self::TEXT, $page ? array( 'core/buttons', 'core/button' ) : array(), self::PATTERNS );
	}

	/**
	 * Фильтр allowed_block_types_all.
	 *
	 * @param bool|string[]            $allowed Разрешённые блоки.
	 * @param \WP_Block_Editor_Context $context Контекст редактора.
	 * @return bool|string[]
	 */
	public static function filter( $allowed, $context ) {
		if ( ! $context instanceof \WP_Block_Editor_Context || ! $context->post ) {
			return $allowed;
		}
		$list = self::for_post_type( $context->post->post_type );
		return null === $list ? $allowed : $list;
	}
}
