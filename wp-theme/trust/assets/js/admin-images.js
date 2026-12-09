/**
 * Админка, «Медиафайлы → Картинки WebP» (Trust\Images): кнопки «Перевести в WebP» и «Удалить
 * оригиналы» выполняют работу порциями (admin-ajax, действие trust_images) — долгий перевод не
 * упирается в ограничение времени запроса. Ход — рядом с кнопкой, в конце страница обновляется.
 *
 * Кнопка: data-trust-images="convert|delete", data-nonce, data-confirm (вопрос перед началом).
 * Тексты — window.trustImages: { progress ('%1$d', '%2$d'), failed, network, error }.
 */
( function () {
	'use strict';

	const text = window.trustImages || {};

	/**
	 * Одна порция работы.
	 *
	 * @param {HTMLButtonElement} button Кнопка.
	 * @return {Promise<Object>} Ответ сервера.
	 */
	async function step( button ) {
		const body = new URLSearchParams( {
			action: 'trust_images',
			op: button.dataset.trustImages,
			_wpnonce: button.dataset.nonce,
		} );
		const response = await fetch( window.ajaxurl, { method: 'POST', credentials: 'same-origin', body } );
		return response.json();
	}

	document.querySelectorAll( '[data-trust-images]' ).forEach( ( button ) => {
		button.addEventListener( 'click', async () => {
			if ( button.dataset.confirm && ! window.confirm( button.dataset.confirm ) ) {
				return;
			}
			const status = button.nextElementSibling;
			let done = 0;
			let errors = 0;
			button.disabled = true;
			for ( ;; ) {
				let data;
				try {
					data = await step( button );
				} catch ( e ) {
					status.textContent = text.network;
					button.disabled = false;
					return;
				}
				if ( ! data.success ) {
					status.textContent = data.data || text.error;
					button.disabled = false;
					return;
				}
				done += data.data.done;
				errors += data.data.errors;
				status.textContent = text.progress.replace( '%1$d', done ).replace( '%2$d', data.data.left ) + ( errors ? text.failed + errors : '' );
				// Каждая порция что-то делает (неудачные картинки сервер дальше пропускает); пустая — конец.
				if ( ! data.data.left || ! ( data.data.done + data.data.errors ) ) {
					break;
				}
			}
			window.location.reload();
		} );
	} );
}() );
