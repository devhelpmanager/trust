<?php
/**
 * Ответ на вопрос SEO-специалисту (ТЗ, раздел 6.2; макет seo-vopros/otvet.html).
 *
 * Крошки; тёмная карточка вопроса: плашки «Вопрос» и темы, H1 (заголовок вопроса), полный текст
 * вопроса, кто спросил и когда (от 1280 px справа — рисунок). Ниже ответ специалиста: «Ответ
 * специалиста», фото или инициалы, имя (ссылка на страницу сотрудника), должность и стаж, дата
 * ответа, теги ответа (правка заказчика), текст из редактора (H3, списки, «Картинка» с мобильной версией, «Как бы поступил я»),
 * оповещение «Ответ — личное мнение автора…» (если в тексте нет своего); сбоку — «Статьи по теме из
 * блога». «Другие ответы» (3 последних) с кнопкой «Все вопросы и ответы», блок «Хотите бесплатно
 * задать вопрос SEO-специалисту?» (тексты — «Блоки по умолчанию»). Данные — Trust\Answer_Page,
 * микроразметка — QAPage (Trust\Schema\Graph).
 *
 * @package Trust
 */

use Trust\Answer_Page;
use Trust\Answers_List;
use Trust\Blocks;
use Trust\Breadcrumbs;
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
$trust_topics   = get_the_terms( $trust_id, 'question_topic' );
$trust_topics   = is_array( $trust_topics ) ? $trust_topics : array();
$trust_tags     = get_the_terms( $trust_id, 'post_tag' );
$trust_tags     = is_array( $trust_tags ) ? $trust_tags : array();
$trust_question = Answer_Page::question( $trust_id );
$trust_asker    = trim( (string) get_post_meta( $trust_id, 'trust_asker', true ) );
$trust_asked    = Answer_Page::asked( $trust_id );
$trust_expert   = Answer_Page::expert( $trust_id );
$trust_answered = Answers_List::answered( $trust_id );
$trust_related  = Answer_Page::related( $trust_post );
$trust_others   = Answer_Page::others( $trust_id );
$trust_all_url  = Page_Types::url( 'questions' );
$trust_labels   = array(
	'asks'     => __( 'Спрашивает', 'trust' ),
	'answered' => Template_Texts::get( 'answer_date' ),
	'more'     => __( 'Читать ответ', 'trust' ),
	'short'    => __( 'Ответ', 'trust' ),
);

get_header();
?>
<div class="answer-crumbs">
	<?php Breadcrumbs::render( 'answer-crumbs__nav' ); ?>
</div>

