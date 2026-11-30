/**
 * Блок «Результаты» кейса: вкладки графиков (шаблон WAI-ARIA «Tabs», выбор сразу при переходе
 * стрелками). Таблица «до / после» — общий скрипт таблиц кейса (assets/js/case-table.js).
 */
( () => {
	document.querySelectorAll( '.b-case-results [data-case-tabs]' ).forEach( ( list ) => {
		const tabs = [ ...list.querySelectorAll( '[role="tab"]' ) ];
		const select = ( tab, focus ) => {
			tabs.forEach( ( item ) => {
				const on = item === tab;
				item.setAttribute( 'aria-selected', String( on ) );
				item.tabIndex = on ? 0 : -1;
				const panel = document.getElementById( item.getAttribute( 'aria-controls' ) );
				if ( panel ) {
					panel.classList.toggle( 'is-active', on );
				}
			} );
			if ( focus ) {
				tab.focus();
			}
		};
		tabs.forEach( ( tab, i ) => {
			tab.addEventListener( 'click', () => select( tab, false ) );
			tab.addEventListener( 'keydown', ( event ) => {
				const next = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: tabs.length - 1 }[ event.key ];
				if ( undefined === next ) {
					return;
				}
				event.preventDefault();
				select( tabs[ ( next + tabs.length ) % tabs.length ], true );
			} );
		} );
	} );
} )();
