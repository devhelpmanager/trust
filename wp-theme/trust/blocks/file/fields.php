<?php
/**
 * Поля блока «Файл для скачивания».
 *
 * @package Trust
 */

defined( 'ABSPATH' ) || exit;

return array(
	array(
		'name'          => 'file',
		'label'         => __( 'Файл', 'trust' ),
		'type'          => 'file',
		'return_format' => 'id',
		'library'       => 'all',
		'required'      => 1,
		'instructions'  => __( 'Любой файл из медиатеки: PDF, Word, Excel, PowerPoint, ZIP, RAR, 7z, TXT, картинка… Картинка, загруженная здесь, не переводится в WebP и скачивается как есть.', 'trust' ),
	),
	array(
		'name'         => 'text',
		'label'        => __( 'Текст ссылки', 'trust' ),
		'type'         => 'text',
		'maxlength'    => 200,
		'instructions' => __( 'Например, «Пример файла robots.txt». Пусто — название файла в медиатеке.', 'trust' ),
	),
);
