<?php
/**
 * «Читайте также» под статьёй (макет seo-blog/statya.html, RecentPosts variant="related"):
 * лавандовая секция, надзаголовок «Блог», H2, кнопка «Все статьи»; три карточки статей
 * (Trust\Article::related(): общие теги, затем рубрика, затем новые) — в ряд, на узком экране
 * листаются вбок. Секция — общая «заголовок — карточки — „Все …“» (template-parts/more-section.php,
 * шаг 8.1). Тексты — «Настройки сайта → Тексты шаблонов». Нет других статей — не выводится.
 *
 * Аргументы get_template_part(): post (WP_Post).
 *
 * @package Trust
 */

use Trust\Article;
use Trust\Blog;
use Trust\Template_Texts;

defined( 'ABSPATH' ) || exit;

$trust_post = $args['post'] ?? null;
if ( ! $trust_post instanceof WP_Post ) {
	return;
}
$trust_related = Article::related( $trust_post, 3 );
if ( ! $trust_related ) {
	return;
}
$trust_more = Template_Texts::get( 'post_related_more' );

ob_start();
foreach ( $trust_related as $trust_item ) {
	get_template_part(
		'template-parts/cards/post',
		null,
		array(
			'post'  => $trust_item,
			'size'  => 'sm',
			'sizes' => '(max-width: 760px) 82vw, 384px',
		)
	);
}
get_template_part(
	'template-parts/more-section',
	null,
	array(
		'class'      => 'post-related trust-bg-lavender',
		'title_id'   => 'post-related-title',
		'eyebrow'    => Template_Texts::get( 'post_related_label' ),
		'title'      => Template_Texts::get( 'post_related' ),
		'url'        => '' !== $trust_more ? Blog::index_url() : '',
		'label'      => $trust_more,
		'list_class' => 'post-cards post-related__list',
		'items'      => (string) ob_get_clean(),
	)
);
