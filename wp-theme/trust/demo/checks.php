<?php
/**
 * Демо-записи для проверки «один источник оформления» (шаг 8.1, этап 6): скрытые (статус
 * «Личное» — видит только администратор; нет в поиске, меню, картах сайта и списках), удаляются
 * `wp trust demo remove` вместе с остальным демо.
 *
 * - «Проверка оформления» — один и тот же полный набор элементов текста (абзацы, заголовки H2–H4,
 *   списки, цитаты всех стилей, таблица, картинка с подписью, разделитель) и блоков темы в тексте в
 *   пяти местах: статья, ответ на вопрос, кейс, документ, обычная страница. Открыть рядом и
 *   сравнить — так видно, что каждый элемент оформлен одним правилом.
 * - «Все блоки» — статья со всеми блоками темы, которые можно поставить в запись (все, кроме первых
 *   экранов, «Ответов SEO-специалистов» и «Кейсов»), с данными превью (example.php).
 *
 * Тест tests/guard.js сравнивает элементы и блоки этих записей между местами.
 * Ключи: тип записи => записи в формате demo/posts.php (для страниц — demo/pages.php).
 *
 * @package Trust
 */

defined( 'ABSPATH' ) || exit;

$trust_p  = static fn( string $html ): string => "<!-- wp:paragraph -->\n<p>" . $html . "</p>\n<!-- /wp:paragraph -->";
$trust_h  = static fn( int $level, string $title ): string => '<!-- wp:heading' . ( 2 === $level ? '' : ' {"level":' . $level . '}' ) . " -->\n<h" . $level . ' class="wp-block-heading">' . $title . '</h' . $level . ">\n<!-- /wp:heading -->";
$trust_li = static fn( array $items, bool $ordered = false ): string => '<!-- wp:list' . ( $ordered ? ' {"ordered":true}' : '' ) . " -->\n<" . ( $ordered ? 'ol' : 'ul' ) . ' class="wp-block-list">' . implode(
	'',
	array_map(
		static fn( $item ): string => is_array( $item )
			? "<!-- wp:list-item -->\n<li>" . $item[0] . "<!-- wp:list -->\n<ul class=\"wp-block-list\">" . implode( '', array_map( static fn( string $sub ): string => "<!-- wp:list-item -->\n<li>" . $sub . "</li>\n<!-- /wp:list-item -->", $item[1] ) ) . "</ul>\n<!-- /wp:list --></li>\n<!-- /wp:list-item -->"
			: "<!-- wp:list-item -->\n<li>" . $item . "</li>\n<!-- /wp:list-item -->",
		$items
	)
) . '</' . ( $ordered ? 'ol' : 'ul' ) . ">\n<!-- /wp:list -->";

$trust_image = 'image-audit-report.jpg|Фрагмент отчёта по техническому аудиту: найденные ошибки сгруппированы по приоритету';

/**
 * Элементы текста «Проверки оформления» — одинаковые во всех местах.
 */
