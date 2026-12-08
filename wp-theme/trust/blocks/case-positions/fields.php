<?php
/**
 * Поля блока «Динамика ключевых слов» (правка заказчика к шагу 5.8). В кейсе запросы и позиции —
 * поле кейса «Позиции в поиске» (панель «Данные кейса»: одно место ввода для этого блока и для
 * «Наших проектов в топе»); на других страницах и в записях — строки «Запросы» в самом блоке
 * (шаг 8.1, этап 5). Подписи и ограничения строк — как у поля кейса.
 *
 * @package Trust
 */

defined( 'ABSPATH' ) || exit;

use Trust\Blocks;

return array_merge(
	Trust\Case_Blocks::fields( __( 'Позиции', 'trust' ), __( 'Динамика ключевых слов', 'trust' ) ),
	array(
		array(
			'name'         => 'rows',
			'label'        => __( 'Запросы', 'trust' ),
			'type'         => 'repeater',
			'layout'       => 'table',
			'max'          => 20,
			'button_label' => __( 'Добавить запрос', 'trust' ),
			'instructions' => __( 'На странице, в статье или ответе — заполните здесь. В кейсе можно оставить пустым: тогда запросы, регион и дата берутся из панели «Данные кейса» → «Позиции в поиске» (те же данные выводит блок «Наши проекты в топе»). Нет запросов — раздела на сайте нет.', 'trust' ),
			'sub_fields'   => array(
				array(
					'name'      => 'query',
					'label'     => __( 'Запрос', 'trust' ),
					'type'      => 'text',
					'maxlength' => 60,
					'required'  => 1,
				),
				array(
					'name'  => 'yandex',
					'label' => __( 'Позиция в Яндексе', 'trust' ),
					'type'  => 'number',
					'min'   => 1,
					'max'   => 100,
				),
				array(
					'name'  => 'google',
					'label' => __( 'Позиция в Google', 'trust' ),
					'type'  => 'number',
					'min'   => 1,
					'max'   => 100,
				),
			),
		),
		array(
			'name'        => 'region',
			'label'       => __( 'Регион проверки', 'trust' ),
			'type'        => 'text',
			'maxlength'   => 60,
			'placeholder' => 'Москва',
			'wrapper'     => array( 'width' => 50 ),
		),
		array(
			'name'           => 'date',
			'label'          => __( 'Дата проверки', 'trust' ),
			'type'           => 'date_picker',
			'display_format' => 'd.m.Y',
			'return_format'  => 'Y-m-d',
			'first_day'      => 1,
			'wrapper'        => array( 'width' => 50 ),
		),
		array_merge( Blocks::text_field( 'col_query', __( 'Столбец 1', 'trust' ), __( 'Ключевое слово', 'trust' ), 40 ), array( 'wrapper' => array( 'width' => 33 ) ) ),
		array_merge( Blocks::text_field( 'col_yandex', __( 'Столбец 2', 'trust' ), __( 'Позиция в Яндексе', 'trust' ), 40 ), array( 'wrapper' => array( 'width' => 33 ) ) ),
		array_merge( Blocks::text_field( 'col_google', __( 'Столбец 3', 'trust' ), __( 'Позиция в Google', 'trust' ), 40 ), array( 'wrapper' => array( 'width' => 34 ) ) ),
		Blocks::text_field( 'table_caption', __( 'Подпись таблицы (для скринридеров)', 'trust' ), __( 'Позиции по ключевым запросам в Яндексе и Google', 'trust' ), 120 ),
		Blocks::text_field( 'date_label', __( 'Перед датой проверки', 'trust' ), __( 'данные на', 'trust' ), 30 ),
	)
);
