<?php
/**
 * Блок «Динамика ключевых слов» (правка заказчика к шагу 5.8; вид — как таблица «до / после»
 * в «Результатах», общий стиль .case-table в assets/css/case.css).
 *
 * Надзаголовок с номером раздела, H2, таблица «Ключевое слово — позиция в Яндексе — позиция в
 * Google» (позиция — значок, как в «Наших проектах в топе»: 1–3 — фиолетовый; нет позиции — «—»)
 * и под ней
 * регион и дата проверки. Запросы — строки в настройках блока (вне кейса — только они; шаг 8.1,
 * этап 5), в кейсе без своих строк — поле кейса «Позиции в поиске» (Trust\Cases::positions()).
 * Нет запросов — раздела на сайте нет. Таблица в рамке листается вбок, если не помещается.
 *
 * Переменные SCF: $block (array), $is_preview (bool), $post_id (int|string).
 *
 * @package Trust
 */

use Trust\Blocks;
use Trust\Case_Blocks;
use Trust\Cases;

defined( 'ABSPATH' ) || exit;

$trust_in_case  = 'case' === get_post_type( (int) $post_id );
$trust_own      = Cases::positions_rows( get_field( 'rows' ) );
$trust_rows     = $trust_own ? $trust_own : ( $trust_in_case ? Cases::positions( (int) $post_id ) : array() );
$trust_uid      = Blocks::uid( $block, 'positions' );
$trust_title_id = $trust_uid . '-title';

if ( ! $trust_rows && ! $is_preview ) {
	return;
}

echo Case_Blocks::open( 'b-case-positions', $trust_title_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- экранировано в open().
Case_Blocks::head( $trust_title_id, __( 'Динамика ключевых слов', 'trust' ), __( 'Позиции', 'trust' ) );
?>
	<?php if ( $trust_rows ) : ?>
		<div class="case-table case-table--middle b-case-positions__table" role="region" aria-labelledby="<?php echo esc_attr( $trust_uid . '-caption' ); ?>" data-case-table>
			<?php
			// Без пробелов между тегами таблицы: превью блока в редакторе (React) их не допускает.
			$trust_table  = '<table><caption class="screen-reader-text" id="' . esc_attr( $trust_uid . '-caption' ) . '">' . esc_html( Blocks::text( 'table_caption', __( 'Позиции по ключевым запросам в Яндексе и Google', 'trust' ) ) ) . '</caption>';
			$trust_table .= '<thead><tr><th scope="col">' . esc_html( Blocks::text( 'col_query', __( 'Ключевое слово', 'trust' ) ) ) . '</th><th scope="col">' . esc_html( Blocks::text( 'col_yandex', __( 'Позиция в Яндексе', 'trust' ) ) ) . '</th><th scope="col">' . esc_html( Blocks::text( 'col_google', __( 'Позиция в Google', 'trust' ) ) ) . '</th></tr></thead><tbody>';
			foreach ( $trust_rows as $trust_row ) {
				$trust_table .= '<tr><th scope="row">' . esc_html( $trust_row['query'] ) . '</th>';
				foreach ( array( 'yandex', 'google' ) as $trust_engine ) {
					$trust_table .= '<td>' . Cases::position_html( (int) $trust_row[ $trust_engine ] ) . '</td>';
				}
				$trust_table .= '</tr>';
			}
			echo $trust_table . '</tbody></table>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- экранировано выше.
			?>
		</div>
		<?php
		$trust_date_label = Blocks::text( 'date_label', __( 'данные на', 'trust' ) );
		$trust_meta       = $trust_own
			? Cases::positions_note( (string) get_field( 'region' ), (string) get_field( 'date' ), $trust_date_label )
			: Cases::positions_meta( (int) $post_id, $trust_date_label );
		if ( $trust_meta ) :
			?>
			<p class="case-note"><?php echo esc_html( implode( ' · ', $trust_meta ) ); ?></p>
		<?php endif; ?>
	<?php else : ?>
		<?php echo Blocks::editor_warning( $trust_in_case ? __( 'Нет запросов: заполните «Позиции в поиске» в панели «Данные кейса» или «Запросы» в настройках блока.', 'trust' ) : __( 'Нет запросов: добавьте их в настройках блока («Запросы»).', 'trust' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- экранировано в editor_warning(). ?>
	<?php endif; ?>
</section>
