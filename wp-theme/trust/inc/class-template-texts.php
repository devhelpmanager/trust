<?php
/**
 * Тексты шаблонов (ТЗ, раздел 5.4): заголовки и подписи, которые выводят шаблоны, а не блоки
 * («Новая статья», «Читать полностью», «Все статьи» и т. п.). Редактируются в «Настройках сайта →
 * Тексты шаблонов»; пустое поле — текст по умолчанию из макета.
 *
 * @package Trust
 */

namespace Trust;

defined( 'ABSPATH' ) || exit;

/**
 * Тексты по умолчанию и чтение из настроек.
 */
final class Template_Texts {

	/**
	 * Тексты по умолчанию: ключ => текст. Поле настроек — tpl_{ключ}.
	 */
	public static function defaults(): array {
		return array(
			// Блог (шаг 5.1, макет seo-blog/blog.html).
			'blog_new'           => __( 'Новая статья', 'trust' ),
			'blog_read'          => __( 'Читать полностью', 'trust' ), // Правка заказчика (в макете «Читать статью»).
			'blog_all'           => __( 'Все статьи', 'trust' ),
			// Статья (шаг 5.2, макет seo-blog/statya.html).
			'post_toc'           => __( 'Содержание', 'trust' ),
			'post_tags'          => __( 'Ключевые слова', 'trust' ),
			'post_useful'        => __( 'Понравилось? Лайкни!', 'trust' ), // Правка заказчика (в макете «Статья была полезной?»).
			'post_related_label' => __( 'Блог', 'trust' ),
			'post_related'       => __( 'Читайте также', 'trust' ),
			'post_related_more'  => __( 'Все статьи', 'trust' ),
			// Комментарии статьи (шаг 5.3).
			'post_comments'      => __( 'Комментарии', 'trust' ),
			'comment_note'       => __( 'Комментарий появится после проверки модератором.', 'trust' ),
			'comment_sent'       => __( 'Спасибо! Комментарий появится после проверки модератором.', 'trust' ),
			'comment_reply_sent' => __( 'Ответ отправлен на модерацию.', 'trust' ),

			'rubric_label'       => __( 'Рубрика', 'trust' ),
			'rubric_tags'        => __( 'Теги рубрики:', 'trust' ),
			'rubric_list'        => __( 'Статьи рубрики', 'trust' ),
			'rubric_new'         => __( 'Новые', 'trust' ),
			'rubric_popular'     => __( 'Популярные', 'trust' ),
			'rubric_about'       => __( 'О рубрике', 'trust' ),

			'tag_label'          => __( 'Тег', 'trust' ),
			'tag_all'            => __( 'Все', 'trust' ),
			'tag_posts'          => __( 'Статьи', 'trust' ),
			'tag_answers'        => __( 'Ответы на вопросы', 'trust' ),
			'tag_post_badge'     => __( 'Статья', 'trust' ),
			'tag_answer_badge'   => __( 'Ответ SEO-специалиста', 'trust' ),
			'tag_answered_by'    => __( 'Отвечает', 'trust' ),
			'tag_rubric'         => __( 'Тег в рубриках:', 'trust' ), // Правка заказчика (в макете «Рубрика»).
			'tag_similar'        => __( 'Похожие теги', 'trust' ),
			'tag_ask_title'      => __( 'Остался вопрос про {tag}?', 'trust' ),
			'tag_ask_text'       => __( 'Задайте его SEO-специалисту — ответим бесплатно и опубликуем ответ на сайте.', 'trust' ),
			'tag_ask_button'     => __( 'Задать вопрос', 'trust' ),

			'author_label'       => __( 'Автор блога', 'trust' ),
			'author_social'      => __( 'Соцсети автора', 'trust' ),
			'author_topics'      => __( 'Пишет о', 'trust' ),
			'author_posts'       => __( 'Статьи автора', 'trust' ),

			'answer_label'       => __( 'Вопрос', 'trust' ),
			'answer_asked'       => __( 'вопрос задан', 'trust' ),
			'answer_title'       => __( 'Ответ специалиста', 'trust' ),
			'answer_date'        => __( 'ответ от', 'trust' ),
			'answer_related'     => __( 'Статьи по теме из блога', 'trust' ),
			'answer_blog'        => __( 'Все статьи блога', 'trust' ),
			'answer_more'        => __( 'Другие ответы', 'trust' ),
			'answer_all'         => __( 'Все вопросы и ответы', 'trust' ),
			// Кейс (шаг 5.8, макет portfolio-blog-404/keys.html).
			'case_about'         => __( 'О проекте', 'trust' ),
			'case_client'        => __( 'Клиент', 'trust' ),
			'case_industry'      => __( 'Отрасль', 'trust' ),
			'case_region'        => __( 'Регион', 'trust' ),
			'case_period'        => __( 'Сроки', 'trust' ),
			'case_now'           => __( 'сейчас', 'trust' ),
			'case_services'      => __( 'Услуги', 'trust' ),
			'case_team'          => __( 'Команда проекта — {n}', 'trust' ),
			'case_cta'           => __( 'Хочу так же', 'trust' ),
			'case_cta_url'       => '#contacts',
			'case_site'          => __( 'Открыть сайт клиента', 'trust' ),
			'case_similar'       => __( 'Похожие кейсы', 'trust' ),
			'case_all'           => __( 'Все кейсы', 'trust' ),
			// Поиск (шаг 5.9; макета нет — из элементов блога).
			'search_label'       => __( 'Поиск', 'trust' ),
			'search_title'       => __( 'Поиск: «{query}»', 'trust' ),
			'search_found'       => __( 'Найдено: {n}', 'trust' ),
			'search_none'        => __( 'По этому запросу ничего не нашлось. Проверьте, нет ли опечатки, попробуйте другие слова или перейдите в один из разделов ниже.', 'trust' ),
			'search_empty_title' => __( 'Поиск по сайту', 'trust' ),
			'search_empty'       => __( 'Введите, что вы ищете, — покажем статьи, ответы на вопросы, кейсы и страницы сайта.', 'trust' ),
			'material_case'      => __( 'Кейс', 'trust' ),
			'material_page'      => __( 'Страница', 'trust' ),
		);
	}

	/**
	 * Текст из настроек или по умолчанию.
	 *
	 * @param string $key Ключ (см. defaults()).
	 */
	public static function get( string $key ): string {
		$value = Settings::get( 'tpl_' . $key );
		return is_string( $value ) && '' !== trim( $value ) ? trim( $value ) : ( self::defaults()[ $key ] ?? '' );
	}
}
