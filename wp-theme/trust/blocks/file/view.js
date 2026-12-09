/**
 * Блок «Файл для скачивания»: при нажатии на ссылку — +1 скачивание (Trust\Files, POST
 * trust/v1/files/{id}/download). Сам файл скачивает браузер (атрибут download); запрос уходит
 * в фоне (sendBeacon) и не задерживает скачивание. Без JavaScript файл скачивается, но не
 * считается.
 */
( function () {
	'use strict';

	/**
	 * Считает скачивание по ссылке блока.
	 *
	 * @param {MouseEvent} event Нажатие (левая или средняя кнопка).
	 */
	function count( event ) {
		const link = event.target instanceof Element ? event.target.closest( 'a[data-trust-download]' ) : null;
		if ( ! link || ( 'auxclick' === event.type && 1 !== event.button ) ) {
			return;
		}
		const url = link.dataset.trustDownload;
		if ( navigator.sendBeacon && navigator.sendBeacon( url ) ) {
			return;
		}
		fetch( url, { method: 'POST', keepalive: true, credentials: 'omit' } ).catch( () => {} );
	}

	document.addEventListener( 'click', count );
	document.addEventListener( 'auxclick', count );
}() );
