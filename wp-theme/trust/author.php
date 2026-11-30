<?php
/**
 * Архив автора WordPress (/author/<логин>/). Автор, связанный с сотрудником, сюда не попадает:
 * Trust\Author_Page::template_redirect() отправляет его 301-редиректом на страницу сотрудника.
 * Без связи — тот же вид по данным пользователя: имя, «Биографические сведения», число статей
 * и его статьи по 12 на странице.
 *
 * @package Trust
 */

use Trust\Author_Page;
use Trust\Schema\Graph;

defined( 'ABSPATH' ) || exit;

global $wp_query;

$trust_user = get_queried_object();
if ( ! $trust_user instanceof WP_User ) {
	get_template_part( 'index' );
	return;
}
$trust_paged = max( 1, (int) get_query_var( 'paged' ) );

foreach ( $wp_query->posts as $trust_item ) {
	Graph::item( (string) get_permalink( $trust_item ), get_the_title( $trust_item ) );
}

get_header();

get_template_part( 'template-parts/author/profile', null, array( 'profile' => Author_Page::user( $trust_user ) ) );
get_template_part(
	'template-parts/author/posts',
	null,
	array(
		'posts' => $wp_query->posts,
		'paged' => $trust_paged,
		'pages' => (int) $wp_query->max_num_pages,
	)
);

get_footer();
