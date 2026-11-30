/**
 * Таблицы разделов кейса (общий стиль .case-table в assets/css/case.css: «до / после» в
 * «Результате», «Динамика ключевых слов»): если таблица не помещается и листается вбок, её можно
 * прокрутить с клавиатуры (tabindex), иначе рамки нет в порядке табуляции.
 */
( () => {
	const tables = [ ...document.querySelectorAll( '[data-case-table]' ) ];
	if ( ! tables.length ) {
		return;
	}
	const scrollable = () => tables.forEach( ( wrap ) => {
		if ( wrap.scrollWidth > wrap.clientWidth + 1 ) {
			wrap.tabIndex = 0;
		} else {
			wrap.removeAttribute( 'tabindex' );
		}
	} );
	scrollable();
	window.addEventListener( 'resize', scrollable );
} )();
