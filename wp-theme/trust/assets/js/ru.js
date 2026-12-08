/**
 * Русский язык в скриптах: склонение по числу и разряды — те же правила, что у Trust\Ru в PHP
 * (шаг 8.1, п. 11). Подключают скрипты, которым нужно пересчитать подпись без перезагрузки:
 * зависимость или "trust-ru" в block.json перед своим файлом.
 *
 * window.trustRu.plural( 5, [ 'кейс', 'кейса', 'кейсов' ] ) → «кейсов»;
 * window.trustRu.number( 1248 ) → «1 248» (неразрывный пробел).
 */
( () => {
	'use strict';

	window.trustRu = {
		plural( n, forms ) {
			const n10 = Math.abs( n ) % 10;
			const n100 = Math.abs( n ) % 100;
			if ( 1 === n10 && 11 !== n100 ) {
				return forms[ 0 ];
			}
			if ( n10 >= 2 && n10 <= 4 && ( n100 < 12 || n100 > 14 ) ) {
				return forms[ 1 ];
			}
			return forms[ 2 ];
		},
		number( n ) {
			return String( n ).replace( /\B(?=(\d{3})+(?!\d))/g, ' ' );
		},
	};
} )();
