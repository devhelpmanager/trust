<?php
/**
 * Поля блока «Главная диаграмма» (шаг 4.19, макет bloki-uslug/1.1-diagramma-oval.html).
 *
 * @package Trust
 */

defined( 'ABSPATH' ) || exit;

return array_merge(
	array(
		Trust\Blocks::background_field( array( 'lavender', 'white' ), 'lavender' ),
	),
	Trust\Blocks::section_fields(
		array(
			'anchor'  => 'diagram',
			'eyebrow' => __( 'Разработка дизайна сайта', 'trust' ),
			'title'   => __( 'Каждая работа — своя доля результата', 'trust' ),
			'lead'    => __( 'Дизайн сайта складывается из пяти работ. Чем больше доля работы на диаграмме, тем сильнее она влияет на продажи и заявки.', 'trust' ),
		)
	),
	array(
		Trust\Blocks::text_field( 'impact_label', __( 'Подпись у процента в карточке', 'trust' ), __( 'Влияние на общий результат', 'trust' ), 40 ),
		Trust\Blocks::text_field( 'more_label', __( 'Текст ссылки в карточке', 'trust' ), __( 'Подробнее', 'trust' ), 30, __( 'Ссылка выводится только у работы, у которой указана страница.', 'trust' ) ),
		array(
			'name'         => 'works',
			'label'        => __( 'Работы', 'trust' ),
			'type'         => 'repeater',
			'layout'       => 'block',
			'min'          => Trust\Diagram::MIN,
			'max'          => Trust\Diagram::MAX,
			'button_label' => __( 'Добавить работу', 'trust' ),
			'collapsed'    => 'field_trust_block_diagram_works_name',
			'instructions' => __( 'От 3 до 7 работ. Сумма процентов всех работ — ровно 100 %, иначе страницу нельзя сохранить. Цвет доли — по порядку работы (первая — фиолетовая, вторая — бирюзовая…); порядок меняется перетаскиванием. На сайте сначала открыта первая работа.', 'trust' ),
			'sub_fields'   => array(
				array(
					'name'         => 'name',
					'label'        => __( 'Название', 'trust' ),
					'type'         => 'text',
					'required'     => 1,
					'maxlength'    => 60,
					'instructions' => __( 'До 40 символов.', 'trust' ),
					'wrapper'      => array( 'width' => 70 ),
				),
				array(
					'name'     => 'percent',
					'label'    => __( 'Доля, %', 'trust' ),
					'type'     => 'number',
					'required' => 1,
					'min'      => 1,
					'max'      => 100,
					'step'     => 1,
					'append'   => '%',
					'wrapper'  => array( 'width' => 30 ),
				),
				array(
					'name'         => 'description',
					'label'        => __( 'Описание', 'trust' ),
					'type'         => 'textarea',
					'rows'         => 3,
					'new_lines'    => '',
					'required'     => 1,
					'maxlength'    => 260,
					'instructions' => __( '1–2 предложения, до 160 символов.', 'trust' ),
				),
				array(
					'name'          => 'link',
					'label'         => __( 'Страница работы', 'trust' ),
					'type'          => 'link',
					'return_format' => 'array',
					'instructions'  => __( 'Необязательно. Выберите страницу сайта или вставьте адрес. Пусто — без ссылки «Подробнее».', 'trust' ),
				),
			),
		),
	)
);
