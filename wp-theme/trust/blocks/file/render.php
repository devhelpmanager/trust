<?php
/**
 * Блок «Файл для скачивания» (задача заказчика: «вставка файлов на страницы»; без своего фона и
 * отступов — строка текста).
 *
 * <p>: значок файла с расширением (цвет — по типу: PDF, Word, Excel, PowerPoint, архивы,
 * картинки, аудио и видео, остальные), двоеточие и ссылка. Ссылка ведёт на сам файл с атрибутом
 * download — браузер сохраняет файл, а не открывает его; скрипт блока (view.js) при нажатии
 * считает скачивание (Trust\Files). Скринридер слышит текст ссылки, тип и размер файла.
 * В статье, ответе, кейсе и документе блок — абзац текста; на странице — в колонке текста вместе
 * с соседними абзацами (Trust\Content::wrap_text_runs()). Без файла на сайте блока нет, в
 * редакторе — заглушка и подсказка.
 *
 * Переменные SCF: $block (array), $is_preview (bool), $post_id (int|string).
 *
 * @package Trust
 */

use Trust\Blocks;
use Trust\Files;

defined( 'ABSPATH' ) || exit;

$trust_file = Files::data( (int) get_field( 'file' ) );
$trust_text = trim( (string) get_field( 'text' ) );
if ( ! $trust_file ) {
	if ( $is_preview ) {
		echo Blocks::editor_warning( __( 'Выберите файл в настройках блока.', 'trust' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- экранировано в Blocks::editor_warning().
		?>
		<p class="b-file b-file--other">
			<?php echo Files::icon( __( 'файл', 'trust' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- разметка Files::icon(), текст экранирован. ?>
			<span class="b-file__text"><span aria-hidden="true">:</span> <?php echo esc_html( '' !== $trust_text ? $trust_text : __( 'Текст ссылки', 'trust' ) ); ?></span>
		</p>
		<?php
	}
	return;
}
if ( '' === $trust_text ) {
	$trust_text = '' !== $trust_file['title'] ? $trust_file['title'] : $trust_file['name'];
}
$trust_about = sprintf(
	/* translators: 1: расширение файла, 2: размер. */
	__( ' (файл %1$s, %2$s)', 'trust' ),
	mb_strtoupper( $trust_file['ext'] ),
	size_format( $trust_file['bytes'], $trust_file['bytes'] < MB_IN_BYTES ? 0 : 1 )
);
?>
<p class="b-file b-file--<?php echo esc_attr( $trust_file['group'] ); ?>">
	<?php echo Files::icon( $trust_file['ext'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- разметка Files::icon(), текст экранирован. ?>
	<span class="b-file__text"><span aria-hidden="true">:</span> <a href="<?php echo esc_url( $trust_file['url'] ); ?>" download="<?php echo esc_attr( $trust_file['name'] ); ?>"<?php echo $is_preview ? ' tabindex="-1"' : ' data-trust-download="' . esc_url( Files::count_url( $trust_file['id'] ) ) . '"'; ?>><?php echo esc_html( $trust_text ); ?><span class="screen-reader-text"><?php echo esc_html( $trust_about ); ?></span></a></span>
</p>
