<?php
/**
 * Секция «заголовок — карточки — кнопка „Все …“» (общая: «Похожие кейсы» на странице кейса,
 * «Другие ответы» на странице ответа, «Читайте также» под статьёй, «Популярные статьи» на 404).
 * Стили — .more-sec и .more-grid в main.css: кнопка плоская, справа от заголовка; где рядом не
 * помещается — под карточками во всю ширину (правка заказчика).
 *
 * Аргументы ($args):
 * - class      — классы секции (фон, отступы — у страницы);
 * - title_id   — id заголовка;
 * - eyebrow    — необязательный надзаголовок над H2 («Блог»);
 * - title      — заголовок (H2);
 * - url, label — кнопка «Все …» (пустой адрес — без кнопки);
 * - list_class — классы списка карточек;
 * - items      — разметка карточек (<li>…</li>), уже экранированная;
 * - note       — необязательная строка под карточками (уже экранированная разметка).
 *
 * @package Trust
 */

use Trust\Icons;

defined( 'ABSPATH' ) || exit;

$trust_args = wp_parse_args(
	$args ?? array(),
	array(
		'class'      => '',
		'title_id'   => '',
		'eyebrow'    => '',
		'title'      => '',
		'url'        => '',
		'label'      => '',
		'list_class' => '',
		'items'      => '',
		'note'       => '',
	)
);
?>
<section class="more-sec <?php echo esc_attr( $trust_args['class'] ); ?>" aria-labelledby="<?php echo esc_attr( $trust_args['title_id'] ); ?>">
	<div class="more-grid">
		<?php if ( '' !== $trust_args['eyebrow'] ) : ?>
			<div class="section-head more-grid__title">
				<span class="eyebrow"><?php echo esc_html( $trust_args['eyebrow'] ); ?></span>
				<h2 class="section-title" id="<?php echo esc_attr( $trust_args['title_id'] ); ?>"><?php echo esc_html( $trust_args['title'] ); ?></h2>
			</div>
		<?php else : ?>
			<h2 class="section-title more-grid__title" id="<?php echo esc_attr( $trust_args['title_id'] ); ?>"><?php echo esc_html( $trust_args['title'] ); ?></h2>
		<?php endif; ?>
		<ul class="more-grid__list <?php echo esc_attr( $trust_args['list_class'] ); ?>" aria-labelledby="<?php echo esc_attr( $trust_args['title_id'] ); ?>">
			<?php echo $trust_args['items']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- карточки экранированы при сборке. ?>
		</ul>
		<?php if ( '' !== $trust_args['url'] ) : ?>
			<a class="btn btn--outline btn--flat more-grid__all" href="<?php echo esc_url( $trust_args['url'] ); ?>">
				<?php
				echo esc_html( $trust_args['label'] );
				Icons::render(
					'arrow-right',
					array(
						'size'         => 16,
						'stroke_width' => 2,
					)
				);
				?>
			</a>
		<?php endif; ?>
		<?php if ( '' !== $trust_args['note'] ) : ?>
			<p class="more-grid__note"><?php echo $trust_args['note']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- экранировано при сборке. ?></p>
		<?php endif; ?>
	</div>
</section>
