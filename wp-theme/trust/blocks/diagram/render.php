<?php
/**
 * Блок «Главная диаграмма» (шаг 4.19, макет bloki-uslug/1.1-diagramma-oval.html).
 *
 * Шапка секции, объёмный овал из долей работ (Trust\Diagram::segments()) и лента карточек работ
 * по кругу: стрелки, точки, свайп, перетаскивание мышью, жест тачпада, нажатие на соседнюю
 * карточку или на долю овала. Активная карточка окрашена в цвет своей доли; на овале её доля
 * поднята, в центре — её процент. Сначала открыта первая работа.
 *
 * Лента: копии всех карточек слева и справа от настоящих (для движения по кругу; копии — без
 * заголовков и ссылок), настоящие — посередине. Все карточки, кроме активной, — inert: это превью
 * соседей (полупрозрачные, как в макете), недоступные с клавиатуры и скрытые от скринридеров.
 * Сдвиг ленты — CSS-переменная --i (номер карточки в ленте), её меняет view.js.
 *
 * Переменные SCF: $block (array), $is_preview (bool), $post_id (int|string).
 *
 * @package Trust
 */

use Trust\Blocks;
use Trust\Diagram;
use Trust\Icons;

defined( 'ABSPATH' ) || exit;

$trust_works              = Diagram::works();
$trust_count              = count( $trust_works );
$trust_title_id           = Blocks::uid( $block, 'title' );
list( , $trust_bg_class ) = Blocks::background( array( 'lavender', 'white' ), 'lavender' );

