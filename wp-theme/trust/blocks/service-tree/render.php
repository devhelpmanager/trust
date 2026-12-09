<?php
/**
 * Блок «Древо услуг» (шаг 4.19, макет bloki-uslug/2.1-drevo-uslug.html).
 *
 * Компьютер: тёмная карточка главной услуги слева, ветки к 2–3 карточкам дочерних услуг справа.
 * Планшет и телефон (место уже 1040 px): древо вертикальное — главная карточка сверху, дочерние
 * под ней на «стволе». Каждая дочерняя услуга — карточка-ссылка; наведение или фокус подсвечивает
 * карточку и ветку к ней (только CSS). Карточки одной высоты; ветки нарисованы в процентах высоты
 * списка (SVG без сохранения пропорций), поэтому сходятся к центрам карточек при любой высоте.
 *
 * Переменные SCF: $block (array), $is_preview (bool), $post_id (int|string).
 *
 * @package Trust
 */

use Trust\Blocks;
use Trust\Icons;
use Trust\Ru;

defined( 'ABSPATH' ) || exit;

$trust_items = array();
foreach ( (array) get_field( 'items' ) as $trust_row ) {
	$trust_name = trim( (string) ( $trust_row['name'] ?? '' ) );
	if ( '' === $trust_name ) {
		continue;
	}
	$trust_link    = $trust_row['link'] ?? null;
	$trust_items[] = array(
		'name'   => $trust_name,
		'desc'   => trim( (string) ( $trust_row['description'] ?? '' ) ),
		'tags'   => array_slice( array_values( array_filter( array_map( 'trim', explode( ',', (string) ( $trust_row['tags'] ?? '' ) ) ), 'strlen' ) ), 0, 3 ),
		'link'   => is_array( $trust_link ) && ! empty( $trust_link['url'] ) ? $trust_link : null,
		'letter' => 'icon' === ( $trust_row['mark'] ?? 'letter' ) ? '' : mb_substr( trim( (string) ( $trust_row['letter'] ?? '' ) ), 0, 2 ),
		'icon'   => (string) ( $trust_row['icon'] ?? '' ),
		'tone'   => Blocks::tone( $trust_row['color'] ?? '', 'violet' ),
	);
}
$trust_items = array_slice( $trust_items, 0, 3 );
$trust_count = count( $trust_items );

