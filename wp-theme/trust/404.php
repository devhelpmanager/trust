<?php
/**
 * Страница 404 (ТЗ, раздел 7; макет portfolio-blog-404/404.html). Ответ сервера — 404,
 * страница не индексируется (Trust\Seo).
 *
 * Тёмная карточка (общая, hero.css): плашка «Ошибка 404», H1, текст, поиск по сайту
 * (searchform.php), справа — рисунок «404» с лупой. «Куда можно перейти» — карточки-ссылки,
 * «Популярное в блоге» — 3 статьи с наибольшим числом просмотров (карточки блога) и «Все
 * статьи» (общая секция template-parts/more-section.php), под ними — «Нашли битую ссылку?
 * Напишите на …». Тексты и ссылки — «Настройки сайта → Страница 404», данные — Trust\Not_Found.
 *
 * @package Trust
 */

use Trust\Blog;
use Trust\Not_Found;

defined( 'ABSPATH' ) || exit;

$trust_popular = Not_Found::popular( 3 );
$trust_art     = TRUST_DIR . '/assets/art/not-found.svg';

get_header();
?>
<section class="hero-sec nf-hero nf-hero--top" aria-labelledby="nf-title">
	<div class="hero-box">
		<span class="hero-circle hero-circle--top" aria-hidden="true"></span>
		<span class="hero-circle hero-circle--bottom" aria-hidden="true"></span>
		<div class="hero-in nf-hero__in">
			<div class="nf-hero__text">
				<span class="hero-badge"><?php echo esc_html( Not_Found::text( 'badge' ) ); ?></span>
				<h1 class="hero-title" id="nf-title"><?php echo esc_html( Not_Found::text( 'title' ) ); ?></h1>
				<p class="hero-lead nf-hero__lead"><?php echo esc_html( Not_Found::text( 'text' ) ); ?></p>
				<?php get_search_form(); ?>
			</div>
			<?php if ( is_readable( $trust_art ) ) : ?>
				<div class="nf-hero__art" aria-hidden="true">
					<?php echo file_get_contents( $trust_art ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- рисунок темы. ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
</section>

<?php
get_template_part( 'template-parts/not-found/links' );

if ( $trust_popular ) {
	ob_start();
	foreach ( $trust_popular as $trust_post ) {
		get_template_part(
			'template-parts/cards/post',
			null,
			array(
				'post'  => $trust_post,
				'size'  => 'sm',
				'sizes' => '(max-width: 640px) calc(100vw - 40px), (max-width: 960px) 50vw, 384px',
			)
		);
	}
	get_template_part(
		'template-parts/more-section',
		null,
		array(
			'class'      => 'nf-popular',
			'title_id'   => 'nf-popular-title',
			'title'      => Not_Found::text( 'popular_title' ),
			'url'        => Blog::index_url(),
			'label'      => Not_Found::text( 'popular_all' ),
			'list_class' => 'post-cards post-cards--sm nf-popular__list',
			'items'      => (string) ob_get_clean(),
			'note'       => Not_Found::broken_html(),
		)
	);
}

get_footer();
