<?php
/**
 * Поля блока «Таблица услуг» (шаг 4.19, макет bloki-uslug/3.1-tablica-uslug.html).
 *
 * @package Trust
 */

defined( 'ABSPATH' ) || exit;

$trust_column_choices = array();
for ( $trust_n = 1; $trust_n <= 4; $trust_n++ ) {
	/* translators: %d: номер колонки. */
	$trust_column_choices[ (string) $trust_n ] = sprintf( __( 'Колонка %d', 'trust' ), $trust_n );
}

$trust_limit = static fn( string $name, string $label, int $value ): array => array(
	'name'          => $name,
	'label'         => $label,
	'type'          => 'number',
	'min'           => 1,
	'max'           => 30,
	'step'          => 1,
	'required'      => 1,
	'default_value' => $value,
	'wrapper'       => array( 'width' => 33 ),
);

$trust_if_banner = array(
	array(
		array(
			'field'    => 'field_trust_block_service_table_banner',
			'operator' => '==',
			'value'    => '1',
		),
	),
);

return array_merge(
	array(
		Trust\Blocks::background_field( array( 'lavender', 'white' ), 'lavender' ),
	),
	Trust\Blocks::section_fields(
		array(
			'anchor'  => 'services',
			'eyebrow' => __( 'Услуги', 'trust' ),
			'title'   => __( 'SEO по типу сайта', 'trust' ),
			'lead'    => __( 'У магазина, клиники и новостного портала разные задачи в поиске. Выберите свой случай — на странице услуги расскажем, что учитываем и как работаем.', 'trust' ),
		)
	),
	array(
		array(
			'name'          => 'search',
			'label'         => __( 'Поиск по услугам', 'trust' ),
			'type'          => 'true_false',
			'ui'            => 1,
			'default_value' => 1,
			'instructions'  => __( 'Поле поиска справа от заголовка: ищет по названию и описанию услуги.', 'trust' ),
			'wrapper'       => array( 'width' => 40 ),
		),
		array(
			'name'              => 'search_placeholder',
			'label'             => __( 'Подсказка в поле поиска', 'trust' ),
			'type'              => 'text',
			'default_value'     => __( 'Найти услугу, например «маркетплейс»', 'trust' ),
			'maxlength'         => 60,
			'wrapper'           => array( 'width' => 60 ),
			'conditional_logic' => array(
				array(
					array(
						'field'    => 'field_trust_block_service_table_search',
						'operator' => '==',
						'value'    => '1',
					),
				),
			),
		),
		array(
			'name'  => 'columns_tab',
			'label' => __( 'Колонки', 'trust' ),
			'type'  => 'tab',
		),
		array(
			'name'         => 'columns',
			'label'        => __( 'Колонки', 'trust' ),
			'type'         => 'repeater',
			'layout'       => 'block',
			'min'          => 1,
			'max'          => 4,
			'button_label' => __( 'Добавить колонку', 'trust' ),
			'collapsed'    => 'field_trust_block_service_table_columns_title',
			'instructions' => __( 'От 1 до 4 колонок. Порядок колонок — номер, который выбирается у услуги: первая — «Колонка 1» и т. д. Иконки услуг окрашены в цвет своей колонки.', 'trust' ),
			'sub_fields'   => array(
				array(
					'name'         => 'title',
					'label'        => __( 'Название', 'trust' ),
					'type'         => 'text',
					'required'     => 1,
					'maxlength'    => 40,
					'instructions' => __( 'До 25 символов: «Тип сайта», «Тематика».', 'trust' ),
					'wrapper'      => array( 'width' => 50 ),
				),
				array(
					'name'         => 'caption',
					'label'        => __( 'Подпись', 'trust' ),
					'type'         => 'text',
					'maxlength'    => 80,
					'instructions' => __( 'Необязательно, до 50 символов.', 'trust' ),
					'wrapper'      => array( 'width' => 50 ),
				),
				Trust\Icons::field(
					array(
						'default_value' => 'okno-sayta',
						'wrapper'       => array( 'width' => 50 ),
					)
				),
				Trust\Blocks::tone_field( 'violet', array( 'wrapper' => array( 'width' => 50 ) ) ),
			),
		),
		array(
			'name'  => 'services_tab',
			'label' => __( 'Услуги', 'trust' ),
			'type'  => 'tab',
		),
		Trust\Blocks::text_field( 'more_label', __( 'Текст ссылки в ячейке', 'trust' ), __( 'Подробнее', 'trust' ), 30 ),
		array(
			'name'         => 'services',
			'label'        => __( 'Услуги', 'trust' ),
			'type'         => 'repeater',
			'layout'       => 'block',
			'min'          => 1,
			'max'          => 120,
			'button_label' => __( 'Добавить услугу', 'trust' ),
			'collapsed'    => 'field_trust_block_service_table_services_name',
			'instructions' => __( 'Каждая услуга — ячейка-ссылка в своей колонке. В колонке услуги идут в том порядке, в каком стоят здесь.', 'trust' ),
			'sub_fields'   => array(
				array(
					'name'      => 'name',
					'label'     => __( 'Название', 'trust' ),
					'type'      => 'text',
					'required'  => 1,
					'maxlength' => 70,
					'wrapper'   => array( 'width' => 70 ),
				),
				array(
					'name'          => 'column',
					'label'         => __( 'Колонка', 'trust' ),
					'type'          => 'select',
					'choices'       => $trust_column_choices,
					'default_value' => '1',
					'return_format' => 'value',
					'wrapper'       => array( 'width' => 30 ),
				),
				array(
					'name'         => 'description',
					'label'        => __( 'Описание', 'trust' ),
					'type'         => 'textarea',
					'rows'         => 2,
					'new_lines'    => '',
					'maxlength'    => 160,
					'instructions' => __( 'Необязательно. Что учитываем, до 90 символов.', 'trust' ),
				),
				array(
					'name'          => 'mark',
					'label'         => __( 'Значок', 'trust' ),
					'type'          => 'button_group',
					'choices'       => array(
						'icon' => __( 'Иконка', 'trust' ),
						'text' => __( 'Текст', 'trust' ),
					),
					'default_value' => 'icon',
					'return_format' => 'value',
					'wrapper'       => array( 'width' => 30 ),
				),
				Trust\Icons::field(
					array(
						'default_value'     => 'internet-magazin',
						'wrapper'           => array( 'width' => 70 ),
						'conditional_logic' => array(
							array(
								array(
									'field'    => 'field_trust_block_service_table_services_mark',
									'operator' => '==',
									'value'    => 'icon',
								),
							),
						),
					)
				),
				array(
					'name'              => 'text',
					'label'             => __( 'Текст значка', 'trust' ),
					'type'              => 'text',
					'maxlength'         => 4,
					'placeholder'       => '18+',
					'instructions'      => __( 'До 4 знаков.', 'trust' ),
					'wrapper'           => array( 'width' => 70 ),
					'conditional_logic' => array(
						array(
							array(
								'field'    => 'field_trust_block_service_table_services_mark',
								'operator' => '==',
								'value'    => 'text',
							),
						),
					),
				),
				array(
					'name'          => 'link',
					'label'         => __( 'Страница услуги', 'trust' ),
					'type'          => 'link',
					'return_format' => 'array',
					'instructions'  => __( 'Выберите страницу сайта или вставьте адрес. Пусто — ячейка без ссылки и без «Подробнее».', 'trust' ),
				),
			),
		),
		array(
			'name'  => 'show_tab',
			'label' => __( 'Показ', 'trust' ),
			'type'  => 'tab',
		),
		array(
			'name'    => 'limits_note',
			'label'   => __( 'Сколько услуг в колонке видно сразу', 'trust' ),
			'type'    => 'message',
			'message' => __( 'Остальные открываются кнопкой «Показать ещё»: на компьютере она одна на всю таблицу, на планшете и телефоне — у каждой колонки своя. При поиске видны все найденные услуги.', 'trust' ),
		),
		$trust_limit( 'limit_desktop', __( 'Компьютер', 'trust' ), 4 ),
		$trust_limit( 'limit_tablet', __( 'Планшет', 'trust' ), 4 ),
		$trust_limit( 'limit_phone', __( 'Телефон', 'trust' ), 3 ),
		array(
			'name'  => 'banner_tab',
			'label' => __( 'Плашка внизу', 'trust' ),
			'type'  => 'tab',
		),
		array(
			'name'          => 'banner',
			'label'         => __( 'Плашка «Не нашли нужный вариант?»', 'trust' ),
			'type'          => 'true_false',
			'ui'            => 1,
			'default_value' => 1,
		),
		array(
			'name'              => 'banner_title',
			'label'             => __( 'Заголовок', 'trust' ),
			'type'              => 'text',
			'default_value'     => __( 'Не нашли нужный вариант?', 'trust' ),
			'maxlength'         => 60,
			'conditional_logic' => $trust_if_banner,
		),
		array(
			'name'              => 'banner_text',
			'label'             => __( 'Текст', 'trust' ),
			'type'              => 'textarea',
			'rows'              => 2,
			'new_lines'         => '',
			'default_value'     => __( 'Расскажите о сайте — SEO-специалист бесплатно подскажет, какая услуга подойдёт и с чего начать.', 'trust' ),
			'maxlength'         => 200,
			'conditional_logic' => $trust_if_banner,
		),
		array(
			'name'              => 'banner_button',
			'label'             => __( 'Текст кнопки', 'trust' ),
			'type'              => 'text',
			'default_value'     => __( 'Задать вопрос SEO-шнику', 'trust' ),
			'maxlength'         => 40,
			'wrapper'           => array( 'width' => 50 ),
			'conditional_logic' => $trust_if_banner,
		),
		array(
			'name'              => 'banner_action',
			'label'             => __( 'Что делает кнопка', 'trust' ),
			'type'              => 'select',
			'choices'           => array(
				'link'     => __( 'Открывает страницу (ссылка)', 'trust' ),
				'callback' => __( 'Открывает окно «Заказать обратный звонок»', 'trust' ),
			),
			'default_value'     => 'link',
			'return_format'     => 'value',
			'wrapper'           => array( 'width' => 50 ),
			'conditional_logic' => $trust_if_banner,
		),
		array(
			'name'              => 'banner_link',
			'label'             => __( 'Страница кнопки', 'trust' ),
			'type'              => 'link',
			'return_format'     => 'array',
			'instructions'      => __( 'Выберите страницу сайта или вставьте адрес. Пусто — страница «Вопросы SEO».', 'trust' ),
			'conditional_logic' => array(
				array(
					array(
						'field'    => 'field_trust_block_service_table_banner',
						'operator' => '==',
						'value'    => '1',
					),
					array(
						'field'    => 'field_trust_block_service_table_banner_action',
						'operator' => '==',
						'value'    => 'link',
					),
				),
			),
		),
	)
);