if ( $trust_count < Diagram::MIN ) {
	if ( ! empty( $is_preview ) ) {
		echo Blocks::editor_warning( __( 'Главная диаграмма: добавьте от 3 до 7 работ с названием и процентом.', 'trust' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- разметка темы.
	}
	return;
}

$trust_segments = Diagram::segments( array_column( $trust_works, 'percent' ) );
$trust_impact   = Blocks::text( 'impact_label', __( 'Влияние на общий результат', 'trust' ) );
$trust_more     = Blocks::text( 'more_label', __( 'Подробнее', 'trust' ) );
$trust_total    = str_pad( (string) $trust_count, 2, '0', STR_PAD_LEFT );
$trust_title    = trim( (string) get_field( 'title' ) );

// Доли — от дальней к ближней: ближняя рисуется поверх.
$trust_order = array_keys( $trust_segments );
usort( $trust_order, static fn( $a, $b ) => $trust_segments[ $a ]['depth'] <=> $trust_segments[ $b ]['depth'] );

/**
 * Карточка работы.
 *
 * @param int  $i    Номер работы.
 * @param bool $real Настоящая карточка (заголовок H3, ссылка) или копия для движения по кругу.
 * @param bool $on   Активная.
 */
$trust_card = static function ( int $i, bool $real, bool $on ) use ( $trust_works, $trust_segments, $trust_impact, $trust_more, $trust_total ): void {
	$work = $trust_works[ $i ];
	$pct  = $trust_segments[ $i ]['pct'];
	$tag  = $real ? 'h3' : 'div';
	?>
	<article class="b-diagram__card is-c<?php echo esc_attr( (string) ( $i + 1 ) ); ?><?php echo $on ? ' is-active' : ''; ?>" data-diagram-card="<?php echo esc_attr( (string) $i ); ?>" data-pct="<?php echo esc_attr( (string) $pct ); ?>"<?php echo $real ? '' : ' data-diagram-copy'; ?><?php echo $on ? '' : ' inert'; ?>>
		<span class="b-diagram__stripe" aria-hidden="true"></span>
		<span class="b-diagram__num"><span class="b-diagram__dot" aria-hidden="true"></span><?php echo esc_html( str_pad( (string) ( $i + 1 ), 2, '0', STR_PAD_LEFT ) . ' / ' . $trust_total ); ?></span>
		<<?php echo esc_html( $tag ); ?> class="b-diagram__name"><?php echo esc_html( $work['name'] ); ?></<?php echo esc_html( $tag ); ?>>
		<?php if ( '' !== $work['description'] ) : ?>
			<p class="b-diagram__desc"><?php echo esc_html( $work['description'] ); ?></p>
		<?php endif; ?>
		<div class="b-diagram__foot">
			<div class="b-diagram__impact">
				<span class="b-diagram__impact-row"><span><?php echo esc_html( $trust_impact ); ?></span><b><?php echo esc_html( $pct . '%' ); ?></b></span>
				<span class="b-diagram__meter" aria-hidden="true"><span style="width: <?php echo esc_attr( (string) $pct ); ?>%"></span></span>
			</div>
			<?php if ( $work['link'] ) : ?>
				<?php
				$arrow = Icons::svg(
					'arrow-right',
					array(
						'size'         => 16,
						'stroke_width' => 2.2,
					)
				);
				?>
				<?php if ( $real ) : ?>
					<a class="b-diagram__more" href="<?php echo esc_url( $work['link']['url'] ); ?>"<?php echo ! empty( $work['link']['target'] ) ? ' target="_blank" rel="noopener"' : ''; ?> draggable="false"><?php echo esc_html( $trust_more ); ?><?php echo $arrow; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG из спрайта темы. ?></a>
				<?php else : ?>
					<span class="b-diagram__more" aria-hidden="true"><?php echo esc_html( $trust_more ); ?><?php echo $arrow; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG из спрайта темы. ?></span>
				<?php endif; ?>
			<?php endif; ?>
		</div>
	</article>
	<?php
};
?>
<section class="b-diagram <?php echo esc_attr( $trust_bg_class ); ?>"<?php echo Blocks::section_attrs( $trust_title_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- атрибуты экранированы. ?> data-diagram data-count="<?php echo esc_attr( (string) $trust_count ); ?>">
	<div class="b-diagram__wrap">
		<?php Blocks::section_head( 'b-diagram__head section-head--wide', $trust_title_id ); ?>

		<div class="b-diagram__oval" aria-hidden="true">
			<svg class="b-diagram__shadow" viewBox="0 0 800 360" focusable="false"><ellipse cx="400" cy="216" rx="328" ry="144"/></svg>
			<?php foreach ( $trust_order as $trust_i ) : ?>
				<?php $trust_seg = $trust_segments[ $trust_i ]; ?>
				<svg class="b-diagram__seg is-c<?php echo esc_attr( (string) ( $trust_i + 1 ) ); ?><?php echo 0 === $trust_i ? ' is-active' : ''; ?>" viewBox="0 0 800 360" focusable="false" data-diagram-seg="<?php echo esc_attr( (string) $trust_i ); ?>">
					<?php foreach ( array( 'off', 'on' ) as $trust_state ) : ?>
						<g class="b-diagram__<?php echo esc_attr( $trust_state ); ?>">
							<?php if ( '' !== $trust_seg[ $trust_state ]['ends'] ) : ?>
								<path class="b-diagram__end" d="<?php echo esc_attr( $trust_seg[ $trust_state ]['ends'] ); ?>"/>
							<?php endif; ?>
							<?php if ( '' !== $trust_seg[ $trust_state ]['inner'] ) : ?>
								<path class="b-diagram__in" d="<?php echo esc_attr( $trust_seg[ $trust_state ]['inner'] ); ?>"/>
							<?php endif; ?>
							<?php if ( '' !== $trust_seg[ $trust_state ]['outer'] ) : ?>
								<path class="b-diagram__out" d="<?php echo esc_attr( $trust_seg[ $trust_state ]['outer'] ); ?>"/>
							<?php endif; ?>
							<path class="b-diagram__top" d="<?php echo esc_attr( $trust_seg[ $trust_state ]['top'] ); ?>"/>
						</g>
					<?php endforeach; ?>
				</svg>
			<?php endforeach; ?>
			<?php foreach ( $trust_segments as $trust_i => $trust_seg ) : ?>
				<span class="b-diagram__label<?php echo 0 === $trust_i ? ' is-active' : ''; ?> is-c<?php echo esc_attr( (string) ( $trust_i + 1 ) ); ?>" data-diagram-label="<?php echo esc_attr( (string) $trust_i ); ?>" style="left: <?php echo esc_attr( $trust_seg['x'] ); ?>%; --y: <?php echo esc_attr( $trust_seg['y'] ); ?>%"><?php echo esc_html( $trust_seg['pct'] . '%' ); ?></span>
			<?php endforeach; ?>
			<span class="b-diagram__center is-c1" data-diagram-center>
				<span class="b-diagram__big" data-diagram-big><?php echo esc_html( $trust_segments[0]['pct'] . '%' ); ?></span>
				<span class="b-diagram__cname" data-diagram-cname><?php echo esc_html( $trust_works[0]['name'] ); ?></span>
			</span>
		</div>
	</div>

	<div class="b-diagram__viewport" role="region" aria-roledescription="<?php esc_attr_e( 'карусель', 'trust' ); ?>" aria-label="<?php echo esc_attr( '' !== $trust_title ? $trust_title : __( 'Работы', 'trust' ) ); ?>" data-diagram-viewport>
		<div class="b-diagram__track" data-diagram-track style="--i: <?php echo esc_attr( (string) $trust_count ); ?>">
			<?php
			foreach ( array( false, true, false ) as $trust_real ) {
				for ( $trust_i = 0; $trust_i < $trust_count; $trust_i++ ) {
					$trust_card( $trust_i, $trust_real, $trust_real && 0 === $trust_i );
				}
			}
			?>
		</div>
	</div>

	<div class="b-diagram__nav">
		<button type="button" class="b-diagram__arrow" data-diagram-prev aria-label="<?php esc_attr_e( 'Предыдущая работа', 'trust' ); ?>">
			<?php
			Icons::render(
				'arrow-left',
				array(
					'size'         => 20,
					'stroke_width' => 2.2,
				)
			);
			?>
		</button>
		<div class="b-diagram__dots">
			<?php foreach ( $trust_works as $trust_i => $trust_work ) : ?>
				<?php /* translators: 1: номер работы, 2: название. */ ?>
				<button type="button" class="b-diagram__dot-btn is-c<?php echo esc_attr( (string) ( $trust_i + 1 ) ); ?><?php echo 0 === $trust_i ? ' is-active' : ''; ?>" data-diagram-dot="<?php echo esc_attr( (string) $trust_i ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Работа %1$d: %2$s', 'trust' ), $trust_i + 1, $trust_work['name'] ) ); ?>" aria-current="<?php echo 0 === $trust_i ? 'true' : 'false'; ?>"><span></span></button>
			<?php endforeach; ?>
		</div>
		<button type="button" class="b-diagram__arrow" data-diagram-next aria-label="<?php esc_attr_e( 'Следующая работа', 'trust' ); ?>">
			<?php
			Icons::render(
				'arrow-right',
				array(
					'size'         => 20,
					'stroke_width' => 2.2,
				)
			);
			?>
		</button>
	</div>
</section>
