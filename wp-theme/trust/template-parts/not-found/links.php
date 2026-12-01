<?php
/**
 * «Куда можно перейти» (макет portfolio-blog-404/404.html): H2 и карточки-ссылки — значок,
 * заголовок, подпись. Ссылки — «Настройки сайта → Страница 404»; нет ссылок — раздела нет.
 * Показывается на странице 404 и на странице поиска, если ничего не нашлось.
 *
 * @package Trust
 */

use Trust\Icons;
use Trust\Not_Found;

defined( 'ABSPATH' ) || exit;

$trust_links = Not_Found::links();
if ( ! $trust_links ) {
	return;
}
?>
<section class="nf-links" aria-labelledby="nf-links-title">
	<div class="nf-links__inner">
		<h2 class="section-title nf-links__title" id="nf-links-title"><?php echo esc_html( Not_Found::text( 'go_title' ) ); ?></h2>
		<ul class="nf-links__list">
			<?php foreach ( $trust_links as $trust_link ) : ?>
				<li class="nf-links__item">
					<a class="nf-link" href="<?php echo esc_url( $trust_link['url'] ); ?>"<?php echo '_blank' === $trust_link['target'] ? ' target="_blank" rel="noopener"' : ''; ?>>
						<span class="nf-link__icon" aria-hidden="true">
							<?php
							Icons::render(
								$trust_link['icon'],
								array(
									'size'         => 24,
									'stroke'       => 'var(--c-violet)',
									'stroke_width' => 1.9,
								)
							);
							?>
						</span>
						<span class="nf-link__body">
							<span class="nf-link__title"><?php echo esc_html( $trust_link['title'] ); ?></span>
							<?php if ( '' !== $trust_link['text'] ) : ?>
								<span class="nf-link__text"><?php echo esc_html( $trust_link['text'] ); ?></span>
							<?php endif; ?>
						</span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
</section>
