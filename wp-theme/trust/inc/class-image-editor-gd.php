<?php
/**
 * Редактор картинок GD с поправкой для WebP: PNG с палитрой (индексированные цвета) GD сохранить в
 * WebP не может — пишет пустой файл. Перед сохранением в WebP такая картинка переводится в полные
 * цвета (прозрачность сохраняется). Подключается вместо WP_Image_Editor_GD (Trust\Images).
 *
 * @package Trust
 */

namespace Trust;

defined( 'ABSPATH' ) || exit;

/**
 * GD: палитра → полные цвета перед WebP.
 */
class Image_Editor_GD extends \WP_Image_Editor_GD {

	/**
	 * Сохраняет картинку (см. WP_Image_Editor_GD::_save()).
	 *
	 * @param \GdImage $image     Картинка.
	 * @param string   $filename  Файл.
	 * @param string   $mime_type Формат.
	 * @return array|\WP_Error
	 */
	protected function _save( $image, $filename = null, $mime_type = null ) { // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- имя метода WordPress.
		list( , , $output ) = $this->get_output_format( $filename, $mime_type );
		if ( 'image/webp' === $output && function_exists( 'imageistruecolor' ) && ! imageistruecolor( $image ) ) {
			imagepalettetotruecolor( $image );
			imagealphablending( $image, false );
			imagesavealpha( $image, true );
		}
		return parent::_save( $image, $filename, $mime_type );
	}
}
