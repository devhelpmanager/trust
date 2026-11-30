<?php
/**
 * «Статьи автора» (макет seo-blog/avtor.html): H2, «Страница N из M», карточки статей по 3 в ряд
 * (карточки списка блога), пагинация. Нет статей — секции нет.
 *
 * Аргументы get_template_part(): posts (WP_Post[]), paged, pages, link (callable: адрес страницы N).
 *
 * @package Trust
 */

use Trust\Author_Page;
use Trust\Pagination;
use Trust\Template_Texts;

defined( 'ABSPATH' ) || exit;

$trust_posts = (array) ( $args['posts'] ?? array() );
if ( ! $trust_posts ) {
	return;
}
$trust_paged = max( 1, (int) ( $args['paged'] ?? 1 ) );
$trust_pages = max( 1, (int) ( $args['pages'] ?? 1 ) );
$trust_link  = $args['link'] ?? null;
?>
<section class="post-list author-posts" id="<?php echo esc_attr( Author_Page::ANCHOR ); ?>" aria-labelledby="posts-title">
	<div class="post-list__inner">
		<div class="post-list__head">
			<h2 class="section-title post-list__title" id="posts-title"><?php echo esc_html( Template_Texts::get( 'author_posts' ) ); ?></h2>
			<?php /* translators: 1: номер страницы, 2: всего страниц. */ ?>
			<span class="post-list__page"><?php echo esc_html( sprintf( __( 'Страница %1$d из %2$d', 'trust' ), $trust_paged, $trust_pages ) ); ?></span>
		</div>
		<ul class="post-cards post-cards--sm">
			<?php
			foreach ( $trust_posts as $trust_item ) {
				get_template_part( 'template-parts/cards/post', null, array( 'post' => $trust_item ) );
			}
			?>
		</ul>
		<?php echo Pagination::render( $trust_paged, $trust_pages, Author_Page::ANCHOR, array( 'nav' => __( 'Страницы статей автора', 'trust' ) ), is_callable( $trust_link ) ? $trust_link : null ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- экранировано в Pagination::render(). ?>
	</div>
</section>