if ( $trust_count < 2 ) {
	if ( ! empty( $is_preview ) ) {
		echo Blocks::editor_warning( __( 'Древо услуг: добавьте 2 или 3 дочерние услуги.', 'trust' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- разметка темы.
	}
	return;
}

list( , $trust_bg_class ) = Blocks::background( array( 'lavender', 'white' ), 'lavender-dots' );
$trust_title_id           = Blocks::uid( $block, 'title' );
$trust_root_title         = Blocks::text( 'root_title', __( 'Продвижение под поисковую систему', 'trust' ) );
$trust_root_text          = trim( (string) get_field( 'root_text' ) );
$trust_root_icon          = (string) get_field( 'root_icon' );
$trust_root_icon          = Icons::exists( $trust_root_icon ) ? $trust_root_icon : 'raketa';
$trust_badge              = false !== get_field( 'badge' );
$trust_badge_text         = get_field( 'badge_text' );
$trust_badge_text         = null === $trust_badge_text ? __( 'можно по отдельности', 'trust' ) : trim( (string) $trust_badge_text );
$trust_more               = Blocks::text( 'more_label', __( 'Подробнее', 'trust' ) );
$trust_count_label        = Ru::count( $trust_count, array( __( 'направление', 'trust' ), __( 'направления', 'trust' ), __( 'направлений', 'trust' ) ) )
	. ( '' !== $trust_badge_text ? ' — ' . $trust_badge_text : '' );

// Центры карточек по высоте списка, %: карточки одной высоты (204 px в макете), между ними 24 px.
$trust_height = $trust_count * 204 + ( $trust_count - 1 ) * 24;
$trust_ys     = array();
for ( $trust_i = 0; $trust_i < $trust_count; $trust_i++ ) {
	$trust_ys[] = round( ( $trust_i * 228 + 102 ) / $trust_height * 100, 2 );
}
?>
<section class="b-tree <?php echo esc_attr( $trust_bg_class ); ?>"<?php echo Blocks::section_attrs( $trust_title_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- атрибуты экранированы. ?>>
	<div class="b-tree__inner">
		<?php Blocks::section_head( 'b-tree__head section-head--wide', $trust_title_id ); ?>

		<div class="b-tree__tree">
			<div class="b-tree__root">
				<div class="b-tree__root-top">
					<span class="b-tree__root-icon" aria-hidden="true">
						<?php
						Icons::render(
							$trust_root_icon,
							array(
								'size'         => 34,
								'stroke_width' => 1.9,
							)
						);
						?>
					</span>
					<h3 class="b-tree__root-title"><?php echo esc_html( $trust_root_title ); ?></h3>
				</div>
				<?php if ( '' !== $trust_root_text ) : ?>
					<p class="b-tree__root-text"><?php echo esc_html( $trust_root_text ); ?></p>
				<?php endif; ?>
				<?php if ( $trust_badge ) : ?>
					<span class="b-tree__badge"><span class="b-tree__badge-dot" aria-hidden="true"></span><?php echo esc_html( $trust_count_label ); ?></span>
				<?php endif; ?>
			</div>

			<div class="b-tree__branch">
				<div class="b-tree__links" aria-hidden="true">
					<svg class="b-tree__curves" viewBox="0 0 120 100" preserveAspectRatio="none" focusable="false">
						<?php foreach ( $trust_items as $trust_i => $trust_item ) : ?>
							<path class="b-tree__curve is-k<?php echo esc_attr( (string) ( $trust_i + 1 ) ); ?> <?php echo esc_attr( $trust_item['tone'] ); ?>" d="<?php echo esc_attr( 'M8 50C64 50 56 ' . $trust_ys[ $trust_i ] . ' 108 ' . $trust_ys[ $trust_i ] ); ?>" vector-effect="non-scaling-stroke"/>
						<?php endforeach; ?>
					</svg>
					<span class="b-tree__hub"></span>
					<?php foreach ( $trust_items as $trust_i => $trust_item ) : ?>
						<span class="b-tree__end is-k<?php echo esc_attr( (string) ( $trust_i + 1 ) ); ?> <?php echo esc_attr( $trust_item['tone'] ); ?>" style="top: <?php echo esc_attr( (string) $trust_ys[ $trust_i ] ); ?>%"></span>
					<?php endforeach; ?>
				</div>

				<ul class="b-tree__list">
					<?php foreach ( $trust_items as $trust_i => $trust_item ) : ?>
						<?php $trust_tag = $trust_item['link'] ? 'a' : 'div'; ?>
						<li class="b-tree__item is-k<?php echo esc_attr( (string) ( $trust_i + 1 ) ); ?> <?php echo esc_attr( $trust_item['tone'] ); ?>">
							<span class="b-tree__elbow" aria-hidden="true"></span>
							<<?php echo esc_html( $trust_tag ); ?> class="b-tree__card"<?php echo $trust_item['link'] ? ' href="' . esc_url( $trust_item['link']['url'] ) . '"' . ( ! empty( $trust_item['link']['target'] ) ? ' target="_blank" rel="noopener"' : '' ) : ''; ?>>
								<span class="b-tree__top">
									<span class="b-tree__mark" aria-hidden="true">
										<?php if ( '' !== $trust_item['letter'] ) : ?>
											<span class="b-tree__letter"><?php echo esc_html( $trust_item['letter'] ); ?></span>
										<?php else : ?>
											<?php
											Icons::render(
												Icons::exists( $trust_item['icon'] ) ? $trust_item['icon'] : 'ii-zvezdy',
												array(
													'size' => 26,
													'stroke_width' => 1.9,
												)
											);
											?>
										<?php endif; ?>
									</span>
									<span class="b-tree__name"><?php echo esc_html( $trust_item['name'] ); ?></span>
								</span>
								<?php if ( '' !== $trust_item['desc'] ) : ?>
									<span class="b-tree__desc"><?php echo esc_html( $trust_item['desc'] ); ?></span>
								<?php endif; ?>
								<?php if ( $trust_item['tags'] || $trust_item['link'] ) : ?>
									<span class="b-tree__foot">
										<?php foreach ( $trust_item['tags'] as $trust_tag_text ) : ?>
											<span class="b-tree__tag"><?php echo esc_html( $trust_tag_text ); ?></span>
										<?php endforeach; ?>
										<?php if ( $trust_item['link'] ) : ?>
											<span class="b-tree__more">
												<?php echo esc_html( $trust_more ); ?>
												<?php
												Icons::render(
													'arrow-right',
													array(
														'size'         => 16,
														'stroke_width' => 2.2,
													)
												);
												?>
											</span>
										<?php endif; ?>
									</span>
								<?php endif; ?>
							</<?php echo esc_html( $trust_tag ); ?>>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		</div>
	</div>
</section>
