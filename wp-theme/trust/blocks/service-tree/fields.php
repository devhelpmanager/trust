<?php
/**
 * Поля блока «Древо услуг» (шаг 4.19, макет bloki-uslug/2.1-drevo-uslug.html).
 *
 * @package Trust
 */

defined( 'ABSPATH' ) || exit;

return array_merge(
	array(
		Trust\Blocks::background_field( array( 'lavender', 'white' ), 'lavender-dots' ),
	),
	Trust\Blocks::section_fields(
		array(
			'anchor'  => 'directions',
			'eyebrow' => __( 'Направления работ', 'trust' ),
			'title'   => __( 'Выберите направление продвижения', 'trust' ),
			'lead'    => __( 'Каждая услуга — самостоятельное направление со своим результатом. Можно заказать одну или сразу несколько.', 'trust' ),
		)
	),
	array(
		array(
			'name'  => 'root_tab',
			'label' => __( 'Главная услуга', 'trust' ),
			'type'  => 'tab',
		),
		Trust\Icons::field(
			array(
				'name'          => 'root_icon',
				'default_value' => 'raketa',
				'wrapper'       => array( 'width' => 40 ),
			)
		),
		array(
			'name'          => 'root_title',
			'label'         => __( 'Название', 'trust' ),
			'type'          => 'text',
			'required'      => 1,
			'default_value' => __( 'Продвижение под поисковую систему', 'trust' ),
			'maxlength'     => 70,
			'instructions'  => __( 'Тёмная карточка слева, до 40 символов.', 'trust' ),
			'wrapper'       => array( 'width' => 60 ),
		),
		array(
			'name'          => 'root_text',
			'label'         => __( 'Описание', 'trust' ),
			'type'          => 'textarea',
			'rows'          => 3,
			'new_lines'     => '',
			'default_value' => __( 'Выводим сайт в топ той поисковой системы, откуда приходят ваши клиенты. Направления можно заказать по отдельности или вместе.', 'trust' ),
			'maxlength'     => 260,
			'instructions'  => __( 'Необязательно. 1–2 предложения, до 160 символов.', 'trust' ),
		),
		array(
			'name'          => 'badge',
			'label'         => __( 'Плашка с числом направлений', 'trust' ),
			'type'          => 'true_false',
			'ui'            => 1,
			'default_value' => 1,
			'wrapper'       => array( 'width' => 40 ),
		),
		array(
			'name'              => 'badge_text',
			'label'             => __( 'Текст плашки после числа', 'trust' ),
			'type'              => 'text',
			'default_value'     => __( 'можно по отдельности', 'trust' ),
			'maxlength'         => 40,
			'instructions'      => __( 'Число ставится само: «2 направления — можно по отдельности». Пусто — только число.', 'trust' ),
			'wrapper'           => array( 'width' => 60 ),
			'conditional_logic' => array(
				array(
					array(
						'field'    => 'field_trust_block_service_tree_badge',
						'operator' => '==',
						'value'    => '1',
					),
				),
			),
		),
		array(
			'name'  => 'items_tab',
			'label' => __( 'Дочерние услуги', 'trust' ),
			'type'  => 'tab',
		),
		Trust\Blocks::text_field( 'more_label', __( 'Текст ссылки в карточке', 'trust' ), __( 'Подробнее', 'trust' ), 30 ),
		array(
			'name'         => 'items',
			'label'        => __( 'Дочерние услуги', 'trust' ),
			'type'         => 'repeater',
			'layout'       => 'block',
			'min'          => 2,
			'max'          => 3,
			'button_label' => __( 'Добавить услугу', 'trust' ),
			'collapsed'    => 'field_trust_block_service_tree_items_name',
			'instructions' => __( '2 или 3 услуги. Каждая — карточка-ссылка на страницу услуги; текст карточки пишется здесь, со страницы услуги не берётся.', 'trust' ),
			'sub_fields'   => array(
				array(
					'name'         => 'name',
					'label'        => __( 'Название', 'trust' ),
					'type'         => 'text',
					'required'     => 1,
					'maxlength'    => 60,
					'instructions' => __( 'До 30 символов.', 'trust' ),
				),
				array(
					'name'         => 'description',
					'label'        => __( 'Описание', 'trust' ),
					'type'         => 'textarea',
					'rows'         => 2,
					'new_lines'    => '',
					'required'     => 1,
					'maxlength'    => 200,
					'instructions' => __( 'Для кого услуга, 1 предложение до 120 символов.', 'trust' ),
				),
				array(
					'name'         => 'tags',
					'label'        => __( 'Метки', 'trust' ),
					'type'         => 'text',
					'maxlength'    => 120,
					'placeholder'  => 'Core Web Vitals, E-E-A-T, Search Console',
					'instructions' => __( 'Необязательно. До 3 коротких меток через запятую.', 'trust' ),
				),
				array(
					'name'          => 'link',
					'label'         => __( 'Страница услуги', 'trust' ),
					'type'          => 'link',
					'return_format' => 'array',
					'instructions'  => __( 'Выберите страницу сайта или вставьте адрес. Пусто — карточка без ссылки и без «Подробнее».', 'trust' ),
				),
				array(
					'name'          => 'mark',
					'label'         => __( 'Значок', 'trust' ),
					'type'          => 'button_group',
					'choices'       => array(
						'letter' => __( 'Буква', 'trust' ),
						'icon'   => __( 'Иконка', 'trust' ),
					),
					'default_value' => 'letter',
					'return_format' => 'value',
					'wrapper'       => array( 'width' => 30 ),
				),
				array(
					'name'              => 'letter',
					'label'             => __( 'Буква', 'trust' ),
					'type'              => 'text',
					'maxlength'         => 2,
					'placeholder'       => 'G',
					'instructions'      => __( '1–2 знака: G, Я.', 'trust' ),
					'wrapper'           => array( 'width' => 30 ),
					'conditional_logic' => array(
						array(
							array(
								'field'    => 'field_trust_block_service_tree_items_mark',
								'operator' => '==',
								'value'    => 'letter',
							),
						),
					),
				),
				Trust\Icons::field(
					array(
						'default_value'     => 'ii-zvezdy',
						'wrapper'           => array( 'width' => 30 ),
						'conditional_logic' => array(
							array(
								array(
									'field'    => 'field_trust_block_service_tree_items_mark',
									'operator' => '==',
									'value'    => 'icon',
								),
							),
						),
					)
				),
				Trust\Blocks::tone_field(
					'violet',
					array(
						'label'   => __( 'Цвет значка и ветки', 'trust' ),
						'wrapper' => array( 'width' => 40 ),
					)
				),
			),
		),
	)
);
