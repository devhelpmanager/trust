<?php
/**
 * Кейс (ТЗ, раздел 7; макет portfolio-blog-404/keys.html).
 *
 * Крошки и тёмная карточка первого экрана (общие стили trust-hero): плашки — отрасль и услуги,
 * H1, вводный текст, до 4 результатов; скриншот сайта клиента в рамке браузера (адрес — из поля
 * «Сайт клиента», подпись — подпись картинки в медиатеке; по нажатию — на весь экран). Ниже —
 * разделы кейса (блоки, номера «01 · Задача»… по порядку) и карточка «О проекте» справа (от
 * 1024 px едет со страницей под шапкой, на меньших — над разделами): клиент, отрасль, регион,
 * сроки, услуги, команда со ссылкой на раздел «Кто работал над проектом», «Хочу так же»,
 * «Открыть сайт клиента». Затем «Похожие кейсы» (карточки — как в портфолио) и «Обсудим ваш
 * проект». Тексты — «Настройки сайта → Тексты шаблонов → Кейс»; данные — Trust\Case_Page,
 * микроразметка — Article (Trust\Schema\Graph).
 *
 * @package Trust
 */

use Trust\Blocks;
use Trust\Breadcrumbs;
use Trust\Case_Page;
use Trust\Cases;
use Trust\Cases_Grid;
use Trust\Icons;
use Trust\Page_Types;
use Trust\Seo;
use Trust\Template_Texts;

defined( 'ABSPATH' ) || exit;

$trust_post = get_queried_object();
if ( ! $trust_post instanceof WP_Post ) {
	get_template_part( 'index' );
	return;
}
$trust_id       = $trust_post->ID;
$trust_industry = Cases_Grid::terms( $trust_id, 'industry' );
$trust_services = Cases_Grid::terms( $trust_id, 'service_type' );
$trust_lead     = trim( (string) get_post_meta( $trust_id, 'trust_lead', true ) );
$trust_lead     = '' !== $trust_lead ? $trust_lead : trim( (string) $trust_post->post_excerpt );
$trust_results  = Cases_Grid::results( $trust_id, 4 );
$trust_shot     = Cases::screenshot( $trust_id );
$trust_site     = esc_url( trim( (string) get_post_meta( $trust_id, 'trust_site', true ) ) );
$trust_host     = '' !== $trust_site ? (string) preg_replace( '/^www\./', '', (string) wp_parse_url( $trust_site, PHP_URL_HOST ) ) : '';
$trust_facts    = Case_Page::facts( $trust_id );
$trust_team     = Case_Page::team( $trust_post );
$trust_similar  = Case_Page::similar( $trust_id );
$trust_all_url  = Page_Types::url( 'portfolio' );
$trust_about    = Template_Texts::get( 'case_about' );

get_header();
?>
<div class="hero-crumbs">
	<?php Breadcrumbs::render(); ?>
</div>

<section class="hero-sec case-hero" aria-labelledby="case-title">
	<div class="hero-box">
		<span class="hero-circle hero-circle--top" aria-hidden="true"></span>
		<span class="hero-circle hero-circle--bottom" aria-hidden="true"></span>
		<div class="hero-in hero-stack">
			<div class="hero-head">
				<?php if ( $trust_industry || $trust_services ) : ?>
					<ul class="hero-pills" aria-label="<?php esc_attr_e( 'Отрасль и услуги', 'trust' ); ?>">
						<?php foreach ( $trust_industry as $trust_name ) : ?>
							<li class="hero-pill hero-pill--accent"><?php echo esc_html( $trust_name ); ?></li>
						<?php endforeach; ?>
						<?php foreach ( $trust_services as $trust_name ) : ?>
							<li class="hero-pill"><?php echo esc_html( $trust_name ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<h1 class="hero-title" id="case-title"><?php echo esc_html( Seo::h1( $trust_post ) ); ?></h1>
				<?php if ( '' !== $trust_lead ) : ?>
					<p class="hero-lead"><?php echo esc_html( $trust_lead ); ?></p>
				<?php endif; ?>
			</div>
			<?php if ( $trust_results ) : ?>
				<dl class="hero-stats">
					<?php foreach ( $trust_results as list( $trust_value, $trust_label ) ) : ?>
						<div class="hero-stat">
							<dt><?php echo esc_html( $trust_label ); ?></dt>
							<dd><?php echo esc_html( $trust_value ); ?></dd>
						</div>
					<?php endforeach; ?>
				</dl>
			<?php endif; ?>
		</div>
	</div>
</section>

<?php
if ( $trust_shot ) :
	$trust_alt     = trim( (string) get_post_meta( $trust_shot, '_wp_attachment_image_alt', true ) );
	$trust_caption = trim( (string) wp_get_attachment_caption( $trust_shot ) );
	$trust_full    = (string) wp_get_attachment_image_url( $trust_shot, 'full' );
	?>
	<div class="case-shot">
		<figure class="case-shot__figure">
			<a class="case-shot__frame zoom-host" href="<?php echo esc_url( $trust_full ); ?>" data-trust-lightbox<?php echo '' !== $trust_caption ? ' data-lightbox-caption="' . esc_attr( $trust_caption ) . '"' : ''; ?> aria-label="<?php echo esc_attr( '' !== $trust_alt ? sprintf( /* translators: %s: описание скриншота. */ __( 'Открыть на весь экран: %s', 'trust' ), $trust_alt ) : __( 'Открыть скриншот на весь экран', 'trust' ) ); ?>">
				<span class="case-shot__bar" aria-hidden="true">
					<span class="case-shot__dots"><span></span><span></span><span></span></span>
					<?php if ( '' !== $trust_host ) : ?>
						<span class="case-shot__address"><?php echo esc_html( $trust_host ); ?></span>
					<?php endif; ?>
				</span>
				<?php
				echo Blocks::image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image().
					$trust_shot,
					'full',
					array(
						'class'         => 'case-shot__img',
						'sizes'         => '(max-width: 1248px) calc(100vw - 40px), 1200px',
						'loading'       => 'eager',
						'fetchpriority' => 'high',
					)
				);
				?>
				<span class="zoom-badge" aria-hidden="true"><?php Icons::render( 'expand', array( 'size' => 20 ) ); ?></span>
			</a>
			<?php if ( '' !== $trust_caption ) : ?>
				<figcaption class="case-shot__caption"><?php echo esc_html( $trust_caption ); ?></figcaption>
			<?php endif; ?>
		</figure>
	</div>
