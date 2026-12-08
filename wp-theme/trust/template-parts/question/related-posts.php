<?php
/**
 * «Статьи по теме из блога» сбоку от ответа (макет seo-vopros/otvet.html): рубрика и заголовок
 * статьи, «Все статьи блога». От 1024 px колонка едет вместе со страницей, на меньших экранах —
 * под ответом (answer.css). Статьи — Trust\Answer_Page::related().
 *
 * Аргументы get_template_part(): posts (WP_Post[]).
 *
 * @package Trust
 */

use Trust\Blog;
use Trust\Icons;
use Trust\Template_Texts;

defined( 'ABSPATH' ) || exit;

$trust_posts = (array) ( $args['posts'] ?? array() );
if ( ! $trust_posts ) {
	return;
}
$trust_blog = (int) get_option( 'page_for_posts' );
$trust_blog = $trust_blog && 'publish' === get_post_status( $trust_blog ) ? (string) get_permalink( $trust_blog ) : '';
?>
<aside class="answer-aside sticky-side" aria-labelledby="related-title">
	<div class="answer-aside__card">
		<h2 class="answer-aside__title" id="related-title"><?php echo esc_html( Template_Texts::get( 'answer_related' ) ); ?></h2>
		<ul class="answer-aside__list">
			<?php
			foreach ( $trust_posts as $trust_item ) :
				$trust_rubric = Blog::rubric( $trust_item );
				?>
				<li>
					<a class="answer-aside__link" href="<?php echo esc_url( get_permalink( $trust_item ) ); ?>">
						<?php if ( $trust_rubric ) : ?>
							<span class="answer-aside__rubric"><?php echo esc_html( $trust_rubric->name ); ?></span>
						<?php endif; ?>
						<span class="answer-aside__name"><?php echo esc_html( get_the_title( $trust_item ) ); ?></span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ( '' !== $trust_blog ) : ?>
			<a class="answer-aside__more" href="<?php echo esc_url( $trust_blog ); ?>">
				<?php echo esc_html( Template_Texts::get( 'answer_blog' ) ); ?>
				<?php
				Icons::render(
					'arrow-right',
					array(
						'size'         => 16,
						'stroke_width' => 2.2,
					)
				);
				?>
			</a>
		<?php endif; ?>
	</div>
</aside>
