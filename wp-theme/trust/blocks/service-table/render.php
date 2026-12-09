<?php
/**
 * Блок «Таблица услуг» (шаг 4.19, макет bloki-uslug/3.1-tablica-uslug.html).
 *
 * Шапка секции и поиск, колонки услуг (1–4), плашка «Не нашли нужный вариант?».
 * Компьютер (место от 1040 px): одна таблица, строки колонок выровнены по высоте (CSS subgrid),
 * одна кнопка «Показать ещё» на всю таблицу. Планшет и телефон: каждая колонка — своя карточка
 * (на планшете услуги в две колонки), у каждой своя «Показать ещё».
 *
 * Сколько услуг видно сразу — отдельно для компьютера, планшета и телефона: у ячейки сверх числа
 * класс is-over-d / is-over-t / is-over-p, скрывают их стили блока по ширине места. view.js — поиск
 * и «Показать ещё»; разметка с сервера уже в начальном виде (без скачка вёрстки).
 *
 * Переменные SCF: $block (array), $is_preview (bool), $post_id (int|string).
 *
 * @package Trust
 */

use Trust\Block_Texts;
use Trust\Blocks;
use Trust\Icons;
use Trust\Ru;

defined( 'ABSPATH' ) || exit;

// Колонки.
$trust_cols = array();
foreach ( array_slice( (array) get_field( 'columns' ), 0, 4 ) as $trust_row ) {
	$trust_cols[] = array(
		'title'    => trim( (string) ( $trust_row['title'] ?? '' ) ),
		'caption'  => trim( (string) ( $trust_row['caption'] ?? '' ) ),
		'icon'     => (string) ( $trust_row['icon'] ?? '' ),
		'tone'     => Blocks::tone( $trust_row['color'] ?? '', 'violet' ),
		'services' => array(),
	);
}

// Услуги — в свои колонки; услуга несуществующей колонки не выводится.
$trust_lost = 0;
foreach ( (array) get_field( 'services' ) as $trust_row ) {
	$trust_name = trim( (string) ( $trust_row['name'] ?? '' ) );
	$trust_col  = (int) ( $trust_row['column'] ?? 1 ) - 1;
	if ( '' === $trust_name ) {
		continue;
	}
	if ( ! isset( $trust_cols[ $trust_col ] ) ) {
		++$trust_lost;
		continue;
	}
	$trust_link                             = $trust_row['link'] ?? null;
	$trust_desc                             = trim( (string) ( $trust_row['description'] ?? '' ) );
	$trust_cols[ $trust_col ]['services'][] = array(
		'name' => $trust_name,
		'desc' => $trust_desc,
		'text' => 'text' === ( $trust_row['mark'] ?? 'icon' ) ? mb_substr( trim( (string) ( $trust_row['text'] ?? '' ) ), 0, 4 ) : '',
		'icon' => (string) ( $trust_row['icon'] ?? '' ),
		'link' => is_array( $trust_link ) && ! empty( $trust_link['url'] ) ? $trust_link : null,
		'find' => str_replace( 'ё', 'е', mb_strtolower( $trust_name . ' ' . $trust_desc ) ),
	);
}
$trust_cols = array_values( array_filter( $trust_cols, static fn( $col ) => '' !== $col['title'] ) );

