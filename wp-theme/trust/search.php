<?php
/**
 * Результаты поиска (ТЗ, раздел 7; макета нет — собрано из элементов сайта). Страница не
 * индексируется, микроразметка — SearchResultsPage (Trust\Seo, Trust\Schema\Graph).
 *
 * Крошки «Главная / Результаты поиска», тёмная карточка (общая, hero.css): плашка «Поиск», H1
 * «Поиск: «запрос»» (пустой запрос — «Поиск по сайту»), сколько найдено, форма поиска с запросом. Ниже — найденные статьи, ответы
 * на вопросы, кейсы и страницы (общая карточка материала, как на странице тега) по 10 на странице
 * и пагинация (общая). Ничего не нашлось — «Куда можно перейти», как на 404. Тексты — «Настройки
 * сайта → Тексты шаблонов → Поиск»; запрос и типы записей — Trust\Not_Found.
 *
 * @package Trust
 */

use Trust\Breadcrumbs;
use Trust\Not_Found;
use Trust\Pagination;
use Trust\Template_Texts;

defined( 'ABSPATH' ) || exit;

global $wp_query;
$trust_paged = max( 1, (int) get_query_var( 'paged' ) );
$trust_pages = (int) $wp_query->max_num_pages;

get_header();
?>
<div class="crumbs-bar">
	<?php Breadcrumbs::render(); ?>
</div>

<section class="hero-sec nf-hero" aria-labelledby="search-title">
	<div class="hero-box">
		<span class="hero-circle hero-circle--top" aria-hidden="true"></span>
		<span class="hero-circle hero-circle--bottom" aria-hidden="true"></span>
		<div class="hero-in nf-hero__in">
			<div class="nf-hero__text">
				<span class="hero-badge"><?php echo esc_html( Template_Texts::get( 'search_label' ) ); ?></span>
				<h1 class="hero-title nf-hero__title" id="search-title"><?php echo esc_html( Not_Found::search_title() ); ?></h1>
				<p class="hero-lead nf-hero__lead" role="status"><?php echo esc_html( Not_Found::search_lead( (int) $wp_query->found_posts ) ); ?></p>
				<?php get_search_form(); ?>
			</div>
		</div>
	</div>
</section>

<?php if ( have_posts() ) : ?>
	<section class="nf-results" id="<?php echo esc_attr( Not_Found::ANCHOR ); ?>" aria-labelledby="nf-results-title">
		<div class="nf-results__inner">
			<h2 class="screen-reader-text" id="nf-results-title"><?php esc_html_e( 'Результаты поиска', 'trust' ); ?></h2>
			<ul class="materials">
				<?php
				while ( have_posts() ) {
					the_post();
					get_template_part( 'template-parts/cards/material', null, array( 'post' => get_post() ) );
				}
				?>
			</ul>
			<?php
			$trust_pager = Pagination::render( $trust_paged, $trust_pages, Not_Found::ANCHOR, array( 'nav' => __( 'Страницы результатов поиска', 'trust' ) ) );
			echo $trust_pager; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- экранировано в Pagination::render().
			?>
		</div>
	</section>
<?php else : ?>
	<?php get_template_part( 'template-parts/not-found/links' ); ?>
<?php endif; ?>
<?php
get_footer();
