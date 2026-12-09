<?php
/**
 * Только для автотеста images.js: запускается командой `wp eval-file` (не плагин).
 *
 * make <папка>            — тестовые картинки: большое фото с поворотом в EXIF, большое фото без
 *                           EXIF, PNG с прозрачностью, PNG с палитрой (с прозрачностью и без), GIF.
 * legacy <файл> <имя>     — картинка «как до перевода»: без WebP, размеры в формате исходника.
 * info <ID>               — JSON: формат, файл, размеры, файлы размеров, оригинал, цвет пикселей.
 * unsupported <файл>      — что происходит с загрузкой, когда сервер не умеет WebP.
 * demo <файл>             — картинка через импорт демо-контента (Trust\Demo\Importer).
 *
 * @package Trust
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- тестовые файлы.

/**
 * Цвет пикселя: [r, g, b, alpha 0–127].
 *
 * @param \GdImage $im Картинка.
 * @param int      $x  X.
 * @param int      $y  Y.
 */
$trust_rgba = static function ( $im, int $x, int $y ): array {
	$c = imagecolorsforindex( $im, imagecolorat( $im, $x, $y ) );
	return array( $c['red'], $c['green'], $c['blue'], $c['alpha'] );
};

$trust_action = $args[0] ?? '';

if ( 'make' === $trust_action ) {
	$dir = rtrim( $args[1], '/' );

	// Большое фото 3000×2000: слева вверху синий прямоугольник, в EXIF — «повернуть на 90° по часовой».
	foreach ( array( 'foto-povorot.jpg', 'staroe-foto.jpg' ) as $name ) {
		$im = imagecreatetruecolor( 3000, 2000 );
		imagefill( $im, 0, 0, imagecolorallocate( $im, 200, 60, 40 ) );
		imagefilledrectangle( $im, 0, 0, 1500, 1000, imagecolorallocate( $im, 30, 90, 200 ) );
		imagejpeg( $im, "$dir/$name", 92 );
	}
	$tiff = "MM\x00\x2A\x00\x00\x00\x08\x00\x01\x01\x12\x00\x03\x00\x00\x00\x01\x00\x06\x00\x00\x00\x00\x00\x00";
	$jpg  = file_get_contents( "$dir/foto-povorot.jpg" );
	file_put_contents( "$dir/foto-povorot.jpg", substr( $jpg, 0, 2 ) . "\xFF\xE1" . pack( 'n', 8 + strlen( $tiff ) ) . "Exif\x00\x00" . $tiff . substr( $jpg, 2 ) );

	// PNG с прозрачностью: зелёный круг на прозрачном фоне.
	$im = imagecreatetruecolor( 800, 600 );
	imagealphablending( $im, false );
	imagesavealpha( $im, true );
	imagefill( $im, 0, 0, imagecolorallocatealpha( $im, 0, 0, 0, 127 ) );
	imagefilledellipse( $im, 400, 300, 600, 400, imagecolorallocatealpha( $im, 20, 160, 90, 0 ) );
	imagepng( $im, "$dir/prozrachnyj.png" );

	// PNG с палитрой: красный прямоугольник на белом; вторая — белый фон прозрачный.
	foreach ( array( 'palitra.png', 'palitra-prozrachnaya.png' ) as $name ) {
		$im    = imagecreate( 640, 480 );
		$white = imagecolorallocate( $im, 255, 255, 255 );
		imagefilledrectangle( $im, 50, 50, 400, 300, imagecolorallocate( $im, 220, 30, 30 ) );
		if ( 'palitra-prozrachnaya.png' === $name ) {
			imagecolortransparent( $im, $white );
		}
		imagepng( $im, "$dir/$name" );
	}

	// GIF (может быть анимацией — не переводится).
	$im = imagecreate( 300, 200 );
	imagecolorallocate( $im, 10, 200, 200 );
	imagegif( $im, "$dir/animaciya.gif" );

	$exif = function_exists( 'exif_read_data' ) ? (array) @exif_read_data( "$dir/foto-povorot.jpg" ) : array(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- проверка тестового файла.
	echo (int) ( $exif['Orientation'] ?? 0 );
	return;
}

if ( 'legacy' === $trust_action ) {
	remove_filter( 'wp_handle_upload', array( Trust\Images::class, 'convert_upload' ) );
	remove_filter( 'image_editor_output_format', array( Trust\Images::class, 'output_format' ) );
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$tmp = wp_tempnam( $args[2] );
	copy( $args[1], $tmp );
	$id = media_handle_sideload(
		array(
			'name'     => $args[2],
			'tmp_name' => $tmp,
		),
		0
	);
	echo is_wp_error( $id ) ? 'error: ' . $id->get_error_message() : (int) $id;
	return;
}

if ( 'info' === $trust_action ) {
	$id    = (int) $args[1];
	$file  = (string) get_attached_file( $id );
	$meta  = (array) wp_get_attachment_metadata( $id );
	$dir   = trailingslashit( dirname( $file ) );
	$sizes = array();
	foreach ( (array) ( $meta['sizes'] ?? array() ) as $name => $size ) {
		$sizes[ $name ] = array( $size['file'], is_file( $dir . $size['file'] ), $size['mime-type'] ?? '' );
	}
	$original = Trust\Images::original_path( $id );
	$px       = null;
	if ( 'image/webp' === get_post_mime_type( $id ) && is_file( $file ) && filesize( $file ) ) {
		$im = imagecreatefromwebp( $file );
		$w  = imagesx( $im );
		$h  = imagesy( $im );
		$px = array(
			'tl' => $trust_rgba( $im, 5, 5 ),
			'tr' => $trust_rgba( $im, $w - 100, 100 ),
			'bl' => $trust_rgba( $im, 100, $h - 100 ),
			'c'  => $trust_rgba( $im, intdiv( $w, 2 ), intdiv( $h, 2 ) ),
		);
	}
	echo wp_json_encode(
		array(
			'mime'          => get_post_mime_type( $id ),
			'file'          => wp_basename( $file ),
			'dir'           => $dir,
			'exists'        => is_file( $file ),
			'bytes'         => is_file( $file ) ? filesize( $file ) : 0,
			'width'         => (int) ( $meta['width'] ?? 0 ),
			'height'        => (int) ( $meta['height'] ?? 0 ),
			'sizes'         => $sizes,
			'originalImage' => (string) ( $meta['original_image'] ?? '' ),
			'original'      => '' !== $original ? array( wp_basename( $original ), is_file( $original ), is_file( $original ) ? filesize( $original ) : 0 ) : null,
			'url'           => wp_get_attachment_url( $id ),
			'urls'          => array_map( static fn( $s ) => trailingslashit( dirname( (string) wp_get_attachment_url( $id ) ) ) . $s[0], $sizes ),
			'px'            => $px,
		)
	);
	return;
}

if ( 'unsupported' === $trust_action ) {
	add_filter( 'wp_image_editors', '__return_empty_array', 99 );
	$upload = Trust\Images::convert_upload(
		array(
			'file' => $args[1],
			'url'  => 'http://localhost/foto.jpg',
			'type' => 'image/jpeg',
		)
	);
	echo wp_json_encode( array( Trust\Images::supported(), $upload['type'], $upload['file'] === $args[1], Trust\Images::client_side( true ), Trust\Images::output_format( array() ) ) );
	return;
}

if ( 'demo' === $trust_action ) {
	$name = 'trust-test-webp.jpg';
	$copy = TRUST_DIR . '/demo/images/' . $name;
	copy( $args[1], $copy );
	try {
		$id = ( new ReflectionMethod( Trust\Demo\Importer::class, 'demo_image_file' ) )->invoke( null, $name, 'Тест WebP' );
	} finally {
		wp_delete_file( $copy );
	}
	echo (int) $id;
	return;
}

echo 'unknown action';
