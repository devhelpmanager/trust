<?php
/**
 * Форма поиска по сайту (get_search_form(): страница 404 и страница поиска; макет
 * portfolio-blog-404/404.html). Подпись поля — для скринридеров, подсказка в поле — «Настройки
 * сайта → Страница 404», стили — assets/css/not-found.css. Обычный GET-поиск WordPress (ТЗ,
 * раздел 12): ?s=запрос.
 *
 * @package Trust
 */

use Trust\Icons;
use Trust\Not_Found;

defined( 'ABSPATH' ) || exit;

$trust_field_id = wp_unique_id( 'search-field-' );
?>
<form role="search" method="get" class="search-form" action="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="<?php esc_attr_e( 'Поиск по сайту', 'trust' ); ?>">
	<label class="screen-reader-text" for="<?php echo esc_attr( $trust_field_id ); ?>"><?php esc_html_e( 'Что вы искали?', 'trust' ); ?></label>
	<input class="search-form__field" id="<?php echo esc_attr( $trust_field_id ); ?>" type="search" name="s" value="<?php echo esc_attr( Not_Found::query() ); ?>" placeholder="<?php echo esc_attr( Not_Found::text( 'placeholder' ) ); ?>" autocomplete="off" required>
	<button class="btn search-form__button" type="submit">
		<?php
		Icons::render(
			'search',
			array(
				'size'         => 18,
				'stroke_width' => 2.2,
			)
		);
		esc_html_e( 'Найти', 'trust' );
		?>
	</button>
</form>