<section class="q-hero" aria-labelledby="q-title">
	<div class="q-hero__card">
		<span class="q-hero__circle q-hero__circle--top" aria-hidden="true"></span>
		<span class="q-hero__circle q-hero__circle--bottom" aria-hidden="true"></span>
		<?php get_template_part( 'template-parts/question/hero-art' ); ?>
		<div class="q-hero__text">
			<div class="q-hero__badges">
				<span class="q-hero__badge">
					<?php
					Icons::render(
						'question-circle',
						array(
							'size'         => 14,
							'stroke_width' => 2.2,
						)
					);
					echo esc_html( Template_Texts::get( 'answer_label' ) );
					?>
				</span>
				<?php foreach ( $trust_topics as $trust_topic ) : ?>
					<span class="q-hero__topic"><?php echo esc_html( $trust_topic->name ); ?></span>
				<?php endforeach; ?>
			</div>
			<h1 class="q-hero__title" id="q-title"><?php echo esc_html( Seo::h1( $trust_post ) ); ?></h1>
			<?php if ( $trust_question ) : ?>
				<blockquote class="q-hero__question">
					<?php foreach ( $trust_question as $trust_paragraph ) : ?>
						<p><?php echo nl2br( esc_html( $trust_paragraph ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- экранировано esc_html(). ?></p>
					<?php endforeach; ?>
				</blockquote>
			<?php endif; ?>
			<div class="q-hero__asker">
				<?php if ( '' !== $trust_asker ) : ?>
					<span class="q-hero__avatar" aria-hidden="true"><?php echo esc_html( mb_strtoupper( mb_substr( $trust_asker, 0, 1 ) ) ); ?></span>
				<?php endif; ?>
				<span class="q-hero__who">
					<?php if ( '' !== $trust_asker ) : ?>
						<span class="q-hero__name"><?php echo esc_html( $trust_asker ); ?></span>
					<?php endif; ?>
					<span class="q-hero__date"><?php echo esc_html( Template_Texts::get( 'answer_asked' ) ); ?> <time datetime="<?php echo esc_attr( $trust_asked ); ?>"><?php echo esc_html( Answers_List::date_text( $trust_asked ) ); ?></time></span>
				</span>
			</div>
		</div>
	</div>
</section>

<section class="answer" aria-labelledby="answer-title">
	<div class="answer__inner">
		<article class="answer__main">
			<h2 class="answer__label" id="answer-title"><?php echo esc_html( Template_Texts::get( 'answer_title' ) ); ?></h2>
			<div class="answer__head">
				<?php if ( $trust_expert ) : ?>
					<?php if ( $trust_expert['photo'] ) : ?>
						<?php
						echo wp_get_attachment_image(
							$trust_expert['photo'],
							'thumbnail',
							false,
							array(
								'class'   => 'answer__avatar',
								'alt'     => '',
								'loading' => 'lazy',
							)
						);
						?>
					<?php else : ?>
						<span class="answer__avatar" aria-hidden="true"><?php echo esc_html( $trust_expert['initials'] ); ?></span>
					<?php endif; ?>
					<span class="answer__who">
						<?php if ( '' !== $trust_expert['url'] ) : ?>
							<a class="answer__name" href="<?php echo esc_url( $trust_expert['url'] ); ?>"><?php echo esc_html( $trust_expert['name'] ); ?></a>
						<?php else : ?>
							<span class="answer__name"><?php echo esc_html( $trust_expert['name'] ); ?></span>
						<?php endif; ?>
						<?php if ( '' !== $trust_expert['about'] ) : ?>
							<span class="answer__role"><?php echo esc_html( $trust_expert['about'] ); ?></span>
						<?php endif; ?>
					</span>
				<?php endif; ?>
				<span class="answer__date">
					<?php
					Icons::render(
						'calendar',
						array(
							'size'   => 18,
							'stroke' => 'var(--c-violet)',
						)
					);
					echo esc_html( Template_Texts::get( 'answer_date' ) );
					?>
					<time datetime="<?php echo esc_attr( $trust_answered ); ?>"><?php echo esc_html( Answers_List::date_text( $trust_answered ) ); ?></time>
				</span>
				<?php
				// Правка заказчика: теги ответа — сразу после автора, перед текстом (ссылки на страницы тегов).
				if ( $trust_tags ) :
					?>
					<ul class="answer__tags" aria-label="<?php esc_attr_e( 'Теги ответа', 'trust' ); ?>">
						<?php foreach ( $trust_tags as $trust_tag ) : ?>
							<li><a class="answer__tag" href="<?php echo esc_url( get_term_link( $trust_tag ) ); ?>"><?php echo esc_html( $trust_tag->name ); ?></a></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
			<div class="answer-text">
				<?php
				while ( have_posts() ) {
					the_post();
					the_content();
				}
				?>
			</div>
			<?php
			// Оповещение «Ответ — личное мнение автора…» (тексты — «Блоки по умолчанию»), если в
			// тексте ответа нет своего.
			if ( ! has_block( 'trust/notice', $trust_post ) ) {
				echo do_blocks( Blocks::serialize( 'notice', array( 'show_link' => 0 ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- разметка блока.
			}
			?>
		</article>
		<?php get_template_part( 'template-parts/question/related-posts', null, array( 'posts' => $trust_related ) ); ?>
	</div>
</section>

<?php if ( $trust_others ) : ?>
	<section class="answer-more" aria-labelledby="more-title">
		<div class="answer-more__inner">
			<div class="answer-more__head">
				<h2 class="section-title answer-more__title" id="more-title"><?php echo esc_html( Template_Texts::get( 'answer_more' ) ); ?></h2>
				<?php if ( '' !== $trust_all_url ) : ?>
					<a class="btn btn--outline btn--sm answer-more__all" href="<?php echo esc_url( $trust_all_url ); ?>">
						<?php echo esc_html( Template_Texts::get( 'answer_all' ) ); ?>
						<?php
						Icons::render(
							'arrow-right',
							array(
								'size'         => 16,
								'stroke_width' => 2.2,
							)
						);
						?>
					</a>
				<?php endif; ?>
			</div>
			<ul class="b-answers__grid answer-more__list" aria-labelledby="more-title">
				<?php
				foreach ( $trust_others as $trust_other ) {
					echo Answers_List::card( $trust_other, $trust_labels ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- экранировано в card().
				}
				?>
			</ul>
		</div>
	</section>
<?php endif; ?>

<?php
echo do_blocks( Blocks::serialize( 'ask', array() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- разметка блока.
get_footer();
