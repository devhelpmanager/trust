<?php
/**
 * Первый экран страницы сотрудника и автора (макет seo-blog/avtor.html): крошки; слева — фото и
 * соцсети, справа — плашка («Автор блога» или отдел), H1 (имя), должность, «Об авторе», «Пишет о»,
 * цифры («статей в блоге», «лет в SEO»). На телефоне (правка заказчика) — одной колонкой: имя,
 * плашка, фото, должность, соцсети 2 × 2, текст, темы, цифры (порядок — в author.css).
 *
 * Аргументы get_template_part(): profile — Trust\Author_Page::member() или ::user().
 *
 * @package Trust
 */

use Trust\Article;
use Trust\Breadcrumbs;
use Trust\Icons;
use Trust\Template_Texts;

defined( 'ABSPATH' ) || exit;

$trust_profile = (array) ( $args['profile'] ?? array() );
if ( empty( $trust_profile['name'] ) ) {
	return;
}
$trust_stats = array();
if ( $trust_profile['posts'] > 0 ) {
	$trust_stats[] = array( Article::number( $trust_profile['posts'] ), Article::plural( $trust_profile['posts'], Article::FORMS['posts'] ) . ' ' . __( 'в блоге', 'trust' ) );
}
if ( null !== $trust_profile['years'] ) {
	$trust_stats[] = array( (string) $trust_profile['years'], $trust_profile['years_label'] );
}
?>
<section class="author-hero" aria-labelledby="author-name">
	<div class="author-hero__inner">
		<?php Breadcrumbs::render( 'author-hero__crumbs' ); ?>
		<div class="author-hero__grid">
			<div class="author-side">
				<div class="author-side__photo">
					<?php if ( $trust_profile['photo'] ) : ?>
						<?php
						echo wp_get_attachment_image(
							$trust_profile['photo'],
							'large',
							false,
							array(
								'class'         => 'author-side__img',
								/* translators: %s: имя и должность. */
								'alt'           => sprintf( __( 'Фото: %s', 'trust' ), '' !== $trust_profile['alt'] ? $trust_profile['alt'] : $trust_profile['name'] ),
								'sizes'         => '(max-width: 460px) calc(100vw - 40px), (max-width: 640px) 420px, (max-width: 1200px) 30vw, 360px',
								'fetchpriority' => 'high',
								'loading'       => 'eager',
							)
						);
						?>
					<?php else : ?>
						<span class="author-side__initials" aria-hidden="true"><?php echo esc_html( $trust_profile['initials'] ); ?></span>
					<?php endif; ?>
				</div>
				<?php if ( $trust_profile['socials'] ) : ?>
					<div class="author-side__social">
						<span class="author-sub" id="author-social-title"><?php echo esc_html( Template_Texts::get( 'author_social' ) ); ?></span>
						<ul class="author-socials" aria-labelledby="author-social-title">
							<?php foreach ( $trust_profile['socials'] as $trust_social ) : ?>
								<li>
									<a class="author-social" href="<?php echo esc_url( $trust_social['url'] ); ?>" target="_blank" rel="me noopener">
										<span class="author-social__icon"><?php Icons::render( 'social-' . $trust_social['network'], array( 'size' => 18 ) ); ?></span>
										<?php echo esc_html( $trust_social['label'] ); ?>
									</a>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endif; ?>
			</div>

			<div class="author-main">
				<?php if ( '' !== $trust_profile['label'] ) : ?>
					<span class="author-main__label"><?php echo esc_html( $trust_profile['label'] ); ?></span>
				<?php endif; ?>
				<h1 class="author-main__name" id="author-name"><?php echo esc_html( $trust_profile['name'] ); ?></h1>
				<?php if ( '' !== $trust_profile['role'] ) : ?>
					<p class="author-main__role"><?php echo esc_html( $trust_profile['role'] ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $trust_profile['about'] ) : ?>
					<div class="author-main__about"><?php echo wp_kses_post( $trust_profile['about'] ); ?></div>
				<?php endif; ?>
				<?php if ( $trust_profile['topics'] ) : ?>
					<div class="author-main__topics">
						<span class="author-sub" id="author-topics-title"><?php echo esc_html( Template_Texts::get( 'author_topics' ) ); ?></span>
						<ul class="author-topics" aria-labelledby="author-topics-title">
							<?php foreach ( $trust_profile['topics'] as $trust_topic ) : ?>
								<li>
									<?php if ( '' !== $trust_topic['url'] ) : ?>
										<a class="author-topic" href="<?php echo esc_url( $trust_topic['url'] ); ?>"><?php echo esc_html( $trust_topic['name'] ); ?></a>
									<?php else : ?>
										<span class="author-topic"><?php echo esc_html( $trust_topic['name'] ); ?></span>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endif; ?>
				<?php if ( $trust_stats ) : ?>
					<dl class="author-stats">
						<?php foreach ( $trust_stats as $trust_stat ) : ?>
							<div class="author-stats__item">
								<dt class="author-stats__label"><?php echo esc_html( $trust_stat[1] ); ?></dt>
								<dd class="author-stats__value"><?php echo esc_html( $trust_stat[0] ); ?></dd>
							</div>
						<?php endforeach; ?>
					</dl>
				<?php endif; ?>
			</div>
		</div>
	</div>
</section>