if ( ! $trust_cols || ! array_filter( array_column( $trust_cols, 'services' ) ) ) {
	if ( ! empty( $is_preview ) ) {
		echo Blocks::editor_warning( __( 'Таблица услуг: добавьте колонки и услуги в настройках блока.', 'trust' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- разметка темы.
	}
	return;
}

list( , $trust_bg_class ) = Blocks::background( array( 'lavender', 'white' ), 'lavender' );
$trust_title_id           = Blocks::uid( $block, 'title' );
$trust_more               = Blocks::text( 'more_label', __( 'Подробнее', 'trust' ) );
$trust_search             = false !== get_field( 'search' );
$trust_placeholder        = Blocks::text( 'search_placeholder', __( 'Найти услугу, например «маркетплейс»', 'trust' ) );
$trust_limit              = static function ( string $name, int $fallback ): int {
	$value = (int) get_field( $name );
	return $value > 0 ? $value : $fallback;
};
$trust_d                  = $trust_limit( 'limit_desktop', 4 );
$trust_t                  = $trust_limit( 'limit_tablet', 4 );
$trust_p                  = $trust_limit( 'limit_phone', 3 );
$trust_forms              = array( __( 'услугу', 'trust' ), __( 'услуги', 'trust' ), __( 'услуг', 'trust' ) );
/* translators: %s: «4 услуги». */
$trust_more_text = static fn( int $n ): string => sprintf( __( 'Показать ещё %s', 'trust' ), Ru::count( $n, $trust_forms ) );

// Компьютер: строк в таблице — сколько видно в самой длинной колонке; скрыто — по всем колонкам.
$trust_rows   = 1;
$trust_hidden = 0;
foreach ( $trust_cols as $trust_col ) {
	$trust_rows    = max( $trust_rows, min( count( $trust_col['services'] ), $trust_d ) );
	$trust_hidden += max( 0, count( $trust_col['services'] ) - $trust_d );
}

// Плашка.
$trust_banner = false !== get_field( 'banner' );
$trust_btn    = '';
if ( $trust_banner ) {
	$trust_label = Blocks::text( 'banner_button', __( 'Задать вопрос SEO-шнику', 'trust' ) );
	if ( 'callback' === get_field( 'banner_action' ) ) {
		$trust_btn = '<a class="b-stable__btn" href="#callback-modal" data-trust-callback>';
	} else {
		$trust_link = get_field( 'banner_link' );
		$trust_url  = is_array( $trust_link ) && ! empty( $trust_link['url'] ) ? $trust_link['url'] : Block_Texts::page_url( 'ask_page', 'questions' );
		$trust_btn  = '' !== $trust_url ? '<a class="b-stable__btn" href="' . esc_url( $trust_url ) . '"' . ( is_array( $trust_link ) && ! empty( $trust_link['target'] ) ? ' target="_blank" rel="noopener"' : '' ) . '>' : '';
	}
	if ( '' !== $trust_btn ) {
		$trust_btn .= esc_html( $trust_label ) . Icons::svg(
			'arrow-right',
			array(
				'size'         => 16,
				'stroke_width' => 2.2,
			)
		) . '</a>';
	}
}
$trust_chevron = Icons::svg(
	'chevron-down',
	array(
		'size'         => 16,
		'stroke_width' => 2.2,
	)
);
?>
<section class="b-stable <?php echo esc_attr( $trust_bg_class ); ?>"<?php echo Blocks::section_attrs( $trust_title_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- атрибуты экранированы. ?> data-stable data-limits="<?php echo esc_attr( $trust_d . ',' . $trust_t . ',' . $trust_p ); ?>">
	<div class="b-stable__inner">
		<div class="b-stable__top">
			<?php Blocks::section_head( 'b-stable__head section-head--wide', $trust_title_id ); ?>
			<?php if ( $trust_search ) : ?>
				<label class="b-stable__search">
					<span class="screen-reader-text"><?php esc_html_e( 'Поиск по услугам', 'trust' ); ?></span>
					<?php Icons::render( 'search', array( 'size' => 20 ) ); ?>
					<input type="search" placeholder="<?php echo esc_attr( $trust_placeholder ); ?>" autocomplete="off" data-stable-search>
				</label>
			<?php endif; ?>
		</div>

		<?php if ( $trust_lost && ! empty( $is_preview ) ) : ?>
			<?php /* translators: %d: число услуг. */ ?>
			<?php echo Blocks::editor_warning( sprintf( __( 'Услуг без колонки: %d. У них выбрана колонка, которой нет, — на сайте они не выводятся.', 'trust' ), $trust_lost ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- разметка темы. ?>
		<?php endif; ?>

		<div class="b-stable__table" data-stable-table style="--cols: <?php echo esc_attr( (string) count( $trust_cols ) ); ?>; --span: <?php echo esc_attr( (string) ( $trust_rows + 1 ) ); ?>">
			<?php foreach ( $trust_cols as $trust_c => $trust_col ) : ?>
				<?php
				$trust_n     = count( $trust_col['services'] );
				$trust_col_t = min( $trust_n, $trust_t );
				$trust_class = array( 'b-stable__col', $trust_col['tone'] );
				if ( min( $trust_n, $trust_d ) >= $trust_rows ) {
					$trust_class[] = 'is-full';
				}
				$trust_class[] = $trust_n > $trust_t ? 'has-more-t' : '';
				$trust_class[] = $trust_n > $trust_p ? 'has-more-p' : '';
				?>
				<div class="<?php echo esc_attr( implode( ' ', array_filter( $trust_class ) ) ); ?>" data-stable-col>
					<div class="b-stable__colhead">
						<span class="b-stable__colicon" aria-hidden="true">
							<?php
							Icons::render(
								Icons::exists( $trust_col['icon'] ) ? $trust_col['icon'] : 'okno-sayta',
								array(
									'size'         => 20,
									'stroke_width' => 1.9,
								)
							);
							?>
						</span>
						<span class="b-stable__coltext">
							<span class="b-stable__coltitle">
								<h3><?php echo esc_html( $trust_col['title'] ); ?></h3>
								<span class="b-stable__count"><?php echo esc_html( (string) $trust_n ); ?></span>
							</span>
							<?php if ( '' !== $trust_col['caption'] ) : ?>
								<span class="b-stable__caption"><?php echo esc_html( $trust_col['caption'] ); ?></span>
							<?php endif; ?>
						</span>
					</div>
					<?php foreach ( $trust_col['services'] as $trust_i => $trust_item ) : ?>
						<?php
						$trust_cell = array( 'b-stable__cell' );
						if ( $trust_i >= $trust_d ) {
							$trust_cell[] = 'is-over-d';
						}
						if ( $trust_i >= $trust_t ) {
							$trust_cell[] = 'is-over-t';
						}
						if ( $trust_i >= $trust_p ) {
							$trust_cell[] = 'is-over-p';
						}
						if ( $trust_i === $trust_col_t - 1 && 1 === $trust_col_t % 2 ) {
							$trust_cell[] = 'is-wide-t'; // Последняя нечётная на планшете — во всю ширину карточки.
						}
						$trust_tag = $trust_item['link'] ? 'a' : 'div';
						?>
						<<?php echo esc_html( $trust_tag ); ?> class="<?php echo esc_attr( implode( ' ', $trust_cell ) ); ?>"<?php echo $trust_item['link'] ? ' href="' . esc_url( $trust_item['link']['url'] ) . '"' . ( ! empty( $trust_item['link']['target'] ) ? ' target="_blank" rel="noopener"' : '' ) : ''; ?> data-stable-cell data-find="<?php echo esc_attr( $trust_item['find'] ); ?>">
							<span class="b-stable__mark" aria-hidden="true">
								<?php if ( '' !== $trust_item['text'] ) : ?>
									<span class="b-stable__mark-text"><?php echo esc_html( $trust_item['text'] ); ?></span>
								<?php else : ?>
									<?php
									Icons::render(
										Icons::exists( $trust_item['icon'] ) ? $trust_item['icon'] : 'check',
										array(
											'size'         => 22,
											'stroke_width' => 1.9,
										)
									);
									?>
								<?php endif; ?>
							</span>
							<span class="b-stable__body">
								<span class="b-stable__name"><?php echo esc_html( $trust_item['name'] ); ?></span>
								<?php if ( '' !== $trust_item['desc'] ) : ?>
									<span class="b-stable__desc"><?php echo esc_html( $trust_item['desc'] ); ?></span>
								<?php endif; ?>
								<?php if ( $trust_item['link'] ) : ?>
									<span class="b-stable__more"><?php echo esc_html( $trust_more ); ?>
										<?php
										Icons::render(
											'arrow-right',
											array(
												'size' => 16,
												'stroke_width' => 2.2,
											)
										);
										?>
									</span>
								<?php endif; ?>
							</span>
						</<?php echo esc_html( $trust_tag ); ?>>
					<?php endforeach; ?>
					<div class="b-stable__fill"><span><?php esc_html_e( 'Нет услуг по запросу', 'trust' ); ?></span></div>
					<?php if ( $trust_n > min( $trust_t, $trust_p ) ) : ?>
						<div class="b-stable__colmore">
							<button type="button" class="b-stable__toggle" aria-expanded="false" data-stable-col-toggle>
								<span class="b-stable__lbl-t"><?php echo esc_html( $trust_more_text( max( 0, $trust_n - $trust_t ) ) ); ?></span>
								<span class="b-stable__lbl-p"><?php echo esc_html( $trust_more_text( max( 0, $trust_n - $trust_p ) ) ); ?></span>
								<span class="b-stable__lbl-close"><?php esc_html_e( 'Свернуть', 'trust' ); ?></span>
								<?php echo $trust_chevron; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG из спрайта темы. ?>
							</button>
						</div>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
			<?php if ( $trust_hidden ) : ?>
				<div class="b-stable__more-row">
					<button type="button" class="b-stable__toggle" aria-expanded="false" data-stable-toggle>
						<span class="b-stable__lbl-open"><?php echo esc_html( $trust_more_text( $trust_hidden ) ); ?></span>
						<span class="b-stable__lbl-close"><?php esc_html_e( 'Свернуть', 'trust' ); ?></span>
						<?php echo $trust_chevron; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG из спрайта темы. ?>
					</button>
				</div>
			<?php endif; ?>
		</div>

		<?php if ( $trust_search ) : ?>
			<div class="b-stable__empty" data-stable-empty hidden>
				<span class="b-stable__empty-icon" aria-hidden="true">
					<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4M8.5 11h5"/></svg>
				</span>
				<p class="b-stable__empty-title"><?php esc_html_e( 'Не нашли такую услугу', 'trust' ); ?></p>
				<p class="b-stable__empty-text"><?php esc_html_e( 'Попробуйте другое слово или задайте вопрос SEO-специалисту — подскажем, какая услуга подойдёт вашему сайту.', 'trust' ); ?></p>
				<button type="button" class="b-stable__reset" data-stable-reset><?php esc_html_e( 'Показать все услуги', 'trust' ); ?></button>
			</div>
			<p class="screen-reader-text" aria-live="polite" data-stable-status></p>
		<?php endif; ?>

		<?php if ( $trust_banner ) : ?>
			<?php
			$trust_banner_text = get_field( 'banner_text' );
			$trust_banner_text = null === $trust_banner_text ? __( 'Расскажите о сайте — SEO-специалист бесплатно подскажет, какая услуга подойдёт и с чего начать.', 'trust' ) : trim( (string) $trust_banner_text ); // Не сохранялось — текст по умолчанию, очищено — без текста.
			?>
			<div class="b-stable__banner">
				<span class="b-stable__banner-icon" aria-hidden="true"><?php Icons::render( 'chat-question', array( 'size' => 26 ) ); ?></span>
				<p class="b-stable__banner-title"><?php echo esc_html( Blocks::text( 'banner_title', __( 'Не нашли нужный вариант?', 'trust' ) ) ); ?></p>
				<?php if ( '' !== $trust_banner_text ) : ?>
					<p class="b-stable__banner-text"><?php echo esc_html( $trust_banner_text ); ?></p>
				<?php endif; ?>
				<?php echo $trust_btn; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- разметка выше, значения экранированы. ?>
			</div>
		<?php endif; ?>
	</div>
</section>