$trust_elements = implode(
	"\n\n",
	array(
		$trust_p( 'Первый абзац: обычный текст, <strong>жирный</strong>, <em>курсив</em>, <a href="{page:seo/audit}">ссылка на страницу услуги</a> и код <code>robots.txt</code>.' ),
		$trust_h( 2, 'Заголовок второго уровня' ),
		$trust_p( 'Абзац после H2. По нему видно отступы заголовка и межстрочный интервал текста.' ),
		$trust_h( 3, 'Заголовок третьего уровня' ),
		$trust_li( array( 'Пункт маркированного списка', array( 'Пункт со вложенным списком', array( 'Вложенный пункт', 'Ещё один вложенный пункт' ) ), 'Последний пункт' ) ),
		$trust_li( array( 'Первый шаг нумерованного списка', 'Второй шаг', 'Третий шаг' ), true ),
		$trust_h( 4, 'Заголовок четвёртого уровня' ),
		"<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\"><!-- wp:paragraph -->\n<p>Обычная цитата: так выглядит выделенная мысль без автора.</p>\n<!-- /wp:paragraph --></blockquote>\n<!-- /wp:quote -->",
		"<!-- wp:quote {\"className\":\"is-style-author\"} -->\n<blockquote class=\"wp-block-quote is-style-author\"><!-- wp:paragraph -->\n<p>Цитата со стилем «С автором»: лавандовая плашка, внизу — инициалы, имя и должность.</p>\n<!-- /wp:paragraph --><cite>Иван Петров, руководитель SEO-отдела</cite></blockquote>\n<!-- /wp:quote -->",
		"<!-- wp:quote {\"className\":\"is-style-important\"} -->\n<blockquote class=\"wp-block-quote is-style-important\"><!-- wp:paragraph -->\n<p>Цитата со стилем «Важно»: главная мысль между линиями, на сайте — с подписью «Важно».</p>\n<!-- /wp:paragraph --></blockquote>\n<!-- /wp:quote -->",
		"<!-- wp:table -->\n<figure class=\"wp-block-table\"><table class=\"has-fixed-layout\"><thead><tr><th>Параметр</th><th>Значение</th><th>Срок</th></tr></thead><tbody><tr><td>Основные</td><td></td><td></td></tr><tr><td>Скорость загрузки</td><td>до 2,5 с</td><td>1 неделя</td></tr><tr><td>Ошибки индексации</td><td>0 критичных</td><td>2 недели</td></tr></tbody></table><figcaption class=\"wp-element-caption\">Подпись таблицы</figcaption></figure>\n<!-- /wp:table -->",
		'<!-- wp:image {"id":{image_id:' . $trust_image . '},"sizeSlug":"large","linkDestination":"none"} -->' . "\n"
			. '<figure class="wp-block-image size-large"><img src="{image_url:' . $trust_image . '}" alt="Фрагмент отчёта по техническому аудиту: найденные ошибки сгруппированы по приоритету" class="wp-image-{image_id:' . $trust_image . '}"/><figcaption class="wp-element-caption">Подпись картинки: открывается на весь экран вместе с подписью.</figcaption></figure>' . "\n<!-- /wp:image -->",
		"<!-- wp:separator -->\n<hr class=\"wp-block-separator has-alpha-channel-opacity\"/>\n<!-- /wp:separator -->",
		$trust_p( 'Абзац после разделителя. Ниже — блоки темы в колонке текста.' ),
	)
);

/**
 * Данные превью блока (example.php) с картинками из demo/images.
 *
 * @param string $name Блок.
 */
$trust_example = static function ( string $name ): array {
	$file   = TRUST_DIR . '/blocks/' . $name . '/example.php';
	$values = is_readable( $file ) ? require $file : array();
	unset( $values['inner_blocks'] );
	$slide  = array(
		'image' => '{image:project-repair.jpg|Главная страница сайта компании по ремонту квартир}',
		'alt'   => 'Главная страница сайта компании по ремонту квартир',
		'title' => 'Новый сайт и SEO для компании по ремонту',
		'text'  => 'Описание слайда.',
	);
	$images = array(
		'image'          => array( 'image' => '{image:image-audit-report.jpg|Фрагмент отчёта по техническому аудиту: найденные ошибки сгруппированы по приоритету}' ),
		'video'          => array( 'poster' => '{image:video-poster.jpg|Обложка видео}' ),
		'file'           => array( 'file' => '{file:robots.txt|Пример файла robots.txt}' ),
		'cases-carousel' => array( 'slides' => array( $slide, $slide, $slide ) ),
	);
	return array_merge( $values, $images[ $name ] ?? array() );
};

/**
 * Блок с данными превью и вложенными блоками (у блоков с InnerBlocks — абзац и список).
 *
 * @param string $name Блок.
 */