<?php endif; ?>

<div class="case-body">
	<div class="case-grid">
		<aside class="case-aside sticky-side" aria-label="<?php echo esc_attr( $trust_about ); ?>">
			<div class="case-card">
				<span class="eyebrow case-card__label" aria-hidden="true"><?php echo esc_html( $trust_about ); ?></span>
				<?php if ( $trust_facts ) : ?>
					<dl class="case-card__facts">
						<?php foreach ( $trust_facts as $trust_label => $trust_value ) : ?>
							<div class="case-card__fact">
								<dt><?php echo esc_html( $trust_label ); ?></dt>
								<dd><?php echo esc_html( $trust_value ); ?></dd>
							</div>
						<?php endforeach; ?>
					</dl>
				<?php endif; ?>
				<?php
				if ( $trust_team['members'] ) :
					$trust_team_text = str_replace( '{n}', Case_Page::people( count( $trust_team['members'] ) ), Template_Texts::get( 'case_team' ) );
					?>
					<div class="case-card__team">
						<span class="case-card__faces" aria-hidden="true">
							<?php foreach ( array_slice( array_keys( $trust_team['members'] ), 0, 3 ) as $trust_member ) : ?>
								<?php
								$trust_face = Blocks::image(
									(int) get_post_thumbnail_id( $trust_member ),
									'thumbnail',
									array(
										'class'   => 'case-card__face',
										'loading' => 'lazy',
									),
									'',
									true
								);
								echo '' !== $trust_face ? $trust_face : '<span class="case-card__face case-card__face--empty"></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image() или постоянная разметка.
								?>
							<?php endforeach; ?>
						</span>
						<?php if ( '' !== $trust_team['anchor'] ) : ?>
							<a class="case-card__team-link" href="#<?php echo esc_attr( $trust_team['anchor'] ); ?>"><?php echo esc_html( $trust_team_text ); ?></a>
						<?php else : ?>
							<span class="case-card__team-link"><?php echo esc_html( $trust_team_text ); ?></span>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<a class="btn case-card__cta" href="<?php echo esc_url( Template_Texts::get( 'case_cta_url' ) ); ?>">
					<?php
					echo esc_html( Template_Texts::get( 'case_cta' ) );
					Icons::render(
						'arrow-right',
						array(
							'size'         => 18,
							'stroke_width' => 2.2,
						)
					);
					?>
				</a>
				<?php if ( '' !== $trust_site ) : ?>
					<a class="case-card__site" href="<?php echo esc_url( $trust_site ); ?>" target="_blank" rel="noopener">
						<?php
						echo esc_html( Template_Texts::get( 'case_site' ) );
						Icons::render(
							'arrow-up-right',
							array(
								'size'         => 14,
								'stroke_width' => 2.2,
							)
						);
						?>
						<span class="screen-reader-text"><?php esc_html_e( '(откроется в новой вкладке)', 'trust' ); ?></span>
					</a>
				<?php endif; ?>
			</div>
		</aside>
		<article class="case-main">
			<?php
			while ( have_posts() ) {
				the_post();
				the_content();
			}
			?>
		</article>
	</div>
</div>

<?php if ( $trust_similar ) : ?>
	<section class="case-similar" aria-labelledby="similar-title">
		<div class="case-similar__inner">
			<div class="section-bar">
				<h2 class="section-title case-similar__title" id="similar-title"><?php echo esc_html( Template_Texts::get( 'case_similar' ) ); ?></h2>
				<?php if ( '' !== $trust_all_url ) : ?>
					<a class="btn btn--outline btn--sm case-similar__all" href="<?php echo esc_url( $trust_all_url ); ?>">
						<?php
						echo esc_html( Template_Texts::get( 'case_all' ) );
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
			</div>
			<ul class="b-cases__grid case-similar__list" aria-labelledby="similar-title">
				<?php
				foreach ( $trust_similar as $trust_case ) {
					echo Cases_Grid::card( $trust_case ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- экранировано в card().
				}
				?>
			</ul>
		</div>
	</section>
<?php endif; ?>

<?php
// «Обсудим ваш проект» (тексты — «Блоки по умолчанию»), белый фон, как в макете; якорь — для
// «Хочу так же».
$trust_cta = Blocks::serialize(
	'cta',
	array(
		'anchor'     => Case_Page::CTA_ANCHOR,
		'background' => 'white',
	)
);
echo do_blocks( $trust_cta ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- разметка блока.
get_footer();
