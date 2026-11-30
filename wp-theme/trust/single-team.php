<?php
/**
 * Страница сотрудника и автора (ТЗ, раздел 6.2; макет seo-blog/avtor.html): первый экран профиля
 * (template-parts/author/profile.php) и «Статьи автора» — статьи связанного пользователя WordPress,
 * 12 на странице, /komanda/<сотрудник>/page/N/ (Trust\Author_Page). Микроразметка — ProfilePage →
 * Person (Trust\Schema\Graph).
 *
 * @package Trust
 */

use Trust\Author_Page;
use Trust\Schema\Graph;

defined( 'ABSPATH' ) || exit;

$trust_member = get_queried_object();
if ( ! $trust_member instanceof WP_Post ) {
	get_template_part( 'index' );
	return;
}
$trust_paged = max( 1, (int) get_query_var( 'paged' ) );
$trust_list  = Author_Page::posts( Author_Page::user_id( $trust_member ), $trust_paged );

foreach ( $trust_list['posts'] as $trust_item ) {
	Graph::item( (string) get_permalink( $trust_item ), get_the_title( $trust_item ) );
}

get_header();

get_template_part( 'template-parts/author/profile', null, array( 'profile' => Author_Page::member( $trust_member ) ) );
get_template_part(
	'template-parts/author/posts',
	null,
	array(
		'posts' => $trust_list['posts'],
		'paged' => $trust_paged,
		'pages' => $trust_list['pages'],
		'link'  => static fn( int $n ): string => Author_Page::url( $trust_member, $n ),
	)
);

get_footer();
