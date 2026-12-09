<?php
/**
 * Только для автотеста import.js: запускается командой `wp eval-file` (не плагин).
 *
 * files <материал.md> <папка>  — заглушки всех картинок и файлов, на которые ссылается материал.
 * zip <папка> <архив.zip>       — архив из папки (с вложенной папкой и мусором macOS).
 * counts                        — число записей и файлов медиатеки (JSON).
 * rollback <файл>...            — импорт, при котором запись не создаётся: загруженное удаляется.
 *
 * @package Trust
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable

( static function ( array $args ): void {
	$action = $args[0] ?? '';

	if ( 'files' === $action ) {
		$text  = (string) file_get_contents( $args[1] );
		$dir   = rtrim( $args[2], '/' );
		$names = array();
		preg_match_all( '/\]\(([^)\s"]+\.(?:png|jpe?g|webp|svg|gif|pdf|txt|zip|docx|xlsx|mp4))/i', $text, $m );
		$names = array_merge( $names, $m[1] );
		preg_match_all( '/"([A-Za-z0-9._-]+\.(?:png|jpe?g|webp|svg|gif|pdf|txt|zip|docx|xlsx|mp4|rar|7z))"/i', $text, $m );
		$names = array_merge( $names, $m[1] );
		preg_match_all( '/^(?:cover|og_image):\s*(\S+)$/m', $text, $m );
		$names = array_unique( array_merge( $names, $m[1] ) );
		wp_mkdir_p( $dir );
		foreach ( $names as $name ) {
			$path = $dir . '/' . $name;
			$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
			if ( in_array( $ext, array( 'png', 'jpg', 'jpeg', 'webp', 'gif' ), true ) ) {
				$im = imagecreatetruecolor( 1200, 800 );
				imagefill( $im, 0, 0, imagecolorallocate( $im, 120, 80, 200 ) );
				'png' === $ext ? imagepng( $im, $path ) : ( 'gif' === $ext ? imagegif( $im, $path ) : ( 'webp' === $ext ? imagewebp( $im, $path ) : imagejpeg( $im, $path, 85 ) ) );
			} elseif ( 'svg' === $ext ) {
				file_put_contents( $path, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 200" onload="alert(1)"><script>alert(2)</script><rect width="400" height="200" fill="#6D28D9" onclick="alert(3)"/><a href="javascript:alert(4)"><text x="20" y="110" font-size="24">Схема</text></a><foreignObject><div>x</div></foreignObject></svg>' );
			} elseif ( 'pdf' === $ext ) {
				file_put_contents( $path, "%PDF-1.4\n%test\n" );
			} elseif ( 'mp4' === $ext ) {
				file_put_contents( $path, "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom" );
			} else {
				file_put_contents( $path, 'test' );
			}
		}
		echo wp_json_encode( array_values( $names ) );
		return;
	}

	if ( 'zip' === $action ) {
		$zip = new ZipArchive();
		$zip->open( $args[2], ZipArchive::CREATE | ZipArchive::OVERWRITE );
		foreach ( (array) glob( rtrim( $args[1], '/' ) . '/*' ) as $file ) {
			$name = basename( (string) $file );
			$zip->addFile( (string) $file, ( str_ends_with( $name, '.md' ) ? 'material/' : 'material/images/' ) . $name );
		}
		$zip->addFromString( '__MACOSX/material/._material.md', 'junk' );
		$zip->addFromString( 'material/.DS_Store', 'junk' );
		$zip->close();
		echo filesize( $args[2] );
		return;
	}

	if ( 'counts' === $action ) {
		$count = static fn( $type ) => (int) ( new WP_Query(
			array(
				'post_type'      => $type,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		) )->found_posts;
		echo wp_json_encode(
			array(
				'post'       => $count( 'post' ),
				'page'       => $count( 'page' ),
				'question'   => $count( 'question' ),
				'attachment' => (int) ( new WP_Query(
					array(
						'post_type'      => 'attachment',
						'post_status'    => 'inherit',
						'posts_per_page' => 1,
						'fields'         => 'ids',
					)
				) )->found_posts,
			)
		);
		return;
	}

	if ( 'rollback' === $action ) {
		$files = array();
		foreach ( array_slice( $args, 1 ) as $path ) {
			$files[] = array(
				'name' => basename( $path ),
				'path' => $path,
			);
		}
		$package = Trust\Import\Package::create( $files );
		// Запись материала не создаётся (картинки и файлы при этом уже загружены).
		add_filter( 'wp_insert_post_empty_content', static fn( $empty, $post ) => 'attachment' !== ( $post['post_type'] ?? '' ) ? true : $empty, 10, 2 );
		$result = Trust\Import\Importer::run( $package, array( 'status' => 'draft' ) );
		$package->delete();
		echo wp_json_encode( array( is_wp_error( $result ), is_wp_error( $result ) ? $result->get_error_message() : '' ) );
		return;
	}

	echo 'unknown action';
} )( $args );
