<?php
/**
 * Настройки сайта → Страница 404 (ТЗ, раздел 5.4; макет portfolio-blog-404/404.html): плашка,
 * H1, текст, подсказка в поле поиска, «Куда можно перейти» (значок, заголовок, подпись,
 * ссылка), заголовок «Популярное в блоге», текст про битую ссылку. «Куда можно перейти»
 * показывается и на странице поиска, если ничего не нашлось. Пустое поле — текст из макета
 * (Trust\Not_Found::text()).
 *
 * @package Trust
 */

use Trust\Not_Found;

defined( 'ABSPATH' ) || exit;

$trust_defaults = Not_Found::defaults();

/**
 * Текстовое поле с текстом макета серой подсказкой.
 *
 * @param string $key   Ключ (Not_Found::defaults()).
 * @param string $label Подпись.
 * @param int    $width Ширина колонки, %.
 * @param string $help  Подсказка.
 * @param string $type  text или textarea.
 */
$trust_field = static fn( string $key, string $label, int $width = 50, string $help = '', string $type = 'text' ): array => array_merge(
	array(
		'name'         => 'nf_' . $key,
		'label'        => $label,
		'type'         => $type,
		'placeholder'  => $trust_defaults[ $key ],
		'instructions' => $help,
		'maxlength'    => 'textarea' === $type ? 300 : 80,
		'wrapper'      => array( 'width' => $width ),
	),
	'textarea' === $type ? array(
		'rows'      => 2,
		'new_lines' => '',
	) : array()
);

return array(
	'label'  => __( 'Страница 404', 'trust' ),
	'fields' => array(
		array(
			'name'    => 'nf_heading',
			'label'   => __( 'Страница 404', 'trust' ),
			'type'    => 'message',
			'message' => __( 'Показывается, если адреса на сайте нет (ответ сервера 404, страница не индексируется). Пустое поле — текст из макета (серым). Title страницы — во вкладке «SEO».', 'trust' ),
		),
		$trust_field( 'badge', __( 'Плашка', 'trust' ), 33 ),
		$trust_field( 'title', __( 'Заголовок (H1)', 'trust' ), 67 ),
		$trust_field( 'text', __( 'Текст под заголовком', 'trust' ), 100, '', 'textarea' ),
		$trust_field( 'placeholder', __( 'Подсказка в поле поиска', 'trust' ), 50, __( 'Пример запроса в пустом поле. Та же подсказка — на странице поиска.', 'trust' ) ),
		$trust_field( 'go_title', __( 'Заголовок ссылок', 'trust' ), 50 ),
		array(
			'name'         => 'nf_links',
			'label'        => __( 'Куда можно перейти', 'trust' ),
			'type'         => 'repeater',
			'layout'       => 'block',
			'max'          => 9,
			'button_label' => __( 'Добавить ссылку', 'trust' ),
			'instructions' => __( 'Карточки по 3 в ряд (на планшете — 2, на телефоне — 1). Их же видно на странице поиска, если ничего не нашлось. Нет ссылок — раздела нет.', 'trust' ),
			'sub_fields'   => array(
				Trust\Icons::field(
					array(
						'name'          => 'icon',
						'label'         => __( 'Значок', 'trust' ),
						'choices'       => array(
							'home'            => __( 'Дом (главная)', 'trust' ),
							'search'          => __( 'Лупа (SEO)', 'trust' ),
							'sparkles'        => __( 'Звёзды (GEO)', 'trust' ),
							'browser-code'    => __( 'Сайт с кодом', 'trust' ),
							'megaphone'       => __( 'Рупор (реклама)', 'trust' ),
							'bot'             => __( 'Робот (AI)', 'trust' ),
							'briefcase'       => __( 'Портфель (портфолио)', 'trust' ),
							'phone'           => __( 'Телефон (контакты)', 'trust' ),
							'chat'            => __( 'Сообщение', 'trust' ),
							'document'        => __( 'Документ', 'trust' ),
							'people'          => __( 'Люди (команда)', 'trust' ),
							'question-circle' => __( 'Вопрос', 'trust' ),
						),
						'default_value' => 'home',
						'wrapper'       => array( 'width' => 30 ),
					)
				),
				array(
					'name'      => 'title',
					'label'     => __( 'Заголовок', 'trust' ),
					'type'      => 'text',
					'required'  => 1,
					'maxlength' => 40,
					'wrapper'   => array( 'width' => 35 ),
				),
				array(
					'name'      => 'text',
					'label'     => __( 'Подпись', 'trust' ),
					'type'      => 'text',
					'maxlength' => 60,
					'wrapper'   => array( 'width' => 35 ),
				),
				array(
					'name'          => 'link',
					'label'         => __( 'Ссылка', 'trust' ),
					'type'          => 'link',
					'return_format' => 'array',
					'required'      => 1,
					'instructions'  => __( 'Страница сайта или адрес. Текст ссылки не нужен — на карточке заголовок.', 'trust' ),
				),
			),
		),
		$trust_field( 'popular_title', __( 'Заголовок популярных статей', 'trust' ), 50, __( '3 статьи с наибольшим числом просмотров.', 'trust' ) ),
		$trust_field( 'popular_all', __( 'Кнопка «Все статьи»', 'trust' ), 50 ),
		$trust_field( 'broken', __( 'Текст про битую ссылку', 'trust' ), 100, __( '{email} — первый адрес из «Контактов» (ссылкой). Пусто — текст из макета; чтобы не показывать, впишите «-».', 'trust' ), 'textarea' ),
	),
);