$trust_block = static function ( string $name ) use ( $trust_example, $trust_p, $trust_li ): array {
	$file  = TRUST_DIR . '/blocks/' . $name . '/example.php';
	$inner = is_readable( $file ) && isset( ( require $file )['inner_blocks'] ) ? $trust_p( 'Абзац внутри блока.' ) . "\n\n" . $trust_li( array( 'Пункт списка внутри блока', 'Второй пункт' ) ) : '';
	return array( $name, $trust_example( $name ), $inner );
};

// Блоки темы в тексте «Проверки оформления» — одни и те же во всех местах.
$trust_check_blocks = array_map( $trust_block, array( 'notice', 'image', 'video', 'faq', 'quote', 'how-i-would', 'case-positions', 'cta' ) );

/**
 * Текст «Проверки оформления»: элементы и блоки, перед каждым блоком — подпись.
 */
$trust_check = array_merge(
	array( $trust_elements ),
	...array_map(
		static fn( array $block ): array => array( $trust_p( 'Блок «' . WP_Block_Type_Registry::get_instance()->get_registered( 'trust/' . $block[0] )->title . '».' ), $block ),
		$trust_check_blocks
	)
);

// «Все блоки»: всё, что можно поставить в запись, в порядке групп «плюсика».
$trust_all = array();
foreach ( Trust\Blocks::names() as $trust_name ) {
	if ( Trust\Allowed_Blocks::pages_only( 'trust/' . $trust_name ) ) {
		continue;
	}
	$trust_type  = WP_Block_Type_Registry::get_instance()->get_registered( 'trust/' . $trust_name );
	$trust_all[] = $trust_p( 'Блок «' . ( $trust_type ? $trust_type->title : $trust_name ) . '».' );
	$trust_all[] = $trust_block( $trust_name );
}

$trust_note = 'Скрытая запись для проверки оформления (видит только администратор).';

return array(
	'post'     => array(
		array(
			'key'     => 'check-design',
			'slug'    => 'proverka-oformleniya',
			'title'   => 'Проверка оформления: статья',
			'status'  => 'private',
			'excerpt' => $trust_note,
			'blocks'  => $trust_check,
		),
		array(
			'key'     => 'check-blocks',
			'slug'    => 'vse-bloki',
			'title'   => 'Все блоки',
			'status'  => 'private',
			'excerpt' => 'Скрытая запись: все блоки темы, которые можно поставить в статью, с данными превью (видит только администратор).',
			'blocks'  => array_merge( array( $trust_p( 'Все блоки темы, которые можно поставить в статью, ответ или кейс, — в порядке групп «плюсика».' ) ), $trust_all ),
		),
	),
	'question' => array(
		array(
			'key'     => 'check-design',
			'slug'    => 'proverka-oformleniya',
			'title'   => 'Проверка оформления: ответ',
			'status'  => 'private',
			'excerpt' => $trust_note,
			'blocks'  => $trust_check,
			'fields'  => array(
				'trust_question'    => 'Как выглядят элементы текста в ответе на вопрос?',
				'trust_asker'       => 'Проверка',
				'trust_asked_at'    => '20261101',
				'trust_answered_at' => '20261101',
				'trust_expert'      => '{post:team:seo-senior}',
			),
		),
	),
	'case'     => array(
		array(
			'key'     => 'check-design',
			'slug'    => 'proverka-oformleniya',
			'title'   => 'Проверка оформления: кейс',
			'status'  => 'private',
			'excerpt' => $trust_note,
			'blocks'  => $trust_check,
		),
	),
	'page'     => array(
		array(
			'path'   => 'proverka-oformleniya',
			'title'  => 'Проверка оформления: страница',
			'type'   => 'default',
			'status' => 'private',
			'blocks' => $trust_check,
		),
		array(
			'path'   => 'proverka-oformleniya-dokument',
			'title'  => 'Проверка оформления: документ',
			'type'   => 'document',
			'status' => 'private',
			'blocks' => array_merge(
				array(
					array(
						'hero-document',
						array(
							'badge'     => 'Документы',
							'revision'  => '20261101',
							'effective' => '20261101',
							'print'     => 1,
						),
					),
				),
				$trust_check
			),
		),
	),
);
