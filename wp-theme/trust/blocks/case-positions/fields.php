<?php
/**
 * Поля блока «Динамика ключевых слов» (правка заказчика к шагу 5.8). Сами запросы и позиции —
 * поле кейса «Позиции в поиске» (панель «Данные кейса»): одно место ввода для этого блока и для
 * «Наших проектов в топе».
 *
 * @package Trust
 */

defined( 'ABSPATH' ) || exit;

use Trust\Blocks;

return array_merge(
	Trust\Case_Blocks::fields( __( 'Позиции', 'trust' ), __( 'Динамика ключевых слов', 'trust' ) ),
	array(
		array(
			'name'    => 'source_note',
			'label'   => __( 'Запросы и позиции', 'trust' ),
			'type'    => 'message',
			'message' => __( 'Берутся из карточки кейса: панель «Данные кейса» → «Позиции в поиске» (запрос, позиция в Яндексе и в Google, регион и дата проверки). Те же данные выводит блок «Наши проекты в топе». Нет запросов — раздела на сайте нет.', 'trust' ),
		),
		array_merge( Blocks::text_field( 'col_query', __( 'Столбец 1', 'trust' ), __( 'Ключевое слово', 'trust' ), 40 ), array( 'wrapper' => array( 'width' => 33 ) ) ),
		array_merge( Blocks::text_field( 'col_yandex', __( 'Столбец 2', 'trust' ), __( 'Позиция в Яндексе', 'trust' ), 40 ), array( 'wrapper' => array( 'width' => 33 ) ) ),
		array_merge( Blocks::text_field( 'col_google', __( 'Столбец 3', 'trust' ), __( 'Позиция в Google', 'trust' ), 40 ), array( 'wrapper' => array( 'width' => 34 ) ) ),
		Blocks::text_field( 'table_caption', __( 'Подпись таблицы (для скринридеров)', 'trust' ), __( 'Позиции по ключевым запросам в Яндексе и Google', 'trust' ), 120 ),
		Blocks::text_field( 'date_label', __( 'Перед датой проверки', 'trust' ), __( 'данные на', 'trust' ), 30 ),
	)
);
