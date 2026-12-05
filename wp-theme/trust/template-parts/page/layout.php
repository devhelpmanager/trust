<?php
/**
 * Разметка страницы любого типа: блоки во всю ширину; если блока первого экрана нет —
 * стандартная шапка страницы: хлебные крошки и H1 (ТЗ, раздел 6.3). Блок первого экрана
 * выводит крошки и H1 сам.
 *
 * Шаблоны типов (templates/*.php) и page.php подключают этот файл; особенности типа
 * (например, содержание сбоку у документа) добавляются на шагах блоков.
 *
 * @package Trust
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) :
	the_post();
	?>
	<article <?php post_class( 'page-entry' ); ?>>
		<?php if ( ! Trust\Page_Types::has_hero() ) : ?>
			<header class="page-default">
				<div class="container">
					<?php Trust\Breadcrumbs::render( 'crumbs-in' ); ?>
					<h1 class="page-default__title"><?php echo esc_html( Trust\Seo::h1() ); ?></h1>
				</div>
			</header>
		<?php endif; ?>
		<div class="page-entry__content">
			<?php Trust\Content::the_content(); // Текст вне «Блока с текстом» — тоже колонкой текста. ?>
		</div>
	</article>
	<?php
endwhile;

get_footer();
