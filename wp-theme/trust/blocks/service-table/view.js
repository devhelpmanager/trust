/**
 * Блок «Таблица услуг» (шаг 4.19, макет bloki-uslug/3.1-tablica-uslug.html): поиск по названию и
 * описанию услуги, «Показать ещё» и «Свернуть».
 *
 * Какие ячейки видны, решают стили блока по классам: is-over-d / is-over-t / is-over-p (сверх числа
 * для компьютера, планшета, телефона — ставит render.php), is-open (таблица на компьютере или колонка
 * на планшете и телефоне раскрыта), is-search и is-miss (идёт поиск, ячейка не подходит). Скрипт
 * пересчитывает раскладку: число строк таблицы на компьютере (--span), колонки без пустого места
 * (is-full), последнюю нечётную ячейку на планшете во всю ширину (is-wide-t), колонки без
 * совпадений (is-nomatch) и подсказку «Не нашли такую услугу».
 */
( () => {
	function init( root ) {
		const table = root.querySelector( '[data-stable-table]' );
		if ( ! table ) {
			return;
		}
		const [ limitD, limitT ] = ( root.dataset.limits || '4,4,3' ).split( ',' ).map( Number );
		const cols = Array.from( table.querySelectorAll( '[data-stable-col]' ) );
		const search = root.querySelector( '[data-stable-search]' );
		const empty = root.querySelector( '[data-stable-empty]' );
		const status = root.querySelector( '[data-stable-status]' );
		const toggle = root.querySelector( '[data-stable-toggle]' );
		const norm = ( text ) => text.toLowerCase().replace( /ё/g, 'е' ).trim();

		function layout() {
			const query = search ? norm( search.value ) : '';
			const searching = '' !== query;
			const openAll = root.classList.contains( 'is-open' );
			root.classList.toggle( 'is-search', searching );
			let rows = 1;
			let found = 0;
			const counts = cols.map( ( col ) => {
				const cells = Array.from( col.querySelectorAll( '[data-stable-cell]' ) );
				let matched = 0;
				cells.forEach( ( cell ) => {
					const hit = ! searching || cell.dataset.find.includes( query );
					cell.classList.toggle( 'is-miss', ! hit );
					matched += hit ? 1 : 0;
				} );
				found += matched;
				col.classList.toggle( 'is-nomatch', searching && ! matched );
				// Видно на компьютере и на планшете — для строк таблицы и ячейки во всю ширину.
				const desk = searching || openAll ? matched : Math.min( matched, limitD );
				const tablet = searching || col.classList.contains( 'is-open' ) ? matched : Math.min( matched, limitT );
				const visible = cells.filter( ( cell ) => ! cell.classList.contains( 'is-miss' ) );
				cells.forEach( ( cell ) => cell.classList.remove( 'is-wide-t' ) );
				if ( tablet % 2 && visible[ tablet - 1 ] ) {
					visible[ tablet - 1 ].classList.add( 'is-wide-t' );
				}
				rows = Math.max( rows, desk || ( searching ? 1 : 0 ) );
				return desk;
			} );
			cols.forEach( ( col, i ) => col.classList.toggle( 'is-full', counts[ i ] >= rows ) );
			table.style.setProperty( '--span', String( rows + 1 ) );
			root.classList.toggle( 'is-empty', searching && ! found );
			if ( empty ) {
				empty.hidden = ! ( searching && ! found );
			}
			if ( status ) {
				status.textContent = searching ? `Найдено услуг: ${ found }` : '';
			}
		}

		if ( search ) {
			search.addEventListener( 'input', layout );
		}
		const reset = root.querySelector( '[data-stable-reset]' );
		if ( reset && search ) {
			reset.addEventListener( 'click', () => {
				search.value = '';
				layout();
				search.focus();
			} );
		}
		if ( toggle ) {
			toggle.addEventListener( 'click', () => {
				const open = ! root.classList.contains( 'is-open' );
				root.classList.toggle( 'is-open', open );
				toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
				layout();
			} );
		}
		cols.forEach( ( col ) => {
			const button = col.querySelector( '[data-stable-col-toggle]' );
			if ( ! button ) {
				return;
			}
			button.addEventListener( 'click', () => {
				const open = ! col.classList.contains( 'is-open' );
				col.classList.toggle( 'is-open', open );
				button.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
				layout();
			} );
		} );
	}

	document.querySelectorAll( '[data-stable]' ).forEach( init );
} )();
